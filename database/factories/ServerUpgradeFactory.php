<?php

namespace Database\Factories;

use App\Enums\UpgradeStatuses;
use App\Models\ServerUpgrade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServerUpgrade>
 */
class ServerUpgradeFactory extends Factory
{
    /**
     * Define the model's default state: an upgrade waiting in the queue.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_version' => '1.26.52',
            'to_version' => '1.26.66.1',
            'download_url' => 'https://www.minecraft.net/bedrockdedicatedserver/bin-linux/bedrock-server-1.26.66.1.zip',
            'status' => UpgradeStatuses::PENDING,
            'log' => [],
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => UpgradeStatuses::RUNNING, 'started_at' => now()]);
    }

    public function succeeded(): static
    {
        return $this->state(fn () => [
            'status' => UpgradeStatuses::SUCCEEDED,
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => UpgradeStatuses::FAILED,
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
        ]);
    }
}
