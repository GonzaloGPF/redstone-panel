<?php

use App\Enums\UpgradeStatuses;
use App\Models\ServerOperation;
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
        ->and(array_column($operation->log, 'message'))->toContain('Error: The backup has no world in it (no level.dat)');
    expectSystemctl('stop', 0);
});
