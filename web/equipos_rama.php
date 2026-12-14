<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/traslados_sap_helper.php';
require_once __DIR__ . '/includes/organizacion_local.php';

$esAdmin = ($_SESSION['rol'] ?? '') === 'admin';
$_SESSION['mover_equipos_csrf'] ??= bin2hex(random_bytes(32));
$campos = ['ubicacion', 'departamento', 'seccion'];
$origen = array_intersect_key($_GET, array_flip($campos));
if (!isset($origen['ubicacion']) || (isset($origen['seccion']) && !isset($origen['departamento']))) {
    http_response_code(400);
    exit('Selecciona una rama del árbol.');
}
$columnas = ['ubicacion' => 'e.ubicacion', 'departamento' => 'e.departamento', 'seccion' => 's.nombre'];
$filtros = [];
foreach ($origen as $campo => $valor) {
    if (!is_string($valor)) {
        http_response_code(400);
        exit('Ruta de origen no válida.');
    }
    $filtros[] = "BINARY UPPER(TRIM(COALESCE({$columnas[$campo]}, ''))) = ?";
}
$where = implode(' AND ', $filtros);
$sqlEquipos = "SELECT e.id, e.etiqueta, e.marca, e.modelo, e.numero_serie, e.numero_alfil,
    e.estado, e.ubicacion, e.departamento, s.nombre AS seccion
    FROM equipos e LEFT JOIN secciones s ON s.id = e.seccion_id WHERE $where";

function rutaEquipos(array $rama): string
{
    $etiquetas = ['ubicacion' => 'Sin ubicación', 'departamento' => 'Sin departamento', 'seccion' => 'Sin sección'];
    return implode(' → ', array_map(
        static fn($campo) => $rama[$campo] === '' ? $etiquetas[$campo] : $rama[$campo],
        array_keys(array_intersect_key($etiquetas, $rama))
    ));
}

$destinos = [];
if ($esAdmin) {
    ensureUbicacionesSchema($pdo);
    ensureEquivalenciasSapSchema($pdo);
    ensureSeccionesDepartamentoSchema($pdo);
    ensureRamasLocalesSchema($pdo);
    $rutas = $pdo->query("
        SELECT ubicacion, departamento, seccion FROM (
            SELECT e.ubicacion, e.departamento, s.nombre AS seccion
            FROM equipos e LEFT JOIN secciones s ON s.id = e.seccion_id
            UNION SELECT ubicacion, departamento, seccion FROM telefonos
            UNION SELECT ubicacion, departamento, seccion FROM ramas_locales
        ) rutas
        WHERE TRIM(ubicacion) <> '' AND TRIM(departamento) <> ''
        ORDER BY ubicacion, departamento, seccion
    ")->fetchAll(PDO::FETCH_ASSOC);
    $relaciones = cargarSeccionesPorDepartamento($pdo);
    $secciones = $pdo->query("SELECT UPPER(TRIM(nombre)), id FROM secciones ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rutas as $ruta) {
        $ruta = array_map(static fn($nombre) => claveSeccionInventario($nombre), $ruta);
        if (!seccionPermitida($relaciones, ...array_values($ruta))
            || ($ruta['seccion'] !== '' && !isset($secciones[$ruta['seccion']]))) {
            continue;
        }
        foreach ([$ruta, array_replace($ruta, ['seccion' => ''])] as $opcion) {
            $destinos[hash('sha256', serialize($opcion))] = $opcion;
        }
    }
    uasort($destinos, static fn($a, $b) => strnatcasecmp(rutaEquipos($a), rutaEquipos($b)));
}

$error = null;
$ids = [];
$claveDestino = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!$esAdmin || !is_string($csrf) || !hash_equals($_SESSION['mover_equipos_csrf'], $csrf)) {
        http_response_code(403);
        exit('Acceso restringido.');
    }
    $claveDestino = is_string($_POST['destino'] ?? null) ? $_POST['destino'] : '';
    $destino = $destinos[$claveDestino] ?? null;
    $seleccion = is_string($_POST['equipos'] ?? null) ? json_decode($_POST['equipos'], true) : null;
    if (is_array($seleccion)) {
        $ids = array_values(array_unique(array_filter($seleccion, static fn($id) => is_int($id) && $id > 0)));
    }
    if (!$ids || !$destino) {
        $error = 'Selecciona los equipos y una ruta de destino.';
    } else {
        try {
            ensureTrasladosSapSchema($pdo);
            $pdo->beginTransaction();
            $marcadores = implode(', ', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("$sqlEquipos AND e.id IN ($marcadores) ORDER BY e.id FOR UPDATE");
            $stmt->execute([...array_values($origen), ...$ids]);
            $bloqueados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($bloqueados) !== count($ids)) {
                $pdo->rollBack();
                $error = 'Algún equipo ya no pertenece a la rama de origen. Revisa la selección actual.';
            } else {
                $actualizar = $pdo->prepare('UPDATE equipos SET ubicacion = ?, departamento = ?, seccion_id = ? WHERE id = ?');
                $seccionId = $secciones[$destino['seccion']] ?? null;
                $movidos = 0;
                foreach ($bloqueados as $equipo) {
                    $rutaAnterior = array_map('claveSeccionInventario', array_intersect_key($equipo, $destino));
                    if ($rutaAnterior === $destino) continue;
                    $id = (int)$equipo['id'];
                    $actualizar->execute([$destino['ubicacion'], $destino['departamento'], $seccionId, $id]);
                    registrarTrasladoSapEquipo($pdo, $id, $equipo, array_replace($equipo, $destino));
                    logActividad($pdo, 'TRASLADO_EQUIPO_RAMA', 'Traslado desde el árbol de inventario.', [
                        'modulo' => 'ORGANIZACION',
                        'entidad' => 'equipos',
                        'entidad_id' => (string)$id,
                        'cambios' => ['origen' => $rutaAnterior, 'destino' => $destino],
                    ]);
                    $movidos++;
                }
                $pdo->commit();
                $_SESSION['mover_equipos_resultado'] = $movidos;
                header('Location: equipos_rama.php?' . http_build_query($origen), true, 303);
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'No se pudo completar el traslado. No se guardó ningún cambio.';
        }
    }
}

