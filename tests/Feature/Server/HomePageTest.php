<?php

use App\Enums\Roles;
use App\Models\ServerUpgrade;
use App\Models\User;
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
