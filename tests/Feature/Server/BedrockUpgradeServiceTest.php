<?php

use App\Enums\UpgradeStatuses;
use App\Models\ServerUpgrade;
use App\Services\Minecraft\BedrockUpgradeService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/**
 * Fakes the commands of an upgrade. Unzipping the release writes a new installation, with its own default
 * settings, as the real zip does. The failing command, if any, fails.
 */
function fakeUpgradeCommands(?string $failing = null): void
{
    $fail = fn (string $pattern) => $failing === $pattern ? Process::result(errorOutput: 'it failed', exitCode: 1) : null;

    Process::fake([
        "'sudo' '-n' '/usr/bin/systemctl' 'stop'*" => fn () => $fail('stop') ?? Process::result(),
        "'sudo' '-n' '/usr/bin/systemctl' 'start'*" => fn () => $fail('start') ?? Process::result(),
        "'unzip' '-tq'*" => fn () => $fail('test') ?? Process::result(),
        "'unzip' '-Z1'*" => fn () => Process::result($failing === 'no server' ? "readme.txt\n" : "bedrock_server\nserver.properties\n"),
        "'unzip' '-q'*" => function (PendingProcess $process) use ($fail) {
            $target = $process->command[4];
            File::ensureDirectoryExists($target);
            File::put("$target/bedrock_server", 'new server');
            File::put("$target/server.properties", "# The name of the level\nlevel-name=Bedrock level\ntransport=nethernet\n");

            return $fail('unzip') ?? Process::result();
        },
    ]);
}

/**
 * Asserts that the given action of systemctl ran on the service of the server as many times as given.
 */
function expectSystemctl(string $action, int $times): void
{
    $matches = fn (PendingProcess $process) => $process->command === ['sudo', '-n', '/usr/bin/systemctl', $action, 'bedrock'];

    $times ? Process::assertRanTimes($matches, $times) : Process::assertDidntRun($matches);
}

beforeEach(function () {
    $this->base = storage_path('framework/testing/upgrade-'.Str::random(8));
    $this->server = "{$this->base}/bedrock-server";

    File::ensureDirectoryExists("{$this->server}/worlds/GuadalCraft/db");
    File::put("{$this->server}/bedrock_server", 'old server');
    File::put("{$this->server}/server.properties", "level-name=GuadalCraft\nmax-players=10\n");
    File::put("{$this->server}/allowlist.json", '[{"name":"Zalo"}]');
    File::put("{$this->server}/worlds/GuadalCraft/level.dat", 'our world');
    File::ensureDirectoryExists("{$this->base}/bedrock-server.bak");
    File::put("{$this->base}/bedrock-server.bak/bedrock_server", 'older server');

    config(['minecraft.server_path' => $this->server, 'minecraft.service' => 'bedrock', 'minecraft.upgrade_wait' => 9]);

    Http::fake(['www.minecraft.net/*' => Http::response('the zip of the release')]);
    Sleep::fake();

    $this->upgrade = ServerUpgrade::factory()->create(['from_version' => '1.26.52', 'to_version' => '1.26.66.1']);
});

afterEach(function () {
    File::deleteDirectory($this->base);
});

it('upgrades the server keeping the worlds, the settings and the allowlist, and the previous one as a backup', function () {
    fakeUpgradeCommands();
    fakeServer(['online' => true, 'version' => '1.26.66.1', 'startedAt' => now()->addMinute()->toIso8601String()]);

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::SUCCEEDED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('new server')
        ->and(File::get("{$this->server}/server.properties"))->toBe("# The name of the level\nlevel-name=GuadalCraft\ntransport=nethernet\nmax-players=10\n")
        ->and(File::get("{$this->server}/allowlist.json"))->toBe('[{"name":"Zalo"}]')
        ->and(File::get("{$this->server}/worlds/GuadalCraft/level.dat"))->toBe('our world')
        ->and(File::get("{$this->base}/bedrock-server.bak/bedrock_server"))->toBe('old server')
        ->and(File::exists(storage_path('app/private/upgrades/bedrock-server-1.26.66.1.zip')))->toBeFalse();

    expectSystemctl('stop', 1);
    expectSystemctl('start', 1);

    Http::assertSent(fn ($request) => $request->url() === 'https://www.minecraft.net/bedrockdedicatedserver/bin-linux/bedrock-server-1.26.66.1.zip'
        && str_contains($request->header('User-Agent')[0], 'Mozilla'));
});

