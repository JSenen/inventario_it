<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/sims_schema.php';
require_once __DIR__ . '/includes/asset_files.php';

ensureSimsSchema($pdo);
ensureAssetFilesSchema($pdo);

$errores = [];
$old = [
    'etiqueta'      => '',
    'numero_alfil'  => '',
    'numero'        => '',
    'numero_corto'  => '',
    'iccid'         => '',
    'operador'      => '',
    'pin'           => '',
    'puk'           => '',
    'estado'        => 'Disponible',
    'observaciones' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $etiqueta    = trim($_POST['etiqueta'] ?? '');
    $numeroAlfil = $_POST['numero_alfil'] ?? '';
    $numeroAlfil = is_string($numeroAlfil) ? trim($numeroAlfil) : null;
    if ($numeroAlfil === null || !preg_match('/\A.{0,100}\z/u', $numeroAlfil)) {
        $errores[] = 'El número ALFIL admite hasta 100 caracteres en una sola línea.';
    }
    $numero      = trim($_POST['numero'] ?? '');
    $numeroCorto = trim($_POST['numero_corto'] ?? '');
    $iccid       = trim($_POST['iccid'] ?? '');
    $operador    = trim($_POST['operador'] ?? '');
    $pin         = trim($_POST['pin'] ?? '');
    $puk         = trim($_POST['puk'] ?? '');
    $estado      = trim($_POST['estado'] ?? 'Disponible');
    $obs         = trim($_POST['observaciones'] ?? '');

    $old = [
        'etiqueta'      => $etiqueta,
        'numero_alfil'  => $numeroAlfil ?? '',
        'numero'        => $numero,
        'numero_corto'  => $numeroCorto,
        'iccid'         => $iccid,
        'operador'      => $operador,
        'pin'           => $pin,
        'puk'           => $puk,
        'estado'        => $estado,
        'observaciones' => $obs,
    ];

    // if ($numero === '' || $iccid === '' || $operador === '') {
    //     $errores[] = "Número, ICCID y Operador son obligatorios.";
    // }

    if (!$errores) {
        $adjuntosSubidos = [];
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO sims (etiqueta, numero_alfil, numero, numero_corto, iccid, operador, tarifa, pin, puk, estado, observaciones)
                VALUES (:etiqueta, :numero_alfil, :numero, :numero_corto, :iccid, :operador, :tarifa, :pin, :puk, :estado, :obs)
            ");
            $stmt->execute([
                ':etiqueta'     => $etiqueta ?: null,
                ':numero_alfil' => $numeroAlfil === '' ? null : $numeroAlfil,
                ':numero'       => $numero,
                ':numero_corto' => $numeroCorto !== '' ? $numeroCorto : null,
                ':iccid'        => $iccid,
                ':operador'     => $operador,
                ':tarifa'       => null,
                ':pin'          => $pin,
                ':puk'          => $puk,
                ':estado'       => $estado,
                ':obs'          => $obs,
            ]);

            $simId = (int)$pdo->lastInsertId();
            $adjuntosSubidos = uploadEntityAttachments(
                $pdo,
                'sim',
                $simId,
                $_FILES['adjuntos'] ?? [],
                $_SESSION['tip'] ?? null
            );

            $pdo->commit();

            header("Location: sims.php");
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            cleanupUploadedAttachments($adjuntosSubidos ?? []);
            $errores[] = 'Error al guardar la SIM: ' . $e->getMessage();
        }
    }
}

$operadores = $pdo->query("
    SELECT DISTINCT operador
    FROM sims
    WHERE operador IS NOT NULL AND operador <> ''
    ORDER BY operador ASC
")->fetchAll(PDO::FETCH_COLUMN);

require_once 'includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="mb-0">Nueva SIM</h2>
            <div class="text-muted small">Alta de tarjeta SIM para inventario y asignación posterior.</div>
        </div>
        <a href="sims.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Volver al listado
        </a>
    </div>

    <?php if (!empty($errores)): ?>
        <div class="alert alert-danger mb-3">
            <div class="fw-semibold mb-1">No se ha podido guardar la SIM:</div>
            <?php foreach ($errores as $e): ?>
                <div>&bull; <?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" autocomplete="off" enctype="multipart/form-data">
        <div class="card mb-3">
            <div class="card-header fw-semibold">Identificación y estado</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="numero_alfil" class="form-label">Número ALFIL (SAP 7.70)</label>
                        <input type="text" id="numero_alfil" name="numero_alfil" maxlength="100" class="form-control" value="<?= htmlspecialchars($old['numero_alfil']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Etiqueta</label>
                        <input
                            type="text"
                            name="etiqueta"
                            class="form-control campo-etiqueta"
                            value="<?= htmlspecialchars($old['etiqueta']) ?>"
                            placeholder="Ej: SIM-PTI-001"
                            autofocus
                        >
                        <div class="form-text">Código interno visible en listados y búsquedas.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Estado</label>
                        <select name="estado" class="form-select">
                            <?php
                            $estados = ['Disponible', 'Asignada', 'Baja', 'Averiada', 'Botiquín'];
                            foreach ($estados as $est):
                                $sel = ($old['estado'] === $est) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($est) ?>" <?= $sel ?>><?= htmlspecialchars($est) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Línea y operador</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Número</label>
                        <input
                            type="text"
                            name="numero"
                            class="form-control sim-numero-destacado"
                            value="<?= htmlspecialchars($old['numero']) ?>"
                            placeholder="Ej: 600123456"
                        >
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Número corto</label>
                        <input
                            type="text"
                            name="numero_corto"
                            class="form-control"
                            value="<?= htmlspecialchars($old['numero_corto']) ?>"
                            placeholder="Ej: 312345"
                        >
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">ICCID</label>
                        <input
                            type="text"
                            name="iccid"
                            class="form-control"
                            value="<?= htmlspecialchars($old['iccid']) ?>"
                            placeholder="Ej: 8934..."
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Operador</label>
                        <input
                            type="text"
                            name="operador"
                            class="form-control"
                            list="operadores_sugeridos"
                            value="<?= htmlspecialchars($old['operador']) ?>"
                            placeholder="Ej: Movistar"
                        >
                        <datalist id="operadores_sugeridos">
                            <?php foreach ($operadores as $op): ?>
                                <option value="<?= htmlspecialchars($op) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Seguridad y notas</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">PIN</label>
                        <input
                            type="text"
                            name="pin"
                            class="form-control"
                            value="<?= htmlspecialchars($old['pin']) ?>"
                            placeholder="PIN"
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">PUK</label>
                        <input
                            type="text"
                            name="puk"
                            class="form-control"
                            value="<?= htmlspecialchars($old['puk']) ?>"
                            placeholder="PUK"
                        >
                    </div>
                    <div class="col-12">
                        <label class="form-label">Observaciones</label>
                        <textarea
                            name="observaciones"
                            class="form-control"
                            rows="3"
                            placeholder="Notas internas, incidencias, histórico..."
                        ><?= htmlspecialchars($old['observaciones']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header fw-semibold">Adjuntos</div>
            <div class="card-body">
                <label class="form-label">Subir uno o varios archivos</label>
                <input type="file" name="adjuntos[]" class="form-control" multiple>
                <div class="form-text">Puedes adjuntar contratos, documentación del operador o cualquier otro fichero.</div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-save"></i> Guardar SIM
            </button>
            <a href="sims.php" class="btn btn-secondary">Cancelar</a>
        </div>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>
