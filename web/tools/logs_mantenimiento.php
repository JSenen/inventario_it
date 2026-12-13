<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../config.php';require __DIR__.'/../includes/logs_consulta.php';
$o=getopt('',['preparar','simular','archivar','lotes:']);
ensureLogsMantenimientoSchema($pdo);
if (isset($o['preparar'])) { echo "Esquema de auditoría preparado. Histórico conservado.\n";exit; }
if (isset($o['simular']) || !isset($o['archivar'])) { echo json_encode(['politica'=>politicaLogs($pdo),'candidatos'=>logsCandidatos($pdo)],JSON_PRETTY_PRINT)."\n";exit; }
$lotes=max(1,min(100,(int)($o['lotes']??1)));$total=0;
for ($i=0;$i<$lotes;$i++) { $r=archivarLogs($pdo);$n=array_sum($r);$total+=$n;if (!$n) break; }
echo "Eventos trasladados al archivo: $total. No se ha eliminado el histórico.\n";
