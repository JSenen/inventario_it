<?php
require_once 'auth.php';
if (($_SESSION['rol']??'')!=='admin') { http_response_code(403);exit('Acceso restringido.'); }
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';


$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) die("ID de ubicación no válido.");

// Aquí podrías comprobar si hay equipos usando esa ubicación
ejecutarCatalogoAuditado($pdo,'ubicaciones',$id,'DELETE FROM ubicaciones WHERE id=?',[$id],'ELIMINAR_UBICACION');

header("Location: admin_catalogos.php?tab=ubicaciones");
exit;
