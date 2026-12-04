<?php

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
use App\Services\Minecraft\AddonLibraryService;
use App\Services\Minecraft\BedrockOperationService;
use App\Services\Minecraft\BedrockServerService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

const TEXTURES = '2b7e9f14-3c6a-4e85-b0d2-7f1a5c8e3d96';
const FURNITURE = '8a1c3e52-6f0b-4d7e-9c21-3b5f7a9d1e40';
const LEAVES = 'c4d2a8e6-1b3f-4a59-8e7c-0d6b2f9a4c15';
const FOREIGN = '11111111-2222-4333-8444-555555555555';

/**
 * Writes a pack in a folder: its manifest, with a module of resources or of behavior.
 *
 * @param  array{version?: mixed, scripts?: bool, dependencies?: list<string>, name?: string, minEngineVersion?: list<int>}  $options
 */
function writePack(string $path, string $uuid, string $type = 'resource', array $options = []): void
{
    $modules = [['type' => $type === 'resource' ? 'resources' : 'data', 'uuid' => (string) Str::uuid(), 'version' => [1, 0, 0]]];

    if ($options['scripts'] ?? false) {
        $modules[] = ['type' => 'script', 'language' => 'javascript', 'uuid' => (string) Str::uuid(), 'version' => [1, 0, 0]];
    }

    File::ensureDirectoryExists($path);
    File::put("$path/manifest.json", json_encode([
        'format_version' => 2,
        'header' => array_filter([
            'name' => $options['name'] ?? "Pack $uuid",
            'description' => 'A pack',
            'uuid' => $uuid,
            'version' => $options['version'] ?? [1, 0, 0],
            'min_engine_version' => $options['minEngineVersion'] ?? null,
        ]),
        'modules' => $modules,
        'dependencies' => [
            ...array_map(fn (string $dependency) => ['uuid' => $dependency, 'version' => [1, 0, 0]], $options['dependencies'] ?? []),
            ['module_name' => '@minecraft/server', 'version' => '1.10.0'],
        ],
    ]));
}

/**
 * The entries of a world_*_packs.json of a world of the server.
 *
 * @return list<array{pack_id: string, version: list<int>}>
 */
function packsOfWorld(string $world, string $type): array
{
    return json_decode(File::get(test()->server."/worlds/$world/world_{$type}_packs.json"), true);
}

function runAddonOperation(ServerOperationTypes $type, string $target, ?array $payload = null): ServerOperation
{
    $operation = ServerOperation::factory()->create(['type' => $type, 'target' => $target, 'payload' => $payload]);

    app(BedrockOperationService::class)->run($operation);

    return $operation->fresh();
}

/**
 * Fakes the unpacking of uploads: each archive is unpacked as $archives says, by the name of its file.
 *
 * @param  array<string, Closure(string): void>  $archives
 */
function fakeAddonUnzip(array $archives): void
{
    Process::fake([
        "'unzip' '-q'*" => function (PendingProcess $process) use ($archives) {
            ($archives[basename($process->command[2])])($process->command[4]);

            return Process::result();
        },
        '*' => Process::result(),
    ]);
}

function uploadAddon(string $name): void
{
    File::ensureDirectoryExists(config('minecraft.imports_path'));
    File::put(config('minecraft.imports_path')."/$name", 'the zip');
}

beforeEach(function () {
    $this->base = storage_path('framework/testing/addons-'.Str::random(8));
    $this->server = "{$this->base}/bedrock-server";
    $this->addons = "{$this->base}/addons";

    File::ensureDirectoryExists("{$this->server}/worlds/GuadalCraft");
    File::ensureDirectoryExists("{$this->server}/worlds/Creative island");
    File::put("{$this->server}/server.properties", "server-name=GuadalCraft\nlevel-name=GuadalCraft\n");

    config([
        'minecraft.server_path' => $this->server,
        'minecraft.addons_path' => $this->addons,
        'minecraft.addons_trash_path' => "{$this->base}/addons-trash",
        'minecraft.imports_path' => "{$this->base}/imports",
        'minecraft.log_path' => "{$this->base}/bedrock.log",
        'minecraft.upgrade_wait' => 9,
        'minecraft.restart_warning' => 15,
    ]);

    Sleep::fake();
});

