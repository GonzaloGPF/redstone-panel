<?php

use Illuminate\Support\Facades\Schedule;

// The players who connect and disconnect, and the version of the server (see BedrockLogService)
Schedule::command('minecraft:read-log')->everyMinute()->withoutOverlapping();
