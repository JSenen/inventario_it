<?php
require_once 'auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/traslados_sap_helper.php';

ensureTrasladosSapSchema($pdo);
$_SESSION['traslados_sap_csrf'] ??= bin2hex(random_bytes(32));

$filtro = ($_GET['estado'] ?? '') === 'tramitados' ? 'tramitados' : 'pendientes';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['traslados_sap_csrf'], $csrf)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $accion = $_POST['accion'] ?? '';
    if (!$id || !in_array($accion, ['tramitar', 'reabrir'], true)) {
        http_response_code(400);
        exit('Movimiento o acción no válidos.');
    }

    if ($accion === 'tramitar') {
        $stmt = $pdo->prepare("
            UPDATE traslados_sap_equipos SET tramitado_fecha = CURRENT_TIMESTAMP, tramitado_por = ?
            WHERE id = ? AND tramitado_fecha IS NULL
        ");
        $stmt->execute([$_SESSION['tip'] ?? (string)$_SESSION['usuario_id'], $id]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE traslados_sap_equipos SET tramitado_fecha = NULL, tramitado_por = NULL
            WHERE id = ? AND tramitado_fecha IS NOT NULL
        ");
        $stmt->execute([$id]);
    }

    header('Location: traslados_sap.php?estado=' . $filtro, true, 303);
    exit;
}

$condicion = $filtro === 'tramitados' ? 'IS NOT NULL' : 'IS NULL';
$movimientos = $pdo->query("
    SELECT m.*, e.id AS equipo_vigente
    FROM traslados_sap_equipos m
    LEFT JOIN equipos e ON e.id = m.equipo_id
    WHERE m.tramitado_fecha $condicion
    ORDER BY m.fecha DESC, m.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container-fluid mt-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Traslados de equipos en SAP</h1>
        <a href="movimientos.php" class="btn btn-sm btn-secondary">Ver recibos de movimiento</a>
    </div>

    <nav class="nav nav-tabs mb-3" aria-label="Estado de tramitación">
        <?php foreach (['pendientes' => 'Pendientes', 'tramitados' => 'Tramitados'] as $estado => $nombre): ?>
            <a class="nav-link <?= $filtro === $estado ? 'active' : '' ?>" href="?estado=<?= $estado ?>"
               <?= $filtro === $estado ? 'aria-current="page"' : '' ?>><?= $nombre ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$movimientos): ?>
        <p class="text-muted">No hay traslados <?= $filtro === 'tramitados' ? 'tramitados' : 'pendientes' ?>.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-sm align-middle">
                <thead>
                    <tr>
                        <th>Fecha</th><th>Movimiento</th><th>Equipo</th><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> N.º ALFIL</th>
                        <th>Origen</th><th>Destino</th><th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Estado SAP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movimientos as $movimiento): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($movimiento['fecha']))) ?></td>
                            <td><?= $movimiento['tipo'] === 'salida_almacen' ? 'Salida de almacén' : 'Traslado entre unidades' ?></td>
                            <td>
                                <?php if ($movimiento['equipo_vigente']): ?>
                                    <a href="equipo_ver.php?id=<?= (int)$movimiento['equipo_id'] ?>"><?= htmlspecialchars($movimiento['equipo'] ?: 'Equipo ' . $movimiento['equipo_id']) ?></a>
                                <?php else: ?>
                                    <?= htmlspecialchars($movimiento['equipo'] ?: 'Equipo ' . $movimiento['equipo_id']) ?>
                                <?php endif; ?>
                                <div class="small text-muted"><?= htmlspecialchars($movimiento['numero_serie'] ?? '') ?></div>
                            </td>
                            <td><?= htmlspecialchars($movimiento['numero_alfil'] ?: '—') ?></td>
                            <td>
                                <?= htmlspecialchars($movimiento['origen'] ?: '—') ?>
                                <?php if ($movimiento['origen_sap']): ?>
                                    <div class="small"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> SAP <?= htmlspecialchars($movimiento['origen_sap']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($movimiento['destino']) ?>
                                <div class="small"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> <?= $movimiento['destino_sap'] ? 'SAP ' . htmlspecialchars($movimiento['destino_sap']) : 'Código SAP por confirmar' ?></div>
                            </td>
                            <td>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['traslados_sap_csrf']) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$movimiento['id'] ?>">
                                    <?php if ($movimiento['tramitado_fecha']): ?>
                                        <div class="small mb-1">
                                            <?= htmlspecialchars(date('d/m/Y H:i', strtotime($movimiento['tramitado_fecha']))) ?>
                                            · <?= htmlspecialchars($movimiento['tramitado_por'] ?? '') ?>
                                        </div>
                                        <button class="btn btn-sm btn-outline-secondary" name="accion" value="reabrir">Volver a pendientes</button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-success" name="accion" value="tramitar"><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> ✓ Hecho en SAP</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
