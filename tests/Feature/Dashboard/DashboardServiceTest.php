<?php

use App\Interfaces\MinecraftServerInterface;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Services\DashboardService;
use App\Services\Minecraft\BedrockServerService;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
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
