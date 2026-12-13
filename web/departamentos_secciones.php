<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}
require_once __DIR__ . '/config.php';
require_once __DIR__.'/includes/logger.php';
require_once __DIR__ . '/includes/secciones_departamento.php';

ensureSeccionesDepartamentoSchema($pdo);
$_SESSION['secciones_departamento_csrf'] ??= bin2hex(random_bytes(32));

$departamentos = $pdo->query('SELECT id, nombre, secciones_configuradas FROM departamentos ORDER BY nombre, id')
    ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$secciones = $pdo->query('SELECT id, nombre FROM secciones ORDER BY nombre, id')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$id = (int)($_GET['id'] ?? 0);
$departamento = $departamentos[$id] ?? null;
$seleccionadas = [];
$error = null;

if ($departamento && $departamento['secciones_configuradas']) {
    $stmt = $pdo->prepare('SELECT seccion_id FROM departamentos_secciones WHERE departamento_id = ?');
    $stmt->execute([$id]);
    $seleccionadas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
} elseif ($departamento) {
    $relaciones = cargarSeccionesPorDepartamento($pdo);
    $previas = $relaciones['registradas'][claveSeccionInventario($departamento['nombre'])] ?? [];
    foreach ($secciones as $seccionId => $nombre) {
        if (isset($previas[claveSeccionInventario($nombre)])) {
            $seleccionadas[] = (int)$seccionId;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['secciones_departamento_csrf'], $csrf)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $enviadas = $_POST['secciones'] ?? [];
    if (!$departamento || !is_array($enviadas)) {
        http_response_code(400);
        exit('Departamento o secciones no válidos.');
    }

    $seleccionadas = [];
    foreach ($enviadas as $valor) {
        if (!is_string($valor) || !ctype_digit($valor) || !isset($secciones[(int)$valor])) {
            $error = 'Alguna sección ya no está disponible. Actualiza la página y vuelve a intentarlo.';
            break;
        }
        $seleccionadas[(int)$valor] = (int)$valor;
    }

    if ($error === null) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id FROM departamentos WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('El departamento ya no está disponible.');
            }

            $stmt = $pdo->prepare('DELETE FROM departamentos_secciones WHERE departamento_id = ?');
            $stmt->execute([$id]);
            $stmt = $pdo->prepare('INSERT INTO departamentos_secciones (departamento_id, seccion_id) VALUES (?, ?)');
            foreach ($seleccionadas as $seccionId) {
                $stmt->execute([$id, $seccionId]);
            }
            $stmt = $pdo->prepare('UPDATE departamentos SET secciones_configuradas = 1 WHERE id = ?');
            $stmt->execute([$id]);
            logActividad($pdo,'SECCIONES_DEPARTAMENTO','Selección de secciones locales actualizada.',['modulo'=>'ORGANIZACION','entidad'=>'departamentos','entidad_id'=>(string)$id,'cambios'=>['secciones'=>array_values($seleccionadas)]]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        header('Location: departamentos_secciones.php?id=' . $id . '&guardado=1', true, 303);
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="mb-0">Secciones por departamento</h2>
        <a href="admin_catalogos.php?tab=departamentos" class="btn btn-outline-secondary">Volver a departamentos</a>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php elseif ($departamento && isset($_GET['guardado'])): ?>
        <div class="alert alert-success" role="status">Secciones guardadas.</div>
    <?php endif; ?>

    <form method="get" class="d-flex align-items-end flex-wrap gap-2 mb-3">
        <div class="flex-grow-1">
            <label for="departamento" class="form-label">Departamento</label>
            <select id="departamento" name="id" class="form-select" required>
                <option value="">Selecciona un departamento</option>
                <?php foreach ($departamentos as $opcion => $datos): ?>
                    <option value="<?= (int)$opcion ?>" <?= (int)$opcion === $id ? 'selected' : '' ?>><?= htmlspecialchars($datos['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-outline-primary">Ver secciones</button>
    </form>

    <?php if ($departamento): ?>
        <form method="post" class="card">
            <div class="card-body">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['secciones_departamento_csrf']) ?>">
                <h3 class="h5"><?= htmlspecialchars($departamento['nombre']) ?></h3>
                <p class="small text-muted"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Marca las secciones locales que deben aparecer al elegir este departamento. También se mostrarán las secciones con una equivalencia SAP confirmada para la sede elegida.</p>
                <?php if (!$departamento['secciones_configuradas']): ?>
                    <p class="small text-muted">La selección inicial recoge las secciones que ya se usan en el inventario para este departamento.</p>
                <?php endif; ?>
                <label for="buscar-seccion" class="form-label">Buscar sección</label>
                <input id="buscar-seccion" type="search" class="form-control mb-3">
                <div class="row g-2">
                    <?php foreach ($secciones as $seccionId => $nombre): ?>
                        <div class="col-sm-6 col-lg-4" data-seccion-local>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="secciones[]" value="<?= (int)$seccionId ?>"
                                       <?= in_array((int)$seccionId, $seleccionadas, true) ? 'checked' : '' ?>>
                                <span class="form-check-label"><?= htmlspecialchars($nombre) ?></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2">
                <button class="btn btn-primary">Guardar secciones</button>
                <a class="btn btn-outline-secondary" href="secciones_nuevo.php">Crear sección</a>
            </div>
        </form>
        <script>
        (() => {
            const buscar = document.getElementById('buscar-seccion');
            const secciones = [...document.querySelectorAll('[data-seccion-local]')];
            const normalizar = valor => valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();
            buscar.addEventListener('input', () => {
                const termino = normalizar(buscar.value);
                for (const seccion of secciones) {
                    seccion.hidden = !normalizar(seccion.textContent).includes(termino);
                }
            });
        })();
        </script>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
