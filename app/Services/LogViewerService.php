<?php

namespace App\Services;

use App\Enums\LogLevels;
use App\Enums\LogSources;
use Illuminate\Support\Facades\File;

/**
 * The last entries of the logs of the server and of the panel, for the admins. A log can be large, so only its end is
 * read (READ_BYTES). An entry of the server is a line ("[2026-12-04 10:00:00:123 INFO] Player connected: ..."), and
 * a line without its prefix is an entry of its own; an entry of the panel ("[2026-12-04 10:00:00] production.ERROR:
 * ...") has the lines that follow it, as the trace of an exception, as its details.
 *
 * @phpstan-type LogEntry array{at: ?string, level: string, message: string, details: ?string}
 * @phpstan-type LogPage array{file: ?string, entries: list<LogEntry>, limit: int}
 */
class LogViewerService
{
    /** The bytes read from the end of a log */
    private const int READ_BYTES = 2 * 1024 * 1024;

    /** The entries given, the newest first */
    public const int LIMIT = 300;

    /** The characters of the details of an entry that are given: a trace can be very long */
    private const int DETAILS_LENGTH = 20_000;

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
            return ['file' => null, 'entries' => [], 'limit' => self::LIMIT];
        }

        $entries = array_values(collect($this->parse($source, $this->tail($file)))
            ->filter(fn (array $entry) => ! $level || LogLevels::from($entry['level'])->atLeast($level))
            ->filter(fn (array $entry) => ! $search || mb_stripos($entry['message'].' '.$entry['details'], $search) !== false)
            ->reverse()
            ->take(self::LIMIT)
            ->all());

        return ['file' => $file, 'entries' => $entries, 'limit' => self::LIMIT];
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
     * The lines of the end of a file, without the first one when it is cut.
     *
     * @return list<string>
     */
    private function tail(string $file): array
    {
        $size = File::size($file);
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return [];
        }

        $offset = max(0, $size - self::READ_BYTES);
        fseek($handle, $offset);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = preg_split('/\R/', $content) ?: [];

        if ($offset > 0) {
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
            } elseif ($source === LogSources::PANEL && $entries !== []) {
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
