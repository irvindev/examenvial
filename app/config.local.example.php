<?php
// PLANTILLA: cópiala como app/config.local.php en el servidor y completa los datos.
// config.local.php NO se sube a GitHub (está en .gitignore) y "git pull" no lo toca.
return [
    'url_base' => 'https://examenvial.site',

    // cPanel > Bases de datos MySQL
    'db_host' => 'localhost',
    'db_name' => 'aarztxxr_examenvial',
    'db_user' => 'aarztxxr_examenvial',
    'db_pass' => '',

    // Correo hola@examenvial.site
    'correo_modo'    => 'smtp',
    'correo_de'      => 'hola@examenvial.site',
    'correo_nombre'  => 'ExamenVial',
    'smtp_host'      => 'bh8954.banahosting.com',
    'smtp_puerto'    => 465,
    'smtp_seguridad' => 'ssl',
    'smtp_usuario'   => 'hola@examenvial.site',
    'smtp_clave'     => '',

    // Despliegue automático (webhook de GitHub). Genera uno con: openssl rand -hex 32
    'deploy_secreto' => '',

    // Opcional
    // 'yape_titular' => 'Nombre como aparece en Yape',
];
