<?php

namespace App\Services\Minecraft;

use App\Interfaces\MinecraftServerInterface;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Takes the users of the panel to the server, which reads them from two files of its installation:
 *
 * - allowlist.json: who can join when allow-list=true. The users that can play (with a gamertag, not blocked in the
 *   game, not deleted), by their gamertag, and by the xuid of their player when the log has it.
 * - permissions.json: the permission each one plays with, by xuid. The panel writes the one of every player of the log
 *   that is a user that can play, and leaves out the rest of the players of the log (they get the default one). The
 *   xuids the log does not have stay as they were.
 *
 * The server is told to read them again (allowlist reload, permission reload) while it plays, and the players whose
 * user cannot play any more are kicked out. When it is stopped or has no console, it reads them when it starts.
 */
class PlayerAccessService
{
    public function __construct(private readonly MinecraftServerInterface $server) {}

    public function sync(): void
    {
        if (config('minecraft.driver') !== 'bedrock') {
            return;
        }

        $users = User::query()->whereNotNull('gamertag')->whereNull('game_blocked_at')->with('players')->get();

        $this->writeJson($this->serverPath('allowlist.json'), $this->allowlist($users));
        $this->writeJson($this->serverPath('permissions.json'), $this->permissions($users));

        $this->tellTheServer();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return list<array{ignoresPlayerLimit: bool, name: string, xuid?: string}>
     */
    private function allowlist(Collection $users): array
    {
        return array_values($users->sortBy('gamertag')->map(function (User $user) {
            $xuid = $user->players
                ->filter(fn (Player $player) => $player->xuid && mb_strtolower($player->name) === mb_strtolower((string) $user->gamertag))
                ->value('xuid');

            return ['ignoresPlayerLimit' => false, 'name' => (string) $user->gamertag, ...($xuid ? ['xuid' => (string) $xuid] : [])];
        })->all());
    }

    /**
     * @param  Collection<int, User>  $users
     * @return list<array{permission: string, xuid: string}>
     */
    private function permissions(Collection $users): array
    {
        $file = $this->serverPath('permissions.json');
        $known = Player::query()->whereNotNull('xuid')->pluck('xuid')->map(fn ($xuid) => (string) $xuid)->all();

        $others = collect($this->readJson($file))
            ->filter(fn ($entry) => is_array($entry) && isset($entry['xuid']) && ! in_array((string) $entry['xuid'], $known, true))
            ->map(fn (array $entry) => ['permission' => (string) ($entry['permission'] ?? 'member'), 'xuid' => (string) $entry['xuid']]);

        $ours = $users->flatMap(fn (User $user) => $user->players
            ->filter(fn (Player $player) => $player->xuid !== null)
            ->map(fn (Player $player) => ['permission' => $user->game_permission->value, 'xuid' => (string) $player->xuid]));

        return array_values($others->concat($ours)->sortBy('xuid')->values()->all());
    }

    /**
     * Makes the server read the files again, and kicks out the players connected whose user cannot play any more.
     */
    private function tellTheServer(): void
    {
        if (! $this->server->status()['online']) {
            return;
        }

        try {
            $this->server->command('allowlist reload');
            $this->server->command('permission reload');

            PlayerSession::query()->open()->with('player.user')->get()
                ->map(fn (PlayerSession $session) => $session->player)
                ->filter(fn (?Player $player) => $player?->user && ! $player->user->canPlay())
                ->unique('id')
                ->each(fn (Player $player) => $this->server->command(sprintf(
                    'kick "%s" %s',
                    str_replace('"', '', $player->name),
                    __('labels.kicked_from_server', [], $player->user?->preferredLocale()),
                )));
        } catch (Throwable $exception) {
            // The server reads the files when it starts
            Log::warning('The server could not be told of the new allowlist: '.$exception->getMessage());
        }
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $file): array
    {
        if (! File::exists($file)) {
            return [];
        }

        $content = json_decode(File::get($file), true);

        return is_array($content) ? $content : [];
    }

    /**
     * @param  array<mixed>  $content
     */
    private function writeJson(string $file, array $content): void
    {
        File::put($file, json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    private function serverPath(string $path): string
    {
        return rtrim(config()->string('minecraft.server_path'), '/')."/$path";
    }
}
