<?php
// Banco de preguntas completo de una categoría: solo para cuentas habilitadas (pago) y administradores.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/acceso.php';

$u = requiere_login(true);
if (!tiene_acceso_total($u)) {
    responder_json(motivo_pago($u, 'El banco de preguntas es solo para cuentas con acceso completo.'), 402);
}
$cat = categoria((string) ($_GET['cat'] ?? ''));
if (!$cat) responder_json(['error' => 'Categoría no válida'], 400);

$ids = array_values(array_unique(array_merge(...$cat['partes'])));
responder_json(['preguntas' => preguntas_por_ids($ids)]);
