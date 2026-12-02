<?php

namespace App\Services\Minecraft;

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
use App\Services\ServerOverviewService;
use App\Services\ServerStatusService;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Switches the world the server plays, or restores the world of a backup, with the server stopped. The change is
 * undone when the server does not start again afterwards, and the server is started with what it had.
 *
 * A restore keeps the world it replaces next to the installation (bedrock-server.world.bak), until the next one.
 * The backups are tar.gz of the folder of the world with its whole path (as minecraft_backup.sh makes them), so the
 * world is the folder of the archive that has a level.dat.
 */
class BedrockOperationService
{
    public function __construct(private readonly BedrockControlService $control) {}

    public function run(ServerOperation $operation): void
    {
        $operation->update(['status' => UpgradeStatuses::RUNNING, 'started_at' => now()]);

        try {
            $succeeded = match ($operation->type) {
                ServerOperationTypes::SWITCH_WORLD => $this->switchWorld($operation),
                ServerOperationTypes::RESTORE_BACKUP => $this->restoreBackup($operation),
            };
        } catch (Throwable $exception) {
            $operation->addLog('Error: '.$exception->getMessage());
            $succeeded = false;
        } finally {
            Cache::forget(ServerStatusService::CACHE_KEY);
            Cache::forget(ServerOverviewService::INSTALLATION_CACHE_KEY);
        }

        if ($succeeded) {
            $operation->addLog('Finished');
        }

        $operation->update(['status' => $succeeded ? UpgradeStatuses::SUCCEEDED : UpgradeStatuses::FAILED, 'finished_at' => now()]);
    }

    private function switchWorld(ServerOperation $operation): bool
    {
        $folder = $operation->target;
        $previous = $this->levelName();

        if ($folder !== basename($folder) || ! File::isDirectory($this->serverPath("worlds/$folder"))) {
            throw new RuntimeException("There is no world $folder");
        }

        if ($folder === $previous) {
            throw new RuntimeException("The server already plays $folder");
        }

        return $this->whileStopped(
            $operation,
            change: function () use ($operation, $previous, $folder) {
                $operation->addLog("Switching the world from $previous to $folder");
                $this->setLevelName($folder);
            },
            undo: fn () => $this->setLevelName($previous),
        );
    }

    private function restoreBackup(ServerOperation $operation): bool
    {
        $name = $operation->target;
        $archive = config()->string('minecraft.backups_path')."/$name";

        if ($name !== basename($name) || ! preg_match('/\.(tar\.gz|tgz|zip)$/', $name) || ! File::exists($archive)) {
            throw new RuntimeException("There is no backup $name");
        }

        $unpacked = $this->serverPath().'.restore';
        $kept = $this->serverPath().'.world.bak';
        File::deleteDirectory($unpacked);
        File::ensureDirectoryExists($unpacked);

        try {
            $operation->addLog("Unpacking $name");
            $this->control->command(str_ends_with($name, '.zip')
                ? ['unzip', '-q', $archive, '-d', $unpacked]
                : ['tar', '-xzf', $archive, '-C', $unpacked]);

            $world = $this->worldIn($unpacked);
            $folder = basename($world);
            $target = $this->serverPath("worlds/$folder");
            $previous = $this->levelName();
            $done = collect(); // What the change did, for the undo: 'replaced' and 'placed'

            return $this->whileStopped(
                $operation,
                change: function () use ($operation, $world, $folder, $target, $kept, $previous, $done) {
                    if (File::isDirectory($target)) {
                        $operation->addLog("Keeping the current $folder in ".basename($kept));
                        File::deleteDirectory($kept);
                        $this->move($target, $kept);
                        $done->push('replaced');
                    }

                    $operation->addLog("Putting $folder of the backup in its place");
                    File::ensureDirectoryExists(dirname($target));
                    $this->move($world, $target);
                    $done->push('placed');

                    if ($folder !== $previous) {
                        $operation->addLog("Switching the world from $previous to $folder");
                        $this->setLevelName($folder);
                    }
                },
                undo: function () use ($target, $kept, $previous, $done) {
                    if ($done->contains('placed')) {
                        File::deleteDirectory($target);
                    }

                    if ($done->contains('replaced')) {
                        $this->move($kept, $target);
                    }

                    $this->setLevelName($previous);
                },
            );
        } finally {
            File::deleteDirectory($unpacked);
        }
    }

    /**
     * Stops the server, makes the change and starts it again. When something goes wrong, the change is undone and
     * the server is started again, as it was. Whether it went well.
     *
     * @param  Closure(): void  $change
     * @param  Closure(): void  $undo
     */
    private function whileStopped(ServerOperation $operation, Closure $change, Closure $undo): bool
    {
        $operation->addLog('Stopping the server');
        $this->control->stop();

        try {
            $change();

            $operation->addLog('Starting the server');
            $startedFrom = now()->startOfSecond();
            $this->control->start();
            $this->control->waitUntilStarted($startedFrom, $operation->addLog(...));

            return true;
        } catch (Throwable $exception) {
            $operation->addLog('Error: '.$exception->getMessage());
        }

        try {
            $operation->addLog('Putting everything back as it was');
            $this->control->stop();
            $undo();
            $operation->addLog('Starting the server again');
            $this->control->start();
        } catch (Throwable $exception) {
            $operation->addLog('The server could not be recovered: '.$exception->getMessage());
        }

        return false;
    }

    /**
     * The folder of the archive that has the level.dat closest to its root: the world.
     */
    private function worldIn(string $path): string
    {
        $levels = collect(File::allFiles($path))
            ->filter(fn ($file) => $file->getFilename() === 'level.dat')
            ->sortBy(fn ($file) => substr_count($file->getPathname(), DIRECTORY_SEPARATOR));

        if ($levels->isEmpty()) {
            throw new RuntimeException('The backup has no world in it (no level.dat)');
        }

        return $levels->first()->getPath();
    }

    /**
     * The folder of the world that server.properties says (level-name).
     */
    private function levelName(): ?string
    {
        $properties = $this->serverPath('server.properties');

        return File::exists($properties) && preg_match('/^\s*level-name\s*=(.*)$/m', File::get($properties), $matches)
            ? trim($matches[1])
            : null;
    }

    /**
     * Sets level-name in server.properties, leaving the rest of the file as it is.
     */
    private function setLevelName(?string $folder): void
    {
        if ($folder === null) {
            return;
        }

        $file = $this->serverPath('server.properties');
        $content = File::exists($file) ? File::get($file) : '';
        $line = "level-name=$folder";

        $content = preg_match('/^\s*level-name\s*=.*$/m', $content)
            ? (string) preg_replace_callback('/^\s*level-name\s*=.*$/m', fn () => $line, $content, 1)
            : ltrim(rtrim($content)."\n$line\n");

        File::put($file, $content);
    }

    private function serverPath(string $path = ''): string
    {
        return rtrim(config()->string('minecraft.server_path').'/'.$path, '/');
    }

    private function move(string $from, string $to): void
    {
        if (! File::moveDirectory($from, $to)) {
            throw new RuntimeException("$from could not be moved to $to");
        }
    }
}
