<?php

namespace App\Services;

use App\Models\PlayerSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How much the server is played: the hours of the sessions of each month, or of each day. A session counts in the
 * month (or day) it started, and the one on the way counts until now.
 *
 * @phpstan-type PlayersHours list<array{name: ?string, hours: list<float>}>
 * @phpstan-type Activity array{months: list<string>, players: PlayersHours}
 * @phpstan-type DailyActivity array{days: list<string>, players: PlayersHours}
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

        return ['months' => $labels, 'players' => $this->hoursOf($first, $labels, 'Y-m', $byPlayer)];
    }

    /**
     * The hours played in each of the last days, today included, oldest first (days as Y-m-d), as hoursByMonth().
     *
     * @return DailyActivity
     */
    public function hoursByDay(bool $byPlayer, int $days = 30): array
    {
        $first = now()->startOfDay()->subDays($days - 1);
        $labels = array_map(fn (int $offset) => $first->copy()->addDays($offset)->format('Y-m-d'), range(0, $days - 1));

        return ['days' => $labels, 'players' => $this->hoursOf($first, $labels, 'Y-m-d', $byPlayer)];
    }

    /**
     * The hours of the sessions that started from $first, by player or all together, in the periods of $labels.
     *
     * @param  list<string>  $labels
     * @return PlayersHours
     */
    private function hoursOf(Carbon $first, array $labels, string $format, bool $byPlayer): array
    {
        $sessions = PlayerSession::query()
            ->with('player:id,name')
            ->where('connected_at', '>=', $first)
            ->get();

        $groups = $byPlayer
            ? $sessions->groupBy(fn (PlayerSession $session) => $session->player->name)
            : ($sessions->isEmpty() ? collect() : collect(['' => $sessions]));

        return array_values($groups
            ->map(fn (Collection $playerSessions, $name) => [
                'name' => $byPlayer ? (string) $name : null,
                'hours' => $this->hoursByPeriod($playerSessions, $labels, $format),
            ])
            ->sortByDesc(fn (array $player) => array_sum($player['hours']))
            ->values()
            ->all());
    }

    /**
     * @param  Collection<int, PlayerSession>  $sessions
     * @param  list<string>  $periods
     * @return list<float>
     */
    private function hoursByPeriod(Collection $sessions, array $periods, string $format): array
    {
        $seconds = array_fill_keys($periods, 0);

        foreach ($sessions as $session) {
            $period = Carbon::parse($session->connected_at)->format($format);
            $seconds[$period] = ($seconds[$period] ?? 0) + $session->duration();
        }

        return array_map(fn (string $period) => round($seconds[$period] / 3600, 1), $periods);
    }
}
