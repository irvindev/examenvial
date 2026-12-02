<?php
// Configuración. En producción, crea app/config.local.php con tus datos reales
// (ese archivo no se sube al repositorio) y devuelve un array con las claves que quieras cambiar.
$config = [
    'db_host' => '127.0.0.1',
    'db_name' => 'facilito_mtc',
    'db_user' => 'root',
    'db_pass' => '',

    // Intentos de login fallidos permitidos por correo+IP antes de bloquear 15 minutos
    'max_intentos' => 5,

    // ---------- Acceso y pago ----------
    'usos_gratis'   => 1,            // simulacros/prácticas gratuitas por cuenta
    'precio'        => 10,           // soles, por cada periodo de acceso
    'meses_acceso'  => 1,            // meses de acceso completo por cada pago validado
    'zona_horaria'  => 'America/Lima',
    'yape_numero'   => '933982666',  // número al que se yapea
    'yape_titular'  => '',           // nombre que aparece en Yape (opcional, para que el usuario verifique)
    'whatsapp'      => '51933982666',// con código de país (51 = Perú), sin + ni espacios

    // ---------- Correo (verificación de cuentas) ----------
    // Dirección pública del sitio, para los enlaces de los correos. Ej: 'https://examenvial.site'
    // Si se deja vacía se deduce de la petición (en producción conviene fijarla).
    'url_base'       => '',
    // 'smtp' = envía de verdad · 'log' = solo guarda los correos en data/correos/ (pruebas locales)
    'correo_modo'    => 'log',
    'correo_de'      => 'hola@examenvial.site',
    'correo_nombre'  => 'ExamenVial',
    'smtp_host'      => '',            // ej. smtp.gmail.com, smtp-relay.brevo.com, mail.tudominio.com
    'smtp_puerto'    => 587,
    'smtp_seguridad' => 'tls',         // 'tls' (STARTTLS, puerto 587) o 'ssl' (puerto 465)
    'smtp_usuario'   => '',
    'smtp_clave'     => '',
    'horas_enlace'   => 24,            // validez del enlace de verificación
    'deploy_secreto' => '',            // secreto del webhook de GitHub (api/desplegar.php); vacío = desactivado
];

if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_merge($config, require __DIR__ . '/config.local.php');
}

return $config;
