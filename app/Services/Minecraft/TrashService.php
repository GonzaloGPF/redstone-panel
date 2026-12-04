<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * A trash of folders: a folder outside the ones the server reads (root()), so the server never sees what is in it.
 * Each folder is kept in one named after when it was trashed and its name ("2026-12-03_101500 Creative island"),
 * and is deleted for good after minecraft.trash_days.
 *
 * @phpstan-type TrashEntry array{entry: string, folder: string, path: string, trashedAt: Carbon}
 */
abstract class TrashService
{
    private const string STAMP_FORMAT = 'Y-m-d_His';

    private const string ENTRY_PATTERN = '/^(\d{4}-\d{2}-\d{2}_\d{6}) (.+)$/';

    /**
     * Moves a folder into the trash, and gives its name there.
     */
    public function trash(string $folder): string
    {
        $entry = now()->format(self::STAMP_FORMAT).' '.basename($folder);

        File::ensureDirectoryExists($this->path());

        if (File::exists($this->path($entry)) || ! File::moveDirectory($folder, $this->path($entry))) {
            throw new RuntimeException(basename($folder).' could not be moved to the trash');
        }

        return $entry;
    }

    /**
     * The folders of the trash, the last trashed first.
     *
     * @return list<TrashEntry>
     */
    public function entries(): array
    {
        if (! File::isDirectory($this->path())) {
            return [];
        }

        return array_values(collect(File::directories($this->path()))
            ->map(fn (string $path) => $this->entry(basename($path)))
            ->filter()
            ->sortByDesc(fn (array $entry) => $entry['trashedAt'])
            ->all());
    }

    /**
     * A folder of the trash, by its name there, or null when it is not there.
     *
     * @return TrashEntry|null
     */
    public function entry(string $entry): ?array
    {
        if ($entry !== basename($entry) || ! preg_match(self::ENTRY_PATTERN, $entry, $matches)) {
            return null;
        }

        $trashedAt = Carbon::createFromFormat(self::STAMP_FORMAT, $matches[1]);

        if (! $trashedAt || ! File::isDirectory($this->path($entry))) {
            return null;
        }

        return ['entry' => $entry, 'folder' => $matches[2], 'path' => $this->path($entry), 'trashedAt' => $trashedAt];
    }

    /**
     * When a folder of the trash is deleted for good.
     */
    public function purgedAt(Carbon $trashedAt): Carbon
    {
        return $trashedAt->copy()->addDays(config()->integer('minecraft.trash_days'));
    }

    /**
     * Deletes for good the folders that have been in the trash longer than minecraft.trash_days, and gives their names.
     *
     * @return list<string>
     */
    public function purge(): array
    {
        return array_values(collect($this->entries())
            ->filter(fn (array $entry) => $this->purgedAt($entry['trashedAt'])->isPast())
            ->each(fn (array $entry) => File::deleteDirectory($entry['path']))
            ->pluck('entry')
            ->all());
    }

    /**
     * The folder of the trash.
     */
    abstract protected function root(): string;

    private function path(string $entry = ''): string
    {
        return rtrim($this->root().'/'.$entry, '/');
    }
}
