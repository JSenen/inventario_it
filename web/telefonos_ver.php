<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/ubicaciones_activos_ui.php';
require_once __DIR__ . '/includes/equipos_schema.php';

ensureTelefonosSchema($pdo);
require_once __DIR__ . '/includes/asset_files.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureAssetFilesSchema($pdo);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("ID de teléfono no válido.");
}

// Teléfono
$stmtTel = $pdo->prepare("SELECT * FROM telefonos WHERE id = :id");
$stmtTel->execute([':id' => $id]);
$tel = $stmtTel->fetch(PDO::FETCH_ASSOC);
$adjuntosTelefono = listEntityAttachments($pdo, 'telefono', $id);

if (!$tel) {
    die("Teléfono no encontrado.");
}

$ubicacionSap = buscarUbicacionSap($pdo, $tel['ubicacion'] ?? null);
$nombreDepartamento = $tel['departamento'] ?? '';
$nombreSeccion = $tel['seccion'] ?? '';
[$departamentoSap, $seccionSap] = unidadesSapParaFicha(
    $pdo,
    $tel['ubicacion'] ?? null,
    $nombreDepartamento,
    $nombreSeccion
);
$ubicacionSap=uaSapFicha($pdo,'telefono',(int)$id);
$departamentoSap=$seccionSap=null;


$estadoTelefono = (string)($tel['estado'] ?? '');
$estadoKey = strtr(trim($estadoTelefono), [
    'Á' => 'A',
    'É' => 'E',
    'Í' => 'I',
    'Ó' => 'O',
    'Ú' => 'U',
    'á' => 'a',
    'é' => 'e',
    'í' => 'i',
    'ó' => 'o',
    'ú' => 'u',
]);
$estadoKey = strtolower($estadoKey);
$estadoClase = match ($estadoKey) {
    'activo'   => 'estado-activo',
    'averiado' => 'estado-averiado',
    'baja'     => 'estado-baja',
    'baja definitiva' => 'estado-baja-definitiva',
    'almacen'  => 'estado-almacen',
    'prestado' => 'estado-prestado',
    default    => '',
};

// SIM actual (si la hay)
$sqlSimActual = "
    SELECT ts.id AS rel_id, s.*
    FROM telefono_sim ts
    JOIN sims s ON ts.sim_id = s.id
    WHERE ts.telefono_id = :id
      AND ts.fecha_liberacion IS NULL
    ORDER BY ts.fecha_asignacion DESC
    LIMIT 1
";
$stmtSim = $pdo->prepare($sqlSimActual);
$stmtSim->execute([':id' => $id]);
$simActual = $stmtSim->fetch(PDO::FETCH_ASSOC);

