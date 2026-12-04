<?php

namespace App\Services\Minecraft;

use App\Interfaces\MinecraftServerInterface;
use App\Models\PlayerSession;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * The Bedrock server of the VPS, in the same machine as the panel. With the NetherNet transport the server does
 * not answer the classic ping of the network any more, so its status comes from the machine: the service has to be
 * active and its log has to say that it has started. The players connected are the sessions the log has opened
 * (see BedrockLogService), and the worlds, the settings and the backups are read from the disk.
 *
 * @phpstan-import-type ServerStatus from MinecraftServerInterface
 * @phpstan-import-type World from MinecraftServerInterface
 * @phpstan-import-type GameSettings from MinecraftServerInterface
 * @phpstan-import-type Backup from MinecraftServerInterface
 * @phpstan-import-type TrashedWorld from MinecraftServerInterface
 * @phpstan-import-type Addon from MinecraftServerInterface
 * @phpstan-import-type TrashedAddon from MinecraftServerInterface
 */
class BedrockServerService implements MinecraftServerInterface
{
    public function __construct(
        private readonly string $host,
        private readonly int $port = 19132,
        private readonly string $serverPath = '/home/minecraft/bedrock-server',
        private readonly string $backupsPath = '/home/minecraft/backups',
        private readonly string $service = 'bedrock',
        private readonly string $systemctl = '/usr/bin/systemctl',
        private readonly string $consolePath = '/run/bedrock.stdin',
    ) {}

    /**
     * @return ServerStatus
     */
    public function status(): array
    {
        $properties = $this->properties();
        $start = app(BedrockLogService::class)->lastStart();
        $online = $start['startedAt'] !== null && $this->serviceIsActive();

        return [
            'online' => $online,
            'edition' => 'bedrock',
            'address' => "{$this->host}:{$this->port}",
            'motd' => $properties['server-name'] ?? null,
            'version' => $start['version'],
            'players' => $online ? PlayerSession::query()->open()->distinct()->count('player_id') : null,
            'maxPlayers' => isset($properties['max-players']) ? (int) $properties['max-players'] : null,
            'world' => $properties['level-name'] ?? null,
            'gameMode' => $properties['gamemode'] ?? null,
            'startedAt' => $online ? $start['startedAt']->toIso8601String() : null,
            'checkedAt' => now()->toIso8601String(),
        ];
    }

    /**
     * The folders of worlds/. Their name is the one of their levelname.txt, and the current one is the folder
     * that server.properties says (level-name).
     *
     * @return list<World>
     */
    public function worlds(): array
    {
        $worldsPath = "{$this->serverPath}/worlds";

        if (! File::isDirectory($worldsPath)) {
            return [];
        }

        $current = $this->properties()['level-name'] ?? null;

        return array_values(collect(File::directories($worldsPath))
            ->map(function (string $path) use ($current) {
                $folder = basename($path);

                return [
                    'name' => $this->levelNameIn($path) ?? $folder,
                    'folder' => $folder,
                    'current' => $folder === $current,
                    'size' => $this->directorySize($path),
                    'modifiedAt' => Carbon::createFromTimestamp(File::lastModified($path))->toIso8601String(),
                ];
            })
            ->sortBy([['current', 'desc'], ['name', 'asc']])
            ->all());
    }

    /**
     * The folders of the trash (see WorldTrashService), with the name of their levelname.txt.
     *
     * @return list<TrashedWorld>
     */
    public function trashedWorlds(): array
    {
        $trash = app(WorldTrashService::class);

        return array_map(fn (array $entry) => [
            'name' => $this->levelNameIn($entry['path']) ?? $entry['folder'],
            'entry' => $entry['entry'],
            'folder' => $entry['folder'],
            'size' => $this->directorySize($entry['path']),
            'trashedAt' => $entry['trashedAt']->toIso8601String(),
            'purgedAt' => $trash->purgedAt($entry['trashedAt'])->toIso8601String(),
        ], $trash->entries());
    }

    /**
     * The packs of the library of addons (see AddonLibraryService), with the worlds that list them.
     *
     * @return list<Addon>
     */
    public function addons(): array
    {
        $library = app(AddonLibraryService::class);
        $worlds = $library->worldsPacks();

        return array_map(fn (array $pack) => [
            'uuid' => $pack['uuid'],
            'name' => $pack['name'],
            'description' => $pack['description'],
            'type' => $pack['type'],
            'version' => implode('.', $pack['version']),
            'minEngineVersion' => $pack['minEngineVersion'] ? implode('.', $pack['minEngineVersion']) : null,
            'scripts' => $pack['scripts'],
            'dependencies' => $pack['dependencies'],
            'missing' => $library->missingFor($pack),
            'size' => $this->directorySize($pack['path']),
            'worlds' => array_keys(array_filter($worlds, fn (array $packs) => in_array($pack['uuid'], $packs, true))),
        ], $library->packs());
    }

