<?php
require __DIR__.'/auth.php';require __DIR__.'/config.php';require __DIR__.'/includes/materiales_ui.php';
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT);$mat=materialBuscar($pdo,(int)$id);
$tipo=$_GET['tipo']??'ENTRADA';if (!in_array($tipo,['ENTRADA','SALIDA','AJUSTE'],true)) $tipo='ENTRADA';
$val=['tipo'=>$tipo,'cantidad'=>'1','motivo'=>'','destinatario_tip'=>'','notas'=>'','equipo_id'=>'','stock_esperado'=>(string)$mat['stock_actual']];$errores=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    materialCsrf();foreach ($val as $c=>$v) $val[$c]=is_string($_POST[$c]??null)?trim($_POST[$c]):'';
    try {
        $cantidad=materialEntero($val['cantidad'],'Cantidad',$val['tipo']==='AJUSTE'?0:1);
        $equipo=$val['equipo_id']===''?null:materialEntero($val['equipo_id'],'Equipo',1);
        $esperado=materialEntero($val['stock_esperado'],'Existencias anteriores',-2147483648);
        materialMovimiento($pdo,(int)$id,$val['tipo'],$cantidad,$val['motivo'],(string)($_SESSION['tip']??''),$val['destinatario_tip'],$val['notas'],$equipo,$esperado);
        $_SESSION['material_flash']='Movimiento registrado.';header('Location: material_ver.php?id='.$id);exit;
    } catch (Throwable $e) {$errores[]=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo registrar el movimiento. No se han aplicado cambios.';error_log('Movimiento material: '.$e->getMessage());}
    $mat=materialBuscar($pdo,(int)$id);$val['stock_esperado']=(string)$mat['stock_actual'];
}
materialInicio('Movimiento de stock','edit',$errores);materialErrores($errores);
?>
<p><a href="material_ver.php?id=<?= (int)$id ?>"><?= mh($mat['referencia']) ?> — <?= mh($mat['descripcion']) ?></a></p>
<p>Existencias actuales: <strong><?= (int)$mat['stock_actual'] ?> <?= mh($mat['unidad']) ?></strong> · <?= materialBadge($mat) ?></p>
<p id="stock-previsto" role="status" aria-live="polite" data-stock="<?= (int)$mat['stock_actual'] ?>">El resultado se comprobará al guardar.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?= mh(materialToken()) ?>"><input type="hidden" name="stock_esperado" value="<?= mh($val['stock_esperado']) ?>">
<div class="row">
<div class="col-md-6 mb-3"><label class="form-label" for="mat-tipo">Operación</label><select class="form-select" id="mat-tipo" name="tipo"><?php foreach (['ENTRADA'=>'Entrada · sumar unidades','SALIDA'=>'Salida · retirar unidades','AJUSTE'=>'Ajuste · fijar existencias reales'] as $k=>$label): ?><option value="<?= $k ?>" <?= $val['tipo']===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div>
<?php materialCampo('cantidad','Cantidad · en ajuste, total real contado',$val['cantidad'],'number','min="0" max="2147483647" required');materialCampo('motivo','Motivo · obligatorio',$val['motivo'],'text','required maxlength="245"');materialCampo('destinatario_tip','TIP del destinatario · opcional',$val['destinatario_tip'],'text','maxlength="100"'); ?>
<div class="col-md-6 mb-3"><label class="form-label" for="buscar-equipo">Buscar equipo · opcional</label><input id="buscar-equipo" type="search" class="form-control mb-2" placeholder="Etiqueta, hostname, serie o TIP"><label class="form-label" for="mat-equipo">Equipo asociado</label><select class="form-select" name="equipo_id" id="mat-equipo"><option value="">Sin asociar</option><?php foreach ($pdo->query('SELECT id,etiqueta,hostname,numero_serie,usuario_asignado,tipo FROM equipos ORDER BY etiqueta,hostname') as $e): ?><option value="<?= (int)$e['id'] ?>" <?= $val['equipo_id']===(string)$e['id']?'selected':'' ?>><?= mh(implode(' · ',array_filter([$e['etiqueta'],$e['tipo'],$e['hostname'],$e['numero_serie'],$e['usuario_asignado']]))) ?></option><?php endforeach; ?></select></div>
<?php materialCampo('notas','Notas · opcional',$val['notas'],'textarea'); ?>
</div>
<p>Registrado por la TIP <strong><?= mh($_SESSION['tip']??'') ?></strong>.</p>

<button type="submit" class="btn btn-primary">Guardar movimiento</button><a class="btn btn-outline-secondary" href="material_ver.php?id=<?= (int)$id ?>">Cancelar</a>
</form>
<script src="assets/js/materiales_ui.js" defer></script>
<?php materialFin(); ?>
