<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/herramientas_inventario.php';require __DIR__.'/../includes/qr_etiqueta.php';
require __DIR__.'/../includes/cuentas_seguridad.php';
$auth=__DIR__.'/../laptop-loans/app/Models/AuthService.php';if(!is_file($auth))$auth=__DIR__.'/../../laptop-loans/app/Models/AuthService.php';require $auth;
function hiCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$pdo->exec('CREATE TEMPORARY TABLE equipos (id INT PRIMARY KEY,etiqueta VARCHAR(100),numero_alfil VARCHAR(100),numero_serie VARCHAR(100),hostname VARCHAR(100),usuario_asignado VARCHAR(100),marca VARCHAR(100),modelo VARCHAR(100),estado VARCHAR(50))');
$pdo->exec('CREATE TEMPORARY TABLE telefonos LIKE equipos');$pdo->exec('ALTER TABLE telefonos ADD imei VARCHAR(100)');
$pdo->exec('CREATE TEMPORARY TABLE sims (id INT PRIMARY KEY,etiqueta VARCHAR(100),numero_alfil VARCHAR(100),iccid VARCHAR(100),numero VARCHAR(100),numero_corto VARCHAR(100),estado VARCHAR(50))');
$pdo->exec('CREATE TEMPORARY TABLE materiales (id INT PRIMARY KEY,referencia VARCHAR(100),descripcion VARCHAR(255),numero_alfil VARCHAR(100))');
$pdo->exec('CREATE TEMPORARY TABLE telefono_sim (telefono_id INT,sim_id INT,fecha_liberacion DATETIME NULL)');
$pdo->exec('CREATE TEMPORARY TABLE equipo_sim (equipo_id INT,sim_id INT,fecha_liberacion DATETIME NULL)');
$pdo->exec('CREATE TEMPORARY TABLE ips_equipos (equipo_id INT,ip VARCHAR(45),mac VARCHAR(30))');
$pdo->exec("INSERT INTO equipos VALUES (1,'EQUIPO_PRUEBA','ALFIL123','SERIE123','host','TIP123','Marca','Modelo','Activo'); INSERT INTO ips_equipos VALUES (1,'10.52.1.1','AA:BB:CC:DD:EE:FF'); INSERT INTO telefonos(id,etiqueta,imei,usuario_asignado) VALUES(2,'TELPRUEBA','IMEIPRUEBA','TIPMOVIL'); INSERT INTO sims VALUES(3,'SIMPRUEBA','ALSIM','ICCIDPRUEBA','600000000','123','Disponible'); INSERT INTO materiales VALUES(4,'MATPRUEBA','Material de prueba','ALMAT')");
foreach(['ALFIL123','SERIE123','TIP123','10.52.1.1','AA-BB-CC-DD-EE-FF','aabb.ccdd.eeff','IMEIPRUEBA','TIPMOVIL','ICCIDPRUEBA','ALMAT'] as $q)hiCheck(buscarInventario($pdo,$q)['total']===1,'Búsqueda incorrecta: '.$q);
$pdo->exec('INSERT INTO telefono_sim VALUES(2,3,NULL)');hiCheck(buscarInventario($pdo,'TIPMOVIL')['total']===2,'La búsqueda por TIP omite la SIM asignada');
hiCheck(buscarInventario($pdo,'XX%_')['total']===0,'Comodines no escapados');
hiCheck(buscarInventario($pdo,"' OR 1=1 --")['total']===0,'Consulta no parametrizada');
for($i=10;$i<45;$i++)$pdo->exec("INSERT INTO equipos(id,etiqueta) VALUES($i,'PAGINACION $i')");
$r=buscarInventario($pdo,'PAGINACION',2);hiCheck($r['total']===35&&count($r['filas'])===5&&$r['pagina']===2,'Paginación incorrecta');
foreach(json_decode(file_get_contents(__DIR__.'/qr_casos.json'),true,512,JSON_THROW_ON_ERROR) as $caso){$bits='';foreach(qrEtiquetaMatriz($caso['url']) as $fila)foreach($fila as $v)$bits.=$v?'1':'0';hiCheck(hash('sha256',$bits)===$caso['sha256'],'QR distinto de la referencia estándar');}
try{qrEtiquetaMatriz(str_repeat('x',135));throw new RuntimeException('QR largo truncado');}catch(InvalidArgumentException $e){}
$clave='ClaveDePrueba123!';
foreach([hash('sha3-256',$clave),strtoupper(hash('sha3-256',$clave)),password_hash($clave,PASSWORD_DEFAULT)] as $hash){
    hiCheck(verificarClaveInventario($clave,$hash)&&App\Models\AuthService::verifyInventarioPassword($clave,$hash),'Acceso principal/préstamos incompatible');
    hiCheck(!verificarClaveInventario('incorrecta',$hash)&&!App\Models\AuthService::verifyInventarioPassword('incorrecta',$hash),'Contraseña incorrecta admitida');
}
echo "OK: búsqueda por identificadores, MAC, comodines, paginación, QR estándar y claves modernas/heredadas en ambos accesos.\n";
