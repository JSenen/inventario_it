<?php
require 'auth.php';require __DIR__.'/config.php';require __DIR__.'/includes/logs_consulta.php';require __DIR__.'/includes/cuentas_seguridad.php';
header('Cache-Control: no-store, private');exigirDirectorioTip($pdo);ensureLogsMantenimientoSchema($pdo);
$_SESSION['logs_csrf']??=bin2hex(random_bytes(32));$mensaje=null;$error=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $csrf=$_POST['csrf']??null;
    if (!is_string($csrf)||!hash_equals($_SESSION['logs_csrf'],$csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']);http_response_code(403);exit('Formulario no válido.'); }
    try {
        $stmt=$pdo->prepare('SELECT password_hash FROM usuarios WHERE id=?');$stmt->execute([(int)$_SESSION['usuario_id']]);
        if (!verificarClaveInventario((string)($_POST['clave_actual']??''),(string)$stmt->fetchColumn())) throw new InvalidArgumentException('Confirma con tu contraseña actual.');
        if (($_POST['accion']??'')==='politica') {
            $valores=[];foreach (['dias_operacion','dias_seguridad'] as $campo) { $n=filter_var($_POST[$campo]??null,FILTER_VALIDATE_INT);if ($n===false||($n!==0&&($n<30||$n>3650))) throw new InvalidArgumentException('Indica 0 para conservar en activos o entre 30 y 3650 días para archivar.');$valores[]=$n; }
            $pdo->beginTransaction();$stmt=$pdo->prepare('UPDATE logs_politica SET dias_operacion=?, dias_seguridad=? WHERE id=1');$stmt->execute($valores);auditarDirectorioTip($pdo,'POLITICA_LOGS');$pdo->commit();$mensaje='Política guardada. No se ha movido ni borrado ningún registro.';
        } elseif (($_POST['accion']??'')==='archivar' && ($_POST['confirmar']??'')==='1') {
            $resultado=archivarLogs($pdo);$mensaje='Archivados: '.array_sum($resultado).' eventos. Siguen disponibles en «Archivo histórico». Puedes repetir si quedan candidatos.';
        } else throw new InvalidArgumentException('Confirma la acción de archivado.');
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();$error=$e instanceof InvalidArgumentException?$e->getMessage():'No se completó el cambio. Los registros no se han descartado.'; }
}
$p=politicaLogs($pdo);$c=logsCandidatos($pdo);require __DIR__.'/includes/header.php';
?>
<div class="container mt-4 mb-5"><h2 class="h4">Conservación y archivado de logs</h2><p>No se eliminan registros definitivamente. Por defecto todo permanece activo. El archivo histórico está en la misma base y conserva el contenido; reduce el tamaño de las consultas activas, no el espacio total ocupado.</p>
<a class="btn btn-sm btn-outline-secondary mb-3" href="auditoria_seguridad.php">Volver a la auditoría</a>
<?php if ($mensaje): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($mensaje) ?></div><?php endif; ?><?php if ($error): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="post" class="card card-body mb-3"><h3 class="h5">Política de permanencia en registros activos</h3><input type="hidden" name="csrf" value="<?= $_SESSION['logs_csrf'] ?>"><input type="hidden" name="accion" value="politica">
<?php foreach (['dias_operacion'=>'Actividad operativa','dias_seguridad'=>'Seguridad y directorio privado'] as $campo=>$etiqueta): ?><label class="form-label" for="<?= $campo ?>"><?= $etiqueta ?> (días; 0 = sin archivado)</label><input id="<?= $campo ?>" name="<?= $campo ?>" type="number" min="0" max="3650" value="<?= (int)$p[$campo] ?>" class="form-control mb-3" required><?php endforeach; ?>
<label for="clave-politica" class="form-label">Tu contraseña actual</label><input id="clave-politica" type="password" name="clave_actual" autocomplete="current-password" class="form-control mb-3" required><button class="btn btn-primary align-self-start">Guardar política</button></form>
<form method="post" class="card card-body"><h3 class="h5">Archivar ahora</h3><p>Candidatos según la política: <?= (int)$c['operacion'] ?> de actividad, <?= (int)$c['seguridad'] ?> de seguridad y <?= (int)$c['directorio'] ?> del directorio. Se trasladan hasta 1000 por fuente en cada ejecución.</p><input type="hidden" name="csrf" value="<?= $_SESSION['logs_csrf'] ?>"><input type="hidden" name="accion" value="archivar">
<label class="form-check mb-3"><input type="checkbox" name="confirmar" value="1" class="form-check-input" required> Confirmo el traslado al archivo histórico, conservando los eventos.</label><label for="clave-archivo" class="form-label">Tu contraseña actual</label><input id="clave-archivo" type="password" name="clave_actual" autocomplete="current-password" class="form-control mb-3" required><button class="btn btn-outline-primary align-self-start">Archivar lote</button></form></div>
<?php require __DIR__.'/includes/footer.php'; ?>
