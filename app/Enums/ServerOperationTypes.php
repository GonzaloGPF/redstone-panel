<?php

namespace App\Enums;

/**
 * What an operation does to the server, besides upgrading it (see ServerUpgrade): both stop it for a while.
 */
enum ServerOperationTypes: string
{
    /** The server plays another of its worlds: the target is the folder of the world */
    case SWITCH_WORLD = 'switch_world';

    /** The world of a backup replaces the one of the server, and is played: the target is the name of the backup */
    case RESTORE_BACKUP = 'restore_backup';
}
