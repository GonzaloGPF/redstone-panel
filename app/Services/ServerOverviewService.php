<?php

namespace App\Services;

use App\Enums\UpgradeStatuses;
use App\Interfaces\MinecraftServerInterface;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\ServerUpgrade;
use App\Services\Minecraft\BedrockLogService;
use App\Services\Minecraft\BedrockReleaseService;
use Illuminate\Support\Facades\Cache;

/**
 * What the home page tells about the server, besides its status: its version and the latest one, its worlds, the
 * settings of the game, its players and the last upgrade. None of it is sensitive, and what is
 * personal (the names of the players) is only given when asked for. The upgrades are in the dashboard, for the
 * admins (see upgrade()).
 *
 * @phpstan-import-type World from MinecraftServerInterface
 * @phpstan-import-type GameSettings from MinecraftServerInterface
 * @phpstan-import-type Backup from MinecraftServerInterface
 * @phpstan-import-type TrashedWorld from MinecraftServerInterface
 * @phpstan-import-type Addon from MinecraftServerInterface
 * @phpstan-import-type TrashedAddon from MinecraftServerInterface
 *
 * @phpstan-type AddonSummary array{uuid: string, name: string, description: string, type: 'resource'|'behavior', version: string, minEngineVersion: ?string, scripts: bool, dependencies: list<string>, missing: list<string>, size: int, worlds: list<string>, needsNewerServer: bool}
 * @phpstan-type Versions array{installedVersion: ?string, latestVersion: ?string, updateAvailable: bool}
 * @phpstan-type PlayerSummary array{name: string, online: bool, playtime: int, lastSeenAt: ?string}
 * @phpstan-type Players array{total: int, online: int, list?: list<PlayerSummary>}
 * @phpstan-type UpgradeSummary array{id: string, fromVersion: ?string, toVersion: string, status: string, startedAt: ?string, finishedAt: ?string, log?: list<array{at: string, message: string}>}
 */
class ServerOverviewService
{
    public const string INSTALLATION_CACHE_KEY = 'minecraft.installation';

    /** The worlds are measured file by file: they are kept for a minute */
    private const int INSTALLATION_TTL = 60;

    public function __construct(
        private readonly MinecraftServerInterface $server,
        private readonly ServerStatusService $status,
        private readonly BedrockReleaseService $releases,
        private readonly BedrockLogService $log,
    ) {}

    /**
     * @return array{installedVersion: ?string, latestVersion: ?string, updateAvailable: bool, upgradable: bool, worlds: list<World>, settings: GameSettings, players: Players, lastUpgrade: ?UpgradeSummary}
     */
    public function overview(bool $withPlayerNames = false): array
    {
        $installation = $this->installation();

        return [
            ...$this->versions(),
            'upgradable' => config('minecraft.driver') === 'bedrock',
            'worlds' => $installation['worlds'],
            'settings' => $installation['settings'],
            'players' => $this->players($withPlayerNames),
            'lastUpgrade' => $this->lastUpgrade(withLog: false),
        ];
    }

    /**
     * The backups of the worlds, the newest first: in the dashboard, for the users of the panel.
     *
     * @return list<Backup>
     */
    public function backups(): array
    {
        return $this->installation()['backups'];
    }

    /**
     * The worlds of the server, the one it plays first: in the dashboard, for the admins, to switch them.
     *
     * @return list<World>
     */
    public function worlds(): array
    {
        return $this->installation()['worlds'];
    }

    /**
     * The worlds of the trash, the last trashed first: in the dashboard, for the admins, to restore them.
     *
     * @return list<TrashedWorld>
     */
    public function trashedWorlds(): array
    {
        return $this->installation()['trash'];
    }

    /**
     * The addons, with the worlds that play them and whether they need a version of Minecraft newer than the one of
     * the server: in the dashboard, for the admins, to manage them.
     *
     * @return list<AddonSummary>
     */
    public function addons(): array
    {
        $server = $this->status->current()['version'];

        return array_map(fn (array $addon) => [
            ...$addon,
            'needsNewerServer' => $server && $addon['minEngineVersion'] && $this->releases->isNewer($addon['minEngineVersion'], $server),
        ], $this->installation()['addons']);
    }

    /**
     * The addons of the trash, the last trashed first: in the dashboard, for the admins, to restore them.
     *
     * @return list<TrashedAddon>
     */
    public function trashedAddons(): array
    {
        return $this->installation()['addonTrash'];
    }

