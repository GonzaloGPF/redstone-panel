<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerWorldRestoreRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerWorldTrashController extends Controller
{
    /**
     * Takes a world out of the trash, back to the worlds of the server, in the queue. The server goes on playing its
     * world.
     */
    public function update(ServerWorldRestoreRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(ServerOperationTypes::RESTORE_WORLD, $request->string('entry')->value());

        $this->flashMessage(tl('world_restore_started'));

        return back();
    }
}
