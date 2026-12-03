<?php

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
use App\Models\User;
use App\Services\Minecraft\BedrockOperationService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/**
 * Fakes the commands of an operation: unpacking a backup writes the world it has, with the whole path, as the
 * backups of minecraft_backup.sh have it. Starting the server fails when asked to.
 */
function fakeOperationCommands(bool $startFails = false): void
{
    Process::fake([
        "'sudo' '-n' '/usr/bin/systemctl' 'stop'*" => Process::result(),
        "'sudo' '-n' '/usr/bin/systemctl' 'start'*" => $startFails ? Process::result(errorOutput: 'it failed', exitCode: 1) : Process::result(),
        "'tar' '-xzf'*" => function (PendingProcess $process) {
            $world = "{$process->command[4]}/home/minecraft/bedrock-server/worlds/GuadalCraft";
            File::ensureDirectoryExists("$world/db");
            File::put("$world/level.dat", 'the world of the backup');

            return Process::result();
        },
    ]);
}

/**
 * Fakes the compression of a backup: the archive has what the folder to compress had then, file by file.
 */
function fakeCompression(): void
{
    test()->compressed = null;

    Process::fake([
        "'tar' '-czf'*" => function (PendingProcess $process) {
            [, , $archive, , $source, $folder] = $process->command;
            test()->compressed = collect(File::allFiles("$source/$folder"))
                ->mapWithKeys(fn ($file) => [$file->getRelativePathname() => $file->getContents()])
                ->sortKeys()
                ->all();
            File::put($archive, 'the archive of '.$folder);

            return Process::result();
        },
    ]);
}

/**
 * The console of the server answers save query in its log, as Bedrock does: the first time the save is not ready
 * yet, and then it lists the files to copy, with their length.
 */
function fakeConsole(string $files): object
{
    $server = fakeServer(['online' => true]);
    $queries = 0;

    $server->console = function (string $command) use (&$queries, $files) {
        if ($command === 'save query') {
            File::append(config('minecraft.log_path'), ++$queries === 1
                ? "[2026-12-02 04:00:00:001 INFO] A previous save has not been completed.\n"
                : "[2026-12-02 04:00:01:001 INFO] Data saved. Files are now ready to be copied.\n$files\n");
        }
    };

    return $server;
}

function serverProperties(): string
{
    return File::get(test()->server.'/server.properties');
}

beforeEach(function () {
    $this->base = storage_path('framework/testing/operation-'.Str::random(8));
    $this->server = "{$this->base}/bedrock-server";
    $this->backups = "{$this->base}/backups";

    File::ensureDirectoryExists("{$this->server}/worlds/GuadalCraft");
    File::ensureDirectoryExists("{$this->server}/worlds/Creative island");
    File::put("{$this->server}/server.properties", "server-name=GuadalCraft\nlevel-name=GuadalCraft\nmax-players=10\n");
    File::put("{$this->server}/worlds/GuadalCraft/level.dat", 'our world');
    File::ensureDirectoryExists($this->backups);
    File::put("{$this->backups}/guadalcraft-backup-Dec-01-26.tar.gz", 'the archive');

    config([
        'minecraft.server_path' => $this->server,
        'minecraft.backups_path' => $this->backups,
        'minecraft.service' => 'bedrock',
        'minecraft.upgrade_wait' => 9,
        'minecraft.log_path' => "{$this->base}/bedrock.log",
        'minecraft.backups_kept' => 3,
    ]);

    Sleep::fake();
});

afterEach(function () {
    File::deleteDirectory($this->base);
});

it('switches the world the server plays', function () {
    fakeOperationCommands();
    fakeServer(['online' => true, 'startedAt' => now()->addMinute()->toIso8601String()]);
    $operation = ServerOperation::factory()->create(['target' => 'Creative island']);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(serverProperties())->toBe("server-name=GuadalCraft\nlevel-name=Creative island\nmax-players=10\n");

    expectSystemctl('stop', 1);
    expectSystemctl('start', 1);
});

