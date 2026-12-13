<?php
require 'auth.php';
require __DIR__ . '/config.php';
require __DIR__ . '/includes/plano_red.php';
header('Cache-Control: no-store, private');
$tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : 'intranet';
if (!in_array($tipo, PLANO_RED_TIPOS, true)) { http_response_code(400); exit('Plano no válido.'); }
$_SESSION['plano_red_csrf'] ??= bin2hex(random_bytes(32));
$esEditor = puedeEditarPlanoRed($pdo, (int)$_SESSION['usuario_id']);
$errorPlano = null;
try {
    ensurePlanoRedSchema($pdo);
    $plano = cargarPlanoRed($pdo, $tipo);
    $equipos = equiposPlanoRed($pdo, array_column($plano['documento']['nodos'], 'equipo_id'));
} catch (Throwable $e) { error_log('plano_red: '.$e->getMessage()); $errorPlano='No se ha podido cargar el plano. Vuelve a intentarlo; no se ha sustituido su contenido.'; }
require __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/plano_red.css">
<div class="container-fluid mt-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h4 mb-0"><i class="bi bi-diagram-3" aria-hidden="true"></i> Plano de red</h2>
        <a href="plano_red_referencia.php" class="btn btn-sm btn-outline-secondary">Ver dibujo anterior</a>
    </div>
    <nav class="nav nav-pills gap-2 mb-3" aria-label="Infraestructura de red">
        <a class="nav-link <?= $tipo === 'intranet' ? 'active' : '' ?>" <?= $tipo === 'intranet' ? 'aria-current="page"' : '' ?> href="plano_red.php?tipo=intranet">Intranet corporativa · 10.52…</a>
        <a class="nav-link <?= $tipo === 'internet' ? 'active' : '' ?>" <?= $tipo === 'internet' ? 'aria-current="page"' : '' ?> href="plano_red.php?tipo=internet">Internet · racks y routers propios</a>
    </nav>
    <p class="text-muted small">Cada infraestructura tiene su propio plano. Añade elementos y registra sus conexiones; las IP no determinan el cableado ni añaden dispositivos automáticamente. <?= $esEditor ? 'Los cambios se aplican al pulsar «Guardar plano».' : 'Modo consulta. La edición está reservada a administradores.' ?></p>
    <?php if ($errorPlano): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($errorPlano) ?></div><?php else: ?>
    <div id="plano-mensaje" class="alert" role="status" aria-live="polite" hidden></div>
    <div class="card mb-3"><div class="card-body d-flex flex-wrap align-items-end gap-2">
        <div class="flex-grow-1"><label for="plano-buscar" class="form-label">Buscar en este plano</label><input id="plano-buscar" type="search" class="form-control" placeholder="Nombre, etiqueta, IP, hostname…"></div>
        <div><label for="plano-ubicacion" class="form-label">Ubicación</label><select id="plano-ubicacion" class="form-select"><option value="">Todas</option></select></div>
        <div><label for="plano-rack" class="form-label">Rack</label><select id="plano-rack" class="form-select"><option value="">Todos</option></select></div>
        <button id="plano-limpiar" class="btn btn-outline-secondary" type="button">Quitar filtros</button>
    </div></div>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <?php if ($esEditor): ?>
        <button id="plano-nuevo" type="button" class="btn btn-primary">Añadir elemento</button>
        <button id="plano-conectar" type="button" class="btn btn-outline-primary">Añadir conexión</button>
        <button id="plano-ordenar" type="button" class="btn btn-outline-secondary" title="Ordena todos los elementos, incluidos los ocultos por los filtros">Ordenar plano</button>
        <button id="plano-deshacer" type="button" class="btn btn-outline-secondary" disabled>Deshacer</button>
        <button id="plano-guardar" type="button" class="btn btn-success" disabled>Guardar plano</button>
        <?php endif; ?>
        <div class="btn-group" role="group" aria-label="Zoom del plano"><button id="plano-zoom-menos" class="btn btn-outline-secondary" type="button" aria-label="Alejar">−</button><button id="plano-zoom-reset" class="btn btn-outline-secondary" type="button">100%</button><button id="plano-zoom-mas" class="btn btn-outline-secondary" type="button" aria-label="Acercar">+</button></div>
        <button id="plano-ajustar" class="btn btn-outline-secondary" type="button">Ajustar vista</button>
        <span id="plano-estado" class="small text-muted ms-auto" aria-live="polite">Sin cambios</span>
    </div>
    <div class="row g-3">
        <div class="col-xl-9">
            <div id="plano-viewport" tabindex="0" aria-label="Plano de red interactivo. Desplázate para recorrerlo y selecciona un elemento para consultar su ficha.">
                <div id="plano-espacio"><div id="plano-mundo">
                    <svg id="plano-enlaces" xmlns="http://www.w3.org/2000/svg" aria-label="Conexiones entre elementos"></svg>
                    <div id="plano-nodos"></div>
                </div></div>
            </div>
            <p id="plano-vacio" class="p-3 text-center border rounded mt-2" hidden></p>
            <div class="small text-muted my-2"><span class="plano-leyenda cobre"></span> Cobre <span class="plano-leyenda fibra ms-2"></span> Fibra <span class="plano-leyenda wifi ms-2"></span> Wi-Fi <span class="plano-leyenda otro ms-2"></span> Otro · <span id="plano-recuento"></span></div>
            <p class="small text-muted"><?= $esEditor ? 'Arrastra los elementos para colocarlos. También puedes editar X e Y desde su ficha. Con un elemento enfocado, las flechas lo mueven; Mayús aumenta el paso. Deshacer recupera cambios mientras mantengas esta página abierta.' : 'Selecciona un elemento para ver sus datos y acceder al inventario.' ?></p>
        </div>
        <aside class="col-xl-3"><div class="card"><div class="card-header">Elemento / conexión</div><div id="plano-detalle" class="card-body"><p class="text-muted mb-0">Selecciona un elemento o una conexión del plano.</p></div></div></aside>
    </div>
    <details class="card mt-3" open><summary class="card-header">Conexiones del plano (según los filtros)</summary><div id="plano-lista-enlaces" class="card-body"></div></details>
    <?php if ($esEditor): ?>
    <dialog id="plano-editor-nodo" class="plano-dialogo" aria-labelledby="plano-titulo-nodo"><form id="plano-form-nodo" class="p-4">
        <h3 id="plano-titulo-nodo" class="h5">Elemento del plano</h3>
        <input type="hidden" name="id"><input type="hidden" name="equipo_id">
        <div class="row g-3">
            <div class="col-sm-6"><label for="nodo-nombre" class="form-label">Nombre</label><input id="nodo-nombre" name="nombre" class="form-control" maxlength="100" required></div>
            <div class="col-sm-6"><label for="nodo-tipo" class="form-label">Tipo</label><select id="nodo-tipo" name="tipo" class="form-select"><?php foreach (['rack'=>'Rack','router'=>'Router','switch'=>'Switch','firewall'=>'Firewall','panel'=>'Panel de parcheo','toma'=>'Toma','equipo'=>'Equipo','ap'=>'Punto de acceso','otro'=>'Otro'] as $valor=>$nombre): ?><option value="<?= $valor ?>"><?= $nombre ?></option><?php endforeach; ?></select></div>
            <div class="col-sm-6"><label for="nodo-ubicacion" class="form-label">Ubicación (opcional)</label><input id="nodo-ubicacion" name="ubicacion" class="form-control" maxlength="100" placeholder="Si está vacío, usa la del equipo vinculado"></div>
            <div class="col-sm-6"><label for="nodo-rack" class="form-label">Rack (opcional)</label><select id="nodo-rack" name="rack_id" class="form-select"></select></div>
            <div class="col-6"><label for="nodo-x" class="form-label">Posición X</label><input id="nodo-x" name="x" type="number" min="0" max="8000" step="0.1" class="form-control" required></div>
            <div class="col-6"><label for="nodo-y" class="form-label">Posición Y</label><input id="nodo-y" name="y" type="number" min="0" max="8000" step="0.1" class="form-control" required></div>
            <div class="col-12"><label for="nodo-notas" class="form-label">Notas (opcional)</label><textarea id="nodo-notas" name="notas" class="form-control" maxlength="500" rows="2"></textarea></div>
        </div>
        <div class="border rounded p-3 my-3"><strong>Vínculo al inventario</strong><p id="nodo-vinculo" class="small mb-2"></p><button id="nodo-buscar-equipo" type="button" class="btn btn-sm btn-outline-primary">Buscar dispositivo</button> <button id="nodo-desvincular" type="button" class="btn btn-sm btn-outline-secondary">Sin vínculo</button><p class="form-text mb-0">Opcional para racks, tomas y elementos sin ficha. Vincular un equipo no modifica sus datos ni crea conexiones automáticamente.</p></div>
        <p id="nodo-error" class="text-danger" role="alert" hidden></p>
        <div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-outline-secondary" data-cerrar="plano-editor-nodo">Cancelar</button><button class="btn btn-primary">Aplicar al plano</button></div>
    </form></dialog>
    <dialog id="plano-editor-enlace" class="plano-dialogo" aria-labelledby="plano-titulo-enlace"><form id="plano-form-enlace" class="p-4">
        <h3 id="plano-titulo-enlace" class="h5">Conexión entre dispositivos</h3><input type="hidden" name="id">
        <div class="row g-3">
            <div class="col-sm-6"><label for="enlace-origen" class="form-label">Origen</label><select id="enlace-origen" name="origen" class="form-select" required></select></div>
            <div class="col-sm-6"><label for="enlace-destino" class="form-label">Destino</label><select id="enlace-destino" name="destino" class="form-select" required></select></div>
            <div class="col-sm-6"><label for="enlace-puerto-origen" class="form-label">Puerto de origen (opcional)</label><input id="enlace-puerto-origen" name="puerto_origen" class="form-control" maxlength="40" placeholder="Ej. Gi1/0/24"></div>
            <div class="col-sm-6"><label for="enlace-puerto-destino" class="form-label">Puerto de destino (opcional)</label><input id="enlace-puerto-destino" name="puerto_destino" class="form-control" maxlength="40" placeholder="Ej. LAN 1"></div>
            <div class="col-12"><label for="enlace-medio" class="form-label">Medio</label><select id="enlace-medio" name="medio" class="form-select"><option value="cobre">Cobre</option><option value="fibra">Fibra</option><option value="wifi">Wi-Fi</option><option value="otro">Otro</option></select></div>
            <div class="col-12"><label for="enlace-notas" class="form-label">Notas (opcional)</label><textarea id="enlace-notas" name="notas" class="form-control" maxlength="500" rows="2"></textarea></div>
        </div><p id="enlace-error" class="text-danger mt-3" role="alert" hidden></p>
        <div class="d-flex justify-content-end gap-2 mt-3"><button type="button" class="btn btn-outline-secondary" data-cerrar="plano-editor-enlace">Cancelar</button><button class="btn btn-primary">Aplicar conexión</button></div>
    </form></dialog>
    <dialog id="plano-buscador-equipo" class="plano-dialogo" aria-labelledby="plano-titulo-buscar"><div class="p-4">
        <h3 id="plano-titulo-buscar" class="h5">Buscar en el inventario</h3><form id="plano-form-buscar" class="d-flex gap-2"><input id="plano-buscar-equipo" type="search" class="form-control" maxlength="100" placeholder="Etiqueta, IP (10.52…), hostname, serie o tipo" aria-label="Buscar dispositivo"><button class="btn btn-primary">Buscar</button></form>
        <p class="form-text">Se muestran hasta 30 coincidencias. Puedes vincular un dispositivo a este plano de forma expresa, independientemente de su IP.</p><div id="plano-resultados-equipo" aria-live="polite"></div>
        <button type="button" class="btn btn-outline-secondary mt-3" data-cerrar="plano-buscador-equipo">Cerrar</button>
    </div></dialog>
    <?php endif; ?>
    <script id="plano-datos" type="application/json"><?= json_encode(['plano'=>$plano,'equipos'=>(object)$equipos,'editable'=>$esEditor,'csrf'=>$_SESSION['plano_red_csrf']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?></script>
    <script src="assets/js/plano_red.js" defer></script>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
