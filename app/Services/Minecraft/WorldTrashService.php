<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The trash of the worlds: a folder outside the worlds of the server (minecraft.trash_path), so the server never
 * sees them. Each world is kept in a folder named after when it was trashed and its folder in the worlds
 * ("2026-12-03_101500 Creative island"), and is deleted for good after minecraft.trash_days.
 *
 * @phpstan-type TrashEntry array{entry: string, folder: string, path: string, trashedAt: Carbon}
 */
class WorldTrashService
{
    private const string STAMP_FORMAT = 'Y-m-d_His';

    private const string ENTRY_PATTERN = '/^(\d{4}-\d{2}-\d{2}_\d{6}) (.+)$/';

    /**
     * Moves a world into the trash, and gives its name there.
     */
    public function trash(string $world): string
    {
        $entry = now()->format(self::STAMP_FORMAT).' '.basename($world);

        File::ensureDirectoryExists($this->path());

        if (File::exists($this->path($entry)) || ! File::moveDirectory($world, $this->path($entry))) {
            throw new RuntimeException(basename($world).' could not be moved to the trash');
        }

        return $entry;
    }

    /**
     * The worlds of the trash, the last trashed first.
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
     * A world of the trash, by its name there, or null when it is not there.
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
     * When a world of the trash is deleted for good.
     */
    public function purgedAt(Carbon $trashedAt): Carbon
    {
        return $trashedAt->copy()->addDays(config()->integer('minecraft.trash_days'));
    }

    /**
     * Deletes for good the worlds that have been in the trash longer than minecraft.trash_days, and gives their names.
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

    private function path(string $entry = ''): string
    {
        return rtrim(config()->string('minecraft.trash_path').'/'.$entry, '/');
    }
}
