<?php

namespace App\Enums;

/**
 * The game modes of a Bedrock server (gamemode in server.properties)
 */
enum GameModes: string
{
    case SURVIVAL = 'survival';
    case CREATIVE = 'creative';
    case ADVENTURE = 'adventure';
}
