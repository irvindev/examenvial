<?php
// Crea las tablas y agrega columnas nuevas a instalaciones anteriores. Es seguro ejecutarlo varias veces.
declare(strict_types=1);

function aplicar_migraciones(PDO $db): void
{
    $columnas = fn(string $tabla) => array_column(
        $db->query("SHOW COLUMNS FROM `$tabla`")->fetchAll(PDO::FETCH_ASSOC), 'Field');

    // La tabla usuarios puede existir de una versión anterior (sin pago): crear solo lo que falta
    $db->exec("CREATE TABLE IF NOT EXISTS usuarios (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols = $columnas('usuarios');
    $nuevas = [
        'nombre'        => "VARCHAR(120) NOT NULL DEFAULT ''",
        'email'         => "VARCHAR(190) NOT NULL DEFAULT ''",
        'password_hash' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'rol'           => "ENUM('usuario','admin') NOT NULL DEFAULT 'usuario'",
        'activo'        => "TINYINT(1) NOT NULL DEFAULT 1",
        'pagado'        => "TINYINT(1) NOT NULL DEFAULT 0",
        'pagado_en'     => "DATETIME NULL",
        'intentos'      => "INT UNSIGNED NOT NULL DEFAULT 0",
        'creado_en'     => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'ultimo_login'  => "DATETIME NULL",
        'email_verificado' => "TINYINT(1) NOT NULL DEFAULT 0",
        'verif_token_hash' => "CHAR(64) NULL",
        'verif_expira'     => "DATETIME NULL",
        'verif_enviado_en' => "DATETIME NULL",
        'registro_ip'      => "VARCHAR(45) NULL",
        'acceso_hasta'     => "DATETIME NULL",
    ];
    foreach ($nuevas as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE usuarios ADD COLUMN `$col` $def");
            // Las cuentas que ya existían antes de la verificación por correo se dan por verificadas
            if ($col === 'email_verificado') $db->exec("UPDATE usuarios SET email_verificado = 1");
            // Quienes ya tenían acceso pagado (sin vencimiento) reciben un mes desde hoy
            if ($col === 'acceso_hasta') $db->exec("UPDATE usuarios SET acceso_hasta = NOW() + INTERVAL 1 MONTH WHERE pagado = 1");
        }
    }
    $idx = array_column($db->query("SHOW INDEX FROM usuarios")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
    if (!in_array('idx_verif', $idx, true)) $db->exec("ALTER TABLE usuarios ADD INDEX idx_verif (verif_token_hash)");
    if (!in_array('idx_registro_ip', $idx, true)) $db->exec("ALTER TABLE usuarios ADD INDEX idx_registro_ip (registro_ip, creado_en)");
    // En la versión anterior las cuentas nuevas nacían deshabilitadas; ahora nacen activas
    $db->exec("ALTER TABLE usuarios ALTER COLUMN activo SET DEFAULT 1");
    $idx = array_column($db->query("SHOW INDEX FROM usuarios")->fetchAll(PDO::FETCH_ASSOC), 'Column_name');
    if (!in_array('email', $idx, true)) $db->exec("ALTER TABLE usuarios ADD UNIQUE KEY uk_email (email)");

    // Resto de tablas
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));

    // practicas: columnas para guardar el resultado de cada intento
    $cols = $columnas('practicas');
    foreach (['ids' => 'TEXT NULL', 'correctas' => 'SMALLINT UNSIGNED NULL',
              'respondidas' => 'SMALLINT UNSIGNED NULL', 'terminado_en' => 'DATETIME NULL'] as $col => $def) {
        if (!in_array($col, $cols, true)) $db->exec("ALTER TABLE practicas ADD COLUMN `$col` $def AFTER gratis");
    }
}
