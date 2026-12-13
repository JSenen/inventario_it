<?php
require_once __DIR__.'/logger.php';

/** Planifica el cambio completo antes de escribir para detectar fusiones incompatibles. */
function planificarEquivalenciasLocales(array $filas, array $origen, string $nivel, string $nombre): array
{
    $campos = ['ubicacion', 'departamento', 'seccion'];
    $limite = array_search($nivel, $campos, true);
    if ($limite === false) {
        throw new RuntimeException('El nivel de la rama no es válido.');
    }
    $resultado = [];
    foreach ($filas as $fila) {
        $afectada = true;
        foreach (array_slice($campos, 0, $limite + 1) as $campo) {
            $afectada = $afectada && $fila[$campo] === $origen[$campo];
        }
        if ($afectada) $fila[$nivel] = $nombre;
        $clave = serialize([$fila['ubicacion'], $fila['departamento'], $fila['seccion']]);
        if (isset($resultado[$clave]) &&
            [$resultado[$clave]['departamento_sap'], $resultado[$clave]['seccion_sap']] !== [$fila['departamento_sap'], $fila['seccion_sap']]) {
            throw new RuntimeException('Las ramas tienen equivalencias SAP diferentes. Revisa o quita esas equivalencias antes de agruparlas.');
        }
        $resultado[$clave] = $fila;
    }
    return array_values($resultado);
}

