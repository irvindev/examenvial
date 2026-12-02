<?php
// Webhook de GitHub: en cada push a main actualiza el sitio con "git pull".
// Se activa poniendo 'deploy_secreto' en app/config.local.php y el mismo secreto en el webhook de GitHub.
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');

$CONFIG  = require __DIR__ . '/../app/config.php';
$secreto = (string) ($CONFIG['deploy_secreto'] ?? '');
if ($secreto === '' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(404); exit; }

$cuerpo = (string) file_get_contents('php://input');
$firma  = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if (!hash_equals('sha256=' . hash_hmac('sha256', $cuerpo, $secreto), $firma)) { http_response_code(403); exit("Firma inválida\n"); }

$evento = (string) ($_SERVER['HTTP_X_GITHUB_EVENT'] ?? '');
if ($evento === 'ping') exit("pong\n");
$datos = json_decode($cuerpo, true);
if ($evento !== 'push' || ($datos['ref'] ?? '') !== 'refs/heads/main') exit("Ignorado\n");

if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
    http_response_code(500); exit("exec() está deshabilitado en este PHP\n");
}

$raiz = dirname(__DIR__);
$home = getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : '');
if ($home === '') $home = '/home/' . get_current_user();
putenv("HOME=$home");   // git necesita HOME para usar ~/.ssh (llave de GitHub)

exec('cd ' . escapeshellarg($raiz) . ' && git pull --ff-only origin main 2>&1', $salida, $codigo);
$texto = date('Y-m-d H:i:s') . " código=$codigo\n" . implode("\n", $salida) . "\n\n";
@file_put_contents($raiz . '/data/despliegue.log', $texto, FILE_APPEND | LOCK_EX);

http_response_code($codigo === 0 ? 200 : 500);
echo $texto;
