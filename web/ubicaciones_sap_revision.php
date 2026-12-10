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
    $grupo['codigo'] = $candidato ?? $actual;
    $grupo['estado'] = $candidato !== null && $candidato !== $actual
        ? 'Por validar'
        : ($actual !== null ? 'Código de sede existente' : 'Pendiente');
}
unset($grupo);

require_once 'includes/header.php';
?>

<div class="container-fluid mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2>Equivalencias de ubicación y unidades SAP</h2>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($esAdmin): ?>
                <a href="ubicaciones_sap_catalogo.php" class="btn btn-outline-primary">Editar catálogo y superiores SAP</a>
            <?php endif; ?>
            <a href="admin_catalogos.php?tab=ubicaciones" class="btn btn-secondary">Volver a ubicaciones</a>
        </div>
    </div>
    <p>Revisa las propuestas por ubicación, departamento y sección. Los recuentos incluyen equipos y teléfonos registrados. Las SIM toman la ubicación del dispositivo asignado.</p>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <datalist id="catalogo-sap">
        <?php foreach ($catalogo as $codigoSap => $unidad): ?>
            <option value="<?= htmlspecialchars((string)$codigoSap) ?>"><?= htmlspecialchars($unidad['denominacion']) ?></option>
        <?php endforeach; ?>
    </datalist>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
            <thead>
                <tr>
                    <th>Ubicación</th><th>Departamento</th><th>Sección</th>
                    <th>Equipos</th><th>Teléfonos</th><th>Código de sede</th>
                    <th>Ubicación técnica SAP</th><th>Superior SAP</th><th>Revisión</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($gruposPorClave as $clave => $grupo): ?>
                    <?php
                    $confirmada = $confirmadas[$clave] ?? null;
                    $depSap = $confirmada ? $confirmada['departamento_sap'] : $grupo['departamento_propuesto'];
                    $secSap = $confirmada ? $confirmada['seccion_sap'] : $grupo['seccion_propuesta'];
                    $codigo = $confirmada ? ($secSap ?? $depSap) : $grupo['codigo'];
                    $sap = $catalogo[$codigo] ?? [];
                    ?>
                    <tr id="grupo-<?= $clave ?>">
                        <td><?= htmlspecialchars($grupo['ubicacion'] !== '' ? $grupo['ubicacion'] : 'Sin ubicación') ?></td>
                        <td><?= htmlspecialchars($grupo['departamento'] !== '' ? $grupo['departamento'] : '—') ?></td>
                        <td><?= htmlspecialchars($grupo['seccion'] !== '' ? $grupo['seccion'] : '—') ?></td>
                        <td><?= (int)$grupo['equipos'] ?></td>
                        <td><?= (int)$grupo['telefonos'] ?></td>
                        <td><?= htmlspecialchars($grupo['actual'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($codigo ?? '—') ?> <?= htmlspecialchars($sap['denominacion'] ?? '') ?></td>
                        <td><?= htmlspecialchars($sap['codigo_superior'] ?? '—') ?> <?= htmlspecialchars($sap['superior'] ?? '') ?></td>
                        <td>
                            <?= htmlspecialchars($confirmada ? 'Confirmada' : $grupo['estado']) ?>
                            <?php if ($esAdmin): ?>
                                <form method="post" class="mt-2">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['equivalencias_sap_csrf']) ?>">
                                    <input type="hidden" name="grupo" value="<?= htmlspecialchars($clave) ?>">
                                    <label for="dep-<?= $clave ?>" class="form-label mb-1">Departamento SAP</label>
                                    <input id="dep-<?= $clave ?>" type="text" name="departamento_sap" list="catalogo-sap"
                                           class="form-control form-control-sm mb-2" maxlength="100" required
                                           value="<?= htmlspecialchars($depSap ?? '') ?>">
                                    <label for="sec-<?= $clave ?>" class="form-label mb-1">Sección SAP (opcional)</label>
                                    <input id="sec-<?= $clave ?>" type="text" name="seccion_sap" list="catalogo-sap"
                                           class="form-control form-control-sm mb-2" maxlength="100"
                                           value="<?= htmlspecialchars($secSap ?? '') ?>">
                                    <button class="btn btn-primary btn-sm">Guardar equivalencia</button>
                                    <?php if ($confirmada): ?>
                                        <button class="btn btn-outline-secondary btn-sm" name="accion" value="quitar" formnovalidate>Quitar</button>
                                    <?php endif; ?>
                                </form>
                            <?php elseif ($confirmada): ?>
                                <div>Departamento SAP <?= htmlspecialchars($depSap) ?></div>
                                <?php if ($secSap !== null): ?>
                                    <div>Sección SAP <?= htmlspecialchars($secSap) ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
