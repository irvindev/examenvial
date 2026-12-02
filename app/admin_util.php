<?php
// Ayudas de presentación del panel de administración.
declare(strict_types=1);

function email_en_uso(string $email, int $excepto = 0): bool
{
    $st = db()->prepare('SELECT 1 FROM usuarios WHERE email = ? AND id <> ?');
    $st->execute([$email, $excepto]);
    return (bool) $st->fetchColumn();
}

/** Suma meses como MySQL (31 ene + 1 mes = 28/29 feb), para mostrar la fecha antes de confirmar. */
function sumar_meses(string $desde, int $meses): string
{
    $d = new DateTime($desde);
    $dia = (int) $d->format('j');
    $d->modify('first day of this month')->modify("+$meses month");
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($dia, (int) $d->format('t')));
    return $d->format('Y-m-d H:i:s');
}

/** Solo se vuelve a páginas del panel (evita redirecciones abiertas). */
function volver_seguro(string $url): string
{
    return preg_match('/^admin(_usuario)?\.php(\?[\w=&%.\-+]*)?$/', $url) ? $url : 'admin.php';
}

function estado_acceso(array $u, int $gratis): string
{
    if (!$u['activo']) return '<span class="badge badge--bad">Bloqueado</span>';
    if ($u['rol'] === 'admin') return '<span class="badge badge--ok">Administrador</span>';
    if ($u['acceso_hasta'] && $u['vigente']) {
        $dias = dias_restantes($u['acceso_hasta']);
        $clase = $dias <= 5 ? 'badge--wait' : 'badge--ok';
        return '<span class="badge ' . $clase . '">Hasta ' . e(date('d/m/Y', strtotime($u['acceso_hasta']))) . '</span>'
             . '<br><small class="muted">' . ($dias <= 1 ? 'vence hoy o mañana' : "quedan $dias días") . '</small>';
    }
    if ($u['acceso_hasta']) return '<span class="badge badge--bad">Vencido</span><br><small class="muted">el ' . e(date('d/m/Y', strtotime($u['acceso_hasta']))) . '</small>';
    if ((int) $u['intentos'] >= $gratis) return '<span class="badge badge--wait">Prueba usada</span>';
    return '<span class="badge">Prueba disponible</span>';
}

function movimiento(array $p): string
{
    return match ($p['tipo']) {
        'pago'     => '<span class="badge badge--ok">Pago S/ ' . number_format((float) $p['monto'], 2) . '</span> <small class="muted">+' . (int) $p['meses'] . ' mes' . ($p['meses'] > 1 ? 'es' : '') . '</small>',
        'cortesia' => '<span class="badge">Tiempo ' . ((strtotime($p['hasta']) >= strtotime($p['desde'])) ? 'agregado' : 'quitado') . '</span>',
        default    => '<span class="badge badge--wait">Fecha ajustada</span>',
    };
}

function boton_accion(string $accion, int $id, string $texto, string $clase, string $volver, string $confirmar = '', array $extra = []): string
{
    $on = $confirmar ? ' onsubmit="return confirm(' . e(json_encode($confirmar, JSON_UNESCAPED_UNICODE)) . ')"' : '';
    $html = '<form method="post" action="admin_usuario.php" class="inline"' . $on . '>' . csrf_campo()
          . '<input type="hidden" name="accion" value="' . e($accion) . '">'
          . '<input type="hidden" name="id" value="' . $id . '">'
          . '<input type="hidden" name="volver" value="' . e($volver) . '">';
    foreach ($extra as $k => $v) $html .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    return $html . '<button class="btn btn--sm ' . $clase . '">' . e($texto) . '</button></form>';
}

/** Botón rápido "Registrar pago" con confirmación que muestra la nueva fecha de vencimiento. */
function boton_pago(array $u, string $volver): string
{
    global $CONFIG;
    $meses = (int) $CONFIG['meses_acceso'];
    $desde = ($u['acceso_hasta'] && $u['vigente']) ? $u['acceso_hasta'] : date('Y-m-d H:i:s');
    $hasta = date('d/m/Y', strtotime(sumar_meses($desde, $meses)));
    $renueva = $u['acceso_hasta'] && $u['vigente'];
    $texto = ($renueva ? 'Renovar' : 'Registrar pago') . ' +' . $meses . ' mes';
    $conf  = "¿Registrar pago de S/ {$CONFIG['precio']} de {$u['email']}?\nTendrá acceso hasta el $hasta.";
    return boton_accion('pago', (int) $u['id'], $texto, 'btn--primary', $volver, $conf);
}
