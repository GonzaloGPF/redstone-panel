<?php

use Illuminate\Support\Facades\Schedule;

// The players who connect and disconnect, and the version of the server (see BedrockLogService)
Schedule::command('minecraft:read-log')->everyMinute()->withoutOverlapping();

// The backup of the world the server plays, at the time of the machine (see the config of minecraft)
Schedule::command('minecraft:backup')
    ->dailyAt(config()->string('minecraft.backup_time'))
    ->timezone(config()->string('minecraft.log_timezone'));

// The worlds that have been in the trash longer than minecraft.trash_days, at the time of the machine
Schedule::command('minecraft:purge-trash')
    ->dailyAt('04:30')
    ->timezone(config()->string('minecraft.log_timezone'));
