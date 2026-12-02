<?php
// Inicia un simulacro o práctica: comprueba el acceso, descuenta el uso y entrega SOLO las preguntas de este intento.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/acceso.php';
require __DIR__ . '/../app/progreso.php';

$u = requiere_login(true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder_json(['error' => 'Método no permitido'], 405);
verificar_csrf_api();

$in     = json_decode((string) file_get_contents('php://input'), true) ?: [];
$cat    = categoria((string) ($in['cat'] ?? ''));
$modo   = ($in['modo'] ?? '') === 'practica' ? 'practica' : 'examen';
$opcion = (string) ($in['opcion'] ?? 'oficial');
if (!$cat) responder_json(['error' => 'Categoría no válida'], 400);
if (!in_array($opcion, ['oficial', '10', '20', 'todas', 'fallos', 'tema'], true)) responder_json(['error' => 'Opción no válida'], 400);

$total = tiene_acceso_total($u);
// La práctica gratuita solo puede ser en formato oficial o corta (no el balotario completo)
if (!$total && in_array($opcion, ['todas', 'fallos', 'tema'], true)) {
    responder_json(motivo_pago($u, 'Esta opción es solo para cuentas con acceso completo.'), 402);
}

if ($opcion === 'tema') {
    // Repaso de un tema: primero las que falló, luego las que nunca respondió, luego el resto (máx. 20)
    $tema = (string) ($in['tema'] ?? '');
    $P = balotario()['preguntas'];
    $ult = ultimas_respuestas((int) $u['id']);
    $grupos = [[], [], []];
    foreach (ids_categoria($cat) as $id) {
        if ($P[$id]['t'] !== $tema) continue;
        $grupos[!isset($ult[$id]) ? 1 : ($ult[$id] ? 2 : 0)][] = $id;
    }
    $ids = mezclar(array_slice(array_merge(...array_map('mezclar', $grupos)), 0, 20));
} else {
    $fallos = is_array($in['fallos'] ?? null) ? array_slice($in['fallos'], 0, 2000) : [];
    if ($opcion === 'fallos') {
        // también las que el servidor sabe que falló la última vez (aunque sea en otro dispositivo)
        $fallos = array_merge($fallos, array_keys(array_filter(ultimas_respuestas((int) $u['id']), fn($ok) => !$ok)));
    }
    $ids = seleccionar_ids($cat, $opcion, $fallos);
}
if (!$ids) responder_json(['error' => 'No hay preguntas para esta opción.'], 400);

// Descontar el uso de forma atómica: si no tiene acceso total, solo pasa si le quedan usos gratis
$st = db()->prepare(
    "UPDATE usuarios SET intentos = intentos + 1
      WHERE id = ? AND activo = 1 AND (rol = 'admin' OR acceso_hasta > NOW() OR intentos < ?)"
);
$st->execute([$u['id'], (int) $CONFIG['usos_gratis']]);
if ($st->rowCount() !== 1) {
    responder_json(motivo_pago($u), 402);
}

db()->prepare('INSERT INTO practicas (usuario_id, categoria, modo, opcion, preguntas, gratis, ids) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$u['id'], $cat['id'], $modo, $opcion, count($ids), $total ? 0 : 1, json_encode(array_map('intval', $ids))]);
$practicaId = (int) db()->lastInsertId();

$restantes = $total ? null : max(0, (int) $CONFIG['usos_gratis'] - ((int) $u['intentos'] + 1));
responder_json(['practica_id' => $practicaId, 'preguntas' => preguntas_por_ids($ids), 'usos_gratis_restantes' => $restantes]);
