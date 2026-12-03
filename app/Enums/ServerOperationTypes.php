<?php

namespace App\Enums;

/**
 * What an operation does to the server, besides upgrading it (see ServerUpgrade). Only one runs at a time, as the
 * switches and the restores stop the server, and a backup must not copy a world while it is replaced.
 */
enum ServerOperationTypes: string
{
    /** The server plays another of its worlds: the target is the folder of the world */
    case SWITCH_WORLD = 'switch_world';

    /** The world of a backup replaces the one of the server, and is played: the target is the name of the backup */
    case RESTORE_BACKUP = 'restore_backup';

    /** A backup of a world, with the server playing it or not: the target is the folder of the world */
    case BACKUP = 'backup';

    /** New settings in server.properties, which the server reads when it starts: the payload has them */
    case UPDATE_SETTINGS = 'update_settings';
}
