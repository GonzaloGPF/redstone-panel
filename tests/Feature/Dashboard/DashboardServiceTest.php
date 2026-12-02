<?php

use App\Interfaces\MinecraftServerInterface;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\Minecraft\BedrockServerService;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
});

it('lists the last 12 months, the current one included, from the oldest to the newest', function () {
    $months = array_column(app(DashboardService::class)->usersByMonth(), 'month');

    expect($months)->toHaveCount(12)
        ->and($months[0])->toBe('2025-12')
        ->and($months[11])->toBe('2026-11')
        ->and($months)->toBe(array_values(array_unique($months)));
});

it('counts the users created in each month, with a 0 for the months without users', function () {
    User::factory(2)->create(['created_at' => '2026-11-02']);
    User::factory()->create(['created_at' => '2026-09-30 23:59:59']);
    User::factory(3)->create(['created_at' => '2025-12-20']);

    $totals = collect(app(DashboardService::class)->usersByMonth())->pluck('total', 'month');

    expect($totals['2026-11'])->toBe(2)
        ->and($totals['2026-10'])->toBe(0)
        ->and($totals['2026-09'])->toBe(1)
        ->and($totals['2025-12'])->toBe(3)
        ->and($totals->sum())->toBe(6);
});

it('leaves out the users created before the last 12 months', function () {
    User::factory()->create(['created_at' => '2025-12-01 00:00:00']); // The first moment of the oldest month
    User::factory()->create(['created_at' => '2025-11-30 23:59:59']); // The last moment before it

    $users = collect(app(DashboardService::class)->usersByMonth())->sum('total');

    expect($users)->toBe(1);
});

it('does not count the deleted users', function () {
    User::factory()->create(['created_at' => '2026-11-02']);
    User::factory()->create(['created_at' => '2026-11-03'])->delete();

    $totals = collect(app(DashboardService::class)->usersByMonth())->pluck('total', 'month');

    expect($totals['2026-11'])->toBe(1);
});

it('lists as many months as asked', function () {
    $months = app(DashboardService::class)->usersByMonth(3);

    expect(array_column($months, 'month'))->toBe(['2026-09', '2026-10', '2026-11']);
});

it('tells how much the server was played this month, the session on the way included', function () {
    $player = Player::factory()->create();
    PlayerSession::factory()->for($player)->create(['connected_at' => '2026-11-02 20:00:00', 'disconnected_at' => '2026-11-02 21:30:00']);
    PlayerSession::factory()->for($player)->create(['connected_at' => '2026-11-15 11:00:00', 'disconnected_at' => null]); // An hour so far
    PlayerSession::factory()->for($player)->create(['connected_at' => '2026-10-31 23:00:00', 'disconnected_at' => '2026-11-01 01:00:00']); // Last month

    $stats = app(DashboardService::class)->stats();

    expect($stats['hoursThisMonth'])->toBe(2.5)
        ->and($stats['sessionsThisMonth'])->toBe(2);
});

it('tells the size of the current world, and nothing when the server is not installed here', function () {
    expect(app(DashboardService::class)->stats()['worldSize'])->toBe(48_234_496);

    $this->app->instance(MinecraftServerInterface::class, new BedrockServerService('127.0.0.1', serverPath: '/nowhere'));
    Cache::flush();

    expect(app(DashboardService::class)->stats()['worldSize'])->toBeNull();
});
