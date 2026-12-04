<?php

namespace App\Services;

use App\Enums\LogLevels;
use App\Enums\LogSources;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * The last entries of the logs of the server and of the panel, for the admins. A log can be large, so only its end is
 * read (READ_BYTES). An entry is a line with its prefix, of the server ("[2026-12-04 10:00:00:123 INFO] Player
 * connected: ...") or of the panel ("[2026-12-04 10:00:00] production.ERROR: ..."), and the lines without it that
 * follow it (the trace of an exception, a banner of the server) are its details. The entries of the server that only
 * repeat what it does by itself (minecraft.log_hidden) are left out.
 *
 * A log is cleared by remembering where it ended: the entries written before are no longer given. The file is kept
 * as it is, as the panel reads the log of the server for its status and its players, and the server keeps writing in
 * it; a log that is replaced (the panel writes a file per day) is given whole again.
 *
 * @phpstan-type LogEntry array{at: ?string, level: string, message: string, details: ?string}
 * @phpstan-type LogPage array{file: ?string, entries: list<LogEntry>, limit: int, clearedAt: ?string}
 * @phpstan-type LogMark array{file: string, inode: int, offset: int, at: string}
 */
class LogViewerService
{
    /** The bytes read from the end of a log */
    private const int READ_BYTES = 2 * 1024 * 1024;

    /** The entries given, the newest first */
    public const int LIMIT = 100;

    /** The characters of the details of an entry that are given: a trace can be very long */
    private const int DETAILS_LENGTH = 20_000;

    private const string CLEARED_KEY = 'logs.cleared.';

    private const string SERVER_LINE = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?::\d+)? (\w+)\] ?(.*)$/';

    private const string PANEL_LINE = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] [\w-]+\.(\w+): ?(.*)$/';

    /**
     * The last entries of a log, the newest first, of $level or more serious, and with $search in them (whatever
     * the case), if given.
     *
     * @return LogPage
     */
    public function entries(LogSources $source, ?string $search = null, ?LogLevels $level = null): array
    {
        $file = $this->file($source);

        if (! $file) {
            return ['file' => null, 'entries' => [], 'limit' => self::LIMIT, 'clearedAt' => null];
        }

        clearstatcache(true, $file);
        $mark = $this->mark($source, $file);
        $hidden = $source === LogSources::SERVER ? config()->array('minecraft.log_hidden') : [];

        $entries = array_values(collect($this->parse($source, $this->tail($file, $mark['offset'] ?? 0)))
            ->reject(fn (array $entry) => in_array($entry['message'], $hidden, true))
            ->filter(fn (array $entry) => ! $level || LogLevels::from($entry['level'])->atLeast($level))
            ->filter(fn (array $entry) => ! $search || mb_stripos($entry['message'].' '.$entry['details'], $search) !== false)
            ->reverse()
            ->take(self::LIMIT)
            ->all());

        return ['file' => $file, 'entries' => $entries, 'limit' => self::LIMIT, 'clearedAt' => $mark['at'] ?? null];
    }

    /**
     * Clears a log: its entries until now are no longer given.
     */
    public function clear(LogSources $source): void
    {
        $file = $this->file($source);

        if (! $file) {
            return;
        }

        clearstatcache(true, $file);
        Cache::forever(self::CLEARED_KEY.$source->value, [
            'file' => $file,
            'inode' => (int) fileinode($file),
            'offset' => File::size($file),
            'at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Where a log was cleared, while it is the same file and it has not been emptied since.
     *
     * @return LogMark|null
     */
    private function mark(LogSources $source, string $file): ?array
    {
        /** @var LogMark|null $mark */
        $mark = Cache::get(self::CLEARED_KEY.$source->value);

        if (! $mark || $mark['file'] !== $file || $mark['inode'] !== (int) fileinode($file) || $mark['offset'] > File::size($file)) {
            return null;
        }

        return $mark;
    }

    /**
     * The file of a log, if there is one: the newest of the panel (in the folder of its log), as a daily log has a
     * file per day.
     */
    private function file(LogSources $source): ?string
    {
        if ($source === LogSources::SERVER) {
            $file = config()->string('minecraft.log_path');

            return File::isFile($file) ? $file : null;
        }

        $folder = dirname(config()->string('logging.channels.single.path'));
        $files = File::glob("$folder/laravel*.log") ?: [];
        usort($files, fn (string $one, string $other) => File::lastModified($other) <=> File::lastModified($one));

        return $files[0] ?? null;
    }

    /**
     * The lines of the end of a file, from $from at the earliest, without the first one when it is cut.
     *
     * @return list<string>
     */
    private function tail(string $file, int $from = 0): array
    {
        $size = File::size($file);
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return [];
        }

        $offset = max($from, $size - self::READ_BYTES);
        fseek($handle, $offset);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = preg_split('/\R/', $content) ?: [];

        // Where the log was cleared, a line starts
        if ($offset > $from) {
            array_shift($lines);
        }

        return array_values(array_filter($lines, fn (string $line) => trim($line) !== ''));
    }

    /**
     * The entries of the lines of a log, the oldest first.
     *
     * @param  list<string>  $lines
     * @return list<LogEntry>
     */
    private function parse(LogSources $source, array $lines): array
    {
        $pattern = $source === LogSources::SERVER ? self::SERVER_LINE : self::PANEL_LINE;
        $entries = [];

        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $matches)) {
                $entries[] = ['at' => str_replace('T', ' ', $matches[1]), 'level' => LogLevels::fromLogged($matches[2])->value, 'message' => $matches[3], 'details' => null];
            } elseif ($entries !== []) {
                $last = array_key_last($entries);
                $details = ($entries[$last]['details'] === null ? '' : $entries[$last]['details']."\n").$line;
                $entries[$last]['details'] = mb_substr($details, 0, self::DETAILS_LENGTH);
            } else {
                $entries[] = ['at' => null, 'level' => LogLevels::INFO->value, 'message' => $line, 'details' => null];
            }
        }

        return $entries;
    }
}
