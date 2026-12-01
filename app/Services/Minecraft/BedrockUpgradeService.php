<?php

namespace App\Services\Minecraft;

use App\Enums\UpgradeStatuses;
use App\Interfaces\MinecraftServerInterface;
use App\Models\ServerUpgrade;
use App\Services\ServerOverviewService;
use App\Services\ServerStatusService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Upgrades the Bedrock server to a release of minecraft.net, as the manual script of the VPS did, with a few more
 * guards: the download is checked before the server is stopped, the files of the players (settings, allowlist,
 * permissions and worlds) are carried to the new installation, and the server has to start again afterwards.
 * When something goes wrong once the installations are swapped, the previous one is put back and started.
 *
 * Every step is written in the log of the upgrade. The commands are run without a shell, and the only privileged
 * ones are stopping and starting the service, with sudo and without a password (see the README).
 */
class BedrockUpgradeService
{
    /** minecraft.net refuses the downloads of clients that do not look like a browser */
    private const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';

    /** The files of the players in the installation: they are carried to the new one as they are */
    private const array KEPT_FILES = ['allowlist.json', 'permissions.json'];

    private const int WAIT_STEP_SECONDS = 3;

    public function __construct(private readonly MinecraftServerInterface $server) {}

    public function run(ServerUpgrade $upgrade): void
    {
        $serverPath = config()->string('minecraft.server_path');
        $backupPath = "$serverPath.bak";
        $zip = storage_path('app/private/upgrades/'.basename($upgrade->download_url));
        $stopped = false;
        $swapped = false;

        $upgrade->update(['status' => UpgradeStatuses::RUNNING, 'started_at' => now()]);

        try {
            $this->download($upgrade, $zip);

            $upgrade->addLog('Stopping the server');
            $this->systemctl('stop');
            $stopped = true;

            $upgrade->addLog('Keeping the current installation in '.basename($backupPath));
            File::deleteDirectory($backupPath);
            $this->move($serverPath, $backupPath);
            $swapped = true;

            $upgrade->addLog('Unzipping the new version');
            $this->command(['unzip', '-q', $zip, '-d', $serverPath]);
            File::ensureDirectoryExists($serverPath);

            $this->keepPlayerFiles($upgrade, $backupPath, $serverPath);

            $upgrade->addLog('Starting the server');
            $startedFrom = now()->startOfSecond();
            $this->systemctl('start');

            $this->waitUntilOnline($upgrade, $startedFrom);

            $upgrade->addLog('Upgrade finished');
            $upgrade->update(['status' => UpgradeStatuses::SUCCEEDED, 'finished_at' => now()]);
        } catch (Throwable $exception) {
            $upgrade->addLog('Error: '.$exception->getMessage());

            $this->recover($upgrade, $serverPath, $backupPath, $stopped, $swapped);

            $upgrade->update(['status' => UpgradeStatuses::FAILED, 'finished_at' => now()]);
        } finally {
            File::delete($zip);
            Cache::forget(ServerStatusService::CACHE_KEY);
            Cache::forget(ServerOverviewService::INSTALLATION_CACHE_KEY);
        }
    }

    /**
     * Downloads the release, only from minecraft.net, and checks it is a sound zip with a server in it.
     */
    private function download(ServerUpgrade $upgrade, string $zip): void
    {
        if (parse_url($upgrade->download_url, PHP_URL_HOST) !== 'www.minecraft.net') {
            throw new RuntimeException("The release is not from minecraft.net: {$upgrade->download_url}");
        }

        $upgrade->addLog("Downloading {$upgrade->to_version}");
        File::ensureDirectoryExists(dirname($zip));

        Http::withUserAgent(self::USER_AGENT)
            ->timeout(600)
            ->sink($zip)
            ->get($upgrade->download_url)
            ->throw();

        $upgrade->addLog('Checking the download');
        $this->command(['unzip', '-tq', $zip]);

        if (! str_contains($this->command(['unzip', '-Z1', $zip]), 'bedrock_server')) {
            throw new RuntimeException('The download has no bedrock_server in it');
        }
    }

