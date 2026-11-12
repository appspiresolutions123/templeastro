<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Created = 'created';
    case Pending = 'pending';
    case Captured = 'captured';
    case Failed = 'failed';
    case Expired = 'expired';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::Pending => 'Checking payment',
            self::Captured => 'Captured',
            self::Failed => 'Failed',
            self::Expired => 'Expired',
        };
    }

    /**
     * Whether the outcome is final.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Captured, self::Failed, self::Expired], true);
    }
}
