<?php
// ip_cambiar_estado.php
require_once 'auth.php';
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido');
}

$idIp   = isset($_POST['id_ip']) ? (int)$_POST['id_ip'] : 0;
$estado = $_POST['estado'] ?? '';

$estadosValidos = ['USADA', 'RESERVADA']; // solo estos dos las libres se calculan con get_ips_libres.php

if ($idIp <= 0 || !in_array($estado, $estadosValidos, true)) {
    http_response_code(400);
    exit('Datos inválidos');
}

require_once __DIR__.'/includes/logger.php';
$pdo->beginTransaction();
try {
    $antes=filaAuditoria($pdo,'ips_equipos',$idIp,true);
    if (!$antes) throw new InvalidArgumentException('La IP ya no existe.');
    if (($estado==='RESERVADA' && !empty($antes['equipo_id'])) || ($estado==='USADA' && empty($antes['equipo_id']))) throw new InvalidArgumentException('El estado no coincide con la asignación. Libera la IP o asígnala desde la ficha del equipo.');
    $stmt=$pdo->prepare('UPDATE ips_equipos SET estado=? WHERE id=?');$stmt->execute([$estado,$idIp]);
    auditarFilaActual($pdo,'CAMBIAR_ESTADO_IP','ips_equipos',$idIp,$antes);
    $pdo->commit();echo 'OK';
} catch (Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    if($e instanceof InvalidArgumentException)inventarioError(409,$e->getMessage());
    error_log('Cambiar estado IP: '.$e->getMessage());inventarioError(500,'No se pudo cambiar el estado.');
}
