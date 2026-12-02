<?php

namespace App\Console\Commands;

use App\Services\ServerOperationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('minecraft:backup')]
#[Description('Backs up the world the Bedrock server plays, in the queue, keeping the last backups of each world')]
class BackupWorldCommand extends Command
{
    /**
     * Execute the console command. It fails when the backup cannot be made now, so the scheduler tells it.
     */
    public function handle(ServerOperationService $operations): int
    {
        if ($reason = $operations->reasonNotToBackup()) {
            $this->components->warn($reason);

            return self::FAILURE;
        }

        $operation = $operations->backup();

        $this->components->info("Backup of {$operation->target} sent to the queue.");

        return self::SUCCESS;
    }
}
