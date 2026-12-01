<?php

namespace App\Services;

use App\Models\PlayerSession;
use Illuminate\Support\Carbon;

/**
 * How much the server is played: the hours of the sessions of each month. A session counts in the month it started,
 * and the one on the way counts until now.
 *
 * @phpstan-type Activity array{months: list<string>, players: list<array{name: ?string, hours: list<float>}>}
 */
class PlayerActivityService
{
    /**
     * The hours played in each of the last months, the current one included, oldest first (months as Y-m), by
     * player, the one who played the most first, or all together, without names (name null). There are no players
     * when nobody played in those months.
     *
     * @return Activity
     */
    public function hoursByMonth(bool $byPlayer, int $months = 12): array
    {
        $first = now()->startOfMonth()->subMonths($months - 1);
        $labels = array_map(fn (int $offset) => $first->copy()->addMonths($offset)->format('Y-m'), range(0, $months - 1));

        $sessions = PlayerSession::query()
            ->with('player:id,name')
            ->where('connected_at', '>=', $first)
            ->get();

        $groups = $byPlayer
            ? $sessions->groupBy(fn (PlayerSession $session) => $session->player->name)
            : ($sessions->isEmpty() ? collect() : collect(['' => $sessions]));

        $players = $groups
            ->map(fn ($playerSessions, $name) => [
                'name' => $byPlayer ? (string) $name : null,
                'hours' => $this->hoursOf($playerSessions->all(), $labels),
            ])
            ->sortByDesc(fn (array $player) => array_sum($player['hours']))
            ->values()
            ->all();

        return ['months' => $labels, 'players' => array_values($players)];
    }

    /**
     * @param  array<int, PlayerSession>  $sessions
     * @param  list<string>  $months
     * @return list<float>
     */
    private function hoursOf(array $sessions, array $months): array
    {
        $seconds = array_fill_keys($months, 0);

        foreach ($sessions as $session) {
            $month = Carbon::parse($session->connected_at)->format('Y-m');
            $seconds[$month] = ($seconds[$month] ?? 0) + $session->duration();
        }

        return array_map(fn (string $month) => round($seconds[$month] / 3600, 1), $months);
    }
}
