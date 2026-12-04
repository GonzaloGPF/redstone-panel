<?php

namespace App\Enums;

/**
 * The logs the admins can read in the panel
 */
enum LogSources: string
{
    /** What the Bedrock server writes (minecraft.log_path): its starts, the players that join and leave, its errors */
    case SERVER = 'server';

    /** What the panel writes (storage/logs): the errors of the web and of the queue */
    case PANEL = 'panel';
}
