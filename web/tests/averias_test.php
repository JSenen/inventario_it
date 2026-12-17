<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Todas las entidades y la auditoría se sustituyen por tablas TEMPORARY de esta conexión.
require __DIR__.'/../config.php';
require __DIR__.'/../includes/averias.php';
require __DIR__.'/fixtures_logs.php';
prepararLogsTemporales($pdo);
$_SESSION=['usuario_id'=>1,'tip'=>'TEST_AVERIA'];
$pdo->exec("CREATE TEMPORARY TABLE equipos (id INT PRIMARY KEY,estado VARCHAR(50),fecha_baja DATETIME NULL,etiqueta VARCHAR(100),hostname VARCHAR(100),numero_serie VARCHAR(100),tipo VARCHAR(100),marca VARCHAR(100),modelo VARCHAR(100),imagen TEXT,usuario_asignado VARCHAR(100),departamento VARCHAR(100),ubicacion VARCHAR(100)) ENGINE=InnoDB");
$pdo->exec("CREATE TEMPORARY TABLE averias (id INT AUTO_INCREMENT PRIMARY KEY,equipo_id INT NOT NULL,tipo_averia VARCHAR(100) NOT NULL,num_asunto VARCHAR(50) NOT NULL,descripcion TEXT,empresa_ext VARCHAR(100),fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,fecha_cierre DATETIME NULL,solucion_aplicada TEXT,estado VARCHAR(20) DEFAULT 'ABIERTA') ENGINE=InnoDB");
$pdo->exec("CREATE TEMPORARY TABLE averias_control (averia_id INT PRIMARY KEY,fase VARCHAR(20) DEFAULT 'ABIERTA',gestion VARCHAR(10),prioridad VARCHAR(10) DEFAULT 'NORMAL',responsable VARCHAR(100) DEFAULT '',proxima_revision DATE NULL,version INT DEFAULT 1,actualizada_en DATETIME DEFAULT CURRENT_TIMESTAMP,actualizada_por VARCHAR(100) DEFAULT '') ENGINE=InnoDB");
$actuacionesSql="CREATE TEMPORARY TABLE averias_actuaciones (id BIGINT AUTO_INCREMENT PRIMARY KEY,averia_id INT,tipo VARCHAR(30),texto TEXT,autor VARCHAR(100),fecha DATETIME DEFAULT CURRENT_TIMESTAMP,cambios LONGTEXT) ENGINE=InnoDB";
$pdo->exec($actuacionesSql);
$pdo->exec('CREATE TEMPORARY TABLE ips_equipos (id INT PRIMARY KEY,equipo_id INT,ip VARCHAR(45),es_principal INT) ENGINE=InnoDB');
$pdo->exec("INSERT INTO equipos(id,estado,etiqueta,hostname) VALUES(7,'Activo','EQ-FICTICIO','HOST-FICTICIO'),(8,'Almacén','OTRO','OTRO'),(9,'Baja definitiva','BAJA','BAJA'),(10,'Activo','TERCERO','TERCERO')");
function avCheck($ok,string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function avRechaza(callable $fn): void { try { $fn(); } catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Se ha admitido una operación no válida.'); }
function avValor(PDO $pdo,string $sql): mixed { return $pdo->query($sql)->fetchColumn(); }
$datos=['tipo_averia'=>'No arranca','descripcion'=>'Prueba ficticia','gestion'=>'EXTERNA','num_asunto'=>'RAU-123','empresa_ext'=>'Taller ficticio','prioridad'=>'ALTA','responsable'=>'TIP-TEST','proxima_revision'=>'2024-02-29'];
avRechaza(fn()=>avAbrir($pdo,999,$datos));
avRechaza(fn()=>avAbrir($pdo,9,$datos));
avRechaza(fn()=>avValidarDatos($datos+['fase'=>'CERRADA']));
avRechaza(fn()=>avValidarDatos(array_replace($datos,['proxima_revision'=>'2025-02-29'])));
avRechaza(fn()=>avValidarDatos(array_replace($datos,['tipo_averia'=>str_repeat('ñ',101)])));
$id=avAbrir($pdo,7,$datos); $a=avObtener($pdo,$id);
avCheck($id!==7,'El fixture debe distinguir ID avería e ID equipo.');
avCheck($a['id']===$id && (int)$a['equipo_id']===7,'La ficha mezcla los identificadores.');
avCheck($a['equipo_estado']==='Averiado','La apertura no marca el equipo averiado.');
avCheck($a['gestion']==='EXTERNA' && $a['prioridad']==='ALTA','No se guardó el seguimiento.');
avCheck((int)avValor($pdo,'SELECT COUNT(*) FROM averias_actuaciones')===1,'Falta la actuación inicial.');
avRechaza(fn()=>avAbrir($pdo,7,$datos));
avRechaza(fn()=>avCerrar($pdo,$id,(int)$a['version'],'','Activo'));
avRechaza(fn()=>avCerrar($pdo,$id,(int)$a['version'],'Solución',''));
avRechaza(fn()=>avCerrar($pdo,$id,(int)$a['version'],'Solución','NO_VALIDO'));
avRechaza(fn()=>avGuardar($pdo,$id,0,$datos,'No sobrescribir'));
$datos['fase']='EN_REPARACION';
avGuardar($pdo,$id,(int)$a['version'],$datos,'Se comprueba la alimentación.');
avRechaza(fn()=>avGuardar($pdo,$id,(int)$a['version'],$datos,'Formulario antiguo'));
$a=avObtener($pdo,$id); avCheck($a['fase']==='EN_REPARACION','No cambia la fase.');
avRechaza(fn()=>avGuardar($pdo,$id,(int)$a['version'],$datos));
$pdo->beginTransaction();
avRechaza(fn()=>avValidarCambioEquipo($pdo,7,'Activo'));
$pdo->rollBack();
$pdo->beginTransaction();
avRechaza(fn()=>avSincronizarEquipo($pdo,7,$datos,$id,(int)$a['version']-1));
$pdo->rollBack();
$antes=(int)avValor($pdo,'SELECT COUNT(*) FROM averias_actuaciones');
$pdo->beginTransaction(); avSincronizarEquipo($pdo,7,$datos,$id,(int)$a['version']); $pdo->commit();
avCheck((int)avValor($pdo,'SELECT COUNT(*) FROM averias_actuaciones')===$antes,'Guardar el equipo sin cambios inventa actuaciones.');
avCerrar($pdo,$id,(int)$a['version'],'Sustituida la fuente de alimentación.','Almacén');
$a=avObtener($pdo,$id);
avCheck($a['estado']==='CERRADA' && $a['equipo_estado']==='Almacén','El cierre impone Activo o no cierra.');
avCheck($a['fecha_cierre'] && $a['solucion_aplicada'] && $a['proxima_revision']===null,'Cierre sin fecha, solución o limpieza de revisión.');
avCheck(avValor($pdo,'SELECT estado FROM equipos WHERE id=8')==='Almacén','Se modifica un equipo diferente.');
avRechaza(fn()=>avCerrar($pdo,$id,(int)$a['version'],'Repetición','Activo'));
avCheck(avValor($pdo,'SELECT estado FROM equipos WHERE id=7')==='Almacén','El cierre repetido altera el equipo.');
$pdo->beginTransaction(); avRechaza(fn()=>avSincronizarEquipo($pdo,7,$datos,$id,(int)$a['version'])); $pdo->rollBack();
// Registros antiguos sin control ni actuaciones y varias averías abiertas para el mismo equipo.
$pdo->exec("INSERT INTO averias(equipo_id,tipo_averia,num_asunto,empresa_ext) VALUES(7,'Heredada','', 'PENDIENTE RAU')"); $legado=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO averias(equipo_id,tipo_averia,num_asunto) VALUES(7,'Otra heredada','')");
$vieja=avObtener($pdo,$legado); avCheck($vieja['gestion']==='EXTERNA' && (int)$vieja['version']===1,'No lee la avería heredada.');
avRechaza(fn()=>avCerrar($pdo,$legado,1,'Finalizada','Activo'));
avCerrar($pdo,$legado,1,'Se cierra una de las incidencias antiguas.','Averiado');
avCheck(avValor($pdo,'SELECT estado FROM equipos WHERE id=7')==='Averiado','Se activa un equipo con otra avería abierta.');
// Ejecuta la consulta y plantilla reales del panel sobre estas mismas tablas temporales.
require_once __DIR__.'/../includes/averias_ui.php';
function avPanelPrueba(PDO $pdo,array $f): string {
    $_GET=$f;
    $codigo=file_get_contents(__DIR__.'/../averias_list.php');
    foreach (['auth.php','config.php','includes/averias_ui.php','includes/header.php','includes/footer.php'] as $archivo) {
        $codigo=str_replace("require_once __DIR__.'/".$archivo."';",'',$codigo);
    }
    $codigo=str_replace('ensureAveriasSchema($pdo);','',$codigo);
    ob_start(); eval('?>'.$codigo); return ob_get_clean();
}
$control=avAbrir($pdo,8,['tipo_averia'=>'Pantalla de prueba','gestion'=>'INTERNA']);
$pdo->exec("INSERT INTO ips_equipos VALUES (1,8,'198.51.100.10',1),(2,8,'198.51.100.11',1)");
$html=avPanelPrueba($pdo,['estado'=>'TODAS','busqueda'=>'198.51.100.11']);
avCheck(substr_count($html,'class="av-resumen"')===1 && str_contains($html,'GATI-'.$control),'La búsqueda por IP falla o duplica averías por sus IP principales.');
$html=avPanelPrueba($pdo,['estado'=>'CERRADA','busqueda'=>'GATI-'.$id]);
avCheck(substr_count($html,'class="av-resumen"')===1 && str_contains($html,'Sustituida')===false,'El filtro de GATI/estado no encuentra exactamente su avería.');
$html=avPanelPrueba($pdo,['equipo_id'=>8,'gestion'=>'INTERNA','sin_responsable'=>'1']);
avCheck(substr_count($html,'class="av-resumen"')===1 && str_contains($html,'name="equipo_id" value="8"'),'Los filtros pierden el equipo o la clasificación interna.');
$html=avPanelPrueba($pdo,['estado'=>'ABIERTAS','revision'=>'VENCIDA']);
avCheck(!str_contains($html,'class="av-resumen"'),'Una avería sin revisión aparece como vencida.');
$html=avPanelPrueba($pdo,['estado'=>'TODAS','busqueda'=>'NO-EXISTE']);
avCheck(str_contains($html,'No hay averías que coincidan'),'No se muestra el resultado vacío.');
// Reserva y modificación completa se revierten si no se puede escribir el historial.
$pdo->exec('ALTER TABLE averias_actuaciones RENAME COLUMN texto TO texto_bloqueado');
try { avAbrir($pdo,10,$datos); throw new RuntimeException('Se admitió apertura sin historial.'); } catch (PDOException $e) {}
avCheck(! $pdo->inTransaction(),'Queda una transacción abierta tras fallar.');
avCheck((int)avValor($pdo,'SELECT COUNT(*) FROM averias WHERE equipo_id=10')===0,'Queda avería parcial.');
avCheck(avValor($pdo,'SELECT estado FROM equipos WHERE id=10')==='Activo','Queda el equipo averiado tras fallar la apertura.');
$pdo->exec('ALTER TABLE averias_actuaciones RENAME COLUMN texto_bloqueado TO texto');
$nuevo=avAbrir($pdo,10,$datos); $v=(int)avObtener($pdo,$nuevo)['version'];
$pdo->exec('ALTER TABLE actividad_logs RENAME COLUMN accion TO accion_bloqueada');
try { avCerrar($pdo,$nuevo,$v,'Prueba de fallo de auditoría','Baja'); throw new RuntimeException('Se admitió cierre sin auditoría.'); } catch (RuntimeException $e) { if (!str_contains($e->getMessage(),'auditoría')) throw $e; }
$a=avObtener($pdo,$nuevo);
avCheck($a['estado']==='ABIERTA' && $a['equipo_estado']==='Averiado' && (int)$a['version']===$v,'El cierre fallido deja datos parciales.');
avCheck((int)avValor($pdo,"SELECT COUNT(*) FROM averias_actuaciones WHERE averia_id=$nuevo AND tipo='CIERRE'")===0,'Queda un cierre en historial aunque falle la transacción.');
avCheck(avFecha(null)==='—','Fecha vacía convertida en 1970.');
echo "OK averías: apertura, duplicados, seguimiento, versiones, integración con equipo, cierre, heredadas y rollback de historial/auditoría; solo tablas temporales.\n";
