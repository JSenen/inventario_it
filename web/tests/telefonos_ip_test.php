<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/telefonos_ip.php';
$mysql = in_array('--mysql', $argv, true);
if ($mysql) {
    require __DIR__ . '/../config.php';
    require __DIR__ . '/fixtures_logs.php';
    prepararLogsTemporales($pdo);
} else {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE actividad_logs(usuario_tip TEXT,accion TEXT,modulo TEXT,nivel TEXT,detalles TEXT,ip TEXT,ruta TEXT,metodo TEXT,user_agent TEXT,usuario_id INTEGER,entidad TEXT,entidad_id TEXT,cambios TEXT,solicitud_id TEXT,visibilidad TEXT)');
}
require_once __DIR__ . '/../includes/telefonos_ip_schema.php';
$esquema = tipEsquema();
$instalacion = __DIR__ . '/../../db/telefonos_ip.sql';
if (is_file($instalacion) && trim(file_get_contents($instalacion)) !== trim($esquema)) throw new RuntimeException('El esquema de instalación y la herramienta CLI no coinciden.');
$esquema = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $esquema);
if (!$mysql) {
    $esquema = str_replace('id INT AUTO_INCREMENT PRIMARY KEY', 'id INTEGER PRIMARY KEY AUTOINCREMENT', $esquema);
    $esquema = preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $esquema);
    $esquema = preg_replace('/^\s*INDEX [^\n]*\n/m', '', $esquema);
    $esquema = preg_replace('/,\s*\)/', ')', $esquema);
    $esquema = preg_replace('/ ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/', '', $esquema);
}
// Simula una instalación anterior, sin modelo_id.
$esquema = str_replace("    modelo_id INT NULL,\n", '', $esquema);
$esquema = str_replace("    INDEX idx_telefonos_ip_modelo (modelo_id),\n", '', $esquema);
$esquema = str_replace('modelo VARCHAR(100)', 'modelo VARCHAR(20)', $esquema);
$pdo->exec($esquema);
$pdo->exec("INSERT INTO telefonos_ip(modelo,extension,estado) VALUES('7821','00999','Activo')");
$legacyId=(int)$pdo->lastInsertId();
require_once __DIR__ . '/../includes/telefonos_ip_catalogo_schema.php';
tipPrepararCatalogo($pdo,true);
$ti7821=(int)$pdo->query("SELECT id FROM telefonos_ip_modelos WHERE nombre='7821'")->fetchColumn();
$ti8861=(int)$pdo->query("SELECT id FROM telefonos_ip_modelos WHERE nombre='8861'")->fetchColumn();
$legacy=tipBuscar($pdo,$legacyId);
tiCheck((int)$legacy['modelo_id']===$ti7821 && $legacy['extension']==='00999' && (int)$legacy['version']===1, 'La migración modifica el terminal anterior o no asigna su modelo');
tipPrepararCatalogo($pdo,true);
tiCheck(count(tipModelos($pdo))===2, 'Repetir la preparación duplica modelos');
$pdo->exec('DELETE FROM telefonos_ip WHERE id='.$legacyId);
$pdo->exec('CREATE TEMPORARY TABLE ubicaciones_fisicas(id INT PRIMARY KEY,nombre VARCHAR(150),padre_id INT NULL,nivel VARCHAR(20))');
$pdo->exec("INSERT INTO ubicaciones_fisicas VALUES(1,'Sede A',NULL,'ubicacion'),(2,'Soporte',1,'departamento'),(3,'Taller',2,'seccion'),(4,'Sede B',NULL,'ubicacion'),(5,'Soporte',4,'departamento')");
$_SESSION = ['usuario_id'=>1,'tip'=>'TEST-IP'];
function tiCheck($ok,string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function tiError(callable $f,string $mensaje): void { try {$f();} catch (InvalidArgumentException $e) {return;} throw new RuntimeException($mensaje); }
function tiEntrada(array $cambios=[]): array { return array_replace(['modelo_id'=>(string)$GLOBALS['ti7821'],'extension'=>'00123','ip'=>'10.10.1.25','fisica_id'=>'3','mac'=>'aabb.ccdd.ee01','numero_serie'=>'sn-001','estado'=>'Activo','observaciones'=>'Despacho 2'], $cambios); }
function tiIds(PDO $pdo,array $req): array {
    $q = tipConsulta($req,tipCatalogo($pdo));
    $s = $pdo->prepare("SELECT t.id " . tipFrom() . " {$q['where']} ORDER BY t.id");
    $s->execute($q['params']);
    return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
}
$id = tipGuardar($pdo, tiEntrada());
$fila = tipBuscar($pdo,$id);
tiCheck($fila['extension']==='00123' && $fila['mac']==='AA:BB:CC:DD:EE:01' && $fila['numero_serie']==='SN-001', 'Se pierden ceros o no se normaliza MAC/serie');
$id2 = tipGuardar($pdo,tiEntrada(['modelo_id'=>(string)$ti8861,'fisica_id'=>'5','ip'=>'','mac'=>'','numero_serie'=>'','estado'=>'Baja']));
$id3 = tipGuardar($pdo,tiEntrada(['extension'=>'','fisica_id'=>'','ip'=>'','mac'=>'','numero_serie'=>'','estado'=>'Almacén']));
$id4 = tipGuardar($pdo,tiEntrada(['extension'=>'9','fisica_id'=>'3','mac'=>'','numero_serie'=>'SN-ARCHIVO','estado'=>'Baja definitiva']));
tiCheck(tiIds($pdo,[])===[$id,$id2,$id3], 'La baja definitiva aparece en el listado general');
tiCheck(tiIds($pdo,['historico'=>'1'])===[$id4], 'El histórico no separa baja definitiva');
tiCheck(tiIds($pdo,['estado'=>'Baja'])===[$id2], 'La baja pendiente desaparece');
tiCheck(tiIds($pdo,['fisica_id'=>'1'])===[$id], 'El filtro físico no incluye descendientes');
tiCheck(tiIds($pdo,['fisica_id'=>'5'])===[$id2], 'Mezcla departamentos homónimos');
tiCheck(tiIds($pdo,['fisica_id'=>'sin'])===[$id3], 'Filtro sin ubicación incorrecto');
tiCheck(tiIds($pdo,['q'=>'Sede A'])===[$id], 'Búsqueda por ruta física incorrecta');
tiCheck(tiIds($pdo,['q'=>'aabbccddee01'])===[$id], 'No encuentra una MAC con otro formato');
tiCheck(tiIds($pdo,['q'=>'AA:BB:CC:DD:EE01:'])===[], 'Un texto MAC incompleto debe permitir buscar');
tiCheck(tiIds($pdo,['modelo_id'=>(string)$ti8861])===[$id2], 'Filtro por modelo incorrecto');
$r = tipResumen($pdo,tipCatalogo($pdo));
tiCheck($r['total']===3 && $r['Baja']===1 && $r['sin_ubicacion']===1 && $r['modelos'][$ti7821]['total']===2 && $r['modelos'][$ti8861]['total']===1, 'Tarjetas incluyen bajas definitivas o pierden registros');
tiCheck(count($r['ubicaciones'])===2,'El top mezcla sedes homónimas');
foreach ([['modelo_id'=>'999999'],['mac'=>'MAC NO VALIDA'],['ip'=>'999.1.1.1'],['estado'=>'Desconocido'],['extension'=>'<script>'],['fisica_id'=>'9999'],['modelo_id'=>[]]] as $datos) tiError(fn()=>tipGuardar($pdo,tiEntrada($datos)), 'Se aceptó un dato inválido');
tiError(fn()=>tipGuardar($pdo,tiEntrada(['numero_serie'=>'OTRA','mac'=>'AA-BB-CC-DD-EE-01'])), 'Se duplicó la MAC');
tiError(fn()=>tipGuardar($pdo,tiEntrada(['numero_serie'=>'sn-001','mac'=>''])), 'Se duplicó el número de serie');
tiCheck((int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip')->fetchColumn()===4,'Se insertó una fila parcial tras error');
$editar = tiEntrada(['extension'=>'00456','fisica_id'=>'1','estado'=>'Baja definitiva']);
tipGuardar($pdo,$editar,$id,(int)$fila['version']);
tiCheck(tiIds($pdo,[])===[$id2,$id3] && tiIds($pdo,['historico'=>'1'])===[$id,$id4], 'El cambio a baja definitiva no actualiza vistas');
tiError(fn()=>tipGuardar($pdo,tiEntrada(['extension'=>'999']),$id,(int)$fila['version']), 'Una edición obsoleta sobrescribe el teléfono');
tiCheck(tipBuscar($pdo,$id)['extension']==='00456', 'La edición obsoleta cambió datos');
$actual = tipBuscar($pdo,$id);
tipGuardar($pdo,tiEntrada(['ip'=>'2001:0db8::1','estado'=>'Activo']),$id,(int)$actual['version']);
tiCheck(tipBuscar($pdo,$id)['ip']==='2001:db8::1', 'No normaliza IPv6 o no permite restaurar el terminal');
tiCheck((int)$pdo->query("SELECT COUNT(*) FROM actividad_logs WHERE entidad='telefonos_ip'")->fetchColumn()===6,'Falta auditoría de las altas y cambios');
// Catálogo ampliable, sin depender de un fabricante ni de nombres hardcodeados.
$marca=tipMarcaGuardar($pdo,'  Otra   marca ');
tiError(fn()=>tipMarcaGuardar($pdo,'otra marca'),'Marca duplicada con distinta caja/espacios');
$nuevo=tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>'Nuevo 2027','activo'=>'1']);
tiError(fn()=>tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>'nuevo 2027','activo'=>'1']),'Modelo duplicado en la misma marca');
$cisco=(int)$pdo->query("SELECT id FROM telefonos_ip_marcas WHERE clave='CISCO'")->fetchColumn();
$homonimo=tipModeloGuardar($pdo,['marca_id'=>(string)$cisco,'nombre'=>'Nuevo 2027','activo'=>'1']);
tiCheck($homonimo!==$nuevo,'No permite modelos homónimos de fabricantes distintos');
$nuevoTelefono=tipGuardar($pdo,tiEntrada(['modelo_id'=>(string)$nuevo,'numero_serie'=>'NUEVO','mac'=>'']));
tiCheck(tipEtiquetaModelo(tipBuscar($pdo,$nuevoTelefono))==='Otra marca Nuevo 2027','La ficha no usa la nueva marca/modelo');
tiCheck(tiIds($pdo,['q'=>'Otra marca'])===[$nuevoTelefono],'No busca por marca nueva');
$datosModelo=tipModeloBuscar($pdo,$nuevo);
tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>'Nuevo 2027 revisado','activo'=>'0'],$nuevo,(int)$datosModelo['version']);
tiCheck((int)tipBuscar($pdo,$nuevoTelefono)['modelo_id']===$nuevo,'Desactivar/renombrar cambia el vínculo del teléfono');
tiCheck(str_contains(tipEtiquetaModelo(tipBuscar($pdo,$nuevoTelefono)),'revisado'),'La ficha no refleja la corrección del nombre');
tiError(fn()=>tipGuardar($pdo,tiEntrada(['modelo_id'=>(string)$nuevo,'numero_serie'=>'INACTIVO','mac'=>''])),'Asigna un modelo desactivado a un nuevo teléfono');
$tel=tipBuscar($pdo,$nuevoTelefono);
tipGuardar($pdo,tiEntrada(['modelo_id'=>(string)$nuevo,'numero_serie'=>'NUEVO','mac'=>'','extension'=>'00888']),$nuevoTelefono,(int)$tel['version']);
tiCheck(tipBuscar($pdo,$nuevoTelefono)['extension']==='00888','No permite editar un terminal de un modelo antiguo');
tiError(fn()=>tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>'Sobrescrito','activo'=>'1'],$nuevo,(int)$datosModelo['version']),'Edición obsoleta de modelo admitida');
$mar=tipMarcaBuscar($pdo,$marca);tipMarcaGuardar($pdo,'Fabricante futuro',$marca,(int)$mar['version']);
tiError(fn()=>tipMarcaGuardar($pdo,'Marca antigua',$marca,(int)$mar['version']),'Edición obsoleta de marca admitida');
tiCheck(str_starts_with(tipEtiquetaModelo(tipBuscar($pdo,$nuevoTelefono)),'Fabricante futuro'),'La ficha fija Cisco en lugar de la marca');
$imagen='uploads/telefonos_ip/modelos/'.str_repeat('a',32).'.png';
$m=tipModeloBuscar($pdo,$nuevo);tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>$m['nombre'],'activo'=>'1'],$nuevo,(int)$m['version'],$imagen);
tiCheck(tipBuscar($pdo,$nuevoTelefono)['modelo_imagen']===$imagen,'No hereda la imagen de referencia del modelo');
$m=tipModeloBuscar($pdo,$nuevo);tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>$m['nombre'],'activo'=>'1'],$nuevo,(int)$m['version'],null,true);
tiCheck(tipBuscar($pdo,$nuevoTelefono)['modelo_imagen']===null,'No permite quitar la imagen');
tiError(fn()=>tipModeloGuardar($pdo,['marca_id'=>'999999','nombre'=>'Error','activo'=>'1']),'Permite marca inexistente');
tiError(fn()=>tipModeloGuardar($pdo,['marca_id'=>(string)$marca,'nombre'=>'Error','activo'=>'1'],0,0,'https://externo.invalid/foto.png'),'Acepta una ruta de imagen externa');
$antesModelos=count(tipModelos($pdo));tipPrepararCatalogo($pdo,true);
tiCheck(count(tipModelos($pdo))===$antesModelos,'Repreparar tras editar el catálogo reinserta semillas o modifica modelos');
$archivo=tempnam(sys_get_temp_dir(),'tip-imagen-');
try {
    file_put_contents($archivo,'<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    tiError(fn()=>tipValidarArchivoImagen($archivo),'Se permite SVG');
    $gd=imagecreatetruecolor(2,2);imagepng($gd,$archivo);imagedestroy($gd);
    tiCheck(tipValidarArchivoImagen($archivo)[0]==='image/png','No admite una imagen PNG real');
} finally {unlink($archivo);}
$sinEstado = tiEntrada(['mac'=>'','numero_serie'=>'ALTA-SIN-ESTADO']);
unset($sinEstado['estado']);
$sinEstadoId = tipGuardar($pdo, $sinEstado);
tiCheck(tipBuscar($pdo, $sinEstadoId)['estado'] === 'Almacén', 'Un teléfono IP sin estado no se crea en Almacén');
$vacioId = tipGuardar($pdo, array_replace($sinEstado, ['estado'=>' ', 'numero_serie'=>'ALTA-ESTADO-VACIO']));
tiCheck(tipBuscar($pdo, $vacioId)['estado'] === 'Almacén', 'Un teléfono IP con estado vacío no se crea en Almacén');
echo 'OK '.($mysql?'MariaDB':'SQLite').": migración, marcas/modelos ampliables, duplicados, desactivación, imágenes, edición/versiones, ubicaciones, histórico y auditoría.\n";
