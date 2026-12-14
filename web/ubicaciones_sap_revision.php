<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';
require_once __DIR__ . '/includes/secciones_departamento.php';
require_once __DIR__ . '/includes/organizacion_local.php';

ensureUbicacionesSchema($pdo);
ensureEquivalenciasSapSchema($pdo);
ensureSeccionesDepartamentoSchema($pdo);
ensureRamasLocalesSchema($pdo);
require_once __DIR__ . '/includes/telefonia_organizacion.php';
ensureTelefoniaOrganizacionSchema($pdo);

$catalogo = $pdo->query("
    SELECT sap.codigo, sap.denominacion, sap.codigo_superior, superior.denominacion AS superior
    FROM ubicaciones_tecnicas_sap sap
    LEFT JOIN ubicaciones_tecnicas_sap superior ON superior.codigo = sap.codigo_superior
    ORDER BY sap.codigo
")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

$grupos = $pdo->query("
    SELECT ubicacion, departamento, seccion, SUM(equipos) AS equipos, SUM(telefonos) AS telefonos
    FROM (
        SELECT UPPER(TRIM(COALESCE(e.ubicacion, ''))) AS ubicacion,
               UPPER(TRIM(COALESCE(e.departamento, ''))) AS departamento,
               UPPER(TRIM(COALESCE(s.nombre, ''))) AS seccion,
               1 AS equipos, 0 AS telefonos
        FROM equipos e
        LEFT JOIN secciones s ON s.id = e.seccion_id
        UNION ALL
        SELECT UPPER(TRIM(COALESCE(ubicacion, ''))),
               UPPER(TRIM(COALESCE(departamento, ''))),
               UPPER(TRIM(COALESCE(seccion, ''))), 0, 1
        FROM telefonos
        UNION ALL
        SELECT ubicacion, departamento, seccion, 0, 0 FROM ramas_locales
    ) activos
    GROUP BY ubicacion COLLATE utf8mb4_bin, departamento COLLATE utf8mb4_bin, seccion COLLATE utf8mb4_bin
    ORDER BY equipos + telefonos DESC, ubicacion, departamento, seccion
")->fetchAll(PDO::FETCH_ASSOC);


$esAdmin = ($_SESSION['rol'] ?? '') === 'admin';
$_SESSION['equivalencias_sap_csrf'] ??= bin2hex(random_bytes(32));
$error = null;

$gruposPorClave = [];
foreach ($grupos as $grupo) {
    $clave = hash('sha256', serialize([$grupo['ubicacion'], $grupo['departamento'], $grupo['seccion']]));
    $gruposPorClave[$clave] = $grupo;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!$esAdmin || !is_string($csrf) || !hash_equals($_SESSION['equivalencias_sap_csrf'], $csrf)) {
        http_response_code(403);
        exit('Acceso restringido.');
    }

    $clave = (string)($_POST['grupo'] ?? '');
    $grupo = $gruposPorClave[$clave] ?? null;
    $departamentoSap = trim((string)($_POST['departamento_sap'] ?? ''));
    $seccionSap = trim((string)($_POST['seccion_sap'] ?? ''));

    if ($grupo === null) {
        $error = 'El grupo ya no está disponible.';
    } elseif (($_POST['accion'] ?? '') === 'extension_rama') {
        try {
            guardarExtensionRama($pdo, $grupo, (string)($_POST['nivel_extension'] ?? ''), $_POST['extension'] ?? '');
            header('Location: ubicaciones_sap_revision.php?extension_guardada=1', true, 303); exit;
        } catch (InvalidArgumentException | RuntimeException $e) { $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar la extensión. No se ha confirmado el cambio.'; }
    } elseif (($_POST['accion'] ?? '') === 'eliminar_departamento_local') {
        try {
            $claveDestino = (string)($_POST['destino_departamento'] ?? '');
            $destino = $claveDestino === '' ? null : ($gruposPorClave[$claveDestino] ?? null);
            if ($claveDestino !== '' && $destino === null) throw new RuntimeException('El destino ya no está disponible.');
            eliminarDepartamentoLocal($pdo, $grupo, $destino);
            header('Location: ubicaciones_sap_revision.php?departamento_eliminado=1', true, 303);
            exit;
        } catch (RuntimeException $e) {
            $error = $e instanceof PDOException ? 'No se pudo eliminar el departamento. No se ha aplicado ningún cambio.' : $e->getMessage();
        }
    } elseif (($_POST['accion'] ?? '') === 'eliminar_seccion_local') {
        try {
            $claveDestino = (string)($_POST['destino_local'] ?? '');
            $destino = $claveDestino === '' ? null : ($gruposPorClave[$claveDestino] ?? null);
            if ($claveDestino !== '' && $destino === null) throw new RuntimeException('El destino ya no está disponible.');
            eliminarSeccionLocal($pdo, $grupo, $destino);
            header('Location: ubicaciones_sap_revision.php?seccion_eliminada=1', true, 303);
            exit;
        } catch (RuntimeException $e) {
            $error = $e instanceof PDOException ? 'No se pudo eliminar la sección. No se ha aplicado ningún cambio.' : $e->getMessage();
        }
    } elseif (($_POST['accion'] ?? '') === 'crear_seccion_local') {
        try {
            crearSeccionLocal($pdo, $grupo, trim((string)($_POST['nombre_local'] ?? '')));
            header('Location: ubicaciones_sap_revision.php?organizacion_guardada=1', true, 303);
            exit;
        } catch (RuntimeException $e) {
            $error = $e instanceof PDOException ? 'No se pudo crear la sección.' : $e->getMessage();
        }
    } elseif (($_POST['accion'] ?? '') === 'renombrar') {
        try {
            renombrarRamaLocal($pdo, $grupo, (string)($_POST['nivel'] ?? ''), trim((string)($_POST['nombre_local'] ?? '')));
            header('Location: ubicaciones_sap_revision.php?organizacion_guardada=1', true, 303);
            exit;
        } catch (RuntimeException $e) {
            $error = $e instanceof PDOException ? 'No se pudo guardar la corrección. No se ha aplicado ningún cambio.' : $e->getMessage();
        }
    } elseif (($_POST['accion'] ?? '') === 'quitar') {
        try { quitarEquivalenciaLocal($pdo,$grupo); }
        catch (RuntimeException $e) { $error='No se pudo retirar la equivalencia. No se ha confirmado el cambio.'; }
    } elseif (!isset($catalogo[$departamentoSap]) || ($seccionSap !== '' && !isset($catalogo[$seccionSap]))) {
        $error = 'Selecciona códigos que existan en el catálogo SAP.';
    } else {
        $superior = $catalogo[$seccionSap]['codigo_superior'] ?? null;
        $visitados = [];
        while ($superior !== null && $superior !== $departamentoSap && !isset($visitados[$superior])) {
            $visitados[$superior] = true;
            $superior = $catalogo[$superior]['codigo_superior'] ?? null;
        }

        if ($seccionSap !== '' && ($seccionSap === $departamentoSap || $superior !== $departamentoSap)) {
            $error = 'La sección SAP debe depender del departamento SAP seleccionado.';
        } else {
            try {
                confirmarOrganizacionSap($pdo, $grupo, $departamentoSap, $seccionSap === '' ? null : $seccionSap, $catalogo, isset($_POST['usar_nombres_sap']));
                header('Location: ubicaciones_sap_revision.php?organizacion_guardada=1', true, 303);
                exit;
            } catch (RuntimeException $e) {
                $error = $e instanceof PDOException ? 'No se pudo confirmar SAP. No se ha aplicado ningún cambio.' : $e->getMessage();
            }
        }
    }

    if ($error === null) {
        header('Location: ubicaciones_sap_revision.php#grupo-' . $clave, true, 303);
        exit;
    }
}

$confirmadas = [];
foreach ($pdo->query('SELECT * FROM equivalencias_sap') as $equivalencia) {
    $clave = hash('sha256', serialize([$equivalencia['ubicacion'], $equivalencia['departamento'], $equivalencia['seccion']]));
    $confirmadas[$clave] = $equivalencia;
}

$extensionesRamas = [];
foreach ($pdo->query('SELECT * FROM ramas_extensiones') as $contacto) $extensionesRamas[serialize([$contacto['ubicacion'], $contacto['departamento'], $contacto['seccion']])] = $contacto['extension'];
$extensionesDepartamentos = $pdo->query('SELECT UPPER(TRIM(nombre)), extension FROM departamentos ORDER BY id DESC')->fetchAll(PDO::FETCH_KEY_PAIR);
$extensionesSecciones = $pdo->query('SELECT UPPER(TRIM(nombre)), extension FROM secciones ORDER BY id DESC')->fetchAll(PDO::FETCH_KEY_PAIR);
function extensionRamaVisible(array $grupo, string $nivel): ?string {
    global $extensionesRamas, $extensionesDepartamentos, $extensionesSecciones;
    $clave = serialize([$grupo['ubicacion'], $grupo['departamento'], $nivel === 'departamento' ? '' : $grupo['seccion']]);
    return array_key_exists($clave, $extensionesRamas) ? $extensionesRamas[$clave] : ($nivel === 'departamento' ? ($extensionesDepartamentos[$grupo['departamento']] ?? null) : ($extensionesSecciones[$grupo['seccion']] ?? null));
}
$ramasPropias = [];
foreach ($pdo->query('SELECT ubicacion, departamento, seccion FROM ramas_locales') as $rama) {
    $ramasPropias[hash('sha256', serialize([$rama['ubicacion'], $rama['departamento'], $rama['seccion']]))] = true;
}
$destinosDepartamento = [];
foreach ($confirmadas as $equivalencia) {
    $claveDep = serialize([$equivalencia['ubicacion'], $equivalencia['departamento']]);
    $destinosDepartamento[$claveDep][$equivalencia['departamento_sap']] = true;
}

$codigosGuardados = $pdo->query("
    SELECT UPPER(TRIM(nombre)), NULLIF(TRIM(ubicacion_tecnica_sap), '')
    FROM ubicaciones ORDER BY id DESC
")->fetchAll(PDO::FETCH_KEY_PAIR);

$porSeccion = [
    'AUTOMOVILISMO' => ['AUTOMOVILISMO' => '20700800A', 'EQUIPO CONDUCTORES' => '20700800A'],
    'PLANA MAYOR' => ['PERSONAL' => '20700101', 'OPERACIONES' => '20700102', 'LOGISTICO' => '20700103'],
    'POLICIA JUDICIAL' => ['LABORATORIO CRIMINALISTICA' => '20701220', 'GOA' => '20701200F'],
];
$porDepartamento = [
    'SIGC' => '20701100',
    'POLICIA JUDICIAL' => '20701200',
    'PLANA MAYOR' => '20700100',
    'IAE BARCELONA' => '20700200',
    'IAE ZONA' => '20700200',
    'I.A.E. ZONA' => '20700200',
    'I.A.E.' => '20700200',
    'OPC' => '20700107',
    'UGE' => '20700400',
    'JURIDICO' => '20700300',
    'PSICOLOGIA' => '20700900',
    'UPRONAZ' => '20700111',
    'AUTOMOVILISMO' => '20700800',
    'SALA COORDINACION POLICIAL' => '20700106',
];

foreach ($gruposPorClave as &$grupo) {
    $sede = $grupo['ubicacion'];
    $departamento = strtr($grupo['departamento'], ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    $seccion = strtr($grupo['seccion'], ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    $actual = $codigosGuardados[$sede] ?? null;

    $candidato = match ($sede) {
        'ZONA' => $porSeccion[$departamento][$seccion] ?? $porDepartamento[$departamento] ?? null,
        'PUERTO' => $departamento === 'GEAS' && $seccion === 'GEAS' ? '20700600' : null,
        'CUARTEL SAN PABLO' => $porSeccion[$departamento][$seccion] ?? null,
        'I.A.E.BARCELONA' => $departamento === 'I.A.E.' ? '20700200' : null,
        default => null,
    };
    $esSeccion = $candidato !== null && isset($porSeccion[$departamento][$seccion]);
    $grupo['departamento_propuesto'] = $esSeccion ? ($catalogo[$candidato]['codigo_superior'] ?? null) : $candidato;
    $grupo['seccion_propuesta'] = $esSeccion ? $candidato : null;
    $grupo['actual'] = $actual;
}
unset($grupo);

require_once 'includes/header.php';
?>

<div class="container-fluid mt-4">
<div class="alert alert-info"><strong>Ubicación física y SAP por activo:</strong> usa el nuevo <a href="organizar_ubicaciones.php">organizador visual</a> para asignarlas de forma independiente. Esta pantalla conserva los departamentos, secciones y equivalencias de referencia; sus cambios no sustituyen las asignaciones revisadas de cada activo.</div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="mb-0"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Equivalencias SAP</h2>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($esAdmin): ?>
                <a href="ubicaciones_sap_catalogo.php" class="btn btn-outline-primary"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Editar catálogo SAP</a>
            <?php endif; ?>
            <a href="admin_catalogos.php?tab=ubicaciones" class="btn btn-outline-secondary">Volver a ubicaciones</a>
        </div>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (isset($_GET['extension_guardada'])): ?><div class="alert alert-success" role="status">Extensión guardada para esta rama.</div><?php endif; ?>
    <?php if (isset($_GET['departamento_eliminado'])): ?>
        <div class="alert alert-success" role="status">Departamento eliminado de esta ubicación. Sus secciones y registros se han trasladado si se seleccionó un destino.</div>
    <?php endif; ?>
    <?php if (isset($_GET['seccion_eliminada'])): ?>
        <div class="alert alert-success" role="status">Sección eliminada de esta rama. Los registros trasladados conservan la sección de destino.</div>
    <?php endif; ?>
    <?php if (isset($_GET['organizacion_guardada'])): ?>
        <div class="alert alert-success" role="status">Rama corregida. Los registros con el mismo destino se muestran agrupados.</div>
    <?php endif; ?>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-end gap-3">
            <div class="flex-grow-1">
                <label for="buscar-grupo-sap" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Buscar grupo o código SAP</label>
                <input id="buscar-grupo-sap" type="search" class="form-control" placeholder="Ej. Conductores, Zona o 20700800A">
            </div>
            <div>
                <label for="estado-grupo-sap" class="form-label">Estado</label>
                <select id="estado-grupo-sap" class="form-select">
                    <option value="">Todos</option>
                    <option value="propuesta">Por validar</option>
                    <option value="pendiente">Sin equivalencia</option>
                    <option value="sede">Solo código de sede</option>
                    <option value="confirmada">Confirmada</option>
                </select>
            </div>
            <div id="recuento-grupos-sap" class="small text-muted pb-2" aria-live="polite"><?= count($gruposPorClave) ?> grupos</div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <label for="vista-sap" class="form-label mb-0">Organizar vista</label>
        <select id="vista-sap" class="form-select w-auto">
            <option value="local">Árbol de mi inventario</option>
            <option value="sap">Árbol según SAP / Alfil</option>
            <option value="tabla">Tabla</option>
        </select>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="expandir-sap">Desplegar todo</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="plegar-sap">Plegar todo</button>
    </div>
    <p class="text-muted small">Abre las ramas para ver ubicaciones, departamentos y secciones. Al confirmar SAP puedes adoptar sus nombres en el inventario y añadir secciones propias sin código SAP. Las propuestas solo se confirman al guardar.</p>
    <div id="arbol-equivalencias-sap" class="sap-tree mb-3" aria-label="Organización de las equivalencias"></div>
    <div class="card" id="tabla-equivalencias-sap">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col" class="ps-3">Grupo del inventario</th>
                        <th scope="col">Registros</th>
                        <th scope="col"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Equivalencia SAP</th>
                        <th scope="col">Estado</th>
                        <?php if ($esAdmin): ?><th scope="col" class="pe-3 text-end">Acción</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($gruposPorClave as $claveGrupo => $grupoActual): ?>
                        <?php
                        $confirmada = $confirmadas[$claveGrupo] ?? null;
                        $esPropia = isset($ramasPropias[$claveGrupo]);
                        $destinosDep = array_keys($destinosDepartamento[serialize([$grupoActual['ubicacion'], $grupoActual['departamento']])] ?? []);
                        $depReferencia = $esPropia && count($destinosDep) === 1 ? (string)$destinosDep[0] : null;
                        $depSap = $confirmada ? $confirmada['departamento_sap'] : ($grupoActual['departamento_propuesto'] ?? $depReferencia);
                        $secSap = $confirmada ? $confirmada['seccion_sap'] : $grupoActual['seccion_propuesta'];
                        $estado = $confirmada ? 'confirmada' : ($esPropia ? 'pendiente' : ($depSap !== null ? 'propuesta' : ($grupoActual['actual'] !== null ? 'sede' : 'pendiente')));
                        [$estadoTexto, $color] = match ($estado) {
                            'confirmada' => ['Confirmada', 'success'],
                            'propuesta' => ['Por validar', 'warning'],
                            'sede' => ['Solo código de sede', 'info'],
                            default => ['Sin equivalencia', 'secondary'],
                        };
                        if ($esPropia && !$confirmada) $estadoTexto = 'Sección propia · sin equivalencia SAP';
                        $sede = $grupoActual['ubicacion'] !== '' ? $grupoActual['ubicacion'] : 'Sin ubicación';
                        $extensionDep = extensionRamaVisible($grupoActual, 'departamento');
                        $extensionSec = extensionRamaVisible($grupoActual, 'seccion');
                        $unidadLocal = implode(' / ', array_filter([$grupoActual['departamento'], $grupoActual['seccion']], 'strlen'));
                        ?>
                        <tr id="grupo-<?= $claveGrupo ?>" data-grupo-sap data-estado="<?= $estado ?>"
                            data-ubicacion="<?= htmlspecialchars($grupoActual['ubicacion']) ?>"
                            data-departamento-local="<?= htmlspecialchars($grupoActual['departamento']) ?>"
                            data-seccion-local="<?= htmlspecialchars($grupoActual['seccion']) ?>"
                            data-destino-sap="<?= htmlspecialchars($secSap ?? $depSap ?? '') ?>">
                            <td class="ps-3">
                                <div class="fw-semibold"><?= htmlspecialchars($sede) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars($unidadLocal ?: 'Sin departamento ni sección') ?></div>
                                <?php if ($extensionDep): ?><div class="small">Ext. departamento: <?= htmlspecialchars($extensionDep) ?></div><?php endif; ?>
                                <?php if ($extensionSec && $grupoActual['seccion'] !== ''): ?><div class="small">Ext. sección: <?= htmlspecialchars($extensionSec) ?></div><?php endif; ?>
                            </td>
                            <td class="small text-nowrap">
                                <div><?= (int)$grupoActual['equipos'] ?> equipos</div>
                                <div><?= (int)$grupoActual['telefonos'] ?> teléfonos</div>
                            </td>
                            <td>
                                <?php if ($esPropia && !$confirmada): ?><div class="small text-muted">Sección local sin código SAP propio</div><?php endif; ?>
                                <?php if ($depSap !== null): ?>
                                    <div><span class="fw-semibold"><?= htmlspecialchars($depSap) ?></span> <?= htmlspecialchars($catalogo[$depSap]['denominacion'] ?? '') ?></div>
                                <?php endif; ?>
                                <?php if ($secSap !== null): ?>
                                    <div class="small"><span class="fw-semibold"><?= htmlspecialchars($secSap) ?></span> <?= htmlspecialchars($catalogo[$secSap]['denominacion'] ?? '') ?></div>
                                <?php endif; ?>
                                <?php $unidadSap = $catalogo[$secSap ?? $depSap ?? ''] ?? []; ?>
                                <?php if (!empty($unidadSap['codigo_superior']) && $unidadSap['codigo_superior'] !== $depSap): ?>
                                    <div class="small text-muted">Superior <?= htmlspecialchars($unidadSap['codigo_superior'] . ' ' . ($unidadSap['superior'] ?? '')) ?></div>
                                <?php endif; ?>
                                <?php if ($grupoActual['actual'] !== null): ?>
                                    <div class="small text-muted">Sede <?= htmlspecialchars($grupoActual['actual']) ?> <?= htmlspecialchars($catalogo[$grupoActual['actual']]['denominacion'] ?? '') ?></div>
                                <?php elseif ($depSap === null): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge text-bg-<?= $color ?>"><?= $estadoTexto ?></span></td>
                            <?php if ($esAdmin): ?>
                                <td class="pe-3 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                            data-editar-sap="<?= $claveGrupo ?>"
                                            data-titulo="<?= htmlspecialchars($sede . ($unidadLocal === '' ? '' : ' · ' . $unidadLocal)) ?>"
                                            data-departamento="<?= htmlspecialchars($depSap ?? '') ?>"
                                            data-seccion="<?= htmlspecialchars($secSap ?? '') ?>"
                                            data-confirmada="<?= $confirmada ? '1' : '0' ?>">
                                        <?= $confirmada ? 'Editar SAP' : ($depSap === null ? 'Asignar SAP' : 'Revisar SAP') ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-corregir-local="<?= $claveGrupo ?>"
                                        data-ubicacion="<?= htmlspecialchars($grupoActual['ubicacion']) ?>"
                                        data-departamento="<?= htmlspecialchars($grupoActual['departamento']) ?>"
                                        data-seccion="<?= htmlspecialchars($grupoActual['seccion']) ?>">Corregir nombres</button>
                                    <button type="button" class="btn btn-sm btn-outline-success mt-1" data-crear-seccion="<?= $claveGrupo ?>" data-departamento="<?= htmlspecialchars($sede . ' → ' . $grupoActual['departamento']) ?>">Añadir sección propia</button>
                                    <?php if ($grupoActual['departamento'] !== ''): ?><button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-extension-rama="<?= $claveGrupo ?>" data-extension-dep="<?= htmlspecialchars($extensionDep ?? '') ?>" data-extension-sec="<?= htmlspecialchars($extensionSec ?? '') ?>">Extensión telefónica</button><?php endif; ?>
                                    <?php if ($grupoActual['departamento'] !== ''): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger mt-1" data-eliminar-departamento="<?= $claveGrupo ?>">Eliminar departamento</button>
                                    <?php endif; ?>
                                    <?php if ($grupoActual['seccion'] !== ''): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger mt-1" data-eliminar-seccion="<?= $claveGrupo ?>">Eliminar sección</button>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="sin-grupos-sap" hidden><td colspan="<?= $esAdmin ? 5 : 4 ?>" class="p-4 text-center text-muted">No hay grupos que coincidan con los filtros.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($esAdmin): ?>
    <dialog id="editar-equivalencia-sap" class="border-0 rounded shadow p-0" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-equivalencia-sap">
        <form method="post" class="p-4">
            <h3 id="titulo-equivalencia-sap" class="h5 mb-1"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Equivalencia SAP</h3>
            <p class="text-muted mb-3" id="grupo-elegido-sap"></p>
            <?php if ($error !== null): ?>
                <p class="text-danger" id="error-editor-sap"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
            <input type="hidden" name="grupo">
            <div class="mb-3">
                <label for="departamento-sap" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Departamento SAP</label>
                <input id="departamento-sap" name="departamento_sap" list="catalogo-sap" class="form-control" maxlength="100" required placeholder="Busca por código o nombre" aria-describedby="nombre-departamento-sap">
                <div id="nombre-departamento-sap" class="form-text"></div>
            </div>
            <div class="mb-3">
                <label for="seccion-sap" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Sección SAP <span class="text-muted">(opcional)</span></label>
                <input id="seccion-sap" name="seccion_sap" list="secciones-sap" class="form-control" maxlength="100" placeholder="Elige una sección del departamento" aria-describedby="nombre-seccion-sap">
                <div id="nombre-seccion-sap" class="form-text"></div>
            </div>
            <div class="form-check mb-3">
                <input type="checkbox" id="usar-nombres-sap" name="usar_nombres_sap" class="form-check-input" checked>
                <label for="usar-nombres-sap" class="form-check-label">Adoptar los nombres SAP en el inventario</label>
                <p class="form-text">El departamento cambiará de nombre en toda esta ubicación. La sección de este grupo adoptará el nombre SAP si eliges una; sin sección SAP se conserva la sección local.</p>
                <p id="vista-previa-nombres-sap" class="small" aria-live="polite"></p>
            </div>
            <details class="mb-3" open>
                <summary class="fw-semibold mb-2">Elegir en el árbol SAP / Alfil</summary>
                <label for="nivel-arbol-sap" class="form-label">Al pulsar una unidad, asignarla como</label>
                <select id="nivel-arbol-sap" class="form-select mb-2">
                    <option value="departamento">Departamento (reinicia la sección)</option>
                    <option value="seccion">Sección del departamento seleccionado</option>
                </select>
                <input type="search" id="buscar-unidad-sap" class="form-control mb-2" placeholder="Buscar unidad por nombre o código" aria-label="Buscar en el árbol SAP">
                <div id="selector-arbol-sap" class="sap-tree sap-picker" aria-label="Catálogo jerárquico SAP"></div>
                <p class="form-text">Elige primero el departamento y después, si corresponde, una sección descendiente. También puedes usar los campos de código.</p>
            </details>
            <div class="d-flex flex-wrap justify-content-end gap-2">
                <button class="btn btn-outline-danger me-auto" name="accion" value="quitar" formnovalidate hidden>Quitar equivalencia</button>
                <button type="button" class="btn btn-outline-secondary" id="cerrar-equivalencia-sap">Cancelar</button>
                <button class="btn btn-primary">Guardar equivalencia</button>
            </div>
        </form>
    </dialog>
    <dialog id="extension-rama" class="border-0 rounded shadow p-4" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-extension-rama">
        <form method="post">
            <h3 id="titulo-extension-rama" class="h5">Extensión de esta rama</h3><p id="ruta-extension-rama"></p>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>"><input type="hidden" name="grupo"><input type="hidden" name="accion" value="extension_rama">
            <label for="nivel-extension" class="form-label">Asignar a</label><select id="nivel-extension" name="nivel_extension" class="form-select mb-3"><option value="departamento">Departamento en esta ubicación</option><option value="seccion">Sección en este departamento y ubicación</option></select>
            <label for="telefono-extension" class="form-label">Extensión (opcional)</label><input id="telefono-extension" type="tel" name="extension" maxlength="20" class="form-control mb-3">
            <p class="form-text">Esta extensión solo afecta a la rama seleccionada. Déjala vacía para indicar que no tiene extensión.</p>
            <button type="button" id="cancelar-extension-rama" class="btn btn-outline-secondary">Cancelar</button><button class="btn btn-primary">Guardar extensión</button>
        </form>
    </dialog>
    <dialog id="eliminar-departamento-local" class="border-0 rounded shadow p-4" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-eliminar-departamento">
        <form method="post">
            <h3 id="titulo-eliminar-departamento" class="h5">Eliminar departamento de esta ubicación</h3>
            <p id="ruta-eliminar-departamento"></p>
            <p id="contenido-eliminar-departamento" aria-live="polite"></p>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
            <input type="hidden" name="grupo"><input type="hidden" name="accion" value="eliminar_departamento_local">
            <label for="destino-eliminar-departamento" class="form-label">Trasladar todas sus secciones y registros a</label>
            <select id="destino-eliminar-departamento" name="destino_departamento" class="form-select mb-3"></select>
            <p class="small text-muted">Incluye toda la rama, aunque esté oculta por los filtros. Las secciones con el mismo nombre se agrupan en el destino. Se retiran las equivalencias SAP del origen y se conservan las del destino. Los departamentos homónimos de otras ubicaciones permanecen intactos. Si no hay destino, cancela y corrige o crea primero el departamento receptor.</p>
            <button type="button" id="cancelar-eliminar-departamento" class="btn btn-outline-secondary">Cancelar</button>
            <button class="btn btn-danger">Eliminar departamento</button>
        </form>
    </dialog>
    <dialog id="eliminar-seccion-local" class="border-0 rounded shadow p-4" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-eliminar-seccion">
        <form method="post">
            <h3 id="titulo-eliminar-seccion" class="h5">Eliminar sección de esta rama</h3>
            <p id="ruta-eliminar-seccion"></p>
            <p id="registros-eliminar-seccion" aria-live="polite"></p>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
            <input type="hidden" name="grupo"><input type="hidden" name="accion" value="eliminar_seccion_local">
            <label for="destino-eliminar-seccion" class="form-label">Trasladar los registros a</label>
            <select id="destino-eliminar-seccion" name="destino_local" class="form-select mb-3"></select>
            <p class="small text-muted">Solo se elimina la sección de esta ubicación y departamento, junto con su equivalencia SAP local. Se conserva la equivalencia del destino. Las secciones homónimas de otras ramas y el catálogo SAP permanecen intactos. Si no hay destino, cancela y crea primero otra sección.</p>
            <button type="button" id="cancelar-eliminar-seccion" class="btn btn-outline-secondary">Cancelar</button>
            <button class="btn btn-danger">Eliminar sección</button>
        </form>
    </dialog>
    <dialog id="crear-seccion-local" class="border-0 rounded shadow p-4" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-crear-seccion">
        <form method="post">
            <h3 id="titulo-crear-seccion" class="h5">Añadir sección propia</h3>
            <p id="departamento-crear-seccion"></p>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
            <input type="hidden" name="grupo"><input type="hidden" name="accion" value="crear_seccion_local">
            <label for="nombre-crear-seccion" class="form-label">Nombre de la sección</label>
            <input id="nombre-crear-seccion" name="nombre_local" class="form-control mb-3" required maxlength="100" placeholder="Ej. Jefe Conductores">
            <p class="small text-muted">Se crea en esta ubicación y departamento sin código SAP. Aparecerá en el árbol aunque aún no tenga equipos ni teléfonos, y podrás asignarle registros desde sus formularios.</p>
            <button type="button" id="cancelar-crear-seccion" class="btn btn-outline-secondary">Cancelar</button>
            <button class="btn btn-primary">Crear sección</button>
        </form>
    </dialog>
    <dialog id="corregir-rama-local" class="border-0 rounded shadow p-4" style="width:min(36rem, calc(100% - 2rem))" aria-labelledby="titulo-corregir-local">
        <form method="post">
            <h3 id="titulo-corregir-local" class="h5">Corregir una rama del inventario</h3>
            <p id="ruta-corregir-local" class="text-muted"></p>
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
            <input type="hidden" name="grupo">
            <input type="hidden" name="accion" value="renombrar">
            <label for="nivel-local" class="form-label">Qué quieres corregir</label>
            <select id="nivel-local" name="nivel" class="form-select mb-3">
                <option value="seccion">Esta sección, solo en este departamento y ubicación</option>
                <option value="departamento">Este departamento, solo en esta ubicación (incluye sus secciones)</option>
                <option value="ubicacion">Esta ubicación completa (incluye departamentos y secciones)</option>
            </select>
            <label for="nombre-local" class="form-label">Nombre correcto</label>
            <input id="nombre-local" name="nombre_local" class="form-control mb-3" maxlength="100" required>
            <p id="alcance-corregir-local" class="small" aria-live="polite"></p>
            <p class="small text-muted">Se actualizarán los equipos, teléfonos y equivalencias SAP de la rama. Si el nombre ya existe, se agruparán los registros. Las equivalencias SAP incompatibles impiden guardar. Los nombres compartidos en otras ramas y los catálogos anteriores se conservan.</p>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" id="cancelar-corregir-local" class="btn btn-outline-secondary">Cancelar</button>
                <button class="btn btn-primary">Guardar corrección</button>
            </div>
        </form>
    </dialog>
    <datalist id="catalogo-sap">
        <?php foreach ($catalogo as $codigoSap => $unidad): ?>
            <option value="<?= htmlspecialchars((string)$codigoSap) ?>"><?= htmlspecialchars($unidad['denominacion']) ?></option>
        <?php endforeach; ?>
    </datalist>
    <datalist id="secciones-sap"></datalist>
<?php endif; ?>

<style>
.sap-tree ul { list-style: none; padding-left: 1.2rem; margin: .35rem 0; border-left: 1px solid #ced4da; }
.sap-tree > ul { padding-left: 0; border: 0; }
.sap-tree summary { cursor: pointer; padding: .4rem; overflow-wrap: anywhere; }
.sap-tree summary:hover { background: #eef4fa; }
.sap-tree .sap-group { border: 1px solid #dee2e6; border-radius: .4rem; padding: .75rem; margin: .5rem 0; background: var(--bs-body-bg, white); overflow-wrap: anywhere; }
.sap-picker { max-height: 20rem; overflow: auto; }
.sap-picker button { text-align: left; white-space: normal; }
</style>
<script>
(() => {
    const catalogo = <?= json_encode((object)$catalogo, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?>;
    const buscar = document.getElementById('buscar-grupo-sap');
    const estado = document.getElementById('estado-grupo-sap');
    const filas = [...document.querySelectorAll('[data-grupo-sap]')];
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const textos = filas.map(fila => normalizar(fila.textContent).replace(/\s+/g, ' '));

    const vista = document.getElementById('vista-sap');
    const arbol = document.getElementById('arbol-equivalencias-sap');
    try {
        const guardada = sessionStorage.getItem('vista-equivalencias-sap');
        if (['local', 'sap', 'tabla'].includes(guardada)) vista.value = guardada;
    } catch {}

    function rutaSap(codigo) {
        const ruta = [], vistos = new Set();
        while (codigo && Object.hasOwn(catalogo, codigo) && !vistos.has(codigo)) {
            vistos.add(codigo);
            ruta.unshift(codigo + ' · ' + catalogo[codigo].denominacion);
            codigo = catalogo[codigo].codigo_superior;
        }
        return ruta;
    }
    function dibujarArbol() {
        arbol.replaceChildren();
        document.getElementById('tabla-equivalencias-sap').hidden = vista.value !== 'tabla';
        arbol.hidden = vista.value === 'tabla';
        for (const id of ['expandir-sap', 'plegar-sap']) document.getElementById(id).hidden = arbol.hidden;
        if (arbol.hidden) return;
        const raiz = { hijos: new Map(), grupos: [] };
        filas.filter(fila => !fila.hidden).forEach(fila => {
            const ruta = vista.value === 'local'
                ? [fila.dataset.ubicacion, fila.dataset.departamentoLocal, fila.dataset.seccionLocal]
                : rutaSap(fila.dataset.destinoSap);
            if (!ruta.length) ruta.push('Sin equivalencia SAP');
            let nodo = raiz;
            ruta.forEach(nombre => {
                if (!nodo.hijos.has(nombre)) nodo.hijos.set(nombre, { hijos: new Map(), grupos: [] });
                nodo = nodo.hijos.get(nombre);
            });
            nodo.grupos.push(fila);
        });
        function render(nodo, contenedor, nivel, ruta = []) {
            const ul = document.createElement('ul');
            contenedor.append(ul);
            [...nodo.hijos].sort(([a], [b]) => a.localeCompare(b, 'es', { numeric: true })).forEach(([nombre, hijo]) => {
                const li = document.createElement('li'), detalles = document.createElement('details'), titulo = document.createElement('summary');
                titulo.textContent = nombre || ['Sin ubicación', 'Sin departamento', 'Sin sección'][nivel];
                detalles.open = nivel === 0 || Boolean(buscar.value || estado.value);
                detalles.append(titulo);
                li.append(detalles);
                ul.append(li);
                const rutaHija = [...ruta, nombre];
                if (vista.value === 'local') {
                    const parametros = new URLSearchParams();
                    const campos = ['ubicacion', 'departamento', 'seccion'];

                    rutaHija.forEach((valor, indice) => parametros.set(campos[indice], valor));
                    const enlace = document.createElement('a');
                    enlace.href = 'equipos_rama.php?' + parametros.toString();
                    enlace.className = 'btn btn-sm btn-outline-primary my-1';
                    enlace.textContent = 'Ver equipos';
                    detalles.append(enlace);
                }
                render(hijo, detalles, nivel + 1, rutaHija);
            });
            nodo.grupos.forEach(fila => {
                const li = document.createElement('li');
                li.className = 'sap-group';
                [...fila.cells].forEach(celda => {
                    const bloque = document.createElement('div');
                    bloque.className = 'mb-1';
                    [...celda.childNodes].forEach(elemento => bloque.append(elemento.cloneNode(true)));
                    li.append(bloque);
                });
                ul.append(li);
            });
        }
        render(raiz, arbol, 0);
        if (!raiz.hijos.size) arbol.textContent = 'No hay grupos que coincidan con los filtros.';
    }
    vista.addEventListener('change', () => {
        try { sessionStorage.setItem('vista-equivalencias-sap', vista.value); } catch {}
        dibujarArbol();
    });
    for (const [id, abierto] of [['expandir-sap', true], ['plegar-sap', false]]) {
        document.getElementById(id).addEventListener('click', () => arbol.querySelectorAll('details').forEach(nodo => nodo.open = abierto));
    }
    function filtrar() {
        const terminos = normalizar(buscar.value).split(/\s+/).filter(Boolean);
        let visibles = 0;
        filas.forEach((fila, i) => {
            fila.hidden = Boolean(estado.value && fila.dataset.estado !== estado.value)
                || !terminos.every(termino => textos[i].includes(termino));
            if (!fila.hidden) visibles++;
        });
        document.getElementById('recuento-grupos-sap').textContent = visibles + (visibles === 1 ? ' grupo' : ' grupos');
        document.getElementById('sin-grupos-sap').hidden = visibles !== 0;
        dibujarArbol();
    }
    buscar.addEventListener('input', filtrar);
    estado.addEventListener('change', filtrar);
    filtrar();

    const gruposLocales = <?= json_encode((object)$gruposPorClave, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?>;
    const editorExtension = document.getElementById('extension-rama');
    if (editorExtension) {
        const formExtension = editorExtension.querySelector('form');
        let botonExtension;
        function actualizarExtension() { formExtension.elements.extension.value = formExtension.elements.nivel_extension.value === 'departamento' ? botonExtension.dataset.extensionDep : botonExtension.dataset.extensionSec; }
        document.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-extension-rama]');
            if (!boton) return;
            botonExtension = boton;
            const grupo = gruposLocales[boton.dataset.extensionRama];
            formExtension.elements.grupo.value = boton.dataset.extensionRama;
            formExtension.elements.nivel_extension.value = 'departamento';
            formExtension.elements.nivel_extension.options[1].disabled = !grupo.seccion;
            document.getElementById('ruta-extension-rama').textContent = [grupo.ubicacion, grupo.departamento, grupo.seccion].filter(Boolean).join(' → ');
            actualizarExtension(); editorExtension.showModal();
        });
        formExtension.elements.nivel_extension.addEventListener('change', actualizarExtension);
        document.getElementById('cancelar-extension-rama').addEventListener('click', () => editorExtension.close());
    }
    const eliminarDepartamento = document.getElementById('eliminar-departamento-local');
    if (eliminarDepartamento) {
        document.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-eliminar-departamento]');
            if (!boton) return;
            const clave = boton.dataset.eliminarDepartamento, grupo = gruposLocales[clave];
            const rama = Object.values(gruposLocales).filter(g => g.ubicacion === grupo.ubicacion && g.departamento === grupo.departamento);
            const equipos = rama.reduce((total, g) => total + Number(g.equipos), 0);
            const telefonos = rama.reduce((total, g) => total + Number(g.telefonos), 0);
            const secciones = new Set(rama.map(g => g.seccion).filter(Boolean)).size;
            const ocupada = equipos + telefonos + secciones > 0;
            const form = eliminarDepartamento.querySelector('form'), destino = form.elements.destino_departamento;
            form.elements.grupo.value = clave;
            document.getElementById('ruta-eliminar-departamento').textContent = grupo.ubicacion + ' → ' + grupo.departamento;
            document.getElementById('contenido-eliminar-departamento').textContent = secciones + ' secciones, ' + equipos + ' equipos y ' + telefonos + ' teléfonos. ' + (ocupada ? 'Debes elegir un departamento de destino.' : 'El departamento está vacío.');
            destino.replaceChildren(new Option(ocupada ? 'Selecciona un departamento de destino' : 'Sin traslado (departamento vacío)', ''));
            const vistos = new Set();
            for (const [id, candidato] of Object.entries(gruposLocales)) {
                if (candidato.ubicacion === grupo.ubicacion && candidato.departamento && candidato.departamento !== grupo.departamento && !vistos.has(candidato.departamento)) {
                    vistos.add(candidato.departamento);
                    destino.add(new Option(candidato.departamento, id));
                }
            }
            destino.required = ocupada;
            eliminarDepartamento.showModal();
        });
        document.getElementById('cancelar-eliminar-departamento').addEventListener('click', () => eliminarDepartamento.close());
    }
    const eliminarSeccion = document.getElementById('eliminar-seccion-local');
    if (eliminarSeccion) {
        document.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-eliminar-seccion]');
            if (!boton) return;
            const clave = boton.dataset.eliminarSeccion, grupo = gruposLocales[clave];
            const form = eliminarSeccion.querySelector('form'), destino = form.elements.destino_local;
            form.elements.grupo.value = clave;
            document.getElementById('ruta-eliminar-seccion').textContent = [grupo.ubicacion, grupo.departamento, grupo.seccion].join(' → ');
            const ocupada = Number(grupo.equipos) + Number(grupo.telefonos) > 0;
            document.getElementById('registros-eliminar-seccion').textContent = grupo.equipos + ' equipos y ' + grupo.telefonos + ' teléfonos. ' + (ocupada ? 'Debes elegir otra sección para trasladarlos.' : 'La sección está vacía y puede eliminarse sin traslado.');
            destino.replaceChildren(new Option(ocupada ? 'Selecciona una sección de destino' : 'Sin traslado (sección vacía)', ''));
            for (const [id, candidata] of Object.entries(gruposLocales)) {
                if (id !== clave && candidata.ubicacion === grupo.ubicacion && candidata.departamento === grupo.departamento && candidata.seccion) destino.add(new Option(candidata.seccion, id));
            }
            destino.required = ocupada;
            eliminarSeccion.showModal();
        });
        document.getElementById('cancelar-eliminar-seccion').addEventListener('click', () => eliminarSeccion.close());
    }
    const crearSeccion = document.getElementById('crear-seccion-local');
    if (crearSeccion) {
        document.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-crear-seccion]');
            if (!boton) return;
            crearSeccion.querySelector('form').reset();
            crearSeccion.querySelector('[name=grupo]').value = boton.dataset.crearSeccion;
            document.getElementById('departamento-crear-seccion').textContent = boton.dataset.departamento;
            crearSeccion.showModal();
        });
        document.getElementById('cancelar-crear-seccion').addEventListener('click', () => crearSeccion.close());
    }
    const correccion = document.getElementById('corregir-rama-local');
    if (correccion) {
        const formLocal = correccion.querySelector('form');
        const nivelLocal = formLocal.elements.nivel;
        let origenLocal;
        function actualizarCorreccion() {
            formLocal.elements.nombre_local.value = origenLocal[nivelLocal.value];
            const afectadas = filas.filter(fila => {
                const boton = fila.querySelector('[data-corregir-local]');
                return boton.dataset.ubicacion === origenLocal.ubicacion
                    && (nivelLocal.value === 'ubicacion' || boton.dataset.departamento === origenLocal.departamento)
                    && (nivelLocal.value !== 'seccion' || boton.dataset.seccion === origenLocal.seccion);
            });
            document.getElementById('alcance-corregir-local').textContent = 'Se corregirán ' + afectadas.length + ' grupos de esta rama, incluidos los ocultos por los filtros.';
        }
        document.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-corregir-local]');
            if (!boton) return;
            origenLocal = boton.dataset;
            formLocal.elements.grupo.value = boton.dataset.corregirLocal;
            nivelLocal.value = 'seccion';
            document.getElementById('ruta-corregir-local').textContent = [origenLocal.ubicacion || 'Sin ubicación', origenLocal.departamento || 'Sin departamento', origenLocal.seccion || 'Sin sección'].join(' → ');
            actualizarCorreccion();
            correccion.showModal();
        });
        nivelLocal.addEventListener('change', actualizarCorreccion);
        document.getElementById('cancelar-corregir-local').addEventListener('click', () => correccion.close());
    }
    const dialogo = document.getElementById('editar-equivalencia-sap');
    if (!dialogo) return;

    const formulario = dialogo.querySelector('form');
    const dep = formulario.elements.departamento_sap;
    const sec = formulario.elements.seccion_sap;
    const lista = document.getElementById('secciones-sap');
    const errorEditor = document.getElementById('error-editor-sap');
    const obtener = codigo => Object.hasOwn(catalogo, codigo) ? catalogo[codigo] : null;

    function mostrarNombre(campo, destino) {
        document.getElementById('vista-previa-nombres-sap').textContent = 'Departamento: ' + (obtener(dep.value.trim())?.denominacion ?? 'Selecciona una unidad SAP') + ' → Sección: ' + (obtener(sec.value.trim())?.denominacion ?? 'Se conserva el nombre local');
        const unidad = obtener(campo.value.trim());
        document.getElementById(destino).textContent = unidad
            ? unidad.denominacion + (unidad.codigo_superior ? ' · Superior ' + unidad.codigo_superior + ' ' + (unidad.superior ?? '') : '')
            : '';
    }

    function actualizarSecciones() {
        sec.setCustomValidity('');
        const codigoDep = dep.value.trim();
        mostrarNombre(dep, 'nombre-departamento-sap');
        lista.replaceChildren();
        if (obtener(codigoDep)) {
            for (const [codigo, unidad] of Object.entries(catalogo)) {
                if (codigo === codigoDep) continue;
                let superior = unidad.codigo_superior;
                const visitados = new Set();
                while (superior && superior !== codigoDep && !visitados.has(superior)) {
                    visitados.add(superior);
                    superior = obtener(superior)?.codigo_superior;
                }
                if (superior === codigoDep) {
                    const opcion = document.createElement('option');
                    opcion.value = codigo;
                    opcion.textContent = unidad.denominacion;
                    lista.append(opcion);
                }
            }
        }
        mostrarNombre(sec, 'nombre-seccion-sap');
    }

    function abrir(boton, datos = null) {
        sec.setCustomValidity('');
        document.getElementById('usar-nombres-sap').checked = true;
        document.getElementById('nivel-arbol-sap').value = 'departamento';
        formulario.elements.grupo.value = boton.dataset.editarSap;
        document.getElementById('grupo-elegido-sap').textContent = boton.dataset.titulo;
        dep.value = datos?.departamento ?? boton.dataset.departamento;
        sec.value = datos?.seccion ?? boton.dataset.seccion;
        formulario.querySelector('[value="quitar"]').hidden = boton.dataset.confirmada !== '1';
        if (errorEditor) errorEditor.hidden = !datos;
        actualizarSecciones();
        dialogo.showModal();
        dep.focus();
    }

    document.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-editar-sap]');
        if (boton) abrir(boton);
    });
    const selector = document.getElementById('selector-arbol-sap');
    const buscarUnidad = document.getElementById('buscar-unidad-sap');
    function dibujarSelector() {
        selector.replaceChildren();
        const hijos = new Map(), visitados = new Set();
        for (const [codigo, unidad] of Object.entries(catalogo)) {
            const padre = Object.hasOwn(catalogo, unidad.codigo_superior) ? String(unidad.codigo_superior) : '';
            if (!hijos.has(padre)) hijos.set(padre, []);
            hijos.get(padre).push(codigo);
        }
        const termino = normalizar(buscarUnidad.value);
        function agregar(codigo, contenedor) {
            if (visitados.has(codigo)) return false;
            visitados.add(codigo);
            const unidad = catalogo[codigo], li = document.createElement('li');
            const detalles = document.createElement('details'), titulo = document.createElement('summary');
            titulo.textContent = codigo + ' · ' + unidad.denominacion;
            detalles.append(titulo);
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-sm btn-outline-primary ms-2';
            boton.textContent = 'Elegir ' + codigo;
            boton.addEventListener('click', () => {
                if (document.getElementById('nivel-arbol-sap').value === 'departamento') {
                    dep.value = codigo;
                    sec.value = '';
                    actualizarSecciones();
                } else {
                    const permitida = [...lista.options].some(opcion => opcion.value === codigo);
                    if (!permitida) {
                        sec.setCustomValidity('Elige una sección descendiente del departamento seleccionado.');
                        sec.reportValidity();
                        return;
                    }
                    sec.value = codigo;
                    sec.setCustomValidity('');
                    mostrarNombre(sec, 'nombre-seccion-sap');
                }
            });
            detalles.append(boton);
            const ul = document.createElement('ul');
            let coincideHijo = false;
            (hijos.get(codigo) || []).forEach(hijo => { if (agregar(hijo, ul)) coincideHijo = true; });
            detalles.append(ul);
            const coincide = !termino || normalizar(titulo.textContent).includes(termino) || coincideHijo;
            detalles.open = Boolean(termino);
            li.append(detalles);
            li.hidden = !coincide;
            contenedor.append(li);
            return coincide;
        }
        const ul = document.createElement('ul');
        (hijos.get('') || []).forEach(codigo => agregar(codigo, ul));
        // También permite revisar catálogos con referencias cíclicas o desconectadas.
        Object.keys(catalogo).forEach(codigo => { if (!visitados.has(codigo)) agregar(codigo, ul); });
        selector.append(ul);
        if (!ul.querySelector('li:not([hidden])')) selector.textContent = 'No hay unidades que coincidan.';
    }
    buscarUnidad.addEventListener('input', dibujarSelector);
    dibujarSelector();
    document.getElementById('cerrar-equivalencia-sap').addEventListener('click', () => dialogo.close());
    dep.addEventListener('input', actualizarSecciones);
    sec.addEventListener('input', () => { sec.setCustomValidity(''); mostrarNombre(sec, 'nombre-seccion-sap'); });

    <?php if ($error !== null && !in_array($_POST['accion'] ?? '', ['renombrar', 'crear_seccion_local', 'eliminar_seccion_local', 'eliminar_departamento_local', 'extension_rama'], true) && isset($clave, $gruposPorClave[$clave])): ?>
        const botonAnterior = document.querySelector('#grupo-<?= $clave ?> [data-editar-sap]');
        if (botonAnterior) abrir(botonAnterior, <?= json_encode([
            'departamento' => $departamentoSap,
            'seccion' => $seccionSap,
        ], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?>);
    <?php endif; ?>
})();
</script>

<?php require_once 'includes/footer.php'; ?>
