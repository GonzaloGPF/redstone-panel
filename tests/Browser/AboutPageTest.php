<?php

use App\Enums\Languages;
use App\Models\User;

test('anybody can read what the panel is, and how it is built, with the links to see it closer', function () {
    $page = visit('/about');

    $page->assertSee('What it is')
        ->assertSee('Whether it is up, since when')
        ->assertSee('How it is built')
        ->assertSee('Inertia v3 (SSR)')
        ->assertAttribute('[data-about-link][href="https://zalospace.com"]', 'target', '_blank')
        ->assertAttribute('[data-about-link][href="https://github.com/GonzaloGPF/redstone-panel"]', 'rel', 'noopener')
        ->assertNoJavaScriptErrors();
});

test('the page is translated', function () {
    $this->actingAs(User::factory()->create(['language' => Languages::ES]));

    visit('/about')
        ->assertSee('Sobre RedstonePanel')
        ->assertSee('Qué es')
        ->assertSee('Cómo está hecho')
        ->assertSee('Mi página personal');
});
