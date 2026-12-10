<?php

function ensureUbicacionesSchema(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM ubicaciones WHERE Field = 'ubicacion_tecnica_sap'")->fetch()) {
        $pdo->exec("ALTER TABLE ubicaciones ADD COLUMN IF NOT EXISTS ubicacion_tecnica_sap VARCHAR(100) DEFAULT NULL");
    }
}
