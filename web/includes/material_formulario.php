<?php
require_once __DIR__.'/../auth.php';
require_once __DIR__.'/../config.php';
require_once __DIR__.'/materiales_ui.php';
$id=$editar?(int)($_GET['id']??0):0;
$mat=$editar?materialBuscar($pdo,$id):['numero_alfil'=>'','referencia'=>'','descripcion'=>'','categoria'=>'','unidad'=>'ud','stock_actual'=>0,'stock_minimo'=>0,'ubicacion'=>'Almacén','proveedor'=>'','coste_unitario'=>'','notas'=>'','imagen'=>''];
$s=$pdo->prepare('SELECT modelo_impresora FROM materiales_compatibilidad WHERE material_id=? ORDER BY modelo_impresora');$s->execute([$id]);$mat['modelos_compatibles']=implode("\n",$s->fetchAll(PDO::FETCH_COLUMN));
$errores=[];$nueva=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    materialCsrf();
    $datos=[];
    foreach (['numero_alfil'=>50,'referencia'=>50,'descripcion'=>255,'categoria'=>50,'unidad'=>20,'ubicacion'=>100,'proveedor'=>100,'notas'=>60000,'modelos_compatibles'=>20000,'stock_minimo'=>20,'coste_unitario'=>30] as $campo=>$limite) {
        $datos[$campo]=is_string($_POST[$campo]??null)?trim($_POST[$campo]):'';
        if (mb_strlen($datos[$campo])>$limite) $errores[$campo]='El campo supera la longitud admitida.';
    }
    foreach (['referencia','descripcion','unidad'] as $c) if ($datos[$c]==='') $errores[$c]='Este campo es obligatorio.';
    try {$datos['stock_minimo']=materialEntero($datos['stock_minimo'],'Stock mínimo');} catch (InvalidArgumentException $e) {$errores['stock_minimo']=$e->getMessage();}
    if (!$editar) {try {$datos['stock_actual']=materialEntero($_POST['stock_actual']??'','Stock inicial');} catch (InvalidArgumentException $e) {$errores['stock_actual']=$e->getMessage();}}
    $coste=$datos['coste_unitario'];
    if ($coste!=='' && (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$coste))) $errores['coste_unitario']='Indica un coste positivo con hasta dos decimales.';
    $modelos=array_values(array_unique(array_filter(array_map('trim',preg_split('/\R/',$datos['modelos_compatibles'])))));
    foreach ($modelos as $modelo) if (mb_strlen($modelo)>150) $errores['modelos_compatibles']='Cada modelo debe tener hasta 150 caracteres.';
    if (!$errores) {
        try {
            $nueva=materialImagen($_FILES['imagen_nueva']??[],dirname(__DIR__));
            $elegida=is_string($_POST['imagen_existente']??null)?$_POST['imagen_existente']:'';
            $rutaElegida=null;
            if (!$nueva && $elegida!=='') {
                $base=realpath(dirname(__DIR__).'/uploads/materiales');
                $real=realpath(dirname(__DIR__).'/uploads/materiales/'.basename($elegida));
                if (!preg_match('/\.(jpe?g|png|gif|webp)$/i',$elegida) || !$base || !$real || !str_starts_with($real,$base.DIRECTORY_SEPARATOR) || !is_file($real) || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($real),['image/jpeg','image/png','image/gif','image/webp'],true) || !@getimagesize($real)) throw new InvalidArgumentException('La imagen seleccionada no está disponible.');
                $rutaElegida='uploads/materiales/'.basename($elegida);
            }
            $imagenGuardar=$nueva??$rutaElegida;
            $pdo->beginTransaction();
            if ($editar) $antes=filaAuditoria($pdo,'materiales',$id,true);
            $valores=[$datos['numero_alfil']===''?null:$datos['numero_alfil'],$datos['referencia'],$datos['descripcion'],$datos['categoria'],$datos['unidad'],$datos['stock_minimo'],$datos['ubicacion'],$datos['proveedor'],$coste===''?null:$coste,$datos['notas']];
            if ($editar) {
                // No se escribe stock desde la edición; tampoco se sobrescribe una imagen cambiada por otra sesión.
                $sql='UPDATE materiales SET numero_alfil=?,referencia=?,descripcion=?,categoria=?,unidad=?,stock_minimo=?,ubicacion=?,proveedor=?,coste_unitario=?,notas=?';
                if ($imagenGuardar) {$sql.=',imagen=?';$valores[]=$imagenGuardar;}
                $sql.=' WHERE id=?';$valores[]=$id;
            } else {
                $sql='INSERT INTO materiales (numero_alfil,referencia,descripcion,categoria,unidad,stock_minimo,ubicacion,proveedor,coste_unitario,notas,imagen,stock_actual) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';$valores[]=$imagenGuardar;$valores[]=$datos['stock_actual'];
            }
            $pdo->prepare($sql)->execute($valores);
            if (!$editar) {
                $id=(int)$pdo->lastInsertId();$antes=[];
                if ($datos['stock_actual']>0) $pdo->prepare('INSERT INTO materiales_movimientos (material_id,tipo,cantidad,motivo,usuario,actor_tip,stock_antes,stock_despues) VALUES (?,\'ENTRADA\',?,\'Existencias iniciales\',?,?,0,?)')->execute([$id,$datos['stock_actual'],$_SESSION['tip']??'',$_SESSION['tip']??'',$datos['stock_actual']]);
            }
            $pdo->prepare('DELETE FROM materiales_compatibilidad WHERE material_id=?')->execute([$id]);
            $s=$pdo->prepare('INSERT INTO materiales_compatibilidad (material_id,modelo_impresora) VALUES (?,?)');foreach ($modelos as $modelo) $s->execute([$id,$modelo]);
            auditarFilaActual($pdo,$editar?'EDITAR_MATERIAL':'NUEVO_MATERIAL','materiales',$id,$antes);
            $pdo->commit();
            // Las imágenes anteriores se conservan: pueden estar referenciadas por otras sesiones o materiales.
            $_SESSION['material_flash']='Material guardado.';header('Location: material_ver.php?id='.$id);exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($nueva && is_file(dirname(__DIR__).'/'.$nueva)) unlink(dirname(__DIR__).'/'.$nueva);
            $errores['imagen_nueva']=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar el material. Revisa la preparación del módulo y vuelve a intentarlo.';
            error_log('Material: '.$e->getMessage());
        }
    }
    $mat=array_merge($mat,$datos);
}
materialInicio($editar?'Editar material / fungible':'Nuevo material / fungible',$editar?'edit':'create',$errores);
materialErrores($errores);
if ($editar) echo '<p>Existencias actuales: <strong>'.(int)$mat['stock_actual'].' '.mh($mat['unidad']).'</strong>. <a href="material_movimiento.php?id='.$id.'">Registrar entrada, salida o ajuste</a>.</p>';
?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= mh(materialToken()) ?>">
<div class="row">
<?php
materialCampo('referencia','Referencia',$mat['referencia'],'text','required maxlength="50"');
materialCampo('numero_alfil','Código ALFIL · opcional',$mat['numero_alfil']??'','text','maxlength="50"');
materialCampo('descripcion','Descripción',$mat['descripcion'],'text','required maxlength="255"');
materialCampo('categoria','Categoría',$mat['categoria'],'text','list="categorias-material" maxlength="50"');
materialCampo('unidad','Unidad',$mat['unidad'],'text','required maxlength="20" placeholder="ud, caja, metro…"');
if (!$editar) materialCampo('stock_actual','Existencias iniciales',$mat['stock_actual'],'number','min="0" max="2147483647" required');

