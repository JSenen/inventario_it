<?php

require_once __DIR__ . '/ubicaciones_schema.php';
require_once __DIR__ . '/secciones_departamento.php';

function ensureTrasladosSapSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS traslados_sap_equipos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            equipo_id INT NOT NULL,
            tipo ENUM('traslado', 'salida_almacen') NOT NULL,
            fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            equipo VARCHAR(255) NOT NULL,
            numero_serie VARCHAR(150) DEFAULT NULL,
            numero_alfil VARCHAR(100) DEFAULT NULL,
            origen TEXT NOT NULL,
            destino TEXT NOT NULL,
            origen_sap VARCHAR(100) DEFAULT NULL,
            destino_sap VARCHAR(100) DEFAULT NULL,
            tramitado_fecha DATETIME DEFAULT NULL,
            tramitado_por VARCHAR(150) DEFAULT NULL,
            INDEX (tramitado_fecha, fecha),
            INDEX (equipo_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function registrarTrasladoSapEquipo(PDO $pdo, int $id, array $origen, array $destino): void
{
    $estadoAnterior = strtoupper(strtr(trim($origen['estado'] ?? ''), ['é' => 'E', 'É' => 'E']));
    $estadoNuevo = strtoupper(strtr(trim($destino['estado'] ?? ''), ['é' => 'E', 'É' => 'E']));
    $desdeAlmacen = $estadoAnterior === 'ALMACEN';
    if ($estadoNuevo === 'ALMACEN' || ($desdeAlmacen && !in_array($estadoNuevo, ['ACTIVO', 'PRESTADO'], true))) {
        return;
    }

    $campos = ['ubicacion', 'departamento', 'seccion'];
    $unidadAnterior = [];
    $unidadNueva = [];
    foreach ($campos as $campo) {
        $unidadAnterior[] = trim($origen[$campo] ?? '');
        $unidadNueva[] = trim($destino[$campo] ?? '');
    }

    if (($unidadNueva === ['', '', ''] && empty($destino['sap_codigo']))
        || (!$desdeAlmacen && array_map('claveSeccionInventario', $unidadAnterior) === array_map('claveSeccionInventario', $unidadNueva))) {
        return;
    }

    $sapOrigen = $desdeAlmacen ? null : buscarEquivalenciaSap($pdo, ...$unidadAnterior);
    $codigoDestino = $destino['sap_codigo'] ?? null;
    if ($codigoDestino === null) {
        $sapDestino = buscarEquivalenciaSap($pdo, ...$unidadNueva);
        $codigoDestino = $sapDestino['seccion_codigo'] ?? $sapDestino['departamento_codigo'] ?? null;
    }
    $stmt = $pdo->prepare("
        INSERT INTO traslados_sap_equipos
            (equipo_id, tipo, equipo, numero_serie, numero_alfil, origen, destino, origen_sap, destino_sap)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $id,
        $desdeAlmacen ? 'salida_almacen' : 'traslado',
        trim(($destino['marca'] ?? '') . ' ' . ($destino['modelo'] ?? '')),
        $destino['numero_serie'] ?? null,
        $destino['numero_alfil'] ?? null,
        $desdeAlmacen ? 'Almacén' : implode(' / ', array_filter($unidadAnterior, 'strlen')),
        implode(' / ', array_filter($unidadNueva, 'strlen')) ?: $codigoDestino,
        $sapOrigen['seccion_codigo'] ?? $sapOrigen['departamento_codigo'] ?? null,
        $codigoDestino,
    ]);
}
