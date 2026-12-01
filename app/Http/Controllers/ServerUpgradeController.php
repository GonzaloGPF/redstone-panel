<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Services\ServerUpgradeService;
use Illuminate\Http\RedirectResponse;

class ServerUpgradeController extends Controller
{
    /**
     * Starts the upgrade of the server to the latest release, when it can be: it runs in the queue, and the home
     * page follows it.
     */
    public function store(ServerUpgradeService $upgrades): RedirectResponse
    {
        if ($reason = $upgrades->reasonNotToUpgrade()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $upgrades->start();

        $this->flashMessage(tl('upgrade_started'));

        return back();
    }
}
