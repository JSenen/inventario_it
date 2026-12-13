<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureUbicacionesSchema($pdo);


$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) die("ID de ubicación no válido.");

$stmt = $pdo->prepare("SELECT * FROM ubicaciones WHERE id = ?");
$stmt->execute([$id]);
$u = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$u) die("Ubicación no encontrada.");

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
        ejecutarCatalogoAuditado($pdo, 'ubicaciones', $id, "UPDATE ubicaciones SET nombre = ?, descripcion = ?, ubicacion_tecnica_sap = ? WHERE id = ?", [$nombre, $descripcion ?: null, $ubicacionTecnicaSap === '' ? null : $ubicacionTecnicaSap, $id], 'EDITAR_UBICACION');

        header("Location: admin_catalogos.php?tab=ubicaciones");
        exit;
        } catch (Throwable $e) { $errores[]='No se pudo guardar el cambio. La operación se ha cancelado; revisa la conexión y la auditoría.'; }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>
<div class="container mt-4">
    <h2>Editar ubicación</h2>

    <?php if ($errores): ?>
        <div class="alert alert-danger">
            <?php foreach ($errores as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control"
                   value="<?= htmlspecialchars($nombre ?? $u['nombre']) ?>" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Descripción</label>
            <textarea name="descripcion" class="form-control" rows="3"><?= htmlspecialchars($descripcion ?? $u['descripcion'] ?? '') ?></textarea>
        </div>

        <div class="mb-3">
            <label for="ubicacion_tecnica_sap" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación técnica de SAP (opcional)</label>
            <input id="ubicacion_tecnica_sap" type="text" name="ubicacion_tecnica_sap" class="form-control"
                   maxlength="100" value="<?= htmlspecialchars($ubicacionTecnicaSap ?? $u['ubicacion_tecnica_sap'] ?? '') ?>">
        </div>

        <button class="btn btn-success">Guardar cambios</button>
        <a href="admin_catalogos.php?tab=ubicaciones" class="btn btn-secondary">Volver</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
