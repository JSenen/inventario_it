<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/config.php';
require __DIR__ . '/includes/cuentas_seguridad.php';
header('Cache-Control: no-store, private');
$_SESSION['mi_cuenta_csrf'] ??= bin2hex(random_bytes(32));
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['mi_cuenta_csrf'], $csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']); http_response_code(403); exit('Formulario no válido.'); }
    try {
        cambiarClavePropia($pdo, (string)($_POST['actual'] ?? ''), (string)($_POST['nueva'] ?? ''), (string)($_POST['confirmacion'] ?? ''));
        session_regenerate_id(true);
        header('Location: mi_cuenta.php?guardado=1', true, 303); exit;
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
    catch (RuntimeException $e) { $error = 'No se pudo cambiar la contraseña. No se ha confirmado el cambio.'; }
}
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4" style="max-width:40rem">
    <h2>Mi cuenta</h2>
    <p><?= htmlspecialchars($_SESSION['tip'] ?? '') ?> · <?= $puedeVerDirectorioTip ? 'Superusuario' : (($_SESSION['rol'] ?? '') === 'admin' ? 'Administrador' : 'Usuario') ?></p>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['guardado'])): ?><div class="alert alert-success" role="status">Contraseña actualizada.</div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['mi_cuenta_csrf']) ?>">
        <label for="actual" class="form-label">Contraseña actual</label><input id="actual" name="actual" type="password" class="form-control mb-3" autocomplete="current-password" required>
        <label for="nueva" class="form-label">Nueva contraseña (8–72 caracteres)</label><input id="nueva" name="nueva" type="password" class="form-control mb-3" autocomplete="new-password" minlength="8" maxlength="72" required>
        <label for="confirmacion" class="form-label">Repetir nueva contraseña</label><input id="confirmacion" name="confirmacion" type="password" class="form-control mb-3" autocomplete="new-password" minlength="8" maxlength="72" required>
        <button class="btn btn-primary">Cambiar mi contraseña</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
