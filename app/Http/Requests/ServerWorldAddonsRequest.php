<?php

namespace App\Http\Requests;

use App\Interfaces\MinecraftServerInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerWorldAddonsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The folder of one of the worlds, and the UUIDs of the addons it plays: none takes all of them out.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(MinecraftServerInterface $server): array
    {
        return [
            'folder' => ['required', 'string', Rule::in(array_column($server->worlds(), 'folder'))],
            'addons' => ['present', 'array'],
            'addons.*' => ['string', Rule::in(array_column($server->addons(), 'uuid'))],
        ];
    }
}
