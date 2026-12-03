<?php

use App\Enums\Roles;
use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Interfaces\MinecraftServerInterface;
use App\Jobs\RunServerOperation;
use App\Models\ServerOperation;
use App\Models\ServerUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    config(['minecraft.driver' => 'bedrock']);
    $this->server = fakeServer(['online' => true]);
});

it('lets an admin switch the world of the server, in the queue', function () {
    $admin = $this->signIn();

    $this->from(route('dashboard.show'))
        ->put(route('server-world.update'), ['folder' => 'Creative island'])
        ->assertRedirect(route('dashboard.show'));

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::SWITCH_WORLD)
        ->and($operation->target)->toBe('Creative island')
        ->and($operation->status)->toBe(UpgradeStatuses::PENDING)
        ->and($operation->created_by)->toBe($admin->id)
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_switch_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class, fn (RunServerOperation $job) => $job->operation->is($operation));
});

it('only switches to another of the worlds of the server', function (string $folder) {
    $this->signIn();

    $this->put(route('server-world.update'), ['folder' => $folder])->assertSessionHasErrors('folder');

    Queue::assertNothingPushed();
})->with(['the current one' => 'Bedrock level', 'one that is not there' => '../../etc']);

it('lets an admin restore a backup, in the queue', function () {
    $this->signIn();
    $backup = $this->server->backups()[1]['name'];

    $this->post(route('server-restores.store'), ['backup' => $backup])->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::RESTORE_BACKUP)
        ->and($operation->target)->toBe($backup)
        ->and(session('flash_message_data'))->toBe(['message' => tl('restore_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
});

it('lets an admin back up the world the server plays now, in the queue', function () {
    $this->signIn();

    $this->post(route('server-backups.store'))->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::BACKUP)
        ->and($operation->target)->toBe('Bedrock level')
        ->and(session('flash_message_data'))->toBe(['message' => tl('backup_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
});

it('backs up the world the server plays every day, unless something else is on the way', function () {
    $this->artisan('minecraft:backup')->assertSuccessful();

    expect(ServerOperation::query()->sole()->only('type', 'target'))->toBe(['type' => ServerOperationTypes::BACKUP, 'target' => 'Bedrock level']);

    ServerUpgrade::factory()->running()->create();

    $this->artisan('minecraft:backup')->expectsOutputToContain(tl('operation_in_progress'))->assertFailed();

    expect(ServerOperation::query()->count())->toBe(1);
    Queue::assertPushed(RunServerOperation::class, 1);
});

it('only restores the backups of the server', function () {
    $this->signIn();

    $this->post(route('server-restores.store'), ['backup' => '../.env'])->assertSessionHasErrors('backup');

    Queue::assertNothingPushed();
});

it('does not touch the server while another upgrade or operation is on the way, nor the demo one', function (Closure $setUp, string $reason) {
    $this->signIn();
    $setUp();

    $this->put(route('server-world.update'), ['folder' => 'Creative island'])->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl($reason), 'type' => 'warning']);
    Queue::assertNothingPushed();
})->with([
    'an upgrade' => [fn () => ServerUpgrade::factory()->running()->create(), 'operation_in_progress'],
    'an operation' => [fn () => ServerOperation::factory()->running()->create(), 'operation_in_progress'],
    'the demo server' => [fn () => config(['minecraft.driver' => 'fake']), 'operation_not_available'],
]);

it('does not upgrade the server while an operation is on the way', function () {
    $this->signIn();
    ServerOperation::factory()->running()->create();

    $this->post(route('server-upgrades.store'))->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl('operation_in_progress'), 'type' => 'warning']);
    Queue::assertNothingPushed();
});

it('lets an admin write to the players', function () {
    $this->signIn();

    $this->post(route('server-messages.store'), ['message' => 'The server stops in 5 minutes'])->assertRedirect();

    expect($this->server->said)->toBe(['The server stops in 5 minutes'])
        ->and(session('flash_message_data'))->toBe(['message' => tl('message_sent'), 'type' => 'success']);
});

it('does not write to the players when the server is offline', function () {
    $this->signIn();
    $server = fakeServer(['online' => false]);

    $this->post(route('server-messages.store'), ['message' => 'Hello'])->assertRedirect();

    expect($server->said)->toBe([])
        ->and(session('flash_message_data'))->toBe(['message' => tl('server_offline_no_message'), 'type' => 'warning']);
});

