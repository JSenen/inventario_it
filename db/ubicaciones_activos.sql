-- Ubicación física y unidad técnica SAP por activo, independientes de la organización heredada.
-- No se infieren ni se modifican las asignaciones existentes.
CREATE TABLE IF NOT EXISTS ubicaciones_fisicas (
 id INT AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(150) NOT NULL,
 padre_id INT NULL,
 nivel VARCHAR(20) NOT NULL DEFAULT 'ubicacion',
 version INT NOT NULL DEFAULT 1,
 INDEX (padre_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS activos_ubicaciones (
 tipo VARCHAR(12) NOT NULL,
 activo_id INT NOT NULL,
 fisica_id INT NULL,
 sap_codigo VARCHAR(100) NULL,
 fisica_revisada TINYINT NOT NULL DEFAULT 0,
 sap_revisada TINYINT NOT NULL DEFAULT 0,
 version INT NOT NULL DEFAULT 1,
 PRIMARY KEY (tipo,activo_id),
 INDEX (fisica_id), INDEX (sap_codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
