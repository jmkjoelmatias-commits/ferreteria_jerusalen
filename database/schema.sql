SET NAMES utf8mb4;
-- ============================================================
-- Sistema Web de Cotización y Recomendación de Materiales
-- Ferretería Jerusalén - Base de datos MySQL 8 (compatible MariaDB 10.5+)
-- ============================================================
CREATE DATABASE IF NOT EXISTS ferreteria_jerusalen
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ferreteria_jerusalen;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS auditoria, respaldos, cotizacion_detalle, cotizaciones, historial_precios,
  tramos_entrega, configuracion, materiales, categorias, usuarios, roles;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
  id TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nombre VARCHAR(30) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE usuarios (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  rol_id TINYINT UNSIGNED NOT NULL,
  nombre VARCHAR(80) NOT NULL,
  apellido VARCHAR(80) NOT NULL,
  usuario VARCHAR(40) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  telefono VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
  permisos VARCHAR(255) NULL COMMENT 'Solo Administradores: funciones habilitadas por el SuperAdmin (lista separada por comas)',
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME NULL,
  ultimo_acceso DATETIME NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usuarios_rol FOREIGN KEY (rol_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE categorias (
  id TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nombre VARCHAR(40) NOT NULL UNIQUE,
  descripcion VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE materiales (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  categoria_id TINYINT UNSIGNED NOT NULL,
  codigo VARCHAR(30) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  marca VARCHAR(60) NULL,
  medidas VARCHAR(80) NULL COMMENT 'Medidas / presentación (ej. 24 x 12 x 9 cm)',
  imagen VARCHAR(160) NULL COMMENT 'Ruta relativa a public/ de la foto del material',
  descripcion VARCHAR(255) NULL,
  unidad VARCHAR(20) NOT NULL DEFAULT 'unidad',
  precio_usd DECIMAL(12,2) NULL COMMENT 'Precio base en dólares (opcional). Si existe, precio_bs = precio_usd x tipo de cambio',
  precio_bs DECIMAL(12,2) NOT NULL,
  stock INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 10,
  etiquetas VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Palabras clave de compatibilidad usadas por el motor de IA',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_materiales_cat FOREIGN KEY (categoria_id) REFERENCES categorias(id),
  CONSTRAINT chk_precio CHECK (precio_bs >= 0),
  INDEX idx_mat_nombre (nombre),
  INDEX idx_mat_cat (categoria_id)
) ENGINE=InnoDB;

CREATE TABLE configuracion (
  clave VARCHAR(50) PRIMARY KEY,
  valor VARCHAR(255) NOT NULL,
  descripcion VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE tramos_entrega (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  km_desde DECIMAL(6,2) NOT NULL,
  km_hasta DECIMAL(6,2) NOT NULL,
  costo DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE historial_precios (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  material_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  precio_anterior DECIMAL(12,2) NOT NULL,
  precio_nuevo DECIMAL(12,2) NOT NULL,
  motivo VARCHAR(120) NOT NULL DEFAULT 'Actualización manual',
  fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hp_mat FOREIGN KEY (material_id) REFERENCES materiales(id) ON DELETE CASCADE,
  CONSTRAINT fk_hp_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE cotizaciones (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  codigo VARCHAR(20) NOT NULL UNIQUE,
  cliente_id INT UNSIGNED NOT NULL,
  vendedor_id INT UNSIGNED NULL,
  estado ENUM('pendiente','confirmada','anulada') NOT NULL DEFAULT 'pendiente',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
  costo_entrega DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  con_entrega TINYINT(1) NOT NULL DEFAULT 0,
  direccion_entrega VARCHAR(200) NULL,
  distancia_km DECIMAL(6,2) NULL COMMENT 'Distancia tienda-domicilio',
  entrega_lat DECIMAL(10,7) NULL,
  entrega_lng DECIMAL(10,7) NULL,
  observacion VARCHAR(255) NULL,
  origen ENUM('manual','obra','mensaje') NOT NULL DEFAULT 'manual' COMMENT 'Cómo se armó la cotización',
  descripcion_obra VARCHAR(255) NULL COMMENT 'Ej.: Losa alivianada 6 x 8 m',
  obra_tipo VARCHAR(20) NULL COMMENT 'muro | losa (cotización por obra)',
  obra_params TEXT NULL COMMENT 'JSON con las medidas de la obra (para duplicar y entrenar la IA)',
  obra_opcion VARCHAR(20) NULL COMMENT 'economica | estandar | reforzada',
  enviado_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmada_en DATETIME NULL,
  CONSTRAINT fk_cot_cli FOREIGN KEY (cliente_id) REFERENCES usuarios(id),
  CONSTRAINT fk_cot_ven FOREIGN KEY (vendedor_id) REFERENCES usuarios(id),
  INDEX idx_cot_estado (estado), INDEX idx_cot_fecha (creado_en)
) ENGINE=InnoDB;

CREATE TABLE cotizacion_detalle (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  cotizacion_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  precio_unitario DECIMAL(12,2) NOT NULL,
  subtotal DECIMAL(12,2) NOT NULL,
  sugerido_ia TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_det_cot FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE CASCADE,
  CONSTRAINT fk_det_mat FOREIGN KEY (material_id) REFERENCES materiales(id)
) ENGINE=InnoDB;

CREATE TABLE respaldos (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  archivo VARCHAR(200) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  tamano_kb INT UNSIGNED NOT NULL DEFAULT 0,
  usuario_id INT UNSIGNED NULL,
  tipo ENUM('manual','automatico') NOT NULL DEFAULT 'manual',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_resp_usr FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE auditoria (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  usuario_id INT UNSIGNED NULL,
  accion VARCHAR(60) NOT NULL,
  detalle VARCHAR(255) NULL,
  ip VARCHAR(45) NULL,
  fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_aud_fecha (fecha)
) ENGINE=InnoDB;

-- Vista para el dashboard: materiales con stock bajo
CREATE OR REPLACE VIEW v_stock_bajo AS
  SELECT m.id, m.codigo, m.nombre, c.nombre AS categoria, m.stock, m.stock_minimo
  FROM materiales m JOIN categorias c ON c.id = m.categoria_id
  WHERE m.activo = 1 AND m.stock <= m.stock_minimo;
