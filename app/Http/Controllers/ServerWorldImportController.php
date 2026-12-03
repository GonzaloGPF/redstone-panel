<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerWorldImportRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class ServerWorldImportController extends Controller
{
    /**
     * Adds the world of a .mcworld file to the worlds of the server: the file waits in minecraft.imports_path until
     * the queue unpacks it. The server goes on playing its world.
     */
    public function store(ServerWorldImportRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $name = Str::ulid()->toBase32().'.mcworld';
        $request->file('world')?->move(config()->string('minecraft.imports_path'), $name);

        $operations->start(ServerOperationTypes::IMPORT_WORLD, $name);

        $this->flashMessage(tl('world_import_started'));

        return back();
    }
}
