<?php
// Provisión inicial y mantenimiento de permisos desde la consola del servidor.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/directorio_tip.php';
$opciones = getopt('', ['tip:', 'revocar']);
$tip = strtoupper(trim((string)($opciones['tip'] ?? '')));
if ($tip === '') { fwrite(STDERR, "Uso: php tools/directorio_tip_acceso.php --tip=TIP [--revocar]\n"); exit(1); }
$stmt = $pdo->prepare('SELECT id, rol FROM usuarios WHERE UPPER(TRIM(tip)) = ?');
$stmt->execute([$tip]);
$usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($usuarios) !== 1 || $usuarios[0]['rol'] !== 'admin') { fwrite(STDERR, "Debe existir una única cuenta administradora con esa TIP. No se ha concedido acceso.\n"); exit(1); }
ensureDirectorioTipSchema($pdo);
$revocar = array_key_exists('revocar', $opciones);
$stmt = $pdo->prepare($revocar ? 'DELETE FROM directorio_tip_accesos WHERE usuario_id=?' : 'INSERT IGNORE INTO directorio_tip_accesos (usuario_id) VALUES (?)');
$pdo->beginTransaction();
try {
    $stmt->execute([$usuarios[0]['id']]);
    if ($stmt->rowCount()>0) auditarDirectorioTip($pdo,$revocar?'REVOCAR_SUPER_CLI':'CONCEDER_SUPER_CLI',$tip);
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack();throw $e; }
echo $revocar ? "Permiso de directorio revocado.\n" : "Permiso de directorio concedido a la cuenta indicada.\n";
