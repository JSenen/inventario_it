<?php
require __DIR__.'/auth.php';require __DIR__.'/config.php';
$_SESSION['ua_csrf']??=bin2hex(random_bytes(32));header('Cache-Control: no-store, private');
require __DIR__.'/includes/header.php';
$admin=($_SESSION['rol']??'')==='admin';
?>
<link rel="stylesheet" href="assets/organizar_ubicaciones.css?v=<?= (int)filemtime(__DIR__.'/assets/organizar_ubicaciones.css') ?>">
<link rel="stylesheet" href="assets/sap_selector.css?v=<?= (int)filemtime(__DIR__.'/assets/sap_selector.css') ?>">
<main class="container-fluid py-3" id="organizador-ubicaciones" data-csrf="<?= htmlspecialchars($_SESSION['ua_csrf']) ?>" data-admin="<?= $admin?'1':'0' ?>">
<h1 class="h3">Organizar ubicaciones</h1>
<p>La estructura local es <strong>Ubicación → Departamento → Sección</strong>. Por ejemplo: ZONA → MANDO OPERACIONES → PLANA MAYOR OPERACIONES.</p>
<p>La <strong>ubicación física</strong> indica dónde está el activo. La <strong>ubicación técnica SAP</strong> indica a qué unidad pertenece. Cambiar una conserva la otra.</p>
<p class="small text-muted">Los valores anteriores se conservan como organización de referencia. Los activos sin revisión no se asignan automáticamente. Las SIM tienen asignación propia; mover un equipo o teléfono no mueve sus SIM automáticamente.</p>
<div class="d-flex gap-2 flex-wrap mb-3"><a class="btn btn-outline-secondary" href="ubicaciones_sap_revision.php">Revisar organización anterior</a><a class="btn btn-outline-secondary" href="ubicaciones_sap_catalogo.php">Consultar catálogo SAP</a><button type="button" class="btn btn-outline-primary" id="ua-recargar">Actualizar árboles y activos</button></div>
<div id="ua-aviso" role="status" aria-live="polite"></div>
<?php if($admin): ?>
<nav aria-label="Pasos de asignación"><ol class="ua-pasos">
<?php foreach([1=>'Seleccionar activos',2=>'Destino físico',3=>'Destino SAP',4=>'Revisar cambios'] as $paso=>$texto): ?><li><button type="button" class="btn btn-link p-0 text-start" data-ua-paso="<?= $paso ?>"><?= $paso ?>. <?= $texto ?></button></li><?php endforeach; ?>
</ol></nav><p id="ua-seleccion-resumen" role="status"></p>
<?php endif; ?>
<?php if($admin): ?>
<details class="card p-3 mb-3" id="ua-importador">
<summary class="h5 mb-0">Aprovechar ubicaciones que ya existen en el inventario</summary>
<div class="mt-3">
<p>Selecciona los nombres que sean lugares físicos. Puedes renombrarlos, colocarlos bajo una ubicación superior o llevar varias candidatas a un mismo destino existente. Los nombres originales y SAP se conservan.</p>
<label class="form-label" for="ua-importar-buscar">Buscar ubicación existente</label><input id="ua-importar-buscar" type="search" class="form-control mb-2" placeholder="Ej. Puerto, Aeropuerto o Zona">
<p id="ua-importar-cuenta" class="small text-muted"></p>
<div class="table-responsive ua-importar-tabla"><table class="table align-middle"><thead><tr><th><input type="checkbox" id="ua-importar-todas" aria-label="Seleccionar las candidatas visibles"></th><th>Ubicación anterior y activos</th><th>Destino físico</th><th>Nombre al crear</th><th>Superior al crear</th></tr></thead><tbody id="ua-importar-filas"></tbody></table></div>
<div class="form-check my-3"><input type="checkbox" class="form-check-input" id="ua-importar-estructura" checked><label class="form-check-label" for="ua-importar-estructura">Recuperar también los departamentos y sus secciones de cada ubicación</label></div>
<div class="form-check my-3"><input type="checkbox" class="form-check-input" id="ua-importar-asignar" checked><label class="form-check-label" for="ua-importar-asignar">Asignar también los equipos y teléfonos pendientes de ubicación física de las candidatas seleccionadas</label></div>
<p class="small text-muted">Los activos ya revisados no se trasladan. Las SIM mantienen su asignación propia. Si solo quieres recuperar los nombres, desmarca la asignación de activos. Máximo: 100 candidatas y 500 activos por lote.</p>
<button type="button" class="btn btn-primary" id="ua-importar-revisar">Revisar incorporación</button>
<div id="ua-importar-previa" class="mt-3" hidden><h3 class="h6">Vista previa · todavía sin guardar</h3><div id="ua-importar-resumen"></div><button type="button" class="btn btn-primary" id="ua-importar-guardar">Confirmar incorporación</button><button type="button" class="btn btn-outline-secondary" id="ua-importar-cancelar">Cancelar vista previa</button></div>
</div></details>
<?php endif; ?>
<div class="ua-paneles">
<?php foreach(['fisica'=>'Ubicación → departamentos → secciones','local'=>'Datos anteriores · referencia','sap'=>'Jerarquía SAP'] as $k=>$label): ?>
<section class="card p-3"><h2 class="h5"><?= $label ?></h2><label for="ua-buscar-<?= $k ?>" class="visually-hidden">Buscar en <?= $label ?></label><input id="ua-buscar-<?= $k ?>" type="search" class="form-control mb-2" placeholder="Buscar rama o código"><button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-ua-todos="<?= $k ?>">Ver todos los activos</button><div id="ua-arbol-<?= $k ?>" class="ua-arbol"></div><?php if ($k==='fisica'&&$admin): ?><button type="button" class="btn btn-sm btn-outline-primary mt-2" id="ua-nuevo-nodo">Crear ubicación, departamento o sección</button><button type="button" class="btn btn-sm btn-outline-primary mt-2" id="ua-importar-abrir">Aprovechar ubicaciones existentes</button><?php endif; ?></section>
<?php endforeach; ?>
</div>
<section id="ua-listado-panel" class="card p-3 mt-3"><h2 class="h5">Activos de la rama seleccionada</h2><p id="ua-rama">Todos los activos</p>
<div class="row g-2 mb-3"><div class="col-md-5"><label for="ua-buscar" class="form-label">Buscar activo</label><input class="form-control" id="ua-buscar" type="search" placeholder="Etiqueta, organización, ubicación física o SAP"></div><div class="col-md-3"><label class="form-label" for="ua-tipo">Tipo</label><select class="form-select" id="ua-tipo"><option value="">Todos</option><option value="equipo">Equipos</option><option value="telefono">Teléfonos</option><option value="sim">SIM</option></select></div><div class="col-md-4"><label class="form-label" for="ua-pendiente">Revisión</label><select class="form-select" id="ua-pendiente"><option value="">Todos</option><option value="fisica">Ubicación física pendiente</option><option value="sap">SAP pendiente</option><option value="alguna">Alguna pendiente</option></select></div></div>
<p><span id="ua-cuenta"></span> <button type="button" id="ua-vaciar" class="btn btn-sm btn-outline-secondary">Vaciar selección</button></p>
<div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th><input type="checkbox" id="ua-seleccionar" aria-label="Seleccionar los activos de esta página" <?= !$admin?'disabled':'' ?>></th><th>Activo</th><th>Organización de referencia</th><th>Ubicación física</th><th>Ubicación técnica SAP</th></tr></thead><tbody id="ua-activos"></tbody></table></div>
<div class="d-flex gap-2"><button class="btn btn-outline-secondary" id="ua-anterior" type="button">Anterior</button><span id="ua-pagina" class="align-self-center"></span><button class="btn btn-outline-secondary" id="ua-siguiente" type="button">Siguiente</button></div>
</section>
<?php if($admin): ?>
<section id="ua-asignacion-panel" class="card p-3 mt-3"><h2 class="h5">Asignar a los activos seleccionados</h2><p>Elige qué cambiar. «Conservar» mantiene el valor actual y su estado de revisión. «Sin asignación» confirma que has revisado ese dato y lo dejas vacío.</p>
<div class="row g-3"><div class="col-md-6" id="ua-paso-fisica"><label class="form-label" for="ua-destino-fisica">Ubicación física</label><select id="ua-destino-fisica" class="form-select"></select></div><div class="col-md-6" id="ua-paso-sap"><label class="form-label" for="ua-destino-sap">Ubicación técnica SAP</label><select id="ua-destino-sap" class="form-select"></select></div></div>
<p class="small mt-2">Puedes elegir «Conservar» si solo quieres cambiar uno de los destinos. <a href="manual_usuario.php#ayuda-ubicaciones">Ver ejemplo físico y SAP</a>.</p><button class="btn btn-primary mt-3 align-self-start" id="ua-previsualizar" type="button">Revisar cambios</button>
<div id="ua-previa" class="mt-3" hidden><h3 class="h6">Vista previa · todavía sin guardar</h3><div id="ua-resumen"></div><button class="btn btn-primary" type="button" id="ua-guardar">Confirmar y guardar lote</button><button class="btn btn-outline-secondary" type="button" id="ua-cancelar">Cancelar vista previa</button></div></section>
<section id="ua-editor-nodo" class="card p-3 mt-3" hidden><h2 class="h5">Crear o editar ubicación, departamento o sección</h2><form id="ua-form-nodo"><input type="hidden" name="id"><input type="hidden" name="version"><label for="ua-nivel-nodo" class="form-label">Tipo de rama</label><select class="form-select mb-2" id="ua-nivel-nodo" name="nivel"><option value="ubicacion">Ubicación</option><option value="departamento">Departamento de una ubicación</option><option value="seccion">Sección de un departamento</option></select><label class="form-label" for="ua-nombre-nodo">Nombre</label><input id="ua-nombre-nodo" class="form-control mb-2" name="nombre" required maxlength="150"><label class="form-label" for="ua-padre-nodo">Ubicación superior</label><select id="ua-padre-nodo" name="padre" class="form-select mb-2"></select><button class="btn btn-primary" type="submit">Guardar rama</button><button class="btn btn-outline-secondary" type="button" id="ua-cerrar-nodo">Cancelar</button></form></section>
<?php endif; ?>
</main><script src="assets/js/organizar_ubicaciones.js?v=<?= (int)filemtime(__DIR__.'/assets/js/organizar_ubicaciones.js') ?>" defer></script>
<?php if($admin): ?><script src="assets/js/ubicaciones_importacion.js?v=<?= (int)filemtime(__DIR__.'/assets/js/ubicaciones_importacion.js') ?>" defer></script><?php endif; ?>
<script src="assets/js/sap_selector.js?v=<?= (int)filemtime(__DIR__.'/assets/js/sap_selector.js') ?>" defer></script>
<?php if($admin): ?><script src="assets/js/organizador_pasos.js?v=1" defer></script><?php endif; ?>
<?php require __DIR__.'/includes/footer.php'; ?>
