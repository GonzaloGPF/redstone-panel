<?php

namespace App\Policies;

use App\Enums\Roles;
use App\Models\Player;
use App\Models\User;

/**
 * The players of the log are for the admins, who link them to the users of the panel.
 */
class PlayerPolicy
{
    public function viewAny(User $user): bool
    {
        return hasRole(Roles::ADMIN, $user);
    }

    /**
     * Determine whether the user can link the player to a user, or unlink them.
     */
    public function update(User $user, Player $player): bool
    {
        return hasRole(Roles::ADMIN, $user);
    }
}
