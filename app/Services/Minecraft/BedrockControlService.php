<?php

namespace App\Services\Minecraft;

use App\Interfaces\MinecraftServerInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * What every operation that touches the installation of the server does (upgrades, switches of world, restores):
 * stopping and starting the service, with sudo and without a password (see the README), waiting for the server to
 * start again, and running commands without a shell.
 */
class BedrockControlService
{
    private const int WAIT_STEP_SECONDS = 3;

    public function __construct(private readonly MinecraftServerInterface $server) {}

    public function stop(): void
    {
        $this->systemctl('stop');
    }

    public function start(): void
    {
        $this->systemctl('start');
    }

    /**
     * Asks the server until it says it has started after the given moment (not a start of before, which the log
     * still has), or the time runs out (minecraft.upgrade_wait). Each step is told to $log.
     *
     * @param  Closure(string): void  $log
     */
    public function waitUntilStarted(Carbon $since, Closure $log): void
    {
        $log('Waiting for the server to start');
        $attempts = (int) ceil(config()->integer('minecraft.upgrade_wait') / self::WAIT_STEP_SECONDS);

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $status = $this->server->status();

            if ($status['online'] && $status['startedAt'] && Carbon::parse($status['startedAt'])->gte($since)) {
                $log("The server has started, with the version {$status['version']}");

                return;
            }

            Sleep::for(self::WAIT_STEP_SECONDS)->seconds();
        }

        throw new RuntimeException('The server did not start');
    }

    /**
     * Runs a command, without a shell, and gives its output. A command that fails throws.
     *
     * @param  list<string>  $command
     */
    public function command(array $command): string
    {
        $result = Process::timeout(300)->run($command);

        if ($result->failed()) {
            throw new RuntimeException(implode(' ', $command).' failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        return $result->output();
    }

    private function systemctl(string $action): void
    {
        $this->command(['sudo', '-n', config()->string('minecraft.systemctl'), $action, config()->string('minecraft.service')]);
    }
}
