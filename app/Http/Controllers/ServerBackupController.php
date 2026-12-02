<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerBackupController extends Controller
{
    /**
     * Backs up the world the server plays now, when it can be: it runs in the queue, and the dashboard follows it.
     */
    public function store(ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToBackup()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->backup();

        $this->flashMessage(tl('backup_started'));

        return back();
    }
}
