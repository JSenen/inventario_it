<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../config.php';require __DIR__.'/../includes/logs_consulta.php';require __DIR__.'/fixtures_logs.php';prepararLogsTemporales($pdo);
function logsCheck($v,string $mensaje): void { if (!$v) throw new RuntimeException($mensaje); }
$pdo->exec('CREATE TEMPORARY TABLE usuarios (id INT PRIMARY KEY, tip VARCHAR(20), rol VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO usuarios VALUES (1,'A00000A','admin'),(2,'B00000B','admin')");
$pdo->exec('CREATE TEMPORARY TABLE departamentos (id INT PRIMARY KEY, nombre VARCHAR(100), descripcion VARCHAR(255), correo VARCHAR(150), extension VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO departamentos VALUES (1,'AUTOMOVILISMO',NULL,NULL,NULL)");
$pdo->exec('CREATE TEMPORARY TABLE actividad_logs_archivo LIKE actividad_logs');
$pdo->exec('CREATE TEMPORARY TABLE directorio_tip_auditoria_archivo LIKE directorio_tip_auditoria');
$pdo->exec('CREATE TEMPORARY TABLE logs_politica (id INT PRIMARY KEY, dias_operacion INT DEFAULT 0, dias_seguridad INT DEFAULT 0) ENGINE=InnoDB');$pdo->exec('INSERT INTO logs_politica VALUES (1,0,0)');
$_SESSION=['usuario_id'=>1,'tip'=>'A00000A'];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['REQUEST_URI']='/firma.php?id=17&token=token_secreto&q=NombrePrivado&email=privado@example.invalid';
$san=logsSanearTexto('password="secreto con espacios" token=TOKEN_ABC; correo=privado@example.invalid');
logsCheck(!str_contains($san,'secreto')&&!str_contains($san,'TOKEN_ABC')&&!str_contains($san,'privado@example.invalid'),'Se filtró un secreto en texto');
$san=logsSanearTexto('{"password":"otra clave con espacios","nombre":"Nombre privado","hash":"HASH_PRIVADO"}');
logsCheck(!str_contains($san,'otra clave')&&!str_contains($san,'Nombre privado')&&!str_contains($san,'HASH_PRIVADO'),'JSON no protegido');
logsCheck(logsRutaSegura($_SERVER['REQUEST_URI'])==='/firma.php?id=17','Ruta retiene query sensible');
ejecutarCatalogoAuditado($pdo,'departamentos',1,'UPDATE departamentos SET nombre=? WHERE id=?',['MATERIAL MOVIL',1],'EDITAR_DEPARTAMENTO');
$fila=$pdo->query('SELECT * FROM actividad_logs LIMIT 1')->fetch(PDO::FETCH_ASSOC);$cambios=json_decode($fila['cambios'],true);
logsCheck($cambios['departamento']['antes']==='AUTOMOVILISMO'&&$cambios['departamento']['despues']==='MATERIAL MOVIL','Faltan valores anteriores y nuevos');
logsCheck(strlen($fila['solicitud_id'])===32&&$fila['ruta']==='/firma.php?id=17','Falta correlación o ruta protegida');
$pdo->beginTransaction();$pdo->exec("UPDATE departamentos SET nombre='CAMBIO CANCELADO' WHERE id=1");
logActividad($pdo,'CAMBIO_EN_TRANSACCION','Prueba', ['entidad'=>'departamentos','entidad_id'=>'1']);$pdo->rollBack();
logsCheck($pdo->query('SELECT nombre FROM departamentos WHERE id=1')->fetchColumn()==='MATERIAL MOVIL','Rollback no conservó la operación');
logsCheck($pdo->query('SELECT COUNT(*) FROM actividad_logs')->fetchColumn()==1,'Evento sobrevivió al rollback');
$pdo->beginTransaction();$rechazado=false;try { ensureActividadLogsSchema($pdo); } catch (LogicException $e) { $rechazado=true; }
logsCheck($rechazado&&$pdo->inTransaction(),'Se permitió DDL o se perdió la transacción');$pdo->rollBack();
logActividad($pdo,'LOGIN_OK','Prueba de acceso',['modulo'=>'AUTH']);auditarDirectorioTip($pdo,'CONSULTAR','C00000C');
$f=logsFiltros(['desde'=>'','hasta'=>'']);$operacion=consultarLogs($pdo,$f,false,false);$seguridad=consultarLogs($pdo,$f,true,false);
logsCheck($operacion['stats']['total']==1&&$seguridad['stats']['total']==2,'Actividad y seguridad mezcladas');
$f=logsFiltros(['desde'=>'2026-01-01','hasta'=>'2026-01-31','q'=>'%']);[$where,$parametros]=logsWhere($f);
logsCheck(!str_contains($where,'DATE(')&&$parametros[':hasta']==='2026-02-01 00:00:00','Filtro temporal no usa intervalos');
logsCheck(consultarLogs($pdo,logsFiltros(['desde'=>'','q'=>'%']),false,false)['stats']['total']==0,'Comodín de búsqueda no escapado');
$pdo->exec("UPDATE actividad_logs SET creado_en=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 100 DAY)");$pdo->exec("UPDATE directorio_tip_auditoria SET creado_en=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 100 DAY)");
logsCheck(array_sum(logsCandidatos($pdo))===0,'Política por defecto archiva');
$pdo->exec('UPDATE logs_politica SET dias_operacion=30,dias_seguridad=60 WHERE id=1');
logsCheck(array_sum(logsCandidatos($pdo))===3,'Recuento de candidatos incorrecto');
$r=archivarLogs($pdo);logsCheck(array_sum($r)===3,'No se archivaron los eventos esperados');
logsCheck($pdo->query('SELECT COUNT(*) FROM actividad_logs_archivo')->fetchColumn()==2&&$pdo->query('SELECT COUNT(*) FROM directorio_tip_auditoria_archivo')->fetchColumn()==1,'Se perdió el histórico archivado');
logsCheck(consultarLogs($pdo,logsFiltros(['desde'=>'']),true,true)['stats']['total']==2,'Archivo de seguridad inaccesible');
logsCheck(array_sum(archivarLogs($pdo))===0,'Archivado duplicado');
// Un archivo con ID repetido provoca rollback completo y deja el activo intacto.
logActividad($pdo,'PRUEBA_ATOMICA','Prueba sin datos reales');$id=(int)$pdo->lastInsertId();$pdo->exec("UPDATE actividad_logs SET creado_en=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 100 DAY) WHERE id=$id");
$pdo->exec("INSERT INTO actividad_logs_archivo SELECT * FROM actividad_logs WHERE id=$id");
try { archivarLogs($pdo);throw new LogicException('Archivo duplicado admitido'); } catch (PDOException $e) { logsCheck((int)$e->errorInfo[1]===1062,'Fallo de archivo distinto del duplicado'); }
logsCheck($pdo->query("SELECT COUNT(*) FROM actividad_logs WHERE id=$id")->fetchColumn()==1,'Archivado fallido descartó el activo');
// Una caída del logger no rompe una consulta; sí cancela un cambio crítico.
$archivo=tempnam(sys_get_temp_dir(),'logs_prueba_');$anterior=ini_get('error_log');ini_set('error_log',$archivo);
try {
    $pdo->exec('DROP TEMPORARY TABLE actividad_logs');
    // La tabla persistente queda oculta con una temporal deliberadamente incompatible.
    $pdo->exec('CREATE TEMPORARY TABLE actividad_logs (incompatible INT) ENGINE=InnoDB');
    logsCheck(logActividad($pdo,'VISTA','token=SECRETO_RESPALDO')===false,'Fallo informativo no controlado');
    $cancelado=false;try { ejecutarCatalogoAuditado($pdo,'departamentos',1,'UPDATE departamentos SET nombre=? WHERE id=?',['CAMBIO SIN AUDITORIA',1],'EDITAR_DEPARTAMENTO'); } catch (RuntimeException $e) { $cancelado=true; }
    logsCheck($cancelado&&!$pdo->inTransaction()&&$pdo->query('SELECT nombre FROM departamentos WHERE id=1')->fetchColumn()==='MATERIAL MOVIL','El guardado auditado no se canceló de forma atómica');
    $pdo->beginTransaction();$pdo->exec("UPDATE departamentos SET nombre='NO CONFIRMAR' WHERE id=1");
    try { logActividad($pdo,'CAMBIO_CRITICO','password=CLAVE_RESPALDO');throw new LogicException('Auditoría crítica omitida'); } catch (RuntimeException $e) { logsCheck($pdo->inTransaction(),'Logger hizo commit implícito');$pdo->rollBack(); }
    $respaldo=file_get_contents($archivo);logsCheck(!str_contains($respaldo,'SECRETO_RESPALDO')&&!str_contains($respaldo,'CLAVE_RESPALDO'),'Respaldo filtró secretos');
    logsCheck($pdo->query('SELECT nombre FROM departamentos WHERE id=1')->fetchColumn()==='MATERIAL MOVIL','Auditoría fallida confirmó el cambio');
} finally { if ($pdo->inTransaction()) $pdo->rollBack();ini_set('error_log',$anterior);unlink($archivo); }
echo "OK: redacción de secretos, cambios antes/después, atomicidad, separación, fechas indexables, archivo íntegro, política desactivada y fallo controlado\n";
