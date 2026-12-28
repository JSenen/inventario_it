<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/ubicaciones_activos_ui.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/equipos_schema.php';
require_once __DIR__ . '/includes/altas_activos.php';

ensureTelefonosSchema($pdo);
require_once __DIR__ . '/includes/asset_files.php';
require_once __DIR__ . '/includes/secciones_departamento.php';

ensureAssetFilesSchema($pdo);

// Cargar departamentos
$deptStmt = $pdo->query("SELECT nombre FROM departamentos ORDER BY nombre ASC");
$departamentos = $deptStmt->fetchAll(PDO::FETCH_ASSOC);

// Cargar ubicaciones
$ubicStmt = $pdo->query("SELECT nombre FROM ubicaciones ORDER BY nombre ASC");
$ubicaciones = $ubicStmt->fetchAll(PDO::FETCH_ASSOC);

// Cargar secciones
$seccionesStmt = $pdo->query("SELECT nombre FROM secciones ORDER BY nombre ASC");
$secciones = $seccionesStmt->fetchAll(PDO::FETCH_ASSOC);
$relacionesSecciones = cargarSeccionesPorDepartamento($pdo);

// Cargar SIMs disponibles para el select
$simStmt = $pdo->query("SELECT id, numero, etiqueta, operador FROM sims WHERE estado = 'Disponible' ORDER BY numero ASC");
$simsDisponibles = $simStmt->fetchAll(PDO::FETCH_ASSOC);

$imagenes_existentes = glob(
    __DIR__ . '/uploads/telefonos/*.{jpg,jpeg,png,gif,webp,JPG,JPEG,PNG,GIF,WEBP}',
    GLOB_BRACE
);
if (!is_array($imagenes_existentes)) {
    $imagenes_existentes = [];
}
usort($imagenes_existentes, function ($a, $b) {
    $na = preg_replace('/^\d+_/', '', basename($a));
    $nb = preg_replace('/^\d+_/', '', basename($b));
    return strcasecmp($na, $nb);
});

