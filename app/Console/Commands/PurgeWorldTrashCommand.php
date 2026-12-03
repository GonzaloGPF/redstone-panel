<?php

namespace App\Console\Commands;

use App\Models\ServerOperation;
use App\Services\Minecraft\WorldTrashService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('minecraft:purge-trash')]
#[Description('Deletes for good the worlds that have been in the trash longer than minecraft.trash_days')]
class PurgeWorldTrashCommand extends Command
{
    /**
     * Execute the console command. It waits for the next day when an operation is on the way, as it could be
     * taking a world out of the trash.
     */
    public function handle(WorldTrashService $trash): int
    {
        if (ServerOperation::query()->active()->exists()) {
            $this->components->warn(tl('operation_in_progress'));

            return self::FAILURE;
        }

        $purged = $trash->purge();

        foreach ($purged as $entry) {
            $this->components->info("Deleted for good: $entry");
        }

        $this->components->info(count($purged).' worlds deleted from the trash.');

        return self::SUCCESS;
    }
}
