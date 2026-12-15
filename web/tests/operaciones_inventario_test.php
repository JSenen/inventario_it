<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/operaciones_inventario.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
$_SESSION=['usuario_id'=>1,'tip'=>'TEST'];
$pdo->exec('CREATE TEMPORARY TABLE redes (id INT PRIMARY KEY) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE ips_equipos (id INT AUTO_INCREMENT PRIMARY KEY,red_id INT,ip VARCHAR(45),equipo_id INT NULL,estado VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE equipos (id INT PRIMARY KEY,tipo VARCHAR(50),estado VARCHAR(50),usuario_asignado VARCHAR(50),departamento VARCHAR(50),ubicacion VARCHAR(50),seccion_id INT NULL) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE pc_monitores (id_pc INT,id_monitor INT) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE activos_ubicaciones (tipo VARCHAR(12),activo_id INT,fisica_id INT NULL,fisica_revisada INT,sap_codigo VARCHAR(100),sap_revisada INT,version INT) ENGINE=InnoDB');
function oiCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function oiRechaza(callable $fn){try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Operación no válida admitida.');}
$pdo->exec("INSERT INTO redes VALUES(1); INSERT INTO ips_equipos (red_id,ip,equipo_id,estado) VALUES(1,'10.0.0.1',99,'USADA'),(1,'10.0.0.2',NULL,'USADA'),(1,'10.0.0.3',99,'RESERVADA')");
foreach(['10.0.0.1','10.0.0.2','10.0.0.3'] as $ip)oiRechaza(fn()=>reservarIpInventario($pdo,1,$ip));
oiCheck((int)$pdo->query("SELECT equipo_id FROM ips_equipos WHERE ip='10.0.0.1'")->fetchColumn()===99,'Reserva ocupada desvincula equipo');
reservarIpInventario($pdo,1,'10.0.0.4');reservarIpInventario($pdo,1,'10.0.0.4');
oiCheck((int)$pdo->query("SELECT COUNT(*) FROM ips_equipos WHERE ip='10.0.0.4'")->fetchColumn()===1,'Reserva repetida duplica IP');
oiRechaza(fn()=>reservarIpInventario($pdo,8,'10.0.0.5'));
$pdo->exec("INSERT INTO equipos VALUES(2,'MONITOR','Activo','TIP','DEP','ZONA',1); INSERT INTO pc_monitores VALUES(1,2); INSERT INTO activos_ubicaciones VALUES('equipo',2,1,1,'SAP1',1,3)");
oiRechaza(fn()=>desvincularMonitorInventario($pdo,2,9));
desvincularMonitorInventario($pdo,2,1);
$m=$pdo->query('SELECT * FROM equipos WHERE id=2')->fetch(PDO::FETCH_ASSOC);$u=$pdo->query('SELECT * FROM activos_ubicaciones')->fetch(PDO::FETCH_ASSOC);
oiCheck($m['estado']==='Almacén'&&$m['usuario_asignado']===null,'Destino de monitor incorrecto');
oiCheck($u['fisica_id']===null&&(int)$u['fisica_revisada']===0&&$u['sap_codigo']==='SAP1'&&(int)$u['version']===4,'Ubicación o SAP de monitor incorrectos');
oiCheck((int)$pdo->query('SELECT COUNT(*) FROM pc_monitores')->fetchColumn()===0,'Relación de monitor no eliminada');
// Fuerza fallo del último paso: todos los cambios anteriores deben deshacerse.
$pdo->exec("INSERT INTO equipos VALUES(3,'MONITOR','Activo','TIP','DEP','ZONA',1); INSERT INTO pc_monitores VALUES(1,3)");
$pdo->exec("ALTER TABLE actividad_logs ADD CONSTRAINT impedir_monitor CHECK (accion<>'MONITOR_A_ALMACEN' OR entidad_id<>'3')");
$fallo=false;try{desvincularMonitorInventario($pdo,3,1);}catch(RuntimeException $e){$fallo=$e->getPrevious() instanceof PDOException;}oiCheck($fallo,'Fallo de auditoría no propagado');
oiCheck($pdo->query('SELECT estado FROM equipos WHERE id=3')->fetchColumn()==='Activo'&&(int)$pdo->query('SELECT COUNT(*) FROM pc_monitores WHERE id_monitor=3')->fetchColumn()===1,'Desvinculación parcial tras fallo');
echo "OK: IP ocupada protegida, reserva repetida, monitor a Almacén, SAP conservado y rollback completo; tablas temporales.\n";
