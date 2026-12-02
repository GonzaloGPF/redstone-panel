<?php

namespace App\Http\Requests;

use App\Interfaces\MinecraftServerInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServerRestoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The name of one of the backups of the server.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(MinecraftServerInterface $server): array
    {
        return [
            'backup' => ['required', 'string', Rule::in(array_column($server->backups(), 'name'))],
        ];
    }
}
