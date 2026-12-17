<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/averias_ui.php';
ensureAveriasSchema($pdo);
$id=(int)($_POST['id_averia'] ?? $_GET['id'] ?? 0);
$a=avObtener($pdo,$id);
$error=null;
if (!$a) { http_response_code(404); require __DIR__.'/includes/header.php'; echo '<div class="alert alert-warning">Avería no encontrada.</div>'; require __DIR__.'/includes/footer.php'; exit; }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        avCerrar($pdo,$id,(int)($_POST['version'] ?? 0),avTexto($_POST['solucion_aplicada'] ?? '', 'solución aplicada',10000,true),avTexto($_POST['estado_final'] ?? '', 'estado final',30,true));
        header('Location: averia_ver.php?id='.$id.'&msg=cerrada'); exit;
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('Cierre avería: '.$e->getMessage()); $error='No se pudo cerrar la avería. No se ha guardado ningún cambio.'; }
}
require_once __DIR__.'/includes/header.php';
?>
<link rel="stylesheet" href="assets/averias.css?v=1">
<main class="averias-workspace">
    <h1 class="h3 mb-3">Resolver y cerrar GATI-<?= $id ?></h1>
    <?php avMensajeError($error); avResumenEquipo($a); ?>
    <?php if ($a['estado']!=='ABIERTA'): ?><div class="alert alert-info">Esta avería ya está cerrada.</div><a class="btn btn-outline-secondary" href="averia_ver.php?id=<?= $id ?>">Volver a la ficha</a>
    <?php else: ?>
    <div class="card card-body">
        <p><strong><?= avH($a['tipo_averia']) ?></strong></p><p class="av-texto"><?= avH($a['descripcion']) ?></p>
        <form method="post" data-confirm-message="Se cerrará esta avería y se guardará el estado final elegido para su equipo. ¿Confirmar?" data-confirm-title="Confirmar cierre de avería">
            <input type="hidden" name="id_averia" value="<?= $id ?>"><input type="hidden" name="version" value="<?= (int)($_POST['version'] ?? $a['version']) ?>">
            <div class="mb-3"><label for="solucion_aplicada" class="form-label">Solución aplicada / motivo de cierre *</label><textarea class="form-control" id="solucion_aplicada" name="solucion_aplicada" rows="5" maxlength="10000" required><?= avH($_POST['solucion_aplicada'] ?? '') ?></textarea></div>
            <div class="mb-3"><label for="estado_final" class="form-label">Estado final del equipo *</label><select class="form-select" id="estado_final" name="estado_final" required><option value="">Selecciona el estado final</option><?php avOpciones(avEstadosEquipo(),$_POST['estado_final'] ?? ''); ?></select><small class="text-muted">Estado actual: <?= avH($a['equipo_estado']) ?>. No se cambian automáticamente usuario, IP ni ubicación. Si quedan otras averías abiertas, el equipo debe continuar Averiado.</small></div>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-success" type="submit">Guardar solución y cerrar</button><a class="btn btn-outline-secondary" href="averia_ver.php?id=<?= $id ?>">Cancelar</a></div>
        </form>
    </div>
    <?php endif; ?>
</main>
<?php require_once __DIR__.'/includes/footer.php'; ?>
