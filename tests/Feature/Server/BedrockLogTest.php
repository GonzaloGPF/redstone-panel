<?php

use App\Models\Player;
use App\Models\PlayerSession;
use App\Services\Minecraft\BedrockLogService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->path = storage_path('framework/testing/bedrock-'.Str::random(8).'.log');
    File::ensureDirectoryExists(dirname($this->path));
    config(['minecraft.log_path' => $this->path, 'minecraft.log_timezone' => 'Europe/Madrid', 'minecraft.driver' => 'bedrock']);
    $this->log = app(BedrockLogService::class);
});

afterEach(function () {
    File::delete($this->path);
});

/**
 * Appends lines to the log, as the server writes them.
 */
function writeLog(string $path, string ...$lines): void
{
    File::append($path, implode("\n", $lines)."\n");
}

it('keeps the players who connect and disconnect, and their sessions, in the time of the panel', function () {
    writeLog($this->path,
        '[2026-12-01 21:00:00:101 INFO] Starting Server',
        '[2026-12-01 21:00:00:102 INFO] Version: 1.26.52.3',
        '[2026-12-01 21:05:10:000 INFO] Player connected: Steve42, xuid: 2535400000000001',
        '[2026-12-01 21:06:00:000 INFO] Player Spawned: Steve42 xuid: 2535400000000001, pfid: abc',
        '[2026-12-01 22:35:10:000 INFO] Player disconnected: Steve42, xuid: 2535400000000001, pfid: abc',
    );

    expect($this->log->read())->toBe(5);

    $player = Player::query()->sole();
    $session = $player->sessions()->sole();

    expect($player->only('name', 'xuid'))->toBe(['name' => 'Steve42', 'xuid' => '2535400000000001'])
        ->and($session->connected_at->toDateTimeString())->toBe('2026-12-01 20:05:10') // 21:05 in Madrid
        ->and($session->disconnected_at->toDateTimeString())->toBe('2026-12-01 21:35:10')
        ->and($session->duration())->toBe(90 * 60)
        ->and($player->first_seen_at->toDateTimeString())->toBe('2026-12-01 20:05:10')
        ->and($player->last_seen_at->toDateTimeString())->toBe('2026-12-01 21:35:10')
        ->and($this->log->version())->toBe('1.26.52.3');
});

it('reads only the lines written since the last time', function () {
    writeLog($this->path, '[2026-12-01 21:05:10:000 INFO] Player connected: Steve42, xuid: 1');
    $this->log->read();

    writeLog($this->path, '[2026-12-01 21:10:00:000 INFO] Player connected: Alex, xuid: 2');

    expect($this->log->read())->toBe(1)
        ->and(Player::query()->count())->toBe(2)
        ->and(PlayerSession::query()->open()->count())->toBe(2)
        ->and($this->log->read())->toBe(0);
});

it('waits for a line that is still being written', function () {
    File::put($this->path, '[2026-12-01 21:05:10:000 INFO] Player connected: Ste');

    expect($this->log->read())->toBe(0);

    File::append($this->path, "ve42, xuid: 1\n");

    expect($this->log->read())->toBe(1)
        ->and(Player::query()->sole()->name)->toBe('Steve42');
});

it('reads a rotated log from the start', function () {
    writeLog($this->path,
        '[2026-12-01 21:05:10:000 INFO] Player connected: Steve42, xuid: 1',
        '[2026-12-01 21:06:10:000 INFO] Player disconnected: Steve42, xuid: 1',
    );
    $this->log->read();

    File::put($this->path, "[2026-12-02 10:00:00:000 INFO] Player connected: Alex, xuid: 2\n"); // Shorter: a new file

    expect($this->log->read())->toBe(1)
        ->and(Player::query()->pluck('name')->sort()->values()->all())->toBe(['Alex', 'Steve42']);
});

it('ends the sessions left open when the server starts again', function () {
    writeLog($this->path,
        '[2026-12-01 21:05:10:000 INFO] Player connected: Steve42, xuid: 1',
        '[2026-12-01 23:00:00:000 INFO] Starting Server',
    );

    $this->log->read();

    expect(PlayerSession::query()->open()->count())->toBe(0)
        ->and(PlayerSession::query()->sole()->disconnected_at->toDateTimeString())->toBe('2026-12-01 22:00:00');
});

it('knows a player by their xuid, with the gamertag they have now', function () {
    writeLog($this->path,
        '[2026-12-01 21:05:10:000 INFO] Player connected: OldName, xuid: 1',
        '[2026-12-01 21:06:10:000 INFO] Player disconnected: OldName, xuid: 1',
        '[2026-12-02 21:05:10:000 INFO] Player connected: NewName, xuid: 1',
    );

    $this->log->read();

    expect(Player::query()->sole()->name)->toBe('NewName')
        ->and(PlayerSession::query()->count())->toBe(2);
});

