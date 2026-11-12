<?php

namespace App\Services\Pilgrimage;

use App\Enums\PricingType;
use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates, updates and publishes pilgrimage packages. Operators propose packages through
 * PartnerSubmissions (admin approval); admins with pilgrimage.manage edit them directly.
 * Every package has an unlisted booking service so trips run through the existing
 * request → offer → pay engine without appearing in the pooja, astrology or Vastu catalogs.
 */
class PilgrimagePackages
{
    /** Package fields an operator may propose or an admin may edit. */
    public const FIELDS = [
        'title', 'summary', 'description', 'departure_city_ids', 'duration_days', 'duration_nights', 'itinerary',
        'inclusions', 'exclusions', 'transport_mode', 'stay_category', 'group_size_min', 'group_size_max',
        'elderly_friendly', 'accessibility_notes', 'cover_image_path', 'price_adult_minor', 'price_child_minor',
        'cancellation_terms', 'temple_ids', 'translations',
    ];

    /** Notice hours before a departure that trip requests need. */
    public const LEAD_TIME_HOURS = 72;

    /** GST on tour operator services, used to pre-fill offers. */
    public const TAX_PERCENT = 5;

    /**
     * Apply an approved package proposal. A new package goes live straight away when the
     * operator is verified; otherwise it waits as a draft until verification.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyProposal(PartnerSubmission $submission, Provider $operator, array $data, User $reviewer): PilgrimagePackage
    {
        $package = $submission->subject_id ? PilgrimagePackage::query()->where('provider_id', $operator->id)->findOrFail($submission->subject_id) : null;
        $isNew = $package === null;

        $package = $this->save($package, $operator, $data, $reviewer);

        if ($isNew) {
            $submission->update(['subject_id' => $package->id]);

            if ($package->operatorReady()) {
                $this->setStatus($package, 'published', $reviewer);
            }
        }

        return $package->refresh();
    }

    /**
     * Create or update a package (temples, translations and the booking service included).
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?PilgrimagePackage $package, Provider $operator, array $data, User $actor): PilgrimagePackage
    {
        if (! $operator->type->isTourOperator()) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Packages can only belong to a tour operator.');
        }

        $data = Arr::only($data, self::FIELDS);
        $templeIds = array_key_exists('temple_ids', $data) ? array_values(array_map('intval', (array) $data['temple_ids'])) : null;
        unset($data['temple_ids']);

        return DB::transaction(function () use ($package, $operator, $data, $templeIds, $actor) {
            $isNew = $package === null;
            $package ??= new PilgrimagePackage([
                'provider_id' => $operator->id,
                'slug' => $this->uniqueSlug((string) ($data['title'] ?? 'pilgrimage')),
                'status' => 'draft',
            ]);

            if (isset($data['translations'])) {
                $data['translations'] = $this->mergeTranslations($package->translations, (array) $data['translations']);
            }

            $package->fill($data);
            $package->updated_by = $actor->id;
            $package->save();

            if ($templeIds !== null) {
                $package->temples()->sync(collect($templeIds)->mapWithKeys(fn (int $id, int $index) => [$id => ['sort' => $index]])->all());
            }

            $this->syncService($package);

            AuditEvent::record($isNew ? 'pilgrimage.package_created' : 'pilgrimage.package_updated', $package, null, [
                'provider_id' => $operator->id,
                'fields' => array_keys($data),
            ], $actor);

            return $package;
        });
    }

    /**
     * Change the lifecycle status. Publishing needs a verified operator.
     */
    public function setStatus(PilgrimagePackage $package, string $status, User $actor, ?string $reason = null): PilgrimagePackage
    {
        if (! array_key_exists($status, PilgrimagePackage::STATUSES)) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Unknown package status.');
        }

        if ($status === 'published' && ! $package->operatorReady()) {
            throw DomainRuleException::because('OPERATOR_NOT_VERIFIED', 'Verify the operator (approved, published, licence and insurance checked) before publishing their packages.');
        }

        if ($status === 'published' && $package->temples()->count() === 0) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Link at least one temple before publishing.');
        }

        $from = $package->status;
        $package->forceFill([
            'status' => $status,
            'published_at' => $status === 'published' ? ($package->published_at ?? now()) : $package->published_at,
        ])->save();

        $this->syncService($package);
        AuditEvent::record('pilgrimage.package_'.$status, $package, $reason, ['from' => $from], $actor);

        return $package;
    }

    /**
     * Keep the unlisted booking service in step with the package.
     */
    public function syncService(PilgrimagePackage $package): Service
    {
        $service = ($package->service_id ? Service::query()->find($package->service_id) : null) ?? new Service([
            'domain' => ServiceDomain::Pilgrimage,
            'slug' => $this->uniqueServiceSlug('trip-'.$package->slug),
            'pricing_type' => PricingType::Quote,
            'assignment_model' => 'named',
            'capacity' => 1,
            'delivery_modes' => [],
            'tax_percent' => self::TAX_PERCENT,
            'policy_version_id' => PolicyVersion::current('cancellation-refunds')?->id,
        ]);

        $te = $package->translations['te'] ?? [];

        $service->fill([
            'owner_provider_id' => $package->provider_id,
            'title' => $package->title,
            'summary' => $package->summary,
            'description' => $package->description,
            'inclusions' => $package->inclusions ?? [],
            'exclusions' => $package->exclusions ?? [],
            'duration_minutes' => max(1, (int) $package->duration_days) * 1440,
            'lead_time_hours' => self::LEAD_TIME_HOURS,
            'price_minor' => $package->price_adult_minor,
            'price_note' => 'Per adult; exact offer after review',
            'image_path' => $package->cover_image_path,
            'status' => 'unlisted',
            'translations' => filled($te['title'] ?? null) ? ['te' => array_filter([
                'title' => $te['title'],
                'summary' => $te['summary'] ?? null,
                'description' => $te['description'] ?? null,
                'inclusions' => $te['inclusions'] ?? null,
                'exclusions' => $te['exclusions'] ?? null,
            ], fn ($value) => filled($value)) + ['approved' => (bool) ($te['approved'] ?? false)]] : null,
        ]);
        $service->save();
        $service->providers()->syncWithoutDetaching([$package->provider_id]);

        if ($package->service_id !== $service->id) {
            $package->forceFill(['service_id' => $service->id])->saveQuietly();
        }

        $package->setRelation('service', $service);

        return $service;
    }

    /**
     * Merge proposed translations field by field, so a partial Telugu edit keeps the rest.
     *
     * @param  array<string, mixed>|null  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeTranslations(?array $current, array $incoming): array
    {
        $merged = $current ?? [];

        foreach ($incoming as $locale => $fields) {
            $merged[$locale] = is_array($fields) ? array_merge($merged[$locale] ?? [], $fields) : $fields;
        }

        return $merged;
    }

    /**
     * Slug unique across packages.
     */
    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'pilgrimage';
        $slug = $base;
        $i = 2;

        while (PilgrimagePackage::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Slug unique across services.
     */
    private function uniqueServiceSlug(string $base): string
    {
        $slug = $base;
        $i = 2;

        while (Service::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
