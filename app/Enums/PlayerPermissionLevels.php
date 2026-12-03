<?php

namespace App\Enums;

/**
 * What a player who joins for the first time can do (default-player-permission-level in server.properties)
 */
enum PlayerPermissionLevels: string
{
    case VISITOR = 'visitor';
    case MEMBER = 'member';
    case OPERATOR = 'operator';
}
