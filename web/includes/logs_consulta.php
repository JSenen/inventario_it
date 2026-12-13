<?php
require_once __DIR__.'/logger.php';
require_once __DIR__.'/directorio_tip.php';

function ensureLogsMantenimientoSchema(PDO $pdo): void
{
    ensureActividadLogsSchema($pdo);
    ensureDirectorioTipSchema($pdo);
    $pdo->exec('CREATE TABLE IF NOT EXISTS actividad_logs_archivo LIKE actividad_logs');
    $pdo->exec('CREATE TABLE IF NOT EXISTS directorio_tip_auditoria_archivo LIKE directorio_tip_auditoria');
    foreach (['actividad_logs','directorio_tip_auditoria'] as $tabla) {
        $existentes=$pdo->query("SHOW COLUMNS FROM {$tabla}_archivo")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($pdo->query("SHOW COLUMNS FROM $tabla")->fetchAll(PDO::FETCH_ASSOC) as $columna) {
            $campo=$columna['Field'];
            if (!in_array($campo,$existentes,true) && preg_match('/\A[a-z_]+\z/',$campo)) {
                $tipo=$columna['Type'];
                $defecto=$campo==='visibilidad'?"NOT NULL DEFAULT 'operacion'":'NULL DEFAULT NULL';
                $pdo->exec("ALTER TABLE {$tabla}_archivo ADD COLUMN `$campo` $tipo $defecto");
                if ($campo==='visibilidad') $pdo->exec("UPDATE {$tabla}_archivo SET visibilidad='seguridad' WHERE nivel='SECURITY' OR modulo IN ('AUTH','CUENTAS','DIRECTORIO') OR accion IN ('LOGIN_OK','LOGIN_FALLIDO','LOGOUT')");
            }
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS logs_politica (id INT PRIMARY KEY, dias_operacion INT NOT NULL DEFAULT 0, dias_seguridad INT NOT NULL DEFAULT 0) ENGINE=InnoDB");
    $pdo->exec('INSERT IGNORE INTO logs_politica (id) VALUES (1)');
}

function logsFuente(bool $seguridad, bool $archivo): string
{
    $tabla=$archivo?'actividad_logs_archivo':'actividad_logs';
    $select="SELECT CAST(l.id AS CHAR) AS id, l.usuario_tip, l.usuario_id, l.accion, l.modulo, l.nivel, l.detalles, l.ip, l.ruta, l.metodo, l.user_agent, l.creado_en, l.entidad, l.entidad_id, l.cambios, l.solicitud_id, 'ACTIVIDAD' AS fuente, l.id AS orden_id FROM $tabla l WHERE l.visibilidad='".($seguridad?'seguridad':'operacion')."'";
    if (!$seguridad) return "($select) eventos";
    $privada=$archivo?'directorio_tip_auditoria_archivo':'directorio_tip_auditoria';
    return "($select UNION ALL SELECT CONCAT('D-',d.id), COALESCE(u.tip,CONCAT('ID#',d.usuario_id)), d.usuario_id, d.accion, 'DIRECTORIO', 'SECURITY', 'Operación privada: no se registran datos personales.', d.ip, d.ruta, d.metodo, NULL, d.creado_en, 'TIP', d.tip, NULL, d.solicitud_id, 'DIRECTORIO', d.id FROM $privada d LEFT JOIN usuarios u ON u.id=d.usuario_id) eventos";
}

function logsFiltros(array $entrada): array
{
    $f=[];
    foreach (['q'=>200,'usuario'=>20,'accion'=>255,'modulo'=>80,'entidad'=>60,'entidad_id'=>100,'nivel'=>20,'desde'=>10,'hasta'=>10] as $campo=>$limite) {
        if (isset($entrada[$campo]) && !is_string($entrada[$campo])) throw new InvalidArgumentException('Filtro no válido.');
        $f[$campo]=trim(logsTexto($entrada[$campo] ?? '',$limite));
    }
    if (!array_key_exists('desde',$entrada)) $f['desde']=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('-30 days')->format('Y-m-d');
    foreach (['desde','hasta'] as $campo) if ($f[$campo]!=='') {
        $fecha=DateTimeImmutable::createFromFormat('!Y-m-d',$f[$campo]);
        if (!$fecha || $fecha->format('Y-m-d')!==$f[$campo]) throw new InvalidArgumentException('Introduce fechas válidas.');
    }
    if ($f['desde']!=='' && $f['hasta']!=='' && $f['desde']>$f['hasta']) throw new InvalidArgumentException('La fecha inicial debe ser anterior a la final.');
    $f['nivel']=strtoupper($f['nivel']);
    if ($f['nivel']!=='' && !in_array($f['nivel'],['INFO','WARN','ERROR','SECURITY'],true)) throw new InvalidArgumentException('Nivel no válido.');
    $f['limit']=max(20,min(200,(int)($entrada['limit']??50)));
    $f['page']=max(1,(int)($entrada['page']??1));
    return $f;
}

function logsWhere(array $f): array
{
    $where=[];$params=[];
    if ($f['q']!=='') {
        $like='%'.strtr($f['q'],['='=>'==','%'=>'=%','_'=>'=_']).'%';
        $partes=[];
        foreach (['accion','detalles','entidad','entidad_id','solicitud_id'] as $i=>$col) { $partes[]="$col LIKE :q$i ESCAPE '='";$params[":q$i"]=$like; }
        $where[]='('.implode(' OR ',$partes).')';
    }
    foreach (['usuario'=>'usuario_tip','accion'=>'accion','modulo'=>'modulo','nivel'=>'nivel','entidad'=>'entidad','entidad_id'=>'entidad_id'] as $campo=>$col) if ($f[$campo]!=='') { $where[]="$col=:$campo";$params[":$campo"]=$f[$campo]; }
    if ($f['desde']!=='') { $where[]='creado_en >= :desde';$params[':desde']=$f['desde'].' 00:00:00'; }
    if ($f['hasta']!=='') { $where[]='creado_en < :hasta';$params[':hasta']=(new DateTimeImmutable($f['hasta']))->modify('+1 day')->format('Y-m-d').' 00:00:00'; }
    return [$where?' WHERE '.implode(' AND ',$where):'',$params];
}

function consultarLogs(PDO $pdo, array $f, bool $seguridad, bool $archivo): array
{
    [$where,$params]=logsWhere($f);$fuente=logsFuente($seguridad,$archivo);
    $stmt=$pdo->prepare("SELECT COUNT(*) AS total, SUM(nivel='ERROR') AS errores, COUNT(DISTINCT usuario_tip) AS usuarios FROM $fuente $where");$stmt->execute($params);$stats=$stmt->fetch(PDO::FETCH_ASSOC);
    $total=(int)$stats['total'];$paginas=max(1,(int)ceil($total/$f['limit']));$pagina=min($f['page'],$paginas);$offset=($pagina-1)*$f['limit'];
    $stmt=$pdo->prepare("SELECT * FROM $fuente $where ORDER BY creado_en DESC, orden_id DESC, fuente DESC LIMIT ".(int)$f['limit']." OFFSET $offset");$stmt->execute($params);
    return ['filas'=>array_map('logsRegistroSeguro',$stmt->fetchAll(PDO::FETCH_ASSOC)),'stats'=>$stats,'pagina'=>$pagina,'paginas'=>$paginas];
}

function politicaLogs(PDO $pdo): array { return $pdo->query('SELECT dias_operacion, dias_seguridad FROM logs_politica WHERE id=1')->fetch(PDO::FETCH_ASSOC); }

function logsCandidatos(PDO $pdo): array
{
    $p=politicaLogs($pdo);$resultado=[];
    foreach (['operacion','seguridad'] as $tipo) {
        $dias=(int)$p['dias_'.$tipo];
        $resultado[$tipo]=0;
        if ($dias>0) $resultado[$tipo]=(int)$pdo->query("SELECT COUNT(*) FROM actividad_logs WHERE visibilidad='$tipo' AND creado_en < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL $dias DAY)")->fetchColumn();
    }
    $dias=(int)$p['dias_seguridad'];
    $resultado['directorio']=$dias>0?(int)$pdo->query("SELECT COUNT(*) FROM directorio_tip_auditoria WHERE creado_en < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL $dias DAY)")->fetchColumn():0;
    return $resultado;
}

/** Mueve como máximo 1000 filas por fuente, sin eliminar nada del archivo. */
function archivarLogs(PDO $pdo): array
{
    $pdo->beginTransaction();
    try {
        $p=$pdo->query('SELECT dias_operacion, dias_seguridad FROM logs_politica WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        $resultado=['operacion'=>0,'seguridad'=>0,'directorio'=>0];
        foreach (['operacion','seguridad','directorio'] as $tipo) {
            $dias=(int)$p[$tipo==='operacion'?'dias_operacion':'dias_seguridad'];if ($dias===0) continue;
            $tabla=$tipo==='directorio'?'directorio_tip_auditoria':'actividad_logs';
            $condicion=$tipo==='directorio'?'':"visibilidad='$tipo' AND ";
            $ids=$pdo->query("SELECT id FROM $tabla WHERE $condicion creado_en < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL $dias DAY) ORDER BY id LIMIT 1000 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!$ids) continue;
            $marcas=implode(',',array_fill(0,count($ids),'?'));
            $columnas=$pdo->query("SHOW COLUMNS FROM $tabla")->fetchAll(PDO::FETCH_COLUMN);
            $lista=implode(',',array_map(fn($col)=>'`'.str_replace('`','``',$col).'`',$columnas));
            $stmt=$pdo->prepare("INSERT INTO {$tabla}_archivo ($lista) SELECT $lista FROM $tabla WHERE id IN ($marcas)");$stmt->execute($ids);
            $stmt=$pdo->prepare("DELETE FROM $tabla WHERE id IN ($marcas)");$stmt->execute($ids);
            $resultado[$tipo]=count($ids);
        }
        if (array_sum($resultado)>0) auditarDirectorioTip($pdo,'ARCHIVAR_LOGS');
        $pdo->commit();return $resultado;
    } catch (Throwable $e) { $pdo->rollBack();throw $e; }
}
