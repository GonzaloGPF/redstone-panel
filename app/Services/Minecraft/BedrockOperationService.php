<?php

namespace App\Services\Minecraft;

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Interfaces\MinecraftServerInterface;
use App\Models\ServerOperation;
use App\Services\ServerOverviewService;
use App\Services\ServerStatusService;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Switches the world the server plays, or restores the world of a backup, with the server stopped. The change is
 * undone when the server does not start again afterwards, and the server is started with what it had.
 *
 * A restore keeps the world it replaces next to the installation (bedrock-server.world.bak), until the next one.
 * The world of a backup is the folder of the archive that has a level.dat: the ones of the old script have the whole
 * path of the world, and the ones of the panel only its folder.
 *
 * It also backs up a world. While the server plays it, the server is told to hold its saves (save hold) and asked
 * until they are ready (save query): then it tells, in its log, the files to copy and their length, and the copy
 * of each file is cut to its length, as Bedrock asks for a consistent backup. Then it saves again (save resume).
 */
class BedrockOperationService
{
    /** Times the server is asked whether the save is ready to be copied, one second apart */
    private const int SAVE_QUERY_ATTEMPTS = 30;

    public function __construct(
        private readonly BedrockControlService $control,
        private readonly MinecraftServerInterface $server,
        private readonly ServerPropertiesService $properties,
    ) {}

