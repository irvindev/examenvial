<?php
// Imágenes de las preguntas (señales y gráficos): solo con sesión iniciada.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (!usuario_actual()) { http_response_code(401); exit; }

$f = (string) ($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{12}\.png$/', $f)) { http_response_code(400); exit; }
$ruta = __DIR__ . '/../data/img/' . $f;
if (!is_file($ruta)) { http_response_code(404); exit; }

session_write_close(); // no bloquear la sesión mientras se envían varias imágenes
header('Content-Type: image/png');
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: private, max-age=86400');
readfile($ruta);
