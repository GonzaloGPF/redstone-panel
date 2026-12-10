<?php

return [
    'locale' => 'es_ES',
    'description' => 'Panel de un servidor privado de Minecraft Bedrock: su estado, sus jugadores, sus mundos y sus copias de seguridad.',
    'image_alt' => ':app, el panel de un servidor de Minecraft Bedrock',
    'pages' => [
        'root' => [
            'title' => ':app · Servidor de Minecraft Bedrock',
            'description' => 'El panel de un servidor privado de Minecraft Bedrock: su estado, sus jugadores, sus actualizaciones y sus mundos.',
        ],
        // Keyed by the name of the route: server.show, about.show
        'server' => [
            'show' => [
                'title' => 'El servidor · :app',
                'description' => 'Mira si el servidor está en línea, quién juega ahora y qué mundo está activo.',
            ],
        ],
        'about' => [
            'show' => [
                'title' => 'Sobre :app',
                'description' => 'Qué es :app, qué hace y con qué está hecho: Laravel, Inertia con SSR, Vue y PrimeVue.',
            ],
        ],
    ],
];
