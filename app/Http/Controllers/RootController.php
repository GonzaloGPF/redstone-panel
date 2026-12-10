<?php

namespace App\Http\Controllers;

use App\Services\ServerStatusService;
use Inertia\Inertia;
use Inertia\Response;

class RootController extends Controller
{
    /**
     * The landing: the name of the panel, what it is and a link to the server. It only knows whether the server is
     * online, deferred, so that its mark lights up or not; the rest is in the page of the server.
     */
    public function show(ServerStatusService $serverStatus): Response
    {
        return Inertia::render('Root/RootPage', [
            'online' => Inertia::defer(fn () => $serverStatus->current()['online']),
        ]);
    }
}
