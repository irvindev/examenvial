<?php
// Datos del panel "Mi progreso" del usuario con sesión.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/acceso.php';
require __DIR__ . '/../app/progreso.php';

$u = requiere_login(true);
responder_json(progreso_usuario($u, (string) ($_GET['cat'] ?? '')));
