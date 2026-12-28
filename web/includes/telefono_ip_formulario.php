<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/telefonos_ip_ui.php';
inventarioExigirAdmin($pdo);
tipExigirPreparado($pdo);
$id = $editar && is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
$telefono = $editar ? tipBuscar($pdo, $id) : ['modelo_id'=>'','extension'=>'','ip'=>'','fisica_id'=>'','mac'=>'','numero_serie'=>'','estado'=>'Almacén','observaciones'=>'','version'=>0];
if (!$telefono) { http_response_code(404); exit('El teléfono IP no existe.'); }
$nodos = tipCatalogo($pdo);
$valores = $telefono;
$errores = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // auth.php comprueba rol en BD y CSRF antes de ejecutar el formulario.
    foreach (['modelo_id','extension','ip','fisica_id','mac','numero_serie','estado','observaciones','version'] as $campo) $valores[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
    try {
        if (!is_string($_POST['version'] ?? null) || !preg_match('/\A[0-9]{1,10}\z/D', $_POST['version'])) throw new InvalidArgumentException('Recarga el formulario antes de guardar.');
        if (!$editar) $valores['estado'] = altaEstadoInicial($_POST);
        $id = tipGuardar($pdo, $_POST, $id, (int)$_POST['version']);
        header('Location: telefono_ip_ver.php?id=' . $id, true, 303);
        exit;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (Throwable $e) {
        $errores[] = 'No se pudo guardar el teléfono IP. No se ha guardado ningún cambio.';
    }
}
$modelos = tipModelos($pdo, true, $editar ? (int)$telefono['modelo_id'] : null);
require __DIR__ . '/header.php';
?>
<main class="py-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3"><h1 class="h3"><?= $editar ? 'Editar teléfono IP' : 'Nuevo teléfono IP' ?></h1><a class="btn btn-outline-secondary" href="<?= $editar ? 'telefono_ip_ver.php?id=' . $id : 'telefonos_ip.php' ?>">Volver</a></div>
    <?php foreach ($errores as $error): ?><p class="alert alert-danger" role="alert"><?= tipH($error) ?></p><?php endforeach; ?>
    <form method="post" class="card card-body">
        <input type="hidden" name="_csrf" value="<?= tipH(inventarioCsrf()) ?>">
        <input type="hidden" name="version" value="<?= tipH($valores['version']) ?>">
        <h2 class="h5">Identificación</h2>
        <div class="row g-3">
            <div class="col-md-6"><label for="tip-modelo" class="form-label">Marca y modelo <span aria-hidden="true">*</span></label><select id="tip-modelo" class="form-select" name="modelo_id" required><option value="">Selecciona un modelo</option><?php foreach ($modelos as $modelo): ?><option value="<?= (int)$modelo['id'] ?>" data-imagen="<?= tipH(tipRutaImagenModelo($modelo['imagen'])??'') ?>" <?= (string)$valores['modelo_id']===(string)$modelo['id']?'selected':'' ?>><?= tipH($modelo['marca'].' '.$modelo['nombre'].(!$modelo['activo']?' · Desactivado':'')) ?></option><?php endforeach; ?></select><p class="form-text"><a href="telefonos_ip_catalogo.php">Administrar marcas, modelos e imágenes</a></p></div>
            <div class="col-md-6"><img id="tip-modelo-imagen" class="img-thumbnail" width="220" height="160" style="object-fit:contain" alt="" hidden><p id="tip-modelo-sin-imagen" class="text-muted">Sin imagen de referencia del modelo.</p></div>
            <div class="col-md-6"><label for="tip-serie" class="form-label">Número de serie</label><input id="tip-serie" class="form-control" name="numero_serie" maxlength="100" value="<?= tipH($valores['numero_serie']) ?>"></div>
            <div class="col-md-6"><label for="tip-mac" class="form-label">MAC</label><input id="tip-mac" class="form-control" name="mac" maxlength="50" value="<?= tipH($valores['mac']) ?>" placeholder="AA:BB:CC:DD:EE:FF" aria-describedby="tip-mac-ayuda"><div id="tip-mac-ayuda" class="form-text">Admite formato continuo o separadores; se guarda como AA:BB:CC:DD:EE:FF.</div></div>
            <div class="col-md-6"><label for="tip-estado" class="form-label">Estado</label><select id="tip-estado" class="form-select" name="estado" required><?php foreach (tipEstados() as $estado): ?><option value="<?= tipH($estado) ?>" <?= $valores['estado'] === $estado ? 'selected' : '' ?>><?= tipH($estado) ?></option><?php endforeach; ?></select><p class="form-text">Baja definitiva retira el terminal del listado general y lo conserva en el histórico.</p></div>
        </div>
        <h2 class="h5 mt-4">Extensión, red y ubicación</h2>
        <div class="row g-3">
            <div class="col-md-6"><label for="tip-extension" class="form-label">Extensión</label><input id="tip-extension" class="form-control" name="extension" maxlength="30" value="<?= tipH($valores['extension']) ?>" placeholder="Ej. 01234"><div class="form-text">Opcional para terminales sin configurar. Conserva los ceros iniciales.</div></div>
            <div class="col-md-6"><label for="tip-ip" class="form-label">Dirección IP</label><input id="tip-ip" class="form-control" name="ip" maxlength="45" value="<?= tipH($valores['ip']) ?>" placeholder="Ej. 10.0.0.25"></div>
            <div class="col-12"><label for="tip-fisica" class="form-label">Ubicación física · departamento y sección</label><select id="tip-fisica" class="form-select" name="fisica_id"><?php tipOpcionesFisicas($nodos, $valores['fisica_id']); ?></select><output id="tip-ruta" for="tip-fisica" class="form-text text-break fw-semibold" style="white-space: normal; overflow-wrap: anywhere" hidden></output><script src="assets/js/telefonos_ip_ruta.js?v=1" defer></script><div class="form-text">Selecciona la rama completa del catálogo físico actual. <a href="organizar_ubicaciones.php">Administrar ubicaciones</a>.</div></div>
            <div class="col-12"><label for="tip-observaciones" class="form-label">Observaciones</label><textarea id="tip-observaciones" class="form-control" name="observaciones" maxlength="10000" rows="3"><?= tipH($valores['observaciones']) ?></textarea></div>
        </div>
        <div class="d-flex gap-2 mt-4"><button class="btn btn-primary" type="submit">Guardar teléfono IP</button><a class="btn btn-outline-secondary" href="<?= $editar ? 'telefono_ip_ver.php?id=' . $id : 'telefonos_ip.php' ?>">Cancelar</a></div>
    </form>
</main>
<script src="assets/js/telefonos_ip_modelo.js?v=1" defer></script>
<?php require __DIR__ . '/footer.php'; ?>
