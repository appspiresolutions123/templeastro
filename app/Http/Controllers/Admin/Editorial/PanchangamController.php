<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\Permission;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\SavePanchangamDayRequest;
use App\Models\City;
use App\Models\PanchangamDay;
use App\Models\PanchangamDraft;
use App\Models\User;
use App\Services\Editorial\PanchangamDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manual Panchangam day editor (content.panchangam or content.edit) with reviewer publication
 * (content.review, never the author). CSV imports remain available under Imports.
 */
class PanchangamController extends Controller
{
    use FlashesToasts;

    /** Longest date range listed at once. */
    private const MAX_RANGE_DAYS = 92;

    /** Limb labels for diffs. */
    private const LIMB_LABELS = ['tithi' => 'Tithi', 'nakshatra' => 'Nakshatra', 'yoga' => 'Yoga', 'karana' => 'Karana'];

    public function __construct(private PanchangamDrafts $drafts) {}

    /**
     * Days by city and date range, with open drafts and missing dates.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->authorizeView($user);

        $cities = City::query()->where('is_panchangam_supported', true)->orderBy('sort')->orderBy('name')->get();
        $filters = $request->validate([
            'city' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(['published', 'draft', 'in_review', 'returned'])],
        ]);

        $city = $cities->firstWhere('id', (int) ($filters['city'] ?? 0)) ?? $cities->first();
        $timezone = $city?->timezone ?? 'Asia/Kolkata';
        $from = CarbonImmutable::parse($filters['from'] ?? now($timezone)->toDateString());
        $to = CarbonImmutable::parse($filters['to'] ?? $from->addDays(29)->toDateString());

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            $to = $from->addDays(self::MAX_RANGE_DAYS);
        }

        $status = $filters['status'] ?? null;
        $openStatuses = $status && $status !== 'published' ? [$status] : PanchangamDraft::OPEN;

        $drafts = $status === 'published' ? collect() : PanchangamDraft::query()
            ->with(['city:id,name', 'author:id,name'])
            ->whereIn('status', $openStatuses)
            ->when($city, fn (Builder $q) => $q->where('city_id', $city->id))
            ->orderByRaw("case status when 'in_review' then 0 when 'returned' then 1 else 2 end")
            ->orderBy('date')
            ->limit(50)
            ->get();

        $days = $city ? PanchangamDay::query()
            ->where('city_id', $city->id)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->when($status === 'published', fn (Builder $q) => $q->where('status', 'published'))
            ->orderBy('date')
            ->get() : collect();

        $openKeys = PanchangamDraft::query()->whereIn('status', PanchangamDraft::OPEN)
            ->when($city, fn (Builder $q) => $q->where('city_id', $city->id))
            ->get(['city_id', 'date', 'convention'])
            ->map(fn (PanchangamDraft $d) => $d->date->toDateString().'|'.$d->convention)
            ->flip();

        $published = $days->where('status', 'published')->map(fn (PanchangamDay $d) => $d->date->toDateString())->unique();
        $missing = collect(range(0, (int) $from->diffInDays($to)))
            ->map(fn (int $offset) => $from->addDays($offset)->toDateString())
            ->reject(fn (string $date) => $published->contains($date))
            ->values();

        return Inertia::render('admin/panchangam/Index', [
            'filters' => [
                'city' => $city ? (string) $city->id : '',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'status' => $status ?? '',
            ],
            'cities' => $cities->map(fn (City $c) => ['value' => (string) $c->id, 'label' => $c->name])->values(),
            'drafts' => $drafts->map(fn (PanchangamDraft $draft) => $this->draftRow($draft, $user))->values(),
            'days' => $days->map(fn (PanchangamDay $day) => [
                'id' => $day->id,
                'date' => $day->date->toDateString(),
                'weekday' => $day->weekday,
                'convention' => $day->convention,
                'tithi' => $day->tithi['name'] ?? null,
                'nakshatra' => $day->nakshatra['name'] ?? null,
                'status' => $day->status,
                'version' => $day->version,
                'origin' => $day->data_import_id ? 'Import' : ($day->reviewed_by ? 'Manual' : 'Generated'),
                'source' => $day->source,
                'reviewed_at' => $day->reviewed_at?->toIso8601String(),
                'has_open_draft' => $openKeys->has($day->date->toDateString().'|'.$day->convention),
            ])->values(),
            'missing' => $missing->take(40)->values(),
            'missingCount' => $missing->count(),
            'can' => [
                'edit' => $user->canEditContentType('panchangam'),
                'review' => $user->hasPermission(Permission::ReviewContent),
                'import' => $user->hasPermission(Permission::ManageImports),
            ],
            'counts' => [
                'in_review' => PanchangamDraft::query()->where('status', 'in_review')->count(),
                'mine' => PanchangamDraft::query()->where('author_id', $user->id)->whereIn('status', PanchangamDraft::EDITABLE)->count(),
            ],
        ]);
    }

    /**
     * Blank form, or the live day's values when one exists for the key.
     */
    public function create(Request $request): Response
    {
        $data = $request->validate([
            'city' => ['nullable', 'integer', Rule::exists('cities', 'id')],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'convention' => ['nullable', Rule::in(SavePanchangamDayRequest::CONVENTIONS)],
        ]);

        $city = City::query()->where('is_panchangam_supported', true)
            ->when($data['city'] ?? null, fn (Builder $q, int|string $id) => $q->whereKey($id))
            ->orderBy('sort')->first();
        $timezone = $city?->timezone ?? 'Asia/Kolkata';
        $date = $data['date'] ?? now($timezone)->toDateString();
        $convention = $data['convention'] ?? 'amanta';
        $live = $city ? $this->drafts->liveDay(['city_id' => $city->id, 'date' => $date, 'convention' => $convention]) : null;

        $values = $live
            ? $this->formValues($live->only($this->attributeKeys()), $city->id, $date, $convention)
            : $this->blankValues($city, $date, $convention);

        return $this->renderEditor($request->user(), null, $values, $live);
    }

