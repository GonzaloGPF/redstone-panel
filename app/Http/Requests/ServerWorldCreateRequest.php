<?php

namespace App\Http\Requests;

use App\Interfaces\MinecraftServerInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerWorldCreateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The name of the new world, which is its folder too: letters, numbers, spaces and a few signs, and none of the
     * worlds of the server has it. The seed is optional (a random one), and is a number or a text, as in the game.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(MinecraftServerInterface $server): array
    {
        return [
            'name' => ['required', 'string', 'max:50', 'regex:/^[\pL\pN][\pL\pN _\-()\']*$/u', Rule::notIn(array_column($server->worlds(), 'folder'))],
            'seed' => ['nullable', 'string', 'max:40', 'not_regex:/[\x00-\x1F\x7F]/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.not_in' => tl('world_exists'),
        ];
    }
}
