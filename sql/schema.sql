-- =====================================================================
-- schema.sql — Test Vocacional Adaptativo (CAT)
-- MySQL 8+, utf8mb4
--
-- En cPanel la base de datos se crea desde el panel (MySQL Databases)
-- con su prefijo de cuenta, p.ej. `vocacional_datebase`. En phpMyAdmin
-- selecciona esa BD a la izquierda ANTES de importar este archivo.
-- =====================================================================

-- ---------- Tabla: items ----------
CREATE TABLE IF NOT EXISTS items (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  texto         TEXT NOT NULL,
  dimension     VARCHAR(16) NOT NULL,                    -- R,I,A,S,E,C | O,C_BF,E_BF,A_BF,N | IA,AS,SE,EC,RI,RC | valores
  tipo          ENUM('riasec','bigfive','valores','rama') NOT NULL,
  rama          VARCHAR(8)  DEFAULT NULL,                -- solo para tipo='rama'
  a_param       DECIMAL(6,3) NOT NULL DEFAULT 1.200,     -- discriminación
  b1            DECIMAL(6,3) NOT NULL DEFAULT -1.500,
  b2            DECIMAL(6,3) NOT NULL DEFAULT -0.500,
  b3            DECIMAL(6,3) NOT NULL DEFAULT  0.500,
  b4            DECIMAL(6,3) NOT NULL DEFAULT  1.500,
  invertido     TINYINT(1)  NOT NULL DEFAULT 0,          -- 1 = escala invertida (1<->5)
  activo        TINYINT(1)  NOT NULL DEFAULT 1,
  veces_usado   INT UNSIGNED NOT NULL DEFAULT 0,
  provisional   TINYINT(1) NOT NULL DEFAULT 1,           -- parámetros IRT provisionales
  PRIMARY KEY (id),
  KEY idx_items_dim (dimension),
  KEY idx_items_tipo (tipo),
  KEY idx_items_activo (activo)
) ENGINE=InnoDB;

-- ---------- Tabla: sesiones ----------
CREATE TABLE IF NOT EXISTS sesiones (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token         CHAR(64) NOT NULL,
  nombre        VARCHAR(120) NOT NULL,
  edad          TINYINT UNSIGNED DEFAULT NULL,
  pais          VARCHAR(80) DEFAULT NULL,
  nivel_edu     VARCHAR(40) DEFAULT NULL,
  situacion     ENUM('estudiante','trabajador','cambio_carrera','otro') NOT NULL DEFAULT 'otro',
  fase          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  inicio        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fin           DATETIME DEFAULT NULL,
  estado        ENUM('activa','pausada','finalizada','abandonada') NOT NULL DEFAULT 'activa',
  ip_origen     VARCHAR(45) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sesiones_token (token),
  KEY idx_sesiones_estado (estado),
  KEY idx_sesiones_fin (fin)
) ENGINE=InnoDB;

