<?php

namespace App\Jobs;

use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
use App\Services\Minecraft\BedrockOperationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs a switch of world or a restore in the queue: they stop the server for a while, so they are never done in a
 * request. Only one runs at a time, and it is never retried.
 */
class RunServerOperation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public ServerOperation $operation) {}

    public function uniqueId(): string
    {
        return 'server-operation';
    }

    public function handle(BedrockOperationService $operations): void
    {
        $operations->run($this->operation);
    }

    /**
     * An operation the worker could not finish (it timed out, it died) does not stay on the way for ever.
     */
    public function failed(?Throwable $exception): void
    {
        $operation = $this->operation->fresh();

        if ($operation && $operation->status->isActive()) {
            $operation->addLog('Error: '.($exception?->getMessage() ?? 'the operation did not finish'));
            $operation->update(['status' => UpgradeStatuses::FAILED, 'finished_at' => now()]);
        }
    }
}
