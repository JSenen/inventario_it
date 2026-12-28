<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/renovaciones_sim.php';
require_once __DIR__ . '/../includes/altas_activos.php';
$mysql = in_array('--mysql', $argv, true);
if ($mysql) {
    require __DIR__ . '/../config.php';
} else {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
$create = $mysql ? 'CREATE TEMPORARY TABLE' : 'CREATE TABLE';
$id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
foreach (['equipos', 'telefonos'] as $tabla) {
    $pdo->exec("$create $tabla (id INT PRIMARY KEY, estado VARCHAR(30))");
    $pdo->exec("INSERT INTO $tabla VALUES (1,'Activo'),(2,'Almacén'),(3,'Baja definitiva')");
}
$pdo->exec("$create sims (id INT PRIMARY KEY, numero VARCHAR(20), operador VARCHAR(50), iccid VARCHAR(30), estado VARCHAR(30))");
$pdo->exec("INSERT INTO sims VALUES (10,'600000010','Pruebas','ICCID-10','Asignada'),(11,'600000011','Pruebas','ICCID-11','Asignada')");
foreach (['equipo' => 'equipo_sim', 'telefono' => 'telefono_sim'] as $tipo => $tabla) {
    $pdo->exec("$create $tabla (id $id, {$tipo}_id INT, sim_id INT, fecha_asignacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP, fecha_liberacion TIMESTAMP NULL)");
}
function rsCheck(bool $ok, string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function rsRechaza(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Se ha admitido una operación no válida.');
}
function rsSnapshot(PDO $pdo): array {
    $r = [];
    foreach (['equipo_sim', 'telefono_sim', 'sims'] as $tabla) $r[$tabla] = $pdo->query("SELECT * FROM $tabla ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    return $r;
}
foreach ([[], ['estado' => ''], ['estado' => '   ']] as $entrada) {
    rsCheck(altaEstadoInicial($entrada) === 'Almacén', 'Un alta sin estado no queda en Almacén.');
}
rsCheck(altaEstadoInicial(['estado' => ' Activo ']) === 'Activo', 'No conserva una elección explícita.');
rsRechaza(fn() => altaEstadoInicial(['estado' => []]));
rsCheck(!altaRequiereUsuario('Almacén') && altaRequiereUsuario('Activo') && altaRequiereUsuario('Prestado'), 'Obligatoriedad de usuario incorrecta.');
foreach (['equipo', 'telefono'] as $tipo) {
    [$tabla, $columna] = renovacionSimRelacion($tipo);
    $otraTabla = $tipo === 'equipo' ? 'telefono_sim' : 'equipo_sim';
    $otraColumna = $tipo === 'equipo' ? 'telefono_id' : 'equipo_id';
    $pdo->exec('DELETE FROM equipo_sim');
    $pdo->exec('DELETE FROM telefono_sim');
    // Renovar sin SIM es válido.
    $pdo->beginTransaction();
    renovacionBloquearActivos($pdo, $tipo, 1, 2);
    rsCheck(renovacionTrasladarSim($pdo, $tipo, 1, 2, false, 0) === null, 'Obliga a tener SIM.');
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10));
    $pdo->commit();
    $pdo->exec("INSERT INTO $tabla ($columna,sim_id) VALUES (1,10),(2,11)");
    rsCheck((int)renovacionSimsActivas($pdo, $tipo, 1)[0]['id'] === 10, 'No muestra la SIM.');
    // No trasladar conserva ambas asignaciones, aunque el sustituto tenga SIM.
    $antes = rsSnapshot($pdo);
    $pdo->beginTransaction();
    renovacionTrasladarSim($pdo, $tipo, 1, 2, false, 10);
    $pdo->commit();
    rsCheck(rsSnapshot($pdo) === $antes, 'Desmarcar modifica asignaciones.');
    $pdo->beginTransaction();
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10));
    $pdo->rollBack();
    rsCheck(rsSnapshot($pdo) === $antes, 'El conflicto altera datos.');
    $pdo->exec("DELETE FROM $tabla WHERE $columna=2");
    // Formularios obsoletos, activos dados de baja y dobles asignaciones.
    $pdo->beginTransaction();
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 11));
    rsRechaza(fn() => renovacionBloquearActivos($pdo, $tipo, 1, 3));
    rsRechaza(fn() => renovacionBloquearActivos($pdo, $tipo, 1, 1));
    rsRechaza(fn() => renovacionBloquearActivos($pdo, $tipo, 1, 99));
    $pdo->rollBack();
    $pdo->exec("INSERT INTO $otraTabla ($otraColumna,sim_id) VALUES (1,10)");
    $pdo->beginTransaction();
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10));
    $pdo->rollBack();
    $pdo->exec("DELETE FROM $otraTabla");
    $pdo->exec("INSERT INTO $tabla ($columna,sim_id) VALUES (1,11)");
    $pdo->beginTransaction();
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10));
    $pdo->rollBack();
    $pdo->exec("DELETE FROM $tabla WHERE sim_id=11");
    // Un fallo posterior debe revertir también el traslado.
    $antes = rsSnapshot($pdo);
    $pdo->beginTransaction();
    renovacionBloquearActivos($pdo, $tipo, 1, 2);
    rsCheck(renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10) === 10, 'No devuelve la SIM.');
    rsCheck(renovacionSimsActivas($pdo, $tipo, 1) === [], 'Sigue activa en origen.');
    rsCheck((int)renovacionSimsActivas($pdo, $tipo, 2)[0]['id'] === 10, 'No llega al sustituto.');
    $pdo->rollBack();
    rsCheck(rsSnapshot($pdo) === $antes, 'Rollback deja el traslado a medias.');
    $pdo->beginTransaction();
    renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10);
    $pdo->commit();
    rsCheck((int)$pdo->query("SELECT COUNT(*) FROM $tabla WHERE fecha_liberacion IS NOT NULL")->fetchColumn() === 1, 'No conserva el histórico.');
    rsCheck($pdo->query('SELECT estado FROM sims WHERE id=10')->fetchColumn() === 'Asignada', 'Estado de SIM incorrecto.');
    $pdo->beginTransaction();
    rsRechaza(fn() => renovacionTrasladarSim($pdo, $tipo, 1, 2, true, 10));
    $pdo->rollBack();
}
echo 'OK ' . ($mysql ? 'MariaDB (tablas temporales)' : 'SQLite en memoria') . ": altas en Almacén, usuario condicional, SIM opcional en equipos/teléfonos, conflictos, histórico y rollback.\n";
