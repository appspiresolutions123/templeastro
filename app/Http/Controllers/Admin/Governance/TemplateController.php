<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Governance\UpdateTemplateRequest;
use App\Models\AuditEvent;
use App\Models\NotificationTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Versioned notification templates (AD S21 templates). Editing creates a new version; history is kept.
 */
class TemplateController extends Controller
{
    /**
     * Sample placeholder values for previews.
     *
     * @var array<string, string>
     */
    public const SAMPLE = [
        'name' => 'Ananya',
        'reference' => 'TA-7K2Q9M',
        'service' => 'Satyanarayana Pooja',
        'time' => 'Sat 14 Nov 2026, 6:00 AM IST',
        'link' => 'https://templeastro.test/en/account/bookings/TA-7K2Q9M',
    ];

    /**
     * Templates grouped by key with versions per locale. Filters: text search over key and
     * subject, channel, and keys with no active version in a locale.
     */
    public function index(Request $request): Response
    {
        $locales = array_keys((array) config('temple.locales'));
        $channels = NotificationTemplate::query()->distinct()->orderBy('channel')->pluck('channel')->all();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'channel' => ['nullable', Rule::in($channels)],
            'missing' => ['nullable', Rule::in($locales)],
        ]);

        $templates = NotificationTemplate::query()->orderBy('key')->orderBy('locale')->orderByDesc('version')->get();
        $search = mb_strtolower(trim($filters['search'] ?? ''));

        $groups = $templates->groupBy('key')
            ->filter(fn ($items, string $key) => $search === '' || str_contains(mb_strtolower($key), $search)
                || $items->contains(fn (NotificationTemplate $t) => str_contains(mb_strtolower((string) $t->subject), $search)))
            ->filter(fn ($items) => ! isset($filters['channel']) || $items->contains('channel', $filters['channel']))
            ->filter(fn ($items) => ! isset($filters['missing']) || ! $items->contains(fn (NotificationTemplate $t) => $t->locale === $filters['missing'] && $t->is_active));

        return Inertia::render('admin/settings/Templates', [
            'filters' => [
                'search' => $filters['search'] ?? null,
                'channel' => $filters['channel'] ?? null,
                'missing' => $filters['missing'] ?? null,
            ],
            'channels' => collect($channels)->map(fn (string $c) => ['value' => $c, 'label' => match ($c) {
                'mail' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', default => ucfirst($c)
            }])->values(),
            'totalTemplates' => $templates->pluck('key')->unique()->count(),
            'groups' => $groups->map(fn ($items, string $key) => [
                'key' => $key,
                'versions' => $items->map(fn (NotificationTemplate $t) => [
                    'id' => $t->id,
                    'locale' => $t->locale,
                    'version' => $t->version,
                    'channel' => $t->channel,
                    'subject' => $t->subject,
                    'body' => $t->body,
                    'is_active' => $t->is_active,
                    'updated_at' => $t->updated_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'sample' => self::SAMPLE,
            'locales' => collect(config('temple.locales'))->map(fn (array $l, string $code) => ['value' => $code, 'label' => $l['label']])->values(),
        ]);
    }

    /**
     * Save a new active version for the template key and locale; the previous one is deactivated.
     */
    public function update(UpdateTemplateRequest $request, NotificationTemplate $template): RedirectResponse
    {
        $data = $request->validated();

        $created = DB::transaction(function () use ($template, $data): NotificationTemplate {
            $next = (int) NotificationTemplate::query()->where('key', $template->key)->where('locale', $data['locale'])->lockForUpdate()->max('version') + 1;
            NotificationTemplate::query()->where('key', $template->key)->where('locale', $data['locale'])->update(['is_active' => false]);

            return NotificationTemplate::create([
                'key' => $template->key,
                'locale' => $data['locale'],
                'version' => $next,
                'channel' => $template->channel,
                'subject' => $data['subject'],
                'body' => $data['body'],
                'is_active' => true,
            ]);
        });

        AuditEvent::record('template.versioned', $created, $data['reason'], ['key' => $created->key, 'locale' => $created->locale, 'version' => $created->version]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved {$created->key} ({$created->locale}) v{$created->version}. Earlier versions stay in history."]);

        return back();
    }
}
