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
 */
class BedrockLogService
{
    public const string POSITION_KEY = 'minecraft.log_position';

    public const string VERSION_KEY = 'minecraft.log_version';

    /** [2026-12-01 21:04:05:123 INFO] ... */
    private const string TIME = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/';

    private const string CONNECTED = '/Player connected:\s*(.+?),\s*xuid:\s*(\d*)/';

    private const string DISCONNECTED = '/Player disconnected:\s*(.+?),\s*xuid:\s*(\d*)/';

    private const string VERSION = '/\bVersion:?\s+(\d+(?:\.\d+){2,3})\b/';

    private const string STARTING = '/Starting Server/i';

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
     * The version of the server, with its four parts, as it said the last time it started.
     */
    public function version(): ?string
    {
        $version = Cache::get(self::VERSION_KEY);

        return is_string($version) ? $version : null;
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
            (bool) preg_match(self::STARTING, $line) => $this->closeSessions($at),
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
     */
    private function closeSessions(Carbon $at): void
    {
        PlayerSession::query()->open()->update(['disconnected_at' => $at]);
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
