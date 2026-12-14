<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/ubicaciones_activos.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones_fisicas(id INT AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(150),padre_id INT NULL,nivel VARCHAR(20) DEFAULT \'ubicacion\',version INT DEFAULT 1) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE activos_ubicaciones(tipo VARCHAR(12),activo_id INT,fisica_id INT NULL,sap_codigo VARCHAR(100) NULL,fisica_revisada TINYINT DEFAULT 0,sap_revisada TINYINT DEFAULT 0,version INT DEFAULT 1,PRIMARY KEY(tipo,activo_id)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones_tecnicas_sap(codigo VARCHAR(100) PRIMARY KEY,denominacion VARCHAR(255),codigo_superior VARCHAR(100)) ENGINE=InnoDB');
foreach(['equipos','telefonos','sims'] as $t)$pdo->exec("CREATE TEMPORARY TABLE $t(id INT PRIMARY KEY,ubicacion VARCHAR(100),departamento VARCHAR(100),seccion VARCHAR(100)) ENGINE=InnoDB");
$pdo->exec("INSERT INTO equipos VALUES (1,'ZONA','OPERACIONES','GEAS'),(2,'ZONA','APOYO LOGISTICO','TALLER')");
$pdo->exec("INSERT INTO telefonos VALUES (1,'ZONA','OPERACIONES','GEAS')");$pdo->exec("INSERT INTO sims VALUES (1,'ZONA','OPERACIONES','GEAS')");
$pdo->exec("INSERT INTO ubicaciones_tecnicas_sap VALUES ('Z','ZONA',NULL),('O','OPERACIONES','Z'),('G','GEAS','O')");$_SESSION=['usuario_id'=>1,'tip'=>'TEST'];
function ucheck($v,$m){if(!$v)throw new RuntimeException($m);}
function uerror(callable $f){try{$f();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Faltó validación');}
$puerto=uaGuardarNodo($pdo,0,'UNIDAD PORTUARIA BARCELONA',null);$zona=uaGuardarNodo($pdo,0,'ZONA',null);$taller=uaGuardarNodo($pdo,0,'Taller',$zona);
uerror(fn()=>uaGuardarNodo($pdo,$zona,'ZONA',$taller,1));uerror(fn()=>uaGuardarNodo($pdo,0,'Taller',$zona));
$e=uaEstado($pdo,'equipo',1);ucheck(!$e['fisica_revisada']&&!$e['sap_revisada'],'Se asumieron asignaciones heredadas');
uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$e['huella']]],['fisica'=>(string)$puerto,'sap'=>'G']);
$e=uaEstado($pdo,'equipo',1);ucheck((int)$e['fisica_id']===$puerto&&$e['sap_codigo']==='G','GEAS no separado de la ubicación física');
uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$e['huella']]],['fisica'=>(string)$taller,'sap'=>'mantener']);
$e2=uaEstado($pdo,'equipo',1);ucheck($e2['sap_codigo']==='G'&&(int)$e2['fisica_id']===$taller,'Mover físicamente alteró SAP');
uerror(fn()=>uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$e['huella']]],['sap'=>'quitar']));
$telefono=uaEstado($pdo,'telefono',1);$sim=uaEstado($pdo,'sim',1);
uaAplicarLote($pdo,[['tipo'=>'telefono','id'=>1,'huella'=>$telefono['huella']]],['sap'=>'G']);ucheck(!uaEstado($pdo,'sim',1)['sap_revisada'],'Se heredó asignación a SIM');
// El primer cambio debe cancelarse si el segundo activo cambió después de la vista previa.
uerror(fn()=>uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$e2['huella']],['tipo'=>'telefono','id'=>1,'huella'=>$telefono['huella']]],['fisica'=>(string)$puerto]));
ucheck((int)uaEstado($pdo,'equipo',1)['fisica_id']===$taller,'Lote con conflicto se aplicó parcialmente');
uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$e2['huella']]],['sap'=>'quitar']);$e=uaEstado($pdo,'equipo',1);ucheck($e['sap_codigo']===null&&(int)$e['sap_revisada']===1&&(int)$e['fisica_id']===$taller,'Vaciar SAP cambió ubicación física');
uerror(fn()=>uaDestino($pdo,['sap'=>'NO-EXISTE']));uerror(fn()=>uaDestino($pdo,[]));
uaGuardarNodo($pdo,$puerto,'Unidad Portuaria de Barcelona',null,1);uerror(fn()=>uaGuardarNodo($pdo,$puerto,'Nombre obsoleto',null,1));
ucheck($pdo->query('SELECT ubicacion FROM equipos WHERE id=1')->fetchColumn()==='ZONA','Se sobrescribió la organización original');
require __DIR__.'/../includes/ubicaciones_activos_ui.php';
$_SESSION['rol']='admin';$_SESSION['ua_csrf']='token-prueba';
$GLOBALS['ua_estado_inicial']=uaEstado($pdo,'equipo',1);
$_POST=['ua_csrf'=>'token-prueba','ua_huella'=>$GLOBALS['ua_estado_inicial']['huella'],'ua_fisica'=>(string)$puerto,'ua_sap'=>'mantener'];
$pdo->beginTransaction();$pdo->exec("UPDATE equipos SET departamento='GEAS LOCAL' WHERE id=1");uaGuardarFormulario($pdo,'equipo',1);$pdo->commit();
ucheck((int)uaEstado($pdo,'equipo',1)['fisica_id']===$puerto,'La edición normal no conserva las ubicaciones');
$GLOBALS['ua_estado_inicial']=uaEstado($pdo,'equipo',1);$_POST['ua_huella']=$GLOBALS['ua_estado_inicial']['huella'];
uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$GLOBALS['ua_estado_inicial']['huella']]],['fisica'=>(string)$taller]);
$pdo->beginTransaction();$pdo->exec("UPDATE equipos SET departamento='NO GUARDAR' WHERE id=1");uerror(fn()=>uaGuardarFormulario($pdo,'equipo',1));$pdo->rollBack();
ucheck($pdo->query('SELECT departamento FROM equipos WHERE id=1')->fetchColumn()==='GEAS LOCAL','Conflicto de ubicación no cancela edición');
$_POST['ua_csrf']='incorrecto';$pdo->beginTransaction();uerror(fn()=>uaGuardarFormulario($pdo,'equipo',1));$pdo->rollBack();
$catalogoHuella=hash('sha256',json_encode(uaCatalogos($pdo),JSON_THROW_ON_ERROR));
uaGuardarNodo($pdo,$zona,'ZONA física',null,1);$fresco=uaEstado($pdo,'equipo',1);
uerror(fn()=>uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$fresco['huella']]],['sap'=>'G'],$catalogoHuella));
$catalogoHuella=hash('sha256',json_encode(uaCatalogos($pdo),JSON_THROW_ON_ERROR));
uaAplicarLote($pdo,[['tipo'=>'equipo','id'=>1,'huella'=>$fresco['huella']]],['sap'=>'G'],$catalogoHuella);
ucheck(uaEstado($pdo,'equipo',1)['sap_codigo']==='G','Lote con catálogo vigente rechazado');
echo "OK: GEAS físico/SAP independientes, pendientes, movimientos, aislamiento SIM, ciclos, nombres, versiones, borrado de asignación y rollback del lote.\n";
