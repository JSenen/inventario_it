<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/telefonos_ip_ui.php';
tipExigirPreparado($pdo);
$nodos = tipCatalogo($pdo);
$consulta = tipConsulta($_GET, $nodos);
$s = $pdo->prepare("SELECT " . tipSelect() . " " . tipFrom() . " {$consulta['where']} ORDER BY t.extension, t.id");
$s->execute($consulta['params']);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="telefonos_ip' . ($consulta['historico'] ? '_historico' : '') . '.csv"');
$salida = fopen('php://output', 'w');
fwrite($salida, "\xEF\xBB\xBF");
fputcsv($salida, ['ID','Modelo','Extensión','Dirección IP','Ubicación física','MAC','Número de serie','Estado','Observaciones'], ',', '"', '');
// Evita interpretar valores de inventario como fórmulas al abrir el CSV en una hoja de cálculo.
$textoCsv = static fn($valor) => preg_match('/\A[\s\x00-\x1f]*[=+@-]/u', (string)$valor) ? "'" . $valor : (string)$valor;
while ($fila = $s->fetch(PDO::FETCH_ASSOC)) {
    $datos = [$fila['id'],tipEtiquetaModelo($fila),$fila['extension'],$fila['ip'],$fila['fisica_id'] !== null ? uaRuta($nodos,$fila['fisica_id']) : 'Sin ubicación asignada',$fila['mac'],$fila['numero_serie'],$fila['estado'],$fila['observaciones']];
    fputcsv($salida, array_map($textoCsv, $datos), ',', '"', '');
}
fclose($salida);
