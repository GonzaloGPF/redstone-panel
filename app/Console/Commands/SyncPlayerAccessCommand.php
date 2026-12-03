<?php

namespace App\Console\Commands;

use App\Services\Minecraft\PlayerAccessService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('minecraft:sync-players')]
#[Description('Writes the users of the panel in the allowlist and the permissions of the Bedrock server, and makes it read them')]
class SyncPlayerAccessCommand extends Command
{
    /**
     * Execute the console command. The panel does it by itself when a user changes: this is for the first time, or
     * after touching the files by hand.
     */
    public function handle(PlayerAccessService $access): int
    {
        if (config('minecraft.driver') !== 'bedrock') {
            $this->components->info('The demo server has no allowlist.');

            return self::SUCCESS;
        }

        $access->sync();

        $this->components->info('The allowlist and the permissions of the server are the ones of the panel.');

        return self::SUCCESS;
    }
}
