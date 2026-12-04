<?php

namespace App\Http\Requests;

use App\Enums\LogLevels;
use App\Enums\LogSources;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LogRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. The route is only for the admins.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Which log, the text to look for and the least serious level to show, all optional.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'source' => ['nullable', Rule::enum(LogSources::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', Rule::enum(LogLevels::class)],
        ];
    }
}