$errores = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $marca      = trim($_POST['marca'] ?? '');
    $modelo     = trim($_POST['modelo'] ?? '');
    $imei       = trim($_POST['imei'] ?? '');
    $etiqueta   = trim($_POST['etiqueta'] ?? '');
    $numeroAlfil = $_POST['numero_alfil'] ?? '';
    $numeroAlfil = is_string($numeroAlfil) ? trim($numeroAlfil) : null;
    if ($numeroAlfil === null || !preg_match('/\A.{0,100}\z/u', $numeroAlfil)) {
        $errores['numero_alfil'] = 'El número ALFIL admite hasta 100 caracteres en una sola línea.';
    }
    $num_serie  = trim($_POST['numero_serie'] ?? '');
    $usuario    = trim($_POST['usuario_asignado'] ?? '');
    $depart     = trim($_POST['departamento'] ?? '');
    $ubicacion  = trim($_POST['ubicacion'] ?? '');
    $seccion    = trim($_POST['seccion'] ?? '');
    if (!seccionPermitida($relacionesSecciones, $ubicacion, $depart, $seccion)) {
        $errores['seccion'] = 'Selecciona una sección asociada al departamento.';
    }
    try { $estado = altaEstadoInicial($_POST); }
    catch (InvalidArgumentException $e) { $estado = 'Almacén'; $errores['estado'] = $e->getMessage(); }
    $fecha_alta = $_POST['fecha_alta'] ?? date('Y-m-d');
    $proveedor  = trim($_POST['proveedor'] ?? '');
    $coste      = $_POST['coste'] ?? null;
    $obs        = trim($_POST['observaciones'] ?? '');
    $sim_id_nueva = $_POST['sim_id'] ?? '';

    foreach (['marca' => $marca, 'modelo' => $modelo, 'imei' => $imei] as $campo => $valor) {
        if ($valor === '') {
            $errores[$campo] = 'Este campo es obligatorio.';
        }
    }

    // --- Gestión de imagen ---
    $imagenRuta = null;
    if (!empty($_POST['imagen_existente'])) {
        $file = basename($_POST['imagen_existente']);
        $imagenRuta = 'uploads/telefonos/' . $file;
    } elseif (!empty($_FILES['imagen_nueva']['name'])) {
        $uploadDir = __DIR__ . '/uploads/telefonos/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $nombreOriginal = basename($_FILES['imagen_nueva']['name']);
        $nombreLimpio   = preg_replace('/[^A-Za-z0-9_\.-]/', '_', $nombreOriginal);
        $nombreFinal    = time() . '_' . $nombreLimpio;
        $rutaRelativa   = 'uploads/telefonos/' . $nombreFinal;
        $rutaFisica     = $uploadDir . $nombreFinal;

        if (move_uploaded_file($_FILES['imagen_nueva']['tmp_name'], $rutaFisica)) {
            $imagenRuta = $rutaRelativa;
        } else {
            $errores['imagen_nueva'] = "No se pudo guardar la nueva imagen del teléfono.";
        }
    }
    // --- Fin gestión de imagen ---

    if (!$errores) {
        $adjuntosSubidos = [];
        try {
            $pdo->beginTransaction();

            $stmtIns = $pdo->prepare("
                INSERT INTO telefonos (marca, modelo, imei, etiqueta, numero_alfil, numero_serie, usuario_asignado, departamento, ubicacion, seccion, estado, fecha_alta, proveedor, coste, observaciones, imagen)
                VALUES (:marca, :modelo, :imei, :etiqueta, :numero_alfil, :num_serie, :usuario, :depart, :ubicacion, :seccion, :estado, :fecha_alta, :proveedor, :coste, :obs, :imagen)
            ");
            $stmtIns->execute([
                ':etiqueta'   => $etiqueta ?: null,
                ':numero_alfil' => $numeroAlfil === '' ? null : $numeroAlfil,
                ':marca'      => $marca,
                ':modelo'     => $modelo,
                ':imei'       => $imei,
                ':num_serie'  => $num_serie,
                ':usuario'    => $usuario,
                ':depart'     => $depart,
                ':ubicacion'  => $ubicacion,
                ':seccion'    => $seccion,
                ':estado'     => $estado,
                ':fecha_alta' => $fecha_alta ?: null,
                ':proveedor'  => $proveedor,
                ':coste'      => $coste ?: null,
                ':obs'        => $obs,
                ':imagen'     => $imagenRuta
            ]);

            $telefono_id = $pdo->lastInsertId();
            $adjuntosSubidos = uploadEntityAttachments(
                $pdo,
                'telefono',
                (int)$telefono_id,
                $_FILES['adjuntos'] ?? [],
                $_SESSION['tip'] ?? null
            );
            if ($sim_id_nueva !== '') {
                $stmtRel = $pdo->prepare("
                    INSERT INTO telefono_sim (telefono_id, sim_id)
                    VALUES (:tel, :sim)
                ");
                $stmtRel->execute([
                    ':tel' => $telefono_id,
                    ':sim' => $sim_id_nueva
                ]);

                $stmtUpdSim = $pdo->prepare("
                    UPDATE sims SET estado = 'Asignada' WHERE id = :sim
                ");
                $stmtUpdSim->execute([':sim' => $sim_id_nueva]);
            }

            auditarFilaActual($pdo,'CREAR_TELEFONO','telefonos',(int)$telefono_id,[]);
            if ($sim_id_nueva!=='') logCambioActividad($pdo,'ASIGNAR_SIM_TELEFONO','telefonos',(int)$telefono_id,[],['sim_id'=>(int)$sim_id_nueva],['sim_id'],['modulo'=>'TELEFONIA']);
            uaGuardarFormulario($pdo,'telefono',(int)$telefono_id,true);
            $pdo->commit();
            header("Location: telefonos.php");
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            cleanupUploadedAttachments($adjuntosSubidos ?? []);
            $errores[] = "Error al guardar el teléfono: " . $e->getMessage();
        }
    }
}

$imagenSeleccionada = $_POST['imagen_existente'] ?? '';

require_once 'includes/header.php';
require_once __DIR__.'/includes/asset_presentacion.php';
iniciarPresentacionActivo('telefono','create',$errores ?? []);
?>

<header class="asset-create-header d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h3 mb-0">Nuevo teléfono móvil</h1>
    <a href="telefonos.php" class="btn btn-outline-secondary btn-sm">← Volver al listado</a>
</header>

    <?php if ($errores): ?>
    <div class="alert alert-danger" role="alert">
        <p class="mb-0 fw-semibold">Revisa los datos del formulario.</p>
        <?php foreach ($errores as $campo => $mensaje): ?>
            <?php if (is_int($campo)): ?>
                <div><?= htmlspecialchars($mensaje) ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form class="asset-create-form" method="post" enctype="multipart/form-data">
    <p class="form-text mt-0 mb-3">Los campos marcados con <span class="asset-create-required">*</span> son obligatorios.</p>
    <section class="card mb-3">
        <h2 class="card-header">Identificación</h2>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="etiqueta">Etiqueta</label>
                    <input id="etiqueta" type="text" name="etiqueta" class="form-control campo-etiqueta" value="<?= htmlspecialchars($_POST['etiqueta'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label for="numero_alfil" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Número ALFIL (SAP 7.70)</label>
                    <input type="text" id="numero_alfil" name="numero_alfil" maxlength="100" class="form-control<?= isset($errores['numero_alfil']) ? ' is-invalid' : '' ?>" value="<?= htmlspecialchars($numeroAlfil ?? '') ?>"<?= isset($errores['numero_alfil']) ? ' aria-invalid="true" aria-describedby="numero_alfil-error"' : '' ?>>
                    <?php if (isset($errores['numero_alfil'])): ?>
                        <div id="numero_alfil-error" class="invalid-feedback"><?= htmlspecialchars($errores['numero_alfil']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="marca">Marca <span class="asset-create-required" aria-hidden="true">*</span></label>
                    <input id="marca" type="text" name="marca" class="form-control<?= isset($errores['marca']) ? ' is-invalid' : '' ?>" required value="<?= htmlspecialchars($_POST['marca'] ?? '') ?>"<?= isset($errores['marca']) ? ' aria-invalid="true" aria-describedby="marca-error"' : '' ?>>
                    <?php if (isset($errores['marca'])): ?>
                        <div id="marca-error" class="invalid-feedback"><?= htmlspecialchars($errores['marca']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="modelo">Modelo <span class="asset-create-required" aria-hidden="true">*</span></label>
                    <input id="modelo" type="text" name="modelo" class="form-control<?= isset($errores['modelo']) ? ' is-invalid' : '' ?>" required value="<?= htmlspecialchars($_POST['modelo'] ?? '') ?>"<?= isset($errores['modelo']) ? ' aria-invalid="true" aria-describedby="modelo-error"' : '' ?>>
                    <?php if (isset($errores['modelo'])): ?>
                        <div id="modelo-error" class="invalid-feedback"><?= htmlspecialchars($errores['modelo']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-7">
                    <label class="form-label" for="imei">IMEI <span class="asset-create-required" aria-hidden="true">*</span></label>
                    <input id="imei" type="text" name="imei" class="form-control<?= isset($errores['imei']) ? ' is-invalid' : '' ?>" required value="<?= htmlspecialchars($_POST['imei'] ?? '') ?>"<?= isset($errores['imei']) ? ' aria-invalid="true" aria-describedby="imei-error"' : '' ?>>
                    <?php if (isset($errores['imei'])): ?>
                        <div id="imei-error" class="invalid-feedback"><?= htmlspecialchars($errores['imei']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="numero_serie">Número de serie</label>
                    <input id="numero_serie" type="text" name="numero_serie" class="form-control" value="<?= htmlspecialchars($_POST['numero_serie'] ?? '') ?>">
                </div>
            </div>
        </div>
    </section>

    <section class="card mb-3">
        <h2 class="card-header">Asignación y ubicación</h2>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="usuario_asignado">Usuario asignado</label>
                    <input id="usuario_asignado" type="text" name="usuario_asignado" class="form-control" value="<?= htmlspecialchars($_POST['usuario_asignado'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sim_id">Asignar SIM <span class="form-text fw-normal">(opcional)</span></label>
                    <select id="sim_id" name="sim_id" class="form-select">
                        <option value="">-- Sin SIM --</option>
                        <?php foreach ($simsDisponibles as $sim): ?>
                            <option value="<?= (int)$sim['id'] ?>" <?= (int)($_POST['sim_id'] ?? 0) === (int)$sim['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sim['numero']) ?><?= ($sim['etiqueta'] ?? '') !== '' ? ' &middot; ' . htmlspecialchars($sim['etiqueta']) : '' ?> (<?= htmlspecialchars($sim['operador']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="ubicacion">Ubicación</label>
                    <select id="ubicacion" name="ubicacion" class="form-select">
                        <option value="">-- Seleccione ubicación --</option>
                        <?php foreach ($ubicaciones as $u):
                            $nombre = $u['nombre'];
                            $selected = (isset($_POST['ubicacion']) && $_POST['ubicacion'] === $nombre) ? 'selected' : '';
                        ?>
                            <option value="<?= htmlspecialchars($nombre) ?>" <?= $selected ?>>
                                <?= htmlspecialchars($nombre) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="departamento">Departamento</label>
                    <select id="departamento" name="departamento" class="form-select">
                        <option value="">-- Seleccione departamento --</option>
                        <?php foreach ($departamentos as $d):
                            $nombre = $d['nombre'];
                            $selected = (isset($_POST['departamento']) && $_POST['departamento'] === $nombre) ? 'selected' : '';
                        ?>
                            <option value="<?= htmlspecialchars($nombre) ?>" <?= $selected ?>>
                                <?= htmlspecialchars($nombre) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="seccion">Sección</label>
                    <select id="seccion" name="seccion" data-secciones-departamento class="form-select">
                        <option value="">-- Seleccione sección --</option>
                        <?php foreach ($secciones as $s):
                            $nombre = $s['nombre'];
                            $selected = (isset($_POST['seccion']) && $_POST['seccion'] === $nombre) ? 'selected' : '';
                        ?>
                            <option value="<?= htmlspecialchars($nombre) ?>" <?= $selected ?>>
                                <?= htmlspecialchars($nombre) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </section>

    <section class="card mb-3">
        <h2 class="card-header">Estado y seguimiento</h2>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="estado">Estado</label>
                    <select id="estado" name="estado" class="form-select">
                        <option value="Activo" <?= ($estado ?? 'Almacén') === 'Activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="Almacén" <?= ($estado ?? 'Almacén') === 'Almacén' ? 'selected' : '' ?>>Almacén</option>
                        <option value="Prestado" <?= ($estado ?? 'Almacén') === 'Prestado' ? 'selected' : '' ?>>Prestado</option>
                        <option value="Averiado" <?= ($estado ?? 'Almacén') === 'Averiado' ? 'selected' : '' ?>>Averiado</option>
                        <option value="Baja" <?= ($estado ?? 'Almacén') === 'Baja' ? 'selected' : '' ?>>Baja</option>
                        <option value="Baja definitiva" <?= ($estado ?? 'Almacén') === 'Baja definitiva' ? 'selected' : '' ?>>Baja definitiva</option>
                        <option value="Extraviado" <?= ($estado ?? 'Almacén') === 'Extraviado' ? 'selected' : '' ?>>Extraviado</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="fecha_alta">Fecha alta</label>
                    <input id="fecha_alta" type="date" name="fecha_alta" class="form-control" value="<?= htmlspecialchars($_POST['fecha_alta'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="observaciones">Observaciones</label>
                    <textarea id="observaciones" name="observaciones" class="form-control" rows="3"><?= htmlspecialchars($_POST['observaciones'] ?? '') ?></textarea>
                </div>
            </div>
        </div>
    </section>

    <section class="card mb-3">
        <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 mb-0">Imagen y adjuntos</h2>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-link btn-sm text-decoration-none p-0" data-bs-toggle="collapse" data-bs-target="#galeriaImagenes">Elegir existente</button>
                <button type="button" class="btn btn-link btn-sm text-decoration-none p-0" id="limpiarImagen">Quitar selección</button>
            </div>
        </div>
        <div class="card-body">
            <input type="hidden" name="imagen_existente" id="imagen_existente" value="<?= htmlspecialchars($imagenSeleccionada ?? '') ?>">
            <div class="text-center mb-3">
                <img id="preview_img_editar" style="display:none;max-width:140px;border:1px solid #ccc;">
                <img id="preview_img_nueva" style="display:none;max-width:140px;border:1px solid #ccc;margin-top:8px;">
                <div class="text-muted small mt-1">Vista previa</div>
            </div>

            <div id="galeriaImagenes" class="collapse">
                <div class="thumb-grid-wrapper">
                    <div class="row row-cols-2 row-cols-md-3 g-2 thumb-grid mb-3 mt-2">
                        <?php
                        if (!empty($imagenes_existentes)):
                            foreach ($imagenes_existentes as $img):
                                $file  = basename($img);
                                $label = preg_replace('/^\d+_/', '', $file);
                                $isSel = (($imagenSeleccionada ?? '') === $file);
                        ?>
                            <div class="col">
                                <button type="button"
                                        class="btn btn-light w-100 h-100 seleccionar-imagen <?= $isSel ? 'active-selection' : '' ?>"
                                        data-file="<?= htmlspecialchars($file) ?>">
                                    <img src="uploads/telefonos/<?= htmlspecialchars($file) ?>" class="img-fluid" alt="<?= htmlspecialchars($label) ?>">
                                    <div class="small text-truncate mt-1"><?= htmlspecialchars($label) ?></div>
                                </button>
                            </div>
                        <?php
                            endforeach;
                        else:
                        ?>
                            <div class="col">
                                <span class="text-muted small">No hay imágenes guardadas.</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <label class="form-label mb-1" for="imagen_nueva"><strong>O subir imagen nueva</strong></label>
                <input type="file" name="imagen_nueva" id="imagen_nueva" accept="image/*" class="form-control<?= isset($errores['imagen_nueva']) ? ' is-invalid' : '' ?>"<?= isset($errores['imagen_nueva']) ? ' aria-invalid="true" aria-describedby="imagen_nueva-error"' : '' ?>>
                <?php if (isset($errores['imagen_nueva'])): ?>
                    <div id="imagen_nueva-error" class="invalid-feedback"><?= htmlspecialchars($errores['imagen_nueva']) ?></div>
                <?php endif; ?>
                <small class="form-text">Si subes una nueva, tendrá prioridad sobre la seleccionada.</small>
            </div>
            <div class="mt-4 pt-3 border-top">
                <label class="form-label" for="adjuntos">Subir uno o varios archivos</label>
                <input id="adjuntos" type="file" name="adjuntos[]" class="form-control" multiple>
                <small class="form-text">Puedes adjuntar facturas, contratos, actas o cualquier otro documento.</small>
            </div>
        </div>
    </section>

    <div class="asset-create-actions d-flex flex-wrap justify-content-end gap-2">
        <a href="telefonos.php" class="btn btn-outline-secondary">Cancelar</a>
        <button type="submit" class="btn btn-success">Crear teléfono</button>
    </div>
<?php uaFormulario($pdo,'telefono',0); ?>
</form>

<script src="assets/js/gestion_imagenes.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    initImageManager({
        previewEditar: 'preview_img_editar',
        previewNueva: 'preview_img_nueva',
        inputExistente: 'imagen_existente',
        inputNuevo: 'imagen_nueva',
        btnLimpiar: 'limpiarImagen',
        btnSelector: '.seleccionar-imagen',
        uploadPath: 'uploads/telefonos/'
    });
});
</script>

<?php require __DIR__ . '/includes/secciones_departamento_form.php'; ?>
<?php cerrarPresentacionActivo();
require_once 'includes/footer.php'; ?>
