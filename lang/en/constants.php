<?php

return [
    'roles' => [
        'admin' => 'Admin',
        'coordinator' => 'Coordinator',
        'user' => 'User',
        'expert' => 'Expert',
    ],
    'message_types' => [
        'success' => 'Success',
        'info' => 'Info',
        'warning' => 'Warning',
        'danger' => 'Danger',
    ],
    'currencies' => [
        'euro' => 'Euro',
        'dollar' => 'Dollar',
    ],
    'languages' => [
        'es' => 'Spanish',
        'en' => 'English',
    ],
    'upgrade_statuses' => [
        'pending' => 'Waiting',
        'running' => 'Upgrading',
        'succeeded' => 'Done',
        'failed' => 'Failed',
    ],
    'server_operation_types' => [
        'switch_world' => 'World switch',
        'backup' => 'Backup',
        'restore_backup' => 'Backup restore',
        'update_settings' => 'Settings change',
        'create_world' => 'World creation',
        'import_world' => 'World import',
        'trash_world' => 'World to the trash',
        'restore_world' => 'World restore',
        'install_addon' => 'Addon upload',
        'update_world_addons' => 'World addons',
        'trash_addon' => 'Addon to the trash',
        'restore_addon' => 'Addon restore',
    ],
    'game_modes' => [
        'survival' => 'Survival',
        'creative' => 'Creative',
        'adventure' => 'Adventure',
    ],
    'difficulties' => [
        'peaceful' => 'Peaceful',
        'easy' => 'Easy',
        'normal' => 'Normal',
        'hard' => 'Hard',
    ],
    'player_permission_levels' => [
        'visitor' => 'Visitor',
        'member' => 'Member',
        'operator' => 'Operator',
    ],
    'log_sources' => [
        'server' => 'Server',
        'panel' => 'Panel',
    ],
    'log_levels' => [
        'debug' => 'Debug',
        'info' => 'Info',
        'warning' => 'Warning',
        'error' => 'Error',
    ],
];
