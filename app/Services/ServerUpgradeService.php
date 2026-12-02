<?php

namespace App\Services;

use App\Jobs\UpgradeServer;
use App\Models\ServerOperation;
use App\Models\ServerUpgrade;
use App\Services\Minecraft\BedrockReleaseService;

/**
 * Whether the server can be upgraded to the latest release right now, and the start of that upgrade, which the
 * queue runs (see BedrockUpgradeService).
 */
class ServerUpgradeService
{
    public function __construct(
        private readonly BedrockReleaseService $releases,
        private readonly ServerOverviewService $overview,
    ) {}

    /**
     * Why the server cannot be upgraded now, translated, or null when it can.
     */
    public function reasonNotToUpgrade(): ?string
    {
        if (config('minecraft.driver') !== 'bedrock') {
            return tl('upgrade_not_available');
        }

        if (ServerUpgrade::query()->active()->exists()) {
            return tl('upgrade_in_progress');
        }

        if (ServerOperation::query()->active()->exists()) {
            return tl('operation_in_progress');
        }

        $versions = $this->overview->versions();

        if (! $versions['latestVersion']) {
            return tl('latest_version_unknown');
        }

        if (! $versions['updateAvailable']) {
            return tl('server_up_to_date');
        }

        return null;
    }

    /**
     * Records the upgrade to the latest release and sends it to the queue.
     */
    public function start(): ServerUpgrade
    {
        $versions = $this->overview->versions();
        /** @var array{version: string, url: string} $release */
        $release = $this->releases->latest();

        $upgrade = ServerUpgrade::query()->create([
            'from_version' => $versions['installedVersion'],
            'to_version' => $release['version'],
            'download_url' => $release['url'],
        ]);

        UpgradeServer::dispatch($upgrade);

        return $upgrade;
    }
}
