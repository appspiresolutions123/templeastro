<?php

namespace App\Services\Editorial;

use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\DataImport;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Staged CSV imports for Panchangam days and festival occurrences (AD S14, REQ C03/F02).
 *
 * Every row is validated and previewed; nothing reaches the public site until a different
 * reviewer publishes the batch, and invalid rows never publish.
 */
class ImportProcessor
{
    public const MAX_ROWS = 2000;

    /**
     * Columns per import type; `required` are mandatory on every row.
     *
     * @var array<string, array{columns: list<string>, required: list<string>, sample: list<string>}>
     */
    public const TYPES = [
        'panchangam' => [
            'columns' => [
                'city_slug', 'date', 'convention', 'timezone', 'weekday', 'sunrise', 'sunset', 'moonrise',
                'samvatsara', 'ayana', 'ritu', 'masa', 'paksha',
                'tithi', 'tithi_ends_at', 'tithi_next', 'nakshatra', 'nakshatra_ends_at', 'nakshatra_next',
                'yoga', 'yoga_ends_at', 'yoga_next', 'karana', 'karana_ends_at', 'karana_next',
                'rahu_kalam', 'yamagandam', 'gulika', 'notes', 'source', 'source_rights',
            ],
            'required' => ['city_slug', 'date', 'convention', 'timezone', 'tithi', 'nakshatra', 'yoga', 'karana', 'source', 'source_rights'],
            'sample' => [
                'hyderabad', '2026-11-02', 'amanta', 'Asia/Kolkata', 'Monday', '06:14', '17:41', '',
                'Parabhava', 'Dakshinayana', 'Sharad', 'Kartika', 'Krishna',
                'Dwadashi', '2026-11-02 22:41', 'Trayodashi', 'Purva Phalguni', '2026-11-03 03:05', 'Uttara Phalguni',
                'Indra', '2026-11-02 15:10', 'Vaidhriti', 'Kaulava', '2026-11-02 10:02', 'Taitila',
                '07:39-09:05', '10:31-11:57', '13:23-14:49', '', 'Licensed source name and edition', 'Licence reference or written permission',
            ],
        ],
        'festival' => [
            'columns' => ['festival_slug', 'year', 'region', 'convention', 'starts_on', 'ends_on', 'timing_note', 'is_primary', 'source_label', 'source_url', 'source_checked_at', 'source_rights'],
            'required' => ['festival_slug', 'year', 'region', 'starts_on', 'source_label', 'source_url', 'source_rights'],
            'sample' => ['deepavali', '2026', 'Andhra Pradesh', 'amanta', '2026-11-08', '', 'Naraka Chaturdashi observed the previous day', '1', 'Approved almanac name', 'https://example.org/source', '2026-10-01', 'Permission reference'],
        ],
    ];

    /**
     * Stage an uploaded CSV: parse, validate and persist the preview.
     *
     * When the header row is not exactly the template (renamed or extra columns), the import
     * waits in `mapping` with auto-matched suggestions until staff confirm the field mapping.
     */
    public function stage(UploadedFile $file, string $type, User $creator): DataImport
    {
        $path = (string) $file->getRealPath();
        $headers = $this->readHeaders($path);
        $exact = $this->exactMapping($type, $headers);
        $columns = $exact ?? $this->suggestMapping($type, $headers);
        $rows = $this->parse($path, $type, $headers, $columns);

        $import = DataImport::create([
            'type' => $type,
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 120),
            'path' => 'pending',
            'status' => $exact !== null ? 'staged' : 'mapping',
            'mapping' => ['headers' => $headers, 'columns' => $columns, 'mode' => $exact !== null ? 'exact' : 'suggested'],
            'row_count' => count($rows),
            'created_by' => $creator->id,
        ]);

        $import->update(['path' => $file->storeAs('imports/'.$import->id, 'source.csv', 'local')]);

        if ($exact !== null) {
            $this->revalidate($import, $rows);
        }

        AuditEvent::record('import.staged', $import, null, [
            'type' => $type,
            'rows' => $import->row_count,
            'valid' => $import->valid_count,
            'mapping_required' => $exact === null,
        ], $creator);

