<?php
require __DIR__.'/auth.php'; require __DIR__.'/config.php';
require __DIR__.'/includes/herramientas_inventario.php'; require __DIR__.'/includes/qr_etiqueta.php';
header('Cache-Control: no-store, private');
$tipo=is_string($_GET['tipo']??null)?$_GET['tipo']:'';$id=(int)($_GET['id']??0);
$tablas=['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims','material'=>'materiales'];
if(!isset($tablas[$tipo])||$id<=0)inventarioError(400,'Activo no válido.');
$tabla=$tablas[$tipo];$s=$pdo->prepare("SELECT * FROM `$tabla` WHERE id=?");$s->execute([$id]);$activo=$s->fetch(PDO::FETCH_ASSOC);
if(!$activo)inventarioError(404,'El activo no existe.');
$nombre=($activo['etiqueta']??$activo['referencia']??'')?:($tipo.' #'.$id);
// Origen configurable para móviles que acceden mediante un nombre distinto al del servidor.
$base=trim((string)getenv('INVENTARIO_PUBLIC_URL'));
if($base===''){
    $host=$_SERVER['HTTP_HOST']??'';
    if(!preg_match('/\A[a-z0-9.\[\]:-]+\z/i',$host))inventarioError(400,'Nombre de servidor no válido.');
    $base=((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.$host.rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])), '/');
}
if(!filter_var($base,FILTER_VALIDATE_URL)||!in_array(parse_url($base,PHP_URL_SCHEME),['http','https'],true)||parse_url($base,PHP_URL_USER)||parse_url($base,PHP_URL_QUERY)||parse_url($base,PHP_URL_FRAGMENT))inventarioError(500,'Revisa INVENTARIO_PUBLIC_URL: debe ser la URL base HTTP o HTTPS de la aplicación.');
$url=rtrim($base,'/').'/'.herramientaEnlace($tipo,$id);$qr=null;$error=null;
try{$qr=qrEtiquetaSvg($url);}catch(InvalidArgumentException $e){$error=$e->getMessage();}
require __DIR__.'/includes/header.php';
?>
<main class="container py-4"><div class="qr-controles"><h1 class="h3">Etiqueta QR</h1><p>El QR contiene únicamente el enlace al activo. Para consultar la ficha es necesario iniciar sesión.</p><p>Comprueba que esta dirección es accesible desde el dispositivo lector. En producción configura <code>INVENTARIO_PUBLIC_URL</code> si utilizas un proxy o una dirección pública diferente.</p><a class="btn btn-outline-secondary" href="<?= herramientaH(herramientaEnlace($tipo,$id)) ?>">Volver a la ficha</a> <?php if($qr): ?><button class="btn btn-primary" type="button" onclick="window.print()">Imprimir etiqueta</button><?php endif; ?></div>
<?php if($error): ?><p class="alert alert-warning"><?= herramientaH($error) ?></p><?php else: ?><figure class="qr-etiqueta"><div><?= $qr ?></div><figcaption><strong><?= herramientaH($nombre) ?></strong><br><?= herramientaH(ucfirst($tipo).' #'.$id) ?></figcaption></figure><p class="qr-controles"><a href="<?= herramientaH($url) ?>"><?= herramientaH($url) ?></a></p><?php endif; ?></main>
<?php require __DIR__.'/includes/footer.php'; ?>
