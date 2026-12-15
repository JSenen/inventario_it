<?php
require __DIR__.'/auth.php'; require __DIR__.'/config.php'; inventarioExigirAdmin($pdo);
require __DIR__.'/includes/herramientas_inventario.php';
header('Cache-Control: no-store, private');
$comprobaciones=[
    ['SAP pendiente de revisar',"SELECT u.tipo,u.activo_id id FROM activos_ubicaciones u WHERE u.sap_revisada=0",'ubicaciones'],
    ['Ubicación física pendiente',"SELECT u.tipo,u.activo_id id FROM activos_ubicaciones u WHERE u.fisica_revisada=0",'ubicaciones'],
    ['Asignación a ubicación inexistente',"SELECT u.tipo,u.activo_id id FROM activos_ubicaciones u LEFT JOIN ubicaciones_fisicas f ON f.id=u.fisica_id WHERE u.fisica_id IS NOT NULL AND f.id IS NULL",'ubicaciones'],
    ['Código SAP inexistente',"SELECT u.tipo,u.activo_id id FROM activos_ubicaciones u LEFT JOIN ubicaciones_tecnicas_sap s ON s.codigo=u.sap_codigo WHERE u.sap_codigo IS NOT NULL AND s.codigo IS NULL",'ubicaciones'],
    ['IP duplicada dentro de una red',"SELECT ip nombre,COUNT(*) cantidad FROM ips_equipos GROUP BY red_id,ip HAVING COUNT(*)>1",'buscar'],
    ['IP sin coherencia entre estado y equipo',"SELECT ip nombre,estado detalle FROM ips_equipos WHERE (estado='RESERVADA' AND equipo_id IS NOT NULL) OR (estado='USADA' AND equipo_id IS NULL)",'buscar'],
    ['MAC con formato pendiente de normalizar',"SELECT ip nombre,mac detalle FROM ips_equipos WHERE TRIM(COALESCE(mac,''))<>'' AND BINARY mac NOT REGEXP '^([0-9A-F]{2}:){5}[0-9A-F]{2}$'",'buscar'],
    ['SIM con más de una asignación vigente',"SELECT s.numero nombre,COUNT(*) cantidad FROM (SELECT sim_id FROM telefono_sim WHERE fecha_liberacion IS NULL UNION ALL SELECT sim_id FROM equipo_sim WHERE fecha_liberacion IS NULL) r JOIN sims s ON s.id=r.sim_id GROUP BY s.id,s.numero HAVING COUNT(*)>1",'buscar'],
];
foreach(['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims'] as $tipo=>$tabla){
    $comprobaciones[]=['Activos sin revisión de ubicación · '.$tipo,"SELECT '$tipo' tipo,a.id FROM $tabla a LEFT JOIN activos_ubicaciones u ON u.tipo='$tipo' AND u.activo_id=a.id WHERE u.activo_id IS NULL",'ubicaciones'];
    $comprobaciones[]=['Etiqueta repetida · '.$tipo,"SELECT MIN(etiqueta) nombre,COUNT(*) cantidad FROM $tabla WHERE TRIM(COALESCE(etiqueta,''))<>'' GROUP BY UPPER(TRIM(etiqueta)) HAVING COUNT(*)>1",'buscar'];
}
$informes=[];
foreach($comprobaciones as [$titulo,$sql,$destino]) {
    try { $total=(int)$pdo->query("SELECT COUNT(*) FROM ($sql) revision")->fetchColumn(); $filas=$total?$pdo->query($sql.' LIMIT 50')->fetchAll(PDO::FETCH_ASSOC):[]; $informes[]=compact('titulo','total','filas','destino'); }
    catch(PDOException $e){error_log('Calidad de datos: '.$e->getMessage());$informes[]=['titulo'=>$titulo,'error'=>'No se pudo comprobar. Revisa el diagnóstico de instalación.'];}
}
require __DIR__.'/includes/header.php';
?>
<main class="container py-4"><h1 class="h3">Calidad de datos</h1><p>Comprobaciones de solo lectura. Las coincidencias requieren revisión: no se fusiona ni se elimina ningún registro automáticamente.</p><a href="diagnostico.php" class="btn btn-outline-secondary mb-3">Diagnóstico de instalación</a>
<?php foreach($informes as $informe): ?><details class="card p-3 mb-2"><summary><strong><?= herramientaH($informe['titulo']) ?></strong> · <?= isset($informe['error'])?'No disponible':($informe['total']?'Revisar '.$informe['total']:'Sin incidencias') ?></summary>
<?php if(isset($informe['error'])): ?><p class="mt-2"><?= herramientaH($informe['error']) ?></p><?php else: ?>
<ul class="mt-2"><?php foreach($informe['filas'] as $fila): $tipo=$fila['tipo']??null; $url=$tipo?('organizar_ubicaciones.php?'.http_build_query(['tipo'=>$tipo,'id'=>$fila['id']])):('buscar.php?'.http_build_query(['q'=>$fila['nombre']??''])); ?><li><a href="<?= herramientaH($url) ?>"><?= herramientaH($tipo?($tipo.' #'.$fila['id']):$fila['nombre']) ?></a><?= isset($fila['cantidad'])?' · '.$fila['cantidad'].' registros':'' ?><?= isset($fila['detalle'])?' · '.herramientaH($fila['detalle']):'' ?></li><?php endforeach; ?></ul>
<?php if($informe['total']>50): ?><p>Se muestran las primeras 50 incidencias de esta comprobación.</p><?php endif; ?>
<?php endif; ?></details><?php endforeach; ?></main>
<?php require __DIR__.'/includes/footer.php'; ?>
