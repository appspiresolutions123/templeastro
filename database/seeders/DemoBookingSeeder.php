<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Enums\HoldStatus;
use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\CorrectionRequest;
use App\Models\NotificationLog;
use App\Models\PrivacyRequest;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\Temple;
use App\Models\User;
use App\Services\Bookings\BookingRequestService;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\CancellationService;
use App\Services\Bookings\QuoteService;
use App\Services\Bookings\RescheduleService;
use App\Services\Notifications\Notifier;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo bookings for the three demo devotees across all domains and lifecycle states.
 *
 * Every state is reached THROUGH the domain services (request → review → offer →
 * accept → signed sandbox capture → fulfilment/cancellation/refund), so timelines,
 * holds, payment events, refunds and notification logs are authentic.
 */
class DemoBookingSeeder extends Seeder
{
    protected int $sequence = 0;

    protected User $operator;

    protected User $operatorTwo;

    protected User $finance;

    protected User $support;

    /**
     * Create a new seeder instance.
     */
    public function __construct(
        protected BookingRequestService $requests,
        protected BookingWorkflow $workflow,
        protected QuoteService $quotes,
        protected PaymentService $payments,
        protected CancellationService $cancellations,
        protected RescheduleService $reschedules,
        protected RefundService $refunds,
        protected Notifier $notifier,
    ) {}

