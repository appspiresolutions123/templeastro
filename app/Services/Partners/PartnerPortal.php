<?php

namespace App\Services\Partners;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Enums\ProviderType;
use App\Enums\ScanStatus;
use App\Enums\SlotStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\MediaAsset;
use App\Models\PartnerSubmission;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimageTrip;
use App\Models\Provider;
use App\Models\User;

/**
 * Shared projections and rules for the partner portal: the shell header, allowed delivery modes,
 * option lists, profile completeness and which uploaded images a partner may reference.
 */
class PartnerPortal
{
    /**
     * Delivery modes each kind of partner may offer.
     *
     * @return list<DeliveryMode>
     */
    public function allowedModes(ProviderType $type): array
    {
        return match ($type) {
            ProviderType::Priest => [DeliveryMode::Home, DeliveryMode::OnSite, DeliveryMode::Online],
            ProviderType::Astrologer => [DeliveryMode::Online, DeliveryMode::Phone],
            ProviderType::VastuExpert => [DeliveryMode::OnSite, DeliveryMode::Online],
            ProviderType::TourOperator => [],
        };
    }

    /**
     * Allowed delivery modes as select options.
     *
     * @return list<array{value: string, label: string}>
     */
    public function modeOptions(ProviderType $type): array
    {
        return array_map(fn (DeliveryMode $mode) => ['value' => $mode->value, 'label' => $this->modeLabel($mode)], $this->allowedModes($type));
    }

    /**
     * Delivery mode label from the partner's point of view ("home" is the devotee's home).
     */
    public function modeLabel(DeliveryMode $mode): string
    {
        return $mode === DeliveryMode::Home ? __('At the devotee\'s home') : __($mode->label());
    }

    /**
     * Raw values of the allowed delivery modes (for validation).
     *
     * @return list<string>
     */
    public function modeValues(ProviderType $type): array
    {
        return array_map(fn (DeliveryMode $mode) => $mode->value, $this->allowedModes($type));
    }

    /**
     * Service-zone cities a partner may serve in person.
     *
     * @return list<array{value: int, label: string}>
     */
    public function cityOptions(): array
    {
        return City::query()->serviceZones()->orderBy('sort')->orderBy('name')->get()
            ->map(fn (City $city) => ['value' => $city->id, 'label' => (string) $city->translated('name')])
            ->values()->all();
    }

    /**
     * Header data shown on every partner page.
     *
     * @return array<string, mixed>
     */
    public function shell(Provider $provider): array
    {
        return [
            'provider_id' => $provider->id,
            'name' => $provider->name,
            'type' => $provider->type->value,
            'verification_status' => $provider->verification_status->value,
            'verification_label' => __($provider->verification_status->label()),
            'bookable' => $provider->isBookable(),
            'is_published' => $provider->is_published,
            'photo_url' => $provider->photo_path ? asset($provider->photo_path) : null,
            'pending_requests' => $provider->submissions()->pending()->count(),
            'action_count' => $this->actionCount($provider),
        ];
    }

