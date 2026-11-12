<?php

namespace App\Enums;

/**
 * When a reminder is sent relative to the day it is about.
 */
enum ReminderLead: string
{
    case DayBefore = 'day_before';
    case MorningOf = 'morning_of';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::DayBefore => 'The day before',
            self::MorningOf => 'On the morning',
        };
    }
}
