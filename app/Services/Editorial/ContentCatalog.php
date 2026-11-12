<?php

namespace App\Services\Editorial;

use App\Enums\ContentStatus;
use App\Models\Article;
use App\Models\City;
use App\Models\ContentVersion;
use App\Models\Festival;
use App\Models\HelpArticle;
use App\Models\Page;
use App\Models\PolicyVersion;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Content\ContentTypes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Unified view over the editorial content types (AD S10–S12): list, editor values, readiness and diffs.
 */
class ContentCatalog
{
    /**
     * Days after which a record is due for a freshness review, per type (PRD section 22).
     *
     * @var array<string, int>
     */
    public const REVIEW_DAYS = ['temple' => 90, 'article' => 180, 'help' => 365, 'page' => 365];

    /**
     * Paginated, filtered list across all content types.
     *
     * `mine` holds the viewer's user id to keep only records with their own draft or returned version.
     * `$sort` is a validated column key (`title`, `type`, `status`, `updated`), "-" prefixed for descending.
     *
     * @param  array{type?: ?string, status?: ?string, locale?: ?string, review?: ?string, search?: ?string, mine?: ?int}  $filters
     * @param  list<string>|null  $allowedTypes  Types the viewer may see (scoped contributors); null means all.
     * @return LengthAwarePaginator<int, object>
     */
    public function paginate(array $filters, int $perPage = 20, ?array $allowedTypes = null, string $sort = ''): LengthAwarePaginator
    {
        $types = array_values(array_intersect(
            filled($filters['type'] ?? null) ? [$filters['type']] : array_keys(ContentTypes::editorial()),
            $allowedTypes ?? array_keys(ContentTypes::editorial()),
        ));

        if ($types === []) {
            abort(403);
        }

        $union = null;

        foreach ($types as $type) {
            $query = $this->baseQuery($type, $filters);
            $union = $union ? $union->unionAll($query) : $query;
        }

        $query = DB::query()->fromSub($union, 'c');
        $column = ['title' => 'title', 'type' => 'type', 'status' => 'status', 'updated' => 'updated_at'][ltrim($sort, '-')] ?? null;

        if ($column !== null) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * List rows decorated with pending version info, per type.
     *
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    public function decorate(Collection $rows): array
    {
        $pending = ContentVersion::query()
            ->whereIn('status', [ContentStatus::Draft, ContentStatus::Returned, ContentStatus::InReview, ContentStatus::Scheduled])
            ->where(function ($query) use ($rows): void {
                foreach ($rows->groupBy('type') as $type => $items) {
                    $query->orWhere(fn ($q) => $q->where('versionable_type', $this->morphClass($type))->whereIn('versionable_id', $items->pluck('id')));
                }
            })
            ->get(['versionable_type', 'versionable_id', 'status', 'locale'])
            ->groupBy(fn (ContentVersion $v) => $v->versionable_type.':'.$v->versionable_id);

        $occurrences = DB::table('festival_occurrences')
            ->whereIn('festival_id', $rows->where('type', 'festival')->pluck('id'))
            ->selectRaw('festival_id, count(*) as total, sum(case when status = ? then 1 else 0 end) as published', ['published'])
            ->groupBy('festival_id')->get()->keyBy('festival_id');

        return $rows->map(function (object $row) use ($pending, $occurrences): array {
            $versions = $pending->get($this->morphClass($row->type).':'.$row->id, collect());
            $translations = is_string($row->translations) ? json_decode($row->translations, true) : null;

            return [
                'key' => $row->type.'-'.$row->id,
                'type' => $row->type,
                'type_label' => ContentTypes::get($row->type)['label'],
                'id' => (int) $row->id,
                'title' => $row->title,
                'slug' => $row->slug,
                'status' => $row->status,
                'version' => $row->version ? (int) $row->version : null,
                'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->toIso8601String() : null,
                'checked_at' => $row->checked_at ? Carbon::parse($row->checked_at)->toIso8601String() : null,
                'review_due' => $this->isReviewDue($row->type, $row->checked_at, $row->status),
                'telugu' => (bool) ($translations['te']['approved'] ?? false),
                'pending' => $versions->map(fn (ContentVersion $v) => ['status' => $v->status->value, 'label' => $v->status->label(), 'locale' => $v->locale])->values()->all(),
                'occurrences' => $row->type === 'festival' ? [
                    'total' => (int) ($occurrences[$row->id]->total ?? 0),
                    'published' => (int) ($occurrences[$row->id]->published ?? 0),
                ] : null,
            ];
        })->all();
    }

    /**
     * Whether a record is past its freshness review window.
     */
    public function isReviewDue(string $type, mixed $checkedAt, string $status): bool
    {
        if ($status !== 'published' || ! isset(self::REVIEW_DAYS[$type])) {
            return false;
        }

        return $checkedAt === null || Carbon::parse($checkedAt)->lt(now()->subDays(self::REVIEW_DAYS[$type]));
    }

    /**
     * Resolve a model by type key and id.
     */
    public function find(string $type, int $id): Model
    {
        $class = ContentTypes::get($type)['model'];

        return $class::query()->findOrFail($id);
    }

    /**
     * Morph class for a type key.
     */
    public function morphClass(string $type): string
    {
        $class = ContentTypes::get($type)['model'];

        return (new $class)->getMorphClass();
    }

    /**
     * Current live values of the editable fields for a locale.
     *
     * @return array<string, mixed>
     */
    public function liveValues(Model $model, string $locale = 'en'): array
    {
        $definition = ContentTypes::get((string) ContentTypes::keyFor($model));

        if ($locale === 'en') {
            $values = [];

            foreach ($definition['fields'] as $field) {
                $values[$field] = $model->getAttribute($field);
            }

            return $values;
        }

        $variant = $model->getAttribute('translations')[$locale] ?? [];

        return Arr::only(is_array($variant) ? $variant : [], $definition['translatable']);
    }

    /**
     * Field-level comparison between the live record and a version's data.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{field: string, label: string, before: mixed, after: mixed, changed: bool}>
     */
    public function diff(Model $model, array $data, string $locale): array
    {
        $live = $this->liveValues($model, $locale);
        $definition = ContentTypes::get((string) ContentTypes::keyFor($model));
        $fields = $locale === 'en' ? $definition['fields'] : $definition['translatable'];
        $rows = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data) && ! array_key_exists($field, $live)) {
                continue;
            }

