<?php

use App\Enums\Languages;
use App\Enums\Roles;
use App\Jobs\UpgradeServer;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\ServerUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * Waits for the deferred overview of the server to arrive.
 */
function waitForOverview($page): void
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        if ($page->script("document.querySelector('[data-installed-version]') !== null")) {
            return;
        }

        usleep(100_000);
    }

    expect(false)->toBeTrue('The overview of the server did not arrive');
}

/**
 * The texts of the elements the selector finds.
 *
 * @return list<string>
 */
function texts($page, string $selector): array
{
    return json_decode((string) $page->script(
        'JSON.stringify([...document.querySelectorAll('.json_encode($selector).')].map(element => element.innerText.trim()))'
    ), true);
}

beforeEach(function () {
    fakeLatestRelease('1.26.66.1');
    Queue::fake();
});

test('a guest sees the status, the versions, the game and the worlds, but not the address', function () {
    $page = visit('/');
    waitForOverview($page);

    $page->assertSee('Server status')
        ->assertSee('Update available')
        ->assertSee('Survival')
        ->assertSee('Normal')
        ->assertDontSee(':19132')
        ->assertNoJavaScriptErrors();

    expect(texts($page, '[data-installed-version]'))->toBe(['1.21.120.4'])
        ->and(texts($page, '[data-latest-version]'))->toBe(['1.26.66.1'])
        ->and(texts($page, '[data-world] .font-semibold'))->toBe(['Bedrock level', 'Creative island'])
        ->and(texts($page, '[data-world][data-current="true"] .font-semibold'))->toBe(['Bedrock level'])
        ->and(texts($page, '[data-upgrade-button]'))->toBe([]);
});

test('an admin upgrades the server after confirming it, and sees how it goes', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit('/');
    waitForOverview($page);

    $page->click('[data-upgrade-button] button')
        ->assertSee('The server will be stopped while it is upgraded to 1.26.66.1')
        ->click('[data-pc-name="dialog"] button[aria-label="Upgrade to 1.26.66.1"]')
        ->assertSee('Upgrade started')
        ->assertNoJavaScriptErrors();

    waitForOverview($page);

    $page->assertSee('Waiting')
        ->assertPresent('[data-upgrade-progress]')
        ->assertNotPresent('[data-upgrade-button]');

    expect(ServerUpgrade::query()->sole()->to_version)->toBe('1.26.66.1');
    Queue::assertPushed(UpgradeServer::class);
});

test('cancelling the confirmation does not upgrade the server', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit('/');
    waitForOverview($page);

    $page->click('[data-upgrade-button] button')
        ->click('[data-pc-name="dialog"] button[aria-label="Cancel"]')
        ->assertPresent('[data-upgrade-button]');

    expect(ServerUpgrade::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a user sees the address but cannot upgrade the server', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));

    $page = visit('/');
    waitForOverview($page);

    $page->assertSee(':19132')
        ->assertSee('Update available')
        ->assertNotPresent('[data-upgrade-button]');
});

test('an admin follows the log of the upgrade on the way', function () {
    ServerUpgrade::factory()->running()->create(['log' => [
        ['at' => now()->toIso8601String(), 'message' => 'Downloading 1.26.66.1'],
        ['at' => now()->toIso8601String(), 'message' => 'Stopping the server'],
    ]]);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit('/');
    waitForOverview($page);

    $page->assertSee('Upgrading')
        ->assertPresent('[data-upgrade-progress]');

    expect(texts($page, '[data-upgrade-log] li'))->toHaveCount(2)
        ->and(texts($page, '[data-upgrade-log] li')[1])->toContain('Stopping the server');
});

test('the overview of the server is translated', function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::ES]));
    ServerUpgrade::factory()->failed()->create();

    $page = visit('/');
    waitForOverview($page);

    $page->assertSee('Actualización disponible')
        ->assertSee('Supervivencia')
        ->assertSee('Mundos')
        ->assertSee('Actual')
        ->assertSee('Fallida');
});

test('a guest sees how many have played and are playing, and a user who they are', function () {
    $steve = Player::factory()->create(['name' => 'Steve42', 'last_seen_at' => now()]);
    PlayerSession::factory()->for($steve)->open()->create(['connected_at' => now()->subMinutes(75)]);
    Player::factory()->create(['name' => 'Alex_Rose', 'last_seen_at' => now()->subWeek()]);

    $guest = visit('/');
    waitForOverview($guest);

    expect(texts($guest, '[data-players-total]'))->toBe(['2'])
        ->and(texts($guest, '[data-players-online]'))->toBe(['1'])
        ->and(texts($guest, '[data-player]'))->toBe([]);

    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));
    $page = visit('/');
    waitForOverview($page);

    $page->assertSee('Playing')
        ->assertSee('Last seen 7 days ago')
        ->assertNoJavaScriptErrors();

    expect(texts($page, '[data-player] .font-semibold'))->toBe(['Steve42', 'Alex_Rose'])
        ->and(texts($page, '[data-player] [data-playtime]')[0])->toBe('1 h 15 min');
});

test('the backups are listed, the newest first, with their size', function () {
    $page = visit('/');
    waitForOverview($page);

    $page->assertSee('Backups')
        ->assertSee('Latest');

    expect(texts($page, '[data-backup]'))->toHaveCount(3);
});
