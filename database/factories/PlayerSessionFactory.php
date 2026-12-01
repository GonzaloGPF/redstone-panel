<?php

namespace Database\Factories;

use App\Models\Player;
use App\Models\PlayerSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlayerSession>
 */
class PlayerSessionFactory extends Factory
{
    /**
     * Define the model's default state: a session that ended, of an hour or so.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $connected = fake()->dateTimeBetween('-3 months', '-1 day');

        return [
            'player_id' => Player::factory(),
            'connected_at' => $connected,
            'disconnected_at' => (clone $connected)->modify('+'.fake()->numberBetween(10, 180).' minutes'),
        ];
    }

    /**
     * A session on the way: the player is connected.
     */
    public function open(): static
    {
        return $this->state(fn () => [
            'connected_at' => now()->subMinutes(fake()->numberBetween(5, 90)),
            'disconnected_at' => null,
        ]);
    }
}
