<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/telefonia_consulta.php';
require_once __DIR__ . '/../includes/ubicaciones_resumen.php';
function tcCheck(bool $ok, string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE telefonos(id INTEGER,numero_alfil TEXT,etiqueta TEXT,marca TEXT,modelo TEXT,numero_serie TEXT,imei TEXT,usuario_asignado TEXT,departamento TEXT,seccion TEXT,ubicacion TEXT,estado TEXT)');
$pdo->exec('CREATE TABLE sims(id INTEGER,numero_alfil TEXT,etiqueta TEXT,numero TEXT,numero_corto TEXT,iccid TEXT,operador TEXT,puk TEXT,estado TEXT)');
$pdo->exec('CREATE TABLE telefono_sim(id INTEGER,telefono_id INTEGER,sim_id INTEGER,fecha_asignacion TEXT,fecha_liberacion TEXT)');
$pdo->exec('CREATE TABLE ubicaciones_fisicas(id INTEGER,nombre TEXT,padre_id INTEGER,nivel TEXT)');
$pdo->exec('CREATE TABLE ubicaciones_tecnicas_sap(codigo TEXT,denominacion TEXT,codigo_superior TEXT)');
$pdo->exec('CREATE TABLE activos_ubicaciones(tipo TEXT,activo_id INTEGER,fisica_id INTEGER,sap_codigo TEXT,fisica_revisada INTEGER,sap_revisada INTEGER)');
$pdo->exec("INSERT INTO ubicaciones_fisicas VALUES(1,'Sede nueva',NULL,'ubicacion'),(2,'Soporte',1,'departamento'),(3,'Taller',2,'seccion'),(4,'Otra sede',NULL,'ubicacion')");
$pdo->exec("INSERT INTO ubicaciones_tecnicas_sap VALUES('Z','Zona',NULL),('T','Unidad SAP','Z')");
foreach (['telefonos','sims'] as $tabla) {
    $stmt = $pdo->prepare("INSERT INTO $tabla(id,etiqueta,estado) VALUES(?,?,?)");
    $estados = $tabla === 'telefonos'
        ? [1=>'Activo',2=>'Baja',3=>'Baja definitiva',4=>'Extraviado',5=>'Activo']
        : [1=>'Asignada',2=>'Baja',3=>'Baja definitiva',4=>'Disponible',5=>'Botiquín'];
    foreach ($estados as $id=>$estado) $stmt->execute([$id,'Activo '.$id,$estado]);
}
$pdo->exec("UPDATE telefonos SET departamento='DEPARTAMENTO ANTIGUO',ubicacion='UBICACIÓN ANTIGUA',seccion='SECCIÓN ANTIGUA'");
$pdo->exec("UPDATE sims SET numero='001234567',iccid='00001234',puk='1234',operador='Operador'");
$pdo->exec("INSERT INTO activos_ubicaciones VALUES('telefono',1,3,'T',1,1),('telefono',2,3,NULL,1,1),('telefono',3,3,'T',1,1),('telefono',4,NULL,NULL,1,0),('sim',1,4,NULL,1,0),('sim',2,3,'T',1,1),('sim',3,3,'T',1,1)");
$pdo->exec("INSERT INTO telefono_sim VALUES(1,1,1,'2026-01-01',NULL),(2,1,2,'2026-01-02',NULL),(3,2,4,'2026-01-03','2026-01-04')");
function tcFilas(PDO $pdo,string $tipo,array $req): array {
    $q = telefoniaConsulta($pdo,$tipo,$req);
    $stmt = $pdo->prepare("SELECT {$q['select']} {$q['from']} {$q['where']} ORDER BY {$q['alias']}.id");
    $stmt->execute($q['params']);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
foreach (['telefono','sim'] as $tipo) {
    tcCheck(array_column(tcFilas($pdo,$tipo,[]),'id') === [1,2,4,5], "$tipo: baja normal debe mantenerse y definitiva debe salir");
    tcCheck(array_column(tcFilas($pdo,$tipo,['historico'=>'1']),'id') === [3], "$tipo: el histórico debe contener solo bajas definitivas");
    tcCheck(array_column(tcFilas($pdo,$tipo,['estado'=>'Baja']),'id') === [2], "$tipo: baja pendiente no debe desaparecer");
    tcCheck(tcFilas($pdo,$tipo,['estado'=>'Baja definitiva']) === [], "$tipo: un filtro de estado no debe saltarse la separación");
    tcCheck(array_column(tcFilas($pdo,$tipo,['historico'=>'1','ubicacion'=>'fisica:1','sap'=>'Z']),'id') === [3], "$tipo: el histórico no respeta los filtros físicos/SAP");
    $r = uaResumen($pdo,$tipo,true);
    foreach ($r as $dimension) tcCheck($dimension['asignados']+$dimension['sin_asignacion']+$dimension['pendientes'] === 4, "$tipo: resumen incluye bajas definitivas o pierde registros");
}
tcCheck(array_column(tcFilas($pdo,'telefono',['ubicacion'=>'fisica:1']),'id') === [1,2], 'Ubicación física de móviles incorrecta');
tcCheck(array_column(tcFilas($pdo,'sim',['ubicacion'=>'fisica:1']),'id') === [2], 'La SIM heredó la ubicación del teléfono');
tcCheck(array_column(tcFilas($pdo,'telefono',['departamento_fisico'=>'fisica:2','sap'=>'T']),'id') === [1], 'Departamento/SAP se mezclan');
tcCheck(array_column(tcFilas($pdo,'sim',['sap'=>'pendiente']),'id') === [1,4,5], 'Pendientes SAP de SIM incorrectos');
tcCheck(array_column(tcFilas($pdo,'telefono',['ubicacion'=>'sin']),'id') === [4], 'Revisado sin asignación no distinguido');
tcCheck(array_column(tcFilas($pdo,'telefono',['search'=>['value'=>'Unidad SAP']]),'id') === [1], 'La búsqueda no encuentra SAP revisado');
tcCheck(array_column(tcFilas($pdo,'sim',['search'=>'Sede nueva']),'id') === [2], 'La búsqueda de exportación no encuentra la ubicación actual');
tcCheck(count(tcFilas($pdo,'telefono',[])) === 4, 'Las relaciones SIM duplican filas de teléfonos');
tcCheck(array_column(tcFilas($pdo,'telefono',['sim_asignada'=>'con']),'id') === [1], 'Filtro de SIM activa incorrecto');
// La baja definitiva debe actualizar inmediatamente listado y resumen sin tocar referencia.
$pdo->exec("UPDATE telefonos SET estado='Baja definitiva' WHERE id=2");
tcCheck(array_column(tcFilas($pdo,'telefono',[]),'id') === [1,4,5], 'No desaparece tras dar baja definitiva');
tcCheck(array_column(tcFilas($pdo,'telefono',['historico'=>'1']),'id') === [2,3], 'No aparece en histórico tras baja definitiva');
tcCheck(uaResumen($pdo,'telefono',true)['departamento']['asignados'] === 1, 'La estadística no se actualiza al archivar');
tcCheck($pdo->query('SELECT departamento FROM telefonos WHERE id=2')->fetchColumn() === 'DEPARTAMENTO ANTIGUO', 'Se modificó la referencia antigua');
$pdo->exec("UPDATE sims SET estado='Baja definitiva' WHERE id=2");
tcCheck(array_column(tcFilas($pdo,'sim',[]),'id') === [1,4,5], 'La SIM no desaparece tras baja definitiva');
tcCheck(array_column(tcFilas($pdo,'sim',['historico'=>'1']),'id') === [2,3], 'La SIM no aparece en histórico');
tcCheck(uaResumen($pdo,'sim',true)['sap']['asignados'] === 0, 'El resumen SAP de SIM sigue contando una baja definitiva');
foreach (['telefono','sim'] as $tipo) {
    foreach ([[],['historico'=>'1'],['ubicacion'=>'fisica:1']] as $req) {
        ob_start(); telefoniaExportar($pdo,$tipo,$req); $html = ob_get_clean();
        $doc = new DOMDocument(); @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($doc);
        $ids = [];
        foreach ($xpath->query('//tbody/tr/td[1]') as $celda) $ids[] = (int)$celda->textContent;
        tcCheck($ids === array_column(tcFilas($pdo,$tipo,$req),'id'), 'Exportación e inventario no coinciden');
        tcCheck(str_contains($html,'Ubicación técnica SAP actual'), 'Exportación omite SAP');
        if ($tipo==='telefono') tcCheck(str_contains($html,'Departamento anterior (referencia)'), 'Exportación no identifica la referencia antigua');
    }
}
echo "OK: móviles y SIM, baja/baja definitiva, históricos, filtros, búsqueda, resúmenes físicos/SAP, aislamiento de asignaciones y exportaciones.\n";
