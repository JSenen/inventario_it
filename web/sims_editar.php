<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/ubicaciones_activos_ui.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/sims_schema.php';
require_once __DIR__ . '/includes/asset_files.php';

ensureSimsSchema($pdo);
ensureAssetFilesSchema($pdo);

$errores = [];

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('ID de SIM no valido.');
}

$stmt = $pdo->prepare('SELECT * FROM sims WHERE id = :id');
$stmt->execute([':id' => $id]);
$sim = $stmt->fetch(PDO::FETCH_ASSOC);
$adjuntosSim = listEntityAttachments($pdo, 'sim', $id);

if (!$sim) {
    die('Tarjeta SIM no encontrada.');
}

$sqlTel = "
    SELECT t.id, t.marca, t.modelo, t.imei
    FROM telefono_sim ts
    JOIN telefonos t ON t.id = ts.telefono_id
    WHERE ts.sim_id = :id
      AND ts.fecha_liberacion IS NULL
    LIMIT 1
";
$stmtTel = $pdo->prepare($sqlTel);
$stmtTel->execute([':id' => $id]);
$telefonoActual = $stmtTel->fetch(PDO::FETCH_ASSOC);

$form = [
    'etiqueta'      => (string)($sim['etiqueta'] ?? ''),
    'numero_alfil'  => (string)($sim['numero_alfil'] ?? ''),
    'numero'        => (string)($sim['numero'] ?? ''),
    'numero_corto'  => (string)($sim['numero_corto'] ?? ''),
    'iccid'         => (string)($sim['iccid'] ?? ''),
    'operador'      => (string)($sim['operador'] ?? ''),
    'tarifa'        => (string)($sim['tarifa'] ?? ''),
    'pin'           => (string)($sim['pin'] ?? ''),
    'puk'           => (string)($sim['puk'] ?? ''),
    'estado'        => (string)($sim['estado'] ?? 'Disponible'),
    'fecha_alta'    => (string)($sim['fecha_alta'] ?? ''),
    'fecha_baja'    => (string)($sim['fecha_baja'] ?? ''),
    'observaciones' => (string)($sim['observaciones'] ?? ''),
];

