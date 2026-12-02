<?php
// Gestionar un usuario: datos, tiempo de acceso, historial de pagos y acciones de cuenta.
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/acceso.php';
require __DIR__ . '/app/admin_util.php';

$yo = requiere_admin();
$GRATIS = (int) $CONFIG['usos_gratis'];

function cargar_usuario(int $id): ?array
{
    $st = db()->prepare('SELECT u.*, (u.acceso_hasta > NOW()) AS vigente FROM usuarios u WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// ---------- Acciones ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);
    $volver = volver_seguro((string) ($_POST['volver'] ?? "admin_usuario.php?id=$id"));
    $u = cargar_usuario($id);
    if (!$u) { flash('El usuario no existe.', 'error'); redirigir('admin.php'); }
    $soyYo = $id === (int) $yo['id'];
    $nota  = trim((string) ($_POST['nota'] ?? ''));

    // Un admin no puede bloquearse, quitarse el rol ni eliminarse (evita quedarse sin administradores)
    if ($soyYo && in_array($accion, ['bloquear', 'eliminar'], true)) {
        flash('No puedes hacer eso con tu propia cuenta.', 'error');
        redirigir($volver);
    }

    try {
        switch ($accion) {
            case 'pago':
                $meses = max(1, min(12, (int) ($_POST['meses'] ?? $CONFIG['meses_acceso'])));
                $monto = isset($_POST['monto']) && $_POST['monto'] !== '' ? (float) $_POST['monto'] : (float) $CONFIG['precio'] * $meses;
                if ($monto < 0 || $monto > 10000) { flash('Monto no válido.', 'error'); break; }
                // evita registrar dos veces el mismo pago por un doble clic
                $st = db()->prepare("SELECT 1 FROM pagos WHERE usuario_id = ? AND tipo = 'pago' AND creado_en > NOW() - INTERVAL 30 SECOND");
                $st->execute([$id]);
                if ($st->fetchColumn()) { flash('Ya se registró un pago para este usuario hace unos segundos.', 'error'); break; }
                $hasta = cambiar_acceso($id, 'pago', $meses, $monto, $nota, (int) $yo['id']);
                flash("Pago registrado: {$u['email']} tiene acceso hasta el " . fecha_larga($hasta) . '. Solo tiene que recargar la página.');
                break;

            case 'tiempo':
                $dias = (int) ($_POST['dias'] ?? 0) * (($_POST['signo'] ?? '+') === '-' ? -1 : 1);
                if ($dias === 0 || abs($dias) > 365) { flash('Indica entre 1 y 365 días.', 'error'); break; }
                $hasta = cambiar_acceso($id, 'cortesia', $dias, 0, $nota, (int) $yo['id']);
                flash(($dias > 0 ? "Se agregaron $dias días" : 'Se quitaron ' . -$dias . ' días') . '. Acceso hasta el ' . fecha_larga($hasta)
                      . (strtotime($hasta) <= time() ? ' (ya vencido).' : '.'));
                break;

            case 'fijar':
                $f = DateTime::createFromFormat('!Y-m-d', (string) ($_POST['fecha'] ?? ''));
                if (!$f || $f->format('Y') < 2020 || $f->format('Y') > 2100) { flash('Fecha no válida.', 'error'); break; }
                $hasta = cambiar_acceso($id, 'ajuste', 0, 0, $nota ?: 'Fecha fijada por el administrador', (int) $yo['id'], $f->format('Y-m-d 23:59:59'));
                flash('Acceso fijado hasta el ' . fecha_larga($hasta) . '.');
                break;

            case 'quitar':
                cambiar_acceso($id, 'ajuste', 0, 0, $nota ?: 'Acceso quitado', (int) $yo['id']);
                flash("Se quitó el acceso a {$u['email']}.");
                break;

            case 'editar':
                $nombre = trim((string) ($_POST['nombre'] ?? ''));
                $email  = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
                $rol    = ($_POST['rol'] ?? '') === 'admin' ? 'admin' : 'usuario';
                if ($nombre === '' || mb_strlen($nombre) > 120) { flash('Escribe un nombre válido.', 'error'); break; }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) { flash('Escribe un correo válido.', 'error'); break; }
                if (email_en_uso($email, $id)) { flash('Ese correo ya lo usa otra cuenta.', 'error'); break; }
                if ($soyYo && $rol !== 'admin') { flash('No puedes quitarte el rol de administrador.', 'error'); break; }
                db()->prepare('UPDATE usuarios SET nombre = ?, email = ?, rol = ? WHERE id = ?')->execute([$nombre, $email, $rol, $id]);
                flash('Datos actualizados.');
                break;

            case 'reiniciar_prueba':
                db()->prepare('UPDATE usuarios SET intentos = 0 WHERE id = ?')->execute([$id]);
                flash("{$u['email']} tiene de nuevo su práctica gratuita.");
                break;
            case 'verificar_correo':
                db()->prepare('UPDATE usuarios SET email_verificado = 1, verif_token_hash = NULL, verif_expira = NULL WHERE id = ?')->execute([$id]);
                flash('Correo marcado como verificado.');
                break;
            case 'bloquear':
                db()->prepare('UPDATE usuarios SET activo = 0 WHERE id = ?')->execute([$id]);
                flash("{$u['email']} bloqueado. Pierde el acceso de inmediato.");
                break;
            case 'desbloquear':
                db()->prepare('UPDATE usuarios SET activo = 1 WHERE id = ?')->execute([$id]);
                flash("{$u['email']} desbloqueado.");
                break;
            case 'password':
                $pass = (string) ($_POST['password'] ?? '');
                if ($err = validar_password($pass)) { flash($err, 'error'); break; }
                db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                flash('Contraseña actualizada.');
                break;
            case 'eliminar':
                db()->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);
                flash("{$u['email']} eliminado.");
                redirigir(str_starts_with($volver, 'admin_usuario.php') ? 'admin.php' : $volver);
            default:
                flash('Acción no válida.', 'error');
        }
    } catch (Throwable $ex) {
        error_log('ExamenVial admin: ' . $ex->getMessage());
        flash('No se pudo completar la acción. Inténtalo de nuevo.', 'error');
    }
    redirigir($volver);
}

