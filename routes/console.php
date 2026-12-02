<?php

use Illuminate\Support\Facades\Schedule;

// The players who connect and disconnect, and the version of the server (see BedrockLogService)
Schedule::command('minecraft:read-log')->everyMinute()->withoutOverlapping();

// The backup of the world the server plays, at the time of the machine (see the config of minecraft)
Schedule::command('minecraft:backup')
    ->dailyAt(config()->string('minecraft.backup_time'))
    ->timezone(config()->string('minecraft.log_timezone'));
