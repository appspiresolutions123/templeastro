<?php

namespace App\Enums;

enum CaseStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case AwaitingUser = 'awaiting_user';
    case Resolved = 'resolved';
    case Closed = 'closed';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In progress',
            self::AwaitingUser => 'Awaiting your reply',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
        };
    }
}
