<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/ubicaciones_importacion.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones (id INT PRIMARY KEY,nombre VARCHAR(150)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones_fisicas (id INT AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(150),padre_id INT NULL,nivel VARCHAR(20) DEFAULT \'ubicacion\',version INT DEFAULT 1) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE activos_ubicaciones(tipo VARCHAR(12),activo_id INT,fisica_id INT NULL,sap_codigo VARCHAR(100) NULL,fisica_revisada TINYINT DEFAULT 0,sap_revisada TINYINT DEFAULT 0,version INT DEFAULT 1,PRIMARY KEY(tipo,activo_id)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones_tecnicas_sap(codigo VARCHAR(100) PRIMARY KEY,denominacion VARCHAR(255),codigo_superior VARCHAR(100)) ENGINE=InnoDB');
foreach(['equipos','telefonos'] as $t)$pdo->exec("CREATE TEMPORARY TABLE $t(id INT PRIMARY KEY,ubicacion VARCHAR(100),departamento VARCHAR(100),seccion_id INT NULL,seccion VARCHAR(100) NULL) ENGINE=InnoDB");
$pdo->exec('CREATE TEMPORARY TABLE secciones(id INT PRIMARY KEY,nombre VARCHAR(150)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE ramas_locales(ubicacion VARCHAR(100),departamento VARCHAR(100),seccion VARCHAR(150)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO ubicaciones VALUES (1,'Puerto'),(2,' PUERTO '),(3,'ZONA'),(4,'Solo catálogo')");
$pdo->exec("INSERT INTO equipos(id,ubicacion,departamento) VALUES (1,'Puerto','GEAS'),(2,'PUERTO','OTRA UNIDAD'),(3,' Puerto ','GEAS'),(4,'Sin catálogo','GEAS')");
$pdo->exec("INSERT INTO telefonos(id,ubicacion,departamento) VALUES (1,'Aeropuerto','OPERACIONES')");
$pdo->exec("INSERT INTO ubicaciones_tecnicas_sap VALUES ('G','GEAS',NULL)");$_SESSION=['usuario_id'=>1,'tip'=>'TEST'];
function icheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function ierror(callable $fn){try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Propuesta no válida aceptada');}
$previa=uaGuardarNodo($pdo,0,'Física ya revisada',null);
$pdo->exec("INSERT INTO activos_ubicaciones VALUES ('equipo',1,NULL,'G',0,1,1),('equipo',2,$previa,'G',1,1,1)");
function candidatosPorNombre(PDO $pdo):array{$r=[];foreach(uaCandidatas($pdo) as $g)$r[uaNormalizarNombre($g['nombre'])]=$g;return $r;}
$c=candidatosPorNombre($pdo);icheck(count($c)===5&&$c['PUERTO']['total']===3&&$c['PUERTO']['pendientes']===2&&$c['PUERTO']['revisados']===1,'Origen o variantes incorrectos');icheck($c['SOLO CATÁLOGO']['total']===0,'Falta ubicación sin activos');
$sol=fn($clave,$nombre,$destino='')=>['clave'=>$clave,'nombre'=>$nombre,'destino'=>$destino,'padre'=>''];
$plan=uaPlanImportacion($pdo,[$sol($c['ZONA']['clave'],'Zona física')],false);$r=uaAplicarImportacion($pdo,$plan);icheck($r===['creadas'=>1,'asignados'=>0],'Incorporación solo de nombres altera activos');
$plan=uaPlanImportacion($pdo,[$sol($c['PUERTO']['clave'],'Puerto común'),$sol($c['SIN CATÁLOGO']['clave'],'Puerto común')],true);
icheck($plan['activos']===3,'No se excluyen revisados');$r=uaAplicarImportacion($pdo,$plan);icheck($r===['creadas'=>1,'asignados'=>3],'No se agruparon destinos iguales');
$e1=uaEstado($pdo,'equipo',1);$e3=uaEstado($pdo,'equipo',3);$e4=uaEstado($pdo,'equipo',4);icheck($e1['fisica_id']===$e3['fisica_id']&&$e3['fisica_id']===$e4['fisica_id']&&$e1['sap_codigo']==='G','Asignación física alteró SAP o agrupó mal');icheck((int)uaEstado($pdo,'equipo',2)['fisica_id']===$previa,'Se movió un activo revisado');
icheck($pdo->query('SELECT ubicacion FROM equipos WHERE id=1')->fetchColumn()==='Puerto','Se cambió el valor original');
$c=candidatosPorNombre($pdo);$plan=uaPlanImportacion($pdo,[$sol($c['PUERTO']['clave'],'Puerto común')],true);$r=uaAplicarImportacion($pdo,$plan);icheck($r===['creadas'=>0,'asignados'=>0],'Repetir importación duplica datos');
$plan=uaPlanImportacion($pdo,[$sol($c['AEROPUERTO']['clave'],'Nueva ubicación')],true);$pdo->exec("UPDATE telefonos SET departamento='CAMBIADO' WHERE id=1");ierror(fn()=>uaAplicarImportacion($pdo,$plan));icheck((int)$pdo->query("SELECT COUNT(*) FROM ubicaciones_fisicas WHERE nombre='Nueva ubicación'")->fetchColumn()===0,'Conflicto deja ubicación creada');
$c=candidatosPorNombre($pdo);$plan=uaPlanImportacion($pdo,[$sol($c['AEROPUERTO']['clave'],'Destino obsoleto')],false);uaGuardarNodo($pdo,0,'Cambio en árbol',null);ierror(fn()=>uaAplicarImportacion($pdo,$plan));
ierror(fn()=>uaPlanImportacion($pdo,[],true));ierror(fn()=>uaPlanImportacion($pdo,[$sol('incorrecta','Sin origen')],false));
$ins=$pdo->prepare("INSERT INTO equipos(id,ubicacion,departamento) VALUES (?,'Masivo','PRUEBA')");for($i=1000;$i<1501;$i++)$ins->execute([$i]);
$masivo=candidatosPorNombre($pdo)['MASIVO'];ierror(fn()=>uaPlanImportacion($pdo,[$sol($masivo['clave'],'Lugar masivo')],true));
$soloNombres=uaPlanImportacion($pdo,[$sol($masivo['clave'],'Lugar masivo')],false);icheck($soloNombres['activos']===0,'No se permite recuperar nombre de una ubicación masiva');
// Crear bajo superior existente y luego reutilizar un destino explícito.
$plan=uaPlanImportacion($pdo,[$sol($c['SOLO CATÁLOGO']['clave'],'Nombre irrelevante',(string)$previa)],false);$r=uaAplicarImportacion($pdo,$plan);icheck($r['creadas']===0,'Destino explícito duplicado');
$plan=uaPlanImportacion($pdo,[['clave'=>$c['SOLO CATÁLOGO']['clave'],'nombre'=>'Dependencia','destino'=>'','padre'=>(string)$previa]],false);$r=uaAplicarImportacion($pdo,$plan);icheck($r['creadas']===1,'No se crea bajo superior');
// Ubicación -> departamento -> sección, incluidos homónimos y ramas sin activos.
$pdo->exec("INSERT INTO secciones VALUES (1,'PLANA MAYOR OPERACIONES'),(2,'SECRETARÍA')");
$pdo->exec("INSERT INTO equipos(id,ubicacion,departamento,seccion_id) VALUES (5,'ZONA','MANDO OPERACIONES',1),(6,'ZONA','OTRO DEPARTAMENTO',2),(7,'ZONA','MANDO OPERACIONES',2)");
$pdo->exec("INSERT INTO ramas_locales VALUES ('ZONA','MANDO OPERACIONES','SECCIÓN SIN ACTIVOS')");
$c=candidatosPorNombre($pdo);$plan=uaPlanImportacion($pdo,[$sol($c['ZONA']['clave'],'Zona física')],true,true);
icheck(count($plan['filas'][0]['ramas'])===4,'Faltan ramas locales en la propuesta');
$r=uaAplicarImportacion($pdo,$plan);icheck($r['asignados']===3&&$r['creadas']===6,'Jerarquía no recuperada');
$nodos=uaCatalogos($pdo)['fisicas'];$map=array_column($nodos,null,'id');$asig=uaEstado($pdo,'equipo',5);$sec=$map[$asig['fisica_id']];$dep=$map[$sec['padre_id']];$sede=$map[$dep['padre_id']];
icheck($sec['nivel']==='seccion'&&$sec['nombre']==='PLANA MAYOR OPERACIONES'&&$dep['nivel']==='departamento'&&$dep['nombre']==='MANDO OPERACIONES'&&$sede['nivel']==='ubicacion','Padres o tipos incorrectos');
icheck(uaRuta($nodos,$asig['fisica_id'])==='Zona física → MANDO OPERACIONES → PLANA MAYOR OPERACIONES','Ruta jerárquica incorrecta');
icheck(uaEstado($pdo,'equipo',6)['fisica_id']!==uaEstado($pdo,'equipo',7)['fisica_id'],'Se fusionaron secciones homónimas de departamentos distintos');
ierror(fn()=>uaGuardarNodo($pdo,0,'Sección sin departamento',(int)$sede['id'],null,'seccion'));
ierror(fn()=>uaGuardarNodo($pdo,0,'Departamento sin ubicación',null,null,'departamento'));
ierror(fn()=>uaGuardarNodo($pdo,(int)$dep['id'],$dep['nombre'],(int)$sede['id'],1,'ubicacion'));
uaGuardarNodo($pdo,(int)$dep['id'],$dep['nombre'],$previa,1,'departamento');
icheck(uaEstado($pdo,'equipo',5)['fisica_id']===$asig['fisica_id']&&uaRuta(uaCatalogos($pdo)['fisicas'],$asig['fisica_id'])==='Física ya revisada → MANDO OPERACIONES → PLANA MAYOR OPERACIONES','Trasladar departamento perdió sus secciones o activos');
$plan=uaPlanImportacion($pdo,[$sol($c['AEROPUERTO']['clave'],'No debe quedar')],true);$cuenta=(int)$pdo->query('SELECT COUNT(*) FROM ubicaciones_fisicas')->fetchColumn();
$pdo->exec('DROP TEMPORARY TABLE actividad_logs');$pdo->exec('CREATE TEMPORARY TABLE actividad_logs(id INT)');$fallo=false;try{uaAplicarImportacion($pdo,$plan);}catch(RuntimeException $e){$fallo=true;}
icheck($fallo&&(int)$pdo->query('SELECT COUNT(*) FROM ubicaciones_fisicas')->fetchColumn()===$cuenta&&!uaEstado($pdo,'telefono',1)['fisica_revisada'],'El fallo de auditoría dejó datos parciales');
echo "OK: catálogo y valores usados, variantes, agrupación, renombrado, superiores, destinos existentes, revisión física conservada, SAP intacto, conflictos e importación atómica; tablas temporales.\n";
