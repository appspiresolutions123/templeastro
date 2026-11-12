<?php

namespace App\Services\Notifications;

use App\Exceptions\DomainRuleException;
use App\Models\Consent;
use App\Models\User;
use App\Services\Notifications\Channels\ChannelRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Which channels a devotee receives service notices on. Email is always used for service
 * notices; SMS and WhatsApp are optional and need a phone number plus a recorded consent
 * (the latest Consent decision for the channel's purpose is the source of truth).
 */
class MessagingPreferences
{
    /**
     * Consent purpose recorded for each optional channel.
     *
     * @var array<string, string>
     */
    public const PURPOSES = [
        ChannelRegistry::SMS => 'sms_notices',
        ChannelRegistry::WHATSAPP => 'whatsapp_notices',
    ];

    /**
     * Channels a notice to this user goes out on: email first, then consented phone channels.
     *
     * @return list<string>
     */
    public function channelsFor(User $user): array
    {
        $channels = [ChannelRegistry::MAIL];

        if (self::normalizePhone($user->phone) === null) {
            return $channels;
        }

        foreach ($this->decisions($user) as $channel => $decision) {
            if ($decision['granted']) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }

    /**
     * Whether the latest decision for an optional channel is a grant.
     */
    public function optedIn(User $user, string $channel): bool
    {
        return $this->decisions($user)[$channel]['granted'] ?? false;
    }

    /**
     * Current state for the preferences page.
     *
     * @return array{phone: string|null, sms: array{enabled: bool, updated_at: string|null}, whatsapp: array{enabled: bool, updated_at: string|null}}
     */
    public function stateFor(User $user): array
    {
        $decisions = $this->decisions($user);

        return [
            'phone' => $user->phone,
            ChannelRegistry::SMS => ['enabled' => $decisions[ChannelRegistry::SMS]['granted'], 'updated_at' => $decisions[ChannelRegistry::SMS]['at']],
            ChannelRegistry::WHATSAPP => ['enabled' => $decisions[ChannelRegistry::WHATSAPP]['granted'], 'updated_at' => $decisions[ChannelRegistry::WHATSAPP]['at']],
        ];
    }

    /**
     * Save the phone number and record a consent decision for each channel whose choice changed.
     *
     * @param  array<string, bool>  $choices  Keyed by channel (sms, whatsapp).
     *
     * @throws DomainRuleException When a phone channel is turned on without a phone number.
     */
    public function update(User $user, ?string $phone, array $choices): void
    {
        $phone = filled($phone) ? trim((string) $phone) : null;

        if (self::normalizePhone($phone) === null && in_array(true, $choices, true)) {
            throw DomainRuleException::because('PHONE_REQUIRED', __('Add a mobile number to receive SMS or WhatsApp messages.'));
        }

        $decisions = $this->decisions($user);

        DB::transaction(function () use ($user, $phone, $choices, $decisions): void {
            $user->update(['phone' => $phone]);

            foreach (self::PURPOSES as $channel => $purpose) {
                $granted = (bool) ($choices[$channel] ?? false);

                if ($granted !== $decisions[$channel]['granted']) {
                    Consent::record($user, $purpose, null, null, $granted);
                }
            }
        });
    }

    /**
     * Normalise a phone number to +<digits>; ten-digit Indian mobiles get +91. Null when unusable.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) === 10 && in_array($digits[0], ['6', '7', '8', '9'], true)) {
            $digits = '91'.$digits;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
    }

    /**
     * Masked phone for logs and screens, e.g. +91••••••2345.
     */
    public static function maskPhone(string $phone): string
    {
        $normalized = self::normalizePhone($phone) ?? $phone;

        return mb_substr($normalized, 0, 3).str_repeat('•', max(3, mb_strlen($normalized) - 7)).mb_substr($normalized, -4);
    }

    /**
     * Latest decision per optional channel.
     *
     * @return array<string, array{granted: bool, at: string|null}>
     */
    private function decisions(User $user): array
    {
        $latest = Consent::query()
            ->where('user_id', $user->id)
            ->whereIn('purpose', array_values(self::PURPOSES))
            ->orderBy('id')
            ->get()
            ->keyBy('purpose');

        $out = [];

        foreach (self::PURPOSES as $channel => $purpose) {
            $consent = $latest->get($purpose);
            $out[$channel] = ['granted' => (bool) $consent?->granted, 'at' => $consent?->created_at?->toIso8601String()];
        }

        return $out;
    }
}
