<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['usuario_id'])) {
    $ficha=basename($_SERVER['SCRIPT_NAME']??'');
    $id=$_GET['id']??null;
    if (($_SERVER['REQUEST_METHOD']??'GET')==='GET'
        && in_array($ficha,['equipo_ver.php','telefonos_ver.php','sims_ver.php','material_ver.php','telefono_ip_ver.php'],true)
        && is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/',$id)) {
        $_SESSION['login_destino']=$ficha.'?id='.$id;
    }
    header('Location: login.php');
    exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/includes/seguridad.php';
inventarioProtegerPeticion();
