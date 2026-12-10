<?php

use App\Enums\Languages;
use App\Models\User;

test('the homepage loads without javascript errors', function () {
    $page = visit('/');

    $page->assertSee('RedstonePanel')
        ->assertSee(__('labels.tagline'))
        ->assertNoSmoke();
});

test('the homepage only shows the panel, and its button leads to the server', function () {
    $this->actingAs(User::factory()->create(['language' => Languages::EN]));

    $page = visit('/');

    $page->assertNotPresent('[data-server-status]')
        ->click('See the server')
        ->assertPathIs('/server')
        ->assertPresent('[data-server-status]')
        ->assertDontSee(__('labels.tagline'))
        ->assertNoJavaScriptErrors();
});

test('the menu leads to the server', function () {
    $this->actingAs(User::factory()->create(['language' => Languages::ES]));

    visit('/')
        ->click('li[aria-label="Servidor"] a')
        ->assertPathIs('/server')
        ->assertNoJavaScriptErrors();
});
