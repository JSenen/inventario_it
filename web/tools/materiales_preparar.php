<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../config.php';
$columnas=['actor_tip'=>'VARCHAR(100) NULL','destinatario_tip'=>'VARCHAR(100) NULL','stock_antes'=>'INT NULL','stock_despues'=>'INT NULL'];
$actuales=$pdo->query('SHOW COLUMNS FROM materiales_movimientos')->fetchAll(PDO::FETCH_COLUMN);
foreach ($columnas as $nombre=>$tipo) if (!in_array($nombre,$actuales,true)) $pdo->exec("ALTER TABLE materiales_movimientos ADD COLUMN $nombre $tipo");
$camposMaterial=$pdo->query('SHOW COLUMNS FROM materiales')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('numero_alfil',$camposMaterial,true)) $pdo->exec('ALTER TABLE materiales ADD COLUMN numero_alfil VARCHAR(50) NULL');
echo "OK: columnas de trazabilidad de materiales preparadas; código ALFIL opcional preparado; histórico conservado.\n";
