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
    $page = visit('/server');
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

test('each world has its own block, and the one being played is the block of the status of the server', function () {
    $page = visit('/server');
    waitForOverview($page);

    $blocks = fn (string $selector) => $page->script("Array.from(document.querySelectorAll('{$selector}'), (block) => block.dataset.block)");

    expect($blocks('[data-world] [data-world-block]'))->toHaveCount(2)->each->not->toBe('bedrock')
        ->and($blocks('[data-world][data-current="true"] [data-world-block]'))->toBe($blocks('[data-server-status] [data-world-block]'));

    $page->assertNoJavaScriptErrors();
});

test('an admin upgrades the server from the dashboard after confirming it, and sees how it goes', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit(route('dashboard.show', absolute: false));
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

    $page = visit(route('dashboard.show', absolute: false));
    waitForOverview($page);

    $page->click('[data-upgrade-button] button')
        ->click('[data-pc-name="dialog"] button[aria-label="Cancel"]')
        ->assertPresent('[data-upgrade-button]');

    expect(ServerUpgrade::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the page of the server tells whether there is an upgrade, but nobody upgrades from it, not even an admin', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit('/server');
    waitForOverview($page);

    $page->assertSee('Update available')
        ->assertNotPresent('[data-upgrade-button]')
        ->assertNoJavaScriptErrors();
});

test('a user sees the address but cannot upgrade the server', function () {
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['version' => '1.26.52']);
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));

    $page = visit('/server');
    waitForOverview($page);

    $page->assertSee(':19132')
        ->assertSee('Update available')
        ->assertNotPresent('[data-upgrade-button]');
});

test('an admin follows the log of the upgrade on the way in the dashboard', function () {
    ServerUpgrade::factory()->running()->create(['log' => [
        ['at' => now()->toIso8601String(), 'message' => 'Downloading 1.26.66.1'],
        ['at' => now()->toIso8601String(), 'message' => 'Stopping the server'],
    ]]);
    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));

    $page = visit(route('dashboard.show', absolute: false));
    waitForOverview($page);

    $page->assertSee('Upgrading')
        ->assertPresent('[data-upgrade-progress]');

    expect(texts($page, '[data-upgrade-log] li'))->toHaveCount(2)
        ->and(texts($page, '[data-upgrade-log] li')[1])->toContain('Stopping the server');
});

test('the overview of the server is translated', function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::ES]));
    ServerUpgrade::factory()->failed()->create();

    $page = visit('/server');
    waitForOverview($page);

    $page->assertSee('Actualización disponible')
        ->assertSee('Supervivencia')
        ->assertSee('Mundos')
        ->assertSee('Actual')
        ->assertSee('Fallida');
});

test('a guest sees how many have played and are playing, and a user who they are', function () {
    $steve = Player::factory()->create(['name' => 'Steve42', 'last_seen_at' => now()]);
    PlayerSession::factory()->for($steve)->open()->create(['connected_at' => now()->subMinutes(75)->subSeconds(20)]); // MySQL rounds the fractions of a second
    Player::factory()->create(['name' => 'Alex_Rose', 'last_seen_at' => now()->subWeek()]);

    $guest = visit('/server');
    waitForOverview($guest);

    expect(texts($guest, '[data-players-total]'))->toBe(['2'])
        ->and(texts($guest, '[data-players-online]'))->toBe(['1'])
        ->and(texts($guest, '[data-player]'))->toBe([]);

    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));
    $page = visit('/server');
    waitForOverview($page);

    $page->assertSee('Playing')
        ->assertSee('Last seen 7 days ago')
        ->assertNoJavaScriptErrors();

    expect(texts($page, '[data-player] .font-semibold'))->toBe(['Steve42', 'Alex_Rose'])
        ->and(texts($page, '[data-player] [data-playtime]')[0])->toBe('1 h 15 min');
});

test('the backups are listed in the dashboard, the newest first, with their size, and not in the page of the server', function () {
    $server = visit('/server');
    waitForOverview($server);

    $server->assertDontSee('Backups');

    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));
    $page = visit(route('dashboard.show', absolute: false));

    for ($attempt = 0; $attempt < 50 && count(texts($page, '[data-backup]')) === 0; $attempt++) {
        usleep(100_000);
    }

    $page->assertSee('Backups')
        ->assertSee('Latest')
        ->assertNoJavaScriptErrors();

    expect(texts($page, '[data-backup]'))->toHaveCount(3);
});

/**
 * What the activity chart tells a screen reader: its title and, for each series, its values.
 */
function activityDescription($page): string
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $description = (string) $page->script("document.querySelector('[data-activity-chart] canvas')?.getAttribute('aria-label') ?? ''");

        if ($description !== '') {
            return $description;
        }

        usleep(100_000);
    }

    return '';
}

test('the activity is the hours played per month, by player for a user and all together for a guest', function () {
    PlayerSession::factory()->for(Player::factory()->create(['name' => 'Steve42']))->create([
        'connected_at' => now()->subMonth()->startOfMonth()->addDays(3)->setTime(20, 0),
        'disconnected_at' => now()->subMonth()->startOfMonth()->addDays(3)->setTime(22, 0),
    ]);
    PlayerSession::factory()->for(Player::factory()->create(['name' => 'Alex_Rose']))->create([
        'connected_at' => now()->subMonth()->startOfMonth()->addDays(4)->setTime(20, 0),
        'disconnected_at' => now()->subMonth()->startOfMonth()->addDays(4)->setTime(20, 30),
    ]);
    $month = now()->subMonth()->locale('en')->isoFormat('MMM YY');

    $guest = visit('/server');

    expect(activityDescription($guest))->toStartWith('Hours played per month')
        ->toContain('Hours played - ')
        ->toContain("$month: 2.5")
        ->not->toContain('Steve42');

    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));
    $page = visit('/server');

    expect(activityDescription($page))->toContain('Steve42 - ')
        ->toContain("$month: 2")
        ->toContain('Alex_Rose - ')
        ->toContain("$month: 0.5");

    $page->assertNoJavaScriptErrors();
});

test('the activity says there is no data when nobody has played in the last year', function () {
    $page = visit('/server');
    waitForOverview($page);

    for ($attempt = 0; $attempt < 30 && ! $page->script("document.querySelector('[data-activity-chart] .p-skeleton') === null"); $attempt++) {
        usleep(100_000);
    }

    $page->assertNotPresent('[data-activity-chart] canvas')
        ->assertSeeIn('[data-activity-chart]', 'Without data');
});
