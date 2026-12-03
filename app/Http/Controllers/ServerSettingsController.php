<?php

namespace App\Http\Controllers;

use App\Enums\MessageTypes;
use App\Enums\ServerOperationTypes;
use App\Http\Requests\ServerSettingsRequest;
use App\Services\Minecraft\ServerPropertiesService;
use App\Services\ServerOperationService;
use Illuminate\Http\RedirectResponse;

class ServerSettingsController extends Controller
{
    /**
     * Writes the new settings in server.properties and restarts the server, so it reads them, when it can be: it
     * runs in the queue, warning the players first, and the dashboard follows it.
     */
    public function update(
        ServerSettingsRequest $request,
        ServerOperationService $operations,
        ServerPropertiesService $properties,
    ): RedirectResponse {
        if ($reason = $operations->reasonNotToOperate()) {
            $this->flashMessage($reason, MessageTypes::WARNING);

            return back();
        }

        $operations->start(
            ServerOperationTypes::UPDATE_SETTINGS,
            'server.properties',
            $properties->propertiesOf($request->settings()),
        );

        $this->flashMessage(tl('settings_update_started'));

        return back();
    }
}
