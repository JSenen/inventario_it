<?php
require_once __DIR__ . '/ubicaciones_consulta.php';

// Una sola consulta para listados y exportaciones, incluidos los históricos.
function telefoniaConsulta(PDO $pdo, string $tipo, array $req): array
{
    if (!in_array($tipo, ['telefono', 'sim'], true)) throw new InvalidArgumentException('Tipo no válido.');
    $contexto = uaContextoConsulta($pdo);
    $tabla = uaTabla($tipo);
    $alias = $tipo === 'telefono' ? 't' : 's';
    $historico = ($req['historico'] ?? '0') === '1';
    $base = "$alias.estado " . ($historico ? '=' : '<>') . " 'Baja definitiva'";
    $where = [$base];
    $params = [];
    $search = $req['search'] ?? '';
    if (is_array($search)) $search = $search['value'] ?? '';
    $search = trim($search);
    if ($search !== '') {
        $cols = $tipo === 'telefono'
            ? ['t.etiqueta','t.numero_alfil','t.marca','t.modelo','t.numero_serie','t.imei','t.usuario_asignado','t.departamento','t.ubicacion','t.seccion','s.numero','s.operador','s.iccid']
            : ['s.etiqueta','s.numero_alfil','s.numero','s.numero_corto','s.iccid','s.operador','s.puk'];
        $partes = array_map(static fn($col) => "$col LIKE :search", $cols);
        $params[':search'] = "%$search%";
        $extra = uaBusquedaConsulta($contexto, $search, $params);
        if ($extra !== '') $partes[] = $extra;
        $where[] = '(' . implode(' OR ', $partes) . ')';
    }
    if (($req['estado'] ?? '') !== '') {
        $where[] = "$alias.estado = :estado";
        $params[':estado'] = $req['estado'];
    }
    if (($req['operador'] ?? '') !== '') {
        $where[] = 's.operador = :operador';
        $params[':operador'] = $req['operador'];
    }
    if ($tipo === 'telefono') {
        if (($req['sim_asignada'] ?? '') === 'con') $where[] = 'ts.sim_id IS NOT NULL';
        if (($req['sim_asignada'] ?? '') === 'sin') $where[] = 'ts.sim_id IS NULL';
    }
    uaFiltrosConsulta($contexto, $req, $where, $params, $alias);
    $from = $tipo === 'telefono'
        ? "FROM telefonos t LEFT JOIN telefono_sim ts ON ts.id = (
            SELECT rel.id FROM telefono_sim rel WHERE rel.telefono_id = t.id AND rel.fecha_liberacion IS NULL
            ORDER BY rel.fecha_asignacion DESC, rel.id DESC LIMIT 1)
            LEFT JOIN sims s ON s.id = ts.sim_id"
        : "FROM sims s LEFT JOIN telefono_sim ts ON ts.id = (
            SELECT rel.id FROM telefono_sim rel WHERE rel.sim_id = s.id AND rel.fecha_liberacion IS NULL
            ORDER BY rel.fecha_asignacion DESC, rel.id DESC LIMIT 1)
            LEFT JOIN telefonos t ON t.id = ts.telefono_id";
    $select = $tipo === 'telefono' ? 't.*, s.id sim_id, s.numero sim_numero, s.operador sim_operador' : 's.*, t.id telefono_id';
    if ($contexto['disponible']) {
        $from .= " LEFT JOIN activos_ubicaciones ua ON ua.tipo = '$tipo' AND ua.activo_id = $alias.id";
        $select .= ', ua.fisica_id, ua.fisica_revisada, ua.sap_codigo, ua.sap_revisada';
    }
    return ['contexto'=>$contexto, 'historico'=>$historico, 'select'=>$select, 'from'=>$from,
        'where'=>'WHERE ' . implode(' AND ', $where), 'params'=>$params, 'tabla'=>$tabla, 'base'=>$base, 'alias'=>$alias];
}

function telefoniaExportar(PDO $pdo, string $tipo, array $req): void
{
    $q = telefoniaConsulta($pdo, $tipo, $req);
    $stmt = $pdo->prepare("SELECT {$q['select']} {$q['from']} {$q['where']} ORDER BY {$q['alias']}.id ASC");
    $stmt->execute($q['params']);
    $filename = ($tipo === 'telefono' ? 'telefonos' : 'sims') . ($q['historico'] ? '_historico' : '') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF<table border=\"1\"><thead><tr>";
    $columnas = $tipo === 'telefono'
        ? ['id'=>'ID','etiqueta'=>'Etiqueta','marca'=>'Marca','modelo'=>'Modelo','numero_serie'=>'Número de serie','imei'=>'IMEI','usuario_asignado'=>'Usuario','fisica'=>'Ubicación física actual','sap'=>'Ubicación técnica SAP actual','departamento'=>'Departamento anterior (referencia)','seccion'=>'Sección anterior (referencia)','ubicacion'=>'Ubicación anterior (referencia)','sim_numero'=>'SIM número','sim_operador'=>'Operador SIM','estado'=>'Estado']
        : ['id'=>'ID','etiqueta'=>'Etiqueta','numero'=>'Número','numero_corto'=>'Número corto','iccid'=>'ICCID','operador'=>'Operador','puk'=>'PUK','fisica'=>'Ubicación física actual','sap'=>'Ubicación técnica SAP actual','estado'=>'Estado'];
    foreach ($columnas as $nombre) echo '<th>' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</th>';
    echo '</tr></thead><tbody>';
    while ($fila = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $fila = array_merge($fila, uaTextoConsulta($q['contexto'], $fila));
        echo '<tr>';
        foreach ($columnas as $campo => $nombre) {
            echo '<td style="mso-number-format:\'\\@\'">' . htmlspecialchars((string)($fila[$campo] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
}
