<?php

namespace App\Jobs;

use App\Services\Minecraft\PlayerAccessService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Takes the users of the panel to the allowlist and the permissions of the server (see PlayerAccessService). Many
 * changes at once are one sync: it is not queued again while it waits, and a change while it runs queues another one.
 */
class SyncPlayerAccess implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function uniqueId(): string
    {
        return 'sync-player-access';
    }

    public function handle(PlayerAccessService $access): void
    {
        $access->sync();
    }
}
