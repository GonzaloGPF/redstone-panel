<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerAddonImportRequest;
use App\Http\Requests\ServerAddonTrashRequest;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class ServerAddonController extends Controller
{
    /**
     * Adds the packs of a .mcpack or .mcaddon file to the addons: the file waits in minecraft.imports_path until the
     * queue unpacks it. The worlds that played an older version of them get the new one.
     */
    public function store(ServerAddonImportRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $file = $request->file('addon');
        $name = Str::ulid()->toBase32().'.'.strtolower($file?->getClientOriginalExtension() ?: 'mcpack');
        $file?->move(config()->string('minecraft.imports_path'), $name);

        $operations->start(ServerOperationTypes::INSTALL_ADDON, $name);

        $this->flashMessage(tl('addon_install_started'));

        return back();
    }

    /**
     * Takes an addon out of the worlds that play it and moves it to the trash, in the queue.
     */
    public function destroy(ServerAddonTrashRequest $request, ServerOperationService $operations): RedirectResponse
    {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(ServerOperationTypes::TRASH_ADDON, $request->string('uuid')->value());

        $this->flashMessage(tl('addon_trash_started'));

        return back();
    }
}
