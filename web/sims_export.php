<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/sims_schema.php';
ensureSimsSchema($pdo);
require_once __DIR__ . '/includes/telefonia_consulta.php';
telefoniaExportar($pdo, 'sim', $_GET);
