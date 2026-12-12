<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/directorio_tip.php';
require __DIR__ . '/../includes/admin_datos.php';
function comprobarTip(bool $valor, string $mensaje): void { if (!$valor) throw new RuntimeException($mensaje); }
// Todas las tablas de esta conexión son temporales; no usa cuentas ni datos reales.
$pdo->exec("CREATE TEMPORARY TABLE usuarios (id INT PRIMARY KEY, rol VARCHAR(20)) ENGINE=InnoDB");
$pdo->exec('CREATE TEMPORARY TABLE directorio_tip_accesos (usuario_id INT PRIMARY KEY) ENGINE=InnoDB');
$pdo->exec("CREATE TEMPORARY TABLE directorio_tip (tip VARCHAR(20) COLLATE utf8mb4_bin PRIMARY KEY, rango VARCHAR(100), nombre VARCHAR(100), apellidos VARCHAR(150), correo VARCHAR(150), movil VARCHAR(30), extension VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec('CREATE TEMPORARY TABLE directorio_tip_auditoria (usuario_id INT, accion VARCHAR(20), tip VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO usuarios VALUES (1,'admin'), (2,'admin'), (3,'usuario')");
$pdo->exec('INSERT INTO directorio_tip_accesos VALUES (1),(3)');
comprobarTip(!puedeDirectorioTip($pdo, 0), 'Acceso anónimo permitido');
comprobarTip(!puedeDirectorioTip($pdo, 2), 'Admin ordinario con acceso');
comprobarTip(!puedeDirectorioTip($pdo, 3), 'Cuenta no administradora con acceso');
comprobarTip(puedeDirectorioTip($pdo, 1), 'Superusuario sin acceso');
$_SESSION = ['usuario_id'=>1];
$datos = ['tip'=>'test-01','rango'=>'Prueba','nombre'=>'Nombre ficticio','apellidos'=>'Apellidos ficticios','correo'=>''];
guardarPersonaTip($pdo, $datos, false);
comprobarTip($pdo->query("SELECT correo IS NULL FROM directorio_tip WHERE tip='TEST-01'")->fetchColumn() == 1, 'Correo opcional no nulo');
$datos['correo'] = 'prueba@example.invalid';
$datos['rango'] = 'Rango actualizado';
$datos['movil'] = '+34 600 000 000';
$datos['extension'] = '00123';
guardarPersonaTip($pdo, $datos, true);
comprobarTip($pdo->query("SELECT rango FROM directorio_tip WHERE tip='TEST-01'")->fetchColumn() === 'Rango actualizado', 'Edición no guardada');
try { guardarPersonaTip($pdo, $datos, false); throw new LogicException('TIP duplicada admitida'); } catch (PDOException $e) { comprobarTip((int)$e->errorInfo[1] === 1062, 'Error inesperado en duplicado'); }
comprobarTip($pdo->query('SELECT COUNT(*) FROM directorio_tip_auditoria')->fetchColumn() == 2, 'Auditoría de transacción incorrecta');
foreach (['correo'=>"mal-formato",'nombre'=>'','tip'=>'../otra', 'apellidos'=>str_repeat('á',151)] as $campo=>$valor) {
    try { validarPersonaTip(array_replace($datos,[$campo=>$valor])); throw new LogicException('Dato incorrecto admitido: '.$campo); } catch (InvalidArgumentException $e) {}
}
comprobarTip($pdo->query("SELECT extension FROM directorio_tip WHERE tip='TEST-01'")->fetchColumn() === '00123', 'Extensión perdió ceros iniciales');
comprobarTip($pdo->query("SELECT movil FROM directorio_tip WHERE tip='TEST-01'")->fetchColumn() === '+34 600 000 000', 'Móvil no guardado');
$pdo->exec('DELETE FROM directorio_tip_accesos WHERE usuario_id=1');
comprobarTip(!puedeDirectorioTip($pdo, 1), 'Revocación no efectiva');
foreach (['directorio_tip','directorio_tip_accesos','directorio_tip_auditoria'] as $tabla) comprobarTip(!isset(datosCatalogo()[$tabla]), 'Tabla privada expuesta al editor');
echo "OK: superusuario exclusivo, denegación de admin y anónimo, revocación, validación, duplicados, edición, auditoría y exclusión del editor\n";

$pdo->exec('INSERT INTO directorio_tip_accesos VALUES (1)');
$stmt=$pdo->prepare('INSERT INTO directorio_tip (tip, rango, nombre, apellidos) VALUES (?, ?, ?, ?)');
for ($i=52; $i>=1; $i--) $stmt->execute(['LIST-'.str_pad((string)$i,3,'0',STR_PAD_LEFT),'Prueba','Ficticio','Sin datos reales']);
$pagina1=listarPersonasTip($pdo);
$pagina2=listarPersonasTip($pdo,'',2);
comprobarTip($pagina1['total']===53 && $pagina1['paginas']===2, 'Recuento de listado incorrecto');
comprobarTip($pagina1['filas'][0]['tip']==='LIST-001' && $pagina1['filas'][49]['tip']==='LIST-050', 'Listado no ordenado por TIP');
comprobarTip($pagina2['filas'][0]['tip']==='LIST-051' && count($pagina2['filas'])===3, 'Paginación incompleta');
comprobarTip(listarPersonasTip($pdo,'LIST-052')['total']===1, 'Filtro no conservado en listado');
comprobarTip(listarPersonasTip($pdo,'%',1)['total']===0, 'Comodín de búsqueda no escapado');
comprobarTip(listarPersonasTip($pdo,'',999)['pagina']===2, 'Página fuera de rango no ajustada');
echo "OK: listado inicial por TIP, paginación completa, filtro y búsqueda literal\n";
