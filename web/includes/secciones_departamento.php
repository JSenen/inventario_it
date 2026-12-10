<?php

function claveSeccionInventario(?string $valor): string
{
    return strtoupper(strtr(trim($valor ?? ''), [
        'á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ü' => 'Ü', 'ñ' => 'Ñ',
    ]));
}

function cargarSeccionesPorDepartamento(PDO $pdo): array
{
    $relaciones = ['registradas' => [], 'sap' => []];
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

    return $relaciones;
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
    if ($sec === '' || ($asignacionOriginal !== null && array_map('claveSeccionInventario', $asignacionOriginal) === [$sede, $dep, $sec])) {
        return true;
    }

    $opciones = $relaciones['sap'][$sede][$dep] ?? $relaciones['registradas'][$dep] ?? [];
    return isset($opciones[$sec]);
}

function conservarOpcionInventario(array &$opciones, ?string $nombre): void
{
    $clave = claveSeccionInventario($nombre);
    if ($clave !== '' && !in_array($clave, array_map('claveSeccionInventario', array_column($opciones, 'nombre')), true)) {
        $opciones[] = ['nombre' => $nombre];
    }
}
