<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/telefonos_ip_ui.php';
tipExigirPreparado($pdo);
$nodos = tipCatalogo($pdo);
$consulta = tipConsulta($_GET, $nodos);
$historico = $consulta['historico'];
$filtros = $consulta['filtros'];
$s = $pdo->prepare("SELECT COUNT(*) " . tipFrom() . " {$consulta['where']}");
$s->execute($consulta['params']);
$total = (int)$s->fetchColumn();
$pagina = max(1, is_string($_GET['p'] ?? null) ? (int)$_GET['p'] : 1);
$paginas = max(1, (int)ceil($total / 50));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * 50;
$s = $pdo->prepare("SELECT " . tipSelect() . " " . tipFrom() . " {$consulta['where']} ORDER BY t.extension, t.id LIMIT 50 OFFSET $offset");
$s->execute($consulta['params']);
$telefonos = $s->fetchAll(PDO::FETCH_ASSOC);
$resumen = $historico ? null : tipResumen($pdo, $nodos);
$params = array_merge($filtros, ['historico'=>$historico ? '1' : '0']);
$modelos = tipModelos($pdo);
$admin = ($_SESSION['rol'] ?? '') === 'admin';
require __DIR__ . '/includes/header.php';
?>
<main class="py-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <div><h1 class="h3 mb-1"><?= $historico ? 'Histórico de teléfonos IP' : 'Teléfonos IP' ?></h1><p class="text-muted mb-0">Inventario de terminales y sus modelos</p></div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="telefonos_ip.php<?= $historico ? '' : '?historico=1' ?>"><?= $historico ? 'Volver al listado general' : 'Ver bajas definitivas' ?></a>
            <?php if ($admin): ?><a class="btn btn-outline-primary" href="telefonos_ip_catalogo.php">Marcas y modelos</a><a class="btn btn-primary" href="telefono_ip_nuevo.php">Nuevo teléfono IP</a><?php endif; ?>
        </div>
    </div>
    <?php if ($historico): ?>
        <p class="alert alert-dark">Solo bajas definitivas. Estos terminales quedan fuera del listado general y sus estadísticas.</p>
    <?php else: ?>
        <details class="filter-options mb-3"><summary>Resumen de telefonía IP</summary>
            <div class="row g-2 my-2">
                <?php foreach (['total'=>'Total', 'Activo'=>'Activos', 'Almacén'=>'En almacén', 'Averiado'=>'Averiados', 'Baja'=>'Baja pendiente', 'sin_ubicacion'=>'Sin ubicación'] as $clave=>$titulo): ?>
                    <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body"><h2 class="h6 text-muted"><?= tipH($titulo) ?></h2><p class="fs-3 mb-0"><?= (int)$resumen[$clave] ?></p></div></div></div>
                <?php endforeach; ?>
            </div>
            <p class="small mt-3">Recuentos sin bajas definitivas.</p><ul class="list-inline"><?php foreach ($resumen['modelos'] as $grupo): ?><li class="list-inline-item"><?= tipH($grupo['nombre']) ?>: <strong><?= $grupo['total'] ?></strong></li><?php endforeach; ?></ul>
            <div class="card mb-3"><div class="card-header">Ubicaciones físicas con más teléfonos IP · Top 5</div><div class="card-body">
                <table class="table table-sm mb-0"><thead><tr><th>Ubicación / departamento / sección</th><th class="text-end">Teléfonos IP</th></tr></thead><tbody>
                    <?php foreach ($resumen['ubicaciones'] as $grupo): ?><tr><td><?= tipH($grupo['nombre']) ?></td><td class="text-end"><?= $grupo['total'] ?></td></tr><?php endforeach; ?>
                    <?php if (!$resumen['ubicaciones']): ?><tr><td colspan="2">Sin ubicaciones asignadas.</td></tr><?php endif; ?>
                </tbody></table>
            </div></div>
        </details>
    <?php endif; ?>
    <form method="get" class="card card-body mb-3">
        <input type="hidden" name="historico" value="<?= $historico ? '1' : '0' ?>">
        <div class="row g-2 align-items-end">
            <div class="col-md-4"><label for="tip-q" class="form-label">Buscar</label><input id="tip-q" class="form-control" type="search" name="q" maxlength="120" value="<?= tipH($filtros['q']) ?>" placeholder="Extensión, IP, MAC, serie o ubicación"></div>
            <div class="col-md-2"><label for="tip-modelo" class="form-label">Marca y modelo</label><select id="tip-modelo" name="modelo_id" class="form-select"><option value="">Todos</option><?php foreach ($modelos as $modelo): ?><option value="<?= (int)$modelo['id'] ?>" <?= $filtros['modelo_id']===(string)$modelo['id']?'selected':'' ?>><?= tipH($modelo['marca'].' '.$modelo['nombre']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label for="tip-estado" class="form-label">Estado</label><select id="tip-estado" name="estado" class="form-select"><option value="">Todos</option><?php foreach ($historico ? ['Baja definitiva'] : array_diff(tipEstados(), ['Baja definitiva']) as $estado): ?><option value="<?= tipH($estado) ?>" <?= $filtros['estado'] === $estado ? 'selected' : '' ?>><?= tipH($estado) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label for="tip-fisica" class="form-label">Ubicación física</label><select id="tip-fisica" name="fisica_id" class="form-select"><?php tipOpcionesFisicas($nodos, $filtros['fisica_id'], true); ?></select><output id="tip-ruta" for="tip-fisica" class="form-text text-break fw-semibold" style="white-space: normal; overflow-wrap: anywhere" hidden></output><script src="assets/js/telefonos_ip_ruta.js?v=1" defer></script></div>
            <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit">Filtrar</button><a class="btn btn-outline-secondary" href="telefonos_ip.php<?= $historico ? '?historico=1' : '' ?>">Limpiar</a><a class="btn btn-outline-success" href="telefonos_ip_export.php?<?= tipH(http_build_query($params)) ?>">Exportar CSV</a></div>
        </div>
    </form>
    <p><?= $total ?> teléfonos IP<?= $filtros['q'] !== '' ? ' encontrados' : '' ?> · Página <?= $pagina ?> de <?= $paginas ?></p>
    <div class="table-responsive"><table class="table table-striped table-hover align-middle">
        <thead><tr><th>Extensión</th><th>Modelo</th><th>IP</th><th>Ubicación física</th><th>MAC</th><th>Número de serie</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($telefonos as $telefono): ?>
            <tr><td><a href="telefono_ip_ver.php?id=<?= (int)$telefono['id'] ?>"><?= tipH($telefono['extension'] ?? 'Sin extensión') ?></a></td><td><?php if ($ruta=tipRutaImagenModelo($telefono['modelo_imagen'])): ?><img src="<?= tipH($ruta) ?>" alt="" width="64" height="48" style="object-fit:contain" loading="lazy"><?php endif; ?> <?= tipH(tipEtiquetaModelo($telefono)) ?></td><td><?= tipH($telefono['ip'] ?? 'Sin IP asignada') ?></td><td><?= tipH($telefono['fisica_id'] !== null ? (uaRuta($nodos, $telefono['fisica_id']) ?: 'Ubicación no disponible') : 'Sin ubicación asignada') ?></td><td class="text-nowrap"><?= tipH($telefono['mac'] ?? '—') ?></td><td><?= tipH($telefono['numero_serie'] ?? '—') ?></td><td><?= tipH($telefono['estado']) ?></td><td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="telefono_ip_ver.php?id=<?= (int)$telefono['id'] ?>">Ver</a><?php if ($admin): ?> <a class="btn btn-sm btn-outline-secondary" href="telefono_ip_editar.php?id=<?= (int)$telefono['id'] ?>">Editar</a><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$telefonos): ?><tr><td colspan="8" class="text-center text-muted">No hay teléfonos IP con estos filtros.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <nav class="d-flex gap-2" aria-label="Páginas de teléfonos IP">
        <?php if ($pagina > 1): ?><a class="btn btn-outline-secondary" href="?<?= tipH(http_build_query(array_merge($params, ['p'=>$pagina-1]))) ?>">Anterior</a><?php endif; ?>
        <?php if ($pagina < $paginas): ?><a class="btn btn-outline-secondary" href="?<?= tipH(http_build_query(array_merge($params, ['p'=>$pagina+1]))) ?>">Siguiente</a><?php endif; ?>
    </nav>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
