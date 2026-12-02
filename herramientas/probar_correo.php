<?php
// Prueba el envío de correo con la configuración actual.
// Uso (desde la carpeta del proyecto):  php herramientas/probar_correo.php tu-correo@gmail.com
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;

$CONFIG = require __DIR__ . '/../app/config.php';
function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
require __DIR__ . '/../app/correo.php';

$para = $argv[1] ?? '';
if (!filter_var($para, FILTER_VALIDATE_EMAIL)) exit("Uso: php herramientas/probar_correo.php tu-correo@ejemplo.com\n");
if ($CONFIG['correo_modo'] !== 'smtp') exit("correo_modo no es 'smtp': los correos solo se guardan en data/correos/.\n");
if ($CONFIG['smtp_clave'] === '') exit("Falta la contraseña (smtp_clave) en app/config.local.php.\n");

echo "Enviando a $para por {$CONFIG['smtp_host']}:{$CONFIG['smtp_puerto']} ({$CONFIG['smtp_seguridad']})...\n";
try {
    enviar_correo($para, 'Prueba de correo – ExamenVial',
        "Si lees esto, el envío de correos de ExamenVial funciona.",
        '<p>Si lees esto, el envío de correos de <b>ExamenVial</b> funciona. ✅</p>');
    echo "Enviado. Revisa la bandeja de entrada (y spam).\n";
} catch (Throwable $ex) {
    echo "ERROR: " . $ex->getMessage() . "\n";
    exit(1);
}
