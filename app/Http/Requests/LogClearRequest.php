<?php

namespace App\Http\Requests;

use App\Enums\LogSources;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LogClearRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The log to clear.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'source' => ['required', Rule::enum(LogSources::class)],
        ];
    }
}
