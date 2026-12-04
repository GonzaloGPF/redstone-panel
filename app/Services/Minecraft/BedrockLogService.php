<?php

namespace App\Services\Minecraft;

use App\Models\Player;
use App\Models\PlayerSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads what the Bedrock server writes in its log (the output the service appends to a file) and keeps what
 * matters of it: who connects and disconnects, and the version the server says when it starts. Only the lines
 * written since the last reading are read, so it can run every minute; a log that was rotated is read from the
 * start, and a line that is still being written waits for the next reading.
 *
 * The start of the server is remembered too: the server keeps writing while it runs (an AutoCompaction every few
 * minutes), so after a few days its start is no longer in the end of the log.
 */
class BedrockLogService
{
    public const string POSITION_KEY = 'minecraft.log_position';

    public const string VERSION_KEY = 'minecraft.log_version';

    public const string STARTED_KEY = 'minecraft.log_started_at';

    /** [2026-12-01 21:04:05:123 INFO] ... */
    private const string TIME = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/';

    private const string CONNECTED = '/Player connected:\s*(.+?),\s*xuid:\s*(\d*)/';

    private const string DISCONNECTED = '/Player disconnected:\s*(.+?),\s*xuid:\s*(\d*)/';

    private const string VERSION = '/\bVersion:?\s+(\d+(?:\.\d+){2,3})\b/';

    private const string STARTING = '/Starting Server/i';

    private const string STARTED = '/Server started\./i';

    /** The end of the log is enough to know how the last start went */
    private const int TAIL_BYTES = 65_536;

    /**
     * Reads the new lines of the log, and gives how many were read.
     */
    public function read(?string $path = null): int
    {
        $path ??= config()->string('minecraft.log_path');

        if (! is_file($path) || ! is_readable($path)) {
            return 0;
        }

        $lines = $this->newLines($path);

        DB::transaction(function () use ($lines) {
            foreach ($lines as $line) {
                $this->apply($line);
            }
        });

        return count($lines);
    }

    /**
     * How the last start of the server went, from the end of the log: when it said it had started (null while it is
     * starting, or if it never said it) and the version it said. When the end of the log no longer has the start,
     * the one remembered is given.
     *
     * @return array{startedAt: ?Carbon, version: ?string}
     */
    public function lastStart(): array
    {
        $lines = $this->tail();
        $starting = null;

        foreach ($lines as $index => $line) {
            if (preg_match(self::STARTING, $line)) {
                $starting = $index;
            }
        }

        $startedAt = null;
        $version = null;
        $said = $starting !== null;

        foreach (array_slice($lines, $starting ?? 0) as $line) {
            if (! $version && preg_match(self::VERSION, $line, $matches)) {
                $version = $matches[1];
            }

            if (! $startedAt && preg_match(self::STARTED, $line)) {
                $startedAt = $this->timeOf($line);
                $said = true;
            }
        }

        if ($said) {
            $this->rememberStart($startedAt);
        } else {
            $startedAt = $this->rememberedStart();
        }

        return ['startedAt' => $startedAt, 'version' => $version ?? $this->version()];
    }

    /**
     * The version of the server, with its four parts, as it said the last time it started.
     */
    public function version(): ?string
    {
        $version = Cache::get(self::VERSION_KEY);

        return is_string($version) ? $version : null;
    }

    /**
     * The last lines of the log.
     *
     * @return list<string>
     */
    private function tail(): array
    {
        $path = config()->string('minecraft.log_path');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $offset = max(0, (int) filesize($path) - self::TAIL_BYTES);

        return preg_split('/\r?\n/', (string) file_get_contents($path, offset: $offset)) ?: [];
    }

    /**
     * The complete lines written since the last reading. The position is kept with the inode of the file: when the
     * file is another one, or it is shorter than the position, it was rotated, and it is read from the start.
     *
     * @return list<string>
     */
    private function newLines(string $path): array
    {
        $inode = (int) fileinode($path);
        $size = (int) filesize($path);
        /** @var array{inode: int, offset: int}|null $position */
        $position = Cache::get(self::POSITION_KEY);
        $offset = $position && $position['inode'] === $inode && $position['offset'] <= $size ? $position['offset'] : 0;

        $content = (string) file_get_contents($path, offset: $offset);
        $complete = strrpos($content, "\n");

        if ($complete === false) {
            return [];
        }

        Cache::forever(self::POSITION_KEY, ['inode' => $inode, 'offset' => $offset + $complete + 1]);

        return array_values(array_filter(
            preg_split('/\r?\n/', substr($content, 0, $complete)) ?: [],
            fn (string $line) => trim($line) !== '',
        ));
    }

    private function apply(string $line): void
    {
        $at = $this->timeOf($line);

        match (true) {
            (bool) preg_match(self::CONNECTED, $line, $matches) => $this->connected($matches[1], $matches[2], $at),
            (bool) preg_match(self::DISCONNECTED, $line, $matches) => $this->disconnected($matches[1], $matches[2], $at),
            (bool) preg_match(self::STARTING, $line) => $this->starting($at),
            (bool) preg_match(self::STARTED, $line) => $this->rememberStart($at),
            (bool) preg_match(self::VERSION, $line, $matches) => Cache::forever(self::VERSION_KEY, $matches[1]),
            default => null,
        };
    }

    private function connected(string $name, string $xuid, Carbon $at): void
    {
        $player = $this->player($name, $xuid);
        $player->first_seen_at ??= $at;
        $player->last_seen_at = $at;
        $player->save();

        // A session that was left open (the server died) ends when another one starts
        $player->sessions()->open()->update(['disconnected_at' => $at]);
        $player->sessions()->create(['connected_at' => $at]);
    }

    private function disconnected(string $name, string $xuid, Carbon $at): void
    {
        $player = $this->player($name, $xuid);
        $player->first_seen_at ??= $at;
        $player->last_seen_at = $at;
        $player->save();

        $player->sessions()->open()->update(['disconnected_at' => $at]);
    }

    /**
     * When the server starts, nobody is connected: the sessions it did not close (it stopped, it died) end there.
     * It has not started yet.
     */
    private function starting(Carbon $at): void
    {
        PlayerSession::query()->open()->update(['disconnected_at' => $at]);
        $this->rememberStart(null);
    }

    /**
     * Remembers when the server said it had started, or that it has not yet (null).
     */
    private function rememberStart(?Carbon $at): void
    {
        $at ? Cache::forever(self::STARTED_KEY, $at->toIso8601String()) : Cache::forget(self::STARTED_KEY);
    }

    private function rememberedStart(): ?Carbon
    {
        $at = Cache::get(self::STARTED_KEY);

        return is_string($at) ? Carbon::parse($at) : null;
    }

    /**
     * The player of the xuid, with their name of now, or the one of the name when the server gives no xuid.
     */
    private function player(string $name, string $xuid): Player
    {
        $player = $xuid !== ''
            ? Player::query()->firstOrNew(['xuid' => $xuid])
            : Player::query()->firstOrNew(['name' => $name, 'xuid' => null]);

        $player->name = $name;

        return $player;
    }

    /**
     * The time the line was written, in the time zone of the machine of the server, or now if it has none.
     */
    private function timeOf(string $line): Carbon
    {
        if (! preg_match(self::TIME, $line, $matches)) {
            return now();
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $matches[1], config()->string('minecraft.log_timezone'))
            ?->setTimezone(config()->string('app.timezone')) ?? now();
    }
}
