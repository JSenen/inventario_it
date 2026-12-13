<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config.php';
require __DIR__.'/fixtures_logs.php';
prepararLogsTemporales($pdo);
require __DIR__.'/../includes/logger.php';
require __DIR__.'/../includes/plano_red.php';
function planoCheck($valor, string $mensaje): void { if (!$valor) throw new RuntimeException($mensaje); }
function planoError(callable $accion, string $clase): void { try { $accion(); } catch (Throwable $e) { if ($e instanceof $clase) return; throw $e; } throw new RuntimeException('Faltó la validación esperada: '.$clase); }
// Todas las tablas utilizadas son temporales. No lee ni cambia datos reales.
$pdo->exec('CREATE TEMPORARY TABLE usuarios (id INT PRIMARY KEY, rol VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO usuarios VALUES (1,'admin'),(2,'usuario')");
$pdo->exec('CREATE TEMPORARY TABLE equipos (id INT PRIMARY KEY, etiqueta VARCHAR(100), tipo VARCHAR(50), hostname VARCHAR(100), marca VARCHAR(100), modelo VARCHAR(100), ubicacion VARCHAR(100), numero_serie VARCHAR(100)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO equipos VALUES (1,'SW-PRUEBA','SWITCH','switch-ficticio','Marca','Modelo','Zona','SERIE-1'),(2,'RTR-PRUEBA','ROUTER','router-ficticio','Marca','Modelo','Internet','SERIE-2')");
$pdo->exec('CREATE TEMPORARY TABLE ips_equipos (equipo_id INT, ip VARCHAR(45)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO ips_equipos VALUES (1,'10.52.0.10'),(2,'192.0.2.10')");
$pdo->exec('CREATE TEMPORARY TABLE planos_red (tipo VARCHAR(12) PRIMARY KEY, documento LONGTEXT, version INT UNSIGNED DEFAULT 0, actualizado_por INT, actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$pdo->exec("INSERT INTO planos_red (tipo, documento) VALUES ('intranet','{\"nodos\":[],\"enlaces\":[]}'),('internet','{\"nodos\":[],\"enlaces\":[]}')");
$_SESSION=['usuario_id'=>1,'tip'=>'PRUEBA'];
function nodoPrueba(string $id, string $tipo='switch'): array { return ['id'=>$id,'tipo'=>$tipo,'nombre'=>'Elemento ficticio '.$id,'x'=>100,'y'=>100,'equipo_id'=>null,'rack_id'=>null,'ubicacion'=>'Zona','notas'=>'']; }
$rack=nodoPrueba('nRack','rack'); $sw=nodoPrueba('nSwitch');$sw['rack_id']='nRack';$sw['equipo_id']=1;
$router=nodoPrueba('nRouter','router');$router['x']=500;
$enlace=['id'=>'eCable','origen'=>'nSwitch','destino'=>'nRouter','puerto_origen'=>'Gi1/0/24','puerto_destino'=>'LAN 1','medio'=>'fibra','notas'=>'Cable de prueba'];
$doc=['nodos'=>[$rack,$sw,$router],'enlaces'=>[$enlace]];
planoCheck(puedeEditarPlanoRed($pdo,1) && !puedeEditarPlanoRed($pdo,2),'Permisos de edición incorrectos');
planoError(fn()=>guardarPlanoRed($pdo,2,'intranet',0,$doc),DomainException::class);
$guardado=guardarPlanoRed($pdo,1,'intranet',0,$doc);
planoCheck($guardado['version']===1 && count($guardado['documento']['nodos'])===3,'No se guardó el plano');
planoCheck(cargarPlanoRed($pdo,'internet')['version']===0 && cargarPlanoRed($pdo,'internet')['documento']['nodos']===[],'Los planos se mezclaron');
$internet=['nodos'=>[nodoPrueba('nInternet','router')],'enlaces'=>[]];
guardarPlanoRed($pdo,1,'internet',0,$internet);
planoCheck(count(cargarPlanoRed($pdo,'intranet')['documento']['nodos'])===3,'Guardar Internet alteró Intranet');
planoError(fn()=>guardarPlanoRed($pdo,1,'intranet',0,['nodos'=>[],'enlaces'=>[]]),PlanoRedConflicto::class);
planoCheck(cargarPlanoRed($pdo,'intranet')['version']===1,'Una edición antigua sobrescribió el plano');
$mal=$doc;$mal['enlaces'][0]['destino']='nInternet';planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['nodos'][1]['rack_id']='nInternet';planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['nodos'][]=$sw;planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['nodos'][2]['equipo_id']=1;planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['nodos'][0]['x']=8001;planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['nodos'][0]['y']=NAN;planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$otro=$enlace;$otro['id']='eOtro';$mal['enlaces'][]=$otro;planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
$mal=$doc;$mal['enlaces'][0]['destino']='nSwitch';planoError(fn()=>validarDocumentoPlanoRed($mal),InvalidArgumentException::class);
planoError(fn()=>validarTipoPlanoRed('otra'),InvalidArgumentException::class);
planoCheck(count(buscarEquiposPlanoRed($pdo,'10.52.'))===1,'Búsqueda por IP incorrecta');
planoCheck(buscarEquiposPlanoRed($pdo,'%')===[],'Comodín de búsqueda no escapado');
planoCheck(equiposPlanoRed($pdo,[1])[1]['hostname']==='switch-ficticio','Vínculo de inventario no resuelto');
planoCheck(!isset(equiposPlanoRed($pdo,[1])[1]['usuario_asignado']),'Se expuso la identidad del usuario del dispositivo');
$pdo->exec('DELETE FROM equipos WHERE id=1');
planoError(fn()=>guardarPlanoRed($pdo,1,'intranet',1,$doc),InvalidArgumentException::class);
planoCheck(cargarPlanoRed($pdo,'intranet')['version']===1,'Equipo inexistente provocó guardado parcial');
planoCheck($pdo->query('SELECT COUNT(*) FROM actividad_logs')->fetchColumn()==2,'Auditoría de guardado incorrecta');
echo "OK: planos independientes, permisos, puertos, racks, inventario, versiones concurrentes, límites, auditoría y búsqueda literal\n";
