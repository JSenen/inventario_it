<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/telefonos_ip_ui.php';
tipExigirPreparado($pdo);
$id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
$telefono = tipBuscar($pdo, $id);
if (!$telefono) { http_response_code(404); exit('El teléfono IP no existe.'); }
$nodos = tipCatalogo($pdo);
require __DIR__ . '/includes/header.php';
?>
<main class="py-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3"><div><h1 class="h3"><?= tipH(tipEtiquetaModelo($telefono)) ?></h1><p class="mb-0">Extensión <?= tipH($telefono['extension'] ?? 'sin asignar') ?> · <?= tipH($telefono['estado']) ?></p></div><div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="telefonos_ip.php<?= $telefono['estado'] === 'Baja definitiva' ? '?historico=1' : '' ?>">Volver al listado</a><?php if (($_SESSION['rol'] ?? '') === 'admin'): ?><a class="btn btn-primary" href="telefono_ip_editar.php?id=<?= $id ?>">Editar</a><?php endif; ?></div></div>
    <?php if ($ruta=tipRutaImagenModelo($telefono['modelo_imagen'])): ?><figure class="mb-3"><img class="img-thumbnail" src="<?= tipH($ruta) ?>" alt="<?= tipH(tipEtiquetaModelo($telefono)) ?>" width="320" height="240" style="object-fit:contain"><figcaption class="small text-muted">Imagen de referencia del modelo.</figcaption></figure><?php else: ?><p class="text-muted">Este modelo todavía no tiene imagen de referencia.</p><?php endif; ?>
    <section class="card card-body"><h2 class="h5">Datos del teléfono IP</h2><dl class="row mb-0">
        <?php foreach (['marca_nombre'=>'Marca','modelo_nombre'=>'Modelo','extension'=>'Extensión','ip'=>'Dirección IP','mac'=>'MAC','numero_serie'=>'Número de serie','estado'=>'Estado'] as $campo=>$etiqueta): ?><dt class="col-sm-4"><?= tipH($etiqueta) ?></dt><dd class="col-sm-8"><?= tipH($telefono[$campo] ?? 'Sin asignar') ?></dd><?php endforeach; ?>
        <dt class="col-sm-4">Ubicación física</dt><dd class="col-sm-8"><?= tipH($telefono['fisica_id'] !== null ? (uaRuta($nodos, $telefono['fisica_id']) ?: 'Ubicación no disponible') : 'Sin ubicación asignada') ?></dd>
        <dt class="col-sm-4">Observaciones</dt><dd class="col-sm-8 text-break"><?= nl2br(tipH($telefono['observaciones'] ?: 'Sin observaciones')) ?></dd>
    </dl></section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
