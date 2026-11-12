<?php

namespace Database\Factories;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use App\Models\City;
use App\Models\Festival;
use App\Models\ReminderSubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReminderSubscription>
 */
class ReminderSubscriptionFactory extends Factory
{
    /**
     * Define the model's default state: a consented festival reminder.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => ReminderKind::Festival,
            'subject_type' => (new Festival)->getMorphClass(),
            'subject_id' => Festival::factory(),
            'channel' => 'email',
            'lead' => ReminderLead::DayBefore,
            'active' => true,
            'consent_at' => now(),
        ];
    }

    /**
     * A daily Panchangam summary for a city.
     */
    public function panchangam(?City $city = null): static
    {
        return $this->state(fn () => [
            'kind' => ReminderKind::Panchangam,
            'subject_type' => null,
            'subject_id' => null,
            'city_id' => $city?->id ?? City::factory(),
            'lead' => ReminderLead::MorningOf,
        ]);
    }
}