materialCampo('stock_minimo','Stock mínimo',$mat['stock_minimo'],'number','min="0" max="2147483647" required');
materialCampo('ubicacion','Ubicación de almacén',$mat['ubicacion'],'text','maxlength="100"');
materialCampo('modelos_compatibles','Modelos compatibles · uno por línea',$mat['modelos_compatibles'],'textarea');
materialCampo('proveedor','Proveedor · opcional',$mat['proveedor'],'text','maxlength="100"');
materialCampo('coste_unitario','Coste unitario (€) · opcional',$mat['coste_unitario'],'number','min="0" step="0.01" max="99999999.99"');
materialCampo('notas','Notas',$mat['notas'],'textarea');
echo '<div class="col-12"><div class="card"><div class="card-body"><div class="row"><div class="col-md-6 mb-3"><label class="form-label" for="imagen-existente">Elegir imagen existente · opcional</label><select class="form-select" name="imagen_existente" id="imagen-existente"><option value="">Conservar actual / sin selección</option>';
foreach (glob(dirname(__DIR__).'/uploads/materiales/*')?:[] as $img) if (preg_match('/\.(jpe?g|png|gif|webp)$/i',$img)) echo '<option value="'.mh(basename($img)).'"'.(($_POST['imagen_existente']??'')===basename($img)?' selected':'').'>'.mh(basename($img)).'</option>';
echo '</select><p class="form-text">Una imagen nueva tiene prioridad sobre esta selección.</p></div>';
materialCampo('imagen_nueva','Imagen · JPG, PNG, GIF o WebP, hasta 5 MB','','file','accept="image/jpeg,image/png,image/gif,image/webp"');
echo '</div><p class="form-text">Vista previa de la imagen. Si no eliges otra se conserva la actual.</p><img id="material-preview" src="'.mh($mat['imagen']?:'assets/favicon.ico').'" data-original="'.mh($mat['imagen']).'" alt="Vista previa del material" class="img-thumbnail" style="max-width:220px;max-height:180px"'.(!$mat['imagen']?' hidden':'').'></div></div></div>';
?>
</div>
<datalist id="categorias-material"><?php foreach ($pdo->query("SELECT DISTINCT categoria FROM materiales WHERE categoria<>'' ORDER BY categoria") as $c): ?><option value="<?= mh($c['categoria']) ?>"><?php endforeach; ?></datalist>
<button class="btn btn-primary" type="submit">Guardar material</button>
<a class="btn btn-outline-secondary" href="<?= $editar?'material_ver.php?id='.$id:'materiales.php' ?>">Cancelar</a>
</form>
<script src="assets/js/materiales_ui.js" defer></script>
<?php materialFin(); ?>
