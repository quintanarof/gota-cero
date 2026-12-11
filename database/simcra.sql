-- =============================================================
-- GOTA CERO - Sistema de Monitoreo y Reducción del Consumo
--             de Agua Escolar (CBTIS 166)
-- Estructura de la base de datos (MySQL / MariaDB / TiDB)
--
-- Uso: crea primero la base de datos "simcra", selecciónala
-- y ejecuta este script completo (phpMyAdmin o DBeaver).
-- =============================================================

SET NAMES utf8mb4;

-- Tablas de versiones anteriores que ya no se usan
DROP TABLE IF EXISTS bitacora;
DROP TABLE IF EXISTS metas;
DROP TABLE IF EXISTS pipas;

DROP TABLE IF EXISTS mantenimientos;
DROP TABLE IF EXISTS fugas;
DROP TABLE IF EXISTS lecturas;
DROP TABLE IF EXISTS consumos;
DROP TABLE IF EXISTS tomas;
DROP TABLE IF EXISTS cisternas;
DROP TABLE IF EXISTS configuracion;
DROP TABLE IF EXISTS usuarios;

-- Usuarios del sistema y su rol:
--   master  = responsable del proyecto: todo + registrar administradores
--   admin   = registra consumos, niveles, fugas y mantenimiento
--   usuario = consulta información y puede reportar fugas
CREATE TABLE usuarios (
  id_usuario  INT AUTO_INCREMENT PRIMARY KEY,
  nombre      VARCHAR(100) NOT NULL,
  correo      VARCHAR(120) NOT NULL UNIQUE,
  contrasena  VARCHAR(255) NOT NULL,           -- hash (password_hash), nunca texto plano
  rol         ENUM('master','admin','usuario') NOT NULL DEFAULT 'usuario',
  estado      ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
  debe_cambiar      TINYINT(1) NOT NULL DEFAULT 0,  -- obliga a cambiar la contraseña inicial
  intentos_fallidos INT NOT NULL DEFAULT 0,
  bloqueado_hasta   DATETIME NULL,                -- bloqueo de 15 min tras 5 intentos fallidos
  creado_por  INT NULL,
  creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cisternas donde se almacena el agua (la escuela tiene 2)
CREATE TABLE cisternas (
  id_cisterna      INT AUTO_INCREMENT PRIMARY KEY,
  nombre           VARCHAR(80) NOT NULL,
  ubicacion        VARCHAR(150) NOT NULL,
  capacidad_litros INT NOT NULL CHECK (capacidad_litros > 0),
  estado           ENUM('activa','inactiva') NOT NULL DEFAULT 'activa',
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tomas de agua (abastecimiento de la red; la escuela tiene 3)
CREATE TABLE tomas (
  id_toma        INT AUTO_INCREMENT PRIMARY KEY,
  nombre         VARCHAR(80) NOT NULL,
  ubicacion      VARCHAR(150) NOT NULL,
  numero_medidor VARCHAR(40) NULL,
  id_cisterna    INT NULL,                       -- cisterna que se usa por omisión con esta toma
  estado         ENUM('activa','inactiva') NOT NULL DEFAULT 'activa',
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_toma_cist FOREIGN KEY (id_cisterna) REFERENCES cisternas(id_cisterna) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lecturas del nivel de agua de cada cisterna
CREATE TABLE lecturas (
  id_lectura    INT AUTO_INCREMENT PRIMARY KEY,
  id_cisterna   INT NOT NULL,
  fecha         DATETIME NOT NULL,
  nivel_litros  INT NOT NULL CHECK (nivel_litros >= 0),
  observaciones VARCHAR(255) NULL,
  id_usuario    INT NULL,
  id_consumo    INT NULL,                        -- si la generó un consumo automáticamente
  CONSTRAINT fk_lect_cist FOREIGN KEY (id_cisterna) REFERENCES cisternas(id_cisterna) ON DELETE CASCADE,
  CONSTRAINT fk_lect_usr  FOREIGN KEY (id_usuario)  REFERENCES usuarios(id_usuario)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Consumo de agua por toma (lectura de medidor inicial/final -> litros consumidos).
-- Los litros se descuentan del nivel de la cisterna indicada (id_cisterna).
CREATE TABLE consumos (
  id_consumo      INT AUTO_INCREMENT PRIMARY KEY,
  fecha           DATE NOT NULL,
  id_toma         INT NULL,
  id_cisterna     INT NULL,
  lectura_inicial DECIMAL(12,2) NOT NULL,
  lectura_final   DECIMAL(12,2) NOT NULL,
  litros          DECIMAL(12,2) NOT NULL,
  periodo         ENUM('diario','semanal','mensual') NOT NULL DEFAULT 'diario',
  observaciones   VARCHAR(255) NULL,
  id_usuario      INT NULL,
  creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cons_toma FOREIGN KEY (id_toma)    REFERENCES tomas(id_toma)       ON DELETE SET NULL,
  CONSTRAINT fk_cons_cist FOREIGN KEY (id_cisterna) REFERENCES cisternas(id_cisterna) ON DELETE SET NULL,
  CONSTRAINT fk_cons_usr  FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Una lectura automática se borra junto con el consumo que la generó
ALTER TABLE lecturas ADD CONSTRAINT fk_lect_cons FOREIGN KEY (id_consumo) REFERENCES consumos(id_consumo) ON DELETE CASCADE;

-- Reportes de fugas (la foto se guarda en la BD para que no se pierda en la nube)
CREATE TABLE fugas (
  id_fuga        INT AUTO_INCREMENT PRIMARY KEY,
  ubicacion      VARCHAR(150) NOT NULL,
  tipo           VARCHAR(60)  NOT NULL,
  descripcion    TEXT NOT NULL,
  foto           MEDIUMBLOB NULL,
  foto_tipo      VARCHAR(40) NULL,
  prioridad      ENUM('baja','media','alta') NOT NULL DEFAULT 'media',
  estado         ENUM('pendiente','en_proceso','atendida') NOT NULL DEFAULT 'pendiente',
  fecha_reporte  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_atencion DATETIME NULL,
  id_usuario     INT NULL,
  CONSTRAINT fk_fuga_usr FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Acciones de mantenimiento (pueden ligarse a una fuga)
CREATE TABLE mantenimientos (
  id_mantenimiento INT AUTO_INCREMENT PRIMARY KEY,
  id_fuga          INT NULL,
  fecha            DATE NOT NULL,
  actividad        VARCHAR(200) NOT NULL,
  responsable      VARCHAR(100) NOT NULL,
  observaciones    VARCHAR(255) NULL,
  costo            DECIMAL(10,2) NOT NULL DEFAULT 0,
  id_usuario       INT NULL,
  CONSTRAINT fk_mant_fuga FOREIGN KEY (id_fuga)    REFERENCES fugas(id_fuga)       ON DELETE SET NULL,
  CONSTRAINT fk_mant_usr  FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Parámetros generales del sistema
CREATE TABLE configuracion (
  clave VARCHAR(50) PRIMARY KEY,
  valor VARCHAR(100) NOT NULL,
  descripcion VARCHAR(200) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_consumos_fecha ON consumos(fecha);
CREATE INDEX idx_lecturas_fecha ON lecturas(id_cisterna, fecha);
CREATE INDEX idx_fugas_estado   ON fugas(estado);

-- ---------------------------------------------------------------
-- Datos iniciales
-- ---------------------------------------------------------------

-- Cuenta MASTER (la contraseña inicial se entrega por separado; cámbiala en "Mi cuenta")
INSERT INTO usuarios (nombre, correo, contrasena, rol, debe_cambiar) VALUES
('Administrador Master', 'master@simcra.mx',
 '$2y$10$b4qqfcylBhWAGx1UhDNTKOB2dybaR.z4M3JJXJp6DSKYC4MIa2NWC', 'master', 1);

-- Las 2 cisternas y 3 tomas de la escuela (edita nombres, ubicación y capacidad reales en la página "Cisternas y tomas")
INSERT INTO cisternas (nombre, ubicacion, capacidad_litros) VALUES
('Cisterna 1', 'Por definir', 40000),
('Cisterna 2', 'Por definir', 20000);

INSERT INTO tomas (nombre, ubicacion, id_cisterna) VALUES
('Toma 1', 'Por definir', 1),
('Toma 2', 'Por definir', 2),
('Toma 3', 'Por definir', 1);

INSERT INTO configuracion (clave, valor, descripcion) VALUES
('alumnos', '1200', 'Número de alumnos del plantel'),
('nivel_alerta', '25', 'Porcentaje de nivel de cisterna que dispara alerta de nivel bajo'),
('factor_anormal', '1.25', 'Consumo diario mayor a (promedio x factor) se considera anormal');
