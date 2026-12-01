<?php

use App\Enums\Roles;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\ServerUpgrade;
use App\Models\User;
use App\Services\Minecraft\BedrockLogService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.testing.ensure_pages_exist' => false]);
    fakeLatestRelease('1.26.66.1');
});

it('tells anybody about the server, deferred: its status, versions, worlds and game', function () {
    $this->get(route('root'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Root/RootPage', false)
            ->missing('server')
            ->missing('overview')
            ->where('canUpgrade', false)
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('server.online', true)
                ->where('server.maxPlayers', 10)
                ->where('overview.installedVersion', '1.21.120.4')
                ->where('overview.latestVersion', '1.26.66.1')
                ->where('overview.updateAvailable', true)
                ->where('overview.upgradable', false) // The fake server of the tests
                ->has('overview.worlds', 2)
                ->where('overview.worlds.0.current', true)
                ->where('overview.settings.gameMode', 'survival')
                ->where('overview.lastUpgrade', null)));
});

it('does not tell a guest the address of the server, nor the log of the upgrades', function () {
    ServerUpgrade::factory()->succeeded()->create(['log' => [['at' => now()->toIso8601String(), 'message' => 'Upgrade finished']]]);

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->missing('server.address')
                ->where('overview.lastUpgrade.status', 'succeeded')
                ->missing('overview.lastUpgrade.log')));
});

it('tells a user the address, and only an admin the log and that they can upgrade', function (Roles $role, bool $admin) {
    $this->signIn(User::factory()->create(['role' => $role]));
    ServerUpgrade::factory()->succeeded()->create(['log' => [['at' => now()->toIso8601String(), 'message' => 'Upgrade finished']]]);

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canUpgrade', $admin)
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->has('server.address')
                ->when($admin, fn (Assert $props) => $props->has('overview.lastUpgrade.log', 1))
                ->unless($admin, fn (Assert $props) => $props->missing('overview.lastUpgrade.log'))));
})->with([
    'an admin' => [Roles::ADMIN, true],
    'a user' => [Roles::USER, false],
]);

it('knows the four parts of the version when the last upgrade installed it', function () {
    fakeServer(['version' => '1.26.66']);
    ServerUpgrade::factory()->succeeded()->create(['to_version' => '1.26.66.1']);

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('overview.installedVersion', '1.26.66.1')
                ->where('overview.updateAvailable', false)));
});

it('takes the version of the last upgrade when the server does not answer', function () {
    fakeServer(['online' => false, 'version' => null]);
    ServerUpgrade::factory()->succeeded()->create(['to_version' => '1.26.52.3']);

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('server.online', false)
                ->where('overview.installedVersion', '1.26.52.3')
                ->where('overview.updateAvailable', true)));
});

it('tells anybody how many have played and are playing, and only the users who they are', function (bool $logged) {
    $this->freezeTime(); // The open session lasts until now
    $steve = Player::factory()->create(['name' => 'Steve42', 'last_seen_at' => now()]);
    PlayerSession::factory()->for($steve)->open()->create(['connected_at' => now()->subHour()]);
    PlayerSession::factory()->for($steve)->create(['connected_at' => now()->subDays(2), 'disconnected_at' => now()->subDays(2)->addMinutes(30)]);
    Player::factory()->create(['name' => 'Alex', 'last_seen_at' => now()->subWeek()]);

    if ($logged) {
        $this->signIn(User::factory()->create(['role' => Roles::USER]));
    }

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('overview.players.total', 2)
                ->where('overview.players.online', 1)
                ->when($logged, fn (Assert $props) => $props
                    ->where('overview.players.list.0.name', 'Steve42')
                    ->where('overview.players.list.0.online', true)
                    ->where('overview.players.list.0.playtime', 90 * 60)
                    ->where('overview.players.list.1.name', 'Alex')
                    ->where('overview.players.list.1.online', false))
                ->unless($logged, fn (Assert $props) => $props->missing('overview.players.list'))));
})->with(['a guest' => false, 'a user' => true]);

it('knows the four parts of the version from the log of the server', function () {
    fakeServer(['version' => '1.26.52']);
    Cache::forever(BedrockLogService::VERSION_KEY, '1.26.52.3');

    $this->get(route('root'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('overview.installedVersion', '1.26.52.3')
                ->has('overview.backups', 3)));
});
