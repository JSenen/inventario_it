<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__ . '/includes/cuentas_seguridad.php';
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('ID de usuario no válido.'); }
if (tienePermisoDirectorioTip($pdo, $id) && !puedeDirectorioTip($pdo)) { http_response_code(403); exit('Esta cuenta requiere permiso de superusuario.'); }
$_SESSION['usuarios_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['usuarios_csrf'], $csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']); http_response_code(403); exit('Formulario no válido.'); }
    if ($id === (int)$_SESSION['usuario_id']) { http_response_code(400); exit('No puedes eliminar tu propia cuenta.'); }
    try { eliminarCuentaInventario($pdo, $id); }
    catch (InvalidArgumentException | RuntimeException $e) { http_response_code(403); exit('No se puede eliminar esta cuenta.'); }
    header('Location: admin_catalogos.php?tab=usuarios', true, 303);
    exit;
}
require_once 'includes/header.php';
?>
<div class="container mt-4">
    <h2>Eliminar cuenta de acceso</h2>
    <p>Esta operación elimina la cuenta de acceso seleccionada. No elimina las fichas del directorio privado.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['usuarios_csrf']) ?>">
        <button class="btn btn-danger">Confirmar eliminación de cuenta</button>
        <a class="btn btn-outline-secondary" href="admin_catalogos.php?tab=usuarios">Cancelar</a>
    </form>
</div>
<?php require_once 'includes/footer.php'; ?>
