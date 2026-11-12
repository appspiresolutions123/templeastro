<?php

namespace App\Http\Controllers\Admin\Pilgrimage;

use App\Enums\ProviderType;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Models\Provider;
use App\Services\Pilgrimage\OperatorCompliance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tour operator verification (permission pilgrimage.manage): licence, tax registration and
 * insurance details next to the provider's own verification and publication state.
 */
class OperatorController extends Controller
{
    use FlashesToasts;

    /**
     * Create a new controller instance.
     */
    public function __construct(private OperatorCompliance $compliance) {}

    /**
     * Operators with their compliance and package counts, filtered by name, compliance
     * state and portal login. The list is small, so compliance is filtered after loading.
     */
    public function index(Request $request): Response
    {
        $string = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';

        $filters = [
            'compliance' => in_array($string('compliance'), ['verified', 'to_verify', 'incomplete'], true) ? $string('compliance') : '',
            'portal' => in_array($string('portal'), ['yes', 'no'], true) ? $string('portal') : '',
            'q' => mb_substr($string('q'), 0, 80),
        ];

        $all = Provider::query()
            ->where('type', ProviderType::TourOperator)
            ->with(['operatorProfile.verifier', 'city', 'user'])
            ->withCount(['packages', 'packages as live_packages_count' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Provider $operator) => [
                'id' => $operator->id,
                'name' => $operator->name,
                'city' => $operator->city?->name,
                'verification_label' => $operator->verification_status->label(),
                'bookable' => $operator->isBookable(),
                'is_published' => $operator->is_published,
                'has_login' => $operator->user_id !== null,
                'portal_enabled' => (bool) $operator->portal_enabled,
                'packages_count' => $operator->packages_count,
                'live_packages_count' => $operator->live_packages_count,
                'compliance' => ($operator->operatorProfile ?? $this->compliance->profile($operator))->toSummary(),
            ]);

        $state = fn (array $row): string => $row['compliance']['verified'] ? 'verified' : ($row['compliance']['complete'] ? 'to_verify' : 'incomplete');

        $operators = $all
            ->when($filters['compliance'] !== '', fn ($rows) => $rows->filter(fn (array $row) => $state($row) === $filters['compliance']))
            ->when($filters['portal'] !== '', fn ($rows) => $rows->filter(fn (array $row) => $row['has_login'] === ($filters['portal'] === 'yes')))
            ->when($filters['q'] !== '', fn ($rows) => $rows->filter(fn (array $row) => str_contains(mb_strtolower($row['name']), mb_strtolower($filters['q']))));

        return Inertia::render('admin/pilgrimages/Operators', [
            'operators' => $operators->values()->all(),
            'filters' => $filters,
            'counts' => [
                'total' => $all->count(),
                'verified' => $all->filter(fn (array $row) => $state($row) === 'verified')->count(),
                'to_verify' => $all->filter(fn (array $row) => $state($row) === 'to_verify')->count(),
                'incomplete' => $all->filter(fn (array $row) => $state($row) === 'incomplete')->count(),
            ],
        ]);
    }

    /**
     * Record compliance details on the operator's behalf.
     */
    public function update(Request $request, Provider $provider): RedirectResponse
    {
        $data = $request->validate([
            'licence_number' => ['nullable', 'string', 'max:80'],
            'tax_registration' => ['nullable', 'string', 'max:40'],
            'insurance_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->compliance->update($provider, $data, $request->user());

        return $this->backWithToast('Operator details saved.');
    }

    /**
     * Verify the recorded details.
     */
    public function verify(Request $request, Provider $provider): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $this->compliance->verify($provider, $request->user(), $note);

        return $this->backWithToast('Operator verified. Their packages can now be published.');
    }

    /**
     * Withdraw the verification.
     */
    public function revoke(Request $request, Provider $provider): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $this->compliance->revoke($provider, $request->user(), $reason);

        return $this->backWithToast('Verification withdrawn. The operator\'s packages are hidden from devotees.');
    }
}
