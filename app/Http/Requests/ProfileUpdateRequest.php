<?php

namespace App\Http\Requests;

use App\Enums\Currencies;
use App\Enums\Languages;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user()->id)],
            'language' => [new Enum(Languages::class)],
            'currency' => [new Enum(Currencies::class)],
            'avatar' => User::fileRules('avatar'),
            'remove_avatar' => ['boolean'],
            // The users put their own gamertag, so they can join the server; the permission and the block are for the admins
            'gamertag' => ['nullable', 'string', 'max:20', 'not_regex:/["\x00-\x1F\x7F]/', Rule::unique(User::class)->ignore($this->user()->id)],
        ];
    }
}