    /**
     * Seed the demo bookings, cases and privacy requests.
     */
    public function run(): void
    {
        if (Booking::query()->where('submission_key', 'like', 'demo-%')->exists()) {
            return;
        }

        $this->operator = User::where('email', 'operator@templeastro.test')->firstOrFail();
        $this->operatorTwo = User::where('email', 'operator2@templeastro.test')->firstOrFail();
        $this->finance = User::where('email', 'finance@templeastro.test')->firstOrFail();
        $this->support = User::where('email', 'support@templeastro.test')->firstOrFail();

        $ananya = User::where('email', 'devotee@templeastro.test')->firstOrFail();
        $srinivas = User::where('email', 'srinivas@templeastro.test')->firstOrFail();
        $meera = User::where('email', 'meera@templeastro.test')->firstOrFail();

        /*
         * Requests waiting for operations.
         */
        $homam = $this->submit($ananya, 'ganapathi-homam', ['preferred_window' => 'morning'], ['occasion' => 'New business opening', 'gotra' => 'Kashyapa']);
        $this->backdateSubmission($homam, 30);

        $this->submit($srinivas, 'birth-chart-consultation', ['mode' => 'phone', 'language' => 'Telugu'], $this->birthIntake('Career direction after completing engineering.'));

        $vastuReview = $this->submit($meera, 'residential-vastu-online-review', [], ['property_type' => 'apartment', 'facing' => 'east', 'goal' => 'Review layout before purchase']);
        $this->review($vastuReview, $this->operatorTwo);

        $marriage = $this->submit($ananya, 'marriage-compatibility-consultation', [], $this->birthIntake('Compatibility for an arranged alliance.', 'approximate'));
        $this->review($marriage, $this->operator);
        $this->workflow->transition($marriage, BookingStatus::AwaitingClarification, $this->operator, 'Please share the second birth profile (date, time and place) so the astrologer can prepare.', [
            'clarification_request' => 'Second birth profile: date, approximate time and place.',
        ]);
        $this->notifier->bookingNotice($marriage, 'clarification_requested');

        /*
         * Offers and payments in flight.
         */
        $siteVisit = $this->submit($srinivas, 'residential-vastu-site-visit', ['mode' => 'on_site', 'address' => 'Flat 402, Sri Sai Residency, Madhapur, Hyderabad', 'postcode' => '500081'], ['property_type' => 'villa', 'facing' => 'north', 'goal' => 'Full site assessment before gruhapravesam']);
        $this->review($siteVisit, $this->operator);
        $this->offer($siteVisit, travelMinor: 80000, notes: 'Includes a 90-minute site walk-through and a written summary within 3 days.');

        $vratham = $this->submit($meera, 'satyanarayana-vratham', ['mode' => 'online'], ['occasion' => 'Family gratitude puja', 'gotra' => 'Unknown']);
        $this->review($vratham, $this->operatorTwo);
        $this->accept($this->offer($vratham, materialsMinor: 60000));

        /*
         * Confirmed and paid bookings.
         */
        $abhishekam = $this->submit($ananya, 'rudrabhishekam', [], ['occasion' => 'Karthika Somavaram', 'gotra' => 'Bharadwaja']);
        $this->confirm($abhishekam, materialsMinor: 50000, minDays: 6);

        $career = $this->submit($srinivas, 'career-and-education-guidance', ['mode' => 'online', 'language' => 'English'], $this->birthIntake('Choosing between higher studies and a job offer.'));
        $this->confirm($career, earliest: true);
        $career->forceFill(['meeting_url' => 'https://meet.example.test/templeastro-'.Str::lower(Str::random(8)), 'meeting_instructions' => 'Join 5 minutes early from a quiet place. Keep your birth details handy.'])->save();
        $this->workflow->log($career, null, null, $this->operator, 'Meeting details added. They are available in your account.', 'public', 'note');
        $this->failLatestNotice($career);

        $navagraha = $this->submit($meera, 'navagraha-shanti', [], ['occasion' => 'Graha shanti before travel', 'gotra' => 'Atreya']);
        $this->confirm($navagraha, materialsMinor: 120000);
        $this->workflow->transition($navagraha, BookingStatus::InProgress, $this->operator, 'The priest has started the ritual.');
        $this->workflow->transition($navagraha, BookingStatus::Completed, $this->operator, 'Ritual completed. Thank you for booking with Temple Astro.', ['completed_at' => now()]);
        $this->workflow->note($navagraha, $this->operator, 'Priest acknowledged completion by phone; family confirmed prasadam distribution.');
        $this->notifier->bookingNotice($navagraha, 'booking_completed');
        $this->shiftIntoPast($navagraha, 4);

        /*
         * Cancellations and refunds.
         */
        $annaprasana = $this->submit($ananya, 'annaprasana', [], ['occasion' => 'First rice feeding for our daughter', 'gotra' => 'Kaundinya']);
        $this->confirm($annaprasana, minDays: 5);
        $this->cancellations->cancelByUser($annaprasana->refresh(), $ananya, 'Family travel plans changed.', $annaprasana->version);

        $muhurtham = $this->submit($srinivas, 'muhurtham-consultation', ['mode' => 'phone'], ['question' => 'Muhurtham for housewarming in December.']);
        $this->confirm($muhurtham, minDays: 3);
        $providerCancelled = $this->cancellations->cancelByProvider($muhurtham->refresh(), $this->operator, 'Astrologer unwell');
        $refund = $providerCancelled->refunds()->first();

        if ($refund !== null) {
            $this->refunds->approve($refund, $this->finance, 'Provider cancellation — full refund per policy.');
        }

        /*
         * Exceptions.
         */
        $lakshmi = $this->submit($meera, 'lakshmi-kubera-puja-online', ['mode' => 'online'], ['occasion' => 'Diwali Lakshmi puja', 'gotra' => 'Unknown']);
        $this->paidAfterHoldExpired($lakshmi);

        $gruhapravesam = $this->submit($ananya, 'gruhapravesam', ['address' => 'H.No 8-2-293, Road No. 12, Banjara Hills, Hyderabad', 'postcode' => '500034'], ['occasion' => 'Moving into our new home', 'gotra' => 'Vasishta']);
        $this->confirm($gruhapravesam, materialsMinor: 150000, travelMinor: 50000, minDays: 5);
        $this->reschedules->request($gruhapravesam->refresh(), $ananya, now()->addDays(12)->toDateString(), 'morning', 'Muhurtham shifted after consulting elders.', $gruhapravesam->version);

        $commercial = $this->submit($srinivas, 'commercial-vastu-consultation', ['mode' => 'online'], ['property_type' => 'office', 'facing' => 'west', 'goal' => 'Seating plan for a new office floor']);
        $this->confirm($commercial, earliest: true);
        $this->workflow->transition($commercial, BookingStatus::FulfilmentException, $this->operator, 'The expert could not join the session. We will offer a new time or a refund — you will not be charged twice.', [
            'exception_reason' => 'provider_no_show',
        ]);

        /*
         * A refund requested by an operator, awaiting a separate finance approver (maker/checker).
         */
        $this->refunds->request($abhishekam->refresh(), 30000, 'goodwill', $this->operator, 'Materials partly supplied by the family; refund the unused samagri.');

        $this->supportCases($ananya, $srinivas, $meera, $abhishekam, $career);
        $this->privacyRequest($srinivas);
    }

