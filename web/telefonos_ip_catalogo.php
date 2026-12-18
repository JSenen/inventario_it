<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/telefonos_ip_ui.php';
inventarioExigirAdmin($pdo);
tipExigirPreparado($pdo);
$accion=is_string($_GET['accion']??null)?$_GET['accion']:'lista';
if (!in_array($accion,['lista','marca_nueva','marca_editar','modelo_nuevo','modelo_editar'],true)) {http_response_code(400);exit('Acción no válida.');}
$id=is_string($_GET['id']??null)&&ctype_digit($_GET['id'])?(int)$_GET['id']:0;
$esMarca=str_starts_with($accion,'marca_');$editar=str_ends_with($accion,'_editar');
$registro=$editar?($esMarca?tipMarcaBuscar($pdo,$id):tipModeloBuscar($pdo,$id)):['nombre'=>'','marca_id'=>'','activo'=>1,'imagen'=>null,'version'=>0];
if (!$registro) {http_response_code(404);exit('La entrada del catálogo no existe.');}
$errores=[];$valores=$registro;
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    if ($accion==='lista') {http_response_code(400);exit('Selecciona una entrada del catálogo.');}
    $imagenNueva=null;
    foreach (['nombre','marca_id','version'] as $campo) $valores[$campo]=is_string($_POST[$campo]??null)?$_POST[$campo]:'';
    $valores['activo']=($_POST['activo']??'0')==='1'?1:0;
    try {
        if (!preg_match('/\A[0-9]{1,10}\z/D',$valores['version'])) throw new InvalidArgumentException('Recarga el formulario antes de guardar.');
        if ($esMarca) tipMarcaGuardar($pdo,$_POST['nombre']??null,$editar?$id:0,(int)$valores['version']);
        else {
            $archivo=$_FILES['imagen']??[];
            if (!is_array($archivo)) throw new InvalidArgumentException('La imagen no es válida.');
            $imagenNueva=tipSubirImagenModelo($archivo);
            tipModeloGuardar($pdo,$_POST,$editar?$id:0,(int)$valores['version'],$imagenNueva,($_POST['quitar_imagen']??'')==='1');
        }
        header('Location: telefonos_ip_catalogo.php?guardado=1',true,303);exit;
    } catch (InvalidArgumentException $e) {tipDescartarImagenModelo($imagenNueva);$errores[]=$e->getMessage();}
    catch (Throwable $e) {tipDescartarImagenModelo($imagenNueva);$errores[]='No se pudo guardar el catálogo. Vuelve a intentarlo.';}
}
$marcas=tipMarcas($pdo);$modelos=tipModelos($pdo);
$usos=$pdo->query('SELECT modelo_id,COUNT(*) total FROM telefonos_ip GROUP BY modelo_id')->fetchAll(PDO::FETCH_KEY_PAIR);
require __DIR__.'/includes/header.php';
?>
<main class="py-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3"><h1 class="h3">Marcas y modelos de telefonía IP</h1><a class="btn btn-outline-secondary" href="telefonos_ip.php">Volver a teléfonos IP</a></div>
    <?php if (($_GET['guardado']??'')==='1'): ?><p class="alert alert-success" role="status">Catálogo guardado.</p><?php endif; ?>
    <?php foreach ($errores as $error): ?><p class="alert alert-danger" role="alert"><?= tipH($error) ?></p><?php endforeach; ?>
    <?php if ($accion!=='lista'): ?>
        <section class="card card-body mb-4"><h2 class="h5"><?= $editar?'Editar':'Nueva entrada de' ?> <?= $esMarca?'marca':'modelo' ?></h2>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="_csrf" value="<?= tipH(inventarioCsrf()) ?>"><input type="hidden" name="version" value="<?= tipH($valores['version']) ?>">
                <div class="row g-3">
                    <?php if (!$esMarca): ?><div class="col-md-6"><label for="catalogo-marca" class="form-label">Marca</label><select class="form-select" id="catalogo-marca" name="marca_id" required><option value="">Selecciona una marca</option><?php foreach ($marcas as $marca): ?><option value="<?= (int)$marca['id'] ?>" <?= (string)$valores['marca_id']===(string)$marca['id']?'selected':'' ?>><?= tipH($marca['nombre']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                    <div class="col-md-6"><label for="catalogo-nombre" class="form-label"><?= $esMarca?'Nombre de la marca':'Nombre del modelo' ?></label><input id="catalogo-nombre" name="nombre" class="form-control" maxlength="100" value="<?= tipH($valores['nombre']) ?>" required></div>
                    <?php if (!$esMarca): ?>
                        <div class="col-12"><div class="form-check"><input id="catalogo-activo" name="activo" type="checkbox" value="1" class="form-check-input" <?= $valores['activo']?'checked':'' ?>><label for="catalogo-activo" class="form-check-label">Disponible para asignar a nuevos teléfonos</label></div><p class="form-text">Un modelo desactivado se conserva en las fichas y en el histórico de los terminales que ya lo utilizan.</p></div>
                        <div class="col-md-6"><label for="catalogo-imagen" class="form-label">Imagen de referencia del modelo</label><input id="catalogo-imagen" name="imagen" type="file" class="form-control" accept="image/jpeg,image/png,image/webp"><p class="form-text">JPEG, PNG o WebP; máximo 5 MB, 4096 píxeles por lado y 6 megapíxeles. La imagen se muestra en las fichas de este modelo.</p></div>
                        <div class="col-md-6"><?php if ($ruta=tipRutaImagenModelo($registro['imagen']??null)): ?><img class="img-thumbnail mb-2" src="<?= tipH($ruta) ?>" alt="<?= tipH($registro['nombre']) ?>" width="220" height="160" style="object-fit:contain"><div class="form-check"><input id="catalogo-quitar-imagen" type="checkbox" name="quitar_imagen" value="1" class="form-check-input"><label for="catalogo-quitar-imagen" class="form-check-label">Quitar imagen actual</label></div><?php else: ?><p class="text-muted">Sin imagen de referencia.</p><?php endif; ?></div>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar <?= $esMarca?'marca':'modelo' ?></button><a class="btn btn-outline-secondary" href="telefonos_ip_catalogo.php">Cancelar</a></div>
            </form>
        </section>
    <?php endif; ?>
    <div class="row g-3">
        <section class="col-lg-4"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Marcas</h2><a class="btn btn-sm btn-primary" href="?accion=marca_nueva">Nueva marca</a></div><div class="card-body"><ul class="list-group list-group-flush"><?php foreach ($marcas as $marca): ?><li class="list-group-item d-flex justify-content-between gap-2"><span><?= tipH($marca['nombre']) ?></span><a href="?accion=marca_editar&amp;id=<?= (int)$marca['id'] ?>">Editar</a></li><?php endforeach; ?></ul></div></div></section>
        <section class="col-lg-8"><div class="card"><div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Modelos</h2><a class="btn btn-sm btn-primary" href="?accion=modelo_nuevo">Nuevo modelo</a></div><div class="card-body"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Imagen</th><th>Marca y modelo</th><th>Disponibilidad</th><th>Terminales</th><th>Acciones</th></tr></thead><tbody>
            <?php foreach ($modelos as $modelo): ?><tr><td><?php if ($ruta=tipRutaImagenModelo($modelo['imagen'])): ?><img src="<?= tipH($ruta) ?>" alt="<?= tipH($modelo['marca'].' '.$modelo['nombre']) ?>" width="96" height="72" style="object-fit:contain" loading="lazy"><?php else: ?><span class="text-muted">Sin imagen</span><?php endif; ?></td><td><?= tipH($modelo['marca'].' '.$modelo['nombre']) ?></td><td><?= $modelo['activo']?'Disponible':'Desactivado' ?></td><td><?= (int)($usos[$modelo['id']]??0) ?></td><td><a class="btn btn-sm btn-outline-secondary" href="?accion=modelo_editar&amp;id=<?= (int)$modelo['id'] ?>">Editar</a></td></tr><?php endforeach; ?>
            <?php if (!$modelos): ?><tr><td colspan="5">Todavía no hay modelos. Añade una marca y su primer modelo.</td></tr><?php endif; ?>
        </tbody></table></div></div></div></section>
    </div>
</main>
<?php require __DIR__.'/includes/footer.php'; ?>