it('writes every step in the log, and when it started and finished', function () {
    fakeUpgradeCommands();
    fakeServer(['online' => true, 'version' => '1.26.66.1', 'startedAt' => now()->addMinute()->toIso8601String()]);

    app(BedrockUpgradeService::class)->run($this->upgrade);

    $upgrade = $this->upgrade->fresh();

    expect(array_column($upgrade->log, 'message'))->toBe([
        'Downloading 1.26.66.1',
        'Checking the download',
        'Stopping the server',
        'Keeping the current installation in bedrock-server.bak',
        'Unzipping the new version',
        'Keeping the settings of server.properties, with the new ones of this version: transport',
        'Keeping allowlist.json',
        'Keeping the worlds',
        'Starting the server',
        'Waiting for the server to start',
        'The server has started, with the version 1.26.66.1',
        'Upgrade finished',
    ])
        ->and($upgrade->started_at)->not->toBeNull()
        ->and($upgrade->finished_at)->not->toBeNull();
});

it('does not touch the server when the download is not a sound release', function (string $failing) {
    fakeUpgradeCommands($failing);
    fakeServer();

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('old server');

    expectSystemctl('stop', 0);
    expectSystemctl('start', 0);
})->with(['a broken zip' => 'test', 'a zip without server' => 'no server']);

it('only downloads releases from minecraft.net', function () {
    fakeUpgradeCommands();
    $this->upgrade->update(['download_url' => 'https://evil.test/bedrock-server-1.26.66.1.zip']);

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(last($this->upgrade->fresh()->log)['message'])->toContain('not from minecraft.net');

    Http::assertNothingSent();
    Process::assertNothingRan();
});

it('leaves everything as it was when the server cannot be stopped', function () {
    fakeUpgradeCommands('stop');

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('old server')
        ->and(File::get("{$this->base}/bedrock-server.bak/bedrock_server"))->toBe('older server');

    expectSystemctl('start', 0);
});

it('puts the previous installation back and starts it when the new one does not answer', function () {
    fakeUpgradeCommands();
    fakeServer(['online' => false]);

    app(BedrockUpgradeService::class)->run($this->upgrade);

    $upgrade = $this->upgrade->fresh();

    expect($upgrade->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('old server')
        ->and(File::get("{$this->server}/worlds/GuadalCraft/level.dat"))->toBe('our world')
        ->and(array_column($upgrade->log, 'message'))->toContain('Error: The server did not start after the upgrade', 'Putting the previous installation back', 'Starting the server again');

    expectSystemctl('start', 2); // The new installation, and the previous one again

    Sleep::assertSleptTimes(3); // 9 seconds, asked every 3
});

it('puts the previous installation back when the new one cannot be unzipped', function () {
    fakeUpgradeCommands('unzip');
    fakeServer();

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('old server')
        ->and(File::get("{$this->server}/allowlist.json"))->toBe('[{"name":"Zalo"}]');

    expectSystemctl('start', 1);
});

it('does not take a start of before the upgrade for the new one', function () {
    fakeUpgradeCommands();
    fakeServer(['online' => true, 'startedAt' => now()->subHour()->toIso8601String()]);

    app(BedrockUpgradeService::class)->run($this->upgrade);

    expect($this->upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(File::get("{$this->server}/bedrock_server"))->toBe('old server');
});
