<?php

namespace App\Interfaces;

/**
 * The Minecraft server the panel manages. The real one is the Bedrock server of the VPS, and the fake one gives
 * believable data without touching any server: the tests and a public demo use it. config('minecraft.driver')
 * chooses which one the container gives.
 *
 * @phpstan-type ServerStatus array{
 *     online: bool,
 *     edition: 'bedrock'|'java',
 *     address: string,
 *     motd: ?string,
 *     version: ?string,
 *     players: ?int,
 *     maxPlayers: ?int,
 *     world: ?string,
 *     gameMode: ?string,
 *     startedAt: ?string,
 *     checkedAt: string,
 * }
 * @phpstan-type World array{name: string, folder: string, current: bool, size: int, modifiedAt: ?string}
 * @phpstan-type Backup array{name: string, world: string, size: int, createdAt: string}
 * @phpstan-type TrashedWorld array{name: string, entry: string, folder: string, size: int, trashedAt: string, purgedAt: string}
 * @phpstan-type Addon array{uuid: string, name: string, description: string, type: 'resource'|'behavior', version: string, minEngineVersion: ?string, scripts: bool, dependencies: list<string>, missing: list<string>, size: int, worlds: list<string>}
 * @phpstan-type TrashedAddon array{uuid: string, name: string, type: 'resource'|'behavior', version: string, entry: string, size: int, trashedAt: string, purgedAt: string}
 * @phpstan-type GameSettings array{
 *     levelName: ?string,
 *     gameMode: ?string,
 *     difficulty: ?string,
 *     maxPlayers: ?int,
 *     allowCheats: ?bool,
 *     viewDistance: ?int,
 *     serverName: ?string,
 *     forceGameMode: ?bool,
 *     tickDistance: ?int,
 *     playerIdleTimeout: ?int,
 *     defaultPlayerPermissionLevel: ?string,
 *     texturepackRequired: ?bool,
 *     allowList: ?bool,
 * }
 */
interface MinecraftServerInterface
{
    /**
     * How the server is right now. A server that cannot be asked is offline: it never throws.
     *
     * @return ServerStatus
     */
    public function status(): array;

    /**
     * The worlds of the server, the one it plays marked as current, by name.
     *
     * @return list<World>
     */
    public function worlds(): array;

    /**
     * The worlds of the trash, the last trashed first: their name, their name in the trash, the folder they had,
     * and when they are deleted for good.
     *
     * @return list<TrashedWorld>
     */
    public function trashedWorlds(): array;

    /**
     * The addons of the panel, by name: the packs of resources and of behavior uploaded to it, with the folders of
     * the worlds that play each one, whether it has scripts (which can need the experiments of the world), the
     * version of Minecraft it needs and the packs it needs that are not in the addons.
     *
     * @return list<Addon>
     */
    public function addons(): array;

    /**
     * The addons of the trash, the last trashed first, with their name in the trash and when they are deleted for good.
     *
     * @return list<TrashedAddon>
     */
    public function trashedAddons(): array;

    /**
     * The settings of the game that can be told to anybody (no seeds, ports nor passwords).
     *
     * @return GameSettings
     */
    public function settings(): array;

    /**
     * The backups of the worlds, the newest first.
     *
     * @return list<Backup>
     */
    public function backups(): array;

    /**
     * Writes a message in the chat of every player connected, as the server ([Server] message). It throws when
     * the server cannot be told (it has no console).
     */
    public function say(string $message): void;

    /**
     * Runs a command in the console of the server (as save hold), in a single line. Its answer, if any, is in the
     * log of the server. It throws when the server has no console.
     */
    public function command(string $command): void;
}
