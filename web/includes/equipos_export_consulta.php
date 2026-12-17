<?php
require_once __DIR__ . '/ubicaciones_consulta.php';

function equiposExportConsulta(PDO $pdo, array $req): array
{
    $contexto = uaContextoConsulta($pdo);
    $where = [($req['historico'] ?? '0') === '1' ? "e.estado = 'Baja definitiva'" : "e.estado <> 'Baja definitiva'"];
    $params = [];
    foreach (['estado', 'tipo'] as $campo) {
        if (($req[$campo] ?? '') !== '') {
            $where[] = "e.$campo = :$campo";
            $params[":$campo"] = $req[$campo];
        }
    }
    uaFiltrosConsulta($contexto, $req, $where, $params);
    if (($req['etiqueta_estado'] ?? '') === 'con') $where[] = "e.etiqueta IS NOT NULL AND e.etiqueta <> ''";
    if (($req['etiqueta_estado'] ?? '') === 'sin') $where[] = "(e.etiqueta IS NULL OR e.etiqueta = '')";
    if (trim($req['licencias'] ?? '') !== '') {
        $where[] = 'UPPER(CAST(e.licencias AS CHAR)) LIKE :licencias';
        $params[':licencias'] = '%' . strtoupper(trim($req['licencias'])) . '%';
    }
    $search = trim($req['search']['value'] ?? '');
    if ($search !== '') {
        $cols = ['e.id', 'e.numero_alfil', 'e.etiqueta', 'e.tipo', 'e.marca', 'e.modelo', 'e.numero_serie', 'e.hostname', 'e.usuario_asignado', 'e.departamento', 'e.ubicacion', 'e.fecha_compra', 'e.fecha_baja', 'e.proveedor', 'e.coste', 'e.estado', 'e.notas', 'e.licencias', 'ip.ip', 'ip.mac'];
        $partes = array_map(static fn($col) => "UPPER(CAST($col AS CHAR)) LIKE :search", $cols);
        $params[':search'] = '%' . strtoupper($search) . '%';
        $extra = uaBusquedaConsulta($contexto, $search, $params);
        if ($extra !== '') $partes[] = $extra;
        $where[] = '(' . implode(' OR ', $partes) . ')';
    }
    $join = $contexto['disponible'] ? "LEFT JOIN activos_ubicaciones ua ON ua.tipo = 'equipo' AND ua.activo_id = e.id" : '';
    $select = $contexto['disponible'] ? ', ua.fisica_id, ua.fisica_revisada, ua.sap_codigo, ua.sap_revisada' : '';
    $sql = "SELECT e.*, s.nombre seccion_nombre, ip.ip ip_principal $select FROM equipos e
        LEFT JOIN secciones s ON s.id = e.seccion_id
        LEFT JOIN ips_equipos ip ON ip.equipo_id = e.id AND ip.es_principal = 1
        $join WHERE " . implode(' AND ', $where) . ' ORDER BY e.id ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return [$stmt, $contexto];
}
