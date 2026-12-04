<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ServerAddonImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A .mcpack (a zip of a pack) or .mcaddon (a zip of several) file, up to minecraft.import_max megabytes.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'addon' => ['required', 'file', 'extensions:mcpack,mcaddon,zip', 'max:'.config()->integer('minecraft.import_max') * 1024],
        ];
    }
}
