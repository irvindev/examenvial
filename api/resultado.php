<?php
// Recibe las respuestas de un intento, las corrige en el servidor y las guarda (una sola vez por intento).
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/acceso.php';

$u = requiere_login(true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder_json(['error' => 'Método no permitido'], 405);
verificar_csrf_api();

$in   = json_decode((string) file_get_contents('php://input'), true) ?: [];
$pid  = (int) ($in['practica_id'] ?? 0);
$resp = is_array($in['respuestas'] ?? null) ? $in['respuestas'] : [];
$abandonado = !empty($in['abandonado']);

$st = db()->prepare('SELECT id, modo, ids FROM practicas
                      WHERE id = ? AND usuario_id = ? AND terminado_en IS NULL AND creado_en > NOW() - INTERVAL 1 DAY');
$st->execute([$pid, $u['id']]);
$pr = $st->fetch();
if (!$pr || !$pr['ids']) responder_json(['error' => 'Intento no válido o ya registrado.'], 409);

$P = balotario()['preguntas'];
$filas = [];
$correctas = 0;
foreach (json_decode($pr['ids'], true) as $id) {          // solo cuentan las preguntas entregadas en este intento
    $r = $resp[(string) $id] ?? null;
    // sin responder: baja la nota del simulacro (correctas / total), pero no se registra como "no lo sabe"
    if ($r === null || !is_int($r) || $r < 0 || $r > 3) continue;
    $ok = (int) ($r === $P[$id]['a']);
    $correctas += $ok;
    $filas[] = [$id, $ok];
}

$db = db();
$db->beginTransaction();
$up = $db->prepare('UPDATE practicas SET correctas = ?, respondidas = ?, terminado_en = NOW() WHERE id = ? AND terminado_en IS NULL');
$up->execute([$correctas, count($filas), $pid]);
if ($up->rowCount() !== 1) { $db->rollBack(); responder_json(['error' => 'Intento ya registrado.'], 409); }
if ($filas) {
    $sql = 'INSERT INTO respuestas (practica_id, usuario_id, pregunta_id, correcta) VALUES '
         . implode(',', array_fill(0, count($filas), '(?, ?, ?, ?)'));
    $vals = [];
    foreach ($filas as [$id, $ok]) array_push($vals, $pid, $u['id'], $id, $ok);
    $db->prepare($sql)->execute($vals);
}
$db->commit();
responder_json(['correctas' => $correctas, 'registradas' => count($filas)]);
