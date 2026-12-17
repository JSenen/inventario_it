<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/averias_ui.php';
ensureAveriasSchema($pdo);
$admin=($_SESSION['rol'] ?? '')==='admin';
$entrada=static fn(string $clave,int $max=100): string => is_string($_GET[$clave] ?? null) ? mb_substr(trim($_GET[$clave]),0,$max) : '';
$f=['estado'=>$entrada('estado',20) ?: 'ABIERTAS', 'busqueda'=>$entrada('busqueda'), 'prioridad'=>$entrada('prioridad',10), 'gestion'=>$entrada('gestion',10), 'responsable'=>$entrada('responsable'), 'revision'=>$entrada('revision',15), 'sin_responsable'=>(($_GET['sin_responsable'] ?? '')==='1'?1:0), 'equipo_id'=>(int)($_GET['equipo_id'] ?? 0)];
$estados=['ABIERTAS'=>'Todas las abiertas']+avFases()+['CERRADA'=>'Cerradas','TODAS'=>'Todas'];
if (!isset($estados[$f['estado']])) $f['estado']='ABIERTAS';
if (!isset(avPrioridades()[$f['prioridad']])) $f['prioridad']='';
if (!in_array($f['gestion'],['INTERNA','EXTERNA'],true)) $f['gestion']='';
if (!in_array($f['revision'],['VENCIDA','HOY','SIN_FECHA'],true)) $f['revision']='';
if ($f['sin_responsable']) $f['responsable']='';
$pagina=max(1,(int)($_GET['pagina'] ?? 1)); $tamano=50;
$gestionSql="COALESCE(c.gestion,CASE WHEN COALESCE(a.num_asunto,'')<>'' OR (COALESCE(a.empresa_ext,'')<>'' AND UPPER(a.empresa_ext) NOT LIKE 'GATI%') THEN 'EXTERNA' ELSE 'INTERNA' END)";
$where=[]; $params=[];
if ($f['equipo_id']>0) { $where[]='a.equipo_id=?'; $params[]=$f['equipo_id']; }
if ($f['busqueda']!=='') {
    $where[]="(a.id=? OR e.etiqueta LIKE ? OR e.hostname LIKE ? OR e.numero_serie LIKE ? OR a.tipo_averia LIKE ? OR a.descripcion LIKE ? OR a.num_asunto LIKE ? OR a.empresa_ext LIKE ? OR EXISTS(SELECT 1 FROM ips_equipos ip WHERE ip.equipo_id=e.id AND ip.ip LIKE ?))";
    $params[]=preg_match('/\A(?:GATI-)?([0-9]+)\z/i',$f['busqueda'],$m)?(int)$m[1]:0;
    for ($i=0;$i<8;$i++) $params[]='%'.$f['busqueda'].'%';
}
if ($f['prioridad']!=='') { $where[]="COALESCE(c.prioridad,'NORMAL')=?"; $params[]=$f['prioridad']; }
if ($f['gestion']!=='') { $where[]=$gestionSql.'=?'; $params[]=$f['gestion']; }
if ($f['sin_responsable']) $where[]="COALESCE(c.responsable,'')=''";
if ($f['responsable']!=='') { $where[]="COALESCE(c.responsable,'') LIKE ?"; $params[]='%'.$f['responsable'].'%'; }
if ($f['revision']==='VENCIDA') $where[]="a.estado='ABIERTA' AND c.proxima_revision<CURDATE()";
if ($f['revision']==='HOY') $where[]="a.estado='ABIERTA' AND c.proxima_revision=CURDATE()";
if ($f['revision']==='SIN_FECHA') $where[]="a.estado='ABIERTA' AND c.proxima_revision IS NULL";
$from=' FROM averias a JOIN equipos e ON e.id=a.equipo_id LEFT JOIN averias_control c ON c.averia_id=a.id';
$condicion=$where ? ' WHERE '.implode(' AND ',$where) : '';
$s=$pdo->prepare("SELECT COALESCE(SUM(a.estado='ABIERTA'),0) AS abiertas,COALESCE(SUM(a.estado='CERRADA'),0) AS cerradas,
    COALESCE(SUM(a.estado='ABIERTA' AND c.proxima_revision<CURDATE()),0) AS vencidas,
    COALESCE(SUM(a.estado='ABIERTA' AND (c.responsable IS NULL OR c.responsable='')),0) AS sin_responsable".$from.$condicion);
$s->execute($params); $stats=$s->fetch(PDO::FETCH_ASSOC);
if ($f['estado']==='ABIERTAS') $where[]="a.estado='ABIERTA'";
elseif ($f['estado']==='CERRADA') $where[]="a.estado='CERRADA'";
elseif (isset(avFases()[$f['estado']])) { $where[]="a.estado='ABIERTA' AND COALESCE(c.fase,'ABIERTA')=?"; $params[]=$f['estado']; }
$condicion=$where ? ' WHERE '.implode(' AND ',$where) : '';
$s=$pdo->prepare('SELECT COUNT(*)'.$from.$condicion); $s->execute($params); $total=(int)$s->fetchColumn();
$paginas=max(1,(int)ceil($total/$tamano)); $pagina=min($pagina,$paginas); $offset=($pagina-1)*$tamano;
$s=$pdo->prepare(avSelect().$condicion." ORDER BY (a.estado='ABIERTA') DESC,
    CASE WHEN a.estado='ABIERTA' THEN CASE COALESCE(c.prioridad,'NORMAL') WHEN 'URGENTE' THEN 0 WHEN 'ALTA' THEN 1 WHEN 'NORMAL' THEN 2 ELSE 3 END ELSE 4 END,
    COALESCE(a.estado='ABIERTA' AND c.proxima_revision<CURDATE(),0) DESC,
    CASE WHEN a.estado='ABIERTA' THEN c.proxima_revision IS NULL ELSE 0 END,
    CASE WHEN a.estado='ABIERTA' THEN c.proxima_revision END,
    CASE WHEN a.estado='ABIERTA' THEN a.fecha_creacion END,
    a.fecha_cierre DESC,a.id DESC LIMIT $tamano OFFSET $offset");
$s->execute($params); $averias=$s->fetchAll(PDO::FETCH_ASSOC);
$url=static function(array $cambios=[]) use ($f,$pagina): string {
    $datos=array_merge($f,['pagina'=>$pagina],$cambios);
    return 'averias_list.php?'.http_build_query(array_filter($datos,static fn($v)=>$v!=='' && $v!==0));
};
$_SESSION['averias_contexto']=$url();
$equipoNombre='';
if ($f['equipo_id']>0) { $s=$pdo->prepare('SELECT etiqueta,hostname FROM equipos WHERE id=?'); $s->execute([$f['equipo_id']]); $e=$s->fetch(PDO::FETCH_ASSOC); $equipoNombre=$e ? ($e['etiqueta'] ?: $e['hostname']) : 'Equipo no encontrado'; }
require_once __DIR__.'/includes/header.php';
?>
<link rel="stylesheet" href="assets/averias.css?v=1">
<main class="averias-workspace">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3"><div><h1 class="h3 mb-1">Averías y seguimiento</h1><p class="text-muted mb-0">Qué está pendiente, quién lo lleva y cuándo volver a revisarlo.</p></div><?php if ($admin): ?><a href="averia_nueva.php<?= $f['equipo_id']>0?'?equipo_id='.$f['equipo_id']:'' ?>" class="btn btn-primary">Abrir avería</a><?php endif; ?></div>
    <?php if ($f['equipo_id']>0): ?><div class="alert alert-info d-flex flex-wrap justify-content-between gap-2"><span>Averías de <strong><?= avH($equipoNombre ?: 'EQ-'.$f['equipo_id']) ?></strong></span><a href="<?= avH($url(['equipo_id'=>0,'pagina'=>1])) ?>">Ver todos los equipos</a></div><?php endif; ?>
    <div class="row g-2 mb-2">
        <div class="col-6 col-xl-3"><a class="card card-body av-stat" href="<?= avH($url(['estado'=>'ABIERTAS','pagina'=>1])) ?>"><strong><?= (int)$stats['abiertas'] ?></strong>Abiertas</a></div>
        <div class="col-6 col-xl-3"><a class="card card-body av-stat border-warning" href="<?= avH($url(['estado'=>'ABIERTAS','revision'=>'VENCIDA','pagina'=>1])) ?>"><strong><?= (int)$stats['vencidas'] ?></strong>Revisión vencida</a></div>
        <div class="col-6 col-xl-3"><a class="card card-body av-stat" href="<?= avH($url(['estado'=>'ABIERTAS','sin_responsable'=>1,'responsable'=>'','pagina'=>1])) ?>"><strong><?= (int)$stats['sin_responsable'] ?></strong>Abiertas sin responsable</a></div>
        <div class="col-6 col-xl-3"><a class="card card-body av-stat" href="<?= avH($url(['estado'=>'CERRADA','revision'=>'','pagina'=>1])) ?>"><strong><?= (int)$stats['cerradas'] ?></strong>Cerradas</a></div>
    </div>
    <p class="small text-muted">Resumen con los filtros de búsqueda, equipo y seguimiento, sin aplicar el filtro de estado. Una revisión vence al pasar la fecha indicada.</p>
    <section class="card card-body mb-3"><h2 class="visually-hidden">Filtrar averías</h2><form method="get" class="row g-3 align-items-end">
        <?php if ($f['equipo_id']>0): ?><input type="hidden" name="equipo_id" value="<?= $f['equipo_id'] ?>"><?php endif; ?>
        <div class="col-lg-5"><label class="form-label" for="busqueda">Buscar avería o equipo</label><input class="form-control" type="search" id="busqueda" name="busqueda" maxlength="100" value="<?= avH($f['busqueda']) ?>" placeholder="GATI, etiqueta, hostname, serie, IP o asunto…"></div>
        <div class="col-sm-6 col-lg-4"><label class="form-label" for="estado">Estado / fase</label><select class="form-select" id="estado" name="estado"><?php avOpciones($estados,$f['estado']); ?></select></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="prioridad">Prioridad</label><select class="form-select" id="prioridad" name="prioridad"><option value="">Todas</option><?php avOpciones(avPrioridades(),$f['prioridad']); ?></select></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="gestion">Gestión</label><select class="form-select" id="gestion" name="gestion"><option value="">Todas</option><?php avOpciones(['INTERNA'=>'GATI · interna','EXTERNA'=>'RAU / externa'],$f['gestion']); ?></select></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="responsable">Responsable</label><input class="form-control" type="search" id="responsable" name="responsable" maxlength="100" value="<?= avH($f['responsable']) ?>" placeholder="TIP o unidad"><div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="sin_responsable" id="sin_responsable" value="1" <?= $f['sin_responsable']?'checked':'' ?>><label class="form-check-label small" for="sin_responsable">Solo sin responsable</label></div></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="revision">Próxima revisión</label><select class="form-select" id="revision" name="revision"><option value="">Todas</option><?php avOpciones(['VENCIDA'=>'Vencida','HOY'=>'Hoy','SIN_FECHA'=>'Abiertas sin fecha'],$f['revision']); ?></select></div>
        <div class="col-sm-6 col-lg-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Aplicar filtros</button><a class="btn btn-outline-secondary" href="averias_list.php<?= $f['equipo_id']>0?'?equipo_id='.$f['equipo_id']:'' ?>">Limpiar</a></div>
    </form></section>
    <p class="small text-muted" role="status"><?= $total ?> averías · Página <?= $pagina ?> de <?= $paginas ?> · Hasta <?= $tamano ?> por página</p>
    <?php if (!$averias): ?><div class="alert alert-secondary">No hay averías que coincidan con estos filtros.</div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover table-sm"><thead><tr><th>Avería</th><th>Equipo</th><th>Estado y prioridad</th><th>Responsable / gestión</th><th>Fechas</th><th>Revisión</th><th>Acciones</th></tr></thead><tbody>
    <?php foreach ($averias as $a): $vencida=$a['estado']==='ABIERTA' && $a['proxima_revision'] && $a['proxima_revision']<date('Y-m-d'); $inicio=strtotime($a['fecha_creacion']); $fin=$a['estado']==='CERRADA' && $a['fecha_cierre']?strtotime($a['fecha_cierre']):time(); $dias=$inicio!==false && $fin!==false ? max(0,(int)floor(($fin-$inicio)/86400)) : null; ?>
        <tr class="<?= $vencida?'table-warning':'' ?>">
            <td class="av-resumen"><a href="averia_ver.php?id=<?= (int)$a['id'] ?>"><strong>GATI-<?= (int)$a['id'] ?></strong></a><br><?= avH($a['tipo_averia']) ?><small class="text-muted"><?= avH($a['num_asunto']) ?></small></td>
            <td><a href="equipo_ver.php?id=<?= (int)$a['equipo_id'] ?>"><?= avH($a['etiqueta'] ?: 'EQ-'.$a['equipo_id']) ?></a><small><?= avH($a['hostname']) ?></small><small class="text-muted"><?= avH($a['ip_principal']) ?></small><?php if ($a['estado']==='ABIERTA' && strcasecmp($a['equipo_estado'],'Averiado')!==0): ?><small class="text-danger">Revisar estado: <?= avH($a['equipo_estado']) ?></small><?php endif; ?></td>
            <td><span class="badge <?= $a['estado']==='CERRADA'?'bg-success':'bg-primary' ?>"><?= avH(avEstadoTexto($a)) ?></span><br><span class="badge <?= in_array($a['prioridad'],['ALTA','URGENTE'],true)?'bg-danger':'bg-light text-dark border' ?> mt-1"><?= avH(avPrioridades()[$a['prioridad']] ?? $a['prioridad']) ?></span></td>
            <td><?= avH($a['responsable']) ?: '<span class="text-muted">Sin asignar</span>' ?><small><?= avGestionHeredada($a)==='INTERNA'?'GATI · interna':'RAU / externa' ?></small><small class="text-muted"><?= avH($a['empresa_ext']) ?></small></td>
            <td class="text-nowrap"><small>Apertura: <?= avFecha($a['fecha_creacion'],false) ?></small><small>Actualización: <?= avFecha($a['actualizada_en'] ?: $a['fecha_creacion'],false) ?></small><?php if ($a['estado']==='CERRADA'): ?><small>Cierre: <?= avFecha($a['fecha_cierre'],false) ?></small><?php endif; ?><small class="text-muted"><?= $dias===null?'—':$dias.' días '.($a['estado']==='CERRADA'?'hasta cierre':'abierta') ?></small></td>
            <td><?= $a['estado']==='CERRADA'?'—':avFecha($a['proxima_revision'],false) ?><?php if ($vencida): ?><small class="fw-bold">Vencida</small><?php elseif ($a['estado']==='ABIERTA' && !$a['proxima_revision']): ?><small class="text-muted">Sin programar</small><?php endif; ?></td>
            <td><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="averia_ver.php?id=<?= (int)$a['id'] ?>"><?= $admin && $a['estado']==='ABIERTA'?'Seguimiento':'Ver ficha' ?></a><a class="btn btn-sm btn-outline-secondary" href="averia_parte.php?id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener">Parte</a></div></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <?php if ($paginas>1): ?><nav aria-label="Páginas de averías" class="d-flex justify-content-between gap-2 mt-3"><?php if ($pagina>1): ?><a class="btn btn-outline-secondary" href="<?= avH($url(['pagina'=>$pagina-1])) ?>">Anterior</a><?php else: ?><span></span><?php endif; ?><?php if ($pagina<$paginas): ?><a class="btn btn-outline-secondary" href="<?= avH($url(['pagina'=>$pagina+1])) ?>">Siguiente</a><?php endif; ?></nav><?php endif; ?>
</main>
<?php require_once __DIR__.'/includes/footer.php'; ?>
