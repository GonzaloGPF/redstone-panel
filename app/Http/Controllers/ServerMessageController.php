<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Http\Requests\ServerMessageRequest;
use App\Interfaces\MinecraftServerInterface;
use App\Services\ServerStatusService;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

class ServerMessageController extends Controller
{
    /**
     * Writes a message in the chat of the players connected, as the server: to tell them, for instance, that it
     * is going to stop for a while.
     */
    public function store(ServerMessageRequest $request, MinecraftServerInterface $server, ServerStatusService $status): RedirectResponse
    {
        if (! $status->current()['online']) {
            $this->flashMessage(tl('server_offline_no_message'), MessageTypes::WARNING);

            return back();
        }

        try {
            $server->say($request->string('message')->value());
        } catch (RuntimeException $exception) {
            report($exception);
            $this->flashMessage(tl('console_not_available'), MessageTypes::WARNING);

            return back();
        }

        $this->flashMessage(tl('message_sent'));

        return back();
    }
}