    /**
     * Submit a request through the idempotent booking service.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $intake
     */
    protected function submit(User $user, string $serviceSlug, array $overrides, array $intake): Booking
    {
        $service = Service::where('slug', $serviceSlug)->firstOrFail();
        $mode = $overrides['mode'] ?? $service->delivery_modes[0];
        $city = City::where('slug', 'hyderabad')->first();

        $draft = array_merge([
            'mode' => $mode,
            'city_id' => $city?->id,
            'postcode' => in_array($mode, ['home', 'on_site'], true) ? '500032' : null,
            'address' => in_array($mode, ['home', 'on_site'], true) ? 'Plot 21, Jubilee Enclave, Gachibowli, Hyderabad' : null,
            'language' => 'Telugu',
            'preferred_date' => now()->addDays(max(4, intdiv($service->lead_time_hours, 24) + 2) + $this->sequence % 5)->toDateString(),
            'preferred_window' => ['morning', 'afternoon', 'evening'][$this->sequence % 3],
            'contact_name' => $user->name,
            'contact_phone' => $user->phone,
            'intake' => $intake,
            'participants' => [['name' => Str::before($user->name, ' '), 'relation' => 'self', 'gotra' => $intake['gotra'] ?? 'Unknown']],
            'participant_consent' => true,
        ], $overrides);

        return $this->requests->submit($user, $service, $draft, 'demo-'.(++$this->sequence));
    }

    /**
     * Astrology intake with birth details.
     *
     * @return array<string, mixed>
     */
    protected function birthIntake(string $question, string $certainty = 'exact'): array
    {
        return [
            'question' => $question,
            'birth_date' => '1994-04-12',
            'birth_time' => $certainty === 'unknown' ? null : '06:45',
            'birth_time_certainty' => $certainty,
            'birth_place' => 'Guntur, Andhra Pradesh',
        ];
    }

    /**
     * Assign an operator and start review.
     */
    protected function review(Booking $booking, User $operator): Booking
    {
        $booking->forceFill(['operator_id' => $operator->id])->save();
        $this->workflow->log($booking, null, null, $operator, 'Assigned to '.$operator->name.'.', 'internal', 'assignment');

        return $this->workflow->transition($booking, BookingStatus::UnderReview, $operator, __('Our team started reviewing your request.'));
    }

    /**
     * Issue an exact offer on a provider's open slot.
     */
    protected function offer(Booking $booking, int $materialsMinor = 0, int $travelMinor = 0, ?string $notes = null, int $minDays = 2, bool $earliest = false): Quote
    {
        $service = $booking->service;
        $slot = $this->openSlot($service, $minDays, $earliest);
        $base = (int) ($service->price_minor ?? 450000);
        $platform = (int) round($base * 0.05);

        return $this->quotes->issue($booking->refresh(), [
            'provider_id' => $slot->provider_id,
            'slot_id' => $slot->id,
            'starts_at' => $slot->starts_at->toDateTimeString(),
            'base_minor' => $base,
            'materials_minor' => $materialsMinor,
            'travel_minor' => $travelMinor,
            'platform_fee_minor' => $platform,
            'tax_minor' => (int) round(($base + $platform) * 0.18),
            'notes' => $notes,
            'expires_in_hours' => 48,
        ], $booking->operator ?? $this->operator);
    }

    /**
     * Devotee accepts the open offer.
     */
    protected function accept(Quote $quote): Booking
    {
        $booking = $quote->booking->refresh();

        return $this->quotes->accept($booking, $quote, $booking->user);
    }

    /**
     * Review, offer, accept and pay with a signed sandbox capture.
     */
    protected function confirm(Booking $booking, int $materialsMinor = 0, int $travelMinor = 0, int $minDays = 2, bool $earliest = false): Booking
    {
        $this->review($booking, $this->operator);
        $booking = $this->accept($this->offer($booking, $materialsMinor, $travelMinor, null, $minDays, $earliest));
        $this->capture($booking);

        $booking->refresh();

        if ($booking->status !== BookingStatus::Confirmed) {
            throw new RuntimeException("Demo booking {$booking->reference} did not confirm.");
        }

        return $booking;
    }

