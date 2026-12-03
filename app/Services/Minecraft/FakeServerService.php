<?php

namespace App\Services\Minecraft;

use App\Interfaces\MinecraftServerInterface;
use App\Models\PlayerSession;

/**
 * A server that is always online, with a believable status, and that touches nothing: for the tests, the local
 * development without the VPS, and a public demo of the panel.
 *
 * @phpstan-import-type ServerStatus from MinecraftServerInterface
 * @phpstan-import-type World from MinecraftServerInterface
 * @phpstan-import-type GameSettings from MinecraftServerInterface
 * @phpstan-import-type Backup from MinecraftServerInterface
 * @phpstan-import-type TrashedWorld from MinecraftServerInterface
 */
class FakeServerService implements MinecraftServerInterface
{
    public function __construct(
        private readonly string $host = 'demo.redstone-panel.test',
        private readonly int $port = 19132,
    ) {}

    /**
     * @return ServerStatus
     */
    public function status(): array
    {
        return [
            'online' => true,
            'edition' => 'bedrock', // The demo plays the same server
            'address' => "{$this->host}:{$this->port}",
            'motd' => 'RedstonePanel demo',
            'version' => '1.21.120.4',
            'players' => PlayerSession::query()->open()->distinct()->count('player_id'), // As the real one, from the sessions
            'maxPlayers' => 10,
            'world' => 'Bedrock level',
            'gameMode' => 'survival',
            'startedAt' => now()->subHours(3)->toIso8601String(),
            'checkedAt' => now()->toIso8601String(),
        ];
    }

    /**
     * @return list<World>
     */
    public function worlds(): array
    {
        return [
            ['name' => 'Bedrock level', 'folder' => 'Bedrock level', 'current' => true, 'size' => 48_234_496, 'modifiedAt' => now()->subMinutes(3)->toIso8601String()],
            ['name' => 'Creative island', 'folder' => 'Creative island', 'current' => false, 'size' => 12_582_912, 'modifiedAt' => now()->subWeeks(2)->toIso8601String()],
        ];
    }

    /**
     * @return list<TrashedWorld>
     */
    public function trashedWorlds(): array
    {
        $trashedAt = now()->subDays(5)->startOfMinute();

        return [
            ['name' => 'Old island', 'entry' => $trashedAt->format('Y-m-d_His').' Old island', 'folder' => 'Old island', 'size' => 8_388_608, 'trashedAt' => $trashedAt->toIso8601String(), 'purgedAt' => $trashedAt->copy()->addDays(config()->integer('minecraft.trash_days'))->toIso8601String()],
        ];
    }

    /**
     * @return GameSettings
     */
    public function settings(): array
    {
        return [
            'levelName' => 'Bedrock level',
            'gameMode' => 'survival',
            'difficulty' => 'normal',
            'maxPlayers' => 10,
            'allowCheats' => false,
            'viewDistance' => 32,
            'serverName' => 'RedstonePanel demo',
            'forceGameMode' => false,
            'tickDistance' => 4,
            'playerIdleTimeout' => 30,
            'defaultPlayerPermissionLevel' => 'member',
            'texturepackRequired' => false,
            'allowList' => false,
        ];
    }

    /**
     * @return list<Backup>
     */
    public function backups(): array
    {
        return array_map(fn (int $days) => [
            'name' => 'bedrock-level-backup-'.now()->subDays($days)->format('M-d-y').'.tar.gz',
            'world' => 'Bedrock level',
            'size' => 45_000_000 - $days * 150_000,
            'createdAt' => now()->subDays($days)->setTime(4, 0)->toIso8601String(),
        ], [0, 1, 2]);
    }

    /**
     * Nobody plays in the demo server: nobody reads it.
     */
    public function say(string $message): void {}

    /**
     * The demo server has no console.
     */
    public function command(string $command): void {}
}
