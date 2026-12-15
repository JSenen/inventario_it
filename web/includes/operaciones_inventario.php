<?php
require_once __DIR__.'/logger.php';

function reservarIpInventario(PDO $pdo, int $red, string $ip): void
{
    if ($red <= 0 || !filter_var($ip, FILTER_VALIDATE_IP)) throw new InvalidArgumentException('Datos de IP no válidos.');
    $pdo->beginTransaction();
    try {
        // Serializa también las reservas de direcciones aún inexistentes.
        $s=$pdo->prepare('SELECT id FROM redes WHERE id=? FOR UPDATE'); $s->execute([$red]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('La red no existe.');
        $s=$pdo->prepare('SELECT * FROM ips_equipos WHERE red_id=? AND ip=? FOR UPDATE'); $s->execute([$red,$ip]);
        $filas=$s->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas)>1) throw new InvalidArgumentException('Esta IP está duplicada. Revisa sus asignaciones antes de reservarla.');
        $antes=$filas[0]??[];
        if ($antes && (!empty($antes['equipo_id']) || strtoupper($antes['estado']??'')==='USADA')) throw new InvalidArgumentException('La IP está ocupada. Libérala explícitamente antes de reservarla.');
        if ($antes) {
            $id=(int)$antes['id']; $s=$pdo->prepare("UPDATE ips_equipos SET estado='RESERVADA' WHERE id=?"); $s->execute([$id]);
        } else {
            $s=$pdo->prepare("INSERT INTO ips_equipos (equipo_id,red_id,ip,estado) VALUES (NULL,?,?,'RESERVADA')"); $s->execute([$red,$ip]); $id=(int)$pdo->lastInsertId();
        }
        auditarFilaActual($pdo,'RESERVAR_IP','ips_equipos',$id,$antes);
        $pdo->commit();
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

function desvincularMonitorInventario(PDO $pdo, int $monitor, int $pc): void
{
    if ($monitor<=0 || $pc<=0) throw new InvalidArgumentException('Selecciona el monitor y su equipo de origen.');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare("SELECT * FROM equipos WHERE id=? AND UPPER(tipo)='MONITOR' FOR UPDATE"); $s->execute([$monitor]); $antes=$s->fetch(PDO::FETCH_ASSOC);
        if (!$antes) throw new InvalidArgumentException('El monitor no existe.');
        $s=$pdo->prepare('SELECT id_pc FROM pc_monitores WHERE id_monitor=? FOR UPDATE'); $s->execute([$monitor]); $relaciones=$s->fetchAll(PDO::FETCH_COLUMN);
        if (count($relaciones)!==1 || (int)$relaciones[0]!==$pc) throw new InvalidArgumentException('La vinculación ha cambiado o es ambigua. Revisa la ficha antes de continuar.');
        $s=$pdo->prepare('DELETE FROM pc_monitores WHERE id_monitor=? AND id_pc=?'); $s->execute([$monitor,$pc]);
        $s=$pdo->prepare("UPDATE equipos SET estado='Almacén',usuario_asignado=NULL,departamento=NULL,ubicacion=NULL,seccion_id=NULL WHERE id=?"); $s->execute([$monitor]);
        // La sede de almacén debe revisarse; SAP se conserva.
        $s=$pdo->prepare("SELECT * FROM activos_ubicaciones WHERE tipo='equipo' AND activo_id=? FOR UPDATE"); $s->execute([$monitor]); $ubicacion=$s->fetch(PDO::FETCH_ASSOC);
        if ($ubicacion) {
            $s=$pdo->prepare("UPDATE activos_ubicaciones SET fisica_id=NULL,fisica_revisada=0,version=version+1 WHERE tipo='equipo' AND activo_id=?"); $s->execute([$monitor]);
            logCambioActividad($pdo,'UBICACION_MONITOR_PENDIENTE','equipo',$monitor,$ubicacion,array_replace($ubicacion,['fisica_id'=>null,'fisica_revisada'=>0]),['fisica_id','fisica_revisada'],['modulo'=>'UBICACIONES']);
        }
        auditarFilaActual($pdo,'DESVINCULAR_MONITOR','equipos',$monitor,$antes);
        logActividad($pdo,'MONITOR_A_ALMACEN','Monitor desvinculado y enviado a Almacén; ubicación física pendiente.',['modulo'=>'EQUIPOS','entidad'=>'equipos','entidad_id'=>(string)$monitor,'cambios'=>['pc_origen'=>['antes'=>$pc,'despues'=>null]]]);
        $pdo->commit();
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
