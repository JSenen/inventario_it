<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__ . '/includes/cuentas_seguridad.php';
ensureCuentasSeguridadSchema($pdo);
$_SESSION['usuarios_csrf'] ??= bin2hex(random_bytes(32));




$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['usuarios_csrf'], $csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']); http_response_code(403); exit('Formulario no válido.'); }
    if (!in_array($_POST['rol'] ?? 'usuario', ['admin','usuario'], true)) { http_response_code(400); exit('Rol no válido.'); }
    $tip     = trim($_POST['tip'] ?? '');
    $rol     = $_POST['rol'] ?? 'usuario';
    $pass1   = $_POST['password']  ?? '';
    $pass2   = $_POST['password2'] ?? '';

    // Validaciones básicas
    if ($tip === '') {
        $errores[] = "El TIP es obligatorio.";
    }

    if ($pass1 === '' || $pass2 === '') {
        $errores[] = "La contraseña y su confirmación son obligatorias.";
    } elseif ($pass1 !== $pass2) {
        $errores[] = "Las contraseñas no coinciden.";
    } elseif (strlen($pass1) < 8 || strlen($pass1) > 72) {
        $errores[] = "La contraseña debe tener entre 8 y 72 caracteres.";
    }

    // Comprobar TIP duplicado
    if (!$errores) {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE tip = ?");
        $stmt->execute([$tip]);
        if ($stmt->fetch()) {
            $errores[] = "Ya existe un usuario con ese TIP.";
        }
    }

    // Insertar si todo OK
    if (!$errores) {
        $hash = password_hash($pass1, PASSWORD_DEFAULT);

        try {
        ejecutarCatalogoAuditado($pdo,'usuarios',null,'INSERT INTO usuarios (tip,password_hash,rol) VALUES (?,?,?)',[$tip,$hash,$rol],'CUENTA_CREADA');

        header("Location: admin_catalogos.php?tab=usuarios");
        exit;
        } catch (Throwable $e) { $errores[]='No se pudo guardar el cambio. La operación se ha cancelado; revisa la conexión y la auditoría.'; }
    }
}

require_once 'includes/header.php';
?>

<div class="container mt-4">
    <h2>Crear usuario</h2>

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
            <input type="text" name="tip" class="form-control"
                   maxlength="20" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Rol</label>
            <select name="rol" class="form-control">
                <option value="usuario">Usuario</option>
                <option value="admin">Administrador</option>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Contraseña</label>
            <input type="password" name="password" class="form-control"
                   required>
        </div>

        <div class="mb-3">
            <label class="form-label">Repetir contraseña</label>
            <input type="password" name="password2" class="form-control"
                   required>
        </div>

        <button class="btn btn-success">Guardar usuario</button>
        <a href="admin_catalogos.php?tab=usuarios"
           class="btn btn-secondary">Cancelar</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>