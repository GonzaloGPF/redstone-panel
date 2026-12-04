<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\PlayerActivityService;
use App\Services\ServerOperationService;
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
     * what they need to manage the server, polled with the status: the versions and the last upgrade, the worlds, to
     * switch them, the trash of the worlds, to restore them, the addons and their trash, the settings of the game, to edit them, and the last switch of world or restore, with their logs.
     */
    public function show(DashboardService $dashboard, ServerStatusService $serverStatus, ServerOverviewService $serverOverview, ServerOperationService $operations, PlayerActivityService $activity): Response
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

        if (Gate::allows('manage-server')) {
            $props['upgrade'] = Inertia::defer(fn () => $serverOverview->upgrade(), 'server');
            $props['operation'] = Inertia::defer(fn () => $operations->last(), 'server');
            $props['worlds'] = Inertia::defer(fn () => $serverOverview->worlds(), 'worlds');
            $props['settings'] = Inertia::defer(fn () => $serverOverview->settings(), 'worlds');
            $props['trash'] = Inertia::defer(fn () => $serverOverview->trashedWorlds(), 'worlds');
            $props['addons'] = Inertia::defer(fn () => $serverOverview->addons(), 'worlds');
            $props['addonTrash'] = Inertia::defer(fn () => $serverOverview->trashedAddons(), 'worlds');
            $props['worldLimits'] = ['importMax' => config()->integer('minecraft.import_max'), 'trashDays' => config()->integer('minecraft.trash_days')];
        }

        return Inertia::render('Dashboard/DashboardPage', $props);
    }
}
