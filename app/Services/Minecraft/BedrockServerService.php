<?php

namespace App\Services\Minecraft;

use App\Interfaces\MinecraftServerInterface;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The Bedrock server of the VPS. Its status comes from the RakNet "unconnected ping": a UDP packet any client sends
 * to list a server, that needs no login nor access to the machine. The worlds and the settings are read from its
 * installation, in the same machine as the panel.
 *
 * @phpstan-import-type ServerStatus from MinecraftServerInterface
 * @phpstan-import-type World from MinecraftServerInterface
 * @phpstan-import-type GameSettings from MinecraftServerInterface
 * @phpstan-import-type Backup from MinecraftServerInterface
 */
class BedrockServerService implements MinecraftServerInterface
{
    /** The "offline message id" every unconnected packet of RakNet carries */
    private const string MAGIC = "\x00\xff\xff\x00\xfe\xfe\xfe\xfe\xfd\xfd\xfd\xfd\x12\x34\x56\x78";

    private const int UNCONNECTED_PING = 0x01;

    private const int UNCONNECTED_PONG = 0x1C;

    /** Id (1), time (8), server guid (8), magic (16) and the length of the text (2) */
    private const int PONG_HEADER_LENGTH = 35;

    public function __construct(
        private readonly string $host,
        private readonly int $port = 19132,
        private readonly float $timeout = 1.5,
        private readonly string $serverPath = '/home/minecraft/bedrock-server',
        private readonly string $backupsPath = '/home/minecraft/backups',
    ) {}

    /**
     * @return ServerStatus
     */
    public function status(): array
    {
        $started = hrtime(true);
        $response = $this->ping();
        $latency = (int) round((hrtime(true) - $started) / 1_000_000);

        $pong = $response === null ? null : $this->parsePong($response);

        return [
            'online' => $pong !== null,
            'address' => "{$this->host}:{$this->port}",
            'latency' => $pong === null ? null : $latency,
            'motd' => $pong['motd'] ?? null,
            'version' => $pong['version'] ?? null,
            'protocol' => $pong['protocol'] ?? null,
            'players' => $pong['players'] ?? null,
            'maxPlayers' => $pong['maxPlayers'] ?? null,
            'world' => $pong['world'] ?? null,
            'gameMode' => $pong['gameMode'] ?? null,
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
                $levelName = "$path/levelname.txt";

                return [
                    'name' => File::exists($levelName) ? trim(File::get($levelName)) ?: $folder : $folder,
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
        ];
    }

    /**
     * The compressed files of the folder of backups (the backup script keeps the last three).
     *
     * @return list<Backup>
     */
    public function backups(): array
    {
        if (! File::isDirectory($this->backupsPath)) {
            return [];
        }

        return array_values(collect(File::files($this->backupsPath))
            ->filter(fn ($file) => preg_match('/\.(tar\.gz|tgz|zip)$/', $file->getFilename()) === 1)
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'size' => (int) $file->getSize(),
                'createdAt' => Carbon::createFromTimestamp($file->getMTime())->toIso8601String(),
            ])
            ->all());
    }

    /**
     * Reads the answer of the server to the ping. The text is "MCPE;motd;protocol;version;players;max players;
     * server id;world;game mode;...", and anything that is not a pong of a Bedrock server is null.
     *
     * @return array{motd: string, protocol: int, version: string, players: int, maxPlayers: int, world: ?string, gameMode: ?string}|null
     */
    public function parsePong(string $response): ?array
    {
        if (strlen($response) < self::PONG_HEADER_LENGTH
            || ord($response[0]) !== self::UNCONNECTED_PONG
            || substr($response, 17, 16) !== self::MAGIC) {
            return null;
        }

        /** @var array{1: int} $length */
        $length = unpack('n', substr($response, 33, 2));
        $fields = explode(';', substr($response, self::PONG_HEADER_LENGTH, $length[1]));

        if (count($fields) < 6 || ! in_array($fields[0], ['MCPE', 'MCEE'], true)) {
            return null;
        }

        return [
            'motd' => $fields[1],
            'protocol' => (int) $fields[2],
            'version' => $fields[3],
            'players' => (int) $fields[4],
            'maxPlayers' => (int) $fields[5],
            'world' => ($fields[7] ?? '') !== '' ? $fields[7] : null,
            'gameMode' => ($fields[8] ?? '') !== '' ? $fields[8] : null,
        ];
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
     * Sends the ping and waits for the pong. Null when the server does not answer in time.
     */
    private function ping(): ?string
    {
        $socket = @stream_socket_client("udp://{$this->host}:{$this->port}", timeout: $this->timeout);

        if ($socket === false) {
            return null;
        }

        try {
            stream_set_timeout($socket, (int) $this->timeout, (int) (fmod($this->timeout, 1) * 1_000_000));

            $packet = chr(self::UNCONNECTED_PING)
                .pack('J', (int) (microtime(true) * 1000))
                .self::MAGIC
                .pack('J', random_int(0, PHP_INT_MAX));

            if (@fwrite($socket, $packet) === false) {
                return null;
            }

            $response = @fread($socket, 2048);

            return $response === false || $response === '' ? null : $response;
        } finally {
            fclose($socket);
        }
    }
}