    private function keepPlayerFiles(ServerUpgrade $upgrade, string $from, string $to): void
    {
        $this->keepSettings($upgrade, "$from/server.properties", "$to/server.properties");

        foreach (self::KEPT_FILES as $file) {
            if (File::exists("$from/$file")) {
                $upgrade->addLog("Keeping $file");
                File::copy("$from/$file", "$to/$file");
            }
        }

        if (File::isDirectory("$from/worlds")) {
            $upgrade->addLog('Keeping the worlds');

            if (! File::copyDirectory("$from/worlds", "$to/worlds")) {
                throw new RuntimeException('The worlds could not be copied');
            }
        }
    }

    /**
     * Carries the settings to the server.properties of the new version, instead of replacing it: a version can bring
     * new settings (as transport=nethernet), which have to arrive with their default value. The lines of the new
     * file keep their place and comments, with the values of the previous one, and the settings the new file does
     * not have are added at the end.
     */
    private function keepSettings(ServerUpgrade $upgrade, string $previous, string $new): void
    {
        if (! File::exists($previous)) {
            return;
        }

        if (! File::exists($new)) {
            $upgrade->addLog('Keeping server.properties');
            File::copy($previous, $new);

            return;
        }

        $values = $this->settingsOf(File::get($previous));
        $lines = preg_split('/\R/', rtrim(File::get($new))) ?: [];
        $added = [];

        foreach ($lines as $index => $line) {
            if (! preg_match('/^\s*([^#=\s][^=]*?)\s*=/', $line, $matches)) {
                continue;
            }

            if (array_key_exists($matches[1], $values)) {
                $lines[$index] = "{$matches[1]}={$values[$matches[1]]}";
                unset($values[$matches[1]]);
            } else {
                $added[] = $matches[1];
            }
        }

        foreach ($values as $key => $value) {
            $lines[] = "$key=$value";
        }

        File::put($new, implode("\n", $lines)."\n");

        $upgrade->addLog($added
            ? 'Keeping the settings of server.properties, with the new ones of this version: '.implode(', ', $added)
            : 'Keeping the settings of server.properties');
    }

    /**
     * The key=value lines of a server.properties, without the comments.
     *
     * @return array<string, string>
     */
    private function settingsOf(string $content): array
    {
        preg_match_all('/^\s*([^#=\s][^=]*?)\s*=(.*)$/m', $content, $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => trim($match[2])])->all();
    }

    /**
     * Asks the server until it says it has started after the given moment (not a start of before the upgrade, which
     * the log still has), or the time runs out.
     */
    private function waitUntilOnline(ServerUpgrade $upgrade, Carbon $since): void
    {
        $upgrade->addLog('Waiting for the server to start');
        $attempts = (int) ceil(config()->integer('minecraft.upgrade_wait') / self::WAIT_STEP_SECONDS);

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $status = $this->server->status();

            if ($status['online'] && $status['startedAt'] && Carbon::parse($status['startedAt'])->gte($since)) {
                $upgrade->addLog("The server has started, with the version {$status['version']}");

                return;
            }

            Sleep::for(self::WAIT_STEP_SECONDS)->seconds();
        }

        throw new RuntimeException('The server did not start after the upgrade');
    }

    /**
     * Leaves the server as it was: the previous installation back in its place, if they were swapped, and running.
     */
    private function recover(ServerUpgrade $upgrade, string $serverPath, string $backupPath, bool $stopped, bool $swapped): void
    {
        try {
            if ($swapped) {
                $upgrade->addLog('Putting the previous installation back');
                $this->systemctl('stop');
                File::deleteDirectory($serverPath);
                $this->move($backupPath, $serverPath);
            }

            if ($stopped) {
                $upgrade->addLog('Starting the server again');
                $this->systemctl('start');
            }
        } catch (Throwable $exception) {
            $upgrade->addLog('The server could not be recovered: '.$exception->getMessage());
        }
    }

    private function systemctl(string $action): void
    {
        $this->command(['sudo', '-n', config()->string('minecraft.systemctl'), $action, config()->string('minecraft.service')]);
    }

    private function move(string $from, string $to): void
    {
        if (! File::moveDirectory($from, $to)) {
            throw new RuntimeException("$from could not be moved to $to");
        }
    }

    /**
     * Runs a command, without a shell, and gives its output. A command that fails stops the upgrade.
     *
     * @param  list<string>  $command
     */
    private function command(array $command): string
    {
        $result = Process::timeout(300)->run($command);

        if ($result->failed()) {
            throw new RuntimeException(implode(' ', $command).' failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        return $result->output();
    }
}
