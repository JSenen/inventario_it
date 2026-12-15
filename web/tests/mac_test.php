<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/mac_mantenimiento.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
function macCheck($v,$msg){if(!$v)throw new RuntimeException($msg);}
foreach(json_decode(file_get_contents(__DIR__.'/mac_casos.json'),true,512,JSON_THROW_ON_ERROR) as $caso){
    try{$r=normalizarMac($caso['entrada']);macCheck(empty($caso['invalida'])&&$r===$caso['esperado'],'Formato aceptado incorrectamente');if($r!==null)macCheck(normalizarMac($r)===$r,'Normalización no idempotente');}
    catch(InvalidArgumentException $e){macCheck(!empty($caso['invalida']),'Formato válido rechazado');}
}
foreach([[],42,false,str_repeat('A',300)] as $v){$rechazada=false;try{normalizarMac($v);}catch(InvalidArgumentException $e){$rechazada=true;}macCheck($rechazada,'Valor no textual admitido');}
require __DIR__.'/../includes/admin_datos.php';$col=['COLUMN_NAME'=>'mac','IS_NULLABLE'=>'YES','CHARACTER_MAXIMUM_LENGTH'=>17,'DATA_TYPE'=>'varchar'];macCheck(datosValor($col,'aa-bb-cc-dd-ee-ff')==='AA:BB:CC:DD:EE:FF','Editor sin normalización');
$pdo->exec('CREATE TEMPORARY TABLE ips_equipos (id INT PRIMARY KEY,equipo_id INT,mac VARCHAR(17)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO ips_equipos VALUES (1,1,'aabbccddeeff'),(2,1,'aa-bb-cc-dd-ee-ff'),(3,2,'AA:BB:CC:DD:EE:FF'),(4,3,NULL),(5,4,'  '),(6,5,'incorrecta')");$_SESSION=['tip'=>'TEST'];
$plan=planNormalizacionMac($pdo);macCheck(count($plan['cambios'])===3&&count($plan['invalidas'])===1&&$plan['correctas']===1,'Análisis incorrecto');
$pdo->exec("UPDATE ips_equipos SET mac='001122334455' WHERE id=2");$fallo=false;try{aplicarNormalizacionMac($pdo,$plan['cambios']);}catch(RuntimeException $e){$fallo=true;}macCheck($fallo&&$pdo->query('SELECT mac FROM ips_equipos WHERE id=1')->fetchColumn()==='aabbccddeeff','Conflicto deja cambios parciales');
$plan=planNormalizacionMac($pdo);macCheck(aplicarNormalizacionMac($pdo,$plan['cambios'])===3,'Normalización incompleta');macCheck(count(planNormalizacionMac($pdo)['cambios'])===0,'Repetir normalización cambia datos');
macCheck($pdo->query('SELECT mac FROM ips_equipos WHERE id=6')->fetchColumn()==='incorrecta','Se modificó una MAC inválida');macCheck((int)$pdo->query('SELECT COUNT(*) FROM ips_equipos')->fetchColumn()===6,'Se eliminaron filas o duplicados');
$pdo->exec("UPDATE ips_equipos SET mac='001122334456' WHERE id=1");$plan=planNormalizacionMac($pdo);$pdo->exec('DROP TEMPORARY TABLE actividad_logs');$pdo->exec('CREATE TEMPORARY TABLE actividad_logs(id INT)');$fallo=false;try{aplicarNormalizacionMac($pdo,$plan['cambios']);}catch(RuntimeException $e){$fallo=true;}
macCheck($fallo&&$pdo->query('SELECT mac FROM ips_equipos WHERE id=1')->fetchColumn()==='001122334456','Fallo de auditoría sin rollback');
echo "OK: formatos, opcionalidad, editor, migración idempotente, conflictos, inválidas conservadas y rollback; tablas temporales.\n";
