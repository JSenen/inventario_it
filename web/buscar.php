<?php
require __DIR__.'/auth.php'; require __DIR__.'/config.php'; require __DIR__.'/includes/herramientas_inventario.php';
header('Cache-Control: no-store, private');
$q=is_string($_GET['q']??null)?trim($_GET['q']):''; $resultado=null; $error=null;
if($q!=='')try{$resultado=buscarInventario($pdo,$q,(int)($_GET['pagina']??1));}catch(InvalidArgumentException $e){$error=$e->getMessage();}
require __DIR__.'/includes/header.php';
?>
<main class="container py-4"><h1 class="h3">Buscar en el inventario</h1>
<p>Localiza equipos, teléfonos, SIM y materiales por etiqueta, ALFIL, IP, MAC, IMEI, ICCID o TIP asignada. Los datos personales del directorio privado no se incluyen.</p>
<form method="get" class="d-flex gap-2 mb-3"><label class="visually-hidden" for="busqueda-global">Buscar activo</label><input id="busqueda-global" name="q" type="search" class="form-control" value="<?= herramientaH($q) ?>" minlength="2" maxlength="120" required placeholder="Etiqueta, IP, MAC, ALFIL o TIP"><button class="btn btn-primary">Buscar</button></form>
<?php if($error): ?><p class="alert alert-warning" role="alert"><?= herramientaH($error) ?></p><?php endif; ?>
<?php if($resultado): ?><p role="status"><?= $resultado['total'] ?> resultados · Página <?= $resultado['pagina'] ?></p>
<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Tipo</th><th>Activo</th><th>Detalle</th><th>Estado</th></tr></thead><tbody>
<?php foreach($resultado['filas'] as $fila): ?><tr><td><?= herramientaH($fila['tipo']) ?></td><td><a href="<?= herramientaH(herramientaEnlace($fila['tipo'],(int)$fila['id'])) ?>"><?= herramientaH($fila['nombre']) ?></a></td><td><?= herramientaH($fila['detalle']) ?></td><td><?= herramientaH($fila['estado']) ?></td></tr><?php endforeach; ?>
<?php if(!$resultado['total']): ?><tr><td colspan="4">No hay coincidencias. Prueba con parte de la etiqueta o el identificador.</td></tr><?php endif; ?></tbody></table></div>
<nav aria-label="Páginas de resultados" class="d-flex gap-2"><?php foreach([$resultado['pagina']-1=>'Anterior',$resultado['pagina']+1=>'Siguiente'] as $p=>$label): if($p<1||$p>ceil($resultado['total']/30))continue; ?><a class="btn btn-outline-secondary" href="?<?= herramientaH(http_build_query(['q'=>$q,'pagina'=>$p])) ?>"><?= $label ?></a><?php endforeach; ?></nav>
<?php endif; ?></main>
<?php require __DIR__.'/includes/footer.php'; ?>
