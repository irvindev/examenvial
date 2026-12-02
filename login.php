<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

if (usuario_actual()) redirigir('index.php');

$error = null;
$pendiente = false;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass  = (string) ($_POST['password'] ?? '');
    $ip    = ip_cliente();

    // Bloqueo temporal tras varios intentos fallidos
    $st = db()->prepare('SELECT COUNT(*) FROM login_intentos WHERE email = ? AND ip = ? AND creado_en > (NOW() - INTERVAL 15 MINUTE)');
    $st->execute([$email, $ip]);
    if ((int) $st->fetchColumn() >= $CONFIG['max_intentos']) {
        $error = 'Demasiados intentos fallidos. Espera 15 minutos e inténtalo de nuevo.';
    } else {
        $st = db()->prepare('SELECT id, nombre, password_hash, activo, email_verificado FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if (!$u || !password_verify($pass, $u['password_hash'])) {
            db()->prepare('INSERT INTO login_intentos (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
            $error = 'Correo o contraseña incorrectos.';
        } elseif ((int) $u['activo'] !== 1) {
            $error = 'Tu cuenta está bloqueada. Comunícate con el administrador.';
        } elseif ((int) $u['email_verificado'] !== 1) {
            $pendiente = true;
            $error = 'Todavía no confirmaste tu correo. Abre el enlace que te enviamos (revisa también spam).';
        } else {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            db()->prepare('DELETE FROM login_intentos WHERE email = ? AND ip = ?')->execute([$email, $ip]);
            iniciar_sesion($u);
            redirigir('index.php');
        }
    }
}

cabecera('Iniciar sesión'); ?>
<div class="container narrow">
  <form class="panel auth" method="post">
    <h2>Iniciar sesión</h2>
    <p class="muted">Ingresa para practicar con los balotarios oficiales del examen de reglas.</p>
    <?php mostrar_flash(); ?>
    <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?><?php if ($pendiente): ?> <a href="reenviar.php?email=<?= urlencode($email) ?>">Pedir nuevo enlace</a><?php endif; ?></div><?php endif; ?>
    <?= csrf_campo() ?>
    <label class="field"><span>Correo</span><input type="email" name="email" required autocomplete="username" value="<?= e($email) ?>" autofocus></label>
    <label class="field"><span>Contraseña</span><input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn--primary btn--lg btn--block">Ingresar</button>
    <p class="auth__alt">¿No tienes cuenta? <a href="registro.php">Regístrate</a></p>
  </form>
</div>
<?php pie();
