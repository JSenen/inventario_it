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

function ensureEquivalenciasSapSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS equivalencias_sap (
            ubicacion VARCHAR(255) NOT NULL,
            departamento VARCHAR(255) NOT NULL,
            seccion VARCHAR(255) NOT NULL,
            departamento_sap VARCHAR(100) NOT NULL,
            seccion_sap VARCHAR(100) DEFAULT NULL,
            PRIMARY KEY (ubicacion, departamento, seccion)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
    ");
}

function buscarEquivalenciaSap(PDO $pdo, ?string $ubicacion, ?string $departamento, ?string $seccion): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT d.codigo AS departamento_codigo, d.denominacion AS departamento_nombre,
                   s.codigo AS seccion_codigo, s.denominacion AS seccion_nombre
            FROM equivalencias_sap e
            JOIN ubicaciones_tecnicas_sap d ON d.codigo = e.departamento_sap
            LEFT JOIN ubicaciones_tecnicas_sap s ON s.codigo = e.seccion_sap
            WHERE e.ubicacion = UPPER(TRIM(:ubicacion)) COLLATE utf8mb4_bin
              AND e.departamento = UPPER(TRIM(:departamento)) COLLATE utf8mb4_bin
              AND e.seccion = UPPER(TRIM(:seccion)) COLLATE utf8mb4_bin
        ");
        $stmt->execute([
            ':ubicacion' => $ubicacion ?? '',
            ':departamento' => $departamento ?? '',
            ':seccion' => $seccion ?? '',
        ]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
        return null;
    }
}

function mostrarUnidadSap(array $equivalencia, string $nivel): string
{
    $codigo = $equivalencia[$nivel . '_codigo'] ?? null;
    return $codigo === null ? '—' : $codigo . ' — ' . $equivalencia[$nivel . '_nombre'];
}

function buscarJerarquiaSeccionSap(
    PDO $pdo,
    ?string $codigo,
    ?string $nombre,
    ?string $departamentoCodigo = null
): ?array
{
    $nombre = trim($nombre ?? '');
    if ($codigo === null && $nombre === '') {
        return null;
    }

    $condicion = $codigo !== null
        ? 's.codigo = :valor'
        : "REGEXP_REPLACE(TRIM(s.denominacion), '[[:space:]]+', ' ') =
           REGEXP_REPLACE(TRIM(:valor), '[[:space:]]+', ' ')";

    $ambito = '';
    $params = [':valor' => $codigo ?? $nombre];
    if ($codigo === null && $departamentoCodigo !== null) {
        $ambito = "
            WITH RECURSIVE unidades AS (
                SELECT codigo FROM ubicaciones_tecnicas_sap WHERE codigo_superior = :departamento
                UNION DISTINCT
                SELECT s.codigo FROM ubicaciones_tecnicas_sap s JOIN unidades u ON s.codigo_superior = u.codigo
            )
        ";
        $condicion .= ' AND s.codigo IN (SELECT codigo FROM unidades)';
        $params[':departamento'] = $departamentoCodigo;
    }

    try {
        $stmt = $pdo->prepare("
            $ambito
            SELECT s.codigo, s.denominacion,
                   p.codigo AS superior_codigo, p.denominacion AS superior_nombre,
                   a.codigo AS segundo_superior_codigo, a.denominacion AS segundo_superior_nombre
            FROM ubicaciones_tecnicas_sap s
            LEFT JOIN ubicaciones_tecnicas_sap p ON p.codigo = s.codigo_superior
            LEFT JOIN ubicaciones_tecnicas_sap a ON a.codigo = p.codigo_superior
            WHERE $condicion
            LIMIT 2
        ");
        $stmt->execute($params);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return count($filas) === 1 ? $filas[0] : null;
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
        return null;
    }
}

function departamentoSapParaSeccion(?array $equivalencia, ?string $ubicacion, ?string $departamento): ?string
{
    return $equivalencia['departamento_codigo'] ?? (
        strtoupper(trim($ubicacion ?? '')) === 'ZONA'
        && strtoupper(trim($departamento ?? '')) === 'AUTOMOVILISMO'
            ? '20700800'
            : null
    );
}

function unidadesSapParaFicha(PDO $pdo, ?string $ubicacion, ?string $departamento, ?string $seccion): array
{
    $equivalencia = buscarEquivalenciaSap($pdo, $ubicacion, $departamento, $seccion);
    $codigoDepartamento = departamentoSapParaSeccion($equivalencia, $ubicacion, $departamento);
    $departamentoSap = buscarJerarquiaSeccionSap($pdo, $codigoDepartamento, $departamento);
    $codigoDepartamento = $departamentoSap['codigo'] ?? $codigoDepartamento;
    $codigoSeccion = $equivalencia['seccion_codigo'] ?? null;

    // En Zona se usa también «Automovilismo» como nombre local de Equipo Conductores.
    if ($codigoSeccion === null && $codigoDepartamento === '20700800'
        && strtoupper(trim($ubicacion ?? '')) === 'ZONA'
        && strtoupper(trim($departamento ?? '')) === 'AUTOMOVILISMO'
        && strtoupper(trim($seccion ?? '')) === 'AUTOMOVILISMO') {
        $codigoSeccion = '20700800A';
    }

    return [$departamentoSap, buscarJerarquiaSeccionSap($pdo, $codigoSeccion, $seccion, $codigoDepartamento)];
}
