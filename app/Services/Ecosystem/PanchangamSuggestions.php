<?php

namespace App\Services\Ecosystem;

use App\Models\PanchangamDay;
use App\Services\Public\RelatedContent;

/**
 * "Auspicious for" suggestions on a Panchangam day: the traditional deity association of the tithi
 * and weekday, each linked to published poojas. These are general customs, never a personal
 * muhurtham; the page always points to an astrologer for that.
 */
class PanchangamSuggestions
{
    /**
     * Tithi name fragments → [reason, pooja keywords].
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const TITHIS = [
        'chaturthi' => ['Chaturthi is traditionally dedicated to Ganesha.', ['ganapathi', 'ganesha', 'vinayaka']],
        'ekadashi' => ['Ekadashi is traditionally observed for Vishnu.', ['vishnu', 'satyanarayana']],
        'purnima' => ['Purnima is a traditional day for the Satyanarayana vratham.', ['satyanarayana']],
        'pournami' => ['Purnima is a traditional day for the Satyanarayana vratham.', ['satyanarayana']],
        'trayodashi' => ['Trayodashi evening (Pradosham) is traditionally sacred to Shiva.', ['rudrabhishekam', 'abhishekam', 'shiva']],
        'ashtami' => ['Ashtami is traditionally dedicated to the Goddess.', ['durga', 'lakshmi']],
        'navami' => ['Navami is traditionally dedicated to the Goddess and to Rama.', ['durga', 'rama']],
        'shashthi' => ['Shashthi is traditionally dedicated to Subrahmanya.', ['subrahmanya', 'murugan']],
        'amavasya' => ['Amavasya is traditionally kept for remembering ancestors.', ['tarpanam', 'pitru', 'navagraha']],
    ];

    /**
     * Weekday → [reason, pooja keywords].
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const WEEKDAYS = [
        'Monday' => ['Monday (Somavaram) is traditionally Shiva’s day.', ['rudrabhishekam', 'abhishekam', 'shiva']],
        'Tuesday' => ['Tuesday is traditionally kept for Hanuman and the Goddess.', ['hanuman', 'durga']],
        'Wednesday' => ['Wednesday is a traditional day to begin with Ganesha.', ['ganapathi', 'ganesha']],
        'Thursday' => ['Thursday (Guruvaram) is traditionally linked with Guru and Vishnu.', ['satyanarayana', 'vishnu']],
        'Friday' => ['Friday is traditionally Lakshmi’s day.', ['lakshmi']],
        'Saturday' => ['Saturday is traditionally linked with Shani and Venkateswara.', ['navagraha', 'venkateswara']],
        'Sunday' => ['Sunday is traditionally Surya’s day.', ['navagraha', 'surya']],
    ];

    /**
     * Suggestions with at least one matching published pooja (no duplicate services across reasons).
     *
     * @return list<array{reason: string, services: list<array<string, mixed>>}>
     */
    public function for(PanchangamDay $day, ?int $cityId = null): array
    {
        $tithi = strtolower((string) ($day->tithi['name'] ?? ''));
        $candidates = [];

        foreach (self::TITHIS as $fragment => $entry) {
            if ($tithi !== '' && str_contains($tithi, $fragment)) {
                $candidates[] = $entry;
                break;
            }
        }

        if (isset(self::WEEKDAYS[$day->weekday])) {
            $candidates[] = self::WEEKDAYS[$day->weekday];
        }

        $seen = [];
        $suggestions = [];

        foreach ($candidates as [$reason, $keywords]) {
            $services = collect(RelatedContent::services($keywords, 4, $cityId))
                ->reject(fn (array $service) => in_array($service['id'], $seen, true))
                ->take(2)
                ->values()
                ->all();

            if ($services === []) {
                continue;
            }

            $seen = [...$seen, ...array_column($services, 'id')];
            $suggestions[] = ['reason' => __($reason), 'services' => $services];
        }

        return $suggestions;
    }
}