-- ---------- Tabla: respuestas ----------
CREATE TABLE IF NOT EXISTS respuestas (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sesion_id  INT UNSIGNED NOT NULL,
  item_id    INT UNSIGNED NOT NULL,
  valor      TINYINT UNSIGNED NOT NULL,            -- 1..5
  orden      INT UNSIGNED NOT NULL,
  tiempo_ms  INT UNSIGNED NOT NULL DEFAULT 0,
  fecha      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_resp_sesion_item (sesion_id, item_id),
  KEY idx_resp_sesion (sesion_id),
  KEY idx_resp_item (item_id),
  CONSTRAINT fk_resp_sesion FOREIGN KEY (sesion_id) REFERENCES sesiones(id) ON DELETE CASCADE,
  CONSTRAINT fk_resp_item   FOREIGN KEY (item_id)   REFERENCES items(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Tabla: puntajes ----------
CREATE TABLE IF NOT EXISTS puntajes (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sesion_id  INT UNSIGNED NOT NULL,
  dimension  VARCHAR(16) NOT NULL,
  theta      DECIMAL(6,3) NOT NULL DEFAULT 0.000,
  error_std  DECIMAL(6,3) NOT NULL DEFAULT 1.000,
  percentil  DECIMAL(5,2) NOT NULL DEFAULT 50.00,
  PRIMARY KEY (id),
  UNIQUE KEY uk_pun_sesion_dim (sesion_id, dimension),
  CONSTRAINT fk_pun_sesion FOREIGN KEY (sesion_id) REFERENCES sesiones(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Tabla: ocupaciones ----------
CREATE TABLE IF NOT EXISTS ocupaciones (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre       VARCHAR(160) NOT NULL,
  descripcion  TEXT NOT NULL,
  r            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  i            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  a            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  s            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  e            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  c            DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  o_bf         DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  c_bf         DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  e_bf         DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  a_bf         DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  n_bf         DECIMAL(4,3) NOT NULL DEFAULT 0.500,
  nivel_edu    VARCHAR(60) NOT NULL DEFAULT 'técnico',
  emergente    TINYINT(1)  NOT NULL DEFAULT 0,
  tendencia    ENUM('alta','media','baja') NOT NULL DEFAULT 'media',
  activo       TINYINT(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_oc_emergente (emergente),
  KEY idx_oc_activo (activo)
) ENGINE=InnoDB;

-- ---------- Tabla: resultados ----------
CREATE TABLE IF NOT EXISTS resultados (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sesion_id     INT UNSIGNED NOT NULL,
  ocupacion_id  INT UNSIGNED NOT NULL,
  afinidad      DECIMAL(5,4) NOT NULL,
  posicion      SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_res_sesion_pos (sesion_id, posicion),
  KEY idx_res_ocup (ocupacion_id),
  CONSTRAINT fk_res_sesion FOREIGN KEY (sesion_id)   REFERENCES sesiones(id)    ON DELETE CASCADE,
  CONSTRAINT fk_res_ocup   FOREIGN KEY (ocupacion_id) REFERENCES ocupaciones(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Tabla: informes ----------
CREATE TABLE IF NOT EXISTS informes (
  sesion_id  INT UNSIGNED NOT NULL,
  narrativa  MEDIUMTEXT NOT NULL,
  pdf_path   VARCHAR(255) NOT NULL DEFAULT '',
  fecha      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (sesion_id),
  CONSTRAINT fk_inf_sesion FOREIGN KEY (sesion_id) REFERENCES sesiones(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Tabla: calibracion_log ----------
CREATE TABLE IF NOT EXISTS calibracion_log (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id      INT UNSIGNED NOT NULL,
  a_anterior   DECIMAL(6,3) NOT NULL,
  a_nuevo      DECIMAL(6,3) NOT NULL,
  b_anterior   VARCHAR(80) NOT NULL,
  b_nuevo      VARCHAR(80) NOT NULL,
  n_muestras   INT UNSIGNED NOT NULL,
  fecha        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cal_item (item_id),
  CONSTRAINT fk_cal_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Tabla: admins ----------
CREATE TABLE IF NOT EXISTS admins (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario    VARCHAR(60) NOT NULL,
  pass_hash  VARCHAR(255) NOT NULL,
  nombre     VARCHAR(120) NOT NULL DEFAULT '',
  creado     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_adm_usuario (usuario)
) ENGINE=InnoDB;

-- Admin inicial: usuario=admin  pass=admin123  (CAMBIAR en producción)
INSERT INTO admins (usuario, pass_hash, nombre) VALUES
  ('admin', '$2y$10$NQyS4w6AyvM8VdzqLuG6JOo4Ql7O3uY1o3WZl4Rg5Y7m.Q0bwyMMq', 'Administrador')
  ON DUPLICATE KEY UPDATE usuario=usuario;

-- ---------- Tabla: rate_limit ----------
CREATE TABLE IF NOT EXISTS rate_limit (
  ip        VARCHAR(45) NOT NULL,
  endpoint  VARCHAR(40) NOT NULL,
  ventana   BIGINT UNSIGNED NOT NULL,
  hits      INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (ip, endpoint, ventana)
) ENGINE=InnoDB;
