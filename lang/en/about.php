<?php

return [
    'title' => 'About RedstonePanel',
    'lead' => 'The control panel of a small private Minecraft server.',
    'general_title' => 'What it is',
    'general_intro' => 'RedstonePanel is the panel of the Minecraft Bedrock server I run to play with friends. Here anybody can see whether the server is up, who has played and for how long, and which version it runs. Everything that changes it (upgrading it, switching its world, restoring a backup or writing in the chat) is only for the admins.',
    'feature_status' => 'Whether it is up, since when, who is playing now and in which world.',
    'feature_players' => 'Who has played and for how long, with the hours of each month and each day.',
    'feature_upgrades' => 'It tells when a new Bedrock release is out, and upgrades with one click.',
    'feature_worlds' => 'Several worlds, with daily backups that can be restored.',
    'feature_messages' => 'Messages in the chat of the game, to warn before stopping the server.',
    'technical_title' => 'How it is built',
    'technical_intro' => 'RedstonePanel is also a portfolio project: a real app in production, small, but built with the same stack and standards I use at work.',
    'highlight_ssr' => 'Server-side rendering with Inertia SSR: the first load arrives painted and styled, and the slow data comes after, as deferred props with skeletons.',
    'highlight_server' => 'The panel lives in the same machine as the server: it reads its log to know who plays, controls its systemd service and writes to its console through a FIFO.',
    'highlight_operations' => 'Upgrades, world switches, restores and backups run in a queue, one at a time, with a step-by-step log and a rollback when something fails.',
    'highlight_backups' => 'Consistent backups while the server runs: save hold, save query and save resume, copying each file with the length the server tells.',
    'highlight_quality' => 'More than 700 tests with Pest, browser tests included, static analysis with Larastan and continuous deployment with GitHub Actions on every push.',
    'stack' => 'Stack',
    'links_title' => 'For a closer look',
    'personal_site' => 'My personal site',
    'source_code' => 'The code, on GitHub',
];