        return $import;
    }

    /**
     * Apply a confirmed field mapping (template field => file header) and validate the mapped rows.
     *
     * @param  array<string, string|null>  $columns
     */
    public function applyMapping(DataImport $import, array $columns, User $user): DataImport
    {
        if (! in_array($import->status, ['mapping', 'staged'], true) || ($import->mapping['mode'] ?? 'exact') === 'exact') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only uploads waiting for a column mapping can be mapped.');
        }

        $definition = self::TYPES[$import->type];
        $headers = $import->mapping['headers'] ?? [];
        $columns = collect($definition['columns'])
            ->mapWithKeys(fn (string $field) => [$field => filled($columns[$field] ?? null) ? (string) $columns[$field] : null])
            ->all();
        $this->assertMappingIsComplete($import->type, $headers, $columns);

        $rows = $this->parse(Storage::disk('local')->path($import->path), $import->type, $headers, $columns);
        $import->update([
            'status' => 'staged',
            'mapping' => ['headers' => $headers, 'columns' => $columns, 'mode' => 'confirmed'],
        ]);
        $this->revalidate($import, $rows);

        AuditEvent::record('import.mapped', $import, null, [
            'mapped' => collect($columns)->filter()->all(),
            'rows' => $import->row_count,
            'valid' => $import->valid_count,
        ], $user);

        return $import;
    }

    /**
     * Mapping step projection: each template field with its auto-matched or confirmed header and sample values.
     *
     * @return array{headers: list<string>, fields: list<array{field: string, required: bool, header: string|null}>, samples: array<string, list<string>>, mode: string}|null
     */
    public function mappingStep(DataImport $import): ?array
    {
        $mapping = $import->mapping;

        if (! is_array($mapping) || ($mapping['mode'] ?? 'exact') === 'exact') {
            return null;
        }

        $definition = self::TYPES[$import->type];
        $headers = $mapping['headers'] ?? [];
        $samples = [];

        if (Storage::disk('local')->exists($import->path)) {
            $handle = fopen(Storage::disk('local')->path($import->path), 'r');
            fgetcsv($handle, escape: '\\');

            for ($i = 0; $i < 3 && ($values = fgetcsv($handle, escape: '\\')) !== false; $i++) {
                foreach ($headers as $index => $header) {
                    $samples[$header][] = trim((string) ($values[$index] ?? ''));
                }
            }

            fclose($handle);
        }

        return [
            'headers' => array_values($headers),
            'fields' => collect($definition['columns'])->map(fn (string $field) => [
                'field' => $field,
                'required' => in_array($field, $definition['required'], true),
                'header' => $mapping['columns'][$field] ?? null,
            ])->values()->all(),
            'samples' => $samples,
            'mode' => (string) $mapping['mode'],
        ];
    }

    /**
     * Send a staged import to a reviewer.
     */
    public function submit(DataImport $import, User $user): DataImport
    {
        if ($import->status !== 'staged') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only staged imports can be submitted for review.');
        }

        $this->revalidate($import);

        if ($import->valid_count === 0) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'There are no valid rows to review. Fix the errors and upload again.');
        }

        $import->update(['status' => 'in_review']);
        AuditEvent::record('import.submitted', $import, null, ['valid' => $import->valid_count, 'invalid' => $import->row_count - $import->valid_count], $user);

        return $import;
    }

    /**
     * Publish the valid rows of a submitted import. Requires a reviewer other than the uploader.
     */
    public function publish(DataImport $import, User $reviewer): int
    {
        if ($import->status !== 'in_review') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only imports in review can be published.');
        }

        if ($import->created_by === $reviewer->id) {
            throw DomainRuleException::because('SELF_PUBLICATION', 'You uploaded this import. Another reviewer must publish it.');
        }

        $this->revalidate($import);
        $valid = collect($import->rows)->filter(fn (array $row) => $row['errors'] === []);

        $count = DB::transaction(function () use ($import, $reviewer, $valid): int {
            foreach ($valid as $row) {
                $import->type === 'panchangam'
                    ? $this->publishPanchangamRow($row['data'], $import, $reviewer)
                    : $this->publishFestivalRow($row['data'], $import, $reviewer);
            }

            $import->update(['status' => 'published', 'reviewed_by' => $reviewer->id, 'published_at' => now()]);

            return $valid->count();
        });

        Cache::flush();
        AuditEvent::record('import.published', $import, null, ['published' => $count, 'skipped_invalid' => $import->row_count - $count], $reviewer);

        return $count;
    }

    /**
     * Re-run validation (data may have changed since staging) and store the result.
     *
     * @param  list<array{line: int, data: array<string, string>}>|null  $rows
     */
    public function revalidate(DataImport $import, ?array $rows = null): DataImport
    {
        $rows ??= collect($import->rows ?? [])->map(fn (array $row) => ['line' => $row['line'], 'data' => $row['data']])->all();
        $validated = $this->validateRows($import->type, $rows, $import->id);

        $import->update([
            'rows' => $validated,
            'row_count' => count($validated),
            'valid_count' => collect($validated)->where('errors', [])->count(),
            'errors' => collect($validated)->flatMap(fn (array $row) => collect($row['errors'])->map(fn (array $e) => ['line' => $row['line']] + $e))->values()->all(),
        ]);

        return $import;
    }

    /**
     * Validate every row.
     *
     * @param  list<array{line: int, data: array<string, string>}>  $rows
     * @return list<array{line: int, data: array<string, string>, errors: list<array{column: string, message: string}>, warnings: list<string>, action: string}>
     */
    public function validateRows(string $type, array $rows, ?int $importId = null): array
    {
        $pendingKeys = $this->pendingKeys($type, $importId);
        $seen = [];

        return collect($rows)->map(function (array $row) use ($type, $pendingKeys, &$seen): array {
            $result = $type === 'panchangam' ? $this->validatePanchangam($row['data']) : $this->validateFestival($row['data']);
            $key = $result['key'];

            if ($key !== null) {
                if (isset($seen[$key])) {
                    $result['errors'][] = ['column' => $type === 'panchangam' ? 'date' : 'region', 'message' => "Duplicate key in this file (same as line {$seen[$key]})."];
                } else {
                    $seen[$key] = $row['line'];
                }

                if (isset($pendingKeys[$key])) {
                    $result['errors'][] = ['column' => $type === 'panchangam' ? 'date' : 'region', 'message' => "Another pending import (#{$pendingKeys[$key]}) already contains this key."];
                }
            }

            return [
                'line' => $row['line'],
                'data' => $row['data'],
                'errors' => $result['errors'],
                'warnings' => $result['warnings'],
                'action' => $result['action'],
            ];
        })->values()->all();
    }

    /**
     * CSV template contents for a type.
     */
    public function template(string $type): string
    {
        $definition = self::TYPES[$type];

        return $this->toCsv([$definition['columns'], $definition['sample']]);
    }

    /**
     * Error report CSV for an import.
     */
    public function errorReport(DataImport $import): string
    {
        $lines = [['line', 'column', 'message']];

        foreach ($import->rows ?? [] as $row) {
            foreach ($row['errors'] as $error) {
                $lines[] = [$row['line'], $error['column'], $error['message']];
            }
        }

        return $this->toCsv($lines);
    }

    /**
     * Header row as uploaded (BOM removed, trimmed).
     *
     * @return list<string>
     */
    private function readHeaders(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '\\');
        fclose($handle);

        if (! is_array($header) || $header === [null]) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'The file is empty. Download the template to see the expected columns.');
        }

        return array_values(array_map(fn ($h) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header));
    }

    /**
     * Field mapping when every header is a template column and every required column is present; otherwise null.
     *
     * Files that cannot be mapped at all (required columns missing and nothing else to map, or
     * fewer columns than required fields) are refused with guidance.
     *
     * @param  list<string>  $headers
     * @return array<string, string|null>|null
     */
    private function exactMapping(string $type, array $headers): ?array
    {
        $definition = self::TYPES[$type];
        $normalized = array_map('strtolower', $headers);
        $missing = array_values(array_diff($definition['required'], $normalized));
        $unknown = array_values(array_diff(array_filter($normalized), $definition['columns']));

        if ($missing === [] && $unknown === []) {
            return collect($definition['columns'])->mapWithKeys(function (string $field) use ($headers, $normalized): array {
                $index = array_search($field, $normalized, true);

                return [$field => $index === false ? null : $headers[$index]];
            })->all();
        }

        if ($unknown === [] || count(array_filter($headers)) < count($definition['required'])) {
            throw DomainRuleException::because('VALIDATION_FAILED', trim(
                ($missing ? 'Missing columns: '.implode(', ', $missing).'. ' : '').
                'The file needs at least '.count($definition['required']).' columns. Use the downloadable template.'
            ));
        }

        return null;
    }

    /**
     * Auto-match template fields to file headers by normalised name ("City slug", "CITY_SLUG" and
     * "city" all match `city_slug`). Each header is suggested for at most one field.
     *
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    private function suggestMapping(string $type, array $headers): array
    {
        $normalize = fn (string $value): string => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
        $available = collect($headers)->filter()->mapWithKeys(fn (string $header) => [$header => $normalize($header)]);
        $mapping = [];

        foreach (self::TYPES[$type]['columns'] as $field) {
            $key = $normalize($field);
            $alias = $normalize((string) preg_replace('/_slug$/', '', $field));
            $match = $available->search($key, true);

            if ($match === false && $alias !== $key) {
                $match = $available->search($alias, true);
            }

            $mapping[$field] = $match === false ? null : (string) $match;

            if ($match !== false) {
                $available->forget($match);
            }
        }

        return $mapping;
    }

    /**
     * Refuse a mapping that leaves required fields unmapped, names unknown headers or reuses a header.
     *
     * @param  list<string>  $headers
     * @param  array<string, string|null>  $columns
     */
    private function assertMappingIsComplete(string $type, array $headers, array $columns): void
    {
        $unmapped = array_values(array_filter(self::TYPES[$type]['required'], fn (string $field) => blank($columns[$field] ?? null)));

        if ($unmapped !== []) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Choose a file column for every required field: '.implode(', ', $unmapped).'.');
        }

        $chosen = array_values(array_filter($columns));

        if (array_diff($chosen, $headers) !== []) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Choose columns that exist in the uploaded file.');
        }

        if (count($chosen) !== count(array_unique($chosen))) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Each file column can be mapped to one field only.');
        }
    }

    /**
     * Parse CSV rows into template fields using a field => header mapping.
     *
     * @param  list<string>  $headers
     * @param  array<string, string|null>  $columns
     * @return list<array{line: int, data: array<string, string>}>
     */
    private function parse(string $path, string $type, array $headers, array $columns): array
    {
        $handle = fopen($path, 'r');
        fgetcsv($handle, escape: '\\');
        $definition = self::TYPES[$type];
        $indexes = collect($definition['columns'])
            ->mapWithKeys(fn (string $field) => [$field => ($columns[$field] ?? null) === null ? false : array_search($columns[$field], $headers, true)])
            ->all();

        $rows = [];
        $line = 1;

        while (($values = fgetcsv($handle, escape: '\\')) !== false) {
            $line++;

            if ($values === [null] || implode('', array_map('trim', array_map('strval', $values))) === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);

                throw DomainRuleException::because('VALIDATION_FAILED', 'Imports are limited to '.self::MAX_ROWS.' rows. Split the file into smaller batches.');
            }

            $data = [];

            foreach ($indexes as $column => $index) {
                $data[$column] = $index === false ? '' : trim((string) ($values[$index] ?? ''));
            }

            $rows[] = ['line' => $line, 'data' => $data];
        }

        fclose($handle);

        if ($rows === []) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'The file has a header but no data rows.');
        }

        return $rows;
    }

    /**
     * Validate a Panchangam row.
     *
     * @param  array<string, string>  $data
     * @return array{errors: list<array{column: string, message: string}>, warnings: list<string>, action: string, key: ?string}
     */
    private function validatePanchangam(array $data): array
    {
        $errors = $this->requiredErrors('panchangam', $data);
        $warnings = [];
        $action = 'create';
        $date = $this->date($data['date']);

        if ($data['date'] !== '' && $date === null) {
            $errors[] = ['column' => 'date', 'message' => 'Use the YYYY-MM-DD date format.'];
        }

        $city = $data['city_slug'] !== '' ? $this->cities()->get($data['city_slug']) : null;

        if ($data['city_slug'] !== '' && $city === null) {
            $errors[] = ['column' => 'city_slug', 'message' => "Unknown city “{$data['city_slug']}”."];
        } elseif ($city !== null && ! $city->is_panchangam_supported) {
            $errors[] = ['column' => 'city_slug', 'message' => "{$city->name} is not a supported Panchangam city. Enable it in Settings → Locations first."];
        }

        if ($data['timezone'] !== '') {
            if (! in_array($data['timezone'], timezone_identifiers_list(), true)) {
                $errors[] = ['column' => 'timezone', 'message' => 'Use an IANA timezone such as Asia/Kolkata.'];
            } elseif ($city !== null && $city->timezone !== $data['timezone']) {
                $errors[] = ['column' => 'timezone', 'message' => "Timezone does not match {$city->name} ({$city->timezone})."];
            }
        }

        if ($date !== null && $data['weekday'] !== '' && strcasecmp($data['weekday'], $date->format('l')) !== 0) {
            $errors[] = ['column' => 'weekday', 'message' => "{$data['date']} is a {$date->format('l')}."];
        }

        foreach (['sunrise', 'sunset', 'moonrise'] as $column) {
            if ($data[$column] !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data[$column])) {
                $errors[] = ['column' => $column, 'message' => 'Use 24-hour HH:MM.'];
            }
        }

        foreach (['tithi', 'nakshatra', 'yoga', 'karana'] as $element) {
            $value = $data["{$element}_ends_at"];

            if ($value === '') {
                continue;
            }

            $endsAt = CarbonImmutable::createFromFormat('!Y-m-d H:i', $value);

            if ($endsAt === false || $endsAt->format('Y-m-d H:i') !== $value) {
                $errors[] = ['column' => "{$element}_ends_at", 'message' => 'Use YYYY-MM-DD HH:MM with the full date (transitions after midnight carry the next day’s date).'];
            } elseif ($date !== null && ($endsAt->lt($date) || $endsAt->gte($date->addDays(2)))) {
                $errors[] = ['column' => "{$element}_ends_at", 'message' => 'The transition must fall on this date or the following day.'];
            }
        }

        foreach (['rahu_kalam', 'yamagandam', 'gulika'] as $column) {
            if ($data[$column] !== '' && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/', $data[$column])) {
                $errors[] = ['column' => $column, 'message' => 'Use HH:MM-HH:MM, or leave blank when the source does not verify it.'];
            }
        }

        $key = $city && $date ? $city->id.'|'.$date->toDateString().'|'.strtolower($data['convention']) : null;

        if ($city && $date && $data['convention'] !== '') {
            $existing = PanchangamDay::query()->where('city_id', $city->id)->whereDate('date', $date->toDateString())->where('convention', $data['convention'])->first();

            if ($existing) {
                $action = 'new_version';
                $warnings[] = "Replaces the existing record (v{$existing->version}) with v".($existing->version + 1).' after reviewer approval.';
            }
        }

        return compact('errors', 'warnings', 'action', 'key');
    }

    /**
     * Validate a festival occurrence row.
     *
     * @param  array<string, string>  $data
     * @return array{errors: list<array{column: string, message: string}>, warnings: list<string>, action: string, key: ?string}
     */
    private function validateFestival(array $data): array
    {
        $errors = $this->requiredErrors('festival', $data);
        $festival = $data['festival_slug'] !== '' ? Festival::query()->where('slug', $data['festival_slug'])->first() : null;

        if ($data['festival_slug'] !== '' && $festival === null) {
            $errors[] = ['column' => 'festival_slug', 'message' => "Unknown festival “{$data['festival_slug']}”. Create the festival definition first."];
        }

        $year = ctype_digit($data['year']) ? (int) $data['year'] : null;

        if ($data['year'] !== '' && ($year === null || $year < 2000 || $year > 2100)) {
            $errors[] = ['column' => 'year', 'message' => 'Use a four-digit year.'];
        }

        $startsOn = $this->date($data['starts_on']);
        $endsOn = $this->date($data['ends_on']);

        if ($data['starts_on'] !== '' && $startsOn === null) {
            $errors[] = ['column' => 'starts_on', 'message' => 'Use the YYYY-MM-DD date format.'];
        } elseif ($startsOn && $year && (int) $startsOn->format('Y') !== $year) {
            $errors[] = ['column' => 'starts_on', 'message' => 'The start date must fall in the occurrence year (no rollover from another year).'];
        }

        if ($data['ends_on'] !== '' && $endsOn === null) {
            $errors[] = ['column' => 'ends_on', 'message' => 'Use the YYYY-MM-DD date format.'];
        } elseif ($startsOn && $endsOn && $endsOn->lt($startsOn)) {
            $errors[] = ['column' => 'ends_on', 'message' => 'The end date cannot be before the start date.'];
        }

        if ($data['source_url'] !== '' && filter_var($data['source_url'], FILTER_VALIDATE_URL) === false) {
            $errors[] = ['column' => 'source_url', 'message' => 'Enter a full URL including https://.'];
        }

        if ($data['source_checked_at'] !== '' && $this->date($data['source_checked_at']) === null) {
            $errors[] = ['column' => 'source_checked_at', 'message' => 'Use the YYYY-MM-DD date format.'];
        }

        if ($data['is_primary'] !== '' && ! in_array(strtolower($data['is_primary']), ['0', '1', 'true', 'false', 'yes', 'no'], true)) {
            $errors[] = ['column' => 'is_primary', 'message' => 'Use 1 or 0.'];
        }

        $key = $festival && $year ? $festival->id.'|'.$year.'|'.strtolower($data['region']).'|'.strtolower($data['convention']) : null;

        if ($festival && $year && $data['region'] !== '') {
            $exists = FestivalOccurrence::query()->where('festival_id', $festival->id)->where('year', $year)
                ->where('region', $data['region'])
                ->where(fn ($q) => $data['convention'] === '' ? $q->whereNull('convention')->orWhere('convention', '') : $q->where('convention', $data['convention']))
                ->exists();

            if ($exists) {
                $errors[] = ['column' => 'region', 'message' => 'An occurrence for this festival, year, region and convention already exists. Correct it in the content editor.'];
            }
        }

        return ['errors' => $errors, 'warnings' => [], 'action' => 'create', 'key' => $key];
    }

    /**
     * Create or version a Panchangam day from a valid row.
     *
     * @param  array<string, string>  $data
     */
    private function publishPanchangamRow(array $data, DataImport $import, User $reviewer): void
    {
        $city = $this->cities()->get($data['city_slug']);
        $date = $this->date($data['date']);
        // Stored in the same shape the public Panchangam page and the demo generator use:
        // limbs {name, ends_at: ISO-8601 with offset, next}; windows {kind, name, starts, ends}.
        $element = fn (string $name) => array_filter([
            'name' => $data[$name],
            'ends_at' => $data["{$name}_ends_at"]
                ? CarbonImmutable::createFromFormat('Y-m-d H:i', $data["{$name}_ends_at"], $data['timezone'])->toIso8601String()
                : null,
            'next' => $data["{$name}_next"] ?: null,
        ], fn ($v) => $v !== null);
        $windows = collect(['rahu_kalam' => 'Rahu kalam', 'yamagandam' => 'Yamagandam', 'gulika' => 'Gulika kalam'])
            ->filter(fn (string $label, string $column) => $data[$column] !== '')
            ->map(function (string $label, string $column) use ($data): array {
                [$start, $end] = array_map('trim', explode('-', $data[$column]));

                return ['kind' => 'inauspicious', 'name' => $label, 'starts' => $start.':00', 'ends' => $end.':00'];
            })->values()->all();

        $existing = PanchangamDay::query()->where('city_id', $city->id)->whereDate('date', $date->toDateString())->where('convention', $data['convention'])->first();

        $attributes = [
            'timezone' => $data['timezone'],
            'weekday' => $data['weekday'] ?: $date->format('l'),
            'sunrise' => $data['sunrise'] ?: null,
            'sunset' => $data['sunset'] ?: null,
            'moonrise' => $data['moonrise'] ?: null,
            'samvatsara' => $data['samvatsara'] ?: null,
            'ayana' => $data['ayana'] ?: null,
            'ritu' => $data['ritu'] ?: null,
            'masa' => $data['masa'] ?: null,
            'paksha' => $data['paksha'] ?: null,
            'tithi' => $element('tithi'),
            'nakshatra' => $element('nakshatra'),
            'yoga' => $element('yoga'),
            'karana' => $element('karana'),
            'windows' => $windows,
            'notes' => $data['notes'] ?: null,
            'source' => $data['source'],
            'source_rights' => $data['source_rights'],
            'status' => 'published',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'published_at' => now(),
            'data_import_id' => $import->id,
        ];

        if ($existing) {
            $existing->update($attributes + ['version' => $existing->version + 1]);

            return;
        }

        PanchangamDay::create($attributes + [
            'city_id' => $city->id,
            'date' => $date->toDateString(),
            'convention' => $data['convention'],
            'version' => 1,
        ]);
    }

    /**
     * Create a published occurrence from a valid row.
     *
     * @param  array<string, string>  $data
     */
    private function publishFestivalRow(array $data, DataImport $import, User $reviewer): void
    {
        $festival = Festival::query()->where('slug', $data['festival_slug'])->firstOrFail();

        $festival->occurrences()->create([
            'year' => (int) $data['year'],
            'region' => $data['region'],
            'convention' => $data['convention'] ?: null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?: null,
            'timing_note' => $data['timing_note'] ?: null,
            'is_primary' => in_array(strtolower($data['is_primary'] ?: '1'), ['1', 'true', 'yes'], true),
            'sources' => [array_filter([
                'label' => $data['source_label'],
                'url' => $data['source_url'],
                'checked_at' => $data['source_checked_at'] ?: null,
                'rights' => $data['source_rights'],
            ])],
            'status' => 'published',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'data_import_id' => $import->id,
        ]);
    }

    /**
     * Keys contained in other pending (staged or in review) imports of the same type.
     *
     * @return array<string, int>
     */
    private function pendingKeys(string $type, ?int $exceptId): array
    {
        $keys = [];

        DataImport::query()->where('type', $type)->whereIn('status', ['staged', 'in_review'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'rows', 'type'])
            ->each(function (DataImport $other) use (&$keys, $type): void {
                foreach ($other->rows ?? [] as $row) {
                    if ($row['errors'] !== []) {
                        continue;
                    }

                    $data = $row['data'];
                    $key = $type === 'panchangam'
                        ? (($city = $this->cities()->get($data['city_slug'])) ? $city->id.'|'.$data['date'].'|'.strtolower($data['convention']) : null)
                        : (($festival = Festival::query()->where('slug', $data['festival_slug'])->value('id')) ? $festival.'|'.(int) $data['year'].'|'.strtolower($data['region']).'|'.strtolower($data['convention']) : null);

                    if ($key !== null) {
                        $keys[$key] = $other->id;
                    }
                }
            });

        return $keys;
    }

    /**
     * Missing required values.
     *
     * @param  array<string, string>  $data
     * @return list<array{column: string, message: string}>
     */
    private function requiredErrors(string $type, array $data): array
    {
        return collect(self::TYPES[$type]['required'])
            ->filter(fn (string $column) => ($data[$column] ?? '') === '')
            ->map(fn (string $column) => ['column' => $column, 'message' => 'Required.'])
            ->values()->all();
    }

    /**
     * Strict Y-m-d parse.
     */
    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /**
     * Cities keyed by slug (memoized per request).
     *
     * @return Collection<string, City>
     */
    private function cities(): Collection
    {
        return once(fn () => City::query()->get()->keyBy('slug'));
    }

    /**
     * Build CSV text.
     *
     * @param  list<list<mixed>>  $lines
     */
    private function toCsv(array $lines): string
    {
        $handle = fopen('php://temp', 'r+');

        foreach ($lines as $line) {
            fputcsv($handle, $line, escape: '\\');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
