<?php

namespace App\Http\Controllers\Account;

use App\Enums\FamilyDateKind;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ParticipantRequest;
use App\Models\SavedItem;
use App\Models\Service;
use App\Services\Ecosystem\FamilyHub;
use App\Services\Ecosystem\LunarDates;
use App\Services\Ecosystem\SavedItems;
use App\Services\Reminders\ReminderSubscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My family hub: family members, family dates, one timeline and saved items.
 */
class FamilyController extends Controller
{
    /**
     * Sections of the hub, in tab order.
     *
     * @var list<string>
     */
    private const TABS = ['upcoming', 'members', 'dates', 'saved'];

    /**
     * Timeline filters ("festival" also covers festivals with a reminder set).
     *
     * @var list<string>
     */
    private const TIMELINE_KINDS = ['booking', 'family', 'festival'];

    /**
     * Show the family hub. The query string picks the section and narrows its list:
     * `show` (timeline kind), `q` (search members, dates or saved items), `kind` (family date type)
     * and `type` (saved item type). Unknown values are ignored.
     */
    public function __invoke(Request $request, FamilyHub $hub, SavedItems $saved, LunarDates $lunar, ReminderSubscriptions $reminders): Response
    {
        $user = $request->user();
        $filters = $this->filters($request);

        $timeline = collect($hub->timeline($user));
        $members = collect($hub->members($user));
        $dates = collect($hub->dates($user));
        $savedItems = collect($saved->listFor($user));

        return Inertia::render('account/Family', [
            'filters' => $filters,
            'counts' => [
                'upcoming' => $timeline->count(),
                'members' => $members->count(),
                'dates' => $dates->count(),
                'saved' => $savedItems->count(),
                'timeline' => collect(self::TIMELINE_KINDS)->mapWithKeys(fn (string $kind) => [$kind => $timeline->filter(fn (array $item) => $this->timelineGroup($item['kind']) === $kind)->count()]),
                'kinds' => $dates->countBy('kind'),
                'types' => $savedItems->countBy('type'),
            ],
            'timeline' => $timeline
                ->when($filters['show'], fn ($items, string $show) => $items->filter(fn (array $item) => $this->timelineGroup($item['kind']) === $show))
                ->values(),
            'members' => $members
                ->when($filters['tab'] === 'members' && $filters['q'], fn ($items) => $items->filter(fn (array $member) => $this->matches($filters['q'], $member['display_name'], $member['relation'], $member['birth_place'])))
                ->values(),
            'allMembers' => $members->map(fn (array $member) => ['id' => $member['id'], 'display_name' => $member['display_name']])->values(),
            'dates' => $dates
                ->when($filters['kind'], fn ($items, string $kind) => $items->where('kind', $kind))
                ->when($filters['tab'] === 'dates' && $filters['q'], fn ($items) => $items->filter(fn (array $date) => $this->matches($filters['q'], $date['label'], $date['member'], $date['tithi_note'])))
                ->values(),
            'saved' => $savedItems
                ->when($filters['type'], fn ($items, string $type) => $items->where('type', $type))
                ->when($filters['tab'] === 'saved' && $filters['q'], fn ($items) => $items->filter(fn (array $item) => $this->matches($filters['q'], $item['title'], $item['meta'])))
                ->values(),
            'quickServices' => $this->quickServices(),
            'kinds' => collect(FamilyDateKind::cases())->map(fn (FamilyDateKind $kind) => ['value' => $kind->value, 'label' => __($kind->label())])->values(),
            'relations' => ParticipantRequest::RELATIONS,
            'lunarOptions' => $lunar->options(),
            'dateReminders' => (object) $reminders->familyDateStatuses($user),
            'reminderConsent' => [
                'granted' => $reminders->hasConsent($user),
                'updated_at' => $reminders->consentUpdatedAt($user),
            ],
        ]);
    }

    /**
     * Sanitised hub filters.
     *
     * @return array{tab: string, show: string|null, q: string|null, kind: string|null, type: string|null}
     */
    private function filters(Request $request): array
    {
        $search = Str::limit(trim((string) $request->query('q')), 80, '');

        return [
            'tab' => in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'upcoming',
            'show' => in_array($request->query('show'), self::TIMELINE_KINDS, true) ? (string) $request->query('show') : null,
            'q' => $search === '' ? null : $search,
            'kind' => FamilyDateKind::tryFrom((string) $request->query('kind'))?->value,
            'type' => array_key_exists((string) $request->query('type'), SavedItem::TYPES) ? (string) $request->query('type') : null,
        ];
    }

    /**
     * Timeline filter group for a timeline item kind.
     */
    private function timelineGroup(string $kind): string
    {
        return $kind === 'reminder' ? 'festival' : $kind;
    }

    /**
     * Case-insensitive match of a search term against any of the given values.
     */
    private function matches(string $term, ?string ...$values): bool
    {
        return collect($values)->filter()->contains(fn (string $value) => Str::contains($value, $term, ignoreCase: true));
    }

    /**
     * A few bookable offers for one-tap "book for this person" links (birth details prefill astrology).
     *
     * @return list<array{id: int, title: string, domain: string, requires_birth_details: bool}>
     */
    private function quickServices(): array
    {
        $astrology = Service::query()->published()->where('domain', ServiceDomain::Astrology)
            ->orderByDesc('requires_birth_details')->orderByDesc('is_featured')->orderBy('title')->limit(2)->get();
        $poojas = Service::query()->published()->where('domain', ServiceDomain::Pooja)
            ->orderByDesc('is_featured')->orderBy('title')->limit(3)->get();

        return $poojas->merge($astrology)->map(fn (Service $service) => [
            'id' => $service->id,
            'title' => (string) $service->translated('title'),
            'domain' => $service->domain->value,
            'requires_birth_details' => (bool) $service->requires_birth_details,
        ])->values()->all();
    }
}