            $before = $live[$field] ?? null;
            $after = $data[$field] ?? null;
            $changed = $this->normalise($before) !== $this->normalise($after);

            if (preg_match('/^related_(\w+)_ids$/', $field, $match) === 1) {
                $before = $this->relatedTitles($match[1], $before);
                $after = $this->relatedTitles($match[1], $after);
            }

            // Show the city by name rather than its id.
            if ($field === 'city_id') {
                $cities = City::query()->whereIn('id', array_filter([(int) $before, (int) $after]))->pluck('name', 'id');
                $before = $before ? (string) ($cities[(int) $before] ?? "#{$before}") : null;
                $after = $after ? (string) ($cities[(int) $after] ?? "#{$after}") : null;
            }

            $rows[] = [
                'field' => $field,
                'label' => $field === 'city_id' ? 'City' : Str::of($field)->replace('_', ' ')->ucfirst()->toString(),
                'before' => $before,
                'after' => $after,
                'changed' => $changed,
            ];
        }

        return $rows;
    }

    /**
     * Show curated cross-link ids as readable titles in diffs, keeping the stored order.
     *
     * @return list<string>|mixed
     */
    private function relatedTitles(string $kind, mixed $ids): mixed
    {
        if (! is_array($ids) || $ids === []) {
            return $ids;
        }

        [$class, $column] = match ($kind) {
            'temple' => [Temple::class, 'name'],
            'festival' => [Festival::class, 'name'],
            'article' => [Article::class, 'title'],
            'service' => [Service::class, 'title'],
            default => [null, null],
        };

        if ($class === null) {
            return $ids;
        }

        $titles = $class::query()->whereIn('id', $ids)->pluck($column, 'id');

        return array_values(array_map(fn ($id) => (string) ($titles[(int) $id] ?? "#{$id} (removed)"), $ids));
    }

    /**
     * Problems that block submitting English content for review (publication checklist).
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function readinessIssues(string $type, array $data, string $locale = 'en'): array
    {
        $title = ContentTypes::get($type)['title'];
        $issues = [];

        if (blank($data[$title] ?? null)) {
            $issues[] = 'A title is required.';
        }

        if ($locale !== 'en') {
            return $issues;
        }

        $sources = collect($data['sources'] ?? [])->filter(fn ($s) => filled($s['label'] ?? null) && filled($s['url'] ?? null));

        $typeIssues = match ($type) {
            'temple' => [
                $sources->isEmpty() ? 'Add at least one source with a label and URL.' : null,
                blank($data['deity'] ?? null) ? 'Deity is required.' : null,
                blank($data['city_id'] ?? null) ? 'Choose a city.' : null,
                blank($data['introduction'] ?? null) ? 'Write an introduction.' : null,
                filled($data['official_url'] ?? null) && ! ($data['official_url_verified'] ?? false) ? 'Verify the official URL or remove it.' : null,
            ],
            'festival' => [
                blank($data['summary'] ?? null) ? 'A summary is required.' : null,
                blank($data['significance'] ?? null) ? 'Describe the significance.' : null,
            ],
            'placement' => [],
            'page' => [
                blank($data['summary'] ?? null) ? 'A summary is required.' : null,
                blank($data['body'] ?? null) ? 'The body is required.' : null,
            ],
            'article' => [
                blank($data['summary'] ?? null) ? 'A summary is required.' : null,
                empty($data['body'] ?? []) ? 'Add at least one body block.' : null,
                empty($data['references'] ?? []) ? 'Add at least one reference.' : null,
                blank($data['rights']['holder'] ?? null) || blank($data['rights']['license'] ?? null) ? 'Record the rights holder and licence.' : null,
            ],
            default => [
                blank($data['body'] ?? null) ? 'The body is required.' : null,
            ],
        };

        return array_values(array_merge($issues, array_filter($typeIssues)));
    }

    /**
     * Create the base record for a type in draft status.
     *
     * @param  array<string, mixed>  $data
     */
    public function createBase(string $type, array $data, User $author): Model
    {
        return match ($type) {
            'temple' => Temple::create([
                'name' => $data['title'],
                'slug' => $this->uniqueSlug(Temple::class, $data['title']),
                'deity' => $data['deity'],
                'city_id' => $data['city_id'],
                'status' => 'draft',
            ]),
            'festival' => Festival::create([
                'name' => $data['title'],
                'slug' => $this->uniqueSlug(Festival::class, $data['title']),
                'status' => 'draft',
            ]),
            'article' => Article::create([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug(Article::class, $data['title']),
                'library_category_id' => $data['library_category_id'],
                'type' => $data['article_type'] ?? 'article',
                'body' => [],
                'status' => 'draft',
            ]),
            'help' => HelpArticle::create([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug(HelpArticle::class, $data['title']),
                'category' => $data['category'],
                'body' => '',
                'status' => 'draft',
            ]),
            'page' => Page::create([
                'title' => $data['title'],
                'slug' => $data['slug'],
                'body' => '',
                'status' => 'draft',
            ]),
            'policy' => $this->newPolicyDraft($data['slug'], $author),
            default => abort(404),
        };
    }

    /**
     * Start a new draft policy version, copying the latest text for the slug.
     */
    public function newPolicyDraft(string $slug, User $author): PolicyVersion
    {
        $latest = PolicyVersion::query()->where('slug', $slug)->orderByDesc('version')->first();

        return PolicyVersion::create([
            'type' => $latest->type ?? Str::snake(str_replace('-', '_', $slug)),
            'slug' => $slug,
            'title' => $latest->title ?? Str::of($slug)->replace('-', ' ')->title()->toString(),
            'version' => (int) ($latest->version ?? 0) + 1,
            'body' => $latest->body ?? '',
            'summary' => $latest?->summary,
            'rules' => $latest?->rules,
            'status' => 'draft',
            'created_by' => $author->id,
        ]);
    }

    /**
     * Base query for one type with list filters applied.
     *
     * @param  array<string, mixed>  $filters
     */
    private function baseQuery(string $type, array $filters): Builder
    {
        $definition = ContentTypes::get($type);
        $table = (new $definition['model'])->getTable();
        $title = $definition['title'];
        $checked = match ($type) {
            'temple' => 'last_checked_at',
            'article', 'help', 'page' => 'reviewed_at',
            'policy' => 'approved_at',
            default => null,
        };

        $query = DB::table($table)->select([
            DB::raw("'{$type}' as type"),
            "{$table}.id",
            DB::raw("{$table}.{$title} as title"),
            "{$table}.slug",
            "{$table}.status",
            "{$table}.updated_at",
            DB::raw($checked ? "{$table}.{$checked} as checked_at" : 'null as checked_at'),
            DB::raw($type === 'policy' ? "{$table}.version as version" : 'null as version'),
            "{$table}.translations",
        ]);

        if ($type === 'policy') {
            $query->whereIn('id', DB::table('policy_versions')->selectRaw('max(id)')->groupBy('slug'));
        }

        if (filled($search = $filters['search'] ?? null)) {
            $query->where(fn (Builder $q) => $q->where($title, 'like', "%{$search}%")->orWhere('slug', 'like', '%'.Str::slug($search).'%'));
        }

        $status = $filters['status'] ?? null;

        if (in_array($status, ['draft', 'published', 'archived', 'superseded'], true)) {
            $query->where('status', $status);
        } elseif (in_array($status, ['in_review', 'returned', 'scheduled'], true)) {
            $query->whereExists(fn (Builder $q) => $q->from('content_versions')
                ->whereColumn('content_versions.versionable_id', "{$table}.id")
                ->where('content_versions.versionable_type', $this->morphClass($type))
                ->where('content_versions.status', $status));
        }

        if (($filters['locale'] ?? null) === 'te') {
            $query->where('translations->te->approved', true);
        } elseif (($filters['locale'] ?? null) === 'te_missing') {
            $query->where(fn (Builder $q) => $q->whereNull('translations->te->approved')->orWhere('translations->te->approved', false));
        }

        if (filled($mine = $filters['mine'] ?? null)) {
            $query->whereExists(fn (Builder $q) => $q->from('content_versions')
                ->whereColumn('content_versions.versionable_id', "{$table}.id")
                ->where('content_versions.versionable_type', $this->morphClass($type))
                ->where('content_versions.author_id', (int) $mine)
                ->whereIn('content_versions.status', [ContentStatus::Draft->value, ContentStatus::Returned->value]));
        }

        if (($filters['review'] ?? null) === 'due') {
            if (! isset(self::REVIEW_DAYS[$type])) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('status', 'published')
                    ->where(fn (Builder $q) => $q->whereNull($checked)->orWhere($checked, '<', now()->subDays(self::REVIEW_DAYS[$type])));
            }
        }

        return $query;
    }

    /**
     * Unique slug for a model class.
     *
     * @param  class-string<Model>  $class
     */
    private function uniqueSlug(string $class, string $title): string
    {
        $base = Str::slug($title) ?: 'untitled';
        $slug = $base;
        $i = 2;

        while ($class::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Comparable representation of a field value.
     */
    private function normalise(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return is_array($value) ? (string) json_encode($value) : trim((string) $value);
    }
}
