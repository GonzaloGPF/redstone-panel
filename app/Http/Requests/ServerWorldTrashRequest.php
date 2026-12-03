<?php

namespace App\Http\Requests;

use App\Interfaces\MinecraftServerInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerWorldTrashRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The folder of one of the worlds of the server that it does not play now.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(MinecraftServerInterface $server): array
    {
        $others = collect($server->worlds())->where('current', false)->pluck('folder')->all();

        return [
            'folder' => ['required', 'string', Rule::in($others)],
        ];
    }
}
