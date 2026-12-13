<?php
require __DIR__.'/auth.php';require __DIR__.'/config.php';require __DIR__.'/includes/materiales_ui.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);header('Allow: POST');exit;}
materialCsrf();
try {
    $id=materialEntero($_POST['material_id']??0,'Material',1);
    materialMovimiento($pdo,$id,'SALIDA',1,'Salida rápida desde listado',(string)($_SESSION['tip']??''));
    $_SESSION['material_flash']='Salida de una unidad registrada.';
} catch (Throwable $e) {$_SESSION['material_flash']=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo registrar la salida. No se ha modificado el stock.';error_log('Salida rápida material: '.$e->getMessage());}
header('Location: materiales.php');exit;
