<?php

use App\Enums\Roles;
use App\Enums\ServerOperationTypes;
use App\Jobs\RunServerOperation;
use App\Models\ServerOperation;
use App\Models\User;
use App\Services\Minecraft\WorldTrashService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    config(['minecraft.driver' => 'bedrock']);
    $this->server = fakeServer(['online' => true]);
});

it('lets an admin create a world with a seed, in the queue', function () {
    $this->signIn();

    $this->post(route('server-worlds.store'), ['name' => ' Desert run ', 'seed' => '-123456'])->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::CREATE_WORLD)
        ->and($operation->target)->toBe('Desert run')
        ->and($operation->payload)->toBe(['seed' => '-123456'])
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_create_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
});

it('creates a world with a random seed when none is given', function () {
    $this->signIn();

    $this->post(route('server-worlds.store'), ['name' => 'Desert run'])->assertRedirect();

    expect(ServerOperation::query()->sole()->payload)->toBe(['seed' => '']);
});

it('does not create a world with the name of another one', function () {
    $this->signIn();

    $this->post(route('server-worlds.store'), ['name' => 'Creative island'])
        ->assertSessionHasErrors(['name' => tl('world_exists')]);

    Queue::assertNothingPushed();
});

it('only creates a world whose name can be a folder', function (string $name) {
    $this->signIn();

    $this->post(route('server-worlds.store'), ['name' => $name])->assertSessionHasErrors('name');

    Queue::assertNothingPushed();
})->with([
    'empty' => '',
    'a path' => '../worlds',
    'a line of server.properties' => "Desert\nlevel-seed=1",
    'too long' => str_repeat('a', 51),
]);

it('lets an admin import a .mcworld, which waits for the queue', function () {
    $this->signIn();
    $imports = storage_path('framework/testing/imports-'.Str::random(8));
    config(['minecraft.imports_path' => $imports]);

    $this->post(route('server-world-imports.store'), ['world' => UploadedFile::fake()->create('Island.mcworld', 100)])->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::IMPORT_WORLD)
        ->and($operation->target)->toEndWith('.mcworld')
        ->and(File::exists("$imports/{$operation->target}"))->toBeTrue()
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_import_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
    File::deleteDirectory($imports);
});

it('only imports .mcworld files up to the size allowed', function (UploadedFile $file) {
    $this->signIn();
    config(['minecraft.import_max' => 1]);

    $this->post(route('server-world-imports.store'), ['world' => $file])->assertSessionHasErrors('world');

    Queue::assertNothingPushed();
})->with([
    'another file' => fn () => UploadedFile::fake()->create('notes.txt', 10),
    'too big' => fn () => UploadedFile::fake()->create('Island.mcworld', 1025),
]);

it('lets an admin move a world the server does not play to the trash, in the queue', function () {
    $this->signIn();

    $this->delete(route('server-worlds.destroy'), ['folder' => 'Creative island'])->assertRedirect();

    expect(ServerOperation::query()->sole()->only('type', 'target'))->toBe(['type' => ServerOperationTypes::TRASH_WORLD, 'target' => 'Creative island'])
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_trash_started'), 'type' => 'success']);
});

it('does not move the world the server plays to the trash', function () {
    $this->signIn();

    $this->delete(route('server-worlds.destroy'), ['folder' => 'Bedrock level'])->assertSessionHasErrors('folder');

    Queue::assertNothingPushed();
});

it('lets an admin take a world out of the trash, in the queue', function () {
    $this->signIn();
    $entry = $this->server->trashedWorlds()[0]['entry'];

    $this->put(route('server-world-trash.update'), ['entry' => $entry])->assertRedirect();

    expect(ServerOperation::query()->sole()->only('type', 'target'))->toBe(['type' => ServerOperationTypes::RESTORE_WORLD, 'target' => $entry])
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_restore_started'), 'type' => 'success']);
});

it('only takes out of the trash the worlds that are in it', function () {
    $this->signIn();

    $this->put(route('server-world-trash.update'), ['entry' => '../worlds/Bedrock level'])->assertSessionHasErrors('entry');

    Queue::assertNothingPushed();
});

it('does not touch the worlds while another operation is on the way', function () {
    $this->signIn();
    ServerOperation::factory()->running()->create();

    $this->post(route('server-worlds.store'), ['name' => 'Desert run'])->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl('operation_in_progress'), 'type' => 'warning'])
        ->and(ServerOperation::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('does not let anybody else manage the worlds', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->post(route('server-worlds.store'), ['name' => 'Desert run'])->assertForbidden();
    $this->post(route('server-world-imports.store'), ['world' => UploadedFile::fake()->create('Island.mcworld', 100)])->assertForbidden();
    $this->delete(route('server-worlds.destroy'), ['folder' => 'Creative island'])->assertForbidden();
    $this->put(route('server-world-trash.update'), ['entry' => $this->server->trashedWorlds()[0]['entry']])->assertForbidden();

    expect(ServerOperation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

describe('the trash', function () {
    beforeEach(function () {
        $this->trash = storage_path('framework/testing/trash-'.Str::random(8));
        config(['minecraft.trash_path' => $this->trash, 'minecraft.trash_days' => 30]);
        File::ensureDirectoryExists("{$this->trash}/2026-11-01_090000 Old island");
        File::ensureDirectoryExists("{$this->trash}/2026-11-20_090000 Sky blocks");
        File::ensureDirectoryExists("{$this->trash}/not a world of the trash");
    });

    afterEach(function () {
        File::deleteDirectory($this->trash);
    });

    it('lists its worlds, the last trashed first, with when they are deleted for good', function () {
        $this->travelTo('2026-12-03 10:00:00');

        expect(array_map(fn (array $entry) => [$entry['folder'], $entry['trashedAt']->toDateTimeString()], app(WorldTrashService::class)->entries()))
            ->toBe([['Sky blocks', '2026-11-20 09:00:00'], ['Old island', '2026-11-01 09:00:00']])
            ->and(app(WorldTrashService::class)->purgedAt(now())->toDateString())->toBe('2027-01-02');
    });

    it('deletes for good the worlds trashed longer ago than the days kept, every day', function () {
        $this->travelTo('2026-12-03 10:00:00');

        $this->artisan('minecraft:purge-trash')->assertSuccessful();

        expect(File::isDirectory("{$this->trash}/2026-11-01_090000 Old island"))->toBeFalse()
            ->and(File::isDirectory("{$this->trash}/2026-11-20_090000 Sky blocks"))->toBeTrue()
            ->and(File::isDirectory("{$this->trash}/not a world of the trash"))->toBeTrue();
    });

    it('waits for the next day to delete them while an operation is on the way', function () {
        $this->travelTo('2026-12-03 10:00:00');
        ServerOperation::factory()->running()->create();

        $this->artisan('minecraft:purge-trash')->expectsOutputToContain(tl('operation_in_progress'))->assertFailed();

        expect(File::isDirectory("{$this->trash}/2026-11-01_090000 Old island"))->toBeTrue();
    });
});
