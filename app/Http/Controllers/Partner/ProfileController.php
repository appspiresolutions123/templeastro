<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Requests\Partner\ProposeProfileRequest;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Services\Partners\PartnerPortal;
use App\Services\Partners\PartnerSubmissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The partner's public profile. Edits are proposals an admin approves before devotees see them.
 */
class ProfileController extends Controller
{
    use InteractsWithPartner;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerPortal $portal) {}

    /**
     * Show the profile form with any pending or returned proposal.
     */
    public function edit(Request $request): Response
    {
        $provider = $this->partner($request);
        $latest = $provider->submissions()
            ->where('subject_type', PartnerSubmission::SUBJECT_PROFILE)
            ->whereIn('status', ['pending', 'rejected'])
            ->latest('id')
            ->first();

        return Inertia::render('partner/Profile', [
            'profile' => $this->current($provider),
            'photoUrl' => $provider->photo_path ? asset($provider->photo_path) : null,
            'pending' => $latest?->status === 'pending' ? $this->portal->submissionRow($latest) : null,
            'rejected' => $latest?->status === 'rejected' ? $this->portal->submissionRow($latest) : null,
            'modes' => $this->portal->modeOptions($provider->type),
            'cities' => $this->portal->cityOptions(),
            'checklist' => $this->portal->completeness($provider),
        ]);
    }

    /**
     * Propose profile changes for admin approval. Only changed fields are submitted.
     */
    public function store(ProposeProfileRequest $request, PartnerSubmissions $submissions): RedirectResponse
    {
        $provider = $this->partner($request);
        $proposed = $request->safe()->except(['te_name', 'te_headline', 'te_bio']);
        $proposed['languages'] = array_values($proposed['languages'] ?? []);
        $proposed['specializations'] = array_values($proposed['specializations'] ?? []);
        $proposed['traditions'] = array_values($proposed['traditions'] ?? []);
        $proposed['delivery_modes'] = array_values($proposed['delivery_modes'] ?? []);
        $proposed['service_city_ids'] = array_map('intval', array_values($proposed['service_city_ids'] ?? []));
        $proposed['experience_years'] = isset($proposed['experience_years']) ? (int) $proposed['experience_years'] : null;
        $proposed['photo_path'] = ($proposed['photo_path'] ?? null) ?: null;

        $current = $this->current($provider);
        $changes = array_filter($proposed, fn ($value, string $key) => $value != ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH);

        $telugu = [
            'name' => $request->validated('te_name') ?: null,
            'headline' => $request->validated('te_headline') ?: null,
            'bio' => $request->validated('te_bio') ?: null,
        ];

        if ($telugu != $current['te']) {
            $changes['translations'] = ['te' => [...$telugu, 'approved' => true]];
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['name' => __('Nothing has changed. Edit a field before sending it for approval.')]);
        }

        $submissions->submit($provider, $request->user(), PartnerSubmission::SUBJECT_PROFILE, null, 'update', $changes, 'Profile update: '.implode(', ', array_keys($changes)));

        return $this->backWithToast(__('Profile changes sent for approval. Devotees keep seeing your current profile until an admin approves them.'));
    }

    /**
     * Current live profile values in form shape.
     *
     * @return array<string, mixed>
     */
    private function current(Provider $provider): array
    {
        $te = $provider->translations['te'] ?? [];

        return [
            'name' => $provider->name,
            'headline' => $provider->headline,
            'bio' => $provider->bio,
            'languages' => array_values($provider->languages ?? []),
            'specializations' => array_values($provider->specializations ?? []),
            'traditions' => array_values($provider->traditions ?? []),
            'experience_years' => $provider->experience_years,
            'service_city_ids' => array_map('intval', array_values($provider->service_city_ids ?? [])),
            'delivery_modes' => array_values($provider->delivery_modes ?? []),
            'photo_path' => $provider->photo_path,
            'te' => [
                'name' => ($te['name'] ?? null) ?: null,
                'headline' => ($te['headline'] ?? null) ?: null,
                'bio' => ($te['bio'] ?? null) ?: null,
            ],
        ];
    }
}
