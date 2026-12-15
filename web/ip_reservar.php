<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/operaciones_inventario.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Allow: POST'); inventarioError(405,'Método no permitido.'); }
try {
    reservarIpInventario($pdo,(int)($_POST['red_id']??0),trim((string)($_POST['ip']??'')));
    echo 'OK';
} catch (InvalidArgumentException $e) { inventarioError(409,$e->getMessage()); }
catch (Throwable $e) { error_log('Reserva IP: '.$e->getMessage()); inventarioError(500,'No se pudo reservar la IP. No se han guardado cambios.'); }