    /**
     * The packs of the trash of the addons (see AddonTrashService).
     *
     * @return list<TrashedAddon>
     */
    public function trashedAddons(): array
    {
        $trash = app(AddonTrashService::class);
        $library = app(AddonLibraryService::class);

        return array_values(array_filter(array_map(function (array $entry) use ($trash, $library) {
            $pack = $library->read($entry['path']);

            return $pack ? [
                'uuid' => $pack['uuid'],
                'name' => $pack['name'],
                'type' => $pack['type'],
                'version' => implode('.', $pack['version']),
                'entry' => $entry['entry'],
                'size' => $this->directorySize($entry['path']),
                'trashedAt' => $entry['trashedAt']->toIso8601String(),
                'purgedAt' => $trash->purgedAt($entry['trashedAt'])->toIso8601String(),
            ] : null;
        }, $trash->entries())));
    }

    /**
     * @return GameSettings
     */
    public function settings(): array
    {
        $properties = $this->properties();

        return [
            'levelName' => $properties['level-name'] ?? null,
            'gameMode' => $properties['gamemode'] ?? null,
            'difficulty' => $properties['difficulty'] ?? null,
            'maxPlayers' => isset($properties['max-players']) ? (int) $properties['max-players'] : null,
            'allowCheats' => isset($properties['allow-cheats']) ? $properties['allow-cheats'] === 'true' : null,
            'viewDistance' => isset($properties['view-distance']) ? (int) $properties['view-distance'] : null,
            'serverName' => $properties['server-name'] ?? null,
            'forceGameMode' => isset($properties['force-gamemode']) ? $properties['force-gamemode'] === 'true' : null,
            'tickDistance' => isset($properties['tick-distance']) ? (int) $properties['tick-distance'] : null,
            'playerIdleTimeout' => isset($properties['player-idle-timeout']) ? (int) $properties['player-idle-timeout'] : null,
            'defaultPlayerPermissionLevel' => $properties['default-player-permission-level'] ?? null,
            'texturepackRequired' => isset($properties['texturepack-required']) ? $properties['texturepack-required'] === 'true' : null,
            'allowList' => isset($properties['allow-list']) ? $properties['allow-list'] === 'true' : null,
        ];
    }

    /**
     * The compressed files of the folder of backups, with the world they are of: their name starts with the slug of
     * its folder (guadalcraft-backup-Dec-02-26.tar.gz), and it is the name of the folder when the world is here.
     *
     * @return list<Backup>
     */
    public function backups(): array
    {
        if (! File::isDirectory($this->backupsPath)) {
            return [];
        }

        $worldsPath = "{$this->serverPath}/worlds";
        $folders = collect(File::isDirectory($worldsPath) ? File::directories($worldsPath) : [])
            ->map(fn (string $path) => basename($path))
            ->keyBy(fn (string $folder) => Str::slug($folder));

        return array_values(collect(File::files($this->backupsPath))
            ->filter(fn ($file) => preg_match('/\.(tar\.gz|tgz|zip)$/', $file->getFilename()) === 1)
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'world' => $folders->get($prefix = Str::before($file->getFilename(), '-backup-'), $prefix),
                'size' => (int) $file->getSize(),
                'createdAt' => Carbon::createFromTimestamp($file->getMTime())->toIso8601String(),
            ])
            ->all());
    }

    /**
     * Writes "say <message>" in the console of the server, for the chat of the players.
     */
    public function say(string $message): void
    {
        $this->command("say $message");
    }

    /**
     * Writes a command in the console of the server: the FIFO that systemd gives it as its standard input
     * (bedrock.socket, see the README). It is a single line, so nothing else gets to the console.
     * The FIFO is opened for reading and writing, so it never blocks, whether the server reads it or not.
     */
    public function command(string $command): void
    {
        $line = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $command));

        if ($line === '') {
            return;
        }

        if (! file_exists($this->consolePath) || filetype($this->consolePath) !== 'fifo') {
            throw new RuntimeException("The console of the server is not there: {$this->consolePath}");
        }

        $console = @fopen($this->consolePath, 'r+');

        if ($console === false || fwrite($console, "$line\n") === false) {
            throw new RuntimeException("The console of the server cannot be written: {$this->consolePath}");
        }

        fclose($console);
    }

    /**
     * The name of the world of a folder, as its levelname.txt says, if it says it.
     */
    private function levelNameIn(string $path): ?string
    {
        $file = "$path/levelname.txt";

        return File::exists($file) ? trim(File::get($file)) ?: null : null;
    }

    /**
     * The key=value lines of server.properties, without the comments.
     *
     * @return array<string, string>
     */
    private function properties(): array
    {
        $file = "{$this->serverPath}/server.properties";

        if (! File::exists($file)) {
            return [];
        }

        return collect(preg_split('/\R/', File::get($file)) ?: [])
            ->map(fn (string $line) => trim($line))
            ->reject(fn (string $line) => $line === '' || str_starts_with($line, '#') || ! str_contains($line, '='))
            ->mapWithKeys(function (string $line) {
                [$key, $value] = explode('=', $line, 2);

                return [trim($key) => trim($value)];
            })
            ->all();
    }

    /**
     * The bytes of the files of a folder, the ones of its subfolders included.
     */
    private function directorySize(string $path): int
    {
        $size = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $size += $file->getSize();
        }

        return $size;
    }

    /**
     * Whether systemd says the service runs: a server that died without a word in its log is not online.
     */
    private function serviceIsActive(): bool
    {
        return Process::timeout(5)->run([$this->systemctl, 'is-active', '--quiet', $this->service])->successful();
    }
}
