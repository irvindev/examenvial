<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/correo.php';

if (usuario_actual()) redirigir('index.php');

const REGISTROS_POR_IP_HORA = 5;

$error = null;
$nombre = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $email  = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass   = (string) ($_POST['password'] ?? '');
    $pass2  = (string) ($_POST['password2'] ?? '');
    $ip     = ip_cliente();

    $st = db()->prepare('SELECT COUNT(*) FROM usuarios WHERE registro_ip = ? AND creado_en > NOW() - INTERVAL 1 HOUR');
    $st->execute([$ip]);

    if ((int) $st->fetchColumn() >= REGISTROS_POR_IP_HORA) $error = 'Se crearon demasiadas cuentas desde tu conexión. Inténtalo más tarde.';
    elseif ($nombre === '' || mb_strlen($nombre) > 120) $error = 'Escribe tu nombre.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) $error = 'Escribe un correo válido.';
    elseif (!checkdnsrr(substr(strrchr($email, '@'), 1), 'MX') && !checkdnsrr(substr(strrchr($email, '@'), 1), 'A')) $error = 'El dominio de ese correo no existe. Revisa que esté bien escrito.';
    elseif ($e = validar_password($pass)) $error = $e;
    elseif ($pass !== $pass2) $error = 'Las contraseñas no coinciden.';
    else {
        $st = db()->prepare('SELECT email_verificado FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $existe = $st->fetch();
        if ($existe) {
            $error = (int) $existe['email_verificado'] === 1
                ? 'Ya existe una cuenta con ese correo.'
                : 'Ya existe una cuenta con ese correo pendiente de confirmar. Revisa tu bandeja o pide un nuevo enlace.';
        } else {
            // La cuenta queda pendiente hasta confirmar el correo; luego tiene su práctica gratuita
            db()->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol, activo, email_verificado, registro_ip) VALUES (?, ?, ?, 'usuario', 1, 0, ?)")
                ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT), $ip]);
            $ok = enviar_verificacion((int) db()->lastInsertId());
            $_SESSION['pendiente_email'] = $email;
            if (!$ok) flash('Tu cuenta se creó, pero no pudimos enviar el correo. Pide un nuevo enlace en unos minutos.', 'error');
            redirigir('reenviar.php?enviado=1');
        }
    }
}

cabecera('Crear cuenta'); ?>
<div class="container narrow">
  <form class="panel auth" method="post">
    <h2>Crear cuenta</h2>
    <p class="muted">Crea tu cuenta, confirma tu correo y haz tu primer simulacro o práctica gratis.</p>
    <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?><?php if (str_contains($error, 'pendiente')): ?> <a href="reenviar.php?email=<?= urlencode($email) ?>">Pedir nuevo enlace</a><?php endif; ?></div><?php endif; ?>
    <?= csrf_campo() ?>
    <label class="field"><span>Nombre completo</span><input name="nombre" required maxlength="120" value="<?= e($nombre) ?>" autocomplete="name"></label>
    <label class="field"><span>Correo (te enviaremos un enlace para confirmarlo)</span><input type="email" name="email" required maxlength="190" value="<?= e($email) ?>" autocomplete="email"></label>
    <label class="field"><span>Contraseña (mínimo 8 caracteres)</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label class="field"><span>Repite la contraseña</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn--primary btn--lg btn--block">Registrarme</button>
    <p class="auth__alt">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
  </form>
</div>
<?php pie();
