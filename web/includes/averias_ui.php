<?php
require_once __DIR__.'/averias.php';
function avVolver(): string
{
    $url=$_SESSION['averias_contexto'] ?? 'averias_list.php';
    return is_string($url) && preg_match('/\Aaverias_list\.php(?:\?[^\r\n]*)?\z/',$url) ? $url : 'averias_list.php';
}
function avMensajeError(?string $error): void
{
    if ($error) echo '<div class="alert alert-danger" role="alert">'.avH($error).'</div>';
}
function avOpciones(array $opciones, mixed $valor): void
{
    foreach ($opciones as $clave=>$texto) echo '<option value="'.avH($clave).'"'.($clave===$valor?' selected':'').'>'.avH($texto).'</option>';
}
function avCampos(array $a): void
{
    ?>
    <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="tipo_averia">Tipo / resumen de la avería *</label><input class="form-control" id="tipo_averia" name="tipo_averia" maxlength="100" required value="<?= avH($a['tipo_averia'] ?? '') ?>"></div>
        <div class="col-md-4"><label class="form-label" for="prioridad">Prioridad</label><select class="form-select" id="prioridad" name="prioridad"><?php avOpciones(avPrioridades(),$a['prioridad'] ?? 'NORMAL'); ?></select></div>
        <div class="col-12"><label class="form-label" for="descripcion">Descripción del problema</label><textarea class="form-control" id="descripcion" name="descripcion" rows="3" maxlength="10000"><?= avH($a['descripcion'] ?? '') ?></textarea></div>
        <div class="col-md-6"><label class="form-label" for="fase">Fase de seguimiento</label><select class="form-select" id="fase" name="fase"><?php avOpciones(avFases(),$a['fase'] ?? 'ABIERTA'); ?></select></div>
        <div class="col-md-6"><label class="form-label" for="responsable">Responsable (TIP o unidad)</label><input class="form-control" id="responsable" name="responsable" maxlength="100" value="<?= avH($a['responsable'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="gestion">Gestión</label><select class="form-select" id="gestion" name="gestion"><?php avOpciones(['INTERNA'=>'GATI · interna','EXTERNA'=>'RAU / empresa externa'],$a['gestion'] ?? 'INTERNA'); ?></select></div>
        <div class="col-md-6"><label class="form-label" for="proxima_revision">Próxima revisión</label><input type="date" class="form-control" id="proxima_revision" name="proxima_revision" value="<?= avH($a['proxima_revision'] ?? '') ?>"><small class="text-muted">Marca cuándo volver a revisar la incidencia. No envía avisos automáticamente.</small></div>
        <div class="col-md-6"><label class="form-label" for="empresa_ext">Empresa / unidad reparadora</label><input class="form-control" id="empresa_ext" name="empresa_ext" maxlength="100" value="<?= avH($a['empresa_ext'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="num_asunto">Nº de asunto externo</label><input class="form-control" id="num_asunto" name="num_asunto" maxlength="50" value="<?= avH($a['num_asunto'] ?? '') ?>"><small class="text-muted">Solo para gestión externa. En gestión interna se guarda vacío.</small></div>
    </div>
    <?php
}
function avEstadoTexto(array $a): string
{
    return $a['estado']==='CERRADA' ? 'Cerrada' : (avFases()[$a['fase'] ?? 'ABIERTA'] ?? 'Abierta');
}
function avResumenEquipo(array $a): void
{
    ?><div class="card card-body mb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><div><strong><a href="equipo_ver.php?id=<?= (int)$a['equipo_id'] ?>"><?= avH($a['etiqueta'] ?: ($a['hostname'] ?: 'EQ-'.$a['equipo_id'])) ?></a></strong> · <?= avH($a['hostname']) ?><br><span class="small text-muted">Serie: <?= avH($a['numero_serie'] ?: '—') ?> · IP: <?= avH($a['ip_principal'] ?: '—') ?></span></div><div>Estado del equipo: <strong><?= avH($a['equipo_estado']) ?></strong></div></div></div><?php
}
