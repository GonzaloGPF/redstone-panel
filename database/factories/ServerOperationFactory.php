<?php

namespace Database\Factories;

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServerOperation>
 */
class ServerOperationFactory extends Factory
{
    /**
     * Define the model's default state: a switch of world waiting in the queue.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ServerOperationTypes::SWITCH_WORLD,
            'target' => 'Creative island',
            'status' => UpgradeStatuses::PENDING,
            'log' => [],
        ];
    }

    public function restore(string $backup = 'guadalcraft-backup-Dec-01-26.tar.gz'): static
    {
        return $this->state(fn () => ['type' => ServerOperationTypes::RESTORE_BACKUP, 'target' => $backup]);
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => UpgradeStatuses::RUNNING, 'started_at' => now()]);
    }

    public function succeeded(): static
    {
        return $this->state(fn () => [
            'status' => UpgradeStatuses::SUCCEEDED,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }
}
