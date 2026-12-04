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

    /** A new world, which the server generates when it starts with it: the target is its folder, and the payload its seed */
    case CREATE_WORLD = 'create_world';

    /** A world of a .mcworld file is added to the worlds: the target is the name of the uploaded file */
    case IMPORT_WORLD = 'import_world';

    /** A world the server does not play goes to the trash: the target is the folder of the world */
    case TRASH_WORLD = 'trash_world';

    /** A world of the trash goes back to the worlds: the target is its name in the trash */
    case RESTORE_WORLD = 'restore_world';

    /** The packs of a .mcpack or .mcaddon file are added to the addons: the target is the name of the uploaded file */
    case INSTALL_ADDON = 'install_addon';

    /** A world plays the addons given and no other one: the target is the folder of the world, and the payload them */
    case UPDATE_WORLD_ADDONS = 'update_world_addons';

    /** An addon leaves the worlds that play it and goes to the trash: the target is its UUID */
    case TRASH_ADDON = 'trash_addon';

    /** An addon of the trash goes back to the addons: the target is its name in the trash */
    case RESTORE_ADDON = 'restore_addon';
}
