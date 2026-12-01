<?php

namespace App\Services;

use App\Enums\UpgradeStatuses;
use App\Interfaces\MinecraftServerInterface;
use App\Models\ServerUpgrade;
use App\Services\Minecraft\BedrockReleaseService;
use Illuminate\Support\Facades\Cache;

/**
 * What the home page tells about the server, besides its status: its version and the latest one, its worlds,
 * the settings of the game and the last upgrade. None of it is sensitive.
 *
 * @phpstan-import-type World from MinecraftServerInterface
 * @phpstan-import-type GameSettings from MinecraftServerInterface
 *
 * @phpstan-type Versions array{installedVersion: ?string, latestVersion: ?string, updateAvailable: bool}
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
    ) {}

    /**
     * @return array{installedVersion: ?string, latestVersion: ?string, updateAvailable: bool, upgradable: bool, worlds: list<World>, settings: GameSettings, lastUpgrade: ?UpgradeSummary}
     */
    public function overview(bool $withLog = false): array
    {
        /** @var array{worlds: list<World>, settings: GameSettings} $installation */
        $installation = Cache::remember(self::INSTALLATION_CACHE_KEY, self::INSTALLATION_TTL, fn () => [
            'worlds' => $this->server->worlds(),
            'settings' => $this->server->settings(),
        ]);

        return [
            ...$this->versions(),
            'upgradable' => config('minecraft.driver') === 'bedrock',
            'worlds' => $installation['worlds'],
            'settings' => $installation['settings'],
            'lastUpgrade' => $this->lastUpgrade($withLog),
        ];
    }

    /**
     * The installed version and the latest one. The server tells three parts of its version: when the last upgrade
     * installed that same version, its four parts are known.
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

        $installed = match (true) {
            $reported && $upgraded && str_starts_with("$upgraded.", "$reported.") => $upgraded,
            (bool) $reported => $reported,
            default => $upgraded,
        };

        $latest = $this->releases->latest()['version'] ?? null;

        return [
            'installedVersion' => $installed,
            'latestVersion' => $latest,
            'updateAvailable' => $installed && $latest && $this->releases->isNewer($latest, $installed),
        ];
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
