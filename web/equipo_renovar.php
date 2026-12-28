<?php
require_once 'auth.php';
require_once __DIR__.'/includes/averias.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/logger.php';
require_once __DIR__ . '/includes/recibos_pdf_helper.php';
require_once __DIR__ . '/includes/equipos_schema.php';
require_once __DIR__ . '/includes/renovaciones_sim.php';
ensureEquipoSimSchema($pdo);


$id_origen = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_origen = (int)($_POST['id_origen'] ?? 0);
}

if ($id_origen <= 0) {
    die('ID de equipo no válido');
}

// Equipo que se va a renovar
$stmtOrigen = $pdo->prepare("
    SELECT e.*, s.nombre AS seccion_nombre
    FROM equipos e
    LEFT JOIN secciones s ON s.id = e.seccion_id
    WHERE e.id = :id
");
$stmtOrigen->execute([':id' => $id_origen]);
$equipo_origen = $stmtOrigen->fetch(PDO::FETCH_ASSOC);

if (!$equipo_origen) {
    die('Equipo original no encontrado');
}
$sims_origen = renovacionSimsActivas($pdo, 'equipo', $id_origen);
$sim_origen = count($sims_origen) === 1 ? $sims_origen[0] : null;
$tipoOrigenUpper = strtoupper($equipo_origen['tipo'] ?? '');
$equipoOrigenConMonitores = ($tipoOrigenUpper === 'PC')
    || (strpos($tipoOrigenUpper, 'PORTATIL') !== false)
    || (strpos($tipoOrigenUpper, 'PORTÁTIL') !== false)
    || ($tipoOrigenUpper === 'PTI');

$stmtIpsOrigen = $pdo->prepare("
    SELECT ie.ip, ie.mac, ie.es_principal, r.nombre AS red_nombre
    FROM ips_equipos ie
    LEFT JOIN redes r ON r.id = ie.red_id
    WHERE ie.equipo_id = :id
    ORDER BY ie.es_principal DESC, ie.id
");
$stmtIpsOrigen->execute([':id' => $id_origen]);
$ips_origen = $stmtIpsOrigen->fetchAll(PDO::FETCH_ASSOC);
$ip_origen = !empty($ips_origen[0]['es_principal']) ? $ips_origen[0] : null;

// Las salidas de almacén permiten consultar el material utilizado en el equipo original.
$stmtMateriales = $pdo->prepare("
    SELECT m.id, m.referencia, m.descripcion, m.unidad, mm.cantidad, mm.fecha
    FROM materiales_movimientos mm
    JOIN materiales m ON m.id = mm.material_id
    WHERE mm.equipo_id = :id AND mm.tipo = 'SALIDA'
    ORDER BY mm.fecha DESC, mm.id DESC
");
$stmtMateriales->execute([':id' => $id_origen]);
$materiales_origen = $stmtMateriales->fetchAll(PDO::FETCH_ASSOC);

// Monitores asociados al equipo origen (solo aplica a PC/PORTÁTIL)
$monitores_origen = [];
if ($equipoOrigenConMonitores) {
    $stmtMon = $pdo->prepare("
        SELECT e.*
        FROM pc_monitores pm
        JOIN equipos e ON e.id = pm.id_monitor
        WHERE pm.id_pc = :id_pc
        ORDER BY e.marca, e.modelo, e.numero_serie
    ");
    $stmtMon->execute([':id_pc' => $id_origen]);
    $monitores_origen = $stmtMon->fetchAll(PDO::FETCH_ASSOC);
}

// Candidatos a ser el nuevo equipo (excluye el actual y los dados de baja)
$stmtCandidatos = $pdo->prepare("
    SELECT e.id, e.etiqueta, e.numero_serie, e.marca, e.modelo, e.estado, e.tipo,
           (SELECT ie.ip FROM ips_equipos ie
            WHERE ie.equipo_id = e.id AND ie.es_principal = 1 ORDER BY ie.id LIMIT 1) AS ip_principal
    FROM equipos e
    WHERE e.id <> :id AND (e.estado IS NULL OR e.estado NOT IN ('Baja', 'Baja definitiva'))
    ORDER BY e.etiqueta ASC, e.id ASC
");
$stmtCandidatos->execute([':id' => $id_origen]);
$candidatos = $stmtCandidatos->fetchAll(PDO::FETCH_ASSOC);

// Monitores libres (sin asignación)
$stmtMonLibres = $pdo->query("
    SELECT e.*
    FROM equipos e
    LEFT JOIN pc_monitores pm ON pm.id_monitor = e.id
    WHERE e.tipo = 'MONITOR'
      AND pm.id_monitor IS NULL
      AND (e.estado IS NULL OR e.estado <> 'Baja')
    ORDER BY e.marca, e.modelo, e.numero_serie
");
$monitores_libres = $stmtMonLibres->fetchAll(PDO::FETCH_ASSOC);

$pdo->exec("
    CREATE TABLE IF NOT EXISTS renovaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        equipo_old_id INT NOT NULL,
        equipo_new_id INT NOT NULL,
        ip_move TINYINT(1) NOT NULL DEFAULT 0,
        licencias_move TINYINT(1) NOT NULL DEFAULT 0,
        sim_movida TINYINT(1) DEFAULT NULL,
        mon_accion VARCHAR(20),
        mon_nuevo_id INT DEFAULT NULL,
        estado_old VARCHAR(20),
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        firma_token VARCHAR(64),
        firma_path VARCHAR(255),
        pdf_path VARCHAR(255),
        pdf_unsigned_path VARCHAR(255),
        pdf_signed_path VARCHAR(255),
        firmado TINYINT(1) DEFAULT 0,
        firmado_fecha DATETIME NULL,
        KEY idx_token (firma_token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$nuevo_equipo_id  = 0;
$mantener_ip      = $ip_origen !== null;
$trasladar_licencias = false;
$trasladar_sim = false;
$monitores_accion = 'trasladar';
$monitor_libre_id = 0;
$estado_viejo     = 'Almacén';
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nuevo_equipo_id    = (int)($_POST['nuevo_equipo_id'] ?? 0);
    $mantener_ip        = ($_POST['mantener_ip'] ?? '') === 'si';
    $trasladar_licencias= ($_POST['trasladar_licencias'] ?? '') === 'si';
    $trasladar_sim      = ($_POST['trasladar_sim'] ?? '') === 'si';
    $sim_esperada       = (int)($_POST['sim_origen_id'] ?? 0);
    $monitores_accion   = $_POST['monitores_accion'] ?? 'trasladar';
    $monitor_libre_id   = (int)($_POST['monitor_libre_id'] ?? 0);
    $estado_viejo       = $_POST['estado_viejo'] ?? 'Almacén';

    // Validaciones básicas
    if ($nuevo_equipo_id <= 0) {
        $errores[] = "Debes seleccionar el equipo que lo sustituirá.";
    } elseif ($nuevo_equipo_id === $id_origen) {
        $errores[] = "El equipo nuevo debe ser diferente al equipo que se renueva.";
    }
    if (!in_array($estado_viejo, ['Almacén','Baja'], true)) {
        $errores[] = "El estado del equipo renovado solo puede ser Almacén o Baja.";
    }
    if (!in_array($monitores_accion, ['trasladar','baja','almacen'], true)) {
        $errores[] = "Acción de monitores no válida.";
    }
    // Datos del equipo nuevo
    $stmtNuevo = $pdo->prepare("SELECT * FROM equipos WHERE id = :id");
    $stmtNuevo->execute([':id' => $nuevo_equipo_id]);
    $equipo_nuevo = $stmtNuevo->fetch(PDO::FETCH_ASSOC);
    if (!$equipo_nuevo) {
        $errores[] = "El equipo nuevo seleccionado no existe.";
    } elseif (in_array($equipo_nuevo['estado'], ['Baja', 'Baja definitiva'], true)) {
        $errores[] = "El equipo nuevo está dado de baja.";
    }

    // Si se quiere mantener la IP, verificar que el equipo nuevo no tenga ya principal
    if ($mantener_ip) {
        $stmtIpNuevo = $pdo->prepare("SELECT COUNT(*) FROM ips_equipos WHERE equipo_id = :id AND es_principal = 1");
        $stmtIpNuevo->execute([':id' => $nuevo_equipo_id]);
        $yaTieneIp = (int)$stmtIpNuevo->fetchColumn();
        if ($yaTieneIp > 0) {
            $errores[] = "El equipo nuevo ya tiene una IP principal. Selecciona «Conservar las IP de ambos equipos» o elige otro sustituto.";
        }
        if (!$ip_origen) {
            $errores[] = "El equipo original no tiene IP principal para trasladar.";
        }
    }

    // Validar monitor libre seleccionado
    if ($monitor_libre_id > 0) {
        $stmtCheckMon = $pdo->prepare("
            SELECT COUNT(*) FROM pc_monitores WHERE id_monitor = :id
        ");
        $stmtCheckMon->execute([':id' => $monitor_libre_id]);
        if ((int)$stmtCheckMon->fetchColumn() > 0) {
            $errores[] = "El monitor seleccionado ya está asignado.";
        }
    }

    if (empty($errores)) {
        try {
            ensureRecibosSchema($pdo);
            $pdo->beginTransaction();
            $activos = renovacionBloquearActivos($pdo, 'equipo', $id_origen, $nuevo_equipo_id);
            $equipo_origen = $activos[$id_origen];
            $equipo_nuevo = $activos[$nuevo_equipo_id];
            avValidarCambioEquipo($pdo,(int)$id_origen,$estado_viejo);
            avValidarCambioEquipo($pdo,(int)$nuevo_equipo_id,'Activo');
            $sim_trasladada = renovacionTrasladarSim($pdo, 'equipo', $id_origen, $nuevo_equipo_id, $trasladar_sim, $sim_esperada);

            if ($mantener_ip) {
                $stmtIps = $pdo->prepare("
                    SELECT id, equipo_id, ip
                    FROM ips_equipos
                    WHERE equipo_id IN (:origen, :nuevo) AND es_principal = 1
                    ORDER BY equipo_id, id
                    FOR UPDATE
                ");
                $stmtIps->execute([':origen' => $id_origen, ':nuevo' => $nuevo_equipo_id]);
                $ipsPrincipales = $stmtIps->fetchAll(PDO::FETCH_ASSOC);
                if (count($ipsPrincipales) !== 1
                    || (int)$ipsPrincipales[0]['equipo_id'] !== $id_origen
                    || $ipsPrincipales[0]['ip'] !== $ip_origen['ip']) {
                    throw new RuntimeException('Las IP principales han cambiado o hay varias asignadas al mismo equipo. Revisa las asignaciones antes de renovar.');
                }

                // La IP y su red se conservan; la MAC pertenece al equipo de origen.
                $stmtMoveIp = $pdo->prepare("UPDATE ips_equipos SET equipo_id = :nuevo, mac = NULL WHERE id = :id");
                $stmtMoveIp->execute([':nuevo' => $nuevo_equipo_id, ':id' => $ipsPrincipales[0]['id']]);
            }

            // 2) Gestionar monitores del equipo origen (solo si era PC/PORTÁTIL)
            if (!empty($monitores_origen) && $equipoOrigenConMonitores) {
                $idsMon = array_column($monitores_origen, 'id');
                $placeholders = implode(',', array_fill(0, count($idsMon), '?'));

                if ($monitores_accion === 'trasladar') {
                    $stmtUpd = $pdo->prepare("UPDATE pc_monitores SET id_pc = :nuevo WHERE id_pc = :origen");
                    $stmtUpd->execute([':nuevo' => $nuevo_equipo_id, ':origen' => $id_origen]);
                } elseif ($monitores_accion === 'baja') {
                    $stmtDel = $pdo->prepare("DELETE FROM pc_monitores WHERE id_pc = :origen");
                    $stmtDel->execute([':origen' => $id_origen]);
                    $stmtBaja = $pdo->prepare("UPDATE equipos SET estado = 'Baja', fecha_baja = COALESCE(fecha_baja, NOW()) WHERE id IN ($placeholders)");
                    $stmtBaja->execute($idsMon);
                } elseif ($monitores_accion === 'almacen') {
                    $stmtDel = $pdo->prepare("DELETE FROM pc_monitores WHERE id_pc = :origen");
                    $stmtDel->execute([':origen' => $id_origen]);
                    $stmtAlm = $pdo->prepare("UPDATE equipos SET estado = 'Almacén' WHERE id IN ($placeholders)");
                    $stmtAlm->execute($idsMon);
                }
            }

            // 3) Asignar monitor libre opcional al equipo nuevo
            if ($monitor_libre_id > 0) {
                $stmtInsMon = $pdo->prepare("INSERT INTO pc_monitores (id_pc, id_monitor) VALUES (:pc, :mon)");
                $stmtInsMon->execute([
                    ':pc'  => $nuevo_equipo_id,
                    ':mon' => $monitor_libre_id,
                ]);
            }

            // 4) Mantener ubicación/departamento/sección en el nuevo equipo (hereda del origen)
            $stmtUbic = $pdo->prepare("
                UPDATE equipos
                SET ubicacion = :ubicacion,
                    departamento = :departamento,
                    seccion_id = :seccion_id,
                    usuario_asignado = :usuario,
                    estado = 'Activo',
                    fecha_baja = NULL
                WHERE id = :id
            ");
            $stmtUbic->execute([
                ':ubicacion'   => $equipo_origen['ubicacion'],
                ':departamento'=> $equipo_origen['departamento'],
                ':seccion_id'  => $equipo_origen['seccion_id'],
                ':usuario'     => $equipo_origen['usuario_asignado'],
                ':id'          => $nuevo_equipo_id,
            ]);

            // 5) Transferir licencias al equipo nuevo si se ha seleccionado
            if ($trasladar_licencias && !empty(trim($equipo_origen['licencias'] ?? ''))) {
                $stmtLicNew = $pdo->prepare("UPDATE equipos SET licencias = :licencias WHERE id = :id");
                $stmtLicNew->execute([
                    ':licencias' => $equipo_origen['licencias'],
                    ':id'        => $nuevo_equipo_id,
                ]);

                $stmtLicOld = $pdo->prepare("UPDATE equipos SET licencias = NULL WHERE id = :id");
                $stmtLicOld->execute([':id' => $id_origen]);
            }

            // 6) Marcar estado final del equipo renovado
            if (strcasecmp((string)$estado_viejo, 'Baja') === 0) {
                $stmtEstadoViejo = $pdo->prepare("
                    UPDATE equipos
                    SET estado = :estado,
                        fecha_baja = COALESCE(fecha_baja, NOW())
                    WHERE id = :id
                ");
                $stmtEstadoViejo->execute([
                    ':estado' => $estado_viejo,
                    ':id'     => $id_origen,
                ]);
            } else {
                $stmtEstadoViejo = $pdo->prepare("UPDATE equipos SET estado = :estado WHERE id = :id");
                $stmtEstadoViejo->execute([
                    ':estado' => $estado_viejo,
                    ':id'     => $id_origen,
                ]);
            }

            // 7) Guardar registro de renovación para recibo y firma
            $firmaToken = bin2hex(random_bytes(32));
            $stmtRen = $pdo->prepare("
                INSERT INTO renovaciones
                (equipo_old_id, equipo_new_id, ip_move, licencias_move, sim_movida, mon_accion, mon_nuevo_id, estado_old, firma_token)
                VALUES (:old, :new, :ip, :lic, :sim, :mon, :mon_new, :estado_old, :token)
            ");
            $stmtRen->execute([
                ':old'        => $id_origen,
                ':new'        => $nuevo_equipo_id,
                ':ip'         => $mantener_ip ? 1 : 0,
                ':lic'        => $trasladar_licencias ? 1 : 0,
                ':sim'        => $sim_trasladada !== null ? 1 : 0,
                ':mon'        => $monitores_accion,
                ':mon_new'    => $monitor_libre_id ?: null,
                ':estado_old' => $estado_viejo,
                ':token'      => $firmaToken,
            ]);
            $renovacionId = (int)$pdo->lastInsertId();
            generarReciboRenovacionPdf($pdo, $renovacionId, false);

            logActividad($pdo, 'RENOVAR_EQUIPO', "Renovación: viejo ID={$id_origen}, nuevo ID={$nuevo_equipo_id}; SIM trasladada=" . ($sim_trasladada ?? 'no'));
            $pdo->commit();

            header('Location: recibo_renovacion.php?id=' . $renovacionId);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errores[] = "No se pudo completar la renovación: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h2>Renovar equipo <?= htmlspecialchars($equipo_origen['etiqueta'] ?? $equipo_origen['id']) ?></h2>
    <p class="text-muted">El equipo sustituto heredará el usuario, la ubicación, el departamento y la sección del original, quedando en estado Activo. El traslado de SIM es opcional.</p>

    <section class="asset-summary mb-4" aria-labelledby="datos-origen">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h3 class="h5 mb-0" id="datos-origen">Datos del equipo original</h3>
            <a href="equipo_ver.php?id=<?= $id_origen ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Abrir ficha completa</a>
        </div>
        <dl>
            <?php foreach ([
                'Ubicación' => 'ubicacion',
                'Departamento' => 'departamento',
                'Sección' => 'seccion_nombre',
                'Usuario asignado' => 'usuario_asignado',
                'Licencias' => 'licencias',
            ] as $etiqueta => $campo): ?>
                <div>
                    <dt><?= htmlspecialchars($etiqueta) ?></dt>
                    <dd><?= htmlspecialchars(trim($equipo_origen[$campo] ?? '') ?: '—') ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <h4 class="h6 mt-3">Direcciones IP</h4>
        <?php if ($ips_origen): ?>
            <ul class="mb-0">
                <?php foreach ($ips_origen as $ip): ?>
                    <li>
                        <strong><?= htmlspecialchars($ip['ip']) ?></strong>
                        · <?= $ip['es_principal'] ? 'Principal' : 'Secundaria' ?>
                        <?php if (!empty($ip['red_nombre'])): ?> · <?= htmlspecialchars($ip['red_nombre']) ?><?php endif; ?>
                        <?php if (!empty($ip['mac'])): ?> · MAC <?= htmlspecialchars($ip['mac']) ?><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-muted mb-0">No hay IP asignadas.</p>
        <?php endif; ?>

        <h4 class="h6 mt-3">Material asociado</h4>
        <?php if ($materiales_origen): ?>
            <p class="form-text mt-0">Las salidas de almacén se conservan en el historial del equipo original.</p>
            <ul class="mb-0">
                <?php foreach ($materiales_origen as $material): ?>
                    <li>
                        <a href="material_ver.php?id=<?= (int)$material['id'] ?>" target="_blank" rel="noopener">
                            <?= htmlspecialchars(trim(($material['referencia'] ?? '') . ' ' . ($material['descripcion'] ?? ''))) ?>
                        </a>
                        · <?= htmlspecialchars(trim($material['cantidad'] . ' ' . ($material['unidad'] ?? ''))) ?>
                        · <?= htmlspecialchars(date('d/m/Y', strtotime($material['fecha']))) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-muted mb-0">No hay salidas de material asociadas.</p>
        <?php endif; ?>
    </section>

    <?php if ($errores): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errores as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" class="row g-3">
        <input type="hidden" name="id_origen" value="<?= (int)$id_origen ?>">

        <div class="col-md-6">
            <label class="form-label"><strong>Equipo que lo sustituye</strong></label>
            <input type="text" id="filtro_equipo" class="form-control mb-2" placeholder="Buscar por etiqueta, número de serie o modelo">
            <select name="nuevo_equipo_id" id="nuevo_equipo_id" class="form-select" required>
                <option value="">-- Selecciona etiqueta o Nº de serie --</option>
                <?php foreach ($candidatos as $c): ?>
                    <?php
                        $texto = trim(
                            ($c['etiqueta'] ? '['.$c['etiqueta'].'] ' : '[Sin etiqueta] ') .
                            ($c['marca'] ?? '') . ' ' .
                            ($c['modelo'] ?? '') .
                            ($c['numero_serie'] ? ' SN:'.$c['numero_serie'] : '')
                        );
                        $claseOpt = $c['etiqueta'] ? 'etiqueta-ok' : 'etiqueta-missing';
                        $busqueda = strtolower(
                            ($c['etiqueta'] ?? '') . ' ' .
                            ($c['numero_serie'] ?? '') . ' ' .
                            ($c['marca'] ?? '') . ' ' .
                            ($c['modelo'] ?? '')
                        );
                    ?>
                    <option
                        value="<?= (int)$c['id'] ?>"
                        data-etiqueta="<?= htmlspecialchars($c['etiqueta'] ?? '') ?>"
                        data-sn="<?= htmlspecialchars($c['numero_serie'] ?? '') ?>"
                        data-marca="<?= htmlspecialchars($c['marca'] ?? '') ?>"
                        data-modelo="<?= htmlspecialchars($c['modelo'] ?? '') ?>"
                        data-tipo="<?= htmlspecialchars($c['tipo'] ?? '') ?>"
                        data-estado="<?= htmlspecialchars($c['estado'] ?? 'N/A') ?>"
                        data-ip="<?= htmlspecialchars($c['ip_principal'] ?? '') ?>"
                        data-search="<?= htmlspecialchars($busqueda) ?>"
                        class="<?= $claseOpt ?>"
                        <?= (isset($nuevo_equipo_id) && $nuevo_equipo_id == $c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($texto) ?> (<?= htmlspecialchars($c['tipo']) ?> - <?= htmlspecialchars($c['estado'] ?? 'N/A') ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">Busca por etiqueta o número de serie y revisa el resumen.</small>

            <div class="card mt-2" id="resumen-nuevo" style="display:none;">
                <div class="card-body p-2">
                    <div><strong>Etiqueta:</strong> <span id="r-etiqueta" class="etiqueta-missing">(sin etiqueta)</span></div>
                    <div><strong>Tipo / Estado:</strong> <span id="r-tipo">-</span> · <span id="r-estado">-</span></div>
                    <div><strong>Marca / Modelo:</strong> <span id="r-marca">-</span> <span id="r-modelo">-</span></div>
                    <div><strong>Serie:</strong> <span id="r-sn">-</span></div>
                    <div><strong>IP principal:</strong> <span id="r-ip">-</span></div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <label class="form-label"><strong>IP principal</strong></label>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="mantener_ip" id="ip_si" value="si" <?= $mantener_ip ? 'checked' : '' ?> <?= !empty($ip_origen) ? '' : 'disabled' ?>>
                <label class="form-check-label" for="ip_si">Trasladar la IP principal al equipo sustituto</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="mantener_ip" id="ip_no" value="no" <?= $mantener_ip ? '' : 'checked' ?>>
                <label class="form-check-label" for="ip_no">Conservar las IP de ambos equipos</label>
            </div>
            <?php if ($ip_origen): ?>
                <div class="form-text">Se traslada la IP con su red. La MAC del equipo sustituto se puede indicar en su ficha.</div>
                <div class="form-text text-danger" id="aviso-conflicto-ip" role="status" hidden>
                    El sustituto ya tiene IP principal. Selecciona «Conservar las IP de ambos equipos» o elige otro sustituto.
                </div>
            <?php else: ?>
                <div class="form-text">El equipo original no tiene IP principal.</div>
            <?php endif; ?>
        </div>

        <div class="col-md-6">
            <label class="form-label" for="trasladar_sim"><strong>SIM asociada</strong></label>
            <?php if ($sim_origen): ?>
                <p>N.º <?= htmlspecialchars($sim_origen['numero']) ?> · <?= htmlspecialchars($sim_origen['operador']) ?></p>
                <input type="hidden" name="sim_origen_id" value="<?= (int)($_POST['sim_origen_id'] ?? $sim_origen['id']) ?>">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="trasladar_sim" name="trasladar_sim" value="si" <?= $trasladar_sim ? 'checked' : '' ?>>
                    <label class="form-check-label" for="trasladar_sim">Traspasar la SIM al equipo sustituto</label>
                </div>
                <p class="form-text">El sustituto debe estar libre de SIM. Si no marcas esta opción, se conserva la asignación actual.</p>
            <?php else: ?>
                <p class="form-text"><?= $sims_origen ? 'Hay varias SIM activas. Revisa las asignaciones en la ficha antes de trasladarlas.' : 'El equipo original no tiene SIM asignada. Puedes renovar sin trasladar ninguna.' ?></p>
            <?php endif; ?>
        </div>

        <div class="col-md-6">
            <label class="form-label"><strong>Licencias</strong></label>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="trasladar_licencias" id="lic_si" value="si" <?= $trasladar_licencias ? 'checked' : '' ?>>
                <label class="form-check-label" for="lic_si">Transferir licencias al equipo nuevo (y limpiar en el original)</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="trasladar_licencias" id="lic_no" value="no" <?= $trasladar_licencias ? '' : 'checked' ?>>
                <label class="form-check-label" for="lic_no">No transferir licencias</label>
            </div>
        </div>

        <?php if ($equipoOrigenConMonitores): ?>
        <div class="row g-3 mx-0">
            <div class="col-md-6">
                <label class="form-label"><strong>Monitores actuales (<?= count($monitores_origen) ?>)</strong></label>
                <?php if ($monitores_origen): ?>
                    <ul class="mb-2">
                        <?php foreach ($monitores_origen as $m): ?>
                            <li><?= htmlspecialchars(($m['marca'] ?? '').' '.($m['modelo'] ?? '').($m['numero_serie'] ? ' SN:'.$m['numero_serie'] : '')) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted">No hay monitores asociados.</p>
                <?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="monitores_accion" id="mon_trasladar" value="trasladar" <?= $monitores_accion === 'trasladar' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="mon_trasladar">Pasar monitores al nuevo equipo</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="monitores_accion" id="mon_almacen" value="almacen" <?= $monitores_accion === 'almacen' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="mon_almacen">Mandar monitores a Almacén</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="monitores_accion" id="mon_baja" value="baja" <?= $monitores_accion === 'baja' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="mon_baja">Dar de baja los monitores</label>
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label"><strong>Vincular monitor libre al nuevo</strong> (opcional)</label>
                <select name="monitor_libre_id" class="form-select">
                    <option value="0">-- Sin monitor adicional --</option>
                    <?php foreach ($monitores_libres as $m): ?>
                        <option value="<?= (int)$m['id'] ?>" <?= ($monitor_libre_id ?? 0) == $m['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars(($m['marca'] ?? '').' '.($m['modelo'] ?? '').($m['numero_serie'] ? ' SN:'.$m['numero_serie'] : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Solo se muestran monitores libres (sin asignación).</small>
            </div>
        </div>
        <?php endif; ?>

        <div class="col-md-4">
            <label class="form-label"><strong>Estado del equipo renovado</strong></label>
            <select name="estado_viejo" class="form-select">
                <option value="Almacén" <?= ($estado_viejo ?? '') === 'Almacén' ? 'selected' : '' ?>>Almacén</option>
                <option value="Baja" <?= ($estado_viejo ?? '') === 'Baja' ? 'selected' : '' ?>>Baja</option>
            </select>
        </div>

        <div class="col-12 mt-3">
            <a href="equipo_ver.php?id=<?= (int)$id_origen ?>" class="btn btn-secondary">Cancelar</a>
            <button type="submit" class="btn btn-success">Confirmar renovación</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const filtro = document.getElementById('filtro_equipo');
    const select = document.getElementById('nuevo_equipo_id');
    const resumen = document.getElementById('resumen-nuevo');
    const trasladarIp = document.getElementById('ip_si');
    const avisoIp = document.getElementById('aviso-conflicto-ip');
    const campos = {
        etiqueta: document.getElementById('r-etiqueta'),
        tipo: document.getElementById('r-tipo'),
        estado: document.getElementById('r-estado'),
        marca: document.getElementById('r-marca'),
        modelo: document.getElementById('r-modelo'),
        sn: document.getElementById('r-sn'),
        ip: document.getElementById('r-ip'),
    };

    function mostrarResumen() {
        const opt = select.options[select.selectedIndex];
        if (avisoIp) {
            avisoIp.hidden = !(opt && opt.dataset.ip && trasladarIp.checked);
        }
        if (!opt || !opt.value) {
            resumen.style.display = 'none';
            return;
        }
        campos.etiqueta.textContent = opt.dataset.etiqueta || '(sin etiqueta)';
        campos.etiqueta.classList.toggle('etiqueta-ok', !!opt.dataset.etiqueta);
        campos.etiqueta.classList.toggle('etiqueta-missing', !opt.dataset.etiqueta);
        campos.tipo.textContent     = opt.dataset.tipo || '-';
        campos.estado.textContent   = opt.dataset.estado || '-';
        campos.marca.textContent    = opt.dataset.marca || '';
        campos.modelo.textContent   = opt.dataset.modelo || '';
        campos.sn.textContent       = opt.dataset.sn || '-';
        campos.ip.textContent       = opt.dataset.ip || 'Sin IP principal';
        resumen.style.display = 'block';
    }

    function filtrarOpciones() {
        const term = (filtro.value || '').toLowerCase().trim();
        let primeraVisible = null;
        Array.from(select.options).forEach(opt => {
            if (!opt.value) return;
            const texto = opt.dataset.search || opt.textContent.toLowerCase();
            const visible = term === '' || texto.includes(term);
            opt.hidden = !visible;
            if (visible && !primeraVisible) {
                primeraVisible = opt;
            }
        });
    }

    if (filtro && select) {
        filtro.addEventListener('input', filtrarOpciones);
        select.addEventListener('change', mostrarResumen);
        document.querySelectorAll('input[name="mantener_ip"]').forEach(opcion => {
            opcion.addEventListener('change', mostrarResumen);
        });
        filtrarOpciones();
        mostrarResumen();
    }
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>

