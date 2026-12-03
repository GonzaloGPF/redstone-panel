<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ServerWorldImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A .mcworld file, as Minecraft exports a world (a zip of its folder), up to minecraft.import_max megabytes.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'world' => ['required', 'file', 'extensions:mcworld,zip', 'max:'.config()->integer('minecraft.import_max') * 1024],
        ];
    }
}
