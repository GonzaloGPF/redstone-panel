<?php

namespace App\Console\Commands;

use App\Services\Minecraft\BedrockLogService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('minecraft:read-log')]
#[Description('Reads the new lines of the log of the Bedrock server: the players who connect and disconnect, and its version')]
class ReadServerLogCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BedrockLogService $log): int
    {
        if (config('minecraft.driver') !== 'bedrock') {
            $this->components->info('The demo server has no log to read.');

            return self::SUCCESS;
        }

        $lines = $log->read();

        $this->components->info("Lines read: $lines");

        return self::SUCCESS;
    }
}
