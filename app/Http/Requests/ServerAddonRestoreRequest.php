<?php

namespace App\Http\Requests;

use App\Interfaces\MinecraftServerInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerAddonRestoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The name in the trash of one of its addons, which is not in the addons again (it was uploaded once more).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(MinecraftServerInterface $server): array
    {
        $installed = array_column($server->addons(), 'uuid');
        $restorable = collect($server->trashedAddons())->whereNotIn('uuid', $installed)->pluck('entry')->all();

        return [
            'entry' => ['required', 'string', Rule::in($restorable)],
        ];
    }
}
