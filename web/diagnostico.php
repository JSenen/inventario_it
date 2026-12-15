<?php
require __DIR__.'/auth.php'; require __DIR__.'/config.php'; inventarioExigirAdmin($pdo);
require __DIR__.'/includes/herramientas_inventario.php';
header('Cache-Control: no-store, private');
$checks=[];
foreach(['pdo_mysql','fileinfo','gd','mbstring','openssl','zip'] as $extension)$checks[]=['Extensión '.$extension,extension_loaded($extension),'Comprueba las extensiones del contenedor o PHP del servidor.'];
foreach(['uploads','uploads/adjuntos','uploads/recibos','uploads/recursos'] as $dir){$ruta=__DIR__.'/'.$dir;$checks[]=['Escritura en '.$dir,is_dir($ruta)?is_writable($ruta):is_writable(dirname($ruta)),'La carpeta o su superior deben ser escribibles por el usuario del servidor web.'];}
$tablas=['usuarios'=>['id','rol','password_hash'],'actividad_logs'=>['cambios','solicitud_id','visibilidad'],'activos_ubicaciones'=>['fisica_id','sap_codigo','version'],'ubicaciones_fisicas'=>['nivel','padre_id'],'ubicaciones_tecnicas_sap'=>['codigo','codigo_superior'],'ips_equipos'=>['mac','estado'],'materiales'=>['stock_actual','stock_minimo']];
foreach($tablas as $tabla=>$campos)try{$columnas=$pdo->query("SHOW COLUMNS FROM `$tabla`")->fetchAll(PDO::FETCH_COLUMN);$checks[]=['Esquema de '.$tabla,!array_diff($campos,$columnas),'Consulta los comandos de preparación de la guía de mantenimiento.'];}catch(PDOException $e){$checks[]=['Esquema de '.$tabla,false,'Tabla no disponible. Consulta la guía de mantenimiento.'];}
$checks[]=['Identificador de sesión activo',session_status()===PHP_SESSION_ACTIVE,'Comprueba el almacenamiento de sesiones del servidor.'];
$limitePhp=ini_get('upload_max_filesize');$limitePost=ini_get('post_max_size');
require __DIR__.'/includes/header.php';
?>
<main class="container py-4"><h1 class="h3">Diagnóstico de instalación</h1><p>Comprobaciones de solo lectura para administradores. No cambia configuración ni muestra contraseñas.</p><p>PHP <?= herramientaH(PHP_VERSION) ?> · Subida PHP: <?= herramientaH($limitePhp) ?> · Petición PHP: <?= herramientaH($limitePost) ?>. Apache o el proxy pueden imponer un límite menor.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Comprobación</th><th>Resultado</th><th>Ayuda</th></tr></thead><tbody><?php foreach($checks as [$nombre,$ok,$ayuda]): ?><tr><td><?= herramientaH($nombre) ?></td><td><span class="badge <?= $ok?'text-bg-success':'text-bg-warning' ?>"><?= $ok?'Correcto':'Revisar' ?></span></td><td><?= $ok?'—':herramientaH($ayuda) ?></td></tr><?php endforeach; ?></tbody></table></div>
<p>Las copias de seguridad y su restauración deben verificarse aparte. Esta pantalla no certifica que exista una copia recuperable.</p><a href="manual_usuario.php#ayuda-mantenimiento" class="btn btn-outline-primary">Ayuda de actualización y recuperación</a> <a href="calidad_datos.php" class="btn btn-outline-secondary">Calidad de datos</a></main>
<?php require __DIR__.'/includes/footer.php'; ?>
