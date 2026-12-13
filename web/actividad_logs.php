<?php
require 'auth.php';
require __DIR__.'/config.php';
require __DIR__.'/includes/logs_consulta.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$seguridad=isset($vistaSeguridad) && $vistaSeguridad===true;
$puedePrivado=puedeDirectorioTip($pdo);
$stmt=$pdo->prepare("SELECT 1 FROM usuarios WHERE id=? AND rol='admin'");$stmt->execute([(int)$_SESSION['usuario_id']]);
if (!$stmt->fetchColumn() || ($seguridad && !$puedePrivado)) { logActividad($pdo,'ACCESO_LOGS_DENEGADO','Consulta de auditoría sin permiso.',['modulo'=>'AUTH','nivel'=>'SECURITY']);http_response_code(403);exit('Acceso restringido.'); }
ensureLogsMantenimientoSchema($pdo);
$archivo=($_GET['archivo']??'')==='1';
if ($archivo && !array_key_exists('desde',$_GET)) $_GET['desde']='';
$error=null;
try { $f=logsFiltros($_GET); } catch (InvalidArgumentException $e) { $error=$e->getMessage();$f=logsFiltros([]); }
$ruta=$seguridad?'auditoria_seguridad.php':'actividad_logs.php';
if (isset($_GET['csv']) && !$error) {
    [$where,$parametros]=logsWhere($f);$fuente=logsFuente($seguridad,$archivo);
    auditarDirectorioTip($pdo,$seguridad?'EXPORTAR_SEGURIDAD':'EXPORTAR_ACTIVIDAD');
    $stmt=$pdo->prepare("SELECT * FROM $fuente $where ORDER BY creado_en DESC,orden_id DESC,fuente DESC LIMIT 10000");$stmt->execute($parametros);
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.($seguridad?'auditoria_seguridad':'actividad').'.csv"');
    $salida=fopen('php://output','w');fwrite($salida,"\xEF\xBB\xBF");
    $campos=['id','creado_en','usuario_tip','modulo','nivel','accion','entidad','entidad_id','detalles','cambios','ip','ruta','solicitud_id'];fputcsv($salida,$campos);
    while ($fila=$stmt->fetch(PDO::FETCH_ASSOC)) {
        $fila=logsRegistroSeguro($fila);$valores=[];
        foreach ($campos as $campo) { $valor=(string)($fila[$campo]??'');$valores[]=preg_match('/\A[\p{Z}\s\x{FEFF}]*[=+@\-]/u',$valor)?"'".$valor:$valor; }
        fputcsv($salida,$valores);
    }
    fclose($salida);exit;
}
$resultado=consultarLogs($pdo,$f,$seguridad,$archivo);
if ($seguridad) auditarDirectorioTip($pdo,'CONSULTAR_AUDITORIA');
function logH($valor): string { return htmlspecialchars((string)($valor??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function logUrl(array $extra=[]): string { global $ruta,$f,$archivo;return $ruta.'?'.http_build_query(array_merge($f,['archivo'=>$archivo?'1':'0'],$extra)); }
require __DIR__.'/includes/header.php';
?>
<div class="container-fluid mt-4 mb-5">
    <h2 class="h4"><?= $seguridad?'Auditoría de seguridad y directorio privado':'Registro de actividad operativa' ?></h2>
    <p class="text-muted small"><?= $seguridad?'Acceso exclusivo de superusuario. Incluye accesos, cuentas y operaciones del directorio sin nombres ni datos de contacto.':'Los eventos de seguridad y del directorio privado se consultan en una vista separada por superusuarios.' ?> En activos se muestran por defecto los últimos 30 días; el archivo permite recorrer todo el histórico. Los detalles sensibles se ocultan también en registros antiguos.</p>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-sm btn-outline-primary" href="actividad_logs.php">Actividad operativa</a>
        <?php if ($puedePrivado): ?><a class="btn btn-sm btn-outline-primary" href="auditoria_seguridad.php">Auditoría de seguridad</a><a class="btn btn-sm btn-outline-secondary" href="logs_mantenimiento.php">Conservación y archivado</a><?php endif; ?>
        <a class="btn btn-sm <?= !$archivo?'btn-primary':'btn-outline-primary' ?>" href="<?= logH(logUrl(['archivo'=>0,'page'=>1])) ?>">Registros activos</a>
        <a class="btn btn-sm <?= $archivo?'btn-primary':'btn-outline-primary' ?>" href="<?= logH(logUrl(['archivo'=>1,'page'=>1,'desde'=>'','hasta'=>''])) ?>">Archivo histórico</a>
    </div>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= logH($error) ?></div><?php endif; ?>
    <form class="card card-body mb-3"><input type="hidden" name="archivo" value="<?= $archivo?'1':'0' ?>"><div class="row g-2 align-items-end">
        <?php foreach (['q'=>'Buscar acción, detalle, objeto o solicitud','usuario'=>'TIP de quien actúa','accion'=>'Acción','modulo'=>'Módulo','entidad'=>'Tipo de objeto','entidad_id'=>'ID del objeto'] as $campo=>$etiqueta): ?>
            <div class="col-md-4 col-xl-2"><label for="log-<?= $campo ?>" class="form-label small"><?= $etiqueta ?></label><input id="log-<?= $campo ?>" name="<?= $campo ?>" class="form-control form-control-sm" value="<?= logH($f[$campo]) ?>" maxlength="<?= $campo==='q'?200:255 ?>"></div>
        <?php endforeach; ?>
        <div class="col-md-2"><label for="log-nivel" class="form-label small">Nivel</label><select id="log-nivel" name="nivel" class="form-select form-select-sm"><option value="">Todos</option><?php foreach (['INFO','WARN','ERROR','SECURITY'] as $nivel): ?><option <?= $f['nivel']===$nivel?'selected':'' ?>><?= $nivel ?></option><?php endforeach; ?></select></div>
        <?php foreach (['desde'=>'Desde','hasta'=>'Hasta'] as $campo=>$etiqueta): ?><div class="col-md-2"><label for="log-<?= $campo ?>" class="form-label small"><?= $etiqueta ?></label><input id="log-<?= $campo ?>" name="<?= $campo ?>" type="date" class="form-control form-control-sm" value="<?= logH($f[$campo]) ?>"></div><?php endforeach; ?>
        <div class="col-md-2"><label for="log-limit" class="form-label small">Por página</label><select id="log-limit" name="limit" class="form-select form-select-sm"><?php foreach ([20,50,100,200] as $n): ?><option <?= $f['limit']===$n?'selected':'' ?>><?= $n ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4 d-flex gap-2"><button class="btn btn-sm btn-primary">Filtrar</button><a class="btn btn-sm btn-outline-secondary" href="<?= $ruta ?>">Últimos 30 días</a><a class="btn btn-sm btn-outline-secondary" href="<?= logH(logUrl(['desde'=>'','hasta'=>'','page'=>1])) ?>">Todo el periodo</a></div>
    </div></form>
    <div class="d-flex flex-wrap gap-3 justify-content-between mb-2"><div aria-live="polite"><?= (int)$resultado['stats']['total'] ?> eventos · <?= (int)$resultado['stats']['errores'] ?> errores · <?= (int)$resultado['stats']['usuarios'] ?> cuentas distintas <span class="text-muted small">(con los filtros actuales)</span></div><a class="btn btn-sm btn-outline-secondary" href="<?= logH(logUrl(['csv'=>1])) ?>">Exportar CSV (hasta 10 000 eventos)</a></div>
    <div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead><tr><th>Fecha / ID</th><th>Cuenta / módulo</th><th>Nivel / acción</th><th>Objeto</th><th>Detalle y cambios</th><th>Origen</th></tr></thead><tbody>
    <?php foreach ($resultado['filas'] as $fila): ?><tr>
        <td class="small text-nowrap"><?= logH($fila['creado_en']) ?><br>#<?= logH($fila['id']) ?> · <?= logH($fila['fuente']) ?></td>
        <td><?= logH($fila['usuario_tip']) ?><br><span class="small text-muted"><?= logH($fila['modulo']) ?></span></td>
        <td><span class="badge bg-<?= $fila['nivel']==='ERROR'?'danger':($fila['nivel']==='WARN'?'warning text-dark':($fila['nivel']==='SECURITY'?'dark':'secondary')) ?>"><?= logH($fila['nivel']) ?></span><br><code><?= logH($fila['accion']) ?></code></td>
        <td class="small text-break"><?= logH($fila['entidad']) ?><br><?= logH($fila['entidad_id']) ?></td>
        <td style="min-width:220px;max-width:560px"><div class="small text-break" style="white-space:pre-wrap"><?= logH($fila['detalles']) ?></div>
            <?php if (!empty($fila['cambios'])): ?><details><summary class="small">Ver valores anteriores y nuevos</summary><pre class="small text-wrap mb-1"><?= logH(json_encode(json_decode($fila['cambios'],true),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre></details><?php endif; ?>
            <?php if (!empty($fila['solicitud_id'])): ?><div class="text-muted small text-break">Solicitud: <?= logH($fila['solicitud_id']) ?></div><?php endif; ?>
        </td><td class="small text-break"><?= logH($fila['ip']) ?><br><?= logH($fila['metodo']) ?> <?= logH($fila['ruta']) ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$resultado['filas']): ?><tr><td colspan="6" class="text-center p-4">No hay eventos con esos filtros.</td></tr><?php endif; ?>
    </tbody></table></div>
    <nav class="d-flex gap-2 align-items-center" aria-label="Páginas de logs">
        <?php if ($resultado['pagina']>1): ?><a class="btn btn-sm btn-outline-secondary" href="<?= logH(logUrl(['page'=>$resultado['pagina']-1])) ?>">Anterior</a><?php endif; ?>
        <span class="small">Página <?= $resultado['pagina'] ?> de <?= $resultado['paginas'] ?></span>
        <?php if ($resultado['pagina']<$resultado['paginas']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= logH(logUrl(['page'=>$resultado['pagina']+1])) ?>">Siguiente</a><?php endif; ?>
    </nav>
</div>
<?php require __DIR__.'/includes/footer.php'; ?>