afterEach(function () {
    File::deleteDirectory($this->base);
});

it('adds the packs of a .mcaddon, the ones of its .mcpack files too, without stopping the server', function () {
    uploadAddon('01upload.mcaddon');
    fakeAddonUnzip([
        '01upload.mcaddon' => function (string $to) {
            File::ensureDirectoryExists($to);
            File::put("$to/Furniture.mcpack", 'the inner zip');
            writePack("$to/Furniture textures", TEXTURES, options: ['name' => 'pack.name']);
            File::ensureDirectoryExists("$to/Furniture textures/texts");
            File::put("$to/Furniture textures/texts/en_US.lang", "pack.name=§aFurniture §ltextures\t#\n");
            // A subpack has a manifest too, but it is part of its pack
            writePack("$to/Furniture textures/subpacks/low", LEAVES);
            symlink('/etc', "$to/Furniture textures/outside");
        },
        'Furniture.mcpack' => fn (string $to) => writePack($to, FURNITURE, 'behavior', ['scripts' => true, 'version' => '1.4.0']),
    ]);

    $operation = runAddonOperation(ServerOperationTypes::INSTALL_ADDON, '01upload.mcaddon');

    expect($operation->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(array_map(fn (array $pack) => [$pack['name'], $pack['type'], $pack['version'], $pack['scripts']], app(AddonLibraryService::class)->packs()))
        ->toBe([['Furniture textures', 'resource', [1, 0, 0], false], ['Pack '.FURNITURE, 'behavior', [1, 4, 0], true]])
        ->and(is_link("{$this->addons}/".TEXTURES.'/outside'))->toBeFalse()
        ->and(File::exists("{$this->base}/imports/01upload.mcaddon"))->toBeFalse()
        ->and(File::exists("{$this->server}.addon"))->toBeFalse();

    expectSystemctl('stop', 0);
});

it('tells in its log the folders that are not packs, the packs the new ones need that are missing, and a Minecraft newer than the server', function () {
    uploadAddon('01upload.mcaddon');
    fakeAddonUnzip([
        '01upload.mcaddon' => function (string $to) {
            writePack("$to/Furniture", FURNITURE, 'behavior', ['dependencies' => [TEXTURES, LEAVES], 'minEngineVersion' => [1, 21, 0]]);
            writePack("$to/Furniture textures", TEXTURES, options: ['minEngineVersion' => [1, 26, 0]]);
            File::ensureDirectoryExists("$to/Broken");
            File::put("$to/Broken/manifest.json", '{"header": ');
        },
    ]);

    $operation = runAddonOperation(ServerOperationTypes::INSTALL_ADDON, '01upload.mcaddon');
    $log = array_column($operation->log, 'message');

    // The demo server plays 1.21.120.4
    expect($operation->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and($log)->toContain('Skipping Broken: its manifest.json is not valid JSON (Syntax error)')
        ->and($log)->toContain('Warning: Pack '.FURNITURE.' needs packs that are not in the addons: '.LEAVES)
        ->and($log)->toContain('Warning: Pack '.TEXTURES.' needs Minecraft 1.26.0 or newer, and the server has 1.21.120.4')
        ->and(collect($log)->filter(fn (string $message) => str_starts_with($message, 'Warning'))->count())->toBe(2)
        ->and(array_column(app(AddonLibraryService::class)->packs(), 'uuid'))->toEqualCanonicalizing([FURNITURE, TEXTURES]);
});

it('does not add an upload without packs', function () {
    uploadAddon('01upload.mcpack');
    fakeAddonUnzip(['01upload.mcpack' => fn (string $to) => File::put("$to/readme.txt", 'not a pack')]);

    $operation = runAddonOperation(ServerOperationTypes::INSTALL_ADDON, '01upload.mcpack');

    expect($operation->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::exists("{$this->base}/imports/01upload.mcpack"))->toBeFalse()
        ->and(app(AddonLibraryService::class)->packs())->toBe([]);
});

it('makes a world the server does not play play the addons chosen, and the ones they need, without stopping the server', function () {
    writePack("{$this->addons}/".FURNITURE, FURNITURE, 'behavior', ['dependencies' => [TEXTURES]]);
    writePack("{$this->addons}/".TEXTURES, TEXTURES);
    writePack("{$this->addons}/".LEAVES, LEAVES);
    // A pack the world brought in its .mcworld
    File::put("{$this->server}/worlds/Creative island/world_resource_packs.json", json_encode([['pack_id' => FOREIGN, 'version' => [1, 0, 0]]]));
    Process::fake();

    expect(runAddonOperation(ServerOperationTypes::UPDATE_WORLD_ADDONS, 'Creative island', ['addons' => [FURNITURE]])->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(packsOfWorld('Creative island', 'behavior'))->toBe([['pack_id' => FURNITURE, 'version' => [1, 0, 0]]])
        ->and(packsOfWorld('Creative island', 'resource'))->toBe([['pack_id' => TEXTURES, 'version' => [1, 0, 0]], ['pack_id' => FOREIGN, 'version' => [1, 0, 0]]])
        ->and(File::exists("{$this->server}/worlds/Creative island/behavior_packs/".FURNITURE.'/manifest.json'))->toBeTrue()
        ->and(File::exists("{$this->server}/worlds/Creative island/resource_packs/".TEXTURES.'/manifest.json'))->toBeTrue()
        ->and(File::exists("{$this->server}/worlds/Creative island/resource_packs/".LEAVES))->toBeFalse()
        ->and(File::exists("{$this->server}/worlds/GuadalCraft/world_behavior_packs.json"))->toBeFalse();

    expect(runAddonOperation(ServerOperationTypes::UPDATE_WORLD_ADDONS, 'Creative island', ['addons' => []])->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(packsOfWorld('Creative island', 'behavior'))->toBe([])
        ->and(packsOfWorld('Creative island', 'resource'))->toBe([['pack_id' => FOREIGN, 'version' => [1, 0, 0]]])
        ->and(File::exists("{$this->server}/worlds/Creative island/behavior_packs/".FURNITURE))->toBeFalse();

    expectSystemctl('stop', 0);
});

it('restarts the server with the new addons of the world it plays, after warning the players', function () {
    writePack("{$this->addons}/".LEAVES, LEAVES);
    $server = fakeServer(['online' => true, 'startedAt' => now()->addMinute()->toIso8601String()]);
    Process::fake();

    $operation = runAddonOperation(ServerOperationTypes::UPDATE_WORLD_ADDONS, 'GuadalCraft', ['addons' => [LEAVES]]);

    expect($operation->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(packsOfWorld('GuadalCraft', 'resource'))->toBe([['pack_id' => LEAVES, 'version' => [1, 0, 0]]])
        ->and($server->said)->toHaveCount(1);

    expectSystemctl('stop', 1);
    expectSystemctl('start', 1);
});

it('puts the addons of the world back when the server does not start with the new ones', function () {
    writePack("{$this->addons}/".TEXTURES, TEXTURES);
    writePack("{$this->addons}/".LEAVES, LEAVES);
    app(AddonLibraryService::class)->play("{$this->server}/worlds/GuadalCraft", [app(AddonLibraryService::class)->pack(TEXTURES)]);
    fakeServer(['online' => false, 'startedAt' => null]);
    Process::fake();

    $operation = runAddonOperation(ServerOperationTypes::UPDATE_WORLD_ADDONS, 'GuadalCraft', ['addons' => [LEAVES]]);

    expect($operation->status)->toBe(UpgradeStatuses::FAILED)
        ->and(packsOfWorld('GuadalCraft', 'resource'))->toBe([['pack_id' => TEXTURES, 'version' => [1, 0, 0]]])
        ->and(File::exists("{$this->server}/worlds/GuadalCraft/resource_packs/".TEXTURES.'/manifest.json'))->toBeTrue()
        ->and(File::exists("{$this->server}/worlds/GuadalCraft/resource_packs/".LEAVES))->toBeFalse()
        ->and(File::exists("{$this->server}.addons"))->toBeFalse();

    expectSystemctl('start', 2);
});

it('gives the new version of an addon to the worlds that play it', function () {
    writePack("{$this->addons}/".LEAVES, LEAVES);
    app(AddonLibraryService::class)->play("{$this->server}/worlds/Creative island", [app(AddonLibraryService::class)->pack(LEAVES)]);
    uploadAddon('01upload.mcpack');
    fakeAddonUnzip(['01upload.mcpack' => fn (string $to) => writePack($to, LEAVES, options: ['version' => [2, 0, 1], 'name' => 'Soft leaves'])]);

    $operation = runAddonOperation(ServerOperationTypes::INSTALL_ADDON, '01upload.mcpack');

    expect($operation->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(packsOfWorld('Creative island', 'resource'))->toBe([['pack_id' => LEAVES, 'version' => [2, 0, 1]]])
        ->and(app(AddonLibraryService::class)->read("{$this->server}/worlds/Creative island/resource_packs/".LEAVES)['name'])->toBe('Soft leaves');

    expectSystemctl('stop', 0);
});

it('takes an addon out of the worlds to the trash, and back to the addons without any world', function () {
    $this->travelTo('2026-12-04 10:15:00');
    writePack("{$this->addons}/".LEAVES, LEAVES);
    app(AddonLibraryService::class)->play("{$this->server}/worlds/Creative island", [app(AddonLibraryService::class)->pack(LEAVES)]);
    Process::fake();

    expect(runAddonOperation(ServerOperationTypes::TRASH_ADDON, LEAVES)->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(packsOfWorld('Creative island', 'resource'))->toBe([])
        ->and(File::exists("{$this->server}/worlds/Creative island/resource_packs/".LEAVES))->toBeFalse()
        ->and(File::exists("{$this->addons}/".LEAVES))->toBeFalse()
        ->and(File::exists("{$this->base}/addons-trash/2026-12-04_101500 ".LEAVES.'/manifest.json'))->toBeTrue();

    expect(runAddonOperation(ServerOperationTypes::RESTORE_ADDON, '2026-12-04_101500 '.LEAVES)->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::exists("{$this->addons}/".LEAVES.'/manifest.json'))->toBeTrue()
        ->and(packsOfWorld('Creative island', 'resource'))->toBe([]);

    expectSystemctl('stop', 0);
});

it('lists the addons, with the worlds that play them, and the ones of the trash', function () {
    $this->travelTo('2026-12-04 10:15:00');
    config(['minecraft.trash_days' => 30]);
    writePack("{$this->addons}/".FURNITURE, FURNITURE, 'behavior', ['scripts' => true, 'dependencies' => [TEXTURES], 'name' => 'Furniture']);
    writePack("{$this->addons}/".LEAVES, LEAVES, options: ['name' => 'Soft leaves', 'minEngineVersion' => [1, 21, 0]]);
    writePack("{$this->base}/addons-trash/2026-12-01_090000 ".TEXTURES, TEXTURES, options: ['name' => 'Furniture textures']);
    app(AddonLibraryService::class)->play("{$this->server}/worlds/GuadalCraft", [app(AddonLibraryService::class)->pack(FURNITURE)]);
    $bedrock = new BedrockServerService('mine.zalospace.com', serverPath: $this->server);

    expect(array_map(fn (array $addon) => array_diff_key($addon, ['size' => 0, 'description' => '']), $bedrock->addons()))->toBe([
        // Its textures are in the trash
        ['uuid' => FURNITURE, 'name' => 'Furniture', 'type' => 'behavior', 'version' => '1.0.0', 'minEngineVersion' => null, 'scripts' => true, 'dependencies' => [TEXTURES], 'missing' => [TEXTURES], 'worlds' => ['GuadalCraft']],
        ['uuid' => LEAVES, 'name' => 'Soft leaves', 'type' => 'resource', 'version' => '1.0.0', 'minEngineVersion' => '1.21.0', 'scripts' => false, 'dependencies' => [], 'missing' => [], 'worlds' => []],
    ])
        ->and($bedrock->trashedAddons())->toHaveCount(1)
        ->and($bedrock->trashedAddons()[0])->toMatchArray(['uuid' => TEXTURES, 'name' => 'Furniture textures', 'entry' => '2026-12-01_090000 '.TEXTURES])
        ->and($bedrock->trashedAddons()[0]['purgedAt'])->toStartWith('2026-12-31');
});