it('tells when the console of the server cannot be written', function () {
    $this->signIn();
    $server = Mockery::mock($this->server);
    $server->shouldReceive('say')->andThrow(new RuntimeException('The console of the server is not there'));
    app()->instance(MinecraftServerInterface::class, $server);

    $this->post(route('server-messages.store'), ['message' => 'Hello'])->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl('console_not_available'), 'type' => 'warning']);
});

it('only writes a message of a line of the chat', function (string $message) {
    $this->signIn();

    $this->post(route('server-messages.store'), ['message' => $message])->assertSessionHasErrors('message');

    expect($this->server->said)->toBe([]);
})->with(['empty' => '', 'too long' => str_repeat('a', 201)]);

it('does not let anybody else touch the server', function () {
    $this->post(route('server-messages.store'), ['message' => 'Hello'])->assertRedirect(route('login'));

    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->put(route('server-world.update'), ['folder' => 'Creative island'])->assertForbidden();
    $this->post(route('server-restores.store'), ['backup' => $this->server->backups()[0]['name']])->assertForbidden();
    $this->post(route('server-messages.store'), ['message' => 'Hello'])->assertForbidden();
    $this->post(route('server-backups.store'))->assertForbidden();

    expect(ServerOperation::query()->count())->toBe(0)
        ->and($this->server->said)->toBe([]);
    Queue::assertNothingPushed();
});

/**
 * The settings of the form, as the panel sends them: the booleans as 1 and 0.
 *
 * @return array<string, mixed>
 */
function settingsForm(array $changes = []): array
{
    return array_merge([
        'server_name' => 'GuadalCraft',
        'game_mode' => 'creative',
        'force_game_mode' => 0,
        'difficulty' => 'hard',
        'allow_cheats' => 1,
        'max_players' => 8,
        'view_distance' => 16,
        'tick_distance' => 6,
        'player_idle_timeout' => 0,
        'default_player_permission_level' => 'member',
        'texturepack_required' => 0,
        'allow_list' => 1,
    ], $changes);
}

it('lets an admin change the settings of the server, which restarts in the queue to read them', function () {
    $this->signIn();

    $this->put(route('server-settings.update'), settingsForm())->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::UPDATE_SETTINGS)
        ->and($operation->payload)->toEqual([
            'server-name' => 'GuadalCraft',
            'gamemode' => 'creative',
            'force-gamemode' => 'false',
            'difficulty' => 'hard',
            'allow-cheats' => 'true',
            'max-players' => '8',
            'view-distance' => '16',
            'tick-distance' => '6',
            'player-idle-timeout' => '0',
            'default-player-permission-level' => 'member',
            'texturepack-required' => 'false',
            'allow-list' => 'true',
        ])
        ->and(session('flash_message_data'))->toBe(['message' => tl('settings_update_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
});

it('only writes valid settings in server.properties', function (string $field, mixed $value) {
    $this->signIn();

    $this->put(route('server-settings.update'), settingsForm([$field => $value]))->assertSessionHasErrors($field);

    Queue::assertNothingPushed();
})->with([
    'a name that breaks the status of the server' => ['server_name', 'Guadal;Craft'],
    'a name in two lines' => ['server_name', "Guadal\nCraft"],
    'a game mode Bedrock does not have' => ['game_mode', 'spectator'],
    'a difficulty Bedrock does not have' => ['difficulty', 'extreme'],
    'a view distance too short' => ['view_distance', 2],
    'a simulation distance too long' => ['tick_distance', 20],
    'no players' => ['max_players', 0],
    'a permission Bedrock does not have' => ['default_player_permission_level', 'admin'],
    'a boolean that is not' => ['allow_cheats', 'maybe'],
]);

it('does not change the settings while another operation is on the way', function () {
    $this->signIn();
    ServerOperation::factory()->running()->create();

    $this->put(route('server-settings.update'), settingsForm())->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl('operation_in_progress'), 'type' => 'warning']);
    Queue::assertNothingPushed();
});

it('does not let a user who is not an admin change the settings', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->put(route('server-settings.update'), settingsForm())->assertForbidden();

    Queue::assertNothingPushed();
});
