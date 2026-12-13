<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/materiales_servicio.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
$_SESSION=['usuario_id'=>1,'tip'=>'TEST-STOCK'];
if (($argv[1]??'')==='worker') {
    try {materialMovimiento($pdo,(int)$argv[2],'SALIDA',1,'Prueba concurrente','TEST-STOCK');echo 'OK';}
    catch (InvalidArgumentException $e) {echo 'SIN_STOCK';}
    exit;
}
$marca='TEST-'.bin2hex(random_bytes(6));$id=0;$procesos=[];
try {
    $s=$pdo->prepare("INSERT INTO materiales (referencia,descripcion,categoria,unidad,stock_actual,stock_minimo) VALUES (?,'Fixture temporal de concurrencia','PRUEBA','ud',1,0)");$s->execute([$marca]);$id=(int)$pdo->lastInsertId();
    // Mantener la fila bloqueada hasta que ambos procesos estén iniciados.
    $pdo->beginTransaction();$pdo->query('SELECT id FROM materiales WHERE id='.$id.' FOR UPDATE')->fetchColumn();
    for ($i=0;$i<2;$i++) {$pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'worker',(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if (!is_resource($p)) throw new RuntimeException('No se pudo iniciar el trabajador');fclose($pipes[0]);$procesos[]=[$p,$pipes];}
    $pdo->commit();$resultados=[];
    foreach ($procesos as [$p,$pipes]) {$salida=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);if ($code!==0) throw new RuntimeException('Trabajador fallido: '.$error);$resultados[]=trim($salida);}
    sort($resultados);
    $s=$pdo->prepare('SELECT stock_actual FROM materiales WHERE id=?');$s->execute([$id]);$stock=(int)$s->fetchColumn();
    $s=$pdo->prepare('SELECT COUNT(*) FROM materiales_movimientos WHERE material_id=?');$s->execute([$id]);$cuenta=(int)$s->fetchColumn();
    if ($resultados!==['OK','SIN_STOCK'] || $stock!==0 || $cuenta!==1) throw new RuntimeException('La salida concurrente no es atómica.');
    echo "OK: dos salidas simultáneas con una unidad producen un solo movimiento y stock cero.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($id) { $s=$pdo->prepare('DELETE FROM materiales_movimientos WHERE material_id=?');$s->execute([$id]);$s=$pdo->prepare('DELETE FROM materiales WHERE id=? AND referencia=?');$s->execute([$id,$marca]); }
}
