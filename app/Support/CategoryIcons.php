<?php

namespace App\Support;

/**
 * Curated lucide icon names that service and library categories may use.
 * The admin category screen and the public pages map these names to components.
 */
class CategoryIcons
{
    /**
     * Allowed icon names with an admin label.
     *
     * @var array<string, string>
     */
    public const OPTIONS = [
        'flame' => 'Flame (homam, fire ritual)',
        'sparkles' => 'Sparkles (vratam, blessing)',
        'baby' => 'Baby (samskara)',
        'house' => 'House (new beginnings)',
        'home' => 'Home (residential)',
        'droplets' => 'Droplets (abhishekam)',
        'flower-2' => 'Flower (offering)',
        'bell' => 'Bell (temple worship)',
        'hand-heart' => 'Hand and heart (seva)',
        'orbit' => 'Orbit (birth chart)',
        'compass' => 'Compass (guidance)',
        'calendar-heart' => 'Calendar heart (muhurtham)',
        'sun' => 'Sun',
        'moon' => 'Moon',
        'star' => 'Star',
        'sunrise' => 'Sunrise',
        'building-2' => 'Building (commercial)',
        'map' => 'Map (plots)',
        'landmark' => 'Landmark (temples)',
        'book-open' => 'Open book (scripture)',
        'scroll-text' => 'Scroll (texts)',
        'music' => 'Music (stotras, bhajans)',
        'leaf' => 'Leaf',
        'gem' => 'Gem',
        'heart' => 'Heart',
    ];

    /**
     * Allowed icon names.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::OPTIONS);
    }

    /**
     * Select options for the admin form.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return collect(self::OPTIONS)
            ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }
}
