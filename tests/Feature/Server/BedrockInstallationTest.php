<?php

use App\Services\Minecraft\BedrockServerService;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->path = storage_path('framework/testing/bedrock-'.Str::random(8));
    File::ensureDirectoryExists("{$this->path}/worlds/GuadalCraft/db");
    File::ensureDirectoryExists("{$this->path}/worlds/Old world");
    File::put("{$this->path}/worlds/GuadalCraft/levelname.txt", "GuadalCraft\n");
    File::put("{$this->path}/worlds/GuadalCraft/db/000001.ldb", str_repeat('x', 1500));
    File::put("{$this->path}/worlds/GuadalCraft/level.dat", str_repeat('x', 500));
    File::put("{$this->path}/worlds/Old world/level.dat", str_repeat('x', 100));
    File::put("{$this->path}/server.properties", <<<'PROPERTIES'
        # The name of the server
        server-name=GuadalCraft
        gamemode=survival
        difficulty=hard
        max-players=10
        allow-cheats=false
        view-distance=32
        force-gamemode=true
        tick-distance=6
        player-idle-timeout=30
        default-player-permission-level=member
        texturepack-required=false
        allow-list=true
        level-name=GuadalCraft
        level-seed=1234567890
        # A comment = with an equal sign
        PROPERTIES);

    $this->bedrock = new BedrockServerService('127.0.0.1', serverPath: $this->path);
});

afterEach(function () {
    File::deleteDirectory($this->path);
});

it('lists the worlds, the current one first, with their size', function () {
    $worlds = $this->bedrock->worlds();

    expect($worlds)->toHaveCount(2)
        ->and($worlds[0])->toMatchArray(['name' => 'GuadalCraft', 'folder' => 'GuadalCraft', 'current' => true, 'size' => 2012]) // levelname.txt, db/ and level.dat
        ->and($worlds[1])->toMatchArray(['name' => 'Old world', 'folder' => 'Old world', 'current' => false, 'size' => 100])
        ->and($worlds[0]['modifiedAt'])->not->toBeNull();
});

it('gives only the settings of the game anybody can know', function () {
    expect($this->bedrock->settings())->toBe([
        'levelName' => 'GuadalCraft',
        'gameMode' => 'survival',
        'difficulty' => 'hard',
        'maxPlayers' => 10,
        'allowCheats' => false,
        'viewDistance' => 32,
        'serverName' => 'GuadalCraft',
        'forceGameMode' => true,
        'tickDistance' => 6,
        'playerIdleTimeout' => 30,
        'defaultPlayerPermissionLevel' => 'member',
        'texturepackRequired' => false,
        'allowList' => true,
    ]);
});

it('has no worlds nor settings when the server is not installed there', function () {
    $missing = new BedrockServerService('127.0.0.1', serverPath: '/nowhere/bedrock-server');

    expect($missing->worlds())->toBe([])
        ->and($missing->settings())->each->toBeNull();
});

it('lists the backups, the newest first, with their world', function () {
    $backups = "{$this->path}/backups";
    File::ensureDirectoryExists($backups);
    File::put("$backups/guadalcraft-backup-Nov-29-26.tar.gz", str_repeat('x', 300));
    File::put("$backups/guadalcraft-backup-Nov-30-26.tar.gz", str_repeat('x', 400));
    File::put("$backups/cuboverso-backup-Jan-14-26.tar.gz", str_repeat('x', 200));
    File::put("$backups/.guadalcraft-backup-Dec-01-26.tar.gz.partial", 'on the way');
    File::put("$backups/minecraft_backup.sh", '#!/bin/bash');
    touch("$backups/guadalcraft-backup-Nov-29-26.tar.gz", strtotime('2026-11-29 04:00:00'));
    touch("$backups/guadalcraft-backup-Nov-30-26.tar.gz", strtotime('2026-11-30 04:00:00'));
    touch("$backups/cuboverso-backup-Jan-14-26.tar.gz", strtotime('2026-01-14 04:00:00'));

    $listed = (new BedrockServerService('127.0.0.1', serverPath: $this->path, backupsPath: $backups))->backups();

    expect(array_column($listed, 'name'))->toBe(['guadalcraft-backup-Nov-30-26.tar.gz', 'guadalcraft-backup-Nov-29-26.tar.gz', 'cuboverso-backup-Jan-14-26.tar.gz'])
        ->and(array_column($listed, 'world'))->toBe(['GuadalCraft', 'GuadalCraft', 'cuboverso']) // The folder of the world, when it is here
        ->and(array_column($listed, 'size'))->toBe([400, 300, 200]);
});
