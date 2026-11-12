<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Whether the amount counts against the refundable balance.
     */
    public function reservesBalance(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::Processing, self::Succeeded], true);
    }
}
