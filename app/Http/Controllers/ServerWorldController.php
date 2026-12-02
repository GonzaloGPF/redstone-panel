<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerWorldRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerWorldController extends Controller
{
    /**
     * Switches the world the server plays, when it can be: it runs in the queue, and the dashboard follows it.
     */
    public function update(ServerWorldRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(ServerOperationTypes::SWITCH_WORLD, $request->string('folder')->value());

        $this->flashMessage(tl('world_switch_started'));

        return back();
    }
}
