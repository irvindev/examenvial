<?php
// Instalación: crea las tablas y el primer administrador.
// Solo funciona mientras no exista ningún administrador activo.
declare(strict_types=1);

$CONFIG = require __DIR__ . '/app/config.php';

// Crear la base de datos si no existe (en hosting compartido suele crearse desde el panel)
try {
    $pdo = new PDO("mysql:host={$CONFIG['db_host']};charset=utf8mb4", $CONFIG['db_user'], $CONFIG['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $CONFIG['db_name']) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $ex) {
    // sin permiso para crear bases de datos: se asume que ya existe
}

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

try {
    require_once __DIR__ . '/app/migrar.php';
    aplicar_migraciones(db());
} catch (PDOException $ex) {
    http_response_code(500);
    exit('No se pudo conectar o crear las tablas. Revisa app/config.php. Detalle: ' . e($ex->getMessage()));
}

if (hay_admin()) {
    cabecera('Instalación');
    echo '<div class="container narrow"><div class="panel"><h2>La instalación ya está completa</h2>'
       . '<p class="muted">Ya existe un administrador. Por seguridad, esta página no hace nada más.</p>'
       . '<a class="btn btn--primary btn--block" href="login.php">Ir al inicio de sesión</a></div></div>';
    pie();
    exit;
}

$error = null;
$nombre = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $email  = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass   = (string) ($_POST['password'] ?? '');
    $pass2  = (string) ($_POST['password2'] ?? '');

    if ($nombre === '' || mb_strlen($nombre) > 120) $error = 'Escribe un nombre válido.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Escribe un correo válido.';
    elseif ($e = validar_password($pass)) $error = $e;
    elseif ($pass !== $pass2) $error = 'Las contraseñas no coinciden.';
    else {
        $st = db()->prepare('SELECT id FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        if ($id = $st->fetchColumn()) {
            db()->prepare("UPDATE usuarios SET nombre = ?, password_hash = ?, rol = 'admin', activo = 1, email_verificado = 1 WHERE id = ?")
                ->execute([$nombre, password_hash($pass, PASSWORD_DEFAULT), $id]);
        } else {
            db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol, activo, email_verificado) VALUES (?, ?, ?, 'admin', 1, 1)")
                ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        }
        flash('Administrador creado. Ya puedes iniciar sesión.');
        redirigir('login.php');
    }
}

cabecera('Instalación'); ?>
<div class="container narrow">
  <form class="panel auth" method="post" autocomplete="off">
    <h2>Instalación: crear administrador</h2>
    <p class="muted">Las tablas de la base de datos están listas. Crea la cuenta del administrador, que será quien habilite a los demás usuarios.</p>
    <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_campo() ?>
    <label class="field"><span>Nombre</span><input name="nombre" required maxlength="120" value="<?= e($nombre) ?>"></label>
    <label class="field"><span>Correo</span><input type="email" name="email" required maxlength="190" value="<?= e($email) ?>"></label>
    <label class="field"><span>Contraseña (mínimo 8 caracteres)</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label class="field"><span>Repite la contraseña</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn--primary btn--lg btn--block">Crear administrador</button>
  </form>
</div>
<?php pie();