    /**
     * Start a hosted checkout and deliver a signed capture event.
     */
    protected function capture(Booking $booking): void
    {
        $this->payments->startCheckout($booking->refresh(), $booking->user);
        $attempt = $booking->payments()->firstOrFail();

        $this->payments->handleEvent('evt_demo_'.Str::lower(Str::random(16)), 'payment.captured', [
            'order_id' => $attempt->gateway_order_id,
            'payment_id' => 'pay_demo_'.Str::lower(Str::random(12)),
            'method' => 'upi',
            'amount' => $attempt->amount_minor,
            'currency' => $attempt->currency,
        ], true);
    }

    /**
     * Late capture after the hold expired and the slot became unavailable (AC 05).
     */
    private function paidAfterHoldExpired(Booking $booking): void
    {
        $this->review($booking, $this->operatorTwo);
        $booking = $this->accept($this->offer($booking, minDays: 4));

        $this->payments->startCheckout($booking->refresh(), $booking->user);
        $attempt = $booking->payments()->firstOrFail();

        $attempt->hold?->update(['expires_at' => now()->subMinutes(5)]);
        $booking->slot?->update(['status' => SlotStatus::Blocked, 'note' => 'Priest called away for a temple festival.']);

        $this->payments->handleEvent('evt_demo_'.Str::lower(Str::random(16)), 'payment.captured', [
            'order_id' => $attempt->gateway_order_id,
            'payment_id' => 'pay_demo_'.Str::lower(Str::random(12)),
            'method' => 'card',
        ], true);
    }

    /**
     * First future open slot with free capacity for a provider linked to the service.
     */
    protected function openSlot(Service $service, int $minDays, bool $earliest): AvailabilitySlot
    {
        $providerIds = $service->providers()->get()->filter(fn (Provider $provider) => $provider->isBookable())->pluck('id');

        $slot = AvailabilitySlot::query()
            ->whereIn('provider_id', $providerIds)
            ->where('status', SlotStatus::Open)
            ->where('starts_at', '>', $earliest ? now()->addHours(6) : now()->addDays($minDays))
            ->whereDoesntHave('holds', fn ($q) => $q->whereIn('status', [HoldStatus::Active, HoldStatus::Committed]))
            ->orderBy('starts_at')
            ->get()
            ->first(fn (AvailabilitySlot $candidate) => $candidate->hasCapacity() && ! $this->providerBusy($candidate));

        if ($slot === null) {
            throw new RuntimeException("No open demo slot for {$service->slug}.");
        }

        return $slot;
    }

    /**
     * Whether the provider already has a quote at the slot's start (keeps demo calendars realistic).
     */
    protected function providerBusy(AvailabilitySlot $slot): bool
    {
        return Quote::query()
            ->where('provider_id', $slot->provider_id)
            ->where('starts_at', '<', $slot->ends_at)
            ->where('ends_at', '>', $slot->starts_at)
            ->whereIn('status', ['issued', 'accepted'])
            ->exists();
    }

    /**
     * Make a submitted request look older so the 24 staffed hour SLA shows as overdue.
     */
    private function backdateSubmission(Booking $booking, int $hours): void
    {
        $at = now()->subHours($hours);
        $booking->forceFill(['submitted_at' => $at, 'created_at' => $at])->save();
        $booking->events()->update(['created_at' => $at]);
    }

    /**
     * Move a fulfilled appointment (and its timeline) into the past for realistic history.
     */
    protected function shiftIntoPast(Booking $booking, int $days): void
    {
        $booking->refresh();
        $start = Carbon::now()->subDays($days)->setTime(1, 0);
        $length = $booking->scheduled_start && $booking->scheduled_end ? $booking->scheduled_start->diffInMinutes($booking->scheduled_end) : 120;

        $booking->forceFill([
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addMinutes((int) $length),
            'completed_at' => $start->copy()->addMinutes((int) $length + 15),
        ])->save();
    }

    /**
     * Simulate a delivery failure on the latest notice (AC 12): booking stays confirmed.
     */
    private function failLatestNotice(Booking $booking): void
    {
        $log = NotificationLog::query()->where('booking_id', $booking->id)->latest('id')->first()
            ?? $this->notifier->bookingNotice($booking, 'booking_confirmed');

        $log?->forceFill([
            'status' => 'failed',
            'attempts' => 3,
            'sent_at' => null,
            'last_error' => 'Recipient mailbox temporarily unavailable (450 4.2.1). Retries exhausted.',
        ])->save();
    }