// ---------- Ficha ----------
$id = (int) ($_GET['id'] ?? 0);
$u = cargar_usuario($id);
if (!$u) { flash('El usuario no existe.', 'error'); redirigir('admin.php'); }
$soyYo = $id === (int) $yo['id'];
$aqui  = "admin_usuario.php?id=$id";

$st = db()->prepare('SELECT p.*, a.nombre AS admin_nombre FROM pagos p LEFT JOIN usuarios a ON a.id = p.admin_id WHERE p.usuario_id = ? ORDER BY p.creado_en DESC, p.id DESC');
$st->execute([$id]);
$historial = $st->fetchAll();
$st = db()->prepare('SELECT categoria, modo, preguntas, gratis, creado_en FROM practicas WHERE usuario_id = ? ORDER BY creado_en DESC LIMIT 10');
$st->execute([$id]);
$practicas = $st->fetchAll();

$vigente = $u['acceso_hasta'] && $u['vigente'];
$meses   = (int) $CONFIG['meses_acceso'];
$nuevaFecha = date('d/m/Y', strtotime(sumar_meses($vigente ? $u['acceso_hasta'] : date('Y-m-d H:i:s'), $meses)));

cabecera($u['nombre'], $yo); ?>
<div class="container">
  <p class="volver"><a href="admin.php">← Volver a usuarios</a></p>
  <h2 class="section-title"><?= e($u['nombre']) ?> <?= $soyYo ? '<span class="tema">tú</span>' : '' ?></h2>
  <?php mostrar_flash(); ?>

  <div class="ficha">
    <!-- Acceso -->
    <section class="panel">
      <h3>Acceso</h3>
      <div class="ficha__estado"><?= estado_acceso($u, $GRATIS) ?></div>
      <?php if ($vigente): ?>
        <p class="muted">Vence el <strong><?= e(fecha_larga($u['acceso_hasta'])) ?></strong> a las <?= e(date('H:i', strtotime($u['acceso_hasta']))) ?>.</p>
      <?php endif; ?>

      <?php if ($u['rol'] !== 'admin'): ?>
        <form method="post" class="ficha__form" onsubmit="return confirm('¿Registrar este pago? El acceso se extenderá desde <?= $vigente ? 'su vencimiento actual' : 'hoy' ?>.')">
          <?= csrf_campo() ?><input type="hidden" name="accion" value="pago"><input type="hidden" name="id" value="<?= $id ?>">
          <h4>💰 Registrar pago</h4>
          <div class="fila">
            <label class="field"><span>Meses</span><input type="number" name="meses" min="1" max="12" value="<?= $meses ?>"></label>
            <label class="field"><span>Monto (S/)</span><input type="number" name="monto" min="0" step="0.01" value="<?= e((string) $CONFIG['precio']) ?>"></label>
          </div>
          <label class="field"><span>Nota (N° de operación Yape, opcional)</span><input name="nota" maxlength="190" placeholder="Ej. operación 12345678"></label>
          <button class="btn btn--primary btn--block"><?= $vigente ? 'Renovar' : 'Registrar pago' ?> · acceso hasta <?= e($nuevaFecha) ?> (1 mes)</button>
        </form>

        <form method="post" class="ficha__form">
          <?= csrf_campo() ?><input type="hidden" name="accion" value="tiempo"><input type="hidden" name="id" value="<?= $id ?>">
          <h4>⏱ Agregar o quitar tiempo</h4>
          <div class="fila">
            <label class="field"><span>Acción</span><select name="signo"><option value="+">Agregar</option><option value="-">Quitar</option></select></label>
            <label class="field"><span>Días</span><input type="number" name="dias" min="1" max="365" value="7" required></label>
          </div>
          <label class="field"><span>Motivo (opcional)</span><input name="nota" maxlength="190" placeholder="Ej. compensación por falla"></label>
          <button class="btn btn--ghost btn--block">Aplicar</button>
        </form>

        <form method="post" class="ficha__form">
          <?= csrf_campo() ?><input type="hidden" name="accion" value="fijar"><input type="hidden" name="id" value="<?= $id ?>">
          <h4>📅 Fijar fecha de vencimiento</h4>
          <div class="fila">
            <label class="field"><span>Acceso hasta (incluido)</span><input type="date" name="fecha" required value="<?= $u['acceso_hasta'] ? e(date('Y-m-d', strtotime($u['acceso_hasta']))) : '' ?>"></label>
            <button class="btn btn--ghost">Guardar fecha</button>
          </div>
        </form>

        <div class="ficha__acciones">
          <?php if ($vigente): ?>
            <?= boton_accion('quitar', $id, 'Quitar acceso ahora', 'btn--danger-sm', $aqui, '¿Quitar el acceso a ' . $u['email'] . '? Verá el aviso de pago.') ?>
          <?php endif; ?>
          <?php if ((int) $u['intentos'] >= $GRATIS && !$vigente): ?>
            <?= boton_accion('reiniciar_prueba', $id, 'Dar otra práctica gratis', 'btn--ghost', $aqui) ?>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <p class="muted">Los administradores tienen acceso completo siempre.</p>
      <?php endif; ?>
    </section>

    <!-- Datos -->
    <section class="panel">
      <h3>Datos</h3>
      <form method="post" class="ficha__form">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="editar"><input type="hidden" name="id" value="<?= $id ?>">
        <label class="field"><span>Nombre</span><input name="nombre" required maxlength="120" value="<?= e($u['nombre']) ?>"></label>
        <label class="field"><span>Correo</span><input type="email" name="email" required maxlength="190" value="<?= e($u['email']) ?>"></label>
        <label class="field"><span>Rol</span><select name="rol" <?= $soyYo ? 'disabled' : '' ?>>
          <option value="usuario" <?= $u['rol'] === 'usuario' ? 'selected' : '' ?>>Usuario</option>
          <option value="admin" <?= $u['rol'] === 'admin' ? 'selected' : '' ?>>Administrador</option></select></label>
        <?php if ($soyYo): ?><input type="hidden" name="rol" value="admin"><?php endif; ?>
        <button class="btn btn--primary">Guardar cambios</button>
      </form>

      <dl class="ficha__datos">
        <dt>Correo</dt><dd><?= $u['email_verificado'] ? '✅ confirmado' : '⚠️ sin confirmar' ?></dd>
        <dt>Registro</dt><dd><?= e(date('d/m/Y H:i', strtotime($u['creado_en']))) ?></dd>
        <dt>Último ingreso</dt><dd><?= $u['ultimo_login'] ? e(date('d/m/Y H:i', strtotime($u['ultimo_login']))) : '—' ?></dd>
        <dt>Prácticas</dt><dd><?= (int) $u['intentos'] ?></dd>
        <dt>Estado</dt><dd><?= $u['activo'] ? 'Activo' : 'Bloqueado' ?></dd>
      </dl>

      <form method="post" class="ficha__form">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="password"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="fila">
          <label class="field"><span>Nueva contraseña</span><input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
          <button class="btn btn--ghost">Cambiar</button>
        </div>
      </form>

      <div class="ficha__acciones">
        <?php if (!$u['email_verificado']): ?><?= boton_accion('verificar_correo', $id, 'Marcar correo verificado', 'btn--ghost', $aqui) ?><?php endif; ?>
        <?php if (!$soyYo): ?>
          <?= $u['activo']
                ? boton_accion('bloquear', $id, 'Bloquear', 'btn--ghost', $aqui, '¿Bloquear a ' . $u['email'] . '? No podrá iniciar sesión.')
                : boton_accion('desbloquear', $id, 'Desbloquear', 'btn--ghost', $aqui) ?>
          <?= boton_accion('eliminar', $id, 'Eliminar cuenta', 'btn--danger-sm', $aqui, '¿Eliminar definitivamente la cuenta de ' . $u['email'] . ' y su historial? No se puede deshacer.') ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <section class="panel">
    <h3>Historial de pagos y tiempo</h3>
    <div class="table-wrap">
      <table class="tabla">
        <thead><tr><th>Fecha</th><th>Movimiento</th><th>Periodo</th><th>Nota</th><th>Registrado por</th></tr></thead>
        <tbody>
        <?php if (!$historial): ?><tr><td colspan="5" class="muted center">Sin movimientos.</td></tr><?php endif; ?>
        <?php foreach ($historial as $p): ?>
          <tr>
            <td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($p['creado_en']))) ?></td>
            <td><?= movimiento($p) ?></td>
            <td class="nowrap"><?= e(date('d/m/Y', strtotime($p['desde']))) ?> → <strong><?= e(date('d/m/Y', strtotime($p['hasta']))) ?></strong></td>
            <td><?= e($p['nota']) ?></td>
            <td><?= e($p['admin_nombre'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($practicas): ?>
  <section class="panel">
    <h3>Últimas prácticas</h3>
    <div class="table-wrap">
      <table class="tabla">
        <thead><tr><th>Fecha</th><th>Categoría</th><th>Modo</th><th>Preguntas</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($practicas as $p): ?>
          <tr><td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($p['creado_en']))) ?></td><td><?= e($p['categoria']) ?></td>
              <td><?= $p['modo'] === 'practica' ? 'Práctica' : 'Simulacro' ?></td><td><?= (int) $p['preguntas'] ?></td>
              <td><?= $p['gratis'] ? '<span class="badge">gratis</span>' : '' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>
</div>
<?php pie();
