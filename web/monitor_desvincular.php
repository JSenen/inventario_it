<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/operaciones_inventario.php';
$monitor=(int)($_POST['id']??0); $pc=(int)($_POST['pc']??0);
try {
    desvincularMonitorInventario($pdo,$monitor,$pc);
    $_SESSION['success']='Monitor enviado a Almacén. Asigna su nueva ubicación física; SAP se conserva.';
    header('Location: equipo_editar.php?id='.$pc,true,303); exit;
} catch (InvalidArgumentException $e) { inventarioError(409,$e->getMessage()); }
catch (Throwable $e) { error_log('Desvincular monitor: '.$e->getMessage()); inventarioError(500,'No se pudo completar la operación. No se han guardado cambios.'); }
