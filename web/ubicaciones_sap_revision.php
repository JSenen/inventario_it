<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/ubicaciones_schema.php';

ensureUbicacionesSchema($pdo);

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
    GROUP BY ubicacion, departamento, seccion
    ORDER BY equipos + telefonos DESC, ubicacion, departamento, seccion
")->fetchAll(PDO::FETCH_ASSOC);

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

foreach ($grupos as &$grupo) {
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
        <h2>Vista previa de ubicaciones técnicas de SAP</h2>
        <a href="admin_catalogos.php?tab=ubicaciones" class="btn btn-secondary">Volver a ubicaciones</a>
    </div>
    <p>Revisa las propuestas por ubicación, departamento y sección. Los recuentos incluyen equipos y teléfonos registrados. Las SIM toman la ubicación del dispositivo asignado.</p>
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
                <?php foreach ($grupos as $grupo): ?>
                    <?php
                    $codigo = $grupo['codigo'];
                    $sap = $catalogo[$codigo] ?? [];
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($grupo['ubicacion'] !== '' ? $grupo['ubicacion'] : 'Sin ubicación') ?></td>
                        <td><?= htmlspecialchars($grupo['departamento'] !== '' ? $grupo['departamento'] : '—') ?></td>
                        <td><?= htmlspecialchars($grupo['seccion'] !== '' ? $grupo['seccion'] : '—') ?></td>
                        <td><?= (int)$grupo['equipos'] ?></td>
                        <td><?= (int)$grupo['telefonos'] ?></td>
                        <td><?= htmlspecialchars($grupo['actual'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($codigo ?? '—') ?> <?= htmlspecialchars($sap['denominacion'] ?? '') ?></td>
                        <td><?= htmlspecialchars($sap['codigo_superior'] ?? '—') ?> <?= htmlspecialchars($sap['superior'] ?? '') ?></td>
                        <td><?= htmlspecialchars($grupo['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
