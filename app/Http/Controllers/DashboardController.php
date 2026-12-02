<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\PlayerActivityService;
use App\Services\ServerOverviewService;
use App\Services\ServerStatusService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Everybody that logs in lands here, but only the admins get the statistics: they are deferred props, so the page
     * is shown right away and each group is loaded on its own. The rest of the users get the page without them.
     * Statistics are not a listing of entities, so they are not behind the Filter System.
     * The status of the Minecraft server and its backups are for everybody, deferred too; the page polls the status. The admins also get
     * what they need to upgrade the server (versions and last upgrade, with its log), polled with the status.
     */
    public function show(DashboardService $dashboard, ServerStatusService $serverStatus, ServerOverviewService $serverOverview, PlayerActivityService $activity): Response
    {
        $server = Inertia::defer(fn () => $serverStatus->current(), 'server');
        $backups = Inertia::defer(fn () => $serverOverview->backups(), 'backups');

        if (Gate::denies('view-statistics')) {
            return Inertia::render('Dashboard/DashboardPage', ['server' => $server, 'backups' => $backups]);
        }

        $props = [
            'server' => $server,
            'backups' => $backups,
            'stats' => Inertia::defer(fn () => $dashboard->stats(), 'stats'),
            'hoursByDay' => Inertia::defer(fn () => $activity->hoursByDay(byPlayer: true), 'charts'),
        ];

        if (Gate::allows('upgrade-server')) {
            $props['upgrade'] = Inertia::defer(fn () => $serverOverview->upgrade(), 'server');
        }

        return Inertia::render('Dashboard/DashboardPage', $props);
    }
}
