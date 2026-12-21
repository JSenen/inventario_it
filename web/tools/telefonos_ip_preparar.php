<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/ubicaciones_activos.php';
prepararUbicacionesActivos($pdo);
require_once __DIR__ . '/../includes/telefonos_ip_schema.php';
$pdo->exec(tipEsquema());
require_once __DIR__ . '/../includes/telefonos_ip_catalogo_schema.php';
require_once __DIR__ . '/../includes/logger.php';
tipPrepararCatalogo($pdo);
ensureActividadLogsSchema($pdo);
echo "OK: telefonía IP preparada; catálogos de marcas/modelos y ubicación física preparados; terminales existentes conservados.\n";
