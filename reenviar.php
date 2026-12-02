<?php
// "Revisa tu correo" + pedir un nuevo enlace de verificación.
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/correo.php';

if (usuario_actual()) redirigir('index.php');

const ESPERA_MINUTOS = 2; // tiempo mínimo entre reenvíos a la misma cuenta

$email = mb_strtolower(trim((string) ($_POST['email'] ?? $_GET['email'] ?? $_SESSION['pendiente_email'] ?? '')));
$aviso = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $st = db()->prepare('SELECT id, verif_enviado_en > NOW() - INTERVAL ' . ESPERA_MINUTOS . ' MINUTE AS reciente
                           FROM usuarios WHERE email = ? AND email_verificado = 0 AND activo = 1');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u && $u['reciente']) {
        $aviso = ['Espera un par de minutos antes de pedir otro enlace.', 'error'];
    } else {
        if ($u && !enviar_verificacion((int) $u['id'])) {
            $aviso = ['No pudimos enviar el correo. Inténtalo de nuevo en unos minutos.', 'error'];
        } else {
            // Mismo mensaje exista o no la cuenta, para no revelar qué correos están registrados
            $aviso = ['Si hay una cuenta pendiente con ese correo, te enviamos un nuevo enlace.', 'ok'];
            $_SESSION['pendiente_email'] = $email;
        }
    }
}

cabecera('Confirma tu correo'); ?>
<div class="container narrow">
  <div class="panel auth center">
    <div class="res-badge">✉️</div>
    <h2>Confirma tu correo</h2>
    <?php mostrar_flash(); ?>
    <?php if ($aviso): ?><div class="alert alert--<?= $aviso[1] ?>"><?= e($aviso[0]) ?></div><?php endif; ?>
    <?php if (isset($_GET['enviado']) && $email !== ''): ?>
      <p>Te enviamos un enlace a <strong><?= e($email) ?></strong>.</p>
    <?php endif; ?>
    <p class="muted">Abre el correo y pulsa <strong>Confirmar mi correo</strong> para activar tu cuenta. Si no lo ves en unos minutos, revisa la carpeta de <strong>spam</strong> o <strong>promociones</strong>.</p>
    <form method="post" class="reenviar">
      <?= csrf_campo() ?>
      <label class="field"><span>¿No te llegó? Pide un nuevo enlace</span>
        <input type="email" name="email" required maxlength="190" value="<?= e($email) ?>" autocomplete="email"></label>
      <button class="btn btn--ghost btn--block">Reenviar enlace</button>
    </form>
    <p class="auth__alt"><a href="login.php">Volver al inicio de sesión</a></p>
  </div>
</div>
<?php pie();
