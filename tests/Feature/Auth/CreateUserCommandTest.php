<?php

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates an admin with a verified email, asking for the password', function () {
    $this->artisan('user:create', ['name' => 'Zalo', 'email' => 'zalo@mail.com', '--admin' => true])
        ->expectsQuestion('Password', 'Secret123**')
        ->expectsQuestion('Repeat the password', 'Secret123**')
        ->expectsOutputToContain('User zalo@mail.com created, as admin')
        ->assertSuccessful();

    $user = User::query()->where('email', 'zalo@mail.com')->sole();

    expect($user->role)->toBe(Roles::ADMIN)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('Secret123**', $user->password))->toBeTrue()
        ->and($user->language->value)->toBe('es');
});

it('creates a regular user, asking for everything it was not given', function () {
    $this->artisan('user:create', ['--language' => 'en'])
        ->expectsQuestion('Name', 'Ada')
        ->expectsQuestion('Email', 'ada@mail.com')
        ->expectsQuestion('Password', 'Secret123**')
        ->expectsQuestion('Repeat the password', 'Secret123**')
        ->assertSuccessful();

    expect(User::query()->where('email', 'ada@mail.com')->sole()->role)->toBe(Roles::USER);
});

it('does not create the user when the data is not valid', function (array $arguments, string $password, string $repeated, string $error) {
    User::factory()->create(['email' => 'taken@mail.com']);
    $before = User::query()->count();

    $this->artisan('user:create', $arguments)
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Repeat the password', $repeated)
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect(User::query()->count())->toBe($before);
})->with([
    'a taken email' => [['name' => 'Bob', 'email' => 'taken@mail.com'], 'Secret123**', 'Secret123**', 'has already been taken'],
    'a wrong email' => [['name' => 'Bob', 'email' => 'not-an-email'], 'Secret123**', 'Secret123**', 'must be a valid email'],
    'passwords that differ' => [['name' => 'Bob', 'email' => 'bob@mail.com'], 'Secret123**', 'Other123**', 'confirmation does not match'],
    'an unknown language' => [['name' => 'Bob', 'email' => 'bob@mail.com', '--language' => 'fr'], 'Secret123**', 'Secret123**', 'selected language is invalid'],
]);
