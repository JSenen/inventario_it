<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/averias_ui.php';
ensureAveriasSchema($pdo);
$id=(int)($_GET['id'] ?? 0);
$a=avObtener($pdo,$id);
if (!$a) { http_response_code(404); require __DIR__.'/includes/header.php'; echo '<div class="alert alert-warning">Avería no encontrada.</div>'; require __DIR__.'/includes/footer.php'; exit; }
$admin=($_SESSION['rol'] ?? '')==='admin'; $error=null;
$valores=$a;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $nota=avTexto($_POST['actuacion'] ?? '', 'actuación',10000);
        avGuardar($pdo,$id,(int)($_POST['version'] ?? 0),$_POST,$nota);
        header('Location: averia_ver.php?id='.$id.'&msg=guardada'); exit;
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); $valores=array_merge($a,array_intersect_key($_POST,array_flip(['tipo_averia','descripcion','num_asunto','empresa_ext','fase','gestion','prioridad','responsable','proxima_revision']))); }
    catch (Throwable $e) { error_log('Seguimiento avería: '.$e->getMessage()); $error='No se pudo guardar la actuación. No se han guardado cambios.'; }
}
if ($error && $_SERVER['REQUEST_METHOD']==='POST') $valores=array_merge($a,array_intersect_key($_POST,array_flip(['tipo_averia','descripcion','num_asunto','empresa_ext','fase','gestion','prioridad','responsable','proxima_revision'])));
$s=$pdo->prepare('SELECT * FROM averias_actuaciones WHERE averia_id=? ORDER BY fecha DESC,id DESC'); $s->execute([$id]); $actuaciones=$s->fetchAll(PDO::FETCH_ASSOC);
require_once __DIR__.'/includes/header.php';
?>
<link rel="stylesheet" href="assets/averias.css?v=1">
<main class="averias-workspace">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div><h1 class="h3 mb-1">GATI-<?= $id ?> · <?= avH($a['tipo_averia']) ?></h1><span class="badge <?= $a['estado']==='CERRADA'?'bg-success':'bg-primary' ?>"><?= avH(avEstadoTexto($a)) ?></span> <span class="badge bg-light text-dark border">Prioridad <?= avH(avPrioridades()[$a['prioridad']] ?? $a['prioridad']) ?></span></div>
        <div class="d-flex flex-wrap gap-2 align-items-start"><a href="<?= avH(avVolver()) ?>" class="btn btn-outline-secondary">Volver a averías</a><a href="averia_parte.php?id=<?= $id ?>" class="btn btn-outline-secondary" target="_blank" rel="noopener">Imprimir parte</a><?php if ($admin && $a['estado']==='ABIERTA'): ?><a href="averia_cerrar.php?id=<?= $id ?>" class="btn btn-success">Resolver y cerrar</a><?php endif; ?></div>
    </div>
    <?php avMensajeError($error); ?>
    <?php if (!$error && in_array($_GET['msg'] ?? '',['guardada','creada','cerrada'],true)): ?><div class="alert alert-success" role="status"><?= ($_GET['msg']==='cerrada')?'Avería cerrada y estado del equipo guardados.':'Cambios guardados correctamente.' ?></div><?php endif; ?>
    <?php avResumenEquipo($a); ?>
    <?php if ($a['estado']==='ABIERTA' && strcasecmp($a['equipo_estado'],'Averiado')!==0): ?><div class="alert alert-warning">Esta avería está abierta, pero el equipo figura como <?= avH($a['equipo_estado']) ?>. Revisa su situación antes de cerrarla.</div><?php endif; ?>
    <div class="row g-4">
        <div class="col-xl-7">
            <section class="card mb-3"><div class="card-header"><h2 class="h5 mb-0">Datos y seguimiento</h2></div><div class="card-body">
            <p class="small text-muted">Apertura: <?= avFecha($a['fecha_creacion']) ?> · Última actualización: <?= avFecha($a['actualizada_en'] ?: $a['fecha_creacion']) ?></p>
            <?php if ($admin && $a['estado']==='ABIERTA'): ?>
                <form method="post">
                    <input type="hidden" name="version" value="<?= (int)($_POST['version'] ?? $a['version']) ?>">
                    <?php avCampos($valores); ?>
                    <div class="mt-3"><label class="form-label" for="actuacion">Añadir actuación</label><textarea class="form-control" id="actuacion" name="actuacion" rows="4" maxlength="10000" placeholder="Pruebas realizadas, respuesta del proveedor o siguiente paso…"><?= avH($_POST['actuacion'] ?? '') ?></textarea><small class="text-muted">Se registrará con tu TIP y la fecha. Las actuaciones anteriores se conservan.</small></div>
                    <button class="btn btn-primary mt-3" type="submit">Guardar seguimiento</button>
                </form>
            <?php else: ?>
                <dl class="row mb-0"><dt class="col-sm-4">Descripción</dt><dd class="col-sm-8 av-texto"><?= avH($a['descripcion']) ?: '—' ?></dd><dt class="col-sm-4">Responsable</dt><dd class="col-sm-8"><?= avH($a['responsable']) ?: 'Sin asignar' ?></dd><dt class="col-sm-4">Gestión</dt><dd class="col-sm-8"><?= avH($a['gestion']==='INTERNA'?'GATI · interna':'RAU / externa') ?></dd><dt class="col-sm-4">Empresa / unidad</dt><dd class="col-sm-8"><?= avH($a['empresa_ext']) ?: '—' ?></dd><dt class="col-sm-4">Asunto externo</dt><dd class="col-sm-8"><?= avH($a['num_asunto']) ?: '—' ?></dd><dt class="col-sm-4">Próxima revisión</dt><dd class="col-sm-8"><?= avFecha($a['proxima_revision'],false) ?></dd></dl>
            <?php endif; ?>
            </div></section>
            <?php if ($a['estado']==='CERRADA'): ?><section class="card border-success"><div class="card-body"><h2 class="h5">Solución y cierre</h2><p class="small text-muted"><?= avFecha($a['fecha_cierre']) ?></p><p class="av-texto mb-0"><?= avH($a['solucion_aplicada']) ?: 'No consta una solución en el registro antiguo.' ?></p></div></section><?php endif; ?>
        </div>
        <div class="col-xl-5"><section class="card"><div class="card-header"><h2 class="h5 mb-0">Historial de actuaciones</h2></div><div class="card-body av-historial">
            <?php if (!$actuaciones): ?><p class="text-muted">Todavía no hay actuaciones en el nuevo seguimiento. Los datos originales de la avería se conservan; no se han inventado actuaciones anteriores.</p><?php endif; ?>
            <?php foreach ($actuaciones as $act): ?>
                <article class="av-actuacion"><div class="small text-muted"><?= avFecha($act['fecha']) ?> · <?= avH($act['autor']) ?> · <?= avH($act['tipo']) ?></div><p class="av-texto mt-1"><?= avH($act['texto']) ?></p>
                <?php $cambios=json_decode($act['cambios'] ?? '',true); if (is_array($cambios) && $cambios): ?><details><summary>Ver cambios registrados</summary><dl class="small mt-2"><?php foreach ($cambios as $campo=>$cambio): ?><dt><?= avH(str_replace('_',' ',$campo)) ?></dt><dd class="av-texto"><?php if (is_array($cambio) && array_key_exists('despues',$cambio)): ?><?= avH($cambio['antes'] ?? '—') ?> → <?= avH($cambio['despues'] ?? '—') ?><?php else: ?><?= avH(is_array($cambio)?json_encode($cambio,JSON_UNESCAPED_UNICODE):$cambio) ?><?php endif; ?></dd><?php endforeach; ?></dl></details><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div></section></div>
    </div>
</main>
<?php require_once __DIR__.'/includes/footer.php'; ?>
