<?php

namespace Database\Factories;

use App\Models\SavedItem;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedItem>
 */
class SavedItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'temple',
            'item_id' => Temple::factory(),
        ];
    }
}
