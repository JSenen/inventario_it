<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__.'/includes/ubicaciones_activos_ui.php';
require_once __DIR__.'/includes/logger.php';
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
        $errores['numero_alfil'] = 'El número ALFIL admite hasta 100 caracteres en una sola línea.';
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

            auditarFilaActual($pdo,'CREAR_SIM','sims',(int)$simId,[]);
            uaGuardarFormulario($pdo,'sim',(int)$simId,true);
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
require_once __DIR__.'/includes/asset_presentacion.php';
iniciarPresentacionActivo('sim','create',$errores ?? []);
?>

<div>
    <header class="asset-create-header d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h1 class="h3 mb-0">Nueva SIM</h1>
        <a href="sims.php" class="btn btn-outline-secondary btn-sm">← Volver al listado</a>
    </header>

    <?php if ($errores): ?>
        <div class="alert alert-danger" role="alert">
            <p class="mb-0 fw-semibold">Revisa los datos del formulario.</p>
            <?php foreach ($errores as $campo => $mensaje): ?>
                <?php if (is_int($campo)): ?>
                    <div><?= htmlspecialchars($mensaje) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form class="asset-create-form" method="post" autocomplete="off" enctype="multipart/form-data">
        <div class="card mb-3">
            <h2 class="card-header">Identificación y estado</h2>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="etiqueta">Etiqueta</label>
                        <input id="etiqueta"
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
                        <label for="numero_alfil" class="form-label"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Número ALFIL (SAP 7.70)</label>
                        <input type="text" id="numero_alfil" name="numero_alfil" maxlength="100" class="form-control<?= isset($errores['numero_alfil']) ? ' is-invalid' : '' ?>" value="<?= htmlspecialchars($old['numero_alfil']) ?>"<?= isset($errores['numero_alfil']) ? ' aria-invalid="true" aria-describedby="numero_alfil-error"' : '' ?>>
                        <?php if (isset($errores['numero_alfil'])): ?>
                            <div id="numero_alfil-error" class="invalid-feedback"><?= htmlspecialchars($errores['numero_alfil']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="estado">Estado</label>
                        <select id="estado" name="estado" class="form-select">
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
            <h2 class="card-header">Línea y operador</h2>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="numero">Número de línea</label>
                        <input id="numero"
                            type="tel"
                            name="numero"
                            class="form-control sim-numero-destacado"
                            value="<?= htmlspecialchars($old['numero']) ?>"
                            placeholder="Ej: 600123456"
                        >
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="numero_corto">Número corto</label>
                        <input id="numero_corto"
                            type="text"
                            name="numero_corto"
                            class="form-control"
                            value="<?= htmlspecialchars($old['numero_corto']) ?>"
                            placeholder="Ej: 312345"
                        >
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="iccid">ICCID</label>
                        <input id="iccid"
                            type="text"
                            name="iccid"
                            class="form-control"
                            value="<?= htmlspecialchars($old['iccid']) ?>"
                            placeholder="Ej: 8934..."
                        >
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="operador">Operador</label>
                        <input id="operador"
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
            <h2 class="card-header">Seguridad y notas</h2>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="pin">PIN</label>
                        <input id="pin"
                            type="password"
                            name="pin"
                            class="form-control"
                            value="<?= htmlspecialchars($old['pin']) ?>"
                            placeholder="PIN"
                        >
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="puk">PUK</label>
                        <input id="puk"
                            type="password"
                            name="puk"
                            class="form-control"
                            value="<?= htmlspecialchars($old['puk']) ?>"
                            placeholder="PUK"
                        >
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="observaciones">Observaciones</label>
                        <textarea id="observaciones"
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
            <h2 class="card-header">Adjuntos</h2>
            <div class="card-body">
                <label class="form-label" for="adjuntos">Subir uno o varios archivos</label>
                <input id="adjuntos" type="file" name="adjuntos[]" class="form-control" multiple>
                <div class="form-text">Puedes adjuntar contratos, documentación del operador o cualquier otro fichero.</div>
            </div>
        </div>

        <div class="asset-create-actions d-flex flex-wrap justify-content-end gap-2">
            <a href="sims.php" class="btn btn-outline-secondary">Cancelar</a>
            <button type="submit" class="btn btn-success">Crear SIM</button>
        </div>
    <?php uaFormulario($pdo,'sim',0); ?>
</form>
</div>

<?php cerrarPresentacionActivo();
require_once 'includes/footer.php'; ?>
