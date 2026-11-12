<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ServiceDomain;
use App\Models\Concerns\HasReference;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Guarded(['id'])]
#[Hidden(['intake', 'participants', 'address', 'meeting_url', 'submission_key'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory, HasReference, HasUlids;

    /**
     * Prefix used for the reference code.
     */
    public static function referencePrefix(): string
    {
        return 'TA';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domain' => ServiceDomain::class,
            'status' => BookingStatus::class,
            'intake' => 'encrypted:array',
            'participants' => 'encrypted:array',
            'address' => 'encrypted',
            'meeting_url' => 'encrypted',
            'preferred_date' => 'date',
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'provider_accepted_at' => 'datetime',
            'provider_acknowledged_at' => 'datetime',
            'completion_evidence' => 'array',
            'cancelled_at' => 'datetime',
            'draft_expires_at' => 'datetime',
            'participant_consent_at' => 'datetime',
            'data_use_consent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function requestedProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'requested_provider_id');
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function assignedProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'assigned_provider_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /**
     * Staff member who recorded the provider's acceptance.
     *
     * @return BelongsTo<User, $this>
     */
    public function acceptanceRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_accepted_recorded_by');
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<PolicyVersion, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class, 'policy_version_id');
    }

    /**
     * @return BelongsTo<AvailabilitySlot, $this>
     */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class, 'slot_id');
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class)->orderByDesc('version');
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function acceptedQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'accepted_quote_id');
    }

    /**
     * @return HasMany<BookingEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)->latest();
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->latest();
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * @return HasMany<SlotHold, $this>
     */
    public function holds(): HasMany
    {
        return $this->hasMany(SlotHold::class);
    }

    /**
     * @return HasMany<SupportCase, $this>
     */
    public function cases(): HasMany
    {
        return $this->hasMany(SupportCase::class);
    }

    /**
     * Pilgrimage trip details when this booking is a trip.
     *
     * @return HasOne<PilgrimageTrip, $this>
     */
    public function trip(): HasOne
    {
        return $this->hasOne(PilgrimageTrip::class);
    }

    /**
     * Latest issued quote still awaiting the devotee.
     */
    public function openQuote(): ?Quote
    {
        return $this->quotes()->where('status', 'issued')->first();
    }

    /**
     * Captured payment backing this booking, if any.
     */
    public function capturedPayment(): ?PaymentAttempt
    {
        return $this->payments()->where('status', PaymentStatus::Captured)->first();
    }

    /**
     * Amount still refundable after successful and in-flight refunds.
     */
    public function refundableBalance(): int
    {
        $captured = (int) $this->payments()->where('status', PaymentStatus::Captured)->sum('amount_minor');
        $reserved = (int) $this->refunds()
            ->whereIn('status', collect(RefundStatus::cases())->filter->reservesBalance()->map->value->all())
            ->sum('amount_minor');

        return max(0, $captured - $reserved);
    }

    /**
     * Bookings visible in operational queues (not drafts).
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeSubmitted(Builder $query): void
    {
        $query->where('status', '!=', BookingStatus::Draft);
    }
}
