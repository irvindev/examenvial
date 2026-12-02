<?php
// Reglas de acceso (práctica gratuita / pago) y selección de preguntas en el servidor.
declare(strict_types=1);

function tiene_acceso_total(array $u): bool
{
    return $u['rol'] === 'admin' || (int) ($u['acceso_vigente'] ?? 0) === 1;
}

/** El usuario pagó alguna vez pero su periodo ya terminó. */
function acceso_vencido(array $u): bool
{
    return $u['rol'] !== 'admin' && !empty($u['acceso_hasta']) && !(int) ($u['acceso_vigente'] ?? 0);
}

function fecha_larga(?string $dt): string
{
    if (!$dt) return '';
    $m = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $t = strtotime($dt);
    return date('j', $t) . ' de ' . $m[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

function dias_restantes(?string $dt): int
{
    return $dt ? max(0, (int) ceil((strtotime($dt) - time()) / 86400)) : 0;
}

/**
 * Cambia el vencimiento del acceso y lo deja en el historial (tabla pagos). Todo en una transacción.
 *  - tipo 'pago'     : suma $cantidad meses (desde el vencimiento actual si sigue vigente, si no desde hoy)
 *  - tipo 'cortesia' : suma (o resta, si es negativo) $cantidad días de la misma forma
 *  - tipo 'ajuste'   : fija la fecha exacta $fecha (o la deja en ahora para quitar el acceso)
 * Devuelve la nueva fecha de vencimiento.
 */
function cambiar_acceso(int $uid, string $tipo, int $cantidad, float $monto, string $nota, int $adminId, ?string $fecha = null): string
{
    $db = db();
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT acceso_hasta, (acceso_hasta IS NOT NULL AND acceso_hasta > NOW()) AS vigente, NOW() AS ahora FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$uid]);
        $u = $st->fetch();
        if (!$u) throw new RuntimeException('El usuario no existe.');
        $desde = $u['vigente'] ? $u['acceso_hasta'] : $u['ahora'];

        if ($tipo === 'pago') {
            $q = $db->prepare('SELECT ? + INTERVAL ? MONTH'); $q->execute([$desde, $cantidad]);
        } elseif ($tipo === 'cortesia') {
            $q = $db->prepare('SELECT ? + INTERVAL ? DAY');   $q->execute([$desde, $cantidad]);
        } else {
            $q = $db->prepare('SELECT ?'); $q->execute([$fecha ?? $u['ahora']]);
        }
        $hasta = (string) $q->fetchColumn();

        $db->prepare('UPDATE usuarios SET acceso_hasta = ?' . ($tipo === 'pago' ? ', pagado_en = NOW()' : '') . ' WHERE id = ?')
           ->execute([$hasta, $uid]);
        $db->prepare('INSERT INTO pagos (usuario_id, monto, meses, desde, hasta, tipo, nota, admin_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$uid, $monto, $tipo === 'pago' ? $cantidad : 0, $desde, $hasta, $tipo, mb_substr($nota, 0, 190), $adminId]);
        $db->commit();
        return $hasta;
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
}

function usos_gratis_restantes(array $u): int
{
    global $CONFIG;
    if (tiene_acceso_total($u)) return PHP_INT_MAX;
    return max(0, (int) $CONFIG['usos_gratis'] - (int) $u['intentos']);
}

function balotario(): array
{
    static $b = null;
    if ($b === null) {
        $b = json_decode((string) file_get_contents(__DIR__ . '/../data/balotario.json'), true, 512, JSON_THROW_ON_ERROR);
    }
    return $b;
}

function categoria(string $id): ?array
{
    foreach (balotario()['categorias'] as $c) if ($c['id'] === $id) return $c;
    return null;
}

/** Datos públicos de las categorías (sin el contenido de las preguntas). */
function categorias_meta(): array
{
    return array_map(fn($c) => [
        'id' => $c['id'], 'clase' => $c['clase'], 'nombre' => $c['nombre'], 'veh' => $c['veh'],
        'desc' => $c['desc'], 'partes' => $c['partes'], 'elegir' => $c['elegir'],
    ], balotario()['categorias']);
}

function estadisticas(): array
{
    $imgs = [];
    foreach (balotario()['preguntas'] as $p) {
        foreach ($p['qi'] ?? [] as $f) $imgs[$f] = 1;
        foreach ($p['oi'] ?? [] as $lista) foreach ($lista as $f) $imgs[$f] = 1;
    }
    return ['preguntas' => count(balotario()['preguntas']), 'imagenes' => count($imgs)];
}

function mezclar(array $a): array
{
    for ($i = count($a) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
    }
    return $a;
}

/** Devuelve los ids de las preguntas para un intento (misma lógica que el examen real). */
function seleccionar_ids(array $c, string $opcion, array $fallos = []): array
{
    $todas = array_values(array_unique(array_merge(...$c['partes'])));
    $total = array_sum($c['elegir']);
    if ($opcion === 'todas') {
        $ids = $todas;
    } elseif ($opcion === 'fallos') {
        $ids = array_values(array_intersect($todas, array_map('intval', $fallos)));
    } else {
        $n = $opcion === 'oficial' ? $total : (int) $opcion;
        $ids = [];
        foreach ($c['partes'] as $k => $parte) {
            $cuantas = $opcion === 'oficial' ? $c['elegir'][$k] : (int) round($n * $c['elegir'][$k] / $total);
            $ids = array_merge($ids, array_slice(mezclar($parte), 0, $cuantas));
        }
    }
    return mezclar($ids);
}

function preguntas_por_ids(array $ids): array
{
    $P = balotario()['preguntas'];
    $out = [];
    foreach ($ids as $id) if (isset($P[$id])) $out[] = ['id' => $id] + $P[$id];
    return $out;
}

/** Datos de pago para el popup. */
function datos_pago(array $u): array
{
    global $CONFIG;
    $accion = acceso_vencido($u) || tiene_acceso_total($u) ? 'renovar' : 'activar';
    $meses  = (int) $CONFIG['meses_acceso'];
    $msg = "Hola, realicé el pago de S/ {$CONFIG['precio']} por Yape para $accion mi acceso de "
         . ($meses === 1 ? '1 mes' : "$meses meses") . " en ExamenVial.\n"
         . "Correo de mi cuenta: {$u['email']}\n"
         . "Adjunto la captura del pago.";
    return [
        'precio'       => $CONFIG['precio'],
        'meses'        => (int) $CONFIG['meses_acceso'],
        'yape_numero'  => $CONFIG['yape_numero'],
        'yape_titular' => $CONFIG['yape_titular'],
        'whatsapp'     => $CONFIG['whatsapp'],
        'wa_link'      => 'https://wa.me/' . preg_replace('/\D/', '', $CONFIG['whatsapp']) . '?text=' . rawurlencode($msg),
    ];
}

/** Respuesta 402 con el motivo según el estado del usuario. */
function motivo_pago(array $u, ?string $motivo = null): array
{
    $vencido = acceso_vencido($u);
    return [
        'error'   => 'pago_requerido',
        'vencido' => $vencido,
        'motivo'  => $vencido ? 'Tu acceso venció el ' . fecha_larga($u['acceso_hasta']) . '. Renuévalo para seguir practicando.'
                               : ($motivo ?? 'Ya usaste tu práctica gratuita.'),
    ];
}

function responder_json(array $data, int $codigo = 200): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    exit(json_encode($data, JSON_UNESCAPED_UNICODE));
}

function verificar_csrf_api(): void
{
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) responder_json(['error' => 'Solicitud no válida. Recarga la página.'], 400);
}
