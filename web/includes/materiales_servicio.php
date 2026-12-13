<?php
require_once __DIR__.'/logger.php';
function materialEntero($valor, string $campo, int $min=0): int {
    $n=filter_var($valor,FILTER_VALIDATE_INT);
    if ($n===false || $n<$min || $n>2147483647) throw new InvalidArgumentException("$campo debe ser un entero entre $min y 2147483647.");
    return $n;
}
function materialMovimiento(PDO $pdo,int $id,string $tipo,int $cantidad,string $motivo,string $actor,string $destinatario='',string $notas='',?int $equipo=null,?int $esperado=null): void {
    if (!in_array($tipo,['ENTRADA','SALIDA','AJUSTE'],true)) throw new InvalidArgumentException('Tipo de movimiento no válido.');
    materialEntero($cantidad,'Cantidad',$tipo==='AJUSTE'?0:1);
    if (trim($motivo)==='' || mb_strlen($motivo)>245) throw new InvalidArgumentException('Indica un motivo de hasta 245 caracteres.');
    if (mb_strlen($destinatario)>100) throw new InvalidArgumentException('La TIP destinataria es demasiado larga.');
    $pdo->beginTransaction();
    try {
        $antes=filaAuditoria($pdo,'materiales',$id,true);
        if (!$antes) throw new InvalidArgumentException('El material ya no está disponible.');
        $stock=(int)$antes['stock_actual'];
        if ($tipo==='AJUSTE' && $esperado!==$stock) throw new InvalidArgumentException('Las existencias han cambiado. Recarga la ficha antes de ajustar.');
        $nuevo=$tipo==='AJUSTE'?$cantidad:$stock+($tipo==='ENTRADA'?$cantidad:-$cantidad);
        if ($nuevo<0) throw new InvalidArgumentException('No hay existencias suficientes para esta salida.');
        if ($nuevo>2147483647) throw new InvalidArgumentException('La cantidad supera el límite de existencias.');
        $delta=$nuevo-$stock;
        if ($delta===0) throw new InvalidArgumentException('El ajuste no cambia las existencias.');
        if ($equipo!==null) { $s=$pdo->prepare('SELECT id FROM equipos WHERE id=?');$s->execute([$equipo]);if (!$s->fetchColumn()) throw new InvalidArgumentException('El equipo seleccionado no existe.'); }
        $s=$pdo->prepare('UPDATE materiales SET stock_actual=? WHERE id=?');$s->execute([$nuevo,$id]);
        $s=$pdo->prepare('INSERT INTO materiales_movimientos (material_id,tipo,cantidad,motivo,usuario,notas,equipo_id,actor_tip,destinatario_tip,stock_antes,stock_despues) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $s->execute([$id,$delta>0?'ENTRADA':'SALIDA',abs($delta),($tipo==='AJUSTE'?'[AJUSTE] ':'').$motivo,$actor,$notas,$equipo,$actor,$destinatario,$stock,$nuevo]);
        auditarFilaActual($pdo,$tipo==='AJUSTE'?'AJUSTE_STOCK':'MOVIMIENTO_STOCK','materiales',$id,$antes);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
function materialImagen(array $archivo,string $raiz): ?string {
    $error=$archivo['error']??UPLOAD_ERR_NO_FILE;
    if ($error===UPLOAD_ERR_NO_FILE) return null;
    if ($error!==UPLOAD_ERR_OK) throw new InvalidArgumentException('No se pudo recibir la imagen.');
    if (($archivo['size']??0)>5*1024*1024) throw new InvalidArgumentException('La imagen debe ocupar como máximo 5 MB.');
    $tmp=$archivo['tmp_name']??'';
    $info=@getimagesize($tmp);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
    if (!$info || !isset($ext[$mime]) || ($info['mime']??'')!==$mime || $info[0]>12000 || $info[1]>12000) throw new InvalidArgumentException('Selecciona una imagen JPG, PNG, GIF o WebP válida, de hasta 12000 píxeles por lado.');
    $dir=$raiz.'/uploads/materiales';
    if (!is_dir($dir) && !mkdir($dir,0775,true)) throw new RuntimeException('No se pudo preparar la carpeta de imágenes.');
    $ruta='uploads/materiales/'.bin2hex(random_bytes(16)).'.'.$ext[$mime];
    if (!move_uploaded_file($tmp,$raiz.'/'.$ruta)) throw new RuntimeException('No se pudo guardar la imagen.');
    return $ruta;
}
