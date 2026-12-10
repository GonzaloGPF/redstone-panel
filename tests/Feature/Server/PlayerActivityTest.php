<?php

use App\Enums\Roles;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\User;
use App\Services\PlayerActivityService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-12-15 20:00:00');
    config(['inertia.testing.ensure_pages_exist' => false]);

    $this->steve = Player::factory()->create(['name' => 'Steve42']);
    $this->alex = Player::factory()->create(['name' => 'Alex_Rose']);
});

/**
 * A session of the player that started at the given time and lasted the given minutes, or is on the way.
 */
function played(Player $player, string $connectedAt, ?int $minutes): void
{
    PlayerSession::factory()->for($player)->create([
        'connected_at' => $connectedAt,
        'disconnected_at' => $minutes === null ? null : Carbon\Carbon::parse($connectedAt)->addMinutes($minutes),
    ]);
}

it('adds up the hours played in each of the last 12 months, by player, the one who played the most first', function () {
    played($this->steve, '2026-09-10 20:00:00', 90);
    played($this->steve, '2026-09-11 20:00:00', 30);
    played($this->alex, '2026-09-10 20:00:00', 60);
    played($this->alex, '2026-11-02 21:00:00', 45);
    played($this->alex, '2026-11-03 21:00:00', 300);

    $activity = app(PlayerActivityService::class)->hoursByMonth(byPlayer: true);
    $hours = collect($activity['players'])->mapWithKeys(fn (array $player) => [$player['name'] => array_combine($activity['months'], $player['hours'])]);

    expect($activity['months'])->toHaveCount(12)
        ->and($activity['months'][0])->toBe('2026-01')
        ->and($activity['months'][11])->toBe('2026-12')
        ->and(array_column($activity['players'], 'name'))->toBe(['Alex_Rose', 'Steve42'])
        ->and($hours['Steve42']['2026-09'])->toBe(2.0)
        ->and($hours['Alex_Rose']['2026-09'])->toBe(1.0)
        ->and($hours['Alex_Rose']['2026-11'])->toBe(5.8) // 345 minutes
        ->and($hours['Steve42']['2026-10'])->toBe(0.0);
});

it('counts the session on the way until now', function () {
    played($this->steve, '2026-12-15 18:30:00', null);

    $activity = app(PlayerActivityService::class)->hoursByMonth(byPlayer: true);

    expect(last($activity['players'][0]['hours']))->toBe(1.5);
});

it('adds up everybody together, without names', function () {
    played($this->steve, '2026-11-10 20:00:00', 60);
    played($this->alex, '2026-11-10 20:00:00', 60);

    $activity = app(PlayerActivityService::class)->hoursByMonth(byPlayer: false);

    expect($activity['players'])->toHaveCount(1)
        ->and($activity['players'][0]['name'])->toBeNull()
        ->and($activity['players'][0]['hours'][10])->toBe(2.0);
});

it('leaves out the months before the last 12, and has no players when nobody played in them', function () {
    played($this->steve, '2025-12-31 23:00:00', 60);

    expect(app(PlayerActivityService::class)->hoursByMonth(byPlayer: true)['players'])->toBe([])
        ->and(app(PlayerActivityService::class)->hoursByMonth(byPlayer: false)['players'])->toBe([]);
});

it('gives the activity to the page of the server in its own deferred group, by player only for the users', function (bool $logged) {
    fakeLatestRelease();
    played($this->steve, '2026-11-10 20:00:00', 60);
    played($this->alex, '2026-11-11 20:00:00', 30);

    if ($logged) {
        $this->signIn(User::factory()->create(['role' => Roles::USER]));
    }

    $this->get(route('server.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('activity')
            ->loadDeferredProps('activity', fn (Assert $reload) => $reload
                ->has('activity.months', 12)
                ->has('activity.players', $logged ? 2 : 1)
                ->where('activity.players.0.name', $logged ? 'Steve42' : null)
                ->missing('server')));
})->with(['a guest' => false, 'a user' => true]);

it('adds up the hours played in each of the last 30 days, by player', function () {
    played($this->steve, '2026-12-14 20:00:00', 90);
    played($this->alex, '2026-12-14 21:00:00', 30);
    played($this->alex, '2026-12-01 21:00:00', 60);
    played($this->steve, '2026-11-15 20:00:00', 60); // 31 days ago: out

    $activity = app(PlayerActivityService::class)->hoursByDay(byPlayer: true);
    $hours = collect($activity['players'])->mapWithKeys(fn (array $player) => [$player['name'] => array_combine($activity['days'], $player['hours'])]);

    expect($activity['days'])->toHaveCount(30)
        ->and($activity['days'][0])->toBe('2026-11-16')
        ->and($activity['days'][29])->toBe('2026-12-15')
        ->and(array_column($activity['players'], 'name'))->toBe(['Steve42', 'Alex_Rose'])
        ->and($hours['Steve42']['2026-12-14'])->toBe(1.5)
        ->and($hours['Alex_Rose']['2026-12-14'])->toBe(0.5)
        ->and($hours['Alex_Rose']['2026-12-01'])->toBe(1.0)
        ->and(array_sum($hours['Steve42']))->toBe(1.5);
});
