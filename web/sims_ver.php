<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/ubicaciones_activos_ui.php';
require_once __DIR__ . '/includes/sims_schema.php';
require_once __DIR__ . '/includes/asset_files.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureSimsSchema($pdo);
ensureAssetFilesSchema($pdo);

// Obtener ID de la SIM
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("ID no válido.");
}

// Buscar la SIM en la base de datos
$stmt = $pdo->prepare("SELECT * FROM sims WHERE id = :id");
$stmt->execute([':id' => $id]);
$sim = $stmt->fetch(PDO::FETCH_ASSOC);
$adjuntosSim = listEntityAttachments($pdo, 'sim', $id);

if (!$sim) {
    die("Tarjeta SIM no encontrada.");
}

// Consultar si está asignada a algún teléfono
$sqlTel = "
    SELECT t.id, t.marca, t.modelo, t.imei, t.usuario_asignado, t.ubicacion, t.departamento, t.seccion
    FROM telefono_sim ts
    JOIN telefonos t ON t.id = ts.telefono_id
    WHERE ts.sim_id = :id
      AND ts.fecha_liberacion IS NULL
    LIMIT 1
";
$stmtTel = $pdo->prepare($sqlTel);
$stmtTel->execute([':id' => $id]);
$telefonoActual = $stmtTel->fetch(PDO::FETCH_ASSOC);

// Consultar si está asignada a un equipo PTI
$sqlEquipo = "
    SELECT e.id, e.marca, e.modelo, e.numero_serie, e.etiqueta, e.hostname, e.usuario_asignado, e.ubicacion, e.departamento, s.nombre AS seccion
    FROM equipo_sim es
    JOIN equipos e ON e.id = es.equipo_id
    LEFT JOIN secciones s ON s.id = e.seccion_id
    WHERE es.sim_id = :id
      AND es.fecha_liberacion IS NULL
    ORDER BY es.fecha_asignacion DESC
    LIMIT 1
";
$stmtEq = $pdo->prepare($sqlEquipo);
$stmtEq->execute([':id' => $id]);
$equipoActual = $stmtEq->fetch(PDO::FETCH_ASSOC);

$dispositivoActual = $telefonoActual ?: $equipoActual;
$ubicacionSim = trim((string)($dispositivoActual['ubicacion'] ?? ''));
$ubicacionSap = buscarUbicacionSap($pdo, $ubicacionSim);
$nombreDepartamento = $dispositivoActual['departamento'] ?? null;
$nombreSeccion = $dispositivoActual['seccion'] ?? null;
[$departamentoSap, $seccionSap] = $dispositivoActual ? unidadesSapParaFicha(
    $pdo,
    $dispositivoActual['ubicacion'] ?? null,
    $nombreDepartamento,
    $nombreSeccion
) : [null, null];
$ubicacionSap=uaSapFicha($pdo,'sim',(int)$id);
$departamentoSap=$seccionSap=null;


require_once 'includes/header.php';
require_once __DIR__.'/includes/asset_presentacion.php';
iniciarPresentacionActivo('sim','view',$errores ?? []);
?>

