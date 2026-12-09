CREATE DATABASE IF NOT EXISTS condominio_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE condominio_db;

CREATE TABLE edificios (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(255) NOT NULL,
    rif VARCHAR(50) UNIQUE NOT NULL,
    direccion VARCHAR(255) NOT NULL
);

CREATE TABLE apartamento (
    id INT PRIMARY KEY AUTO_INCREMENT,
    edificio_id INT NOT NULL,
    numero VARCHAR(10) NOT NULL,
    nombre_inquilino VARCHAR(255),
    cedula VARCHAR(50),
    telefono VARCHAR(50),
    metraje INT,
    correo_electronico VARCHAR(255),
    FOREIGN KEY (edificio_id) REFERENCES edificios(id)
);

CREATE TABLE recibos (
    id INT PRIMARY KEY AUTO_INCREMENT,
    apartamento_id INT NOT NULL,
    monto DECIMAL(10, 2) NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (apartamento_id) REFERENCES apartamento(id)
);

CREATE TABLE gastos (
    id INT PRIMARY KEY AUTO_INCREMENT,
    edificio_id INT NOT NULL,
    monto_gasto DECIMAL(10, 2) NOT NULL,
    descripcion VARCHAR(255),
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (edificio_id) REFERENCES edificios(id)
);

CREATE TABLE reporte_fallas (
    id INT PRIMARY KEY AUTO_INCREMENT,
    apartamento_id INT NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (apartamento_id) REFERENCES apartamento(id)
);

CREATE TABLE usuario (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL
);

USE condominio_db;

-- 1. Actualizar tabla usuario para roles y edificio
ALTER TABLE usuario
    ADD COLUMN rol VARCHAR(30) NOT NULL DEFAULT 'admin' AFTER password,
    ADD COLUMN edificio_id INT NULL AFTER rol,
    ADD CONSTRAINT fk_usuario_edificio FOREIGN KEY (edificio_id) REFERENCES edificios(id);

-- 2. Campos útiles para morosidad en apartamento
ALTER TABLE apartamento
    ADD COLUMN meses_morosidad INT NOT NULL DEFAULT 0 AFTER metraje,
    ADD COLUMN monto_deuda DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER meses_morosidad;

-- 3. Agregar edificio_id a reporte_fallas (opcional, ayuda a filtrar por edificio)
ALTER TABLE reporte_fallas
    ADD COLUMN edificio_id INT NULL AFTER id,
    ADD CONSTRAINT fk_fallas_edificio FOREIGN KEY (edificio_id) REFERENCES edificios(id);

-- 4. Tabla de reporte de pagos
CREATE TABLE IF NOT EXISTS pagos (
    id INT PRIMARY KEY AUTO_INCREMENT,
    apartamento_id INT NOT NULL,
    monto DECIMAL(10, 2) NOT NULL,
    banco VARCHAR(100) NOT NULL,
    referencia_pago VARCHAR(100) NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (apartamento_id) REFERENCES apartamento(id)
);

-- 5. Parámetros financieros estimados por edificio
CREATE TABLE IF NOT EXISTS finanzas_edificio (
    id INT PRIMARY KEY AUTO_INCREMENT,
    edificio_id INT NOT NULL UNIQUE,
    gastos_fijos_estimados DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    fondo_reserva DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (edificio_id) REFERENCES edificios(id)
);

-- 6. Registro de envíos mensuales para evitar duplicados el mismo mes
CREATE TABLE IF NOT EXISTS envios_mensuales (
    id INT PRIMARY KEY AUTO_INCREMENT,
    apartamento_id INT NOT NULL,
    periodo VARCHAR(7) NOT NULL, -- Ej: '2026-12'
    monto_asignado DECIMAL(10, 2) NOT NULL,
    enviado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_apto_periodo (apartamento_id, periodo),
    FOREIGN KEY (apartamento_id) REFERENCES apartamento(id)
);