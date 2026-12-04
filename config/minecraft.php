<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Driver
    |--------------------------------------------------------------------------
    |
    | "bedrock" talks to the real server, and "fake" gives believable data without touching any server,
    | for the tests and a public demo.
    |
    */

    'driver' => env('MINECRAFT_DRIVER', 'fake'),

    /*
    |--------------------------------------------------------------------------
    | Server
    |--------------------------------------------------------------------------
    |
    | The address the players connect to, which the panel shows to its users. The status does not come from the
    | network (the NetherNet transport does not answer the classic ping) but from the service and the log.
    |
    */

    'host' => env('MINECRAFT_HOST', '127.0.0.1'),

    'port' => (int) env('MINECRAFT_PORT', 19132),

    /*
    |--------------------------------------------------------------------------
    | Status cache
    |--------------------------------------------------------------------------
    |
    | Seconds the status is kept before the server is asked again, however many pages are open.
    |
    */

    'status_ttl' => (int) env('MINECRAFT_STATUS_TTL', 15),

    /*
    |--------------------------------------------------------------------------
    | Installation
    |--------------------------------------------------------------------------
    |
    | Where the Bedrock server is installed in the machine of the panel, and the systemd service that runs it.
    | The upgrade keeps the previous installation next to it, with the ".bak" suffix, as the manual script did.
    | The panel runs as the user of the server, which needs to stop and start the service without a password:
    | see the README.
    |
    */

    'server_path' => env('MINECRAFT_SERVER_PATH', '/home/minecraft/bedrock-server'),

    'service' => env('MINECRAFT_SERVICE', 'bedrock'),

    'systemctl' => env('MINECRAFT_SYSTEMCTL', '/usr/bin/systemctl'),

    /*
    |--------------------------------------------------------------------------
    | Console
    |--------------------------------------------------------------------------
    |
    | The FIFO that systemd gives the server as its standard input (bedrock.socket): what is written in it reaches
    | the console of the server, as the messages to the players. See the README.
    |
    */

    'console_path' => env('MINECRAFT_CONSOLE_PATH', '/run/bedrock.stdin'),

    /*
    |--------------------------------------------------------------------------
    | Log and backups
    |--------------------------------------------------------------------------
    |
    | The service writes the output of the server to log_path (StandardOutput=append:...): the panel reads it every
    | minute for the players and the version. Its lines have the time of the machine, in log_timezone.
    | The page of the logs leaves out the lines of log_hidden, which the server repeats by itself every few minutes.
    | The backups are the files of backups_path.
    |
    */

    'log_path' => env('MINECRAFT_LOG_PATH', '/home/minecraft/logs/bedrock.log'),

    'log_timezone' => env('MINECRAFT_LOG_TIMEZONE', 'Europe/Madrid'),

    'log_hidden' => ['Running AutoCompaction...'],

    'backups_path' => env('MINECRAFT_BACKUPS_PATH', '/home/minecraft/backups'),

    /*
    |--------------------------------------------------------------------------
    | Daily backup
    |--------------------------------------------------------------------------
    |
    | The world the server plays is backed up every day at backup_time (the time of the machine, log_timezone), and
    | the last backups_kept backups of each world are kept. The rest of the worlds do not change: their last backups
    | stay.
    |
    */

    'backup_time' => env('MINECRAFT_BACKUP_TIME', '04:00'),

    'backups_kept' => (int) env('MINECRAFT_BACKUPS_KEPT', 3),

    /*
    |--------------------------------------------------------------------------
    | Trash and imports
    |--------------------------------------------------------------------------
    |
    | The worlds deleted from the panel go to trash_path, outside the worlds of the server, and are deleted for
    | good after trash_days. The .mcworld files uploaded to import a world wait in imports_path until the queue
    | adds them, and can be up to import_max megabytes (PHP and the web server must take them too: see the README).
    |
    */

    'trash_path' => env('MINECRAFT_TRASH_PATH', '/home/minecraft/worlds-trash'),

    'trash_days' => (int) env('MINECRAFT_TRASH_DAYS', 30),

    'imports_path' => env('MINECRAFT_IMPORTS_PATH', storage_path('app/private/world-imports')),

    'import_max' => (int) env('MINECRAFT_IMPORT_MAX', 512),

    /*
    |--------------------------------------------------------------------------
    | Addons
    |--------------------------------------------------------------------------
    |
    | The packs uploaded to the panel (.mcpack and .mcaddon files, which wait in imports_path too) are kept in
    | addons_path, a folder per pack named after its UUID, outside the installation of the server, so an upgrade
    | does not lose them. A world plays a pack with a copy of it in its own folder, as a .mcworld carries them, so
    | its backups have them. The packs deleted from the panel go to addons_trash_path for trash_days.
    |
    */

    'addons_path' => env('MINECRAFT_ADDONS_PATH', '/home/minecraft/addons'),

    'addons_trash_path' => env('MINECRAFT_ADDONS_TRASH_PATH', '/home/minecraft/addons-trash'),

    /*
    |--------------------------------------------------------------------------
    | Restart warning
    |--------------------------------------------------------------------------
    |
    | Seconds the players are given, after a warning in the chat, before the server restarts to read new settings.
    | 0 restarts it without warning.
    |
    */

    'restart_warning' => (int) env('MINECRAFT_RESTART_WARNING', 15),

    /*
    |--------------------------------------------------------------------------
    | Releases
    |--------------------------------------------------------------------------
    |
    | The download links of minecraft.net come from this endpoint: the same one its download page uses.
    | The latest release is kept for release_ttl seconds.
    |
    */

    'releases_url' => env('MINECRAFT_RELEASES_URL', 'https://net-secondary.web.minecraft-services.net/api/v1.0/download/links'),

    'release_type' => 'serverBedrockLinux',

    'release_ttl' => (int) env('MINECRAFT_RELEASE_TTL', 6 * 60 * 60),

    /*
    |--------------------------------------------------------------------------
    | Upgrade
    |--------------------------------------------------------------------------
    |
    | Seconds to wait for the server to answer again after an upgrade, before it is rolled back.
    |
    */

    'upgrade_wait' => (int) env('MINECRAFT_UPGRADE_WAIT', 90),

];
