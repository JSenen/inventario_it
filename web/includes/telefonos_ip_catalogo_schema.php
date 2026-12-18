<?php
// Preparación explícita: las pantallas no ejecutan DDL ni rellenan catálogos al consultar.
function tipPrepararCatalogo(PDO $pdo, bool $temporal=false): void
{
    $mysql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
    $tabla=$temporal?'CREATE TEMPORARY TABLE IF NOT EXISTS':'CREATE TABLE IF NOT EXISTS';
    $id=$mysql?'INT AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $motor=$mysql?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $pdo->exec("$tabla telefonos_ip_marcas(id $id,nombre VARCHAR(100) NOT NULL,clave VARCHAR(100) NOT NULL UNIQUE,version INT NOT NULL DEFAULT 1)$motor");
    $pdo->exec("$tabla telefonos_ip_modelos(id $id,marca_id INT NOT NULL,nombre VARCHAR(100) NOT NULL,clave VARCHAR(100) NOT NULL,imagen VARCHAR(255) NULL,activo INT NOT NULL DEFAULT 1,version INT NOT NULL DEFAULT 1,UNIQUE(marca_id,clave))$motor");
    $columnas=$mysql?$pdo->query('SHOW COLUMNS FROM telefonos_ip')->fetchAll(PDO::FETCH_ASSOC):$pdo->query('PRAGMA table_info(telefonos_ip)')->fetchAll(PDO::FETCH_ASSOC);
    $nombres=array_column($columnas,$mysql?'Field':'name');
    if (!in_array('modelo_id',$nombres,true)) $pdo->exec('ALTER TABLE telefonos_ip ADD COLUMN modelo_id INT NULL');
    if ($mysql) foreach ($columnas as $c) if ($c['Field']==='modelo' && strtolower($c['Type'])!=='varchar(100)') $pdo->exec('ALTER TABLE telefonos_ip MODIFY modelo VARCHAR(100) NOT NULL');
    if ($mysql) {
        $indices=$pdo->query('SHOW INDEX FROM telefonos_ip')->fetchAll(PDO::FETCH_ASSOC);
        if (!in_array('idx_telefonos_ip_modelo',array_column($indices,'Key_name'),true)) $pdo->exec('CREATE INDEX idx_telefonos_ip_modelo ON telefonos_ip(modelo_id)');
    }
    $pdo->beginTransaction();
    try {
        $inicial=(int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip_marcas')->fetchColumn()===0;
        $pendientes=$pdo->query('SELECT DISTINCT modelo FROM telefonos_ip WHERE modelo_id IS NULL ORDER BY modelo')->fetchAll(PDO::FETCH_COLUMN);
        $modelos=array_values(array_unique(array_merge($inicial?['7821','8861']:[],$pendientes)));
        if ($modelos) {
            $marca=$pdo->query("SELECT id FROM telefonos_ip_marcas WHERE clave='CISCO'")->fetchColumn();
            if (!$marca) {
                $pdo->exec("INSERT INTO telefonos_ip_marcas(nombre,clave) VALUES('Cisco','CISCO')");$marca=(int)$pdo->lastInsertId();
            }
            foreach ($modelos as $nombre) {
                $nombre=trim((string)$nombre);
                if ($nombre==='') $nombre='Modelo anterior sin especificar';
                $clave=mb_strtoupper($nombre,'UTF-8');
                $s=$pdo->prepare('SELECT id FROM telefonos_ip_modelos WHERE marca_id=? AND clave=?');$s->execute([$marca,$clave]);$modelo=$s->fetchColumn();
                if (!$modelo) {
                    $s=$pdo->prepare('INSERT INTO telefonos_ip_modelos(marca_id,nombre,clave) VALUES(?,?,?)');$s->execute([$marca,$nombre,$clave]);$modelo=(int)$pdo->lastInsertId();
                }
                $s=$pdo->prepare('UPDATE telefonos_ip SET modelo_id=? WHERE modelo_id IS NULL AND TRIM(modelo)=?');
                $s->execute([$modelo,$nombre==='Modelo anterior sin especificar'?'':$nombre]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
