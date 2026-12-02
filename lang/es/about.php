<?php

return [
    'title' => 'Sobre RedstonePanel',
    'lead' => 'El panel de control de un pequeño servidor privado de Minecraft.',
    'general_title' => 'Qué es',
    'general_intro' => 'RedstonePanel es el panel del servidor de Minecraft Bedrock que tengo para jugar con amigos. Desde aquí cualquiera puede ver si el servidor está encendido, quién ha jugado y cuánto, y en qué versión está. Todo lo que lo cambia (actualizarlo, cambiar de mundo, restaurar una copia o escribir en el chat) solo lo pueden hacer los administradores.',
    'feature_status' => 'Si está encendido, desde cuándo, quién juega ahora y en qué mundo.',
    'feature_players' => 'Quién ha jugado y cuánto tiempo, con las horas de cada mes y de cada día.',
    'feature_upgrades' => 'Avisa cuando sale una versión nueva de Bedrock y se actualiza con un clic.',
    'feature_worlds' => 'Varios mundos, con copias de seguridad diarias que se pueden restaurar.',
    'feature_messages' => 'Mensajes en el chat del juego, para avisar antes de parar el servidor.',
    'technical_title' => 'Cómo está hecho',
    'technical_intro' => 'RedstonePanel es también un proyecto de portfolio: una aplicación real en producción, pequeña, pero hecha con el mismo stack y los mismos estándares que uso en mi trabajo.',
    'highlight_ssr' => 'Renderizado en el servidor con Inertia SSR: la primera carga llega ya pintada y con estilos, y los datos lentos llegan después, como props diferidas con esqueletos.',
    'highlight_server' => 'El panel vive en la misma máquina que el servidor: lee su log para saber quién juega, controla su servicio de systemd y escribe en su consola a través de un FIFO.',
    'highlight_operations' => 'Las actualizaciones, los cambios de mundo, las restauraciones y las copias se ejecutan en cola, de una en una, con un registro paso a paso y vuelta atrás si algo falla.',
    'highlight_backups' => 'Copias de seguridad consistentes con el servidor en marcha: save hold, save query y save resume, copiando cada fichero con la longitud que indica el servidor.',
    'highlight_quality' => 'Más de 700 tests con Pest, incluidos tests de navegador, análisis estático con Larastan y despliegue continuo con GitHub Actions en cada push.',
    'stack' => 'Stack',
    'links_title' => 'Para verlo de cerca',
    'personal_site' => 'Mi página personal',
    'source_code' => 'El código, en GitHub',
];
