<?php

return [
    'locale' => 'en_US',
    'description' => 'Panel of a private Minecraft Bedrock server: its status, its players, its worlds and its backups.',
    'image_alt' => ':app, the panel of a Minecraft Bedrock server',
    'pages' => [
        'root' => [
            'title' => ':app · Minecraft Bedrock server',
            'description' => 'See whether the server is online, who is playing now and which world is active.',
        ],
        // Keyed by the name of the route: about.show
        'about' => [
            'show' => [
                'title' => 'About :app',
                'description' => 'What :app is, what it does and what it is built with: Laravel, Inertia with SSR, Vue and PrimeVue.',
            ],
        ],
    ],
];
