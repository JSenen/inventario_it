<?php

function ensureUbicacionesSchema(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM ubicaciones WHERE Field = 'ubicacion_tecnica_sap'")->fetch()) {
        $pdo->exec("
            ALTER TABLE ubicaciones
            CHANGE COLUMN IF EXISTS ubicacion_tecnica ubicacion_tecnica_sap VARCHAR(100) DEFAULT NULL
        ");
        $pdo->exec("ALTER TABLE ubicaciones ADD COLUMN IF NOT EXISTS ubicacion_tecnica_sap VARCHAR(100) DEFAULT NULL");
    }
}

function buscarUbicacionSap(PDO $pdo, ?string $ubicacion): ?array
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

    if (!is_string($codigo) || trim($codigo) === '') {
        return null;
    }

    $codigo = trim($codigo);
    $resultado = ['codigo' => $codigo];
    try {
        $stmt = $pdo->prepare("
            SELECT sap.denominacion, sap.codigo_superior, superior.denominacion AS superior
            FROM ubicaciones_tecnicas_sap sap
            LEFT JOIN ubicaciones_tecnicas_sap superior ON superior.codigo = sap.codigo_superior
            WHERE sap.codigo = :codigo
        ");
        $stmt->execute([':codigo' => $codigo]);
        $resultado += $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
    }

    return $resultado;
}
