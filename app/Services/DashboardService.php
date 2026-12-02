<?php

namespace App\Services;

use App\Models\PlayerSession;
use App\Models\User;

/**
 * The numbers of the dashboard of the admins.
 */
class DashboardService
{
    public function __construct(private readonly ServerOverviewService $serverOverview) {}

    /**
     * The cards of statistics: the users of the panel, how much the server was played this month (the hours of the
     * sessions that started in it, the one on the way until now, and how many they were) and the size of the world
     * it plays, in bytes (null when it is not installed in this machine).
     *
     * @return array{users: int, hoursThisMonth: float, sessionsThisMonth: int, worldSize: ?int}
     */
    public function stats(): array
    {
        $sessions = PlayerSession::query()->where('connected_at', '>=', now()->startOfMonth())->get();

        return [
            'users' => User::query()->count(),
            'hoursThisMonth' => round($sessions->sum(fn (PlayerSession $session) => $session->duration()) / 3600, 1),
            'sessionsThisMonth' => $sessions->count(),
            'worldSize' => $this->serverOverview->currentWorld()['size'] ?? null,
        ];
    }

    /**
     * The users created in each of the last months, the current one included, oldest first.
     * The months without users are there too, with a total of 0, so a chart gets a point for every month.
     *
     * @return list<array{month: string, total: int}> The month as Y-m
     */
    public function usersByMonth(int $months = 12): array
    {
        $first = now()->startOfMonth()->subMonths($months - 1);

        $totals = User::query()
            ->where('created_at', '>=', $first)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total")
            ->groupBy('month')
            ->pluck('total', 'month');

        return array_map(function (int $offset) use ($first, $totals) {
            $month = $first->copy()->addMonths($offset)->format('Y-m');

            return ['month' => $month, 'total' => (int) ($totals[$month] ?? 0)];
        }, range(0, $months - 1));
    }
}