it('goes back to the previous world when the server does not start with the new one', function () {
    fakeOperationCommands();
    fakeServer(['online' => false, 'startedAt' => null]);
    $operation = ServerOperation::factory()->create(['target' => 'Creative island']);

    app(BedrockOperationService::class)->run($operation);

    $operation->refresh();

    expect($operation->status)->toBe(UpgradeStatuses::FAILED)
        ->and(serverProperties())->toContain("level-name=GuadalCraft\n")
        ->and(array_column($operation->log, 'message'))->toContain('Error: The server did not start', 'Putting everything back as it was', 'Starting the server again');

    expectSystemctl('stop', 2);
    expectSystemctl('start', 2);
});

it('does not stop the server for a world that is not there', function () {
    fakeOperationCommands();
    $operation = ServerOperation::factory()->create(['target' => '../../etc']);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED);
    expectSystemctl('stop', 0);
});

it('restores the world of a backup, keeping the one it replaces', function () {
    fakeOperationCommands();
    fakeServer(['online' => true, 'startedAt' => now()->addMinute()->toIso8601String()]);
    File::put("{$this->server}/server.properties", "level-name=Creative island\n");
    $operation = ServerOperation::factory()->restore()->create();

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::get("{$this->server}/worlds/GuadalCraft/level.dat"))->toBe('the world of the backup')
        ->and(File::get("{$this->base}/bedrock-server.world.bak/level.dat"))->toBe('our world')
        ->and(serverProperties())->toBe("level-name=GuadalCraft\n")
        ->and(File::exists("{$this->base}/bedrock-server.restore"))->toBeFalse();

    Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'tar'
        && $process->command[2] === "{$this->backups}/guadalcraft-backup-Dec-01-26.tar.gz");
});

it('puts the world back when the server does not start with the one of the backup', function () {
    fakeOperationCommands(startFails: true);
    $operation = ServerOperation::factory()->restore()->create();

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/worlds/GuadalCraft/level.dat"))->toBe('our world')
        ->and(File::exists("{$this->base}/bedrock-server.world.bak"))->toBeFalse()
        ->and(serverProperties())->toContain("level-name=GuadalCraft\n");
});

it('does not stop the server for a backup without a world', function () {
    Process::fake(["'tar' '-xzf'*" => Process::result(), '*' => Process::result()]);
    $operation = ServerOperation::factory()->restore()->create();

    app(BedrockOperationService::class)->run($operation);

    $operation->refresh();

    expect($operation->status)->toBe(UpgradeStatuses::FAILED)
        ->and(array_column($operation->log, 'message'))->toContain('Error: There is no world in it (no level.dat)');
    expectSystemctl('stop', 0);
});

it('backs up the world the server plays, holding its saves and cutting each file to the length the server says', function () {
    File::ensureDirectoryExists("{$this->server}/worlds/GuadalCraft/db");
    File::put("{$this->server}/worlds/GuadalCraft/db/000005.ldb", 'saved, and written after');
    File::put("{$this->server}/worlds/GuadalCraft/db/000009.ldb", 'a file the save does not have');
    File::put("{$this->base}/bedrock.log", "[2026-12-02 03:00:00:000 INFO] Server started.\n");
    fakeCompression();
    $server = fakeConsole('GuadalCraft/db/000005.ldb:5, GuadalCraft/level.dat:9');
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::BACKUP, 'target' => 'GuadalCraft']);

    app(BedrockOperationService::class)->run($operation);

    $name = 'guadalcraft-backup-'.now()->format('M-d-y').'.tar.gz';

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and($server->commands)->toBe(['save hold', 'save query', 'save query', 'save resume'])
        ->and($this->compressed)->toBe(['db/000005.ldb' => 'saved', 'level.dat' => 'our world'])
        ->and(File::get("{$this->backups}/$name"))->toBe('the archive of GuadalCraft')
        ->and(File::exists("{$this->base}/bedrock-server.backup"))->toBeFalse();

    expectSystemctl('stop', 0);
});

