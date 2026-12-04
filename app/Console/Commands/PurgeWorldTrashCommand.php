<?php

namespace App\Console\Commands;

use App\Models\ServerOperation;
use App\Services\Minecraft\AddonTrashService;
use App\Services\Minecraft\WorldTrashService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('minecraft:purge-trash')]
#[Description('Deletes for good the worlds and addons that have been in their trash longer than minecraft.trash_days')]
class PurgeWorldTrashCommand extends Command
{
    /**
     * Execute the console command. It waits for the next day when an operation is on the way, as it could be
     * taking a world or an addon out of the trash.
     */
    public function handle(WorldTrashService $worldTrash, AddonTrashService $addonTrash): int
    {
        if (ServerOperation::query()->active()->exists()) {
            $this->components->warn(tl('operation_in_progress'));

            return self::FAILURE;
        }

        foreach (['worlds' => $worldTrash, 'addons' => $addonTrash] as $kind => $trash) {
            $purged = $trash->purge();

            foreach ($purged as $entry) {
                $this->components->info("Deleted for good: $entry");
            }

            $this->components->info(count($purged)." $kind deleted from the trash.");
        }

        return self::SUCCESS;
    }
}
