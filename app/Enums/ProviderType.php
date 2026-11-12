<?php

namespace App\Enums;

enum ProviderType: string
{
    case Priest = 'priest';
    case Astrologer = 'astrologer';
    case VastuExpert = 'vastu_expert';
    case TourOperator = 'tour_operator';

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Priest => 'Priest',
            self::Astrologer => 'Astrologer',
            self::VastuExpert => 'Vastu expert',
            self::TourOperator => 'Tour operator',
        };
    }

    /**
     * The service domain this provider type fulfils.
     */
    public function domain(): ServiceDomain
    {
        return match ($this) {
            self::Priest => ServiceDomain::Pooja,
            self::Astrologer => ServiceDomain::Astrology,
            self::VastuExpert => ServiceDomain::Vastu,
            self::TourOperator => ServiceDomain::Pilgrimage,
        };
    }

    /**
     * Whether this partner runs pilgrimage tours (packages and departures) rather than
     * delivering poojas, consultations or visits.
     */
    public function isTourOperator(): bool
    {
        return $this === self::TourOperator;
    }

    /**
     * Provider types listed in the public pooja, astrology and Vastu catalogs.
     *
     * @return list<self>
     */
    public static function serviceTypes(): array
    {
        return [self::Priest, self::Astrologer, self::VastuExpert];
    }
}