it('keeps the last backups of the world, and the ones of the other worlds', function () {
    fakeCompression();
    fakeServer(['online' => false]);
    foreach (['Nov-28-26' => 4, 'Nov-29-26' => 3, 'Nov-30-26' => 2] as $date => $days) {
        File::put("{$this->backups}/guadalcraft-backup-$date.tar.gz", 'old');
        touch("{$this->backups}/guadalcraft-backup-$date.tar.gz", now()->subDays($days)->getTimestamp());
    }
    File::put("{$this->backups}/cuboverso-backup-Jan-14-26.tar.gz", 'another world');
    touch("{$this->backups}/cuboverso-backup-Jan-14-26.tar.gz", now()->subYear()->getTimestamp());
    touch("{$this->backups}/guadalcraft-backup-Dec-01-26.tar.gz", now()->subDay()->getTimestamp());
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::BACKUP, 'target' => 'GuadalCraft']);

    app(BedrockOperationService::class)->run($operation);

    expect(collect(File::files($this->backups))->map->getFilename()->all())->toEqualCanonicalizing([
        'cuboverso-backup-Jan-14-26.tar.gz',
        'guadalcraft-backup-'.now()->format('M-d-y').'.tar.gz',
        'guadalcraft-backup-Dec-01-26.tar.gz',
        'guadalcraft-backup-Nov-30-26.tar.gz',
    ])
        ->and($this->compressed)->toBe(['level.dat' => 'our world']); // The server was stopped: the world as it is
});

it('backs up the world as it is when the server has no console', function () {
    fakeCompression();
    $server = fakeServer(['online' => true]);
    $server->console = fn () => throw new RuntimeException('The console of the server is not there');
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::BACKUP, 'target' => 'GuadalCraft']);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and($this->compressed)->toBe(['level.dat' => 'our world']);
});

it('lets the server save again when the save never gets ready, without a backup', function () {
    File::put("{$this->base}/bedrock.log", '');
    fakeCompression();
    $server = fakeServer(['online' => true]);
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::BACKUP, 'target' => 'GuadalCraft']);
    $before = File::files($this->backups);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(last($server->commands))->toBe('save resume')
        ->and(File::files($this->backups))->toHaveCount(count($before))
        ->and($this->compressed)->toBeNull();
});

it('writes the new settings, keeping the rest of server.properties, after warning the players in the language of the admin', function () {
    fakeOperationCommands();
    $server = fakeServer(['online' => true, 'startedAt' => now()->addMinute()->toIso8601String()]);
    config(['minecraft.restart_warning' => 15]);
    File::put("{$this->server}/server.properties", "# The name\nserver-name=GuadalCraft\nlevel-name=GuadalCraft\ndifficulty=easy\n");
    $operation = ServerOperation::factory()->create([
        'type' => ServerOperationTypes::UPDATE_SETTINGS,
        'target' => 'server.properties',
        'payload' => ['difficulty' => 'hard', 'tick-distance' => '6'],
        'created_by' => User::factory()->create(['language' => 'es'])->id,
    ]);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(serverProperties())->toBe("# The name\nserver-name=GuadalCraft\nlevel-name=GuadalCraft\ndifficulty=hard\ntick-distance=6\n")
        ->and($server->said)->toBe(['El servidor se reiniciará en 15 segundos para aplicar cambios.']);

    Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 15);
    expectSystemctl('stop', 1);
    expectSystemctl('start', 1);
});

it('puts server.properties back when the server does not start with the new settings', function () {
    fakeOperationCommands();
    $server = fakeServer(['online' => false, 'startedAt' => null]);
    $operation = ServerOperation::factory()->create([
        'type' => ServerOperationTypes::UPDATE_SETTINGS,
        'target' => 'server.properties',
        'payload' => ['max-players' => '30'],
    ]);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(serverProperties())->toBe("server-name=GuadalCraft\nlevel-name=GuadalCraft\nmax-players=10\n")
        // An offline server has nobody to warn
        ->and($server->said)->toBe([]);
});

it('creates a world: the server generates it when it starts with its name and seed, after warning the players', function () {
    fakeOperationCommands();
    $server = fakeServer(['online' => true, 'startedAt' => now()->addMinute()->toIso8601String()]);
    config(['minecraft.restart_warning' => 15]);
    File::append("{$this->server}/server.properties", "level-seed=111\n");
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::CREATE_WORLD, 'target' => 'Desert run', 'payload' => ['seed' => '']]);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        // The seed of the last world is not repeated
        ->and(serverProperties())->toBe("server-name=GuadalCraft\nlevel-name=Desert run\nmax-players=10\nlevel-seed=\n")
        ->and($server->said)->toHaveCount(1);

    expectSystemctl('stop', 1);
    expectSystemctl('start', 1);
});

