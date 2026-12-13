<?php

function claveSeccionInventario(?string $valor): string
{
    return strtoupper(strtr(trim($valor ?? ''), [
        'á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ü' => 'Ü', 'ñ' => 'Ñ',
    ]));
}

function cargarSeccionesPorDepartamento(PDO $pdo): array
{
    $relaciones = ['registradas' => [], 'locales' => [], 'sap' => [], 'ramas' => [], 'excluidas' => [], 'departamentos_excluidos' => []];
    $registros = $pdo->query("
        SELECT DISTINCT e.departamento, s.nombre AS seccion
        FROM equipos e JOIN secciones s ON s.id = e.seccion_id
        UNION
        SELECT DISTINCT departamento, seccion FROM telefonos
    ");
    foreach ($registros as $fila) {
        $departamento = claveSeccionInventario($fila['departamento']);
        $seccion = claveSeccionInventario($fila['seccion']);
        if ($departamento !== '' && $seccion !== '') {
            $relaciones['registradas'][$departamento][$seccion] = true;
        }
    }

    try {
        $configuradas = $pdo->query("
            SELECT d.nombre AS departamento, s.nombre AS seccion
            FROM departamentos d
            LEFT JOIN departamentos_secciones ds ON ds.departamento_id = d.id
            LEFT JOIN secciones s ON s.id = ds.seccion_id
            WHERE d.secciones_configuradas = 1
        ");
        foreach ($configuradas as $fila) {
            $departamento = claveSeccionInventario($fila['departamento']);
            $relaciones['locales'][$departamento] ??= [];
            $seccion = claveSeccionInventario($fila['seccion']);
            if ($seccion !== '') {
                $relaciones['locales'][$departamento][$seccion] = true;
            }
        }
    } catch (PDOException $e) {
        if (!in_array($e->getCode(), ['42S02', '42S22'], true)) {
            throw $e;
        }
    }

    try {
        $confirmadas = $pdo->query("
            SELECT e.ubicacion, e.departamento, e.seccion, s.codigo, s.denominacion
            FROM equivalencias_sap e
            JOIN ubicaciones_tecnicas_sap s ON s.codigo = e.seccion_sap
        ");
        foreach ($confirmadas as $fila) {
            $ubicacion = claveSeccionInventario($fila['ubicacion']);
            $departamento = claveSeccionInventario($fila['departamento']);
            $seccion = claveSeccionInventario($fila['seccion']);
            if ($departamento !== '' && $seccion !== '') {
                $relaciones['sap'][$ubicacion][$departamento][$seccion] = $fila['codigo'] . ' — ' . $fila['denominacion'];
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
    }

    try {
        foreach ($pdo->query('SELECT ubicacion, departamento, seccion FROM ramas_locales') as $fila) {
            $relaciones['ramas'][claveSeccionInventario($fila['ubicacion'])][claveSeccionInventario($fila['departamento'])][claveSeccionInventario($fila['seccion'])] = true;
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
    try {
        foreach ($pdo->query('SELECT ubicacion, departamento, seccion FROM secciones_excluidas') as $fila) {
            $relaciones['excluidas'][claveSeccionInventario($fila['ubicacion'])][claveSeccionInventario($fila['departamento'])][claveSeccionInventario($fila['seccion'])] = true;
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
    try {
        foreach ($pdo->query('SELECT ubicacion, departamento FROM departamentos_excluidos') as $fila) {
            $relaciones['departamentos_excluidos'][claveSeccionInventario($fila['ubicacion'])][claveSeccionInventario($fila['departamento'])] = true;
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
    }
    return $relaciones;
}

function departamentoPermitido(array $relaciones, ?string $ubicacion, ?string $departamento): bool
{
    return !isset($relaciones['departamentos_excluidos'][claveSeccionInventario($ubicacion)][claveSeccionInventario($departamento)]);
}

function seccionPermitida(
    array $relaciones,
    ?string $ubicacion,
    ?string $departamento,
    ?string $seccion,
    ?array $asignacionOriginal = null
): bool {
    $sede = claveSeccionInventario($ubicacion);
    $dep = claveSeccionInventario($departamento);
    $sec = claveSeccionInventario($seccion);
    if (!departamentoPermitido($relaciones, $ubicacion, $departamento)) return false;
    if ($sec === '' || ($asignacionOriginal !== null && array_map('claveSeccionInventario', $asignacionOriginal) === [$sede, $dep, $sec])) {
        return true;
    }

    if (isset($relaciones['excluidas'][$sede][$dep][$sec])) return false;
    $locales = $relaciones['locales'][$dep] ?? $relaciones['registradas'][$dep] ?? [];
    return isset($relaciones['ramas'][$sede][$dep][$sec]) || isset($locales[$sec]) || isset($relaciones['sap'][$sede][$dep][$sec]);
}

function conservarOpcionInventario(array &$opciones, ?string $nombre): void
{
    $clave = claveSeccionInventario($nombre);
    if ($clave !== '' && !in_array($clave, array_map('claveSeccionInventario', array_column($opciones, 'nombre')), true)) {
        $opciones[] = ['nombre' => $nombre];
    }
}

function ensureSeccionesDepartamentoSchema(PDO $pdo): void
{
    if (!$pdo->query("SHOW COLUMNS FROM departamentos WHERE Field = 'secciones_configuradas'")->fetch()) {
        $pdo->exec("ALTER TABLE departamentos ADD COLUMN IF NOT EXISTS secciones_configuradas TINYINT(1) NOT NULL DEFAULT 0");
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS departamentos_secciones (
            departamento_id INT NOT NULL,
            seccion_id INT NOT NULL,
            PRIMARY KEY (departamento_id, seccion_id),
            FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE CASCADE,
            FOREIGN KEY (seccion_id) REFERENCES secciones(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}
