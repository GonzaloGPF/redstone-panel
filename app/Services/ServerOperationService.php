<?php

namespace App\Services;

use App\Enums\ServerOperationTypes;
use App\Interfaces\MinecraftServerInterface;
use App\Jobs\RunServerOperation;
use App\Models\ServerOperation;
use App\Models\ServerUpgrade;

/**
 * Whether the world of the server can be switched, a backup restored or the world backed up right now, and the
 * start of those operations, which the queue runs (see BedrockOperationService). The last one is shown in the dashboard.
 *
 * @phpstan-type OperationSummary array{id: string, type: string, target: string, status: string, startedAt: ?string, finishedAt: ?string, log: list<array{at: string, message: string}>}
 */
class ServerOperationService
{
    public function __construct(private readonly MinecraftServerInterface $server) {}

    /**
     * Why the server cannot be touched now, translated, or null when it can: the demo server cannot, and only one
     * upgrade or operation is on the way at a time.
     */
    public function reasonNotToOperate(): ?string
    {
        if (config('minecraft.driver') !== 'bedrock') {
            return tl('operation_not_available');
        }

        if (ServerUpgrade::query()->active()->exists() || ServerOperation::query()->active()->exists()) {
            return tl('operation_in_progress');
        }

        return null;
    }

    /**
     * Why the world the server plays cannot be backed up now, translated, or null when it can.
     */
    public function reasonNotToBackup(): ?string
    {
        return $this->reasonNotToOperate() ?? ($this->server->settings()['levelName'] ? null : tl('no_current_world'));
    }

    /**
     * Sends a backup of the world the server plays now to the queue.
     */
    public function backup(): ServerOperation
    {
        return $this->start(ServerOperationTypes::BACKUP, (string) $this->server->settings()['levelName']);
    }

    /**
     * Records the operation and sends it to the queue.
     *
     * @param  array<string, string>|null  $payload  What it needs besides its target (see ServerOperation)
     */
    public function start(ServerOperationTypes $type, string $target, ?array $payload = null): ServerOperation
    {
        $operation = ServerOperation::query()->create(['type' => $type, 'target' => $target, 'payload' => $payload]);

        RunServerOperation::dispatch($operation);

        return $operation;
    }

    /**
     * The last operation, with its log.
     *
     * @return OperationSummary|null
     */
    public function last(): ?array
    {
        $operation = ServerOperation::query()->latest('id')->first();

        if (! $operation) {
            return null;
        }

        return [
            'id' => $operation->id,
            'type' => $operation->type->value,
            'target' => $operation->target,
            'status' => $operation->status->value,
            'startedAt' => $operation->started_at?->toIso8601String(),
            'finishedAt' => $operation->finished_at?->toIso8601String(),
            'log' => $operation->log ?? [],
        ];
    }
}
