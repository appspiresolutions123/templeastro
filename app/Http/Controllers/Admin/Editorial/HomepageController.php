<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\ContentStatus;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\SaveHomepageSectionRequest;
use App\Models\Article;
use App\Models\AuditEvent;
use App\Models\ContentPlacement;
use App\Models\ContentVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use App\Services\Content\ContentPublisher;
use App\Services\Content\HomepageSections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Homepage: section text, images, background videos and featured items (reviewed), plus
 * order and visibility.
 */
class HomepageController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private ContentPublisher $publisher) {}

    /**
     * Section list with live values and pending versions.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('admin/homepage/Index', [
            'sections' => HomepageSections::admin(),
            'options' => [
                'poojas' => Service::query()->published()->where('domain', ServiceDomain::Pooja)->orderBy('title')->get(['id', 'title'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->title]),
                'temples' => Temple::query()->published()->with('city')->orderBy('name')->get()->map(fn ($t) => ['value' => $t->id, 'label' => $t->name.' · '.$t->city?->name]),
                'articles' => Article::query()->published()->orderBy('title')->get(['id', 'title'])->map(fn ($a) => ['value' => $a->id, 'label' => $a->title]),
                'astrologers' => Provider::query()->bookable()->where('type', ProviderType::Astrologer)->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name]),
            ],
            'videos' => HomepageSections::videos(),
            'can' => [
                'review' => $request->user()->can('content.review'),
            ],
        ]);
    }

    /**
     * Save the editor's draft for one locale of a section.
     */
    public function update(SaveHomepageSectionRequest $request, string $section): RedirectResponse
    {
        $placement = $this->placement($section);
        $data = $request->validated();
        $locale = $data['locale'];

        if ($locale === 'en') {
            $settings = array_merge($placement->settings ?? [], [
                'eyebrow' => $data['eyebrow'] ?? null,
                'image' => $data['image'] ?? null,
            ]);

            if (array_key_exists('video', $data)) {
                $settings['video'] = $data['video'] ?? '';
            }

            if (array_key_exists('words', $data)) {
                $settings['words'] = array_values(array_filter($data['words'] ?? []));
            }

            $payload = [
                'title' => $data['title'],
                'subtitle' => $data['subtitle'] ?? null,
                'settings' => $settings,
                'items' => array_values($data['items'] ?? $placement->items ?? []),
            ];
        } else {
            $payload = array_filter([
                'title' => $data['title'] ?? null,
                'subtitle' => $data['subtitle'] ?? null,
                'eyebrow' => $data['eyebrow'] ?? null,
            ], fn ($value) => filled($value));
        }

        $version = $this->publisher->saveDraft($placement, $payload, $request->user(), $locale, $data['change_summary'] ?? null);

        if ($request->boolean('send_for_review')) {
            $this->publisher->submit($version, $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to the review queue. Another reviewer must approve it before it goes live.']);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved.']);
        }

        return to_route('admin.homepage.index');
    }

    /**
     * Submit an existing draft for review.
     */
    public function submit(Request $request, ContentVersion $version): RedirectResponse
    {
        abort_unless($version->versionable instanceof ContentPlacement && $version->author_id === $request->user()->id, 403);
        $this->publisher->submit($version, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to the review queue.']);

        return to_route('admin.homepage.index');
    }

    /**
     * Discard the editor's own draft.
     */
    public function discard(Request $request, ContentVersion $version): RedirectResponse
    {
        abort_unless($version->versionable instanceof ContentPlacement && $version->author_id === $request->user()->id
            && in_array($version->status, [ContentStatus::Draft, ContentStatus::Returned], true), 403);

        $version->update(['status' => ContentStatus::Archived]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft discarded.']);

        return to_route('admin.homepage.index');
    }

    /**
     * Show or hide a section (reviewers only, audited).
     */
    public function visibility(Request $request, string $section): RedirectResponse
    {
        $validated = $request->validate([
            'visible' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        $placement = $this->placement($section);
        $placement->update(['is_visible' => $validated['visible']]);
        AuditEvent::record($validated['visible'] ? 'homepage.section_shown' : 'homepage.section_hidden', $placement, $validated['reason'], ['section' => $section]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $validated['visible'] ? 'Section is now visible on the homepage.' : 'Section hidden from the homepage.']);

        return to_route('admin.homepage.index');
    }

    /**
     * Save a new section order (reviewers only, audited).
     */
    public function reorder(Request $request): RedirectResponse
    {
        $keys = array_keys(HomepageSections::definitions());
        $validated = $request->validate([
            'order' => ['required', 'array', 'size:'.count($keys)],
            'order.*' => ['string', 'distinct', Rule::in($keys)],
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['order'] as $index => $key) {
                ContentPlacement::query()->where('section', 'home.'.$key)->update(['sort' => $index]);
            }
        });

        AuditEvent::record('homepage.reordered', null, null, ['order' => $validated['order']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Section order saved.']);

        return to_route('admin.homepage.index');
    }

    /**
     * Resolve a known section's placement row.
     */
    private function placement(string $section): ContentPlacement
    {
        abort_unless(array_key_exists($section, HomepageSections::definitions()), 404);
        HomepageSections::ensure();

        return ContentPlacement::query()->where('section', 'home.'.$section)->firstOrFail();
    }
}
