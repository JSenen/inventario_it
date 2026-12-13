<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__ . '/includes/cuentas_seguridad.php';
header('Cache-Control: no-store, private');
$_SESSION['usuarios_csrf'] ??= bin2hex(random_bytes(32));



$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("ID de usuario no válido.");
}

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$id]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    die("Usuario no encontrado.");
}

if (tienePermisoDirectorioTip($pdo, $id) && !puedeDirectorioTip($pdo)) { http_response_code(403); exit('Esta cuenta requiere permiso de superusuario.'); }

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['usuarios_csrf'], $csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']); http_response_code(403); exit('Formulario no válido.'); }
    if (!in_array($_POST['rol'] ?? 'usuario', ['admin','usuario'], true)) { http_response_code(400); exit('Rol no válido.'); }
    try {
        $super = puedeDirectorioTip($pdo) ? isset($_POST['superusuario']) : null;
        if (!puedeDirectorioTip($pdo) && isset($_POST['superusuario'])) { http_response_code(403); exit('Solo un superusuario puede conceder ese permiso.'); }
        guardarCuentaInventario($pdo, $id, (string)($_POST['rol'] ?? $usuario['rol']), $super,
            (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? ''), (string)($_POST['password_actual'] ?? ''));
        header('Location: admin_catalogos.php?tab=usuarios', true, 303); exit;
    } catch (InvalidArgumentException | RuntimeException $e) {
        $errores[] = $e instanceof PDOException ? 'No se pudo guardar la cuenta.' : $e->getMessage();
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>
<div class="container mt-4">
    <h2>Editar usuario</h2>

    <?php if ($errores): ?>
        <div class="alert alert-danger">
            <?php foreach ($errores as $e): ?>
                <p><?= htmlspecialchars($e) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['usuarios_csrf']) ?>">

        <div class="mb-3">
            <label class="form-label">TIP</label>
            <input type="text" class="form-control"
                   value="<?= htmlspecialchars($usuario['tip']) ?>"
                   disabled>
        </div>

        <div class="mb-3">
            <label class="form-label">Rol</label>
            <select name="rol" class="form-control">
                <option value="usuario"
                    <?= $usuario['rol'] === 'usuario' ? 'selected' : '' ?>>
                    Usuario
                </option>
                <option value="admin"
                    <?= $usuario['rol'] === 'admin' ? 'selected' : '' ?>>
                    Administrador
                </option>
            </select>
        </div>

        <?php if (puedeDirectorioTip($pdo)): ?>
        <div class="form-check mb-3">
            <input id="superusuario" name="superusuario" value="1" type="checkbox" class="form-check-input" <?= (($_SERVER['REQUEST_METHOD'] === 'POST') ? isset($_POST['superusuario']) : tienePermisoDirectorioTip($pdo, $id)) ? 'checked' : '' ?>>
            <label for="superusuario" class="form-check-label">Superusuario: acceso al directorio privado y gestión de superusuarios</label>
            <p class="form-text">Requiere el rol Administrador y tu contraseña actual. No puede retirarse el permiso al último superusuario.</p>
        </div>
        <?php endif; ?>
        <div class="mb-3"><label for="password-actual" class="form-label">Tu contraseña actual (para cambiar permisos o una contraseña protegida)</label>
            <input type="password" name="password_actual" id="password-actual" autocomplete="current-password" class="form-control">
        </div>
        <hr>

        <p><b>Cambiar contraseña (opcional)</b></p>

        <div class="mb-3">
            <label class="form-label">Nueva contraseña (8–72 caracteres)</label>
            <input type="password" name="password" class="form-control">
        </div>

        <div class="mb-3">
            <label class="form-label">Repetir nueva contraseña</label>
            <input type="password" name="password2" class="form-control">
        </div>

        <button class="btn btn-success">Guardar cambios</button>
        <a href="admin_catalogos.php?tab=usuarios"
           class="btn btn-secondary">Volver</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