    public function run(ServerOperation $operation): void
    {
        $operation->update(['status' => UpgradeStatuses::RUNNING, 'started_at' => now()]);

        try {
            $succeeded = match ($operation->type) {
                ServerOperationTypes::SWITCH_WORLD => $this->switchWorld($operation),
                ServerOperationTypes::RESTORE_BACKUP => $this->restoreBackup($operation),
                ServerOperationTypes::BACKUP => $this->backup($operation),
                ServerOperationTypes::UPDATE_SETTINGS => $this->updateSettings($operation),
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
     * Compresses the world into the folder of backups, as <slug of the folder>-backup-<date>.tar.gz (the name the old
     * script gave them): a second backup of the same day replaces the first one. The archive is written aside and
     * moved into place when it is complete, and then only the last backups of the world are kept.
     */
    private function backup(ServerOperation $operation): bool
    {
        $folder = $operation->target;
        $world = $this->serverPath("worlds/$folder");

        if ($folder !== basename($folder) || ! File::isDirectory($world)) {
            throw new RuntimeException("There is no world $folder");
        }

        $backups = config()->string('minecraft.backups_path');
        $prefix = Str::slug($folder) ?: 'world';
        $name = "$prefix-backup-".now()->format('M-d-y').'.tar.gz';
        $partial = "$backups/.$name.partial";
        $copy = $this->serverPath().'.backup';

        File::ensureDirectoryExists($backups);
        File::deleteDirectory($copy);

        try {
            $source = $this->worldToCompress($operation, $folder, $copy);

            $operation->addLog("Compressing $folder into $name");
            $this->control->command(['tar', '-czf', $partial, '-C', $source, $folder]);

            if (! File::move($partial, "$backups/$name")) {
                throw new RuntimeException("$name could not be put in the folder of backups");
            }

            $this->deleteOldBackups($operation, $backups, $prefix);
        } finally {
            File::deleteDirectory($copy);
            File::delete($partial);
        }

        return true;
    }

    /**
     * The folder that has the world to compress: the one of the server when it is stopped (nothing writes in it),
     * or a consistent copy of it when it plays. When the server plays without a console, the world is compressed
     * as it is, as the old script did.
     */
    private function worldToCompress(ServerOperation $operation, string $folder, string $copy): string
    {
        $worlds = $this->serverPath('worlds');

        if (! $this->server->status()['online']) {
            $operation->addLog('The server is stopped: compressing the world as it is');

            return $worlds;
        }

        try {
            $this->server->command('save hold');
        } catch (RuntimeException $exception) {
            $operation->addLog("The saves cannot be held ({$exception->getMessage()}): compressing the world while it is played");

            return $worlds;
        }

        $operation->addLog('Holding the saves of the server');

        try {
            $files = $this->savedFiles();
            $operation->addLog('Copying the '.count($files).' files of the save');

            foreach ($files as $path => $length) {
                if (! str_starts_with($path, "$folder/") || str_contains($path, '..')) {
                    throw new RuntimeException("The server asked to copy a file of another world: $path");
                }

                $this->copyCut("$worlds/$path", "$copy/$path", $length);
            }
        } finally {
            $this->server->command('save resume');
            $operation->addLog('Resuming the saves of the server');
        }

        return $copy;
    }

    /**
     * Asks the server whether the save is ready to be copied, until it is, and gives the files it lists, with their
     * length: "Data saved. Files are now ready to be copied." and, in the next line,
     * "GuadalCraft/db/000005.ldb:1234, GuadalCraft/level.dat:2345, ...", relative to the folder of worlds.
     *
     * @return array<string, int>
     */
    private function savedFiles(): array
    {
        $log = config()->string('minecraft.log_path');

        for ($attempt = 0; $attempt < self::SAVE_QUERY_ATTEMPTS; $attempt++) {
            clearstatcache(true, $log);
            $offset = File::exists($log) ? File::size($log) : 0;

            $this->server->command('save query');
            Sleep::for(1)->second();

            $answer = (string) @file_get_contents($log, offset: $offset);

            if (preg_match('/Files are now ready to be copied\.[^\n]*\n(?:\[[^]]*]\s*)?([^\n]+)/', $answer, $matches)) {
                return collect(explode(',', $matches[1]))
                    ->map(fn (string $entry) => trim($entry))
                    ->filter(fn (string $entry) => preg_match('/^.+:\d+$/', $entry) === 1)
                    ->mapWithKeys(fn (string $entry) => [Str::beforeLast($entry, ':') => (int) Str::afterLast($entry, ':')])
                    ->all();
            }
        }

        throw new RuntimeException('The server did not get the save ready to be copied');
    }

    /**
     * Copies a file and cuts the copy to the given length: what the server had written of it when the save was
     * ready. A file that grew since then has its new bytes left out.
     */
    private function copyCut(string $from, string $to, int $length): void
    {
        File::ensureDirectoryExists(dirname($to));

        if (! File::copy($from, $to)) {
            throw new RuntimeException("$from could not be copied");
        }

        $file = fopen($to, 'r+');

        if ($file === false || ! ftruncate($file, max(0, $length))) {
            throw new RuntimeException("$to could not be cut to $length bytes");
        }

        fclose($file);
    }

    /**
     * Deletes the backups of the world but the last ones (minecraft.backups_kept). The ones of other worlds stay.
     */
    private function deleteOldBackups(ServerOperation $operation, string $backups, string $prefix): void
    {
        collect(File::glob("$backups/$prefix-backup-*"))
            ->filter(fn (string $file) => preg_match('/\.(tar\.gz|tgz|zip)$/', $file) === 1)
            ->sortByDesc(fn (string $file) => File::lastModified($file))
            ->slice(max(1, config()->integer('minecraft.backups_kept')))
            ->each(function (string $file) use ($operation) {
                $operation->addLog('Deleting the old backup '.basename($file));
                File::delete($file);
            });
    }

    /**
     * Writes the new settings in server.properties, which the server reads when it starts: the players are warned
     * in the chat before it restarts. When it does not start with them, the file is put back as it was.
     */
    private function updateSettings(ServerOperation $operation): bool
    {
        $file = $this->serverPath('server.properties');
        $previous = File::exists($file) ? File::get($file) : null;

        $this->warnOfRestart($operation);

        return $this->whileStopped(
            $operation,
            change: function () use ($operation, $file) {
                $operation->addLog('Writing server.properties: '.implode(', ', array_keys($operation->payload ?? [])));
                $this->properties->write($file, $operation->payload ?? []);
            },
            undo: function () use ($file, $previous) {
                if ($previous === null) {
                    File::delete($file);
                } else {
                    File::put($file, $previous);
                }
            },
        );
    }

    /**
     * Tells the players in the chat that the server is about to restart, and gives them some seconds. A server that
     * does not play or has no console restarts without warning.
     */
    private function warnOfRestart(ServerOperation $operation): void
    {
        $seconds = config()->integer('minecraft.restart_warning');

        if ($seconds <= 0 || ! $this->server->status()['online']) {
            return;
        }

        try {
            // In the language of the admin who changed the settings: the queue has no one of its own
            $this->server->say(__('labels.restart_warning', ['seconds' => $seconds], $operation->createdBy?->preferredLocale()));
        } catch (Throwable $exception) {
            $operation->addLog('The players could not be warned: '.$exception->getMessage());

            return;
        }

        $operation->addLog("Players warned: restarting in $seconds seconds");
        Sleep::for($seconds)->seconds();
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
