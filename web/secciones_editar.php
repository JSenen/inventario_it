<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/telefonia_organizacion.php';
ensureTelefoniaOrganizacionSchema($pdo);
$_SESSION['contactos_catalogos_csrf'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/includes/secciones_helper.php';

ensureSeccionesCorreo($pdo);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) die("ID de sección no válido.");

$stmt = $pdo->prepare("SELECT * FROM secciones WHERE id = ?");
$stmt->execute([$id]);
$t = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$t) die("Sección no encontrada.");

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['contactos_catalogos_csrf'], $csrf)) { http_response_code(403); exit('Formulario no válido.'); }
    $extension = null;
    try { $extension = validarExtensionOrganizacion($_POST['extension'] ?? ''); }
    catch (InvalidArgumentException $e) { $errores[] = $e->getMessage(); }
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $correo = '';
    try { $correo = validarCorreoOrganizacion($_POST['correo'] ?? '') ?? ''; }
    catch (InvalidArgumentException $e) { $errores[] = $e->getMessage(); }
   

    if ($nombre === '') {
        $errores[] = "El nombre es obligatorio.";
    }
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El correo electrónico no tiene un formato válido.";
    }

    if (!$errores) {
        try {
        ejecutarCatalogoAuditado($pdo, 'secciones', $id, "UPDATE secciones SET nombre = ?, descripcion = ?, correo = ?, extension = ? WHERE id = ?", [$nombre, $descripcion, $correo !== '' ? $correo : null, $extension, $id], 'EDITAR_SECCION');

        header("Location: admin_catalogos.php?tab=secciones");
        exit;
        } catch (Throwable $e) { $errores[]='No se pudo guardar el cambio. La operación se ha cancelado; revisa la conexión y la auditoría.'; }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>
<div class="container mt-4">
    <h2>Editar sección</h2>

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
            <textarea name="descripcion" class="form-control" rows="3"><?= htmlspecialchars($_POST['descripcion'] ?? ($t['descripcion'] ?? '')) ?></textarea>
        </div>
        <div class="mb-3">
            <label class="form-label">Correo electrónico (opcional)</label>
            <input type="email" name="correo" maxlength="150" class="form-control"
                   value="<?= htmlspecialchars($_POST['correo'] ?? ($t['correo'] ?? '')) ?>"
                   placeholder="seccion@dominio.com">
        </div>

        <div class="mb-3">
            <label for="extension-catalogo" class="form-label">Extensión telefónica (opcional)</label>
            <input id="extension-catalogo" type="tel" name="extension" class="form-control" maxlength="20" value="<?= htmlspecialchars($_POST['extension'] ?? ($t['extension'] ?? '')) ?>">
            <p class="form-text">Extensión del catálogo compartido. Puedes indicar una extensión distinta para cada ubicación y departamento desde el árbol.</p>
        </div>
        <button class="btn btn-success">Guardar cambios</button>
        <a href="admin_catalogos.php?tab=secciones" class="btn btn-secondary">Volver</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
