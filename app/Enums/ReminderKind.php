<?php

namespace App\Enums;

/**
 * What a personal reminder subscription follows. Booking reminders are operational notices
 * sent by bookings:send-reminders; the value exists so a subscription row can describe them.
 * Family date reminders follow one of the devotee's own family dates (civil or lunar).
 */
enum ReminderKind: string
{
    case Festival = 'festival';
    case Panchangam = 'panchangam';
    case Booking = 'booking';
    case FamilyDate = 'family_date';

    /**
     * Lead times a devotee can choose for this kind.
     *
     * @return list<ReminderLead>
     */
    public function leads(): array
    {
        return match ($this) {
            self::Festival => [ReminderLead::DayBefore, ReminderLead::MorningOf],
            self::Panchangam => [ReminderLead::MorningOf],
            self::Booking => [ReminderLead::DayBefore],
            self::FamilyDate => [ReminderLead::DayBefore, ReminderLead::MorningOf],
        };
    }
}
