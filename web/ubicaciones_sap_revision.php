<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureUbicacionesSchema($pdo);
ensureEquivalenciasSapSchema($pdo);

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
    } elseif (($_POST['accion'] ?? '') === 'quitar') {
        $stmt = $pdo->prepare('DELETE FROM equivalencias_sap WHERE ubicacion = ? AND departamento = ? AND seccion = ?');
        $stmt->execute([$grupo['ubicacion'], $grupo['departamento'], $grupo['seccion']]);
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
            $stmt = $pdo->prepare("
                INSERT INTO equivalencias_sap (ubicacion, departamento, seccion, departamento_sap, seccion_sap)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE departamento_sap = VALUES(departamento_sap), seccion_sap = VALUES(seccion_sap)
            ");
            $stmt->execute([$grupo['ubicacion'], $grupo['departamento'], $grupo['seccion'], $departamentoSap, $seccionSap === '' ? null : $seccionSap]);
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

    <div class="card">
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
                        $depSap = $confirmada ? $confirmada['departamento_sap'] : $grupoActual['departamento_propuesto'];
                        $secSap = $confirmada ? $confirmada['seccion_sap'] : $grupoActual['seccion_propuesta'];
                        $estado = $confirmada ? 'confirmada' : ($depSap !== null ? 'propuesta' : ($grupoActual['actual'] !== null ? 'sede' : 'pendiente'));
                        [$estadoTexto, $color] = match ($estado) {
                            'confirmada' => ['Confirmada', 'success'],
                            'propuesta' => ['Por validar', 'warning'],
                            'sede' => ['Solo código de sede', 'info'],
                            default => ['Sin equivalencia', 'secondary'],
                        };
                        $sede = $grupoActual['ubicacion'] !== '' ? $grupoActual['ubicacion'] : 'Sin ubicación';
                        $unidadLocal = implode(' / ', array_filter([$grupoActual['departamento'], $grupoActual['seccion']], 'strlen'));
                        ?>
                        <tr id="grupo-<?= $claveGrupo ?>" data-grupo-sap data-estado="<?= $estado ?>">
                            <td class="ps-3">
                                <div class="fw-semibold"><?= htmlspecialchars($sede) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars($unidadLocal ?: 'Sin departamento ni sección') ?></div>
                            </td>
                            <td class="small text-nowrap">
                                <div><?= (int)$grupoActual['equipos'] ?> equipos</div>
                                <div><?= (int)$grupoActual['telefonos'] ?> teléfonos</div>
                            </td>
                            <td>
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
                                        <?= $confirmada ? 'Editar' : ($depSap === null ? 'Asignar' : 'Revisar') ?>
                                    </button>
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
            <div class="d-flex flex-wrap justify-content-end gap-2">
                <button class="btn btn-outline-danger me-auto" name="accion" value="quitar" formnovalidate hidden>Quitar equivalencia</button>
                <button type="button" class="btn btn-outline-secondary" id="cerrar-equivalencia-sap">Cancelar</button>
                <button class="btn btn-primary">Guardar equivalencia</button>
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

<script>
(() => {
    const buscar = document.getElementById('buscar-grupo-sap');
    const estado = document.getElementById('estado-grupo-sap');
    const filas = [...document.querySelectorAll('[data-grupo-sap]')];
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const textos = filas.map(fila => normalizar(fila.textContent).replace(/\s+/g, ' '));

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
    }
    buscar.addEventListener('input', filtrar);
    estado.addEventListener('change', filtrar);
    filtrar();

    const dialogo = document.getElementById('editar-equivalencia-sap');
    if (!dialogo) return;

    const catalogo = <?= json_encode((object)$catalogo, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?>;
    const formulario = dialogo.querySelector('form');
    const dep = formulario.elements.departamento_sap;
    const sec = formulario.elements.seccion_sap;
    const lista = document.getElementById('secciones-sap');
    const errorEditor = document.getElementById('error-editor-sap');
    const obtener = codigo => Object.hasOwn(catalogo, codigo) ? catalogo[codigo] : null;

    function mostrarNombre(campo, destino) {
        const unidad = obtener(campo.value.trim());
        document.getElementById(destino).textContent = unidad
            ? unidad.denominacion + (unidad.codigo_superior ? ' · Superior ' + unidad.codigo_superior + ' ' + (unidad.superior ?? '') : '')
            : '';
    }

    function actualizarSecciones() {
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

    document.querySelectorAll('[data-editar-sap]').forEach(boton => boton.addEventListener('click', () => abrir(boton)));
    document.getElementById('cerrar-equivalencia-sap').addEventListener('click', () => dialogo.close());
    dep.addEventListener('input', actualizarSecciones);
    sec.addEventListener('input', () => mostrarNombre(sec, 'nombre-seccion-sap'));

    <?php if ($error !== null && isset($clave, $gruposPorClave[$clave])): ?>
        const botonAnterior = document.querySelector('#grupo-<?= $clave ?> [data-editar-sap]');
        if (botonAnterior) abrir(botonAnterior, <?= json_encode([
            'departamento' => $departamentoSap,
            'seccion' => $seccionSap,
        ], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?>);
    <?php endif; ?>
})();
</script>

<?php require_once 'includes/footer.php'; ?>