    /**
     * Save a new draft (optionally submitting it for review).
     */
    public function store(SavePanchangamDayRequest $request): RedirectResponse
    {
        $draft = $this->drafts->save($this->key($request), $request->dayAttributes(), $request->user(), null, $request->validated('change_summary'));

        return $this->afterSave($request, $draft);
    }

    /**
     * Draft detail: editable for its author, reviewable by someone else.
     */
    public function show(Request $request, PanchangamDraft $draft): Response
    {
        $this->authorizeView($request->user());
        $draft->load(['city', 'author:id,name', 'reviewer:id,name']);
        $live = $this->drafts->liveDay(['city_id' => $draft->city_id, 'date' => $draft->date->toDateString(), 'convention' => $draft->convention]);

        return $this->renderEditor(
            $request->user(),
            $draft,
            $this->formValues($draft->data, $draft->city_id, $draft->date->toDateString(), $draft->convention),
            $live,
        );
    }

    /**
     * Update the author's draft.
     */
    public function update(SavePanchangamDayRequest $request, PanchangamDraft $draft): RedirectResponse
    {
        $draft = $this->drafts->save($this->key($request), $request->dayAttributes(), $request->user(), $draft, $request->validated('change_summary'));

        return $this->afterSave($request, $draft);
    }

    /**
     * Send the draft to review.
     */
    public function submit(Request $request, PanchangamDraft $draft): RedirectResponse
    {
        $this->drafts->submit($draft, $request->user());

        return $this->backWithToast('Submitted for review. Another reviewer must publish it.');
    }

    /**
     * Discard the author's draft.
     */
    public function destroy(Request $request, PanchangamDraft $draft): RedirectResponse
    {
        $this->drafts->discard($draft, $request->user());
        $this->toast('Draft discarded.');

        return to_route('admin.panchangam.index', ['city' => $draft->city_id]);
    }

    /**
     * Publish the reviewed draft.
     */
    public function publish(Request $request, PanchangamDraft $draft): RedirectResponse
    {
        $day = $this->drafts->publish($draft, $request->user());

        return $this->backWithToast("Published as version {$day->version}. The public Panchangam page now shows it.");
    }

    /**
     * Return the draft to its author.
     */
    public function returnToAuthor(Request $request, PanchangamDraft $draft): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']])['note'];
        $this->drafts->returnToAuthor($draft, $request->user(), $note);