<div class="container mt-4">

    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-4">
        <h2>Tarjeta SIM - <?= htmlspecialchars(($sim['etiqueta'] ? '['.$sim['etiqueta'].'] ' : '') . $sim['numero']) ?></h2>

        <div>
            <a href="sims_editar.php?id=<?= (int)$id ?>" class="btn btn-primary">
                <i class="bi bi-pencil" aria-hidden="true"></i> Editar SIM
            </a>
            <a href="sims_historial.php?id=<?= (int)$id ?>" class="btn btn-secondary">Historial</a>

            <?php if ($telefonoActual): ?>
                <a href="telefonos_ver.php?id=<?= (int)$telefonoActual['id'] ?>" class="btn btn-info">
                    Ver teléfono asignado
                </a>
                <a
                    href="sim_liberar.php?sim_id=<?= (int)$id ?>&return=<?= urlencode('sims_ver.php?id=' . (int)$id) ?>"
                    class="btn btn-outline-danger"
                    data-confirm-message="Se liberara esta SIM del telefono actual. Continuar?"
                >
                    Liberar SIM
                </a>
            <?php elseif ($equipoActual): ?>
                <a href="equipo_ver.php?id=<?= (int)$equipoActual['id'] ?>" class="btn btn-info">
                    Ver equipo asignado
                </a>
            <?php endif; ?>

            <a href="sims.php" class="btn btn-secondary">Volver</a>
        </div>
    </div>

    <section class="asset-summary" aria-label="Resumen de la SIM">
        <dl>
            <div><dt>TIP asignada</dt><dd><?= htmlspecialchars(trim((string)($dispositivoActual['usuario_asignado']??'')) ?: 'Sin asignar') ?></dd></div>
            <?php resumenUbicacionesActivo($pdo,'sim',(int)$id); ?>
            <div><dt>Estado</dt><dd><?= htmlspecialchars($sim['estado']) ?></dd></div>
            <div><dt>Operador</dt><dd><?= htmlspecialchars($sim['operador']) ?></dd></div>
            <div><dt>Asignación actual</dt><dd>
                <?php if ($telefonoActual): ?>
                    <a href="telefonos_ver.php?id=<?= (int)$telefonoActual['id'] ?>">Teléfono asignado</a>
                <?php elseif ($equipoActual): ?>
                    <a href="equipo_ver.php?id=<?= (int)$equipoActual['id'] ?>">Equipo asignado</a>
                <?php else: ?>
                    Sin asignar
                <?php endif; ?>
            </dd></div>
        </dl>
    </section>

    <?php uaFicha($pdo,'sim',(int)$id); ?>
