<?php

namespace App\Jobs;

use App\Enums\UpgradeStatuses;
use App\Models\ServerUpgrade;
use App\Services\Minecraft\BedrockUpgradeService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs an upgrade of the server in the queue: it stops the server for a while, so it is never done in a request.
 * Only one runs at a time, and it is never retried: a failed upgrade is looked at before trying again.
 */
class UpgradeServer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public ServerUpgrade $upgrade) {}

    public function uniqueId(): string
    {
        return 'server-upgrade';
    }

    public function handle(BedrockUpgradeService $upgrades): void
    {
        $upgrades->run($this->upgrade);
    }

    /**
     * An upgrade the worker could not finish (it timed out, it died) does not stay on the way for ever.
     */
    public function failed(?Throwable $exception): void
    {
        $upgrade = $this->upgrade->fresh();

        if ($upgrade && $upgrade->status->isActive()) {
            $upgrade->addLog('Error: '.($exception?->getMessage() ?? 'the upgrade did not finish'));
            $upgrade->update(['status' => UpgradeStatuses::FAILED, 'finished_at' => now()]);
        }
    }
}
