<?php

use App\Enums\PlayerPermissionLevels;
use App\Jobs\SyncPlayerAccess;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\User;
use App\Services\Minecraft\PlayerAccessService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

function serverJson(string $file): array
{
    return json_decode(File::get(test()->serverPath."/$file"), true);
}

beforeEach(function () {
    Queue::fake();
    $this->serverPath = storage_path('framework/testing/access-'.Str::random(8));
    File::ensureDirectoryExists($this->serverPath);
    config(['minecraft.driver' => 'bedrock', 'minecraft.server_path' => $this->serverPath]);
    $this->server = fakeServer(['online' => true]);
});

afterEach(function () {
    File::deleteDirectory($this->serverPath);
});

it('allows the users that can play, with the xuid of their player when the log has it, and gives them their permission', function () {
    $ada = User::factory()->create(['gamertag' => 'AdaPlays', 'game_permission' => PlayerPermissionLevels::OPERATOR]);
    Player::factory()->create(['name' => 'adaplays', 'xuid' => '2535400000000001']);
    User::factory()->create(['gamertag' => 'BobPlays']);
    User::factory()->create(['gamertag' => 'Blocked', 'game_blocked_at' => now()]);
    User::factory()->create(['gamertag' => 'Deleted'])->delete();
    User::factory()->create(['gamertag' => null]);

    app(PlayerAccessService::class)->sync();

    expect(serverJson('allowlist.json'))->toBe([
        ['ignoresPlayerLimit' => false, 'name' => 'AdaPlays', 'xuid' => '2535400000000001'],
        ['ignoresPlayerLimit' => false, 'name' => 'BobPlays'],
    ])
        ->and(serverJson('permissions.json'))->toBe([['permission' => 'operator', 'xuid' => '2535400000000001']])
        ->and($ada->players()->sole()->xuid)->toBe('2535400000000001')
        ->and($this->server->commands)->toBe(['allowlist reload', 'permission reload']);
});

it('keeps the permissions of the xuids the log does not have, and takes away the ones of the players that cannot play', function () {
    File::put("{$this->serverPath}/permissions.json", json_encode([
        ['permission' => 'operator', 'xuid' => '1111'],
        ['permission' => 'operator', 'xuid' => '2222'],
    ]));
    $blocked = User::factory()->create(['gamertag' => 'Blocked', 'game_blocked_at' => now()]);
    Player::factory()->create(['name' => 'Blocked', 'xuid' => '2222', 'user_id' => $blocked->id]);

    app(PlayerAccessService::class)->sync();

    expect(serverJson('permissions.json'))->toBe([['permission' => 'operator', 'xuid' => '1111']]);
});

it('kicks out the players connected whose user cannot play any more, in their language', function () {
    $blocked = User::factory()->create(['gamertag' => 'Bad "Guy"', 'game_blocked_at' => now(), 'language' => 'en']);
    $player = Player::factory()->create(['name' => 'Bad "Guy"', 'user_id' => $blocked->id]);
    PlayerSession::factory()->open()->for($player)->create();
    $friend = Player::factory()->create(['user_id' => User::factory()->create(['gamertag' => 'Friend'])->id, 'name' => 'Friend']);
    PlayerSession::factory()->open()->for($friend)->create();

    app(PlayerAccessService::class)->sync();

    expect($this->server->commands)->toBe(['allowlist reload', 'permission reload', 'kick "Bad Guy" '.__('labels.kicked_from_server', [], 'en')]);
});

it('only writes the files when the server is stopped: it reads them when it starts', function () {
    $server = fakeServer(['online' => false]);
    User::factory()->create(['gamertag' => 'AdaPlays']);

    app(PlayerAccessService::class)->sync();

    expect(serverJson('allowlist.json'))->toHaveCount(1)
        ->and($server->commands)->toBe([]);
});

it('does not touch the demo server', function () {
    config(['minecraft.driver' => 'fake']);
    User::factory()->create(['gamertag' => 'AdaPlays']);

    app(PlayerAccessService::class)->sync();

    expect(File::exists("{$this->serverPath}/allowlist.json"))->toBeFalse();
});

it('links a new player of the log to the user with their gamertag, and a new gamertag to the players that had it', function () {
    $ada = User::factory()->create(['gamertag' => 'AdaPlays']);
    $bob = User::factory()->create();
    $old = Player::factory()->create(['name' => 'BobPlays']);

    expect(Player::factory()->create(['name' => 'adaplays'])->user_id)->toBe($ada->id)
        ->and(Player::factory()->create(['name' => 'Stranger'])->user_id)->toBeNull();

    $bob->update(['gamertag' => ' BobPlays ']);

    expect($bob->gamertag)->toBe('BobPlays')
        ->and($old->fresh()->user_id)->toBe($bob->id);
});

it('syncs the server when the access of a user to the game changes, and only then', function (Closure $change, int $syncs) {
    $user = User::factory()->createQuietly(['gamertag' => 'AdaPlays']);

    $change($user);

    Queue::assertPushed(SyncPlayerAccess::class, $syncs);
})->with([
    'the gamertag' => [fn (User $user) => $user->update(['gamertag' => 'Other']), 1],
    'the permission' => [fn (User $user) => $user->update(['game_permission' => PlayerPermissionLevels::VISITOR]), 1],
    'the block' => [fn (User $user) => $user->update(['game_blocked_at' => now()]), 1],
    'deleted' => [fn (User $user) => $user->delete(), 1],
    'the name' => [fn (User $user) => $user->update(['name' => 'Ada']), 0],
    'a player linked' => [fn (User $user) => Player::factory()->create(['user_id' => $user->id]), 1],
]);
