<?php

namespace Database\Factories;

use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstSeen = fake()->dateTimeBetween('-6 months', '-1 month');

        return [
            'name' => fake()->unique()->userName(),
            'xuid' => (string) fake()->unique()->numberBetween(2535400000000000, 2535499999999999),
            'first_seen_at' => $firstSeen,
            'last_seen_at' => fake()->dateTimeBetween($firstSeen, 'now'),
        ];
    }
}
