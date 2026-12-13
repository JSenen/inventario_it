<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/materiales_servicio.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
$pdo->exec('CREATE TEMPORARY TABLE materiales (id INT PRIMARY KEY, referencia VARCHAR(50),descripcion VARCHAR(255),categoria VARCHAR(50),unidad VARCHAR(20),stock_actual INT,stock_minimo INT,ubicacion VARCHAR(100),coste_unitario DECIMAL(10,2),notas TEXT) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE materiales_movimientos (id INT AUTO_INCREMENT PRIMARY KEY,material_id INT,tipo VARCHAR(10),cantidad INT,motivo VARCHAR(255),usuario VARCHAR(100),notas TEXT,equipo_id INT,actor_tip VARCHAR(100),destinatario_tip VARCHAR(100),stock_antes INT,stock_despues INT) ENGINE=InnoDB');
$pdo->exec("INSERT INTO materiales (id,referencia,descripcion,categoria,unidad,stock_actual,stock_minimo) VALUES (1,'PRUEBA','Prueba temporal','Prueba','ud',2,1)");
$_SESSION=['usuario_id'=>1,'tip'=>'TEST'];
function mcheck($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
function rechaza(callable $fn) {try {$fn();} catch (InvalidArgumentException $e) {return;}throw new RuntimeException('Operación inválida admitida.');}
rechaza(fn()=>materialMovimiento($pdo,1,'SALIDA',3,'Prueba','TEST'));
mcheck((int)$pdo->query('SELECT stock_actual FROM materiales WHERE id=1')->fetchColumn()===2,'Salida excesiva cambia stock');
mcheck((int)$pdo->query('SELECT COUNT(*) FROM materiales_movimientos')->fetchColumn()===0,'Salida fallida deja movimiento');
materialMovimiento($pdo,1,'SALIDA',1,'Prueba','TEST','DESTINO');materialMovimiento($pdo,1,'SALIDA',1,'Prueba','TEST');
rechaza(fn()=>materialMovimiento($pdo,1,'SALIDA',1,'Prueba','TEST'));
materialMovimiento($pdo,1,'ENTRADA',4,'Compra','TEST');
rechaza(fn()=>materialMovimiento($pdo,1,'AJUSTE',7,'Recuento','TEST','','',null,0));
materialMovimiento($pdo,1,'AJUSTE',2,'Recuento','TEST','','',null,4);
$r=$pdo->query('SELECT * FROM materiales_movimientos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
mcheck(count($r)===4 && $r[0]['stock_antes']==2 && $r[0]['stock_despues']==1 && $r[0]['actor_tip']==='TEST' && $r[0]['destinatario_tip']==='DESTINO','Trazabilidad incorrecta');
mcheck($r[3]['stock_antes']==4 && $r[3]['stock_despues']==2 && str_starts_with($r[3]['motivo'],'[AJUSTE]'),'Ajuste sin trazabilidad');
foreach (['-1','1.5','texto','2147483648'] as $v) rechaza(fn()=>materialEntero($v,'Cantidad'));
$tmp=tempnam(sys_get_temp_dir(),'material-imagen-');file_put_contents($tmp,'<?php echo "no es una imagen";');
try {
    rechaza(fn()=>materialImagen(['error'=>UPLOAD_ERR_OK,'size'=>40,'tmp_name'=>$tmp],dirname(__DIR__)));
    rechaza(fn()=>materialImagen(['error'=>UPLOAD_ERR_OK,'size'=>6*1024*1024,'tmp_name'=>$tmp],dirname(__DIR__)));
    mcheck(materialImagen(['error'=>UPLOAD_ERR_NO_FILE],dirname(__DIR__))===null,'Imagen opcional rechazada');
} finally {unlink($tmp);}
// Un fallo de auditoría debe cancelar stock y movimiento.
$pdo->exec('DROP TEMPORARY TABLE actividad_logs');$pdo->exec('CREATE TEMPORARY TABLE actividad_logs (id INT)');
$fallo=false;try {materialMovimiento($pdo,1,'ENTRADA',1,'Prueba rollback','TEST');} catch (RuntimeException $e) {$fallo=true;}mcheck($fallo,'Fallo de auditoría admitido');
mcheck((int)$pdo->query('SELECT stock_actual FROM materiales WHERE id=1')->fetchColumn()===2 && (int)$pdo->query('SELECT COUNT(*) FROM materiales_movimientos')->fetchColumn()===4,'Rollback incompleto');
echo "OK: salidas sin stock, cantidades inválidas, ajuste obsoleto, trazabilidad y rollback; tablas temporales.\n";
