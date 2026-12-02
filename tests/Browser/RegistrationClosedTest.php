<?php

test('nothing offers to register when the registration is closed', function () {
    config(['auth.registration' => false]);

    $page = visit('/');

    $page->click('Enter')
        ->assertSee('Login')
        ->assertDontSee('Register');

    visit(route('login', absolute: false))
        ->assertDontSee('Create an account here')
        ->assertNoJavaScriptErrors();
});

test('the menu and the login offer to register when it is open', function () {
    config(['auth.registration' => true]);

    visit('/')->click('Enter')->assertSee('Register');

    visit(route('login', absolute: false))->assertSee('Create an account here');
});