$resultado = $_SESSION['mover_equipos_resultado'] ?? null;
unset($_SESSION['mover_equipos_resultado']);
$stmt = $pdo->prepare("$sqlEquipos ORDER BY e.etiqueta, e.id");
$stmt->execute(array_values($origen));
$equipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
    <a href="ubicaciones_sap_revision.php">Volver a Equivalencias SAP</a>
    <h1 class="h4 mt-3">Equipos de <?= htmlspecialchars(rutaEquipos($origen)) ?></h1>
    <p><?= count($equipos) ?> equipos</p>
    <?php if ($resultado !== null): ?>
        <p class="alert alert-success" role="status"><?= (int)$resultado ?> equipos trasladados.</p>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <p class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>
    <?php if ($equipos): ?>
        <form method="post" id="traslado-rama">
            <?php if ($esAdmin): ?>
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['mover_equipos_csrf']) ?>">
                <input type="hidden" name="equipos">
                <div class="mb-3">
                    <label class="form-label" for="destino-rama">Ruta de destino</label>
                    <select class="form-select" id="destino-rama" name="destino" required>
                        <option value="">Elige la ubicación, departamento y sección de destino</option>
                        <?php foreach ($destinos as $clave => $ruta): ?>
                            <option value="<?= $clave ?>" <?= $clave === $claveDestino ? 'selected' : '' ?>><?= htmlspecialchars(rutaEquipos($ruta)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary mt-2" id="mover-rama" disabled>Mover seleccionados</button>
                </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr>
                        <?php if ($esAdmin): ?><th><input type="checkbox" id="seleccionar-rama" aria-label="Seleccionar todos los equipos"></th><?php endif; ?>
                        <th>Equipo</th><th>Número de serie</th><th>Ubicación actual</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($equipos as $equipo): ?>
                            <?php $id = (int)$equipo['id']; $etiqueta = $equipo['etiqueta'] ?: "Equipo $id"; ?>
                            <tr>
                                <?php if ($esAdmin): ?>
                                    <td><input type="checkbox" data-equipo="<?= $id ?>" aria-label="<?= htmlspecialchars('Seleccionar ' . $etiqueta) ?>" <?= in_array($id, $ids, true) ? 'checked' : '' ?>></td>
                                <?php endif; ?>
                                <td><a href="equipo_ver.php?id=<?= $id ?>"><?= htmlspecialchars($etiqueta) ?></a>
                                    <?= htmlspecialchars(trim(($equipo['marca'] ?? '') . ' ' . ($equipo['modelo'] ?? ''))) ?></td>
                                <td><?= htmlspecialchars($equipo['numero_serie'] ?? '') ?></td>
                                <td><?= htmlspecialchars(rutaEquipos(array_map('strval', array_intersect_key($equipo, $columnas)))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
    <?php endif; ?>
</main>
<?php if ($esAdmin && $equipos): ?>
<script>
    const traslado = document.getElementById('traslado-rama');
    const destino = traslado.elements.destino;
    const todos = document.getElementById('seleccionar-rama');
    const boton = document.getElementById('mover-rama');
    const equipos = [...traslado.querySelectorAll('[data-equipo]')];
    const seleccion = () => equipos.filter(equipo => equipo.checked);
    function actualizarSeleccion() {
        const cantidad = seleccion().length;
        todos.checked = cantidad === equipos.length;
        todos.indeterminate = cantidad > 0 && !todos.checked;
        boton.disabled = !cantidad || !destino.value;
        boton.textContent = cantidad ? 'Mover seleccionados (' + cantidad + ')' : 'Mover seleccionados';
    }
    todos.addEventListener('change', () => {
        equipos.forEach(equipo => { equipo.checked = todos.checked; });
    });
    traslado.addEventListener('change', actualizarSeleccion);
    traslado.addEventListener('submit', evento => {
        const ids = seleccion().map(equipo => Number(equipo.dataset.equipo));
        if (!ids.length || !destino.value || !confirm('¿Mover ' + ids.length + ' equipos a ' + destino.selectedOptions[0].textContent + '?')) {
            evento.preventDefault();
            return;
        }
        traslado.elements.equipos.value = JSON.stringify(ids);
        boton.disabled = true;
    });
    actualizarSeleccion();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

