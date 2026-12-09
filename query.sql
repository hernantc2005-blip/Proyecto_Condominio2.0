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