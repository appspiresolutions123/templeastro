<?php

namespace App\Services\Partners;

use App\Enums\Permission;
use App\Enums\PricingType;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Pilgrimage\PilgrimagePackages;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Partner self-service changes go through admin approval (trust before breadth, REQ 03):
 * nothing a partner enters about services, prices or their profile is public until approved.
 */
class PartnerSubmissions
{
    /** Service fields a partner may propose. */
    public const SERVICE_FIELDS = [
        'title', 'summary', 'description', 'steps', 'preparation', 'inclusions', 'exclusions', 'materials',
        'deliverables', 'limitations', 'delivery_modes', 'languages', 'tradition', 'duration_minutes',
        'lead_time_hours', 'pricing_type', 'price_minor', 'price_note', 'service_category_id', 'image_path',
        'service_city_ids', 'translations',
    ];

    /** Profile fields a partner may propose. */
    public const PROFILE_FIELDS = [
        'name', 'headline', 'bio', 'languages', 'specializations', 'traditions', 'experience_years',
        'service_city_ids', 'delivery_modes', 'photo_path', 'translations',
    ];

    /**
     * Record a proposal. One pending proposal per subject: a newer one replaces the older.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(Provider $provider, User $user, string $subjectType, ?int $subjectId, string $action, array $data, ?string $summary = null): PartnerSubmission
    {
        $this->assertPartner($provider, $user);

        $data = match ($subjectType) {
            PartnerSubmission::SUBJECT_SERVICE => Arr::only($data, self::SERVICE_FIELDS),
            PartnerSubmission::SUBJECT_PROFILE => Arr::only($data, self::PROFILE_FIELDS),
            PartnerSubmission::SUBJECT_PRICE => Arr::only($data, ['price_minor']),
            PartnerSubmission::SUBJECT_PACKAGE => Arr::only($data, PilgrimagePackages::FIELDS),
            default => throw DomainRuleException::because('VALIDATION_FAILED', 'Unknown submission type.'),
        };

        $this->assertSubjectFitsPartner($provider, $subjectType);

        if ($subjectType !== PartnerSubmission::SUBJECT_PROFILE && $subjectId !== null) {
            $this->assertOwnsOrOffers($provider, $subjectId, $subjectType);
        }

        return DB::transaction(function () use ($provider, $user, $subjectType, $subjectId, $action, $data, $summary) {
            if ($subjectId !== null || $subjectType === PartnerSubmission::SUBJECT_PROFILE) {
                PartnerSubmission::query()->pending()
                    ->where('provider_id', $provider->id)->where('subject_type', $subjectType)->where('subject_id', $subjectId)
                    ->update(['status' => 'withdrawn']);
            }

            $submission = PartnerSubmission::create([
                'provider_id' => $provider->id,
                'submitted_by' => $user->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'action' => $action,
                'data' => $data,
                'summary' => $summary,
                'status' => 'pending',
            ]);

            AuditEvent::record('partner.submitted', $submission, $summary, ['subject' => $subjectType, 'action' => $action], $user);

            return $submission;
        });
    }

    /**
     * Approve and apply a proposal.
     */
    public function approve(PartnerSubmission $submission, User $reviewer, ?string $note = null): PartnerSubmission
    {
        $this->assertReviewer($submission, $reviewer);

        return DB::transaction(function () use ($submission, $reviewer, $note) {
            $provider = $submission->provider;
            $data = $submission->data;

            match ($submission->subject_type) {
                PartnerSubmission::SUBJECT_PROFILE => $provider->fill($this->mergeTranslations($provider->translations, $data))->save(),
                PartnerSubmission::SUBJECT_PRICE => $provider->services()->updateExistingPivot($submission->subject_id, ['price_minor' => (int) $data['price_minor']]),
                PartnerSubmission::SUBJECT_SERVICE => $this->applyService($submission, $provider, $data, $reviewer),
                PartnerSubmission::SUBJECT_PACKAGE => app(PilgrimagePackages::class)->applyProposal($submission, $provider, $data, $reviewer),
            };

            $submission->update(['status' => 'approved', 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
            AuditEvent::record('partner.submission_approved', $submission, $note, ['subject' => $submission->subject_type], $reviewer);

            return $submission->refresh();
        });
    }

    /**
     * Reject with a reason the partner can read.
     */
    public function reject(PartnerSubmission $submission, User $reviewer, string $note): PartnerSubmission
    {
        $this->assertReviewer($submission, $reviewer);
        $submission->update(['status' => 'rejected', 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
        AuditEvent::record('partner.submission_rejected', $submission, $note, [], $reviewer);

        return $submission;
    }

    /**
     * Create or update a service from an approved proposal.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyService(PartnerSubmission $submission, Provider $provider, array $data, User $reviewer): void
    {
        if ($submission->subject_id === null) {
            // A new service without its own languages is offered in the partner's languages.
            $data['languages'] = array_values(($data['languages'] ?? []) ?: ($provider->languages ?? []));

            $service = Service::create([
                ...$data,
                'domain' => $provider->type->domain(),
                'owner_provider_id' => $provider->id,
                'slug' => $this->uniqueSlug((string) ($data['title'] ?? 'service')),
                'pricing_type' => $data['pricing_type'] ?? PricingType::Fixed->value,
                'assignment_model' => 'named',
                'capacity' => 1,
                'accepts_attachments' => $provider->type->domain()->value === 'vastu',
                'requires_birth_details' => $provider->type->domain()->value === 'astrology',
                'policy_version_id' => PolicyVersion::current('cancellation-refunds')?->id,
                'status' => 'published',
            ]);
            $service->providers()->syncWithoutDetaching([$provider->id]);
            $submission->update(['subject_id' => $service->id, 'data' => $data]);
        } else {
            $service = Service::findOrFail($submission->subject_id);
            $service->fill($this->mergeTranslations($service->translations, $data));
        }

        if ($service->isDirty() || $service->wasRecentlyCreated) {
            $service->current_version = $service->wasRecentlyCreated ? 1 : $service->current_version + 1;
            $service->save();
            $service->versions()->create(['version' => $service->current_version, 'snapshot' => $service->snapshot(), 'created_by' => $reviewer->id]);
        }
    }

    /**
     * Merge proposed translations into the stored ones field by field, so a partial Telugu edit keeps the rest.
     *
     * @param  array<string, mixed>|null  $current
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeTranslations(?array $current, array $data): array
    {
        if (! isset($data['translations']) || ! is_array($data['translations'])) {
            return $data;
        }

        $merged = $current ?? [];

        foreach ($data['translations'] as $locale => $fields) {
            $merged[$locale] = is_array($fields) ? array_merge($merged[$locale] ?? [], $fields) : $fields;
        }

        $data['translations'] = $merged;

        return $data;
    }

    /**
     * Only an active partner linked to this provider may submit.
     */
    private function assertPartner(Provider $provider, User $user): void
    {
        if ($provider->user_id !== $user->id || ! $provider->portal_enabled || $user->status !== 'active') {
            throw DomainRuleException::because('FORBIDDEN', 'This partner account cannot make changes.');
        }
    }

    /**
     * Partners edit only services they own, and set prices only on services they offer.
     */
    private function assertOwnsOrOffers(Provider $provider, int $serviceId, string $subjectType): void
    {
        $allowed = match ($subjectType) {
            PartnerSubmission::SUBJECT_PRICE => $provider->services()->whereKey($serviceId)->exists(),
            PartnerSubmission::SUBJECT_PACKAGE => PilgrimagePackage::query()->whereKey($serviceId)->where('provider_id', $provider->id)->exists(),
            default => Service::query()->whereKey($serviceId)->where('owner_provider_id', $provider->id)->exists(),
        };

        if (! $allowed) {
            throw DomainRuleException::because('FORBIDDEN', 'You can only change services you offer.');
        }
    }

    /**
     * Tour operators propose packages (not services or prices); other partners never propose packages.
     */
    private function assertSubjectFitsPartner(Provider $provider, string $subjectType): void
    {
        $operator = $provider->type->isTourOperator();

        if (($operator && in_array($subjectType, [PartnerSubmission::SUBJECT_SERVICE, PartnerSubmission::SUBJECT_PRICE], true))
            || (! $operator && $subjectType === PartnerSubmission::SUBJECT_PACKAGE)) {
            throw DomainRuleException::because('FORBIDDEN', 'This kind of change is not available for your partner type.');
        }
    }

    /**
     * Reviewer must hold the permission and must not be the submitter.
     */
    private function assertReviewer(PartnerSubmission $submission, User $reviewer): void
    {
        if (! $reviewer->hasPermission(Permission::ReviewPartnerSubmissions)) {
            throw DomainRuleException::because('FORBIDDEN', 'You are not allowed to review partner changes.');
        }

        if ($submission->submitted_by === $reviewer->id) {
            throw DomainRuleException::because('SELF_APPROVAL', 'You cannot approve your own submission.');
        }

        if ($submission->status !== 'pending') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only pending submissions can be reviewed.');
        }
    }

    /**
     * Slug unique across services.
     */
    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'service';
        $slug = $base;
        $i = 2;

        while (Service::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
