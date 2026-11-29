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
