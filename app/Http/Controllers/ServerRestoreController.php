<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerRestoreRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerRestoreController extends Controller
{
    /**
     * Restores the world of a backup, when it can be: it runs in the queue, and the dashboard follows it.
     */
    public function store(ServerRestoreRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(ServerOperationTypes::RESTORE_BACKUP, $request->string('backup')->value());

        $this->flashMessage(tl('restore_started'));

        return back();
    }
}
