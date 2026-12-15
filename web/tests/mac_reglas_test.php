<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';require __DIR__.'/../includes/mac_mantenimiento.php';
$tabla='prueba_mac_'.bin2hex(random_bytes(6));
function reglaCheck($v,$msg){if(!$v)throw new RuntimeException($msg);}
try{
    // MariaDB no admite triggers en tablas temporales: esta tabla aislada se retira al terminar.
    $pdo->exec("CREATE TABLE `$tabla` (id INT AUTO_INCREMENT PRIMARY KEY,mac VARCHAR(17),nota VARCHAR(50)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO `$tabla`(mac) VALUES ('incorrecta')");instalarReglasMac($pdo,$tabla);instalarReglasMac($pdo,$tabla);
    $insert=$pdo->prepare("INSERT INTO `$tabla`(mac) VALUES (?)");
    foreach(['aabbccddeeff','aa-bb-cc-dd-ee-ff','aa:bb:cc:dd:ee:ff','aabb.ccdd.eeff'] as $v){$insert->execute([$v]);$id=(int)$pdo->lastInsertId();reglaCheck($pdo->query("SELECT mac FROM `$tabla` WHERE id=$id")->fetchColumn()==='AA:BB:CC:DD:EE:FF','INSERT no normalizado');}
    $pdo->exec("UPDATE `$tabla` SET mac='001122334455' WHERE id=2");reglaCheck($pdo->query("SELECT mac FROM `$tabla` WHERE id=2")->fetchColumn()==='00:11:22:33:44:55','UPDATE no normalizado');
    foreach(["INSERT INTO `$tabla`(mac) VALUES ('no-valida')","UPDATE `$tabla` SET mac='no-valida' WHERE id=2"] as $sql){$fallo=false;try{$pdo->exec($sql);}catch(PDOException $e){$fallo=$e->getCode()==='45000';}reglaCheck($fallo,'MAC inválida admitida por SQL');}
    $pdo->exec("UPDATE `$tabla` SET nota='Cambio ajeno a MAC' WHERE id=1");reglaCheck($pdo->query("SELECT mac FROM `$tabla` WHERE id=1")->fetchColumn()==='incorrecta','Regla modificó MAC antigua inválida');
    $insert->execute(['']);$id=(int)$pdo->lastInsertId();reglaCheck($pdo->query("SELECT mac FROM `$tabla` WHERE id=$id")->fetch(PDO::FETCH_ASSOC)['mac']===null,'Vacío no normalizado a NULL');
    $insert->execute([null]);
    echo "OK: triggers SQL INSERT/UPDATE, instalación repetible, rechazo de MAC inválida y conservación de datos heredados.\n";
}finally{$pdo->exec("DROP TABLE IF EXISTS `$tabla`");}
