<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerAddonRestoreRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerAddonTrashController extends Controller
{
    /**
     * Takes an addon out of the trash, back to the addons, in the queue. No world plays it until it is chosen again.
     */
    public function update(ServerAddonRestoreRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(ServerOperationTypes::RESTORE_ADDON, $request->string('entry')->value());

        $this->flashMessage(tl('addon_restore_started'));

        return back();
    }
}
