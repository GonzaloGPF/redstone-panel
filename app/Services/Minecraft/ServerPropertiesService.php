<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\File;

/**
 * The settings of server.properties that the panel edits, and the writing of that file: only the values of the keys
 * that change are replaced, so its comments, its order and every other setting stay as they are.
 */
class ServerPropertiesService
{
    /**
     * The settings the panel edits: the name of each field of the form, and its key in server.properties.
     *
     * @var array<string, string>
     */
    public const array EDITABLE = [
        'server_name' => 'server-name',
        'game_mode' => 'gamemode',
        'force_game_mode' => 'force-gamemode',
        'difficulty' => 'difficulty',
        'allow_cheats' => 'allow-cheats',
        'max_players' => 'max-players',
        'view_distance' => 'view-distance',
        'tick_distance' => 'tick-distance',
        'player_idle_timeout' => 'player-idle-timeout',
        'default_player_permission_level' => 'default-player-permission-level',
        'texturepack_required' => 'texturepack-required',
        'allow_list' => 'allow-list',
    ];

    /**
     * The values of the form as server.properties writes them: booleans as true or false, and every value as a text.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, string>
     */
    public function propertiesOf(array $fields): array
    {
        return collect(self::EDITABLE)
            ->filter(fn (string $key, string $field) => array_key_exists($field, $fields))
            ->mapWithKeys(function (string $key, string $field) use ($fields) {
                $value = $fields[$field];

                return [$key => is_bool($value) ? ($value ? 'true' : 'false') : trim((string) $value)];
            })
            ->all();
    }

    /**
     * Writes the values of some keys in a server.properties: each one in its line, and the ones it does not have yet
     * at its end.
     *
     * @param  array<string, string>  $properties
     */
    public function write(string $file, array $properties): void
    {
        $lines = File::exists($file) ? (preg_split('/\R/', rtrim(File::get($file))) ?: []) : [];
        $pending = $properties;

        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*([^#=\s][^=]*?)\s*=/', $line, $matches) && array_key_exists($matches[1], $pending)) {
                $lines[$index] = "{$matches[1]}={$pending[$matches[1]]}";
                unset($pending[$matches[1]]);
            }
        }

        foreach ($pending as $key => $value) {
            $lines[] = "$key=$value";
        }

        File::put($file, ltrim(implode("\n", $lines)."\n"));
    }
}
