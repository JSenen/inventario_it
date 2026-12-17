<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
$puedeGestionarIps = ($_SESSION['rol'] ?? '') === 'admin';
$redes = $pdo->query('SELECT id, nombre, direccion_red, mascara FROM redes ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
$stmtIps = $pdo->query('SELECT ip.id, ip.red_id, ip.ip, ip.mac, ip.estado,
    e.id AS equipo_id, e.hostname AS equipo_hostname, e.usuario_asignado AS equipo_usuario,
    e.tipo AS equipo_tipo, e.departamento AS equipo_departamento
    FROM ips_equipos ip LEFT JOIN equipos e ON e.id = ip.equipo_id');
$ipsPorRed = [];
while ($row = $stmtIps->fetch(PDO::FETCH_ASSOC)) {
    $ipsPorRed[(int)$row['red_id']][] = $row;
}
require_once __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/redes.css?v=1">
<main id="control-redes" data-gestion="<?= $puedeGestionarIps ? '1' : '0' ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h1 class="h3 mb-1">Redes y direcciones IP</h1>
            <p class="text-muted mb-0">Consulta la disponibilidad, las reservas y los equipos de cada red.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($puedeGestionarIps): ?>
                <a class="btn btn-primary" href="index.php">Asignar IP a un equipo</a>
                <a class="btn btn-outline-secondary" href="redes_gestion.php">Configurar redes</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="plano_red.php">Plano de red</a>
        </div>
    </div>
    <div class="alert alert-info small">
        <strong>Asignar:</strong> abre el equipo y pulsa Editar para elegir su red e IP.
        <strong>Reservar:</strong> aparta una IP libre sin vincularla a un equipo.
        <strong>Liberar:</strong> elimina la asignación o la reserva del inventario; no cambia la configuración del dispositivo.
    </div>
    <div id="redes-aviso" class="alert" role="status" hidden></div>
    <?php if (empty($redes)): ?>
        <div class="alert alert-info">Todavía no hay redes configuradas.
            <?php if ($puedeGestionarIps): ?><a href="redes_gestion.php">Crear la primera red</a>.<?php endif; ?>
        </div>
    <?php else: ?>
        <div class="card card-body mb-3">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label for="buscarIp" class="form-label">Buscar IP, MAC, equipo o usuario</label>
                    <input type="search" id="buscarIp" class="form-control" placeholder="Ej.: 10.52.2.106 o nombre del equipo" aria-describedby="redes-busqueda-ayuda">
                    <small id="redes-busqueda-ayuda" class="text-muted">Busca en asignaciones y reservas. Consulta las libres dentro de cada red.</small>
                </div>
                <div class="col-sm-5 col-lg-3">
                    <label for="filtroRed" class="form-label">Red</label>
                    <select id="filtroRed" class="form-select">
                        <option value="">Todas las redes</option>
                        <?php foreach ($redes as $red): ?><option value="<?= (int)$red['id'] ?>"><?= htmlspecialchars($red['nombre']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-4 col-lg-2">
                    <label for="filtroEstadoIp" class="form-label">Estado</label>
                    <select id="filtroEstadoIp" class="form-select">
                        <option value="">Todos</option><option value="USADA">Asignadas / en uso</option><option value="RESERVADA">Reservadas</option>
                    </select>
                </div>
                <div class="col-sm-3 col-lg-2"><button type="button" class="btn btn-outline-secondary w-100" id="limpiarFiltrosRed">Limpiar filtros</button></div>
            </div>
            <p class="small text-muted mb-0 mt-2" id="redes-resultados" role="status"></p>
        </div>
        <p id="redes-sin-resultados" class="alert alert-secondary" hidden>No hay asignaciones o reservas que coincidan. Prueba otra búsqueda o limpia los filtros.</p>
        <div class="accordion" id="accordionRedes">
        <?php foreach ($redes as $red): ?>
        <?php
    $redId        = (int)$red['id'];
    $direccionRed = trim((string)$red['direccion_red']);
    $mascaraDb    = isset($red['mascara']) ? trim((string)$red['mascara']) : '';
    $listaUsadas  = $ipsPorRed[$redId] ?? [];

    $ipBase = $direccionRed;
    $cidr   = null;

    if (strpos($direccionRed, '/') !== false) {
        [$ipBaseRaw, $cidrRaw] = explode('/', $direccionRed, 2);
        $ipBase = trim($ipBaseRaw);
        $cidrRaw = trim($cidrRaw);
        if ($cidrRaw !== '' && ctype_digit($cidrRaw)) {
            $cidr = (int)$cidrRaw;
        }
    }

    if ($cidr === null && $mascaraDb !== '') {

        if (strpos($mascaraDb, '.') !== false) {
            $parts = array_map('intval', explode('.', $mascaraDb));
            if (count($parts) === 4) {
                $binMask = '';
                foreach ($parts as $p) {
                    $binMask .= str_pad(decbin($p), 8, '0', STR_PAD_LEFT);
                }
                $cidr = substr_count($binMask, '1');
            }
        } elseif (ctype_digit($mascaraDb)) {
            $cidr = (int)$mascaraDb;
        }
    }

    if ($cidr === null || $cidr < 0 || $cidr > 32) {
        ?>
        <div class="alert alert-warning">
            Red <?= htmlspecialchars($red['nombre']) ?> mal definida (<?= htmlspecialchars($direccionRed) ?> / <?= htmlspecialchars($mascaraDb) ?>)
        </div>
        <?php
        continue;
    }

    $ipLong = ip2long($ipBase);
    if ($ipLong === false) {
        ?>
        <div class="alert alert-warning">
            IP base inválida en la red <?= htmlspecialchars($red['nombre']) ?> (<?= htmlspecialchars($ipBase) ?>)
        </div>
        <?php
        continue;
    }

    $maskLong      = -1 << (32 - $cidr);
    $networkLong   = $ipLong & $maskLong;
    $broadcastLong = $networkLong | ~$maskLong;

    if ($cidr >= 31) {
        $firstHostLong = $networkLong;
        $lastHostLong  = $broadcastLong;
    } else {
        $firstHostLong = $networkLong + 1;
        $lastHostLong  = $broadcastLong - 1;
    }

    if ($firstHostLong > $lastHostLong) {
        ?>
        <div class="alert alert-warning">
            Rango de hosts inválido en <?= htmlspecialchars($red['nombre']) ?>
        </div>
        <?php
        continue;
    }

    $totalPosibles = $lastHostLong - $firstHostLong + 1;

    $usadas         = [];   // para calcular IPs libres
    $totalUsadas    = 0;    // IPs en uso (equipos)
    $totalReservadas = 0;   // IPs marcadas como reservadas

    foreach ($listaUsadas as $row) {
        $ipU = $row['ip'] ?? null;
        $ipLongU = $ipU !== null ? ip2long($ipU) : false;
        if ($ipLongU === false) {
            continue;
        }

        if ($ipLongU >= $firstHostLong && $ipLongU <= $lastHostLong) {
            $usadas[$ipLongU] = true;

            $estadoFila = $row['estado'] ?? 'USADA';

            if ($estadoFila === 'RESERVADA') {
                $totalReservadas++;
            } else {
                $totalUsadas++;
            }
        }
    }

    $totalLibres = max(0, $totalPosibles - $totalUsadas - $totalReservadas);

    $ipsLibres = [];
    for ($ipLongIter = $firstHostLong;
         $ipLongIter <= $lastHostLong && count($ipsLibres) < 10;
         $ipLongIter++) {

        if (!isset($usadas[$ipLongIter])) {
            $ipsLibres[] = long2ip($ipLongIter);
        }
    }

    $ipNetworkStr = long2ip($networkLong);
    usort($listaUsadas, static fn($a, $b) => (ip2long($a['ip']) ?: 0) <=> (ip2long($b['ip']) ?: 0));
        ?>
        <section class="accordion-item mb-3 red-panel" data-red-id="<?= $redId ?>">
            <h2 class="accordion-header" id="heading-<?= $redId ?>">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-<?= $redId ?>" aria-expanded="false" aria-controls="collapse-<?= $redId ?>">
                    <span class="red-cabecera">
                        <span><strong><?= htmlspecialchars($red['nombre']) ?></strong> <span class="text-muted ms-1"><?= htmlspecialchars($ipNetworkStr) ?>/<?= $cidr ?></span></span>
                        <span class="red-contadores">
                            <span class="badge bg-light text-dark border">Total: <?= $totalPosibles ?></span>
                            <span class="badge bg-success">Libres: <?= $totalLibres ?></span>
                            <span class="badge bg-primary">En uso: <?= $totalUsadas ?></span>
                            <span class="badge bg-warning text-dark">Reservadas: <?= $totalReservadas ?></span>
                        </span>
                    </span>
                </button>
            </h2>
            <div id="collapse-<?= $redId ?>" class="accordion-collapse collapse" aria-labelledby="heading-<?= $redId ?>">
                <div class="accordion-body">
                    <div class="red-disponibilidad mb-3">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <strong>Direcciones libres</strong>
                            <button type="button" class="btn btn-sm btn-outline-primary ver-ips-libres-completas" data-red-id="<?= $redId ?>" data-red-nombre="<?= htmlspecialchars($red['nombre'], ENT_QUOTES) ?>">Ver IPs libres</button>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach (array_slice($ipsLibres, 0, 5) as $ipLibre): ?>
                                <?php if ($puedeGestionarIps): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary reservar-ip" data-red-id="<?= $redId ?>" data-ip="<?= htmlspecialchars($ipLibre, ENT_QUOTES) ?>">Reservar <?= htmlspecialchars($ipLibre) ?></button>
                                <?php else: ?><span class="badge bg-light text-dark border"><?= htmlspecialchars($ipLibre) ?></span><?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!$ipsLibres): ?><span class="text-muted">No quedan direcciones libres en esta red.</span><?php endif; ?>
                        </div>
                    </div>
                    <h3 class="h6">Asignaciones y reservas</h3>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 tabla-ips-red">
                            <thead class="table-light"><tr><th>IP</th><th>Estado</th><th>Equipo</th><th>MAC</th><th>Usuario / Departamento</th><th>Tipo</th><?php if ($puedeGestionarIps): ?><th>Acciones</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach ($listaUsadas as $row): ?>
                                <?php $reservada = ($row['estado'] ?? '') === 'RESERVADA'; ?>
                                <tr class="ip-registro" data-estado="<?= $reservada ? 'RESERVADA' : 'USADA' ?>">
                                    <td class="text-nowrap"><code><?= htmlspecialchars($row['ip']) ?></code></td>
                                    <td><span class="badge <?= $reservada ? 'bg-warning text-dark' : 'bg-primary' ?>"><?= $reservada ? 'Reservada' : 'En uso' ?></span></td>
                                    <td>
                                        <?php if (!empty($row['equipo_id'])): ?><a href="equipo_ver.php?id=<?= (int)$row['equipo_id'] ?>"><?= htmlspecialchars($row['equipo_hostname'] ?: 'EQ-' . (int)$row['equipo_id']) ?></a>
                                        <?php else: ?><span class="text-muted"><?= $reservada ? 'Reserva sin equipo' : 'Sin equipo vinculado' ?></span><?php endif; ?>
                                    </td>
                                    <td class="text-nowrap"><?= htmlspecialchars($row['mac'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($row['equipo_usuario'] ?? '') ?><br><small class="text-muted"><?= htmlspecialchars($row['equipo_departamento'] ?? '') ?></small></td>
                                    <td><?= htmlspecialchars($row['equipo_tipo'] ?? '') ?></td>
                                    <?php if ($puedeGestionarIps): ?>
                                    <td><div class="d-flex flex-wrap gap-2">
                                        <?php if (!empty($row['equipo_id'])): ?><a class="btn btn-sm btn-outline-primary" href="equipo_editar.php?id=<?= (int)$row['equipo_id'] ?>#activo-red">Cambiar IP</a><?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger liberar-ip" data-id-ip="<?= (int)$row['id'] ?>" data-ip="<?= htmlspecialchars($row['ip'], ENT_QUOTES) ?>" data-equipo="<?= htmlspecialchars($row['equipo_hostname'] ?: (!empty($row['equipo_id']) ? 'EQ-' . (int)$row['equipo_id'] : ''), ENT_QUOTES) ?>"><?= $reservada ? 'Liberar reserva' : 'Liberar IP' ?></button>
                                    </div></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mt-2 red-vacia" <?= $listaUsadas ? 'hidden' : '' ?>>No hay asignaciones o reservas para mostrar.</p>
                </div>
            </div>
        </section>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<div class="modal fade" id="modalIpsLibres" tabindex="-1" aria-labelledby="modalIpsLibresTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-lg"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5" id="modalIpsLibresTitulo">IPs libres en <span id="modalNombreRed"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <div id="libres-aviso" class="alert" role="status" hidden></div>
            <p class="small text-muted">Direcciones disponibles en el inventario. La reserva no configura el dispositivo.</p>
            <label for="buscadorIpLibre" class="form-label">Filtrar direcciones libres</label>
            <input type="search" class="form-control mb-2" id="buscadorIpLibre" placeholder="Ej.: 10.52.2.50">
            <p class="small text-muted" id="libres-resultado" role="status"></p>
            <div class="table-responsive"><table class="table table-sm align-middle" id="tablaIpsLibres"><thead><tr><th>IP libre</th><th>Acción</th></tr></thead><tbody></tbody></table></div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="masIpsLibres" hidden>Mostrar más</button>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button></div>
    </div></div>
</div>
<script src="assets/js/redes.js?v=1"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
