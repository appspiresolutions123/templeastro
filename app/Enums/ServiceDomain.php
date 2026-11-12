<?php

namespace App\Enums;

enum ServiceDomain: string
{
    case Pooja = 'pooja';
    case Astrology = 'astrology';
    case Vastu = 'vastu';
    case Pilgrimage = 'pilgrimage';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pooja => 'Pooja & priests',
            self::Astrology => 'Astrology',
            self::Vastu => 'Vastu',
            self::Pilgrimage => 'Pilgrimage trips',
        };
    }

    /**
     * The provider type that fulfils this domain.
     */
    public function providerType(): ProviderType
    {
        return match ($this) {
            self::Pooja => ProviderType::Priest,
            self::Astrology => ProviderType::Astrologer,
            self::Vastu => ProviderType::VastuExpert,
            self::Pilgrimage => ProviderType::TourOperator,
        };
    }

    /**
     * Domains with a public service catalog and categories. Pilgrimage trips are sold as
     * packages (App\Models\PilgrimagePackage), not catalog services.
     *
     * @return list<self>
     */
    public static function catalog(): array
    {
        return [self::Pooja, self::Astrology, self::Vastu];
    }
}
