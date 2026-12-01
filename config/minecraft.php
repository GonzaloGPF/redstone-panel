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
    | Where the Bedrock server listens (UDP), and how long to wait for its answer, in seconds.
    |
    */

    'host' => env('MINECRAFT_HOST', '127.0.0.1'),

    'port' => (int) env('MINECRAFT_PORT', 19132),

    'timeout' => (float) env('MINECRAFT_TIMEOUT', 1.5),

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

    /*
    |--------------------------------------------------------------------------
    | Log and backups
    |--------------------------------------------------------------------------
    |
    | The service writes the output of the server to log_path (StandardOutput=append:...): the panel reads it every
    | minute for the players and the version. Its lines have the time of the machine, in log_timezone.
    | The backups are the files of backups_path.
    |
    */

    'log_path' => env('MINECRAFT_LOG_PATH', '/home/minecraft/logs/bedrock.log'),

    'log_timezone' => env('MINECRAFT_LOG_TIMEZONE', 'Europe/Madrid'),

    'backups_path' => env('MINECRAFT_BACKUPS_PATH', '/home/minecraft/backups'),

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
