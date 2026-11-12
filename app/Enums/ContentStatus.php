<?php

namespace App\Enums;

enum ContentStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Returned = 'returned';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::InReview => 'In review',
            default => ucfirst($this->value),
        };
    }
}
