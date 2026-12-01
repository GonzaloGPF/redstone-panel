<?php

namespace Database\Seeders;

use App\Models\Player;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class PlayerSeeder extends Seeder
{
    /**
     * A small server, as the real one: two players who played some evenings a few months ago, and a friend who came
     * once. The real players come from the log of the server (minecraft:read-log).
     */
    public function run(): void
    {
        $players = [
            'Steve42' => 18,
            'Alex_Rose' => 15,
            'CreeperPal' => 1,
        ];

        foreach ($players as $name => $evenings) {
            $player = Player::factory()->create(['name' => $name]);

            $sessions = collect(range(1, $evenings))
                ->map(fn () => Carbon::instance(fake()->dateTimeBetween('-5 months', '-3 months'))->setTime(fake()->numberBetween(19, 22), fake()->numberBetween(0, 59)))
                ->sort()
                ->map(fn (Carbon $connected) => [
                    'connected_at' => $connected,
                    'disconnected_at' => $connected->copy()->addMinutes(fake()->numberBetween(30, 150)),
                ]);

            $player->sessions()->createMany($sessions->all());
            $player->update([
                'first_seen_at' => $sessions->first()['connected_at'],
                'last_seen_at' => $sessions->last()['disconnected_at'],
            ]);
        }
    }
}
