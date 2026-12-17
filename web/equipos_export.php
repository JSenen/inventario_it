<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/equipos_export_consulta.php';
[$stmt, $contexto] = equiposExportConsulta($pdo, $_GET);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="equipos_export.csv"');
$fp = fopen('php://output', 'w');
fputcsv($fp, ['ID', 'Etiqueta', 'Numero serie', 'Tipo', 'Marca', 'Modelo', 'Usuario asignado', 'Ubicación física actual (ruta completa)', 'Ubicación técnica SAP actual', 'Departamento anterior (referencia)', 'Sección anterior (referencia)', 'Ubicación anterior (referencia)', 'Hostname / Servicio', 'IP principal', 'Estado', 'Notas']);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $actual = uaTextoConsulta($contexto, $row);
    fputcsv($fp, [$row['id'], $row['etiqueta'], $row['numero_serie'], $row['tipo'], $row['marca'], $row['modelo'], $row['usuario_asignado'], $actual['fisica'], $actual['sap'], $row['departamento'], $row['seccion_nombre'], $row['ubicacion'], $row['hostname'], $row['ip_principal'], $row['estado'], $row['notas']]);
}
fclose($fp);
