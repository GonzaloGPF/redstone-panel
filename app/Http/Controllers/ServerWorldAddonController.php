<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerWorldAddonsRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerWorldAddonController extends Controller
{
    /**
     * Chooses the addons a world plays, in the queue: the server restarts when it is the world it plays.
     */
    public function update(ServerWorldAddonsRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(
            ServerOperationTypes::UPDATE_WORLD_ADDONS,
            $request->string('folder')->value(),
            ['addons' => array_values(array_unique($request->array('addons')))],
        );

        $this->flashMessage(tl('world_addons_started'));

        return back();
    }
}
