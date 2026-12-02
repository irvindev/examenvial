-- Esquema de la base de datos de ExamenVial
-- (las columnas nuevas en instalaciones anteriores las agrega app/migrar.php)
CREATE TABLE IF NOT EXISTS usuarios (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre        VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol           ENUM('usuario','admin') NOT NULL DEFAULT 'usuario',
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  pagado        TINYINT(1) NOT NULL DEFAULT 0,
  pagado_en     DATETIME NULL,
  intentos      INT UNSIGNED NOT NULL DEFAULT 0,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_login  DATETIME NULL,
  email_verificado TINYINT(1) NOT NULL DEFAULT 0,
  verif_token_hash CHAR(64) NULL,
  verif_expira     DATETIME NULL,
  verif_enviado_en DATETIME NULL,
  registro_ip      VARCHAR(45) NULL,
  acceso_hasta     DATETIME NULL,
  INDEX idx_verif (verif_token_hash),
  INDEX idx_registro_ip (registro_ip, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_intentos (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email     VARCHAR(190) NOT NULL,
  ip        VARCHAR(45) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_ip (email, ip, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de cada simulacro/práctica iniciado
CREATE TABLE IF NOT EXISTS practicas (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  categoria  VARCHAR(10) NOT NULL,
  modo       VARCHAR(10) NOT NULL,
  opcion     VARCHAR(10) NOT NULL,
  preguntas  SMALLINT UNSIGNED NOT NULL,
  gratis     TINYINT(1) NOT NULL DEFAULT 0,
  ids        TEXT NULL,                 -- preguntas entregadas en este intento (JSON)
  correctas  SMALLINT UNSIGNED NULL,    -- se llena al terminar
  respondidas SMALLINT UNSIGNED NULL,
  terminado_en DATETIME NULL,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_usuario (usuario_id, creado_en),
  CONSTRAINT fk_practicas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pagos validados por un administrador (cada uno da acceso por un periodo)
CREATE TABLE IF NOT EXISTS pagos (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  monto      DECIMAL(8,2) NOT NULL,
  meses      TINYINT UNSIGNED NOT NULL DEFAULT 1,
  desde      DATETIME NOT NULL,
  hasta      DATETIME NOT NULL,
  tipo       VARCHAR(12) NOT NULL DEFAULT 'pago',   -- pago · cortesia (tiempo agregado) · ajuste (fecha fijada / acceso quitado)
  nota       VARCHAR(190) NOT NULL DEFAULT '',
  admin_id   INT UNSIGNED NULL,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_usuario (usuario_id, creado_en),
  INDEX idx_fecha (creado_en),
  CONSTRAINT fk_pagos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada respuesta corregida por el servidor (para el progreso y las recomendaciones)
CREATE TABLE IF NOT EXISTS respuestas (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  practica_id INT UNSIGNED NOT NULL,
  usuario_id  INT UNSIGNED NOT NULL,
  pregunta_id SMALLINT UNSIGNED NOT NULL,
  correcta    TINYINT(1) NOT NULL,
  creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_usuario (usuario_id, pregunta_id, id),
  CONSTRAINT fk_resp_practica FOREIGN KEY (practica_id) REFERENCES practicas(id) ON DELETE CASCADE,
  CONSTRAINT fk_resp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
