<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;

/**
 * The addons of the panel: the packs uploaded to it, each one in a folder of minecraft.addons_path named after its
 * UUID, as its manifest.json says. A pack of resources (textures, sounds) or of behavior (entities, recipes, scripts)
 * is played by a world when the world lists it in its world_resource_packs.json or world_behavior_packs.json, and
 * has a copy of it in its resource_packs or behavior_packs folder, as a .mcworld carries them: the backups of the
 * world have them, and an upgrade of the server, which replaces its installation, does not lose them.
 *
 * @phpstan-type Pack array{uuid: string, name: string, description: string, type: 'resource'|'behavior', version: list<int>, minEngineVersion: ?list<int>, scripts: bool, dependencies: list<string>, path: string}
 */
class AddonLibraryService
{
    /** The kinds of packs: the file where a world lists the ones it plays, and the folder where it keeps them */
    private const array KINDS = [
        'resource' => ['list' => 'world_resource_packs.json', 'folder' => 'resource_packs'],
        'behavior' => ['list' => 'world_behavior_packs.json', 'folder' => 'behavior_packs'],
    ];

    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** The languages the name of a pack is looked for in, when its manifest gives a key of its texts */
    private const array LANGUAGES = ['es_ES', 'en_US'];

    /**
     * The packs of the library, by name.
     *
     * @return list<Pack>
     */
    public function packs(): array
    {
        if (! File::isDirectory($this->path())) {
            return [];
        }

        $packs = array_values(array_filter(array_map($this->read(...), File::directories($this->path()))));
        usort($packs, fn (array $one, array $other) => strcasecmp($one['name'], $other['name']));

        return $packs;
    }

    /**
     * A pack of the library, by its UUID, or null when it is not there.
     *
     * @return Pack|null
     */
    public function pack(string $uuid): ?array
    {
        if (! preg_match(self::UUID_PATTERN, $uuid) || ! File::isDirectory($this->path(strtolower($uuid)))) {
            return null;
        }

        return $this->read($this->path(strtolower($uuid)));
    }

    /**
     * The pack of a folder, as its manifest.json says, or null when the folder is not a pack (see problemOf()). Its
     * name and description can be keys of its texts (pack.name), and lose the codes of colour of Minecraft (§a).
     *
     * @return Pack|null
     */
    public function read(string $path): ?array
    {
        $pack = $this->parse($path);

        return is_array($pack) ? $pack : null;
    }

    /**
     * Why a folder is not a pack, or null when it is one: it needs a manifest.json that is JSON, with a UUID and a
     * module of resources or of behavior.
     */
    public function problemOf(string $path): ?string
    {
        $pack = $this->parse($path);

        return is_string($pack) ? $pack : null;
    }

    /**
     * The UUIDs of the packs a pack needs that are not in the library: the worlds that play it would miss them.
     *
     * @param  Pack  $pack
     * @return list<string>
     */
    public function missingFor(array $pack): array
    {
        return array_values(array_filter($pack['dependencies'], fn (string $uuid) => ! $this->pack($uuid)));
    }

