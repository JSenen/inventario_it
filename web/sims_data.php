<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/sims_schema.php';

ensureSimsSchema($pdo);

require_once __DIR__ . '/includes/telefonia_consulta.php';
$consulta = telefoniaConsulta($pdo, 'sim', $_GET);

function jsonError(string $msg): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $msg]);
    exit;
}

// Parámetros DataTables
$draw   = $_GET['draw'] ?? 1;
$start  = $_GET['start'] ?? 0;
$length = $_GET['length'] ?? 25;
$search = $_GET['search']['value'] ?? '';

// Columnas permitidas para ordenar
$columns = ['s.numero_alfil', 's.etiqueta', 's.numero', 's.numero_corto', 's.iccid', 's.operador', 's.puk', 's.estado', uaOrdenFisicoConsulta($pdo, $consulta['contexto'], 's')];
$orderColIndex = $_GET['order'][0]['column'] ?? 0;
$orderDir = ($_GET['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$orderColumn   = $columns[$orderColIndex] ?? 's.id';

$where = $consulta['where'];
$params = $consulta['params'];
$fromClause = $consulta['from'];

try {
    // Total registros
    $totalStmt = $pdo->query("SELECT COUNT(*) FROM {$consulta['tabla']} {$consulta['alias']} WHERE {$consulta['base']}");
    $recordsTotal = (int)$totalStmt->fetchColumn();

    // Total filtrados
    if ($where) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) $fromClause $where");
        $countStmt->execute($params);
        $recordsFiltered = (int)$countStmt->fetchColumn();
    } else {
        $recordsFiltered = $recordsTotal;
    }

    // Datos
    $sql = "SELECT {$consulta['select']}
            $fromClause
            $where
            ORDER BY $orderColumn $orderDir, s.id ASC
            LIMIT :start, :length";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }

    $stmt->bindValue(':start', (int)$start, PDO::PARAM_INT);
    $stmt->bindValue(':length', (int)$length, PDO::PARAM_INT);

    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    jsonError('Error en consulta: ' . $e->getMessage());
}

// Formatear filas
$data = [];
foreach ($rows as $r) {
    $ubicaciones = uaTextoConsulta($consulta['contexto'], $r);
    $acciones = '
        <a href="sims_ver.php?id=' . (int)$r['id'] . '" class="btn btn-sm btn-info">Ver</a>
        <a href="sims_editar.php?id=' . (int)$r['id'] . '" class="btn btn-sm btn-warning">Editar</a>
    ';

    $telefonoId = isset($r['telefono_id']) ? (int)$r['telefono_id'] : 0;
    if ($telefonoId > 0) {
        $acciones .= '
            <a
                href="sim_liberar.php?sim_id=' . (int)$r['id'] . '&return=' . rawurlencode('sims.php') . '"
                class="btn btn-sm btn-outline-danger"
                data-confirm-message="Se liberara esta SIM del telefono actual. Continuar?"
            >Liberar</a>
        ';
    }

    $etiquetaSim = trim((string)($r['etiqueta'] ?? ''));
    $data[] = [
        'id'       => $r['id'],
        'numero_alfil' => htmlspecialchars($r['numero_alfil'] ?? ''),
        'etiqueta' => $etiquetaSim !== '' ? '<span class="etiqueta-ok">' . htmlspecialchars($etiquetaSim) . '</span>' : '<span class="etiqueta-missing">(sin etiqueta)</span>',
        'numero'   => '<span class="sim-numero-destacado">' . htmlspecialchars((string)($r['numero'])) . '</span>',
        'numero_corto' => '<span class="sim-numero-corto">' . htmlspecialchars((string)($r['numero_corto'] ?? '')). '</span>',
        'iccid'    => htmlspecialchars((string)($r['iccid'])),
        'operador' => htmlspecialchars((string)($r['operador'])),
        'puk'      => htmlspecialchars((string)($r['puk'])),
        'estado'   => htmlspecialchars((string)($r['estado'])),
        'ubicacion' => htmlspecialchars($ubicaciones['fisica']) . '<br><small>SAP: ' . htmlspecialchars($ubicaciones['sap']) . '</small>',
        'acciones' => $acciones
    ];
}

echo json_encode([
    'draw'            => (int)$draw,
    'recordsTotal'    => $recordsTotal,
    'recordsFiltered' => $recordsFiltered,
    'data'            => $data
]);
