<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Suspended = 'suspended';
    case Expired = 'expired';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InReview => 'In review',
            self::Approved => 'Approved',
            self::Suspended => 'Suspended',
            self::Expired => 'Evidence expired',
        };
    }
}
