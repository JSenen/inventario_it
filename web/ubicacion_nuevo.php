<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureUbicacionesSchema($pdo);

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $ubicacionTecnicaSap = trim($_POST['ubicacion_tecnica_sap'] ?? '');

    if (!preg_match('/\A.{0,100}\z/us', $ubicacionTecnicaSap)) {
        $errores[] = "La ubicación técnica de SAP debe tener como máximo 100 caracteres válidos.";
    }

    if ($nombre === '') {
        $errores[] = "El nombre es obligatorio.";
    }

    if (!$errores) {
        try {
        ejecutarCatalogoAuditado($pdo, 'ubicaciones', null, "INSERT INTO ubicaciones (nombre, descripcion, ubicacion_tecnica_sap)
             VALUES (?, ?, ?)", [$nombre, $descripcion ?: null, $ubicacionTecnicaSap === '' ? null : $ubicacionTecnicaSap], 'CREAR_UBICACION');

        header("Location: admin_catalogos.php?tab=ubicaciones");
        exit;
        } catch (Throwable $e) { $errores[]='No se pudo guardar el cambio. La operación se ha cancelado; revisa la conexión y la auditoría.'; }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="container mt-4">
    <h2>Nueva ubicación</h2>

    <?php if ($errores): ?>
        <div class="alert alert-danger">
            <?php foreach ($errores as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control" value="<?= htmlspecialchars($nombre ?? '') ?>" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Descripción (opcional)</label>
            <textarea name="descripcion" class="form-control" rows="3"><?= htmlspecialchars($descripcion ?? '') ?></textarea>
        </div>

        <div class="mb-3">
            <label for="ubicacion_tecnica_sap" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación técnica de SAP (opcional)</label>
            <input id="ubicacion_tecnica_sap" type="text" name="ubicacion_tecnica_sap" class="form-control"
                   maxlength="100" value="<?= htmlspecialchars($ubicacionTecnicaSap ?? '') ?>">
        </div>

        <button class="btn btn-success">Guardar</button>
        <a href="admin_catalogos.php?tab=ubicaciones" class="btn btn-secondary">Cancelar</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
