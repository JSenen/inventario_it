<?php

function ensureEquiposSchema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $stmt = $pdo->query("SHOW COLUMNS FROM equipos LIKE 'imei'");
    $col = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

    if (!$col) {
        $pdo->exec("ALTER TABLE equipos ADD COLUMN imei VARCHAR(20) NULL AFTER numero_serie");
    }

    // Nuevas columnas opcionales para gestión de software/licencias
    $stmtLic = $pdo->query("SHOW COLUMNS FROM equipos LIKE 'licencias'");
    $colLic = $stmtLic ? $stmtLic->fetch(PDO::FETCH_ASSOC) : false;
    if (!$colLic) {
        $pdo->exec("ALTER TABLE equipos ADD COLUMN licencias TEXT NULL AFTER hostname");
    }

    if (!$pdo->query("SHOW COLUMNS FROM equipos WHERE Field = 'numero_alfil'")->fetch()) {
        $pdo->exec("ALTER TABLE equipos ADD COLUMN IF NOT EXISTS numero_alfil VARCHAR(100) NULL");
    }

    $ready = true;
}

function ensureTelefonosSchema(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM telefonos WHERE Field = 'numero_alfil'")->fetch()) {
        $pdo->exec("ALTER TABLE telefonos ADD COLUMN IF NOT EXISTS numero_alfil VARCHAR(100) NULL");
    }
}

function ensureEquipoSimSchema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS equipo_sim (
        id INT AUTO_INCREMENT PRIMARY KEY,
        equipo_id INT NOT NULL,
        sim_id INT NOT NULL,
        fecha_asignacion DATETIME DEFAULT CURRENT_TIMESTAMP,
        fecha_liberacion DATETIME DEFAULT NULL,
        observaciones TEXT,
        INDEX idx_equipo (equipo_id),
        INDEX idx_sim (sim_id),
        FOREIGN KEY (equipo_id) REFERENCES equipos(id),
        FOREIGN KEY (sim_id) REFERENCES sims(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function ensureEquipoDockSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS equipo_dock (
            id INT AUTO_INCREMENT PRIMARY KEY,
            equipo_id INT NOT NULL,
            dock_equipo_id INT NOT NULL,
            fecha_asignacion DATETIME DEFAULT CURRENT_TIMESTAMP,
            fecha_liberacion DATETIME DEFAULT NULL,
            observaciones TEXT,
            INDEX idx_equipo (equipo_id),
            INDEX idx_dock (dock_equipo_id),
            FOREIGN KEY (equipo_id) REFERENCES equipos(id),
            FOREIGN KEY (dock_equipo_id) REFERENCES equipos(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}
