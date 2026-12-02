<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/acceso.php';
require __DIR__ . '/app/admin_util.php';

$yo = requiere_admin();
$GRATIS = (int) $CONFIG['usos_gratis'];

// ---------- Crear usuario ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear') {
    verificar_csrf();
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $email  = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $pass   = (string) ($_POST['password'] ?? '');
    $rol    = ($_POST['rol'] ?? '') === 'admin' ? 'admin' : 'usuario';
    if ($nombre === '' || mb_strlen($nombre) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('Completa un nombre y un correo válidos.', 'error');
    } elseif ($err = validar_password($pass)) {
        flash($err, 'error');
    } elseif (email_en_uso($email)) {
        flash('Ya existe una cuenta con ese correo.', 'error');
    } else {
        db()->prepare('INSERT INTO usuarios (nombre, email, password_hash, rol, activo, email_verificado) VALUES (?, ?, ?, ?, 1, 1)')
            ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT), $rol]);
        $nuevo = (int) db()->lastInsertId();
        $msg = "Usuario {$email} creado.";
        if ($rol === 'usuario' && !empty($_POST['con_pago'])) {
            $hasta = cambiar_acceso($nuevo, 'pago', (int) $CONFIG['meses_acceso'], (float) $CONFIG['precio'], 'Creado por el administrador', (int) $yo['id']);
            $msg .= ' Acceso hasta el ' . fecha_larga($hasta) . '.';
        }
        flash($msg);
        redirigir('admin_usuario.php?id=' . $nuevo);
    }
    redirigir('admin.php');
}

// ---------- Listado ----------
$base = "rol = 'usuario' AND activo = 1 AND email_verificado = 1";
$FILTROS = [
    'por_habilitar' => ["$base AND acceso_hasta IS NULL AND intentos >= $GRATIS", 'Por habilitar'],
    'por_vencer'    => ["$base AND acceso_hasta > NOW() AND acceso_hasta <= NOW() + INTERVAL 5 DAY", 'Vencen en 5 días'],
    'con_acceso'    => ["$base AND acceso_hasta > NOW()", 'Con acceso'],
    'vencidos'      => ["$base AND acceso_hasta <= NOW()", 'Vencidos'],
    'prueba'        => ["$base AND acceso_hasta IS NULL AND intentos < $GRATIS", 'Con prueba gratis'],
    'sin_verificar' => ["email_verificado = 0", 'Correo sin confirmar'],
    'bloqueados'    => ["activo = 0", 'Bloqueados'],
    'admins'        => ["rol = 'admin'", 'Admins'],
    'todos'         => ["1 = 1", 'Todos'],
];
$filtro = (string) ($_GET['f'] ?? 'por_habilitar');
$verPagos = $filtro === 'pagos';
if (!$verPagos && !isset($FILTROS[$filtro])) $filtro = 'por_habilitar';
$q = trim((string) ($_GET['q'] ?? ''));
$volver = 'admin.php?' . http_build_query(['f' => $filtro, 'q' => $q]);

$conteos = [];
foreach ($FILTROS as $k => [$cond]) $conteos[$k] = (int) db()->query("SELECT COUNT(*) FROM usuarios WHERE $cond")->fetchColumn();

$buscar = '';
$params = [];
if ($q !== '') { $buscar = ' AND (u.nombre LIKE ? OR u.email LIKE ?)'; $params = ["%$q%", "%$q%"]; }