$telefonosRelacionados = [];
try {
    foreach ([
        'Sustituye a' => ['tel_new_id', 'tel_old_id'],
        'Teléfono de reemplazo' => ['tel_old_id', 'tel_new_id'],
    ] as $titulo => [$campoActual, $campoRelacionado]) {
        $stmtRenovacion = $pdo->prepare("
            SELECT r.$campoRelacionado AS telefono_id, t.id, t.etiqueta, t.marca, t.modelo
            FROM renovaciones_telefonos r
            LEFT JOIN telefonos t ON t.id = r.$campoRelacionado
            WHERE r.$campoActual = :id
            ORDER BY r.fecha DESC, r.id DESC
            LIMIT 1
        ");
        $stmtRenovacion->execute([':id' => $id]);
        if ($relacion = $stmtRenovacion->fetch(PDO::FETCH_ASSOC)) {
            $telefonosRelacionados[$titulo] = $relacion;
        }
    }
} catch (PDOException $e) {
    // Las instalaciones antiguas crean esta tabla al registrar la primera renovación.
    if ($e->getCode() !== '42S02') {
        throw $e;
    }
}

require_once 'includes/header.php';
require_once __DIR__.'/includes/asset_presentacion.php';
iniciarPresentacionActivo('telefono','view',$errores ?? []);
?>

<div class="container mt-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <h2>
            Teléfono móvil -
            <!-- <?php if (!empty($tel['etiqueta'])): ?>
                <span class="etiqueta-ok etiqueta-inline">[<?= htmlspecialchars($tel['etiqueta']) ?>]</span>
            <?php endif; ?> -->
            <?= htmlspecialchars($tel['marca'] . ' ' . $tel['modelo']) ?>
        </h2>
        <div>
            <a href="telefonos_editar.php?id=<?= (int)$id ?>" class="btn btn-primary">
                <i class="bi bi-pencil" aria-hidden="true"></i> Editar teléfono
            </a>
            <a href="telefono_historial.php?id=<?= (int)$id ?>" class="btn btn-info">Historial SIM</a>
           
           <a href="telefono_parte.php?id=<?= (int)$id ?>" 
   class="btn btn-secondary" target="_blank">
   Parte de entrega
</a>
            <a href="telefono_renovar.php?id=<?= (int)$id ?>" class="btn btn-outline-primary">Renovar</a>
            <a href="telefonos.php" class="btn btn-secondary">Volver al listado</a>
        </div>
    </div>

    <section class="asset-summary" aria-label="Resumen del teléfono">
        <dl>
            <?php resumenUbicacionesActivo($pdo,'telefono',(int)$id); ?>
            <div><dt>Etiqueta</dt><dd><?= htmlspecialchars($tel['etiqueta'] ?: ('TEL-' . $id)) ?></dd></div>
            <div><dt>Estado</dt><dd class="<?= $estadoClase ?>"><?= htmlspecialchars($estadoTelefono ?: 'Sin estado') ?></dd></div>
            <div><dt>Usuario asignado</dt><dd><?= htmlspecialchars(trim((string)($tel['usuario_asignado'] ?? '')) ?: 'Sin asignar') ?></dd></div>
            <?php foreach ($telefonosRelacionados as $titulo => $relacion): ?>
                <div>
                    <dt><?= htmlspecialchars($titulo) ?></dt>
                    <dd>
                        <?php if ($relacion['id'] !== null): ?>
                            <a href="telefonos_ver.php?id=<?= (int)$relacion['id'] ?>"><?= htmlspecialchars($relacion['etiqueta'] ?: ('TEL-' . $relacion['id'])) ?></a>
                            <?= htmlspecialchars(trim(($relacion['marca'] ?? '') . ' ' . ($relacion['modelo'] ?? ''))) ?>
                        <?php else: ?>
                            TEL-<?= (int)$relacion['telefono_id'] ?> (ficha no disponible)
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <div class="row">
        <!-- Datos principales -->
        <div class="col-md-8">
            <?php uaFicha($pdo,'telefono',(int)$id); ?>
<table class="table table-bordered">
                <tr><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Número ALFIL (SAP 7.70)</th> <td><?= htmlspecialchars($tel['numero_alfil'] ?? 'Sin asignar') ?></td></tr>
                <tr><th>Etiqueta</th>        <td><span class="<?= !empty($tel['etiqueta']) ? 'etiqueta-ok' : 'etiqueta-missing' ?>"><?= htmlspecialchars(!empty($tel['etiqueta']) ? $tel['etiqueta'] : '(sin etiqueta)') ?></span></td></tr>
                <tr><th>Marca</th>           <td><?= htmlspecialchars($tel['marca'] ?? '') ?></td></tr>
                <tr><th>Modelo</th>          <td><?= htmlspecialchars($tel['modelo'] ?? '') ?></td></tr>
                <tr><th>IMEI</th>            <td><?= htmlspecialchars($tel['imei'] ?? '') ?></td></tr>
                <tr><th>Número de serie</th> <td><?= htmlspecialchars($tel['numero_serie'] ?? '') ?></td></tr>
                <tr>
                    <th>Usuario asignado</th>
                    <td>
                        <?php $usuarioAsignado = trim((string)($tel['usuario_asignado'] ?? '')); ?>
                        <span class="dato-contacto-destacado<?= $usuarioAsignado === '' ? ' dato-contacto-destacado-vacio' : '' ?>">
                            <?= htmlspecialchars($usuarioAsignado !== '' ? $usuarioAsignado : '-') ?>
                        </span>
                        <?php if ($usuarioAsignado !== ''): ?>
                            <a class="btn btn-sm btn-outline-primary ms-2" href="usuario_asociado.php?tip=<?= urlencode($usuarioAsignado) ?>">
                                Ver todo por TIP
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php require __DIR__ . '/includes/seccion_sap_ficha.php'; ?>
                <tr><th>Organización local · ubicación heredada</th>       <td><?= htmlspecialchars($tel['ubicacion'] ?? '') ?></td></tr>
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
                <tr><th>Estado</th>          <td class="<?= $estadoClase ?>"><?= htmlspecialchars($estadoTelefono) ?></td></tr>
                <tr><th>Fecha alta</th>      <td><?= htmlspecialchars($tel['fecha_alta'] ?? '') ?></td></tr>
                <tr><th>Fecha baja</th>      <td><?= htmlspecialchars($tel['fecha_baja'] ?? '') ?></td></tr>
                <!-- <tr><th>Proveedor</th>       <td><?= htmlspecialchars($tel['proveedor']) ?></td></tr>
                <tr><th>Coste</th>           <td><?= htmlspecialchars($tel['coste']??'') ?> €</td></tr> -->
                <tr>
                    <th>Observaciones</th>
                    <td><?= nl2br(htmlspecialchars($tel['observaciones'])) ?></td>
                </tr>
            </table>
        </div>

        <!-- Bloque SIM actual + imagen -->
        <div class="col-md-4">
            <div class="card mb-3">
                <div class="card-header"><b>SIM actual </b>
                <span class="etiqueta-numero">
                    <?= htmlspecialchars($simActual['etiqueta'] ?? '') ?>
                </span>
            </div>
                <div class="card-body">
                    <?php if ($simActual): ?>
                        <p><b>Número:</b>
                            <a href="sims_ver.php?id=<?= (int)$simActual['id'] ?>" class="etiqueta-numero text-decoration-none">
                                <?= htmlspecialchars($simActual['numero']) ?>
                            </a>
                        </p>
                        <p><b>Operador:</b> <?= htmlspecialchars($simActual['operador']) ?></p>
                        <p><b>ICCID:</b> <?= htmlspecialchars($simActual['iccid']) ?></p>
                        <p><b>Estado SIM:</b> <?= htmlspecialchars($simActual['estado']) ?></p>
                        <a
                            href="sim_liberar.php?telefono_id=<?= (int)$id ?>&return=<?= urlencode('telefonos_ver.php?id=' . (int)$id) ?>"
                            class="btn btn-sm btn-outline-danger mb-2"
                            data-confirm-message="Se quitara la SIM actual de este telefono. Continuar?"
                        >
                            Quitar SIM de este telefono
                        </a>
                    <?php else: ?>
                        <p class="text-muted">Este teléfono no tiene SIM asignada actualmente.</p>
                    <?php endif; ?>
                    <a href="telefono_historial.php?id=<?= (int)$id ?>" class="btn btn-sm btn-outline-primary">
                        Ver historial completo
                    </a>
                </div>
            </div>

            <?php if (!empty($tel['imagen']) && is_file(__DIR__ . '/' . ltrim((string)$tel['imagen'], '/'))): ?>
                <div class="card">
                    <div class="card-header"><b>Imagen</b></div>
                    <div class="card-body text-center">
                        <img src="<?= htmlspecialchars($tel['imagen']) ?>" 
                             alt="Imagen teléfono"
                             class="img-fluid"
                             style="max-height: 250px; object-fit: contain;">
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($adjuntosTelefono)): ?>
                <div class="card mt-3">
                    <div class="card-header"><b>Adjuntos</b></div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <?php foreach ($adjuntosTelefono as $adjunto): ?>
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
    </div>
</div>

<?php cerrarPresentacionActivo();
require_once 'includes/footer.php'; ?>
