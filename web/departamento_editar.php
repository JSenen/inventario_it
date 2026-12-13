<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/telefonia_organizacion.php';
ensureTelefoniaOrganizacionSchema($pdo);
$_SESSION['contactos_catalogos_csrf'] ??= bin2hex(random_bytes(32));


$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) die("ID de departamento no válido.");

$stmt = $pdo->prepare("SELECT * FROM departamentos WHERE id = ?");
$stmt->execute([$id]);
$t = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$t) die("Departamento no encontrado.");

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['contactos_catalogos_csrf'], $csrf)) { http_response_code(403); exit('Formulario no válido.'); }
    $extension = null;
    try { $extension = validarExtensionOrganizacion($_POST['extension'] ?? ''); }
    catch (InvalidArgumentException $e) { $errores[] = $e->getMessage(); }
    $correo = null;
    try { $correo = validarCorreoOrganizacion($_POST['correo'] ?? ''); }
    catch (InvalidArgumentException $e) { $errores[] = $e->getMessage(); }
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');

    if ($nombre === '') {
        $errores[] = "El nombre es obligatorio.";
    }

    if (!$errores) {
        try {
        ejecutarCatalogoAuditado($pdo, 'departamentos', $id, "UPDATE departamentos SET nombre = ?, descripcion = ?, extension = ?, correo = ? WHERE id = ?", [$nombre, $descripcion ?: null, $extension, $correo, $id], 'EDITAR_DEPARTAMENTO');

        header("Location: admin_catalogos.php?tab=departamentos");
        exit;
        } catch (Throwable $e) { $errores[]='No se pudo guardar el cambio. La operación se ha cancelado; revisa la conexión y la auditoría.'; }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>
<div class="container mt-4">
    <h2>Editar departamento</h2>

    <?php if ($errores): ?>
        <div class="alert alert-danger">
            <?php foreach ($errores as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['contactos_catalogos_csrf']) ?>">
        <div class="mb-3">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control"
                   value="<?= htmlspecialchars($t['nombre']) ?>" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Descripción</label>
            <textarea name="descripcion" class="form-control" rows="3"><?= htmlspecialchars($t['descripcion'] ?? '') ?></textarea>
        </div>

        <div class="mb-3">
            <label for="extension-catalogo" class="form-label">Extensión telefónica (opcional)</label>
            <input id="extension-catalogo" type="tel" name="extension" class="form-control" maxlength="20" value="<?= htmlspecialchars($_POST['extension'] ?? ($t['extension'] ?? '')) ?>">
            <p class="form-text">Extensión del catálogo compartido. Puedes indicar una extensión distinta para cada ubicación y departamento desde el árbol.</p>
        </div>
        <div class="mb-3">
            <label for="correo-departamento" class="form-label">Correo electrónico (opcional)</label>
            <input id="correo-departamento" name="correo" type="email" class="form-control" maxlength="150" value="<?= htmlspecialchars($_POST['correo'] ?? ($t['correo'] ?? '')) ?>" placeholder="departamento@dominio.com">
        </div>
        <button class="btn btn-success">Guardar cambios</button>
        <?php if (($_SESSION['rol'] ?? '') === 'admin'): ?>
            <a href="departamentos_secciones.php?id=<?= $id ?>" class="btn btn-outline-primary">Gestionar secciones</a>
        <?php endif; ?>
        <a href="admin_catalogos.php?tab=departamentos" class="btn btn-secondary">Volver</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
