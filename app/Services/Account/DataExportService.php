<?php

namespace App\Services\Account;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\CaseMessage;
use App\Models\Consent;
use App\Models\FamilyDate;
use App\Models\NotificationLog;
use App\Models\Participant;
use App\Models\PrivacyRequest;
use App\Models\ReminderSubscription;
use App\Models\Review;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Ecosystem\SavedItems;
use App\Services\Notifications\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Builds a private JSON export of a devotee's own data with a 24-hour signed link (U S14, AC 24).
 */
class DataExportService
{
    public const LINK_HOURS = 24;

    /**
     * Create the export request and generate the file immediately.
     */
    public function export(User $user): PrivacyRequest
    {
        return DB::transaction(function () use ($user): PrivacyRequest {
            $request = $user->privacyRequests()->create([
                'type' => PrivacyRequestType::Export,
                'status' => PrivacyRequestStatus::Processing,
                'verified_at' => now(),
                'scope_note' => 'Self-service export from a signed-in session (email ownership verified by one-time code).',
            ]);

            $path = 'privacy-exports/'.$user->id.'/'.$request->id.'.json';

            Storage::disk('local')->put($path, json_encode($this->build($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $request->update([
                'status' => PrivacyRequestStatus::Completed,
                'completed_at' => now(),
                'export_path' => $path,
                'export_expires_at' => now()->addHours(self::LINK_HOURS),
            ]);

            return $request;
        });
    }

    /**
     * Signed download URL valid until the export expires, or null once expired.
     */
    public function downloadUrl(PrivacyRequest $request): ?string
    {
        if ($request->type !== PrivacyRequestType::Export || $request->export_path === null || $request->export_expires_at === null || $request->export_expires_at->isPast()) {
            return null;
        }

        return URL::temporarySignedRoute('account.privacy.download', $request->export_expires_at, ['locale' => app()->getLocale(), 'privacyRequest' => $request->id]);
    }

    /**
     * Everything we hold about the devotee, decrypted for the owner.
     *
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $user->loadMissing('city');

        return [
            'generated_at' => now()->toIso8601String(),
            'format_note' => 'Personal data export from Temple Astro. Files you uploaded are listed by name; download them from each booking while the link is valid.',
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'preferred_locale' => $user->preferred_locale,
                'city' => $user->city?->name,
                'service_notices' => $user->service_notices,
                'marketing_opt_in' => $user->marketing_opt_in,
                'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'bookings' => $user->bookings()->with(['service', 'assignedProvider', 'city', 'acceptedQuote'])->get()->map(fn (Booking $booking) => [
                'reference' => $booking->reference,
                'service' => $booking->service?->title,
                'domain' => $booking->domain->value,
                'status' => $booking->status->value,
                'mode' => $booking->mode,
                'language' => $booking->language,
                'city' => $booking->city?->name,
                'postcode' => $booking->postcode,
                'address' => $booking->address,
                'preferred_date' => $booking->preferred_date?->toDateString(),
                'preferred_window' => $booking->preferred_window,
                'scheduled_start' => $booking->scheduled_start?->toIso8601String(),
                'scheduled_end' => $booking->scheduled_end?->toIso8601String(),
                'timezone' => $booking->timezone,
                'provider' => $booking->assignedProvider?->name,
                'contact_name' => $booking->contact_name,
                'contact_phone' => $booking->contact_phone,
                'intake' => $booking->intake,
                'participants' => $booking->participants,
                'accepted_offer' => $booking->acceptedQuote?->toSummary(),
                'payments' => $booking->payments()->get()->map->toSummary()->all(),
                'refunds' => $booking->refunds()->get()->map->toSummary()->all(),
                'timeline' => $booking->events()->where('visibility', 'public')->get()->map(fn (BookingEvent $event) => [
                    'status' => $event->to_status?->value,
                    'message' => $event->message,
                    'at' => $event->created_at?->toIso8601String(),
                ])->all(),
                'files' => $booking->attachments()->where('visible_to_owner', true)->get()->map(fn (Attachment $file) => [
                    'name' => $file->original_name,
                    'kind' => $file->kind,
                    'size' => $file->size,
                    'scan_status' => $file->scan_status->value,
                    'removed' => $file->removed_at !== null,
                ])->all(),
                'submitted_at' => $booking->submitted_at?->toIso8601String(),
                'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
                'cancellation_reason' => $booking->cancellation_reason,
            ])->all(),
            'saved_participants' => $user->savedParticipants()->get()->map(fn (Participant $participant) => [
                'display_name' => $participant->display_name,
                'relation' => $participant->relation,
                'birth_date' => $participant->birth_date,
                'birth_time' => $participant->birth_time,
                'birth_time_certainty' => $participant->birth_time_certainty?->value,
                'birth_place' => $participant->birth_place,
                'gotra' => $participant->gotra,
                'nakshatra' => $participant->nakshatra,
                'rashi' => $participant->rashi,
                'permission_confirmed_at' => $participant->permission_confirmed_at?->toIso8601String(),
            ])->all(),
            'family_dates' => $user->familyDates()->with('participant:id,display_name')->orderBy('month')->orderBy('day')->get()->map(fn (FamilyDate $date) => [
                'kind' => $date->kind->value,
                'label' => $date->label,
                'family_member' => $date->participant?->display_name,
                'month' => $date->month,
                'day' => $date->day,
                'year' => $date->year,
                'tithi_note' => $date->tithi_note,
                'lunar_rule' => $date->lunarLabel(),
                'created_at' => $date->created_at?->toIso8601String(),
            ])->all(),
            'saved_items' => collect(app(SavedItems::class)->listFor($user))->map(fn (array $item) => [
                'type' => $item['type'],
                'title' => $item['title'],
                'url' => $item['url'] ? url($item['url']) : null,
                'saved_at' => $item['saved_at'],
            ])->all(),
            'support_cases' => $user->supportCases()->get()->map(fn (SupportCase $case) => [
                'reference' => $case->reference,
                'subject' => $case->subject,
                'category' => $case->category->value,
                'status' => $case->status->value,
                'created_at' => $case->created_at?->toIso8601String(),
                'messages' => $case->publicMessages()->get()->map(fn (CaseMessage $message) => [
                    'from' => $message->author_type === 'user' ? 'you' : 'support',
                    'body' => $message->body,
                    'at' => $message->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'consents' => Consent::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Consent $consent) => [
                'purpose' => $consent->purpose,
                'granted' => $consent->granted,
                'policy_version_id' => $consent->policy_version_id,
                'at' => $consent->created_at?->toIso8601String(),
            ])->all(),
            'reviews' => Review::query()->where('user_id', $user->id)->with('booking:id,reference')->orderBy('id')->get()->map(fn (Review $review) => [
                'booking' => $review->booking?->reference,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'status' => $review->status->value,
                'created_at' => $review->created_at?->toIso8601String(),
            ])->all(),
            'reminders' => ReminderSubscription::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (ReminderSubscription $reminder) => [
                'kind' => $reminder->kind->value,
                'lead' => $reminder->lead->value,
                'active' => $reminder->active,
                'consent_at' => $reminder->consent_at?->toIso8601String(),
                'last_sent_on' => $reminder->last_sent_on?->toDateString(),
            ])->all(),
            'messages' => collect(app(Outbox::class)->forUser($user, 500))->map(fn (array $message) => [
                'channel' => $message['channel'],
                'type' => $message['template_label'],
                'to' => $message['destination'],
                'status' => $message['status'],
                'subject' => $message['is_sensitive'] ? NotificationLog::REDACTED : $message['subject'],
                'body' => $message['is_sensitive'] ? NotificationLog::REDACTED : $message['body'],
                'at' => $message['created_at'],
            ])->all(),
            'privacy_requests' => $user->privacyRequests()->orderBy('created_at')->get()->map(fn (PrivacyRequest $request) => [
                'reference' => $request->reference,
                'type' => $request->type->value,
                'status' => $request->status->value,
                'created_at' => $request->created_at?->toIso8601String(),
                'completed_at' => $request->completed_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
