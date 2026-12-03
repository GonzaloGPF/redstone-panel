<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerWorldCreateRequest;
use App\Http\Requests\ServerWorldRequest;
use App\Http\Requests\ServerWorldTrashRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

/**
 * The worlds of the server: a new one, which the server plays (store), another one to play (update), and one to the
 * trash (destroy). They run in the queue when they can, and the dashboard follows them.
 */
class ServerWorldController extends Controller
{
    /**
     * Creates a new world with the seed given, or a random one: the server restarts to generate it, and plays it.
     */
    public function store(ServerWorldCreateRequest $request, ServerOperationService $operations): RedirectResponse
    {
        return $this->operate($operations, ServerOperationTypes::CREATE_WORLD, $request->string('name')->trim()->value(), 'world_create_started', [
            'seed' => $request->string('seed')->trim()->value(),
        ]);
    }

    /**
     * Switches the world the server plays.
     */
    public function update(ServerWorldRequest $request, ServerOperationService $operations): RedirectResponse
    {
        return $this->operate($operations, ServerOperationTypes::SWITCH_WORLD, $request->string('folder')->value(), 'world_switch_started');
    }

    /**
     * Moves a world the server does not play to the trash, where it stays minecraft.trash_days.
     */
    public function destroy(ServerWorldTrashRequest $request, ServerOperationService $operations): RedirectResponse
    {
        return $this->operate($operations, ServerOperationTypes::TRASH_WORLD, $request->string('folder')->value(), 'world_trash_started');
    }

    /**
     * @param  array<string, string>|null  $payload
     */
    private function operate(ServerOperationService $operations, ServerOperationTypes $type, string $target, string $started, ?array $payload = null): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start($type, $target, $payload);

        $this->flashMessage(tl($started));

        return back();
    }
}