it('puts everything back when the server does not start with the new world, deleting what it generated', function () {
    fakeServer(['online' => false, 'startedAt' => null]);
    Process::fake([
        // The first start generates the new world; the one after putting everything back plays the previous one
        "'sudo' '-n' '/usr/bin/systemctl' 'start'*" => function () {
            static $starts = 0;

            if (++$starts === 1) {
                File::ensureDirectoryExists(test()->server.'/worlds/Desert run/db');
            }

            return Process::result();
        },
        '*' => Process::result(),
    ]);
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::CREATE_WORLD, 'target' => 'Desert run', 'payload' => ['seed' => '42']]);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(serverProperties())->toBe("server-name=GuadalCraft\nlevel-name=GuadalCraft\nmax-players=10\n")
        ->and(File::exists("{$this->server}/worlds/Desert run"))->toBeFalse();
});

it('does not create a world over another one', function () {
    fakeOperationCommands();
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::CREATE_WORLD, 'target' => 'Creative island', 'payload' => ['seed' => '']]);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED);
    expectSystemctl('stop', 0);
});

/**
 * Fakes the unpacking of a .mcworld: a world named $levelName inside a folder, with a link that points outside.
 */
function fakeUnzip(string $levelName): void
{
    Process::fake([
        "'unzip' '-q'*" => function (PendingProcess $process) use ($levelName) {
            $world = "{$process->command[4]}/exported";
            File::ensureDirectoryExists("$world/db");
            File::put("$world/level.dat", 'the imported world');
            File::put("$world/levelname.txt", $levelName);
            symlink('/etc', "$world/db/outside");

            return Process::result();
        },
    ]);
}

it('imports the world of a .mcworld, named after it, without stopping the server', function (string $levelName, string $folder) {
    $imports = "{$this->base}/imports";
    config(['minecraft.imports_path' => $imports]);
    File::ensureDirectoryExists($imports);
    File::put("$imports/01upload.mcworld", 'the zip');
    fakeUnzip($levelName);
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::IMPORT_WORLD, 'target' => '01upload.mcworld']);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::get("{$this->server}/worlds/$folder/level.dat"))->toBe('the imported world')
        ->and(is_link("{$this->server}/worlds/$folder/db/outside"))->toBeFalse()
        ->and(File::exists("$imports/01upload.mcworld"))->toBeFalse()
        ->and(File::exists("{$this->base}/bedrock-server.import"))->toBeFalse()
        ->and(serverProperties())->toContain('level-name=GuadalCraft');

    expectSystemctl('stop', 0);
})->with([
    'a new name' => ['Sky / blocks', 'Sky blocks'],
    'the name of another world' => ['Creative island', 'Creative island (2)'],
]);

it('moves a world the server does not play to the trash, and takes it out again', function () {
    $this->travelTo('2026-12-03 10:15:00');
    config(['minecraft.trash_path' => "{$this->base}/trash"]);
    File::put("{$this->server}/worlds/Creative island/level.dat", 'the island');
    $trash = ServerOperation::factory()->create(['type' => ServerOperationTypes::TRASH_WORLD, 'target' => 'Creative island']);

    app(BedrockOperationService::class)->run($trash);

    expect($trash->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::exists("{$this->server}/worlds/Creative island"))->toBeFalse()
        ->and(File::get("{$this->base}/trash/2026-12-03_101500 Creative island/level.dat"))->toBe('the island');

    // Another world took its folder meanwhile
    File::ensureDirectoryExists("{$this->server}/worlds/Creative island");
    $restore = ServerOperation::factory()->create(['type' => ServerOperationTypes::RESTORE_WORLD, 'target' => '2026-12-03_101500 Creative island']);

    app(BedrockOperationService::class)->run($restore);

    expect($restore->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::get("{$this->server}/worlds/Creative island (2)/level.dat"))->toBe('the island')
        ->and(File::isDirectory("{$this->base}/trash/2026-12-03_101500 Creative island"))->toBeFalse();

    expectSystemctl('stop', 0);
});

it('does not move the world the server plays to the trash', function () {
    config(['minecraft.trash_path' => "{$this->base}/trash"]);
    $operation = ServerOperation::factory()->create(['type' => ServerOperationTypes::TRASH_WORLD, 'target' => 'GuadalCraft']);

    app(BedrockOperationService::class)->run($operation);

    expect($operation->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/worlds/GuadalCraft/level.dat"))->toBe('our world');
});
