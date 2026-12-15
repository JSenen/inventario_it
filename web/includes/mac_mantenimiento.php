<?php
require_once __DIR__.'/mac.php';require_once __DIR__.'/logger.php';
function planNormalizacionMac(PDO $pdo): array
{
    $plan=['total'=>0,'correctas'=>0,'vacias'=>0,'cambios'=>[],'invalidas'=>[]];
    foreach($pdo->query('SELECT id,equipo_id,mac FROM ips_equipos ORDER BY id') as $r){
        $plan['total']++;
        try{$normal=normalizarMac($r['mac']);}catch(InvalidArgumentException $e){$plan['invalidas'][]=['id'=>(int)$r['id'],'equipo_id'=>(int)$r['equipo_id'],'valor'=>$r['mac']];continue;}
        if($normal===$r['mac']){$plan[$normal===null?'vacias':'correctas']++;continue;}
        $plan['cambios'][]=['id'=>(int)$r['id'],'equipo_id'=>(int)$r['equipo_id'],'antes'=>$r['mac'],'despues'=>$normal];
    }
    return $plan;
}
function aplicarNormalizacionMac(PDO $pdo,array $cambios): int
{
    $pdo->beginTransaction();try{
        usort($cambios,fn($a,$b)=>$a['id']<=>$b['id']);
        $leer=$pdo->prepare('SELECT mac FROM ips_equipos WHERE id=? FOR UPDATE');$guardar=$pdo->prepare('UPDATE ips_equipos SET mac=? WHERE id=?');
        foreach($cambios as $c){
            $normal=normalizarMac($c['antes']);if($normal!==$c['despues'])throw new InvalidArgumentException('La propuesta de normalización no es válida.');
            $leer->execute([$c['id']]);$r=$leer->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['mac']!==$c['antes'])throw new RuntimeException('Una MAC cambió desde el análisis. No se ha aplicado el lote; vuelve a analizar.');
            $guardar->execute([$normal,$c['id']]);
            logCambioActividad($pdo,'NORMALIZAR_MAC','ips_equipos',$c['id'],['mac'=>$c['antes']],['mac'=>$normal],['mac'],['modulo'=>'REDES']);
        }
        $pdo->commit();return count($cambios);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
/** Regla de BD para otros escritores SQL. Los datos inválidos antiguos sin cambios se dejan para revisión. */
function instalarReglasMac(PDO $pdo,string $tabla='ips_equipos'): void
{
    if(!preg_match('/\A[a-z][a-z0-9_]{0,45}\z/D',$tabla))throw new InvalidArgumentException('Tabla no válida.');
    if($pdo->inTransaction())throw new LogicException('Las reglas se instalan fuera de transacciones de datos.');
    $cuerpo="IF NEW.mac IS NOT NULL THEN
        SET NEW.mac=UPPER(REGEXP_REPLACE(NEW.mac,'[[:space:]]+',''));
        IF NEW.mac='' THEN SET NEW.mac=NULL;
        ELSEIF NEW.mac REGEXP '^([0-9A-F]{12}|[0-9A-F]{2}([:-][0-9A-F]{2}){5}|[0-9A-F]{4}([.][0-9A-F]{4}){2})$' THEN
            SET NEW.mac=REPLACE(REPLACE(REPLACE(NEW.mac,':',''),'-',''),'.','');
            SET NEW.mac=CONCAT(SUBSTRING(NEW.mac,1,2),':',SUBSTRING(NEW.mac,3,2),':',SUBSTRING(NEW.mac,5,2),':',SUBSTRING(NEW.mac,7,2),':',SUBSTRING(NEW.mac,9,2),':',SUBSTRING(NEW.mac,11,2));
        ELSE SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='MAC no valida: se requieren 12 digitos hexadecimales';END IF;
    END IF;";
    $pdo->exec("CREATE OR REPLACE TRIGGER inv_mac_{$tabla}_bi BEFORE INSERT ON `$tabla` FOR EACH ROW BEGIN $cuerpo END");
    $pdo->exec("CREATE OR REPLACE TRIGGER inv_mac_{$tabla}_bu BEFORE UPDATE ON `$tabla` FOR EACH ROW BEGIN IF NOT (NEW.mac <=> OLD.mac) THEN $cuerpo END IF; END");
}