if ($verPagos) {
    $st = db()->prepare("SELECT p.*, u.nombre, u.email, a.nombre AS admin_nombre FROM pagos p
                          JOIN usuarios u ON u.id = p.usuario_id LEFT JOIN usuarios a ON a.id = p.admin_id
                          WHERE 1 = 1 $buscar ORDER BY p.creado_en DESC, p.id DESC LIMIT 500");
    $st->execute($params);
    $pagos = $st->fetchAll();
    $resumen = db()->query("SELECT
        COALESCE(SUM(CASE WHEN tipo = 'pago' AND creado_en >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN monto END), 0) AS mes,
        COUNT(CASE WHEN tipo = 'pago' AND creado_en >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN 1 END) AS n_mes,
        COALESCE(SUM(CASE WHEN tipo = 'pago' THEN monto END), 0) AS total
        FROM pagos")->fetch();
} else {
    // los filtros usan columnas sin prefijo: se aplican sobre el alias u
    $cond = preg_replace('/\b(rol|activo|email_verificado|acceso_hasta|intentos)\b/', 'u.$1', $FILTROS[$filtro][0]);
    $st = db()->prepare("SELECT u.id, u.nombre, u.email, u.rol, u.activo, u.email_verificado, u.intentos, u.creado_en, u.ultimo_login,
                                u.acceso_hasta, (u.acceso_hasta > NOW()) AS vigente,
                                (SELECT COUNT(*) FROM pagos p WHERE p.usuario_id = u.id AND p.tipo = 'pago') AS n_pagos
                           FROM usuarios u WHERE $cond $buscar ORDER BY u.creado_en DESC LIMIT 500");
    $st->execute($params);
    $usuarios = $st->fetchAll();
}

cabecera('Usuarios', $yo); ?>
<div class="container">
  <h2 class="section-title">Administración de usuarios</h2>
  <p class="muted admin-ayuda">Cuando alguien te envíe la captura del Yape, búscalo por su correo y pulsa <strong>Registrar pago</strong>: tendrá acceso por <?= (int) $CONFIG['meses_acceso'] === 1 ? '1 mes' : (int) $CONFIG['meses_acceso'] . ' meses' ?> (si aún tenía tiempo, se suma). En <strong>Gestionar</strong> puedes editar sus datos y agregar o quitar tiempo.</p>
  <?php if ($CONFIG['correo_modo'] !== 'smtp'): ?>
    <div class="alert alert--error">Los correos de verificación <strong>no se están enviando</strong> (modo de pruebas: se guardan en <code>data/correos/</code>). Configura el SMTP en <code>app/config.local.php</code>.</div>
  <?php endif; ?>
  <?php mostrar_flash(); ?>

  <div class="tabs">
    <?php foreach ($FILTROS as $k => [, $txt]): ?>
      <a class="tab <?= $filtro === $k ? 'tab--sel' : '' ?>" href="?f=<?= $k ?>&q=<?= urlencode($q) ?>"><?= e($txt) ?> (<?= $conteos[$k] ?>)</a>
    <?php endforeach; ?>
    <a class="tab <?= $verPagos ? 'tab--sel' : '' ?>" href="?f=pagos&q=<?= urlencode($q) ?>">💰 Historial de pagos</a>
    <form class="tabs__search" method="get">
      <input type="hidden" name="f" value="<?= e($filtro) ?>">
      <input type="search" name="q" class="search" placeholder="Buscar por nombre o correo" value="<?= e($q) ?>">
    </form>
  </div>

<?php if ($verPagos): ?>
  <div class="resumen-pagos">
    <div><span>Cobrado este mes</span><strong>S/ <?= number_format((float) $resumen['mes'], 2) ?></strong><small><?= (int) $resumen['n_mes'] ?> pagos</small></div>
    <div><span>Total histórico</span><strong>S/ <?= number_format((float) $resumen['total'], 2) ?></strong></div>
  </div>
  <div class="table-wrap">
    <table class="tabla">
      <thead><tr><th>Fecha</th><th>Usuario</th><th>Movimiento</th><th>Periodo</th><th>Nota</th><th>Registrado por</th></tr></thead>
      <tbody>
      <?php if (!$pagos): ?><tr><td colspan="6" class="muted center">Todavía no hay movimientos.</td></tr><?php endif; ?>
      <?php foreach ($pagos as $p): ?>
        <tr>
          <td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($p['creado_en']))) ?></td>
          <td><a href="admin_usuario.php?id=<?= (int) $p['usuario_id'] ?>"><strong><?= e($p['nombre']) ?></strong></a><br><span class="muted"><?= e($p['email']) ?></span></td>
          <td><?= movimiento($p) ?></td>
          <td class="nowrap"><?= e(date('d/m/Y', strtotime($p['desde']))) ?> → <strong><?= e(date('d/m/Y', strtotime($p['hasta']))) ?></strong></td>
          <td><?= e($p['nota']) ?></td>
          <td><?= e($p['admin_nombre'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="tabla">
      <thead><tr><th>Usuario</th><th>Acceso</th><th>Prácticas</th><th>Registro</th><th>Último ingreso</th><th>Acciones</th></tr></thead>
      <tbody>
      <?php if (!$usuarios): ?>
        <tr><td colspan="6" class="muted center">No hay usuarios en esta lista.</td></tr>
      <?php endif; ?>
      <?php foreach ($usuarios as $u): $id = (int) $u['id']; $soyYo = $id === (int) $yo['id']; ?>
        <tr>
          <td>
            <a href="admin_usuario.php?id=<?= $id ?>"><strong><?= e($u['nombre']) ?></strong></a><?= $soyYo ? ' <span class="tema">tú</span>' : '' ?>
            <?= $u['rol'] === 'admin' ? ' <span class="tema">admin</span>' : '' ?><br>
            <span class="muted"><?= e($u['email']) ?></span>
            <?php if (!$u['email_verificado']): ?><br><span class="badge badge--wait">Correo sin confirmar</span><?php endif; ?>
          </td>
          <td><?= estado_acceso($u, $GRATIS) ?></td>
          <td><?= (int) $u['intentos'] ?><?= $u['n_pagos'] ? '<br><small class="muted">' . (int) $u['n_pagos'] . ' pago' . ($u['n_pagos'] > 1 ? 's' : '') . '</small>' : '' ?></td>
          <td class="nowrap"><?= e(date('d/m/Y', strtotime($u['creado_en']))) ?></td>
          <td class="nowrap"><?= $u['ultimo_login'] ? e(date('d/m/Y H:i', strtotime($u['ultimo_login']))) : '—' ?></td>
          <td class="acciones">
            <?php if ($u['rol'] !== 'admin' && $u['activo'] && $u['email_verificado']): ?>
              <?= boton_pago($u, $volver) ?>
            <?php endif; ?>
            <a class="btn btn--sm btn--ghost" href="admin_usuario.php?id=<?= $id ?>">Gestionar</a>
            <?php if (!$soyYo): ?>
              <?= boton_accion('eliminar', $id, 'Eliminar', 'btn--danger-sm', $volver, '¿Eliminar definitivamente la cuenta de ' . $u['email'] . ' y su historial? No se puede deshacer.') ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

  <details class="panel crear">
    <summary><strong>+ Crear usuario</strong></summary>
    <form method="post" class="crear__form"><?= csrf_campo() ?>
      <input type="hidden" name="accion" value="crear">
      <label class="field"><span>Nombre</span><input name="nombre" required maxlength="120"></label>
      <label class="field"><span>Correo</span><input type="email" name="email" required maxlength="190"></label>
      <label class="field"><span>Contraseña</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label class="field"><span>Rol</span><select name="rol"><option value="usuario">Usuario</option><option value="admin">Administrador</option></select></label>
      <label class="check"><input type="checkbox" name="con_pago" value="1"> Registrar pago (<?= (int) $CONFIG['meses_acceso'] ?> mes)</label>
      <button class="btn btn--primary">Crear usuario</button>
    </form>
  </details>
</div>
<?php pie();
