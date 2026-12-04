<?php

use App\Enums\Roles;
use App\Enums\ServerOperationTypes;
use App\Jobs\RunServerOperation;
use App\Models\ServerOperation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

/** The addons of the demo server (FakeServerService) */
const DEMO_FURNITURE = '8a1c3e52-6f0b-4d7e-9c21-3b5f7a9d1e40';
const DEMO_LEAVES = 'c4d2a8e6-1b3f-4a59-8e7c-0d6b2f9a4c15';

beforeEach(function () {
    Queue::fake();
    config(['minecraft.driver' => 'bedrock']);
    $this->server = fakeServer(['online' => true]);
});

it('lets an admin upload a .mcaddon, which waits for the queue', function (string $file) {
    $this->signIn();
    $imports = storage_path('framework/testing/imports-'.Str::random(8));
    config(['minecraft.imports_path' => $imports]);

    $this->post(route('server-addons.store'), ['addon' => UploadedFile::fake()->create($file, 100)])->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->type)->toBe(ServerOperationTypes::INSTALL_ADDON)
        ->and($operation->target)->toEndWith('.'.pathinfo($file, PATHINFO_EXTENSION))
        ->and(File::exists("$imports/{$operation->target}"))->toBeTrue()
        ->and(session('flash_message_data'))->toBe(['message' => tl('addon_install_started'), 'type' => 'success']);

    Queue::assertPushed(RunServerOperation::class);
    File::deleteDirectory($imports);
})->with(['a .mcaddon' => 'Furniture.mcaddon', 'a .mcpack' => 'Leaves.mcpack']);

it('only takes .mcpack and .mcaddon files up to the size allowed', function (UploadedFile $file) {
    $this->signIn();
    config(['minecraft.import_max' => 1]);

    $this->post(route('server-addons.store'), ['addon' => $file])->assertSessionHasErrors('addon');

    Queue::assertNothingPushed();
})->with([
    'another file' => fn () => UploadedFile::fake()->create('notes.txt', 10),
    'too big' => fn () => UploadedFile::fake()->create('Furniture.mcaddon', 1025),
]);

it('lets an admin choose the addons of a world, in the queue', function (array $addons) {
    $this->signIn();

    $this->put(route('server-world-addons.update'), ['folder' => 'Creative island', 'addons' => $addons])->assertRedirect();

    $operation = ServerOperation::query()->sole();

    expect($operation->only('type', 'target', 'payload'))->toBe(['type' => ServerOperationTypes::UPDATE_WORLD_ADDONS, 'target' => 'Creative island', 'payload' => ['addons' => $addons]])
        ->and(session('flash_message_data'))->toBe(['message' => tl('world_addons_started'), 'type' => 'success']);
})->with([
    'some' => [[DEMO_FURNITURE, DEMO_LEAVES]],
    'none' => [[]],
]);

it('only chooses addons there are for worlds there are', function (array $data, string $error) {
    $this->signIn();

    $this->put(route('server-world-addons.update'), $data)->assertSessionHasErrors($error);

    Queue::assertNothingPushed();
})->with([
    'another world' => [['folder' => 'Nowhere', 'addons' => []], 'folder'],
    'another addon' => [['folder' => 'Creative island', 'addons' => ['11111111-2222-4333-8444-555555555555']], 'addons.0'],
    'without the addons' => [['folder' => 'Creative island'], 'addons'],
]);

it('lets an admin move an addon to the trash, in the queue', function () {
    $this->signIn();

    $this->delete(route('server-addons.destroy'), ['uuid' => DEMO_LEAVES])->assertRedirect();

    expect(ServerOperation::query()->sole()->only('type', 'target'))->toBe(['type' => ServerOperationTypes::TRASH_ADDON, 'target' => DEMO_LEAVES])
        ->and(session('flash_message_data'))->toBe(['message' => tl('addon_trash_started'), 'type' => 'success']);
});

it('only moves to the trash the addons there are', function () {
    $this->signIn();

    $this->delete(route('server-addons.destroy'), ['uuid' => '../worlds'])->assertSessionHasErrors('uuid');

    Queue::assertNothingPushed();
});

it('lets an admin take an addon out of the trash, in the queue', function () {
    $this->signIn();
    $entry = $this->server->trashedAddons()[0]['entry'];

    $this->put(route('server-addon-trash.update'), ['entry' => $entry])->assertRedirect();

    expect(ServerOperation::query()->sole()->only('type', 'target'))->toBe(['type' => ServerOperationTypes::RESTORE_ADDON, 'target' => $entry])
        ->and(session('flash_message_data'))->toBe(['message' => tl('addon_restore_started'), 'type' => 'success']);
});

it('only takes out of the trash the addons that are in it', function () {
    $this->signIn();

    $this->put(route('server-addon-trash.update'), ['entry' => '../addons/'.DEMO_LEAVES])->assertSessionHasErrors('entry');

    Queue::assertNothingPushed();
});

it('does not touch the addons while another operation is on the way', function () {
    $this->signIn();
    ServerOperation::factory()->running()->create();

    $this->delete(route('server-addons.destroy'), ['uuid' => DEMO_LEAVES])->assertRedirect();

    expect(session('flash_message_data'))->toBe(['message' => tl('operation_in_progress'), 'type' => 'warning'])
        ->and(ServerOperation::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('does not let anybody else manage the addons', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->post(route('server-addons.store'), ['addon' => UploadedFile::fake()->create('Furniture.mcaddon', 100)])->assertForbidden();
    $this->put(route('server-world-addons.update'), ['folder' => 'Creative island', 'addons' => [DEMO_LEAVES]])->assertForbidden();
    $this->delete(route('server-addons.destroy'), ['uuid' => DEMO_LEAVES])->assertForbidden();
    $this->put(route('server-addon-trash.update'), ['entry' => $this->server->trashedAddons()[0]['entry']])->assertForbidden();

    expect(ServerOperation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('deletes for good the addons trashed longer ago than the days kept, with the worlds', function () {
    $this->travelTo('2026-12-04 10:00:00');
    $trash = storage_path('framework/testing/addons-trash-'.Str::random(8));
    config(['minecraft.addons_trash_path' => $trash, 'minecraft.trash_path' => "$trash-worlds", 'minecraft.trash_days' => 30]);
    File::ensureDirectoryExists("$trash/2026-11-01_090000 ".DEMO_LEAVES);
    File::ensureDirectoryExists("$trash/2026-11-20_090000 ".DEMO_FURNITURE);

    $this->artisan('minecraft:purge-trash')->assertSuccessful();

    expect(File::isDirectory("$trash/2026-11-01_090000 ".DEMO_LEAVES))->toBeFalse()
        ->and(File::isDirectory("$trash/2026-11-20_090000 ".DEMO_FURNITURE))->toBeTrue();

    File::deleteDirectory($trash);
});
