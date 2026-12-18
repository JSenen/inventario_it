<?php
// DDL compartido por la herramienta CLI y las pruebas; no se ejecuta al abrir pantallas.
function tipEsquema(): string
{
    return <<<'SQL'
CREATE TABLE IF NOT EXISTS telefonos_ip (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modelo VARCHAR(100) NOT NULL,
    modelo_id INT NULL,
    extension VARCHAR(30) NULL,
    ip VARCHAR(45) NULL,
    fisica_id INT NULL,
    mac VARCHAR(17) NULL,
    numero_serie VARCHAR(100) NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'Activo',
    observaciones TEXT NULL,
    version INT NOT NULL DEFAULT 1,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_telefonos_ip_mac (mac),
    UNIQUE KEY uk_telefonos_ip_serie (numero_serie),
    INDEX idx_telefonos_ip_modelo (modelo_id),
    INDEX idx_telefonos_ip_extension (extension),
    INDEX idx_telefonos_ip_ip (ip),
    INDEX idx_telefonos_ip_fisica (fisica_id),
    INDEX idx_telefonos_ip_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
}