    /**
     * Work waiting on the partner: confirmed bookings to acknowledge, or (for tour operators)
     * trip requests waiting for an offer and confirmed trips to acknowledge.
     */
    public function actionCount(Provider $provider): int
    {
        if ($provider->type->isTourOperator()) {
            return PilgrimageTrip::query()
                ->where('operator_provider_id', $provider->id)
                ->whereHas('booking', fn ($q) => $q->where(fn ($q) => $q
                    ->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview])
                    ->orWhere(fn ($q) => $q->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress])->whereNull('provider_acknowledged_at'))))
                ->count();
        }

        return Booking::query()
            ->where('assigned_provider_id', $provider->id)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested])
            ->whereNull('provider_acknowledged_at')
            ->where(fn ($q) => $q->whereNull('scheduled_start')->orWhere('scheduled_start', '>=', now()->subHours(12)))
            ->count();
    }

    /**
     * Profile completeness checklist used on the dashboard.
     *
     * @return list<array{key: string, label: string, done: bool, href: string}>
     */
    public function completeness(Provider $provider): array
    {
        $needsCities = array_intersect($provider->delivery_modes ?? [], [DeliveryMode::Home->value, DeliveryMode::OnSite->value]) !== [];
        $te = $provider->translations['te'] ?? [];

        $items = [
            ['key' => 'headline', 'label' => 'Add a short headline', 'done' => filled($provider->headline), 'href' => '/partner/profile#headline'],
            ['key' => 'bio', 'label' => 'Write a bio of at least 80 characters', 'done' => mb_strlen((string) $provider->bio) >= 80, 'href' => '/partner/profile#bio'],
            ['key' => 'photo', 'label' => 'Upload a profile photo', 'done' => filled($provider->photo_path), 'href' => '/partner/profile#photo'],
            ['key' => 'languages', 'label' => 'List the languages you speak', 'done' => ($provider->languages ?? []) !== [], 'href' => '/partner/profile#languages'],
            ['key' => 'specializations', 'label' => 'Add your specializations', 'done' => ($provider->specializations ?? []) !== [], 'href' => '/partner/profile#specializations'],
            ['key' => 'experience', 'label' => 'Add your years of experience', 'done' => $provider->experience_years !== null, 'href' => '/partner/profile#experience'],
            ['key' => 'modes', 'label' => 'Choose how you deliver services', 'done' => ($provider->delivery_modes ?? []) !== [], 'href' => '/partner/profile#delivery-modes'],
        ];

        if ($needsCities) {
            $items[] = ['key' => 'cities', 'label' => 'Choose the cities you serve', 'done' => ($provider->service_city_ids ?? []) !== [], 'href' => '/partner/profile#service-cities'];
        }

        $items[] = ['key' => 'telugu', 'label' => 'Add your profile in Telugu', 'done' => filled($te['name'] ?? null) && filled($te['bio'] ?? null), 'href' => '/partner/profile#te_name'];

        if ($provider->type->isTourOperator()) {
            $items = array_values(array_filter($items, fn (array $item) => ! in_array($item['key'], ['specializations', 'modes', 'cities'], true)));
            $items[] = ['key' => 'compliance', 'label' => 'Add your licence, tax and insurance details', 'done' => (bool) $provider->operatorProfile?->isComplete(), 'href' => '/partner/packages#compliance'];
            $items[] = ['key' => 'packages', 'label' => 'Propose at least one pilgrimage package', 'done' => $provider->packages()->exists() || $provider->submissions()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->exists(), 'href' => '/partner/packages'];
            $items[] = ['key' => 'departures', 'label' => 'Add upcoming departures with seats', 'done' => PilgrimageDeparture::query()->whereIn('pilgrimage_package_id', $provider->packages()->select('id'))->where('starts_on', '>', now()->toDateString())->exists(), 'href' => '/partner/departures'];

            return array_map(fn (array $item) => [...$item, 'label' => __($item['label'])], $items);
        }

        $items[] = ['key' => 'services', 'label' => 'Offer at least one service', 'done' => $provider->services()->exists(), 'href' => '/partner/services'];
        $items[] = ['key' => 'availability', 'label' => 'Open time slots for the coming weeks', 'done' => $provider->slots()->where('status', SlotStatus::Open)->where('starts_at', '>', now())->exists(), 'href' => '/partner/availability'];

        return array_map(fn (array $item) => [...$item, 'label' => __($item['label'])], $items);
    }

    /**
     * Public paths ("storage/…") of clean images this partner uploaded.
     *
     * @return list<string>
     */
    public function ownMediaPaths(User $user): array
    {
        return MediaAsset::query()
            ->where('uploaded_by', $user->id)
            ->where('scan_status', ScanStatus::Clean)
            ->pluck('path')
            ->map(fn (string $path) => 'storage/'.$path)
            ->all();
    }

    /**
     * Whether a submitted image path is acceptable: unchanged, empty, or one of the partner's own uploads.
     */
    public function acceptsImagePath(User $user, ?string $path, ?string $current): bool
    {
        return $path === null || $path === '' || $path === $current || in_array($path, $this->ownMediaPaths($user), true);
    }

    /**
     * Submission projection shown to the partner.
     *
     * @return array<string, mixed>
     */
    public function submissionRow(PartnerSubmission $submission, ?string $subjectTitle = null): array
    {
        return [
            'id' => $submission->id,
            'subject_type' => $submission->subject_type,
            'subject_id' => $submission->subject_id,
            'subject_title' => $subjectTitle,
            'action' => $submission->action,
            'summary' => $submission->summary,
            'status' => $submission->status,
            'data' => $submission->data,
            'review_note' => $submission->review_note,
            'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
            'created_at' => $submission->created_at?->toIso8601String(),
            'can_withdraw' => $submission->status === 'pending',
        ];
    }
}
