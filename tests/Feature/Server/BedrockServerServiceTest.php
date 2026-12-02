<?php

use App\Models\PlayerSession;
use App\Services\Minecraft\BedrockServerService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * systemd says the service is active, or not (is-active exits with 3 then).
 */
function fakeService(bool $active): void
{
    Process::fake(["'/usr/bin/systemctl' 'is-active' '--quiet' 'bedrock'" => Process::result(exitCode: $active ? 0 : 3)]);
}

beforeEach(function () {
    $this->path = storage_path('framework/testing/bedrock-'.Str::random(8));
    File::ensureDirectoryExists($this->path);
    File::put("{$this->path}/server.properties", "server-name=GuadalCraft\ngamemode=survival\nmax-players=10\nlevel-name=GuadalCraft\n");

    $this->log = "{$this->path}/bedrock.log";
    config(['minecraft.log_path' => $this->log, 'minecraft.log_timezone' => 'Europe/Madrid']);

    $this->bedrock = new BedrockServerService('mine.zalospace.com', 19132, serverPath: $this->path);
});

afterEach(function () {
    File::deleteDirectory($this->path);
});

it('is online when the service runs and its log says it has started', function () {
    fakeService(active: true);
    File::put($this->log, implode("\n", [
        '[2026-12-01 14:47:12:694 INFO] Starting Server',
        '[2026-12-01 14:47:12:694 INFO] Version: 1.26.52.3',
        '[2026-12-01 14:47:25:341 INFO] Server started.',
        '[2026-12-01 14:50:00:000 INFO] Starting Server', // It was restarted
        '[2026-12-01 14:52:09:243 INFO] Version: 1.26.66.1',
        '[2026-12-01 14:52:11:359 INFO] Server started.',
    ])."\n");
    PlayerSession::factory()->open()->create();

    expect($this->bedrock->status())->toMatchArray([
        'online' => true,
        'edition' => 'bedrock',
        'address' => 'mine.zalospace.com:19132',
        'motd' => 'GuadalCraft',
        'version' => '1.26.66.1',
        'players' => 1,
        'maxPlayers' => 10,
        'world' => 'GuadalCraft',
        'gameMode' => 'survival',
        'startedAt' => '2026-12-01T13:52:11+00:00', // 14:52 in Madrid
    ]);
});

it('is offline while it is starting', function () {
    fakeService(active: true);
    File::put($this->log, implode("\n", [
        '[2026-12-01 14:47:25:341 INFO] Server started.',
        '[2026-12-01 14:52:00:000 INFO] Starting Server',
        '[2026-12-01 14:52:00:000 INFO] Version: 1.26.66.1',
    ])."\n");

    expect($this->bedrock->status())->toMatchArray(['online' => false, 'startedAt' => null, 'players' => null, 'version' => '1.26.66.1']);
});

it('is offline when the service does not run, whatever its log says', function () {
    fakeService(active: false);
    File::put($this->log, "[2026-12-01 14:47:12:694 INFO] Starting Server\n[2026-12-01 14:47:25:341 INFO] Server started.\n");

    expect($this->bedrock->status())->toMatchArray(['online' => false, 'startedAt' => null]);
});

it('is offline when there is no log to tell it', function () {
    fakeService(active: true);

    expect($this->bedrock->status())->toMatchArray(['online' => false, 'version' => null])
        ->and($this->bedrock->status()['motd'])->toBe('GuadalCraft');
});

it('writes a message to the players in the console of the server, in a single line', function () {
    $console = "{$this->path}/bedrock.stdin";
    posix_mkfifo($console, 0600);
    $reader = fopen($console, 'r+'); // As systemd, which keeps the FIFO open for the server
    stream_set_blocking($reader, false);
    $bedrock = new BedrockServerService('mine.zalospace.com', serverPath: $this->path, consolePath: $console);

    $bedrock->say("The server stops in 5 minutes\nop Intruder");

    expect(fread($reader, 1024))->toBe("say The server stops in 5 minutes op Intruder\n");

    fclose($reader);
});

it('cannot write to the players when the server has no console', function () {
    File::put("{$this->path}/bedrock.stdin", ''); // Not a FIFO
    $bedrock = new BedrockServerService('mine.zalospace.com', serverPath: $this->path, consolePath: "{$this->path}/bedrock.stdin");

    expect(fn () => $bedrock->say('Hello'))->toThrow(RuntimeException::class, 'The console of the server is not there');
});
