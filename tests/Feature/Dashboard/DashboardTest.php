<?php

use App\Enums\Roles;
use App\Models\ServerOperation;
use App\Models\ServerUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The pages are in resources/js/Pages, not where Inertia looks by default, and a reload checks them again
    config(['inertia.testing.ensure_pages_exist' => false]);
});

it('redirects a guest to the login', function () {
    $this->get(route('dashboard.show'))
        ->assertRedirect(route('login'));
});

it('gives an admin the page right away and the statistics deferred, each group on its own', function () {
    $this->signIn();
    User::factory(2)->create();

    $this->get(route('dashboard.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/DashboardPage', false)
            ->missing('stats')
            ->missing('hoursByDay')
            ->loadDeferredProps('stats', fn (Assert $reload) => $reload
                ->where('stats.users', 3)
                ->has('stats.hoursThisMonth')
                ->has('stats.sessionsThisMonth')
                ->where('stats.worldSize', 48_234_496) // The current world of the fake server
                ->missing('hoursByDay'))
            ->loadDeferredProps('charts', fn (Assert $reload) => $reload
                ->has('hoursByDay.days', 30)
                ->has('hoursByDay.players')
                ->missing('stats')));
});

it('gives everybody the backups of the server, deferred on their own', function (Roles $role) {
    $this->signIn(User::factory()->create(['role' => $role]));

    $this->get(route('dashboard.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('backups')
            ->loadDeferredProps('backups', fn (Assert $reload) => $reload
                ->has('backups', 3)
                ->has('backups.0', fn (Assert $backup) => $backup->hasAll(['name', 'world', 'size', 'createdAt']))
                ->missing('server')));
})->with([Roles::ADMIN, Roles::USER]);

it('does not count the deleted users', function () {
    $this->signIn();
    User::factory()->create()->delete();

    $this->get(route('dashboard.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('stats', fn (Assert $reload) => $reload->where('stats.users', 1)));
});

it('gives the rest of the users the page without the statistics, even if they ask for them', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->get(route('dashboard.show'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/DashboardPage', false)
            ->missing('stats')
            ->missing('hoursByDay')
            ->reload(only: ['stats', 'hoursByDay'], callback: fn (Assert $reload) => $reload
                ->missing('stats')
                ->missing('hoursByDay')));
});

it('lets only the admins see the statistics', function () {
    $admin = User::factory()->admin()->create();
    $regular = User::factory()->create(['role' => Roles::USER]);

    expect(Gate::forUser($admin)->allows('view-statistics'))->toBeTrue()
        ->and(Gate::forUser($regular)->allows('view-statistics'))->toBeFalse();
});

it('gives the admins the upgrade of the server, with its log, deferred with the status', function () {
    fakeLatestRelease('1.26.66.1');
    $this->signIn();
    ServerUpgrade::factory()->succeeded()->create(['to_version' => '1.21.120.4', 'log' => [['at' => now()->toIso8601String(), 'message' => 'Upgrade finished']]]);

    $this->get(route('dashboard.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('upgrade')
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('upgrade.installedVersion', '1.21.120.4')
                ->where('upgrade.latestVersion', '1.26.66.1')
                ->where('upgrade.updateAvailable', true)
                ->where('upgrade.upgradable', false) // The fake server of the tests
                ->where('upgrade.lastUpgrade.status', 'succeeded')
                ->has('upgrade.lastUpgrade.log', 1)));
});

it('gives the admins the worlds, to switch them, the trash of the worlds, the addons with their trash, and the last operation in the server, with its log', function () {
    $this->signIn();
    ServerOperation::factory()->succeeded()->create(['log' => [['at' => now()->toIso8601String(), 'message' => 'Finished']]]);

    $this->get(route('dashboard.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('operation')
            ->missing('worlds')
            ->loadDeferredProps('server', fn (Assert $reload) => $reload
                ->where('operation.type', 'switch_world')
                ->where('operation.target', 'Creative island')
                ->where('operation.status', 'succeeded')
                ->has('operation.log', 1))
            ->loadDeferredProps('worlds', fn (Assert $reload) => $reload
                ->has('worlds', 2)
                ->where('worlds.0.current', true)
                ->has('trash', 1)
                ->where('trash.0.folder', 'Old island')
                ->has('addons', 3)
                ->where('addons.0.worlds', ['Bedrock level'])
                // The demo server plays 1.21.120.4: Soft leaves needs 1.26.0
                ->where('addons.0.needsNewerServer', false)
                ->where('addons.2.needsNewerServer', true)
                ->has('addonTrash', 1)
                ->where('addonTrash.0.name', 'Old torches')));
});

it('does not give what manages the server to the rest of the users, even if they ask for it', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->get(route('dashboard.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('upgrade')
            ->reload(only: ['upgrade', 'operation', 'worlds', 'trash', 'addons', 'addonTrash'], callback: fn (Assert $reload) => $reload
                ->missing('upgrade')
                ->missing('operation')
                ->missing('worlds')
                ->missing('trash')
                ->missing('addons')
                ->missing('addonTrash')));
});
