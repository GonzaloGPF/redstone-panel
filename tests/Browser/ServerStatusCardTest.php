<?php

use App\Enums\Languages;
use App\Enums\Roles;
use App\Interfaces\MinecraftServerInterface;
use App\Models\User;
use App\Services\Minecraft\BedrockServerService;

/**
 * Waits for the status of the server to arrive, and gives the state of the card.
 */
function serverCardState($page): string
{
    $state = 'loading';

    for ($attempt = 0; $attempt < 50 && $state === 'loading'; $attempt++) {
        $state = (string) $page->script("document.querySelector('[data-server-status]')?.dataset.state ?? 'loading'");

        if ($state === 'loading') {
            usleep(100_000);
        }
    }

    return $state;
}

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));
});

test('everybody sees the status of the server, with its edition, players, version, start and world', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expect(serverCardState($page))->toBe('online')
        ->and((int) $page->script("document.querySelectorAll('[data-server-field]').length"))->toBe(4)
        ->and($page->script("document.querySelector('[data-server-status] [data-world-block]')?.dataset.state"))->toBe('online')
        // The block of its world, the same one the world has in the list of worlds
        ->and($page->script("document.querySelector('[data-server-status] [data-world-block]')?.dataset.block"))->not->toBe('bedrock');

    $page->assertSee('Online')
        ->assertSeeIn('[data-server-edition]', 'Bedrock Edition')
        ->assertSee('RedstonePanel demo')
        ->assertSee('Players')
        ->assertSee('/ 10')
        ->assertSee('1.21.120.4')
        ->assertSee('Bedrock level · Survival')
        ->assertSee('3 hours ago')
        ->assertNoJavaScriptErrors();
});

test('a server that does not answer is shown offline, with a block of bedrock instead of its world', function () {
    $this->app->instance(MinecraftServerInterface::class, new BedrockServerService('127.0.0.1', 9, 0.2));

    $page = visit(route('dashboard.show', absolute: false));

    expect(serverCardState($page))->toBe('offline')
        ->and((int) $page->script("document.querySelectorAll('[data-server-field]').length"))->toBe(0)
        ->and($page->script("document.querySelector('[data-server-status] [data-world-block]')?.dataset.state"))->toBe('offline')
        ->and($page->script("document.querySelector('[data-server-status] [data-world-block]')?.dataset.block"))->toBe('bedrock');

    $page->assertSee('Offline')
        ->assertSeeIn('[data-server-edition]', 'Bedrock Edition') // It is still a Bedrock server
        ->assertSee('The server does not answer')
        ->assertNoJavaScriptErrors();
});

test('the status of the server is translated', function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::ES]));

    $page = visit(route('dashboard.show', absolute: false));

    expect(serverCardState($page))->toBe('online');

    $page->assertSee('Estado del servidor')
        ->assertSee('En línea')
        ->assertSee('Jugadores');
});
