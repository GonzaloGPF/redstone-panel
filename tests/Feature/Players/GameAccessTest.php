<?php

use App\Enums\PlayerPermissionLevels;
use App\Enums\Roles;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
});

/**
 * Requests only the `data` prop of the players index, as the async tables do.
 */
function playersData(array $query = []): TestResponse
{
    return test()->get(route('players.index', $query), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Players/PlayerIndex',
        'X-Inertia-Partial-Data' => 'data',
    ]);
}

it('lets an admin give a user a gamertag and a permission, and block them in the game', function () {
    $this->signIn();
    $user = User::factory()->create();

    $this->put(route('users.update', $user), ['gamertag' => 'AdaPlays', 'game_permission' => 'operator', 'game_blocked' => true])
        ->assertSessionHasNoErrors();

    $user->refresh();
    $blockedAt = $user->game_blocked_at;

    expect($user->gamertag)->toBe('AdaPlays')
        ->and($user->game_permission)->toBe(PlayerPermissionLevels::OPERATOR)
        ->and($blockedAt)->not->toBeNull();

    $this->travel(1)->hour();

    // Saving them again keeps since when they are blocked
    $this->put(route('users.update', $user), ['game_blocked' => true])->assertSessionHasNoErrors();
    expect($user->fresh()->game_blocked_at->toDateTimeString())->toBe($blockedAt->toDateTimeString());

    $this->put(route('users.update', $user), ['game_blocked' => false])->assertSessionHasNoErrors();
    expect($user->fresh()->game_blocked_at)->toBeNull();
});

it('does not give a gamertag that another user has, whatever its case', function () {
    $this->signIn();
    User::factory()->create(['gamertag' => 'AdaPlays']);

    $this->put(route('users.update', User::factory()->create()), ['gamertag' => 'adaplays'])
        ->assertSessionHasErrors('gamertag');
});

it('only takes a gamertag that fits in a command of the server', function () {
    $this->signIn();

    $this->put(route('users.update', User::factory()->create()), ['gamertag' => 'Ada "Plays"'])
        ->assertSessionHasErrors('gamertag');
});

it('lets the users put their own gamertag, but not their permission nor their block', function () {
    $user = $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->put(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'gamertag' => 'MyGamertag',
        'game_permission' => 'operator',
        'game_blocked' => false,
    ])->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->gamertag)->toBe('MyGamertag')
        ->and($user->game_permission)->toBe(PlayerPermissionLevels::MEMBER);
});

it('lists the players of the log for the admins, with their user, and the ones without one', function () {
    $this->signIn();
    $ada = User::factory()->create(['gamertag' => 'AdaPlays']);
    Player::factory()->create(['name' => 'AdaPlays']);
    Player::factory()->create(['name' => 'Stranger']);

    playersData()
        ->assertSuccessful()
        ->assertJsonCount(2, 'props.data.data')
        ->assertJsonMissingPath('props.data.data.0.xuid');

    playersData(['linked' => 0])
        ->assertJsonCount(1, 'props.data.data')
        ->assertJsonPath('props.data.data.0.name', 'Stranger');

    playersData(['linked' => 1])
        ->assertJsonPath('props.data.data.0.user.id', $ada->id);
});

it('links a player to a user, who joins with their gamertag, and takes it from anybody else', function () {
    $this->signIn();
    $player = Player::factory()->create(['name' => 'AdaPlays']);
    $other = User::factory()->create(['gamertag' => 'adaplays']);
    $player->update(['user_id' => null]);
    $ada = User::factory()->create(['gamertag' => 'Old']);

    $this->put(route('players.update', $player), ['user_id' => $ada->id])->assertRedirect();

    expect($player->fresh()->user_id)->toBe($ada->id)
        ->and($ada->fresh()->gamertag)->toBe('AdaPlays')
        ->and($other->fresh()->gamertag)->toBeNull();
});

it('unlinks a player, whose gamertag their user does not join with any more', function () {
    $this->signIn();
    $ada = User::factory()->create(['gamertag' => 'AdaPlays']);
    $player = Player::factory()->create(['name' => 'AdaPlays']);

    $this->put(route('players.update', $player), ['user_id' => null])->assertRedirect();

    expect($player->fresh()->user_id)->toBeNull()
        ->and($ada->fresh()->gamertag)->toBeNull();
});

it('only links a player to a user that is not deleted', function () {
    $this->signIn();
    $deleted = User::factory()->create();
    $deleted->delete();

    $this->put(route('players.update', Player::factory()->create()), ['user_id' => $deleted->id])
        ->assertSessionHasErrors('user_id');
});

it('does not let the rest of the users see or link the players', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->get(route('players.index'))->assertForbidden();
    $this->put(route('players.update', Player::factory()->create()), ['user_id' => null])->assertForbidden();
});

it('renders the page of the players without their data, which the table asks for', function () {
    $this->signIn();

    $this->get(route('players.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Players/PlayerIndex', false)->missing('data'));
});
