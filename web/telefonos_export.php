<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/equipos_schema.php';
ensureTelefonosSchema($pdo);
require_once __DIR__ . '/includes/telefonia_consulta.php';
telefoniaExportar($pdo, 'telefono', $_GET);
