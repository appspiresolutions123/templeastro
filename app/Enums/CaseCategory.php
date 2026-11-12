<?php

namespace App\Enums;

enum CaseCategory: string
{
    case Booking = 'booking';
    case Payment = 'payment';
    case Urgent = 'urgent_appointment';
    case ContentCorrection = 'content_correction';
    case Privacy = 'privacy';
    case General = 'general';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Booking => 'Booking question',
            self::Payment => 'Payment or refund',
            self::Urgent => 'Appointment today / urgent',
            self::ContentCorrection => 'Content correction',
            self::Privacy => 'Privacy and data',
            self::General => 'General enquiry',
        };
    }
}
