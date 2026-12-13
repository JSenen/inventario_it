<?php
require __DIR__.'/auth.php';
require __DIR__.'/config.php';
require __DIR__.'/includes/adjunto_descarga.php';
require __DIR__.'/includes/logger.php';
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
if (!$id||$id<1) { http_response_code(400);exit('Adjunto no válido.'); }
$stmt=$pdo->prepare('SELECT entity_type,entity_id,original_name,file_path FROM adjuntos_activos WHERE id=?');$stmt->execute([$id]);$adjunto=$stmt->fetch(PDO::FETCH_ASSOC);
$tablas=['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims'];
if (!$adjunto||!isset($tablas[$adjunto['entity_type']])) { http_response_code(404);exit('Adjunto no disponible.'); }
$stmt=$pdo->prepare('SELECT id FROM '.$tablas[$adjunto['entity_type']].' WHERE id=?');$stmt->execute([(int)$adjunto['entity_id']]);
$archivo=rutaDescargaAdjunto(__DIR__,$adjunto['file_path']);
if (!$stmt->fetchColumn()||!$archivo||!is_readable($archivo)) { http_response_code(404);exit('Adjunto no disponible.'); }
$nombre=nombreDescargaAdjunto($adjunto['original_name']);$ascii=preg_replace('/[^a-zA-Z0-9._-]/','_',$nombre);
logActividad($pdo,'DESCARGAR_ADJUNTO','Descarga de un archivo asociado, sin registrar su nombre.',['modulo'=>'ADJUNTOS','entidad'=>$adjunto['entity_type'],'entidad_id'=>(string)$adjunto['entity_id']]);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($nombre));
header('Content-Length: '.filesize($archivo));
readfile($archivo);exit;
