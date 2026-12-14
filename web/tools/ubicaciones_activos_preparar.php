<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/ubicaciones_activos.php';prepararUbicacionesActivos($pdo);echo "OK: estructura ubicación/departamento/sección y SAP independiente; valores existentes conservados, sin asignaciones automáticas.\n";
