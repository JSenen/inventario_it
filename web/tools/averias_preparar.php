<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/averias.php';
ensureAveriasSchema($pdo);
echo "OK: seguimiento y actuaciones de averías preparados. Averías originales conservadas; no se han generado actuaciones antiguas.\n";
