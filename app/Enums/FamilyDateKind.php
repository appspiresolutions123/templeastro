<?php

namespace App\Enums;

/**
 * Recurring family observances kept in the devotee's family hub.
 */
enum FamilyDateKind: string
{
    case Birthday = 'birthday';
    case WeddingAnniversary = 'wedding_anniversary';
    case DeathAnniversary = 'death_anniversary';
    case Other = 'other';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Birthday => 'Birthday',
            self::WeddingAnniversary => 'Wedding anniversary',
            self::DeathAnniversary => 'Death anniversary (shraddham)',
            self::Other => 'Family observance',
        };
    }
}
