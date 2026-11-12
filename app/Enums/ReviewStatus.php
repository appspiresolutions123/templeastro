<?php

namespace App\Enums;

/**
 * Moderation lifecycle of a verified booking review. Only approved reviews are public.
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Hidden = 'hidden';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting moderation',
            self::Approved => 'Published',
            self::Rejected => 'Not published',
            self::Hidden => 'Hidden',
        };
    }

    /**
     * Visual tone used by status badges.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Hidden => 'muted',
        };
    }
}