        return $this->backWithToast('Returned to the author with your note.');
    }

    /**
     * Viewing needs drafting or reviewing rights.
     */
    private function authorizeView(User $user): void
    {
        abort_unless($user->canEditContentType('panchangam') || $user->hasPermission(Permission::ReviewContent), 403);
    }

    /**
     * Toast and redirect after saving, submitting when asked.
     */
    private function afterSave(SavePanchangamDayRequest $request, PanchangamDraft $draft): RedirectResponse
    {
        if ($request->boolean('submit_for_review')) {
            $this->drafts->submit($draft, $request->user());
            $this->toast("Draft v{$draft->version} submitted for review. Another reviewer must publish it.");
        } else {
            $this->toast("Draft v{$draft->version} saved. Submit it for review when it is complete.");
        }

        return to_route('admin.panchangam.show', $draft);
    }

    /**
     * Unique key of a day from the request.
     *
     * @return array{city_id: int, date: string, convention: string}
     */
    private function key(SavePanchangamDayRequest $request): array
    {
        return [
            'city_id' => (int) $request->validated('city_id'),
            'date' => (string) $request->validated('date'),
            'convention' => (string) $request->validated('convention'),
        ];
    }

    /**
     * Shared editor page.
     *
     * @param  array<string, mixed>  $values
     */
    private function renderEditor(User $user, ?PanchangamDraft $draft, array $values, ?PanchangamDay $live): Response
    {
        $isAuthor = $draft === null || $draft->author_id === $user->id;

        return Inertia::render('admin/panchangam/Edit', [
            'draft' => $draft ? [
                ...$this->draftRow($draft, $user),
                'review_note' => $draft->review_note,
                'reviewer' => $draft->reviewer?->name,
                'reviewed_at' => $draft->reviewed_at?->toIso8601String(),
                'submitted_at' => $draft->submitted_at?->toIso8601String(),
            ] : null,
            'values' => $values,
            'live' => $live ? [
                'id' => $live->id,
                'status' => $live->status,
                'version' => $live->version,
                'source' => $live->source,
                'reviewed_at' => $live->reviewed_at?->toIso8601String(),
                'public_url' => $live->status === 'published' && $live->city
                    ? route('panchangam.show', ['locale' => 'en', 'city' => $live->city->slug, 'date' => $live->date->toDateString()])
                    : null,
            ] : null,
            'diff' => $draft ? $this->diffRows($live, $draft->data) : [],
            'cities' => City::query()->where('is_panchangam_supported', true)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (City $c) => ['value' => $c->id, 'label' => $c->name, 'timezone' => $c->timezone])->values(),
            'conventions' => collect(SavePanchangamDayRequest::CONVENTIONS)->map(fn (string $c) => ['value' => $c, 'label' => ucfirst($c)])->values(),
            'can' => [
                'edit' => $user->canEditContentType('panchangam') && $isAuthor && ($draft === null || in_array($draft->status, PanchangamDraft::EDITABLE, true)),
                'review' => $draft !== null && $user->hasPermission(Permission::ReviewContent) && $draft->author_id !== $user->id && $draft->status === 'in_review',
                'is_author' => $draft !== null && $draft->author_id === $user->id,
            ],
        ]);
    }

    /**
     * List row for a draft.
     *
     * @return array<string, mixed>
     */
    private function draftRow(PanchangamDraft $draft, User $viewer): array
    {
        return [
            'id' => $draft->id,
            'city' => $draft->city?->name,
            'city_id' => $draft->city_id,
            'date' => $draft->date->toDateString(),
            'convention' => $draft->convention,
            'version' => $draft->version,
            'status' => $draft->status,
            'status_label' => match ($draft->status) {
                'in_review' => 'In review',
                'returned' => 'Returned',
                'published' => 'Published',
                'discarded' => 'Discarded',
                default => 'Draft',
            },
            'author' => $draft->author?->name,
            'is_mine' => $draft->author_id === $viewer->id,
            'is_update' => $draft->panchangam_day_id !== null,
            'tithi' => $draft->data['tithi']['name'] ?? null,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ];
    }

    /**
     * panchangam_days columns held in a draft.
     *
     * @return list<string>
     */
    private function attributeKeys(): array
    {
        return ['timezone', 'weekday', 'sunrise', 'sunset', 'moonrise', 'samvatsara', 'ayana', 'ritu', 'masa', 'paksha',
            'tithi', 'nakshatra', 'yoga', 'karana', 'windows', 'notes', 'source', 'source_rights'];
    }

    /**
     * Stored attributes → form values (local HH:MM and YYYY-MM-DDTHH:MM).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function formValues(array $data, int $cityId, string $date, string $convention): array
    {
        $timezone = (string) ($data['timezone'] ?? 'Asia/Kolkata');
        $clock = fn (mixed $value) => filled($value) ? substr((string) $value, 0, 5) : '';
        $limb = fn (mixed $value) => [
            'name' => (string) ($value['name'] ?? ''),
            'ends_at' => filled($value['ends_at'] ?? null) ? CarbonImmutable::parse($value['ends_at'])->setTimezone($timezone)->format('Y-m-d\TH:i') : '',
            'next' => (string) ($value['next'] ?? ''),
        ];

        return [
            'city_id' => $cityId,
            'date' => $date,
            'convention' => $convention,
            'timezone' => $timezone,
            'weekday' => (string) ($data['weekday'] ?? ''),
            'sunrise' => $clock($data['sunrise'] ?? null),
            'sunset' => $clock($data['sunset'] ?? null),
            'moonrise' => $clock($data['moonrise'] ?? null),
            'samvatsara' => (string) ($data['samvatsara'] ?? ''),
            'ayana' => (string) ($data['ayana'] ?? ''),
            'ritu' => (string) ($data['ritu'] ?? ''),
            'masa' => (string) ($data['masa'] ?? ''),
            'paksha' => (string) ($data['paksha'] ?? ''),
            'tithi' => $limb($data['tithi'] ?? []),
            'nakshatra' => $limb($data['nakshatra'] ?? []),
            'yoga' => $limb($data['yoga'] ?? []),
            'karana' => $limb($data['karana'] ?? []),
            'windows' => collect($data['windows'] ?? [])->map(fn (array $w) => [
                'kind' => (string) ($w['kind'] ?? 'inauspicious'),
                'name' => (string) ($w['name'] ?? ''),
                'starts' => $clock($w['starts'] ?? null),
                'ends' => $clock($w['ends'] ?? null),
                'note' => (string) ($w['note'] ?? ''),
            ])->values()->all(),
            'notes' => (string) ($data['notes'] ?? ''),
            'source' => (string) ($data['source'] ?? ''),
            'source_rights' => (string) ($data['source_rights'] ?? ''),
        ];
    }

    /**
     * Empty form for a new day, with the standard daily windows ready to fill.
     *
     * @return array<string, mixed>
     */
    private function blankValues(?City $city, string $date, string $convention): array
    {
        $timezone = $city?->timezone ?? 'Asia/Kolkata';
        $values = $this->formValues(['timezone' => $timezone], (int) $city?->id, $date, $convention);
        $values['weekday'] = CarbonImmutable::parse($date, $timezone)->format('l');
        $values['windows'] = collect(['Rahu kalam', 'Yamagandam', 'Gulika kalam'])
            ->map(fn (string $name) => ['kind' => 'inauspicious', 'name' => $name, 'starts' => '', 'ends' => '', 'note' => ''])
            ->all();

        return $values;
    }

    /**
     * Reviewer diff between the live day and the draft, formatted for reading.
     *
     * @param  array<string, mixed>  $proposed
     * @return list<array{field: string, label: string, before: mixed, after: mixed, changed: bool}>
     */
    private function diffRows(?PanchangamDay $live, array $proposed): array
    {
        $before = $live?->only($this->attributeKeys()) ?? [];

        return collect($this->attributeKeys())->map(function (string $key) use ($before, $proposed): array {
            $a = $this->display($key, $before[$key] ?? null);
            $b = $this->display($key, $proposed[$key] ?? null);

            return [
                'field' => $key,
                'label' => self::LIMB_LABELS[$key] ?? str($key)->replace('_', ' ')->ucfirst()->toString(),
                'before' => $a,
                'after' => $b,
                'changed' => json_encode($a) !== json_encode($b),
            ];
        })->values()->all();
    }

    /**
     * Readable value for a Panchangam attribute.
     */
    private function display(string $key, mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (isset(self::LIMB_LABELS[$key]) && is_array($value)) {
            $ends = filled($value['ends_at'] ?? null) ? ' until '.CarbonImmutable::parse($value['ends_at'])->format('j M Y, H:i (P)') : '';
            $next = filled($value['next'] ?? null) ? ' → '.$value['next'] : '';

            return ($value['name'] ?? '—').$ends.$next;
        }

        if ($key === 'windows' && is_array($value)) {
            return collect($value)->map(fn (array $w) => sprintf('%s (%s) %s–%s%s', $w['name'] ?? '', $w['kind'] ?? '', substr((string) ($w['starts'] ?? ''), 0, 5), substr((string) ($w['ends'] ?? ''), 0, 5), filled($w['note'] ?? null) ? ' · '.$w['note'] : ''))->all();
        }

        if (in_array($key, ['sunrise', 'sunset', 'moonrise'], true)) {
            return substr((string) $value, 0, 5);
        }

        return $value;
    }
}
