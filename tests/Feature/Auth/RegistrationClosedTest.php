<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['auth.registration' => false, 'inertia.testing.ensure_pages_exist' => false]);
});

it('does not show the registration when it is closed', function () {
    $this->get(route('register'))->assertNotFound();
});

it('does not register anybody when it is closed', function () {
    $this->post(route('register'), [
        'name' => 'Intruder',
        'email' => 'intruder@mail.com',
        'password' => 'Secret123**',
        'password_confirmation' => 'Secret123**',
    ])->assertNotFound();

    expect(User::query()->where('email', 'intruder@mail.com')->exists())->toBeFalse();
    $this->assertGuest();
});

it('tells the pages whether anybody can register', function (bool $open) {
    config(['auth.registration' => $open]);

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', $open));
})->with(['open' => true, 'closed' => false]);

it('is closed unless it is opened in the environment', function () {
    expect(require config_path('auth.php'))->toHaveKey('registration');

    $previous = [getenv('REGISTRATION_ENABLED'), $_ENV['REGISTRATION_ENABLED'] ?? null, $_SERVER['REGISTRATION_ENABLED'] ?? null];

    try {
        putenv('REGISTRATION_ENABLED');
        unset($_ENV['REGISTRATION_ENABLED'], $_SERVER['REGISTRATION_ENABLED']);

        expect((require config_path('auth.php'))['registration'])->toBeFalse();
    } finally { // The environment is the one of the whole run: the next tests need it as it was
        putenv("REGISTRATION_ENABLED={$previous[0]}");
        $_ENV['REGISTRATION_ENABLED'] = $previous[1];
        $_SERVER['REGISTRATION_ENABLED'] = $previous[2];
    }
});
