<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlayerRequest;
use App\Models\Player;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Inertia\Response;

/**
 * The players of the log of the server, and the users of the panel they are.
 */
class PlayerController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Player::class);

        return $this->renderCollection('Players/PlayerIndex', Player::class, ['with' => ['user']]);
    }

    /**
     * Links the player to a user of the panel, whose gamertag becomes the one of the player, so they can join with
     * it; another user that had it loses it. Unlinking them takes the gamertag away from their user too, as it is
     * not theirs. The allowlist and the permissions of the server follow.
     */
    public function update(Player $player, PlayerRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($player, $request) {
            $user = $request->filled('user_id') ? User::query()->findOrFail($request->string('user_id')->value()) : null;

            // Nobody else joins with the gamertag of the player: when unlinking, not even their user
            User::query()
                ->whereRaw('lower(gamertag) = ?', [mb_strtolower($player->name)])
                ->when($user, fn ($query) => $query->whereKeyNot($user->id))
                ->get()
                ->each(fn (User $other) => $other->update(['gamertag' => null]));

            $player->update(['user_id' => $user?->id]);
            $user?->update(['gamertag' => $player->name]);
        });

        $this->flashMessage(tAction('updated', 'player'));

        return Redirect::back();
    }
}
