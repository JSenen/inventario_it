<?php

function renovacionSimRelacion(string $tipo): array
{
    return match ($tipo) {
        'equipo' => ['equipo_sim', 'equipo_id', 'equipos'],
        'telefono' => ['telefono_sim', 'telefono_id', 'telefonos'],
        default => throw new InvalidArgumentException('Tipo de activo no válido.'),
    };
}

function renovacionSimsActivas(PDO $pdo, string $tipo, int $id): array
{
    [$tabla, $columna] = renovacionSimRelacion($tipo);
    $s = $pdo->prepare("SELECT r.id AS rel_id, s.id, s.numero, s.operador, s.iccid
        FROM $tabla r JOIN sims s ON s.id=r.sim_id
        WHERE r.$columna=? AND r.fecha_liberacion IS NULL ORDER BY r.id");
    $s->execute([$id]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

/** Bloqueo y lectura actual, dentro de la transacción completa de renovación. */
function renovacionBloquearActivos(PDO $pdo, string $tipo, int $origen, int $destino): array
{
    if (!$pdo->inTransaction()) throw new LogicException('La renovación necesita una transacción.');
    if ($origen <= 0 || $destino <= 0 || $origen === $destino) {
        throw new InvalidArgumentException('Selecciona un sustituto diferente al activo original.');
    }
    [, , $tabla] = renovacionSimRelacion($tipo);
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $s = $pdo->prepare("SELECT * FROM $tabla WHERE id IN (?,?) ORDER BY id$lock");
    $s->execute([$origen, $destino]);
    $activos = array_column($s->fetchAll(PDO::FETCH_ASSOC), null, 'id');
    if (count($activos) !== 2) throw new InvalidArgumentException('Alguno de los activos ya no existe.');
    foreach ($activos as $activo) {
        if (in_array($activo['estado'], ['Baja', 'Baja definitiva'], true)) {
            throw new InvalidArgumentException('Alguno de los activos está dado de baja. Recarga la ficha.');
        }
    }
    return $activos;
}

/** No confirma la transacción: SIM, renovación, auditoría y recibo son una unidad. */
function renovacionTrasladarSim(PDO $pdo, string $tipo, int $origen, int $destino, bool $trasladar, int $simEsperada): ?int
{
    if (!$pdo->inTransaction()) throw new LogicException('El traslado necesita una transacción.');
    [$tabla, $columna] = renovacionSimRelacion($tipo);
    if (!$trasladar) return null;
    if ($origen <= 0 || $destino <= 0 || $origen === $destino || $simEsperada <= 0) {
        throw new InvalidArgumentException('No hay una SIM válida para trasladar. Recarga el formulario.');
    }
    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $s = $pdo->prepare("SELECT id FROM sims WHERE id=?$lock");
    $s->execute([$simEsperada]);
    if (!$s->fetchColumn()) throw new InvalidArgumentException('La SIM ya no existe.');

    $s = $pdo->prepare("SELECT id, sim_id FROM $tabla WHERE $columna=? AND fecha_liberacion IS NULL$lock");
    $s->execute([$origen]);
    $actuales = $s->fetchAll(PDO::FETCH_ASSOC);
    if (count($actuales) !== 1 || (int)$actuales[0]['sim_id'] !== $simEsperada) {
        throw new InvalidArgumentException('La SIM del original ha cambiado o hay varias asignadas. Revisa la ficha antes de renovar.');
    }
    $s->execute([$destino]);
    if ($s->fetch()) throw new InvalidArgumentException('El sustituto ya tiene una SIM asignada. Libérala o desmarca el traslado.');

    // Una SIM no puede estar activa simultáneamente en un teléfono y un equipo.
    foreach (['equipo', 'telefono'] as $otroTipo) {
        [$otraTabla] = renovacionSimRelacion($otroTipo);
        $s = $pdo->prepare("SELECT id FROM $otraTabla WHERE sim_id=? AND fecha_liberacion IS NULL$lock");
        $s->execute([$simEsperada]);
        $relaciones = $s->fetchAll(PDO::FETCH_COLUMN);
        if (($otroTipo === $tipo && count($relaciones) !== 1) || ($otroTipo !== $tipo && $relaciones)) {
            throw new InvalidArgumentException('La SIM tiene otras asignaciones activas. Revísalas antes de trasladarla.');
        }
    }
    $s = $pdo->prepare("UPDATE $tabla SET fecha_liberacion=CURRENT_TIMESTAMP WHERE id=? AND fecha_liberacion IS NULL");
    $s->execute([(int)$actuales[0]['id']]);
    if ($s->rowCount() !== 1) throw new InvalidArgumentException('La asignación de la SIM ha cambiado. Recarga el formulario.');
    $s = $pdo->prepare("INSERT INTO $tabla ($columna, sim_id) VALUES (?,?)");
    $s->execute([$destino, $simEsperada]);
    $s = $pdo->prepare("UPDATE sims SET estado='Asignada' WHERE id=?");
    $s->execute([$simEsperada]);
    return $simEsperada;
}