    /**
     * Support cases with public replies and internal notes.
     */
    private function supportCases(User $ananya, User $srinivas, User $meera, Booking $abhishekam, Booking $career): void
    {
        $question = SupportCase::create([
            'user_id' => $ananya->id,
            'booking_id' => $abhishekam->id,
            'category' => CaseCategory::Booking,
            'subject' => 'Which samagri should we arrange ourselves?',
            'status' => CaseStatus::AwaitingUser,
            'priority' => 'normal',
            'source' => 'account',
            'assignee_id' => $this->support->id,
            'due_at' => now()->addDay(),
            'submission_key' => 'demo-case-1',
        ]);
        $question->messages()->createMany([
            ['author_id' => $ananya->id, 'author_type' => 'user', 'body' => 'We already have flowers and fruits at home. Should we still pay for full materials?', 'is_internal' => false],
            ['author_id' => $this->support->id, 'author_type' => 'staff', 'body' => 'Thank you — we have asked the priest to confirm the list. A partial refund for unused materials is being reviewed.', 'is_internal' => false],
            ['author_id' => $this->support->id, 'author_type' => 'staff', 'body' => 'Operator raised a ₹300 goodwill refund; waiting for finance approval.', 'is_internal' => true],
        ]);

        $urgent = SupportCase::create([
            'user_id' => $srinivas->id,
            'booking_id' => $career->id,
            'category' => CaseCategory::Urgent,
            'subject' => 'Did not receive the confirmation email',
            'status' => CaseStatus::Open,
            'priority' => 'urgent',
            'source' => 'account',
            'due_at' => now()->addHours(4),
            'submission_key' => 'demo-case-2',
        ]);
        $urgent->messages()->create(['author_id' => $srinivas->id, 'author_type' => 'user', 'body' => 'My session is soon and I have no email with the joining details.', 'is_internal' => false]);
        $urgent->messages()->create(['author_type' => 'system', 'body' => 'Notification delivery failed after 3 attempts. Meeting details are visible in the account.', 'is_internal' => true]);

        $general = SupportCase::create([
            'user_id' => $meera->id,
            'category' => CaseCategory::General,
            'subject' => 'Do you offer services in Chennai?',
            'status' => CaseStatus::InProgress,
            'priority' => 'low',
            'source' => 'contact_form',
            'assignee_id' => $this->support->id,
            'due_at' => now()->addDays(2),
            'submission_key' => 'demo-case-3',
        ]);
        $general->messages()->create(['author_id' => $meera->id, 'author_type' => 'user', 'body' => 'My parents live in Chennai. Can a priest visit them?', 'is_internal' => false]);

        $temple = class_exists(Temple::class) ? Temple::query()->first() : null;

        if ($temple !== null) {
            $correction = CorrectionRequest::create([
                'subject_type' => $temple->getMorphClass(),
                'subject_id' => $temple->id,
                'field' => 'timings',
                'proposed_text' => 'Evening darshan now closes at 8:30 PM on weekdays (changed this month).',
                'source_url' => 'https://example.org/notice-board',
                'contact_email' => 'visitor@example.org',
                'contact_permission' => true,
                'status' => 'submitted',
            ]);

            SupportCase::create([
                'name' => 'Temple visitor',
                'email' => 'visitor@example.org',
                'category' => CaseCategory::ContentCorrection,
                'subject' => 'Correction '.$correction->reference.' for '.$temple->name,
                'status' => CaseStatus::Open,
                'priority' => 'normal',
                'source' => 'temple_correction',
                'due_at' => now()->addDays(3),
                'submission_key' => 'demo-case-4',
            ])->messages()->create(['author_type' => 'user', 'body' => $correction->proposed_text, 'is_internal' => false]);
        }
    }

    /**
     * One export request waiting for identity verification.
     */
    private function privacyRequest(User $user): void
    {
        PrivacyRequest::create([
            'user_id' => $user->id,
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Requested,
            'scope_note' => 'Please send a copy of my bookings and saved birth profiles.',
        ]);
    }
}