try { $ua_estado_inicial=uaEstado($pdo,'sim',(int)$id); } catch (PDOException $e) { $ua_estado_inicial=null; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $etiqueta    = trim($_POST['etiqueta'] ?? '');
    $numeroAlfil = $_POST['numero_alfil'] ?? ($sim['numero_alfil'] ?? '');
    $numeroAlfil = is_string($numeroAlfil) ? trim($numeroAlfil) : null;
    if ($numeroAlfil === null || !preg_match('/\A.{0,100}\z/u', $numeroAlfil)) {
        $errores[] = 'El número ALFIL admite hasta 100 caracteres en una sola línea.';
    }
    $numero      = trim($_POST['numero'] ?? '');
    $numeroCorto = trim($_POST['numero_corto'] ?? '');
    $iccid       = trim($_POST['iccid'] ?? '');
    $operador    = trim($_POST['operador'] ?? '');
    $tarifa      = trim($_POST['tarifa'] ?? '');
    $pin         = trim($_POST['pin'] ?? '');
    $puk         = trim($_POST['puk'] ?? '');
    $estado      = trim($_POST['estado'] ?? 'Disponible');
    $fechaAlta   = trim($_POST['fecha_alta'] ?? '');
    $fechaBaja   = trim($_POST['fecha_baja'] ?? '');
    $obs         = trim($_POST['observaciones'] ?? '');

    if ((strcasecmp($estado, 'Baja') === 0 || strcasecmp($estado, 'Baja definitiva') === 0) && $fechaBaja === '') {
        $fechaBaja = date('Y-m-d');
    }

    $form = [
        'etiqueta'      => $etiqueta,
        'numero_alfil'  => $numeroAlfil ?? '',
        'numero'        => $numero,
        'numero_corto'  => $numeroCorto,
        'iccid'         => $iccid,
        'operador'      => $operador,
        'tarifa'        => $tarifa,
        'pin'           => $pin,
        'puk'           => $puk,
        'estado'        => $estado,
        'fecha_alta'    => $fechaAlta,
        'fecha_baja'    => $fechaBaja,
        'observaciones' => $obs,
    ];

    // if ($numero === '' || $iccid === '' || $operador === '') {
    //     $errores[] = 'Numero, ICCID y Operador son obligatorios.';
    // }

    if (!$errores) {
        try {
            $pdo->beginTransaction();
            $antesAuditoria=filaAuditoria($pdo,'sims',(int)$id,true);
            $stmtUpd = $pdo->prepare("
                UPDATE sims
                   SET etiqueta      = :etiqueta,
                       numero_alfil = :numero_alfil,
                       numero        = :numero,
                       numero_corto  = :numero_corto,
                       iccid         = :iccid,
                       operador      = :operador,
                       tarifa        = :tarifa,
                       pin           = :pin,
                       puk           = :puk,
                       estado        = :estado,
                       fecha_alta    = :fecha_alta,
                       fecha_baja    = :fecha_baja,
                       observaciones = :obs
                 WHERE id = :id
            ");

            $stmtUpd->execute([
                ':etiqueta'     => $etiqueta ?: null,
                ':numero_alfil' => $numeroAlfil === '' ? null : $numeroAlfil,
                ':numero'       => $numero,
                ':numero_corto' => $numeroCorto !== '' ? $numeroCorto : null,
                ':iccid'        => $iccid,
                ':operador'     => $operador,
                ':tarifa'       => $tarifa !== '' ? $tarifa : null,
                ':pin'          => $pin,
                ':puk'          => $puk,
                ':estado'       => $estado,
                ':fecha_alta'   => $fechaAlta !== '' ? $fechaAlta : null,
                ':fecha_baja'   => $fechaBaja !== '' ? $fechaBaja : null,
                ':obs'          => $obs,
                ':id'           => $id,
            ]);

            $adjuntosSubidos = uploadEntityAttachments(
                $pdo,
                'sim',
                $id,
                $_FILES['adjuntos'] ?? [],
                $_SESSION['tip'] ?? null
            );

            auditarFilaActual($pdo,'EDITAR_SIM','sims',(int)$id,$antesAuditoria);
            uaGuardarFormulario($pdo,'sim',(int)$id);
            $pdo->commit();

            $adjuntosABorrar = isset($_POST['borrar_adjuntos']) && is_array($_POST['borrar_adjuntos'])
                ? array_map('intval', $_POST['borrar_adjuntos'])
                : [];
            foreach ($adjuntosABorrar as $adjuntoId) {
                if ($adjuntoId > 0) {
                    deleteEntityAttachment($pdo, 'sim', $id, $adjuntoId);
                }
            }

            header('Location: sims_ver.php?id=' . $id);
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            cleanupUploadedAttachments($adjuntosSubidos ?? []);
            $errores[] = 'Error al actualizar la SIM: ' . $e->getMessage();
        }
    }
}

$operadores = $pdo->query("
    SELECT DISTINCT operador
    FROM sims
    WHERE operador IS NOT NULL AND operador <> ''
    ORDER BY operador ASC
")->fetchAll(PDO::FETCH_COLUMN);

require_once 'includes/header.php';
require_once __DIR__.'/includes/asset_presentacion.php';
iniciarPresentacionActivo('sim','edit',$errores ?? []);
$adjuntosSim = listEntityAttachments($pdo, 'sim', $id);
?>

<div class="container mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="mb-0">Editar SIM #<?= (int)$id ?></h2>
            <div class="text-muted small">Actualiza los datos de la tarjeta SIM y su estado operativo.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="sims_ver.php?id=<?= (int)$id ?>" class="btn btn-outline-primary">
                <i class="bi bi-eye"></i> Ver ficha
            </a>
            <a href="sims.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Volver al listado
            </a>
        </div>
    </div>

    <div class="mb-3">
        <?php if ($telefonoActual): ?>
            <span class="badge text-bg-success">
                Asignada a:
                <a href="telefonos_ver.php?id=<?= (int)$telefonoActual['id'] ?>" class="text-white text-decoration-underline">
                    <?= htmlspecialchars(trim(($telefonoActual['marca'] ?? '') . ' ' . ($telefonoActual['modelo'] ?? ''))) ?>
                </a>
            </span>
        <?php else: ?>
            <span class="badge text-bg-secondary">No asignada actualmente</span>
        <?php endif; ?>
    </div>

    <?php if (!empty($errores)): ?>
        <div class="alert alert-danger mb-3">
            <div class="fw-semibold mb-1">No se ha podido actualizar la SIM:</div>
            <?php foreach ($errores as $e): ?>
                <div>&bull; <?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" autocomplete="off" enctype="multipart/form-data">
        <div class="card mb-3">
            <div class="card-header fw-semibold">Identificacion y estado</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="numero_alfil" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Número ALFIL (SAP 7.70)</label>
                        <input type="text" id="numero_alfil" name="numero_alfil" maxlength="100" class="form-control" value="<?= htmlspecialchars($form['numero_alfil']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Etiqueta</label>
                        <input
                            type="text"
                            name="etiqueta"
                            class="form-control campo-etiqueta"
                            value="<?= htmlspecialchars($form['etiqueta']) ?>"
                            placeholder="Ej: SIM-PTI-001"
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Estado</label>
                        <select name="estado" class="form-select">
                            <?php
                            $estados = ['Disponible', 'Asignada', 'Baja', 'Baja definitiva', 'Averiada', 'Botiquín'];
                            foreach ($estados as $est):
                                $sel = ($form['estado'] === $est) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($est) ?>" <?= $sel ?>><?= htmlspecialchars($est) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Fecha alta</label>
                        <input type="date" name="fecha_alta" class="form-control" value="<?= htmlspecialchars($form['fecha_alta']) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Fecha baja</label>
                        <input type="date" name="fecha_baja" class="form-control" value="<?= htmlspecialchars($form['fecha_baja']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Linea y operador</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Numero</label>
                        <input
                            type="text"
                            name="numero"
                            class="form-control sim-numero-destacado"
                            value="<?= htmlspecialchars($form['numero']) ?>"
                            placeholder="Ej: 600123456"
                        >
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Numero corto</label>
                        <input
                            type="text"
                            name="numero_corto"
                            class="form-control"
                            value="<?= htmlspecialchars($form['numero_corto']) ?>"
                            placeholder="Ej: 312345"
                        >
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">ICCID</label>
                        <input
                            type="text"
                            name="iccid"
                            class="form-control"
                            value="<?= htmlspecialchars($form['iccid']) ?>"
                            placeholder="Ej: 8934..."
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Operador</label>
                        <input
                            type="text"
                            name="operador"
                            class="form-control"
                            list="operadores_sugeridos"
                            value="<?= htmlspecialchars($form['operador']) ?>"
                            placeholder="Ej: Movistar"
                        >
                        <datalist id="operadores_sugeridos">
                            <?php foreach ($operadores as $op): ?>
                                <option value="<?= htmlspecialchars($op) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tarifa</label>
                        <input
                            type="text"
                            name="tarifa"
                            class="form-control"
                            value="<?= htmlspecialchars($form['tarifa']) ?>"
                            placeholder="Opcional"
                        >
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Seguridad y notas</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">PIN</label>
                        <input
                            type="password"
                            name="pin"
                            class="form-control"
                            value="<?= htmlspecialchars($form['pin']) ?>"
                            placeholder="PIN"
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">PUK</label>
                        <input
                            type="password"
                            name="puk"
                            class="form-control"
                            value="<?= htmlspecialchars($form['puk']) ?>"
                            placeholder="PUK"
                        >
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observaciones</label>
                        <textarea
                            name="observaciones"
                            class="form-control"
                            rows="3"
                            placeholder="Notas internas, incidencias, historico..."
                        ><?= htmlspecialchars($form['observaciones']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Adjuntos</div>
            <div class="card-body">
                <label class="form-label">Subir uno o varios archivos</label>
                <input type="file" name="adjuntos[]" class="form-control" multiple>
                <div class="form-text">Puedes añadir nuevos ficheros y marcar los existentes para borrado.</div>
                <?php if (!empty($adjuntosSim)): ?>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Archivo</th>
                                    <th>Tamaño</th>
                                    <th>Fecha</th>
                                    <th class="text-end">Eliminar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($adjuntosSim as $adjunto): ?>
                                    <tr>
                                        <td>
                                            <a href="<?= htmlspecialchars($adjunto['file_path']) ?>" target="_blank" rel="noopener">
                                                <?= htmlspecialchars($adjunto['original_name']) ?>
                                            </a> <span class="d-inline-flex gap-1 ms-2"><a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($adjunto['file_path']) ?>" target="_blank" rel="noopener">Ver</a><a class="btn btn-sm btn-outline-primary" href="adjunto_descargar.php?id=<?= (int)$adjunto['id'] ?>">Descargar</a></span>
                                        </td>
                                        <td><?= htmlspecialchars(formatAttachmentSize((int)($adjunto['file_size'] ?? 0))) ?></td>
                                        <td><?= htmlspecialchars($adjunto['created_at'] ?? '') ?></td>
                                        <td class="text-end">
                                            <label class="form-check-label">
                                                <input type="checkbox" class="form-check-input" name="borrar_adjuntos[]" value="<?= (int)$adjunto['id'] ?>">
                                                Borrar
                                            </label>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-save"></i> Guardar cambios
            </button>
            <a href="sims_ver.php?id=<?= (int)$id ?>" class="btn btn-secondary">Cancelar</a>
        </div>
    <?php uaFormulario($pdo,'sim',(int)$id); ?>
</form>
</div>

<?php cerrarPresentacionActivo();
require_once 'includes/footer.php'; ?>
