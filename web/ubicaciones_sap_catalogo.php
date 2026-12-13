<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}
require_once 'config.php';
require_once __DIR__.'/includes/logger.php';

$_SESSION['catalogo_sap_csrf'] ??= bin2hex(random_bytes(32));
$consultaCatalogo = 'SELECT codigo, denominacion, codigo_superior FROM ubicaciones_tecnicas_sap ORDER BY codigo';
$catalogo = $pdo->query($consultaCatalogo)->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$error = null;
$codigoEditar = trim((string)($_GET['codigo'] ?? ''));
$unidad = $catalogo[$codigoEditar] ?? [];
$codigo = $codigoEditar;
$denominacion = $unidad['denominacion'] ?? '';
$superior = $unidad['codigo_superior'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['catalogo_sap_csrf'], $csrf)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $codigo = $codigoEditar !== '' ? $codigoEditar : trim((string)($_POST['codigo'] ?? ''));
    $denominacion = trim((string)($_POST['denominacion'] ?? ''));
    $superior = trim((string)($_POST['codigo_superior'] ?? ''));
    if (!preg_match('/\A.{1,100}\z/u', $codigo) || !preg_match('/\A.{1,255}\z/u', $denominacion)) {
        $error = 'Indica un código de hasta 100 caracteres y una denominación de hasta 255.';
    } else {
        $pdo->beginTransaction();
        try {
            $catalogo = $pdo->query($consultaCatalogo . ' FOR UPDATE')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
            if ($codigoEditar !== '' && !isset($catalogo[$codigoEditar])) {
                $error = 'La ubicación técnica ya no existe.';
            } elseif ($codigoEditar === '' && isset($catalogo[$codigo])) {
                $error = 'Ya existe una ubicación técnica con ese código.';
            } elseif ($superior !== '' && !isset($catalogo[$superior])) {
                $error = 'La ubicación superior seleccionada ya no existe.';
            } else {
                $visitados = [$codigo => true];
                for ($nodo = $superior; $nodo !== null && $nodo !== ''; $nodo = $catalogo[$nodo]['codigo_superior'] ?? null) {
                    if (isset($visitados[$nodo])) {
                        $error = 'La ubicación superior generaría un ciclo en la jerarquía.';
                        break;
                    }
                    $visitados[$nodo] = true;
                }
            }

            if ($error === null) {
                $sql = $codigoEditar === ''
                    ? 'INSERT INTO ubicaciones_tecnicas_sap (denominacion, codigo_superior, codigo) VALUES (?, ?, ?)'
                    : 'UPDATE ubicaciones_tecnicas_sap SET denominacion = ?, codigo_superior = ? WHERE codigo = ?';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$denominacion, $superior === '' ? null : $superior, $codigo]);
                logCambioActividad($pdo,'CATALOGO_SAP_GUARDAR','ubicacion_sap',$codigo,$catalogo[$codigo]??[],['denominacion'=>$denominacion,'codigo_superior'=>$superior?:null],['denominacion','codigo_superior'],['modulo'=>'ORGANIZACION']);
                $pdo->commit();
                header('Location: ubicaciones_sap_catalogo.php?guardado=1&codigo=' . rawurlencode($codigo), true, 303);
                exit;
            }
            $pdo->rollBack();
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                $error = 'Ya existe una ubicación técnica con ese código.';
            } else {
                throw $e;
            }
        }
    }
}

require_once 'includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Catálogo de ubicaciones técnicas SAP</h2>
        <a class="btn btn-secondary" href="ubicaciones_sap_revision.php">Volver a equivalencias</a>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php elseif (isset($_GET['guardado'])): ?>
        <div class="alert alert-success" role="status">Ubicación técnica guardada.</div>
    <?php endif; ?>

    <form method="post" class="row g-3 mb-4 align-items-end">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['catalogo_sap_csrf']) ?>">
        <div class="col-md-3">
            <label for="codigo" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Código SAP</label>
            <input id="codigo" name="codigo" type="text" class="form-control" maxlength="100" required
                   value="<?= htmlspecialchars($codigo) ?>" <?= $codigoEditar !== '' ? 'readonly' : '' ?>>
        </div>
        <div class="col-md-4">
            <label for="denominacion" class="form-label">Denominación</label>
            <input id="denominacion" name="denominacion" type="text" class="form-control" maxlength="255" required
                   value="<?= htmlspecialchars($denominacion) ?>">
        </div>
        <div class="col-md-5">
            <label for="codigo_superior" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación superior SAP</label>
            <select id="codigo_superior" name="codigo_superior" class="form-select">
                <option value="">Sin ubicación superior</option>
                <?php foreach ($catalogo as $opcion => $datos): ?>
                    <?php if ((string)$opcion === $codigoEditar) continue; ?>
                    <option value="<?= htmlspecialchars((string)$opcion) ?>" <?= (string)$opcion === $superior ? 'selected' : '' ?>>
                        <?= htmlspecialchars($opcion . ' — ' . $datos['denominacion']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> <?= $codigoEditar === '' ? 'Añadir ubicación SAP' : 'Guardar cambios' ?></button>
            <?php if ($codigoEditar !== ''): ?>
                <a class="btn btn-outline-secondary" href="ubicaciones_sap_catalogo.php"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Nueva ubicación SAP</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
            <thead>
                <tr><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Código SAP</th><th>Denominación</th><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación superior SAP</th><th>Acciones</th></tr>
            </thead>
            <tbody>
                <?php foreach ($catalogo as $clave => $datos): ?>
                    <?php $padre = $datos['codigo_superior']; ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$clave) ?></td>
                        <td><?= htmlspecialchars($datos['denominacion']) ?></td>
                        <td><?= htmlspecialchars($padre === null ? '—' : $padre . ' — ' . ($catalogo[$padre]['denominacion'] ?? '')) ?></td>
                        <td><a href="?codigo=<?= rawurlencode((string)$clave) ?>" class="btn btn-outline-primary btn-sm">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