    /**
     * The pack of a folder, or why it is not one.
     *
     * @return Pack|string
     */
    private function parse(string $path): array|string
    {
        $file = "$path/manifest.json";

        if (! File::isFile($file)) {
            return 'it has no manifest.json';
        }

        try {
            $manifest = json_decode(File::get($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return 'its manifest.json is not valid JSON ('.$exception->getMessage().')';
        }

        $header = is_array($manifest) && is_array($manifest['header'] ?? null) ? $manifest['header'] : [];
        $uuid = $header['uuid'] ?? null;

        if (! is_string($uuid) || ! preg_match(self::UUID_PATTERN, $uuid)) {
            return 'its manifest.json has no UUID in its header';
        }

        $modules = collect(is_array($manifest['modules'] ?? null) ? $manifest['modules'] : [])
            ->map(fn (mixed $module) => is_array($module) ? ($module['type'] ?? null) : null)
            ->filter(fn (mixed $type) => is_string($type));

        $type = match (true) {
            $modules->contains('resources') => 'resource',
            $modules->contains('data') || $modules->contains('script') => 'behavior',
            default => null,
        };

        if (! $type) {
            return 'its manifest.json has no module of resources or of behavior';
        }

        return [
            'uuid' => strtolower($uuid),
            'name' => $this->text($path, $header['name'] ?? null) ?: basename($path),
            'description' => $this->text($path, $header['description'] ?? null),
            'type' => $type,
            'version' => $this->version($header['version'] ?? null),
            'minEngineVersion' => isset($header['min_engine_version']) ? $this->version($header['min_engine_version']) : null,
            'scripts' => $modules->contains('script'),
            'dependencies' => $this->dependencies($manifest['dependencies'] ?? null),
            'path' => $path,
        ];
    }

    /**
     * The folders of an unpacked addon that are packs: the ones with a manifest.json, but the folders inside a pack
     * (its subpacks), the shallowest first.
     *
     * @return list<string>
     */
    public function packsIn(string $path): array
    {
        $folders = collect(File::allFiles($path))
            ->filter(fn ($file) => $file->getFilename() === 'manifest.json')
            ->map(fn ($file) => $file->getPath())
            ->sortBy(fn (string $folder) => substr_count($folder, DIRECTORY_SEPARATOR))
            ->values();

        $packs = [];

        foreach ($folders as $folder) {
            if (! collect($packs)->contains(fn (string $pack) => str_starts_with($folder, $pack.DIRECTORY_SEPARATOR))) {
                $packs[] = $folder;
            }
        }

        return $packs;
    }

    /**
     * Moves a pack to the library, replacing the version it had, and gives it.
     *
     * @return Pack
     */
    public function install(string $folder): array
    {
        $pack = $this->read($folder) ?? throw new RuntimeException(basename($folder).' is not a pack');
        $target = $this->path($pack['uuid']);

        File::deleteDirectory($target);
        File::ensureDirectoryExists($this->path());

        if (! File::moveDirectory($folder, $target)) {
            throw new RuntimeException("{$pack['name']} could not be moved to the addons");
        }

        return $this->read($target) ?? throw new RuntimeException("{$pack['name']} could not be read");
    }

    /**
     * The UUIDs of the packs each world lists, by the folder of the world.
     *
     * @return array<string, list<string>>
     */
    public function worldsPacks(): array
    {
        $worlds = $this->serverPath('worlds');

        return collect(File::isDirectory($worlds) ? File::directories($worlds) : [])
            ->mapWithKeys(fn (string $world) => [basename($world) => $this->packsOf($world)])
            ->all();
    }

    /**
     * The folders of the worlds that play a pack.
     *
     * @return list<string>
     */
    public function worldsWith(string $uuid): array
    {
        return array_keys(array_filter($this->worldsPacks(), fn (array $packs) => in_array($uuid, $packs, true)));
    }

    /**
     * The UUIDs of the packs a world lists.
     *
     * @return list<string>
     */
    public function packsOf(string $world): array
    {
        return array_values(collect(self::KINDS)
            ->flatMap(fn (array $kind) => $this->entries("$world/{$kind['list']}"))
            ->map(fn (array $entry) => is_string($entry['pack_id'] ?? null) ? strtolower($entry['pack_id']) : null)
            ->filter()
            ->unique()
            ->all());
    }

    /**
     * Makes a world play the given packs of the library and no other one of it: it lists them first in its
     * world_*_packs.json, with a copy of each in its folder, and deletes the copies of the rest of the library. What
     * the world has that is not of the library (the packs a .mcworld brings) stays.
     *
     * @param  list<Pack>  $packs
     */
    public function play(string $world, array $packs): void
    {
        $library = array_column($this->packs(), 'uuid');

        foreach (self::KINDS as $type => $kind) {
            $chosen = array_values(array_filter($packs, fn (array $pack) => $pack['type'] === $type));
            $chosenUuids = array_column($chosen, 'uuid');
            $list = "$world/{$kind['list']}";

            foreach (array_diff($library, $chosenUuids) as $uuid) {
                File::deleteDirectory("$world/{$kind['folder']}/$uuid");
            }

            foreach ($chosen as $pack) {
                $copy = "$world/{$kind['folder']}/{$pack['uuid']}";
                File::deleteDirectory($copy);

                if (! File::copyDirectory($pack['path'], $copy)) {
                    throw new RuntimeException("{$pack['name']} could not be copied to the world");
                }
            }

            $others = array_values(array_filter(
                $this->entries($list),
                fn (array $entry) => ! in_array(strtolower((string) ($entry['pack_id'] ?? '')), $library, true),
            ));
            $entries = [...array_map(fn (array $pack) => ['pack_id' => $pack['uuid'], 'version' => $pack['version']], $chosen), ...$others];

            if ($entries !== [] || File::exists($list)) {
                File::put($list, json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            }
        }
    }

    /**
     * The files of a world that its packs change: the lists and the folders of its packs.
     *
     * @return list<string>
     */
    public function worldFiles(string $world): array
    {
        return array_values(collect(self::KINDS)
            ->flatMap(fn (array $kind) => ["$world/{$kind['list']}", "$world/{$kind['folder']}"])
            ->all());
    }

    public function path(string $uuid = ''): string
    {
        return rtrim(config()->string('minecraft.addons_path').'/'.$uuid, '/');
    }

    /**
     * The entries of a world_*_packs.json, or none when it is not there or is not a list.
     *
     * @return list<array<mixed>>
     */
    private function entries(string $file): array
    {
        try {
            $entries = File::isFile($file) ? json_decode(File::get($file), true, 16, JSON_THROW_ON_ERROR) : [];
        } catch (JsonException) {
            return [];
        }

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }

    /**
     * A text of the manifest: a key of the texts of the pack (pack.name) is looked for in them.
     */
    private function text(string $path, mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        if (preg_match('/^[\w\-]+(\.[\w\-]+)+$/', $value)) {
            foreach (self::LANGUAGES as $language) {
                $file = "$path/texts/$language.lang";

                if (File::isFile($file) && preg_match('/^'.preg_quote($value, '/').'=([^\t\r\n]*)/m', File::get($file), $matches)) {
                    $value = $matches[1];
                    break;
                }
            }
        }

        return trim((string) preg_replace('/§./u', '', $value));
    }

    /**
     * The version of a pack, in its three numbers: manifests have it as a list ([1, 2, 0]) or as text ("1.2.0").
     *
     * @return list<int>
     */
    private function version(mixed $version): array
    {
        $numbers = match (true) {
            is_array($version) => array_map(intval(...), array_filter($version, 'is_numeric')),
            is_string($version) => preg_match_all('/\d+/', explode('-', $version)[0], $matches) ? array_map(intval(...), $matches[0]) : [],
            default => [],
        };

        return array_slice(array_pad(array_values($numbers), 3, 0), 0, 3);
    }

    /**
     * The UUIDs of the packs a pack needs: the dependencies on modules of scripts (@minecraft/server) are not packs.
     *
     * @return list<string>
     */
    private function dependencies(mixed $dependencies): array
    {
        return array_values(collect(is_array($dependencies) ? $dependencies : [])
            ->map(fn (mixed $dependency) => is_array($dependency) ? ($dependency['uuid'] ?? null) : null)
            ->filter(fn (mixed $uuid) => is_string($uuid) && preg_match(self::UUID_PATTERN, $uuid))
            ->map(fn (string $uuid) => strtolower($uuid))
            ->unique()
            ->all());
    }

    private function serverPath(string $path = ''): string
    {
        return rtrim(config()->string('minecraft.server_path').'/'.$path, '/');
    }
}
