<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings overview: feature flags and vendor status (AD S21).
 */
class SettingsController extends Controller
{
    /**
     * Groups whose boolean values are toggleable flags.
     */
    public const FLAG_GROUPS = ['feature', 'data'];

    /**
     * Names of staff who last changed settings, keyed by user id.
     *
     * @var array<int, string>
     */
    private array $editors = [];

    /**
     * Flags, operations values and vendor status cards.
     */
    public function index(): Response
    {
        $settings = Setting::query()->orderBy('group')->orderBy('key')->get();
        $this->editors = User::query()->whereIn('id', $settings->pluck('updated_by')->filter()->unique())->pluck('name', 'id')->all();

        return Inertia::render('admin/settings/Index', [
            'flags' => $settings->filter(fn (Setting $s) => in_array($s->group, self::FLAG_GROUPS, true) && is_bool($s->value))
                ->map(fn (Setting $s) => $this->summary($s))->values(),
            'operations' => $settings->where('group', 'operations')->map(fn (Setting $s) => $this->summary($s))->values(),
            'vendors' => $settings->where('group', 'vendor')->map(fn (Setting $s) => $this->summary($s))->values(),
            'recent' => AuditEvent::query()->where('action', 'settings.flag_changed')->with('actor:id,name')->latest('id')->limit(8)->get()
                ->map(fn (AuditEvent $e) => ['id' => $e->id, 'label' => $settings->firstWhere('key', $e->meta['key'] ?? null)?->label ?? ($e->meta['key'] ?? null), 'actor' => $e->actor?->name, 'reason' => $e->reason, 'meta' => $e->meta, 'at' => $e->created_at?->toIso8601String()]),
        ]);
    }

    /**
     * Toggle a feature or data flag with a reason.
     */
    public function update(Request $request, Setting $setting): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if (! in_array($setting->group, self::FLAG_GROUPS, true) || ! is_bool($setting->value)) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Only feature flags can be toggled here.');
        }

        $from = $setting->value;
        $setting->forceFill(['value' => (bool) $data['value'], 'updated_by' => $request->user()->id])->save();
        AuditEvent::record('settings.flag_changed', $setting, $data['reason'], ['key' => $setting->key, 'from' => $from, 'to' => (bool) $data['value']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => ($setting->label ?? $setting->key).' '.($data['value'] ? 'enabled' : 'disabled').'.']);

        return back();
    }

    /**
     * Setting projection.
     *
     * @return array<string, mixed>
     */
    private function summary(Setting $setting): array
    {
        return [
            'id' => $setting->id,
            'key' => $setting->key,
            'group' => $setting->group,
            'label' => $setting->label ?? $setting->key,
            'description' => $setting->description,
            'value' => $setting->value,
            'updated_by' => $this->editors[$setting->updated_by] ?? null,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }
}
