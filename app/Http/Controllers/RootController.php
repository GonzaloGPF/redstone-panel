<?php

namespace App\Http\Controllers;

use App\Services\PlayerActivityService;
use App\Services\ServerOverviewService;
use App\Services\ServerStatusService;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class RootController extends Controller
{
    /**
     * The home page: what anybody can know about the server, deferred, as it asks the server and minecraft.net.
     * The address of the server and the names of the players are only for the users of the panel; the upgrades are
     * in the dashboard. The activity (hours played per month) is its own group, as it is not polled: it is split by
     * player for the users only.
     */
    public function show(ServerStatusService $serverStatus, ServerOverviewService $serverOverview, PlayerActivityService $activity): Response
    {
        return Inertia::render('Root/RootPage', [
            'server' => Inertia::defer(function () use ($serverStatus) {
                $status = $serverStatus->current();

                return auth()->check() ? $status : Arr::except($status, 'address');
            }, 'server'),
            'overview' => Inertia::defer(
                fn () => $serverOverview->overview(withPlayerNames: auth()->check()),
                'server',
            ),
            'activity' => Inertia::defer(fn () => $activity->hoursByMonth(byPlayer: auth()->check()), 'activity'),
        ]);
    }
}
