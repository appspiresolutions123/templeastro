<?php

namespace App\Enums;

enum DeliveryMode: string
{
    case Home = 'home';
    case Online = 'online';
    case OnSite = 'on_site';
    case Phone = 'phone';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Home => 'At your home',
            self::Online => 'Online video',
            self::OnSite => 'On-site visit',
            self::Phone => 'Phone call',
        };
    }

    /**
     * Whether this mode needs a physical address.
     */
    public function needsAddress(): bool
    {
        return in_array($this, [self::Home, self::OnSite], true);
    }
}