<table class="table table-bordered">
        <tr><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Número ALFIL (SAP 7.70)</th> <td><?= htmlspecialchars($sim['numero_alfil'] ?? 'Sin asignar') ?></td></tr>
        <tr><th>Etiqueta</th> <td><span class="etiqueta-ok"><?= htmlspecialchars($sim['etiqueta'] ?? '') ?></span></td></tr>
        <tr><th>Número</th> <td><span class="sim-numero-destacado"><?= htmlspecialchars($sim['numero']) ?></span></td></tr>
        <tr><th>Número corto</th><td><span class="sim-numero-corto"><?= htmlspecialchars($sim['numero_corto'] ?: '-') ?></span></td></tr>
        <tr><th>ICCID</th> <td><?= htmlspecialchars($sim['iccid']) ?></td></tr>
        <tr><th>Operador</th> <td><?= htmlspecialchars($sim['operador']) ?></td></tr>
        <!-- <tr><th>Tarifa</th> <td><?= htmlspecialchars($sim['tarifa']) ?></td></tr> -->
        <tr><th>PIN</th> <td><?= secretoActivo('PIN',$sim['pin'] ?? null) ?></td></tr>
        <tr><th>PUK</th> <td><?= secretoActivo('PUK',$sim['puk'] ?? null) ?></td></tr>
        <tr><th>Estado</th> <td><?= htmlspecialchars($sim['estado']) ?></td></tr>
        <?php require __DIR__ . '/includes/seccion_sap_ficha.php'; ?>
        <tr><th>Organización local del dispositivo asociado</th><td><?= htmlspecialchars($ubicacionSim !== '' ? $ubicacionSim : '—') ?></td></tr>
        <tr>
            <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación técnica de SAP</th>
            <td><?= htmlspecialchars($ubicacionSap['codigo'] ?? '—') ?> <?= htmlspecialchars($ubicacionSap['denominacion'] ?? '') ?></td>
        </tr>
        <?php if (!empty($ubicacionSap['codigo_superior'])): ?>
            <tr>
                <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación superior de SAP</th>
                <td><?= htmlspecialchars($ubicacionSap['codigo_superior']) ?> <?= htmlspecialchars($ubicacionSap['superior'] ?? '') ?></td>
            </tr>
        <?php endif; ?>
        <tr><th>Fecha alta</th> <td><?= htmlspecialchars($sim['fecha_alta']) ?></td></tr>
        <tr><th>Fecha baja</th> <td><?= htmlspecialchars($sim['fecha_baja'] ?: '-') ?></td></tr>

        <tr>
            <th>Observaciones</th>
            <td><?= nl2br(htmlspecialchars($sim['observaciones'] ?: '-')) ?></td>
        </tr>
    </table>

    <?php if ($telefonoActual): ?>
        <div class="alert alert-success mt-3">
            <b>SIM actualmente asignada a:</b><br>
            <a href="telefonos_ver.php?id=<?= (int)$telefonoActual['id'] ?>">
                <?= htmlspecialchars($telefonoActual['marca'] . ' ' . $telefonoActual['modelo']) ?>
                (IMEI: <?= htmlspecialchars($telefonoActual['imei']) ?>)
            </a>
            <?php $usuarioTel = trim((string)($telefonoActual['usuario_asignado'] ?? '')); ?>
            <?php if ($usuarioTel !== ''): ?>
                <div class="mt-2">
                    Usuario: <strong><?= htmlspecialchars($usuarioTel) ?></strong>
                    <a class="btn btn-sm btn-outline-primary ms-2" href="usuario_asociado.php?tip=<?= urlencode($usuarioTel) ?>">
                        Ver todo por TIP
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($equipoActual): ?>
        <div class="alert alert-success mt-3">
            <b>SIM actualmente asignada a equipo (PTI):</b><br>
            <a href="equipo_ver.php?id=<?= (int)$equipoActual['id'] ?>">
                <?= htmlspecialchars(($equipoActual['etiqueta'] ? '['.$equipoActual['etiqueta'].'] ' : '') . ($equipoActual['marca'] ?? '') . ' ' . ($equipoActual['modelo'] ?? '')) ?>
                <?php if (!empty($equipoActual['hostname'])): ?>
                    (Servicio: <?= htmlspecialchars($equipoActual['hostname']) ?>)
                <?php endif; ?>
                <?php if (!empty($equipoActual['numero_serie'])): ?>
                    (SN: <?= htmlspecialchars($equipoActual['numero_serie']) ?>)
                <?php endif; ?>
            </a>
            <?php $usuarioEq = trim((string)($equipoActual['usuario_asignado'] ?? '')); ?>
            <?php if ($usuarioEq !== ''): ?>
                <div class="mt-2">
                    Usuario: <strong><?= htmlspecialchars($usuarioEq) ?></strong>
                    <a class="btn btn-sm btn-outline-primary ms-2" href="usuario_asociado.php?tip=<?= urlencode($usuarioEq) ?>">
                        Ver todo por TIP
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-warning mt-3">
            Esta SIM no está asignada actualmente a ningún teléfono o equipo.
        </div>
    <?php endif; ?>

    <?php if (!empty($adjuntosSim)): ?>
        <div class="card mt-3">
            <div class="card-header"><strong>Adjuntos</strong></div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    <?php foreach ($adjuntosSim as $adjunto): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                            <a href="<?= htmlspecialchars($adjunto['file_path']) ?>" target="_blank" rel="noopener">
                                <?= htmlspecialchars($adjunto['original_name']) ?>
                            </a> <span class="d-inline-flex gap-1 ms-2"><a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($adjunto['file_path']) ?>" target="_blank" rel="noopener">Ver</a><a class="btn btn-sm btn-outline-primary" href="adjunto_descargar.php?id=<?= (int)$adjunto['id'] ?>">Descargar</a></span>
                            <span class="text-muted small"><?= htmlspecialchars(formatAttachmentSize((int)($adjunto['file_size'] ?? 0))) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php cerrarPresentacionActivo();
require_once 'includes/footer.php'; ?>
