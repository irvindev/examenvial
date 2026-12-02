<?php
// Enlace del correo de verificación. Se confirma con un botón (POST) y no al abrir el enlace,
// porque algunos correos (Outlook, antivirus) abren los enlaces solos y gastarían el token.
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

$token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
$valido = preg_match('/^[a-f0-9]{64}$/', $token) === 1;

$u = null;
if ($valido) {
    $st = db()->prepare('SELECT id, nombre, email, activo FROM usuarios
                          WHERE verif_token_hash = ? AND verif_expira > NOW() AND email_verificado = 0');
    $st->execute([hash('sha256', $token)]);
    $u = $st->fetch() ?: null;
}

if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $st = db()->prepare('UPDATE usuarios SET email_verificado = 1, verif_token_hash = NULL, verif_expira = NULL
                          WHERE id = ? AND email_verificado = 0');
    $st->execute([$u['id']]);
    unset($_SESSION['pendiente_email']);
    if ((int) $u['activo'] === 1) {
        iniciar_sesion($u);
        redirigir('index.php');
    }
    flash('Correo confirmado. Tu cuenta está bloqueada; comunícate con el administrador.', 'error');
    redirigir('login.php');
}

cabecera('Confirmar correo'); ?>
<div class="container narrow">
  <div class="panel auth center">
    <?php if ($u): ?>
      <div class="res-badge">✉️</div>
      <h2>Confirma tu correo</h2>
      <p class="muted">Hola <?= e(explode(' ', trim($u['nombre']))[0]) ?>, confirma que <strong><?= e($u['email']) ?></strong> es tu correo para activar tu cuenta.</p>
      <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="t" value="<?= e($token) ?>">
        <button class="btn btn--primary btn--lg btn--block">Confirmar mi correo</button>
      </form>
    <?php else: ?>
      <div class="res-badge">⚠️</div>
      <h2>Enlace no válido</h2>
      <p class="muted">El enlace venció, ya se usó o se pidió uno más nuevo. Si ya confirmaste tu correo, solo inicia sesión.</p>
      <a class="btn btn--primary btn--block" href="login.php">Iniciar sesión</a>
      <p class="auth__alt"><a href="reenviar.php">Pedir un nuevo enlace</a></p>
    <?php endif; ?>
  </div>
</div>
<?php pie();
