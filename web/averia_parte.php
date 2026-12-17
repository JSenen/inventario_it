<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/averias_ui.php';
ensureAveriasSchema($pdo);
$id=(int)($_GET['id'] ?? 0); $a=avObtener($pdo,$id);
if (!$a) { http_response_code(404); exit('Avería no encontrada.'); }
$s=$pdo->prepare('SELECT * FROM averias_actuaciones WHERE averia_id=? ORDER BY fecha,id'); $s->execute([$id]); $actuaciones=$s->fetchAll(PDO::FETCH_ASSOC);
logActividad($pdo,'VER_PARTE_AVERIA','Parte GATI-'.$id.' visualizado',['modulo'=>'AVERIAS','entidad'=>'averias','entidad_id'=>(string)$id]);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Parte GATI-<?= $id ?></title><link rel="stylesheet" href="vendor/bootstrap/css/bootstrap.min.css"><link rel="stylesheet" href="assets/averias.css?v=1"><style>
.av-parte { max-width: 900px; margin: 1.5rem auto; padding: 1.5rem; border: 1px solid #ddd; }
.av-parte th { width: 30%; } .av-parte tr, .av-parte article { break-inside: avoid; } .av-parte img { max-width: 160px; max-height: 120px; }
@page { size: A4; margin: 12mm; }
@media print { .no-print { display:none !important; } .av-parte { border:0; margin:0; padding:0; max-width:none; } body { font-size:11px; } h1 { font-size:20px; } h2 { font-size:15px; } .av-parte a { color:inherit; text-decoration:none; } }
</style></head><body>
<div class="container no-print mt-3"><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="averia_ver.php?id=<?= $id ?>">Volver a GATI-<?= $id ?></a><a class="btn btn-outline-secondary" href="equipo_ver.php?id=<?= (int)$a['equipo_id'] ?>">Ver equipo</a><button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / Guardar PDF</button></div></div>
<main class="av-parte">
    <div class="d-flex justify-content-between gap-3 mb-3"><div><h1 class="h3">Parte de avería GATI-<?= $id ?></h1><p class="mb-0"><?= avH(avEstadoTexto($a)) ?> · Prioridad <?= avH(avPrioridades()[$a['prioridad']] ?? $a['prioridad']) ?></p></div><img src="assets/logo_departamento.png" alt="Logo del departamento" style="width:75px;object-fit:contain"></div>
    <h2 class="h5 mt-4">Avería y seguimiento</h2>
    <table class="table table-sm"><tbody>
        <?php foreach (['Tipo / resumen'=>$a['tipo_averia'],'Descripción'=>$a['descripcion'],'Gestión'=>$a['gestion']==='INTERNA'?'GATI · reparación interna':'RAU / empresa externa','Empresa / unidad reparadora'=>$a['empresa_ext'],'Asunto externo'=>$a['num_asunto'],'Responsable'=>$a['responsable'] ?: 'Sin asignar','Apertura'=>avFecha($a['fecha_creacion']),'Próxima revisión'=>$a['estado']==='CERRADA'?'—':avFecha($a['proxima_revision'],false),'Cierre'=>avFecha($a['fecha_cierre'])] as $campo=>$valor): ?><tr><th><?= avH($campo) ?></th><td class="av-texto"><?= avH($valor) ?: '—' ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <h2 class="h5 mt-4">Datos actuales del equipo</h2>
    <table class="table table-sm"><tbody><?php foreach (['Equipo'=>'EQ-'.$a['equipo_id'].' · '.($a['etiqueta'] ?? ''),'Hostname'=>$a['hostname'],'Tipo / marca / modelo'=>implode(' / ',array_filter([$a['equipo_tipo'],$a['marca'],$a['modelo']])),'Número de serie'=>$a['numero_serie'],'Estado actual'=>$a['equipo_estado'],'Usuario asignado'=>$a['usuario_asignado'],'Departamento'=>$a['departamento'],'Ubicación'=>$a['ubicacion'],'IP principal'=>$a['ip_principal']] as $campo=>$valor): ?><tr><th><?= avH($campo) ?></th><td class="av-texto"><?= avH($valor) ?: '—' ?></td></tr><?php endforeach; ?>
    <?php if (!empty($a['equipo_imagen'])): ?><tr><th>Imagen</th><td><img src="<?= avH($a['equipo_imagen']) ?>" alt="Imagen del equipo"></td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($a['estado']==='CERRADA'): ?><h2 class="h5 mt-4">Solución aplicada / motivo de cierre</h2><p class="av-texto"><?= avH($a['solucion_aplicada']) ?: 'No consta una solución en el registro antiguo.' ?></p><?php endif; ?>
    <h2 class="h5 mt-4">Actuaciones registradas</h2>
    <?php if (!$actuaciones): ?><p>Sin actuaciones en el nuevo seguimiento. Se conservan los datos originales de la avería.</p><?php endif; ?>
    <?php foreach ($actuaciones as $act): ?><article class="border-top pt-2 mt-2"><strong><?= avFecha($act['fecha']) ?> · <?= avH($act['autor']) ?> · <?= avH($act['tipo']) ?></strong><p class="av-texto"><?= avH($act['texto']) ?></p><?php $cambios=json_decode($act['cambios'] ?? '',true); if (is_array($cambios)): ?><dl class="small"><?php foreach ($cambios as $campo=>$cambio): if (!is_array($cambio) || !array_key_exists('despues',$cambio)) continue; ?><dt><?= avH(str_replace('_',' ',$campo)) ?></dt><dd class="av-texto"><?= avH($cambio['antes'] ?? '—') ?> → <?= avH($cambio['despues'] ?? '—') ?></dd><?php endforeach; ?></dl><?php endif; ?></article><?php endforeach; ?>
    <div class="row mt-5"><div class="col-6 text-center"><p>Firma unidad / empresa</p><div style="height:45px;border-bottom:1px solid #333"></div></div><div class="col-6 text-center"><p>Firma técnico</p><div style="height:45px;border-bottom:1px solid #333"></div></div></div>
</main></body></html>
