<?php

namespace App\Http\Requests;

use App\Enums\Difficulties;
use App\Enums\GameModes;
use App\Enums\PlayerPermissionLevels;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The settings of server.properties that the panel edits (see ServerPropertiesService). The name of the server
     * is one line, without semicolons: the status of a Bedrock server separates its fields with them.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'server_name' => ['required', 'string', 'max:60', 'not_regex:/[;\x00-\x1F\x7F]/'],
            'game_mode' => ['required', Rule::enum(GameModes::class)],
            'force_game_mode' => ['required', 'boolean'],
            'difficulty' => ['required', Rule::enum(Difficulties::class)],
            'allow_cheats' => ['required', 'boolean'],
            'max_players' => ['required', 'integer', 'between:1,100'],
            'view_distance' => ['required', 'integer', 'between:5,64'],
            'tick_distance' => ['required', 'integer', 'between:4,12'],
            'player_idle_timeout' => ['required', 'integer', 'between:0,1440'],
            'default_player_permission_level' => ['required', Rule::enum(PlayerPermissionLevels::class)],
            'texturepack_required' => ['required', 'boolean'],
            'allow_list' => ['required', 'boolean'],
        ];
    }

    /**
     * The settings with their types: the booleans of the form arrive as 1 and 0.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $booleans = ['force_game_mode', 'allow_cheats', 'texturepack_required', 'allow_list'];

        return collect($this->validated())
            ->map(fn (mixed $value, string $field) => in_array($field, $booleans, true) ? $this->boolean($field) : $value)
            ->all();
    }
}