it('knows a player by their name when the server gives no xuid', function () {
    writeLog($this->path,
        '[2026-12-01 21:05:10:000 INFO] Player connected: Offline, xuid: ',
        '[2026-12-01 21:06:10:000 INFO] Player disconnected: Offline, xuid: ',
    );

    $this->log->read();

    expect(Player::query()->sole()->only('name', 'xuid'))->toBe(['name' => 'Offline', 'xuid' => null])
        ->and(PlayerSession::query()->open()->count())->toBe(0);
});

it('reads nothing when there is no log', function () {
    expect($this->log->read('/nowhere/bedrock.log'))->toBe(0);
});

it('is read every minute, only for the real server', function () {
    writeLog($this->path, '[2026-12-01 21:05:10:000 INFO] Player connected: Steve42, xuid: 1');

    config(['minecraft.driver' => 'fake']);
    $this->artisan('minecraft:read-log')->assertSuccessful();
    expect(Player::query()->count())->toBe(0);

    config(['minecraft.driver' => 'bedrock']);
    $this->artisan('minecraft:read-log')->expectsOutputToContain('Lines read: 1')->assertSuccessful();
    expect(Player::query()->count())->toBe(1);

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'minecraft:read-log'));

    expect($event?->expression)->toBe('* * * * *');
});

it('reads the start of the real server', function () {
    writeLog($this->path,
        'NO LOG FILE! - setting up server logging...',
        '[2026-12-01 14:47:12:694 INFO] Starting Server',
        '[2026-12-01 14:47:12:694 INFO] Version: 1.26.52.3',
        '[2026-12-01 14:47:12:694 INFO] Session ID: bfa164cc-cbc7-41a6-bb4a-f26023b2034b',
        '[2026-12-01 14:47:12:694 INFO] Build ID: 51798919',
        '[2026-12-01 14:47:12:705 INFO] Level Name: GuadalCraft',
        '[2026-12-01 14:47:12:719 INFO] Game mode: 0 Survival',
        '[2026-12-01 14:47:12:843 INFO]',
        '',
        '#####################################################',
        '#               LOADING VANILLA WORLD               #',
        '#####################################################',
        "[2026-12-01 14:47:17:008 INFO] Opening level 'worlds/GuadalCraft/db'",
        '[2026-12-01 14:47:24:983 INFO] IPv4 supported, port: 19132: Used for gameplay and LAN discovery',
        '[2026-12-01 14:47:25:341 INFO] Server started.',
        '[2026-12-01 14:47:25:341 ERROR] Players will not be able to connect to your game without NetherNet.',
    );

    $this->log->read();

    expect($this->log->version())->toBe('1.26.52.3')
        ->and(Player::query()->count())->toBe(0);
});

/**
 * Appends what the server writes by itself for some days, more than the end of the log read for its start.
 */
function writeDaysOfCompaction(string $path): void
{
    writeLog($path, ...array_fill(0, 1500, '[2026-12-05 10:00:00:000 INFO] Running AutoCompaction...'));
}

it('remembers the start of the server once it is no longer at the end of the log', function (bool $readEveryMinute) {
    writeLog($this->path,
        '[2026-12-01 14:47:12:694 INFO] Starting Server',
        '[2026-12-01 14:47:12:694 INFO] Version: 1.26.52.3',
        '[2026-12-01 14:47:25:341 INFO] Server started.',
    );
    $readEveryMinute ? $this->log->read() : $this->log->lastStart();

    writeDaysOfCompaction($this->path);

    expect($this->log->lastStart()['startedAt']?->toIso8601String())->toBe('2026-12-01T13:47:25+00:00');
})->with([
    'read every minute' => true,
    'seen in the status' => false,
]);

it('forgets the start remembered when the server starts again', function () {
    writeLog($this->path, '[2026-12-01 14:47:25:341 INFO] Server started.');
    $this->log->read();
    writeDaysOfCompaction($this->path);

    writeLog($this->path, '[2026-12-06 09:00:00:000 INFO] Starting Server');

    expect($this->log->lastStart()['startedAt'])->toBeNull();

    // While the start is at the end of the log, it is the one remembered; and once it is not, too
    writeLog($this->path, '[2026-12-06 09:00:10:000 INFO] Server started.');
    expect($this->log->lastStart()['startedAt']?->toIso8601String())->toBe('2026-12-06T08:00:10+00:00');

    writeDaysOfCompaction($this->path);
    expect($this->log->lastStart()['startedAt']?->toIso8601String())->toBe('2026-12-06T08:00:10+00:00');
});
