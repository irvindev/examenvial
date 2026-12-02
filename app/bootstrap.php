<?php
// Arranque común: sesión segura, conexión a la base de datos y funciones de ayuda.
declare(strict_types=1);

$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['zona_horaria']);

// ---------- Sesión ----------
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('examenvial_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

// ---------- Base de datos ----------
function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $pdo = new PDO(
            "mysql:host={$CONFIG['db_host']};dbname={$CONFIG['db_name']};charset=utf8mb4",
            $CONFIG['db_user'],
            $CONFIG['db_pass'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        // Misma hora en PHP y MySQL (los vencimientos se calculan en la base)
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    }
    return $pdo;
}

// ---------- Utilidades ----------
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null, string $tipo = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'tipo' => $tipo];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verificar_csrf(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Solicitud no válida. Vuelve a cargar la página e inténtalo de nuevo.');
    }
}

// ---------- Usuarios ----------
// Se lee de la base en cada petición: si el admin deshabilita a alguien, pierde el acceso al instante.
function usuario_actual(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, nombre, email, rol, activo, intentos, email_verificado, acceso_hasta,
                                       (acceso_hasta IS NOT NULL AND acceso_hasta > NOW()) AS acceso_vigente FROM usuarios WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $fila = $st->fetch();
        if ($fila && (int) $fila['activo'] === 1 && (int) $fila['email_verificado'] === 1) {
            $u = $fila;
        } else {
            unset($_SESSION['uid']);
        }
    }
    return $u;
}

function requiere_login(bool $api = false): array
{
    $u = usuario_actual();
    if (!$u) {
        if ($api) {
            http_response_code(401);
            header('Content-Type: application/json');
            exit(json_encode(['error' => 'No autenticado']));
        }
        redirigir('login.php');
    }
    return $u;
}

function requiere_admin(): array
{
    $u = requiere_login();
    if ($u['rol'] !== 'admin') {
        http_response_code(403);
        exit('Acceso solo para administradores.');
    }
    return $u;
}

function iniciar_sesion(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    db()->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?')->execute([$u['id']]);
}

function ip_cliente(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function validar_password(string $p): ?string
{
    if (mb_strlen($p) < 8) return 'La contraseña debe tener al menos 8 caracteres.';
    if (mb_strlen($p) > 200) return 'La contraseña es demasiado larga.';
    return null;
}

function hay_admin(): bool
{
    return (bool) db()->query("SELECT 1 FROM usuarios WHERE rol = 'admin' AND activo = 1 LIMIT 1")->fetchColumn();
}

// URL de un recurso con versión según su fecha de modificación (evita que el navegador use una copia vieja)
function asset(string $ruta): string
{
    $f = __DIR__ . '/../' . $ruta;
    return e($ruta) . (is_file($f) ? '?v=' . filemtime($f) : '');
}