    /**
     * The settings of the game: in the dashboard, for the admins, to edit them.
     *
     * @return GameSettings
     */
    public function settings(): array
    {
        return $this->installation()['settings'];
    }

    /**
     * The world the server plays, if it is installed in this machine.
     *
     * @return World|null
     */
    public function currentWorld(): ?array
    {
        return collect($this->installation()['worlds'])->firstWhere('current', true);
    }

    /**
     * What the disk of the server has: worlds, settings, backups, addons and their trashes, kept for a minute, as the
     * worlds are measured file by file.
     *
     * @return array{worlds: list<World>, settings: GameSettings, backups: list<Backup>, trash: list<TrashedWorld>, addons: list<Addon>, addonTrash: list<TrashedAddon>}
     */
    private function installation(): array
    {
        /** @var array{worlds: list<World>, settings: GameSettings, backups: list<Backup>, trash: list<TrashedWorld>, addons: list<Addon>, addonTrash: list<TrashedAddon>} */
        return Cache::remember(self::INSTALLATION_CACHE_KEY, self::INSTALLATION_TTL, fn () => [
            'worlds' => $this->server->worlds(),
            'settings' => $this->server->settings(),
            'backups' => $this->server->backups(),
            'trash' => $this->server->trashedWorlds(),
            'addons' => $this->server->addons(),
            'addonTrash' => $this->server->trashedAddons(),
        ]);
    }

    /**
     * What the admins need to upgrade the server, in the dashboard: the versions, whether this server can be
     * upgraded from the panel (the demo one cannot), and the last upgrade, with its log.
     *
     * @return array{installedVersion: ?string, latestVersion: ?string, updateAvailable: bool, upgradable: bool, lastUpgrade: ?UpgradeSummary}
     */
    public function upgrade(): array
    {
        return [
            ...$this->versions(),
            'upgradable' => config('minecraft.driver') === 'bedrock',
            'lastUpgrade' => $this->lastUpgrade(withLog: true),
        ];
    }

    /**
     * The installed version and the latest one. The ping tells three parts of the version: its four parts come
     * from the log of the server (it says it when it starts) or the last upgrade, when they are that same version.
     *
     * @return Versions
     */
    public function versions(): array
    {
        $reported = $this->status->current()['version'];
        $upgraded = ServerUpgrade::query()
            ->where('status', UpgradeStatuses::SUCCEEDED)
            ->latest('finished_at')
            ->value('to_version');
        $known = array_values(array_filter([$this->log->version(), is_string($upgraded) ? $upgraded : null]));

        $installed = $reported
            ? collect($known)->first(fn (string $version) => str_starts_with("$version.", "$reported.")) ?? $reported
            : $known[0] ?? null;

        $latest = $this->releases->latest()['version'] ?? null;

        return [
            'installedVersion' => $installed,
            'latestVersion' => $latest,
            'updateAvailable' => $installed && $latest && $this->releases->isNewer($latest, $installed),
        ];
    }

    /**
     * How many have played and how many are connected, as the log of the server says, and, when asked for, who
     * they are, the last seen first, with the seconds they have played.
     *
     * @return Players
     */
    private function players(bool $withNames): array
    {
        $online = PlayerSession::query()->open()->distinct()->pluck('player_id');
        $summary = ['total' => Player::query()->count(), 'online' => $online->count()];

        if (! $withNames) {
            return $summary;
        }

        $players = Player::query()->with('sessions')->latest('last_seen_at')->get();

        return [...$summary, 'list' => array_values($players->map(fn (Player $player) => [
            'name' => $player->name,
            'online' => $online->contains($player->id),
            'playtime' => $player->playtime(),
            'lastSeenAt' => $player->last_seen_at?->toIso8601String(),
        ])->all())];
    }

    /**
     * @return UpgradeSummary|null
     */
    private function lastUpgrade(bool $withLog): ?array
    {
        $upgrade = ServerUpgrade::query()->latest('id')->first();

        if (! $upgrade) {
            return null;
        }

        return [
            'id' => $upgrade->id,
            'fromVersion' => $upgrade->from_version,
            'toVersion' => $upgrade->to_version,
            'status' => $upgrade->status->value,
            'startedAt' => $upgrade->started_at?->toIso8601String(),
            'finishedAt' => $upgrade->finished_at?->toIso8601String(),
            ...($withLog ? ['log' => $upgrade->log ?? []] : []),
        ];
    }
}
