<?php

function ensureUbicacionesSchema(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM ubicaciones WHERE Field = 'ubicacion_tecnica_sap'")->fetch()) {
        $pdo->exec("ALTER TABLE ubicaciones ADD COLUMN IF NOT EXISTS ubicacion_tecnica_sap VARCHAR(100) DEFAULT NULL");
    }
}

function buscarUbicacionTecnicaSap(PDO $pdo, ?string $ubicacion): ?string
{
    $ubicacion = trim($ubicacion ?? '');
    if ($ubicacion === '') {
        return null;
    }

    ensureUbicacionesSchema($pdo);
    $stmt = $pdo->prepare("
        SELECT ubicacion_tecnica_sap
        FROM ubicaciones
        WHERE UPPER(TRIM(nombre)) = UPPER(:ubicacion)
        ORDER BY id
        LIMIT 1
    ");
    $stmt->execute([':ubicacion' => $ubicacion]);
    $codigo = $stmt->fetchColumn();

    return is_string($codigo) && $codigo !== '' ? $codigo : null;
}