function renombrarRamaLocal(PDO $pdo, array $origen, string $nivel, string $nombre): void
{
    $campos = ['ubicacion', 'departamento', 'seccion'];
    $limite = array_search($nivel, $campos, true);
    if ($limite === false || $nombre === '' || preg_match_all('/./us', $nombre) > 100) {
        throw new RuntimeException('Indica un nivel válido y un nombre de hasta 100 caracteres.');
    }
    $nombreClave = claveSeccionInventario($nombre);
    $transaccionPropia = !$pdo->inTransaction();
    if ($transaccionPropia) $pdo->beginTransaction();
    try {
        // Bloqueo común para serializar correcciones de ramas y comprobar sus equivalencias.
        $equivalencias = $pdo->query('SELECT ubicacion, departamento, seccion, departamento_sap, seccion_sap FROM equivalencias_sap FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
        $plan = planificarEquivalenciasLocales($equivalencias, $origen, $nivel, $nombreClave);
        $ramas = $pdo->query('SELECT ubicacion, departamento, seccion, NULL AS departamento_sap, NULL AS seccion_sap FROM ramas_locales FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
        $planRamas = planificarEquivalenciasLocales($ramas, $origen, $nivel, $nombreClave);
        $contactos = $pdo->query('SELECT ubicacion, departamento, seccion, extension FROM ramas_extensiones FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
        $planContactos = [];
        foreach ($contactos as $contacto) {
            $coincide = true;
            foreach (array_slice($campos, 0, $limite + 1) as $campo) $coincide = $coincide && $contacto[$campo] === $origen[$campo];
            if ($coincide) $contacto[$nivel] = $nombreClave;
            $claveContacto = serialize([$contacto['ubicacion'], $contacto['departamento'], $contacto['seccion']]);
            if (isset($planContactos[$claveContacto]) && $planContactos[$claveContacto]['extension'] !== $contacto['extension']) throw new RuntimeException('Las ramas tienen extensiones telefónicas distintas. Revisa sus extensiones antes de agruparlas.');
            $planContactos[$claveContacto] = $contacto;
        }
        $pdo->exec('DELETE FROM ramas_locales');
        $guardarRama = $pdo->prepare('INSERT INTO ramas_locales (ubicacion, departamento, seccion) VALUES (?, ?, ?)');
        foreach ($planRamas as $rama) $guardarRama->execute([$rama['ubicacion'], $rama['departamento'], $rama['seccion']]);
        if ($nivel !== 'seccion') {
            $excluidas = $pdo->query('SELECT ubicacion, departamento, seccion, NULL AS departamento_sap, NULL AS seccion_sap FROM secciones_excluidas FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
            $planExcluidas = planificarEquivalenciasLocales($excluidas, $origen, $nivel, $nombreClave);
            $pdo->exec('DELETE FROM secciones_excluidas');
            $guardarExclusion = $pdo->prepare('INSERT INTO secciones_excluidas (ubicacion, departamento, seccion) VALUES (?, ?, ?)');
            foreach ($planExcluidas as $fila) $guardarExclusion->execute([$fila['ubicacion'], $fila['departamento'], $fila['seccion']]);
        } else {
            // Una corrección explícita puede recuperar un nombre eliminado anteriormente.
            $stmt = $pdo->prepare('DELETE FROM secciones_excluidas WHERE ubicacion=? AND departamento=? AND seccion=?');
            $stmt->execute([$origen['ubicacion'], $origen['departamento'], $nombreClave]);
        }
        if ($nivel === 'ubicacion') {
            $departamentosExcluidos = $pdo->query("SELECT ubicacion, departamento, '' AS seccion, NULL AS departamento_sap, NULL AS seccion_sap FROM departamentos_excluidos FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
            $planDepartamentos = planificarEquivalenciasLocales($departamentosExcluidos, $origen, $nivel, $nombreClave);
            $pdo->exec('DELETE FROM departamentos_excluidos');
            $guardarDepartamento = $pdo->prepare('INSERT INTO departamentos_excluidos (ubicacion, departamento) VALUES (?, ?)');
            foreach ($planDepartamentos as $fila) $guardarDepartamento->execute([$fila['ubicacion'], $fila['departamento']]);
        } elseif ($nivel === 'departamento') {
            $stmt = $pdo->prepare('DELETE FROM departamentos_excluidos WHERE ubicacion=? AND departamento=?');
            $stmt->execute([$origen['ubicacion'], $nombreClave]);
        }
        $pdo->exec('DELETE FROM ramas_extensiones');
        $guardarContacto = $pdo->prepare('INSERT INTO ramas_extensiones (ubicacion, departamento, seccion, extension) VALUES (?, ?, ?, ?)');
        foreach ($planContactos as $contacto) $guardarContacto->execute([$contacto['ubicacion'], $contacto['departamento'], $contacto['seccion'], $contacto['extension']]);
        $condiciones = [];
        $valores = [];
        foreach (array_slice($campos, 0, $limite + 1) as $campo) {
            $expresion = $campo === 'seccion' ? 's.nombre' : 'e.' . $campo;
            $condiciones[] = "UPPER(TRIM(COALESCE($expresion, ''))) COLLATE utf8mb4_bin = ?";
            $valores[] = $origen[$campo];
        }
        $donde = implode(' AND ', $condiciones);
        $tablaCatalogo = ['ubicacion' => 'ubicaciones', 'departamento' => 'departamentos', 'seccion' => 'secciones'][$nivel];
        $stmt = $pdo->prepare("SELECT id FROM $tablaCatalogo WHERE UPPER(TRIM(nombre)) COLLATE utf8mb4_bin = ? ORDER BY id LIMIT 1 FOR UPDATE");
        $stmt->execute([$nombreClave]);
        $id = $stmt->fetchColumn();
        if (!$id) {
            $stmt = $pdo->prepare("INSERT INTO $tablaCatalogo (nombre) VALUES (?)");
            $stmt->execute([$nombre]);
            $id = $pdo->lastInsertId();
            if ($nivel !== 'ubicacion') {
                $stmt = $pdo->prepare("SELECT extension, correo FROM $tablaCatalogo WHERE UPPER(TRIM(nombre)) COLLATE utf8mb4_bin = ? ORDER BY id LIMIT 1");
                $stmt->execute([$origen[$nivel]]);
                $contactoAnterior = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($contactoAnterior !== false) {
                    $stmt = $pdo->prepare("UPDATE $tablaCatalogo SET extension=?, correo=? WHERE id=?");
                    $stmt->execute([$contactoAnterior['extension'], $contactoAnterior['correo'], $id]);
                }
            }
        }
        if ($nivel === 'ubicacion') {
            $stmt = $pdo->prepare('SELECT descripcion, ubicacion_tecnica_sap FROM ubicaciones WHERE UPPER(TRIM(nombre)) COLLATE utf8mb4_bin = ? ORDER BY id LIMIT 1');
            $stmt->execute([$origen['ubicacion']]);
            $sede = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare('SELECT ubicacion_tecnica_sap FROM ubicaciones WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $codigoDestino = trim((string)$stmt->fetchColumn());
            $codigoOrigen = trim((string)($sede['ubicacion_tecnica_sap'] ?? ''));
            if ($codigoDestino !== '' && $codigoOrigen !== '' && $codigoDestino !== $codigoOrigen) {
                throw new RuntimeException('Las ubicaciones tienen códigos SAP de sede diferentes. Revisa sus códigos antes de agruparlas.');
            }
            if ($sede && $codigoDestino === '' && $codigoOrigen !== '') {
                $stmt = $pdo->prepare('UPDATE ubicaciones SET ubicacion_tecnica_sap = ? WHERE id = ?');
                $stmt->execute([$codigoOrigen, $id]);
            }
        }
        $columna = $nivel === 'seccion' ? 'seccion_id' : $nivel;
        $stmt = $pdo->prepare("UPDATE equipos e LEFT JOIN secciones s ON s.id = e.seccion_id SET e.$columna = ? WHERE $donde");
        $stmt->execute([$nivel === 'seccion' ? $id : $nombre, ...$valores]);
        $dondeTelefonos = str_replace(['s.nombre', 'e.'], ['e.seccion', 'e.'], $donde);
        $stmt = $pdo->prepare("UPDATE telefonos e SET e.$nivel = ? WHERE $dondeTelefonos");
        $stmt->execute([$nombre, ...$valores]);

        // Solo las claves que cambian: conserva las restantes y reúne duplicados compatibles.
        $stmt = $pdo->prepare('DELETE FROM equivalencias_sap WHERE ubicacion = ? AND departamento = ? AND seccion = ?');
        foreach ($equivalencias as $fila) {
            $coincide = true;
            foreach (array_slice($campos, 0, $limite + 1) as $campo) $coincide = $coincide && $fila[$campo] === $origen[$campo];
            if ($coincide) $stmt->execute([$fila['ubicacion'], $fila['departamento'], $fila['seccion']]);
        }
        $stmt = $pdo->prepare('INSERT INTO equivalencias_sap (ubicacion, departamento, seccion, departamento_sap, seccion_sap) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE departamento_sap = VALUES(departamento_sap), seccion_sap = VALUES(seccion_sap)');
        foreach ($plan as $fila) $stmt->execute([$fila['ubicacion'], $fila['departamento'], $fila['seccion'], $fila['departamento_sap'], $fila['seccion_sap']]);

        // Mantiene disponibles las secciones corregidas en departamentos con selección explícita.
        $valoresDestino = $valores;
        $valoresDestino[count($valoresDestino) - 1] = $nombreClave;
        $stmt = $pdo->prepare("INSERT IGNORE INTO departamentos_secciones (departamento_id, seccion_id)
            SELECT DISTINCT d.id, s.id FROM departamentos d
            JOIN equipos e ON UPPER(TRIM(e.departamento)) COLLATE utf8mb4_bin = UPPER(TRIM(d.nombre)) COLLATE utf8mb4_bin
            JOIN secciones s ON s.id = e.seccion_id WHERE d.secciones_configuradas = 1 AND $donde");
        $stmt->execute($valoresDestino);
        $stmt = $pdo->prepare("INSERT IGNORE INTO departamentos_secciones (departamento_id, seccion_id)
            SELECT DISTINCT d.id, s.id FROM departamentos d
            JOIN telefonos e ON UPPER(TRIM(e.departamento)) COLLATE utf8mb4_bin = UPPER(TRIM(d.nombre)) COLLATE utf8mb4_bin
            JOIN secciones s ON UPPER(TRIM(s.nombre)) COLLATE utf8mb4_bin = UPPER(TRIM(e.seccion)) COLLATE utf8mb4_bin
            WHERE d.secciones_configuradas = 1 AND $dondeTelefonos");
        $stmt->execute($valoresDestino);
        logActividad($pdo,'RENOMBRAR_RAMA','Corrección de '.$nivel.' en '.$origen['ubicacion'].' / '.$origen['departamento'].' / '.$origen['seccion'],
            ['modulo'=>'ORGANIZACION','entidad'=>'rama','entidad_id'=>hash('sha256',serialize($origen)), 'cambios'=>[$nivel=>['antes'=>$origen[$nivel],'despues'=>$nombreClave]]]);
        if ($transaccionPropia) $pdo->commit();
    } catch (Throwable $e) {
        if ($transaccionPropia) $pdo->rollBack();
        throw $e;
    }
}

function ensureRamasLocalesSchema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ramas_locales (
        ubicacion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        departamento VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        seccion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        PRIMARY KEY (ubicacion, departamento, seccion)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS secciones_excluidas (
        ubicacion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        departamento VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        seccion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        PRIMARY KEY (ubicacion, departamento, seccion)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS departamentos_excluidos (
        ubicacion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        departamento VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        PRIMARY KEY (ubicacion, departamento)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function crearSeccionLocal(PDO $pdo, array $grupo, string $nombre): void
{
    if ($nombre === '' || preg_match_all('/./us', $nombre) > 100) {
        throw new RuntimeException('Escribe un nombre de sección de hasta 100 caracteres.');
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM secciones WHERE UPPER(TRIM(nombre)) COLLATE utf8mb4_bin = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([claveSeccionInventario($nombre)]);
        if (!$stmt->fetchColumn()) {
            $stmt = $pdo->prepare('INSERT INTO secciones (nombre) VALUES (?)');
            $stmt->execute([$nombre]);
        }
        $stmt = $pdo->prepare('INSERT IGNORE INTO ramas_locales (ubicacion, departamento, seccion) VALUES (?, ?, ?)');
        $stmt->execute([$grupo['ubicacion'], $grupo['departamento'], claveSeccionInventario($nombre)]);
        $stmt = $pdo->prepare('DELETE FROM secciones_excluidas WHERE ubicacion=? AND departamento=? AND seccion=?');
        $stmt->execute([$grupo['ubicacion'], $grupo['departamento'], claveSeccionInventario($nombre)]);
        logActividad($pdo,'CREAR_SECCION_LOCAL','Sección propia en '.$grupo['ubicacion'].' / '.$grupo['departamento'],['modulo'=>'ORGANIZACION','entidad'=>'seccion_local','entidad_id'=>hash('sha256',serialize($grupo)), 'cambios'=>['seccion'=>['antes'=>null,'despues'=>claveSeccionInventario($nombre)]]]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function confirmarOrganizacionSap(PDO $pdo, array $grupo, string $dep, ?string $sec, array $catalogo, bool $usarNombres): void
{
    $grupoOriginal=$grupo;
    $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('SELECT departamento_sap,seccion_sap FROM equivalencias_sap WHERE ubicacion=? AND departamento=? AND seccion=? FOR UPDATE');
        $stmt->execute([$grupo['ubicacion'],$grupo['departamento'],$grupo['seccion']]);$anterior=$stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $stmt = $pdo->prepare('INSERT INTO equivalencias_sap (ubicacion, departamento, seccion, departamento_sap, seccion_sap) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE departamento_sap = VALUES(departamento_sap), seccion_sap = VALUES(seccion_sap)');
        $stmt->execute([$grupo['ubicacion'], $grupo['departamento'], $grupo['seccion'], $dep, $sec]);
        if ($usarNombres) {
            // La sección afecta al grupo; el departamento cambia en toda la sede.
            if ($sec !== null) {
                renombrarRamaLocal($pdo, $grupo, 'seccion', $catalogo[$sec]['denominacion']);
                $grupo['seccion'] = claveSeccionInventario($catalogo[$sec]['denominacion']);
            }
            renombrarRamaLocal($pdo, $grupo, 'departamento', $catalogo[$dep]['denominacion']);
        }
        logActividad($pdo,'CONFIRMAR_EQUIVALENCIA_SAP','Equivalencia confirmada en '.$grupo['ubicacion'].' / '.$grupo['departamento'],['modulo'=>'ORGANIZACION','entidad'=>'equivalencia_sap','entidad_id'=>hash('sha256',serialize($grupoOriginal)), 'cambios'=>['departamento_sap'=>['antes'=>$anterior['departamento_sap']??null,'despues'=>$dep],'seccion_sap'=>['antes'=>$anterior['seccion_sap']??null,'despues'=>$sec],'adoptar_nombres'=>$usarNombres]]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function eliminarSeccionLocal(PDO $pdo, array $origen, ?array $destino = null): void
{
    if ($origen['seccion'] === '') throw new RuntimeException('Este grupo no tiene una sección que eliminar.');
    if ($destino !== null && ($destino['ubicacion'] !== $origen['ubicacion'] || $destino['departamento'] !== $origen['departamento'] || $destino['seccion'] === '' || $destino['seccion'] === $origen['seccion'])) {
        throw new RuntimeException('Elige otra sección de esta misma ubicación y departamento.');
    }
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT ubicacion, departamento, seccion FROM equivalencias_sap FOR UPDATE')->fetchAll();
        $valores = [$origen['ubicacion'], $origen['departamento'], $origen['seccion']];
        $condicion = "UPPER(TRIM(COALESCE(e.ubicacion, ''))) COLLATE utf8mb4_bin = ? AND UPPER(TRIM(COALESCE(e.departamento, ''))) COLLATE utf8mb4_bin = ? AND UPPER(TRIM(COALESCE(s.nombre, ''))) COLLATE utf8mb4_bin = ?";
        $condicionTelefonos = str_replace('s.nombre', 'e.seccion', $condicion);
        $stmt = $pdo->prepare("SELECT e.id FROM equipos e LEFT JOIN secciones s ON s.id=e.seccion_id WHERE $condicion FOR UPDATE");
        $stmt->execute($valores);
        $equipos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt = $pdo->prepare("SELECT e.id FROM telefonos e WHERE $condicionTelefonos FOR UPDATE");
        $stmt->execute($valores);
        $telefonos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (($equipos || $telefonos) && $destino === null) throw new RuntimeException('La sección contiene equipos o teléfonos. Elige una sección de destino para trasladarlos.');
        if ($destino !== null) {
            $relaciones = cargarSeccionesPorDepartamento($pdo);
            if (!seccionPermitida($relaciones, $destino['ubicacion'], $destino['departamento'], $destino['seccion'])) throw new RuntimeException('La sección de destino ya no está disponible.');
            $stmt = $pdo->prepare('SELECT id FROM secciones WHERE UPPER(TRIM(nombre)) COLLATE utf8mb4_bin = ? ORDER BY id LIMIT 1 FOR UPDATE');
            $stmt->execute([$destino['seccion']]);
            $id = $stmt->fetchColumn();
            if (!$id) throw new RuntimeException('La sección de destino ya no existe en el catálogo.');
            $stmt = $pdo->prepare("UPDATE equipos e LEFT JOIN secciones s ON s.id=e.seccion_id SET e.seccion_id=? WHERE $condicion");
            $stmt->execute([$id, ...$valores]);
            $stmt = $pdo->prepare("UPDATE telefonos e SET e.seccion=? WHERE $condicionTelefonos");
            $stmt->execute([$destino['seccion'], ...$valores]);
        }
        foreach (['ramas_locales', 'equivalencias_sap', 'ramas_extensiones'] as $tabla) {
            $stmt = $pdo->prepare("DELETE FROM $tabla WHERE ubicacion=? AND departamento=? AND seccion=?");
            $stmt->execute($valores);
        }
        $stmt = $pdo->prepare('INSERT IGNORE INTO secciones_excluidas (ubicacion, departamento, seccion) VALUES (?, ?, ?)');
        $stmt->execute($valores);
        logActividad($pdo,'ELIMINAR_SECCION_LOCAL','Retirada de '.$origen['ubicacion'].' / '.$origen['departamento'].' / '.$origen['seccion'],['modulo'=>'ORGANIZACION','entidad'=>'rama','entidad_id'=>hash('sha256',serialize($origen)), 'cambios'=>['seccion_origen'=>$origen['seccion'],'seccion_destino'=>$destino['seccion']??null,'equipos_trasladados'=>count($equipos),'telefonos_trasladados'=>count($telefonos)]]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function eliminarDepartamentoLocal(PDO $pdo, array $origen, ?array $destino = null): void
{
    if ($origen['departamento'] === '') throw new RuntimeException('Este grupo no tiene departamento que eliminar.');
    if ($destino !== null && ($destino['ubicacion'] !== $origen['ubicacion'] || $destino['departamento'] === '' || $destino['departamento'] === $origen['departamento'])) {
        throw new RuntimeException('Elige otro departamento de esta misma ubicación.');
    }
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT ubicacion, departamento, seccion FROM equivalencias_sap FOR UPDATE')->fetchAll();
        $valores = [$origen['ubicacion'], $origen['departamento']];
        $donde = "UPPER(TRIM(COALESCE(e.ubicacion, ''))) COLLATE utf8mb4_bin = ? AND UPPER(TRIM(COALESCE(e.departamento, ''))) COLLATE utf8mb4_bin = ?";
        $contenido = false;
        foreach (['equipos', 'telefonos'] as $tabla) {
            $stmt = $pdo->prepare("SELECT e.id FROM $tabla e WHERE $donde FOR UPDATE");
            $stmt->execute($valores);
            $contenido = (bool)$stmt->fetchAll(PDO::FETCH_COLUMN) || $contenido;
        }
        $stmt = $pdo->prepare("SELECT seccion FROM ramas_locales WHERE ubicacion=? AND departamento=? FOR UPDATE");
        $stmt->execute($valores);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $seccion) $contenido = $seccion !== '' || $contenido;
        $stmt = $pdo->prepare('SELECT seccion FROM equivalencias_sap WHERE ubicacion=? AND departamento=?');
        $stmt->execute($valores);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $seccion) $contenido = $seccion !== '' || $contenido;
        if ($contenido && $destino === null) throw new RuntimeException('El departamento contiene secciones, equipos o teléfonos. Elige un departamento de destino para trasladarlos.');
        if ($destino !== null && !departamentoPermitido(cargarSeccionesPorDepartamento($pdo), $destino['ubicacion'], $destino['departamento'])) {
            throw new RuntimeException('El departamento de destino ya no está disponible.');
        }
        if ($destino !== null) {
            $stmt = $pdo->prepare("INSERT IGNORE INTO ramas_locales (ubicacion, departamento, seccion) SELECT ubicacion, departamento, seccion FROM equivalencias_sap WHERE ubicacion=? AND departamento=? AND seccion <> ''");
            $stmt->execute($valores);
        }
        // La equivalencia del origen no se aplica al departamento receptor.
        foreach (['equivalencias_sap', 'secciones_excluidas'] as $tabla) {
            $stmt = $pdo->prepare("DELETE FROM $tabla WHERE ubicacion=? AND departamento=?");
            $stmt->execute($valores);
        }
        // Se retira el contacto del departamento de origen; las extensiones de sus
        // secciones se trasladan, comprobando conflictos con las del destino.
        $stmt = $pdo->prepare("DELETE FROM ramas_extensiones WHERE ubicacion=? AND departamento=? AND seccion=''");
        $stmt->execute($valores);
        if ($destino !== null) {
            // Mantiene también las secciones sin activos y las usadas por teléfonos.
            $stmt = $pdo->prepare("INSERT IGNORE INTO ramas_locales (ubicacion, departamento, seccion)
                SELECT ?, ?, UPPER(TRIM(s.nombre)) FROM equipos e JOIN secciones s ON s.id=e.seccion_id WHERE $donde
                UNION SELECT ?, ?, UPPER(TRIM(e.seccion)) FROM telefonos e WHERE $donde AND TRIM(COALESCE(e.seccion,'')) <> ''");
            $stmt->execute([$origen['ubicacion'], $origen['departamento'], ...$valores, $origen['ubicacion'], $origen['departamento'], ...$valores]);
            // Las secciones trasladadas se incorporan explícitamente al destino.
            $stmt = $pdo->prepare('SELECT seccion FROM ramas_locales WHERE ubicacion=? AND departamento=?');
            $stmt->execute($valores);
            $secciones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $restaurar = $pdo->prepare('DELETE FROM secciones_excluidas WHERE ubicacion=? AND departamento=? AND seccion=?');
            foreach ($secciones as $seccion) $restaurar->execute([$destino['ubicacion'], $destino['departamento'], $seccion]);
            renombrarRamaLocal($pdo, $origen, 'departamento', $destino['departamento']);
        } else {
            $stmt = $pdo->prepare('DELETE FROM ramas_extensiones WHERE ubicacion=? AND departamento=?');
            $stmt->execute($valores);
            $stmt = $pdo->prepare('DELETE FROM ramas_locales WHERE ubicacion=? AND departamento=?');
            $stmt->execute($valores);
        }
        $stmt = $pdo->prepare('INSERT IGNORE INTO departamentos_excluidos (ubicacion, departamento) VALUES (?, ?)');
        $stmt->execute($valores);
        logActividad($pdo,'ELIMINAR_DEPARTAMENTO_LOCAL','Retirada del departamento en '.$origen['ubicacion'],['modulo'=>'ORGANIZACION','entidad'=>'rama','entidad_id'=>hash('sha256',serialize($origen)), 'cambios'=>['departamento'=>['antes'=>$origen['departamento'],'despues'=>$destino['departamento']??null]]]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function quitarEquivalenciaLocal(PDO $pdo,array $grupo): void
{
    $pdo->beginTransaction();
    try {
        $valores=[$grupo['ubicacion'],$grupo['departamento'],$grupo['seccion']];
        $stmt=$pdo->prepare('SELECT departamento_sap,seccion_sap FROM equivalencias_sap WHERE ubicacion=? AND departamento=? AND seccion=? FOR UPDATE');$stmt->execute($valores);$antes=$stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $stmt=$pdo->prepare('DELETE FROM equivalencias_sap WHERE ubicacion=? AND departamento=? AND seccion=?');$stmt->execute($valores);
        logCambioActividad($pdo,'QUITAR_EQUIVALENCIA_SAP','equivalencia_sap',hash('sha256',serialize($valores)),$antes,[],['departamento_sap','seccion_sap'],['modulo'=>'ORGANIZACION']);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack();throw $e; }
}
