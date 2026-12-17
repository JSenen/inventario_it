<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/ubicaciones_resumen.php';
require_once __DIR__ . '/../includes/equipos_export_consulta.php';
function comprobarResumen(bool $valor, string $mensaje): void {
    if (!$valor) throw new RuntimeException($mensaje);
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE ubicaciones_fisicas (id INTEGER, nombre TEXT, padre_id INTEGER, nivel TEXT)');
$pdo->exec("INSERT INTO ubicaciones_fisicas VALUES (1,'Sede A',NULL,'ubicacion'),(2,'Soporte',1,'departamento'),(3,'Taller',2,'seccion'),(4,'Sede B',NULL,'ubicacion'),(5,'Soporte',4,'departamento')");
$pdo->exec('CREATE TABLE ubicaciones_tecnicas_sap (codigo TEXT, denominacion TEXT, codigo_superior TEXT)');
$pdo->exec("INSERT INTO ubicaciones_tecnicas_sap VALUES ('Z','Zona',NULL),('T','Unidad SAP','Z')");
$pdo->exec('CREATE TABLE activos_ubicaciones (tipo TEXT, activo_id INTEGER, fisica_id INTEGER, sap_codigo TEXT, fisica_revisada INTEGER, sap_revisada INTEGER)');
$pdo->exec("CREATE TABLE equipos (id INTEGER, estado TEXT, ubicacion TEXT, departamento TEXT, seccion_id INTEGER, etiqueta TEXT, tipo TEXT, marca TEXT, modelo TEXT, numero_serie TEXT, hostname TEXT, usuario_asignado TEXT, fecha_compra TEXT, fecha_baja TEXT, proveedor TEXT, coste TEXT, notas TEXT, licencias TEXT, numero_alfil TEXT)");
$pdo->exec("INSERT INTO equipos(id,estado,ubicacion,departamento) VALUES (1,'Activo','ANTIGUA','ANTIGUO'),(2,'Activo','ANTIGUA','ANTIGUO'),(3,'Activo','ANTIGUA','ANTIGUO'),(4,'Activo','ANTIGUA','ANTIGUO'),(5,'Baja definitiva','ANTIGUA','ANTIGUO'),(6,'Activo','ANTIGUA','ANTIGUO')");
$pdo->exec("INSERT INTO activos_ubicaciones VALUES ('equipo',1,3,'T',1,1),('equipo',2,5,NULL,1,0),('equipo',3,NULL,NULL,1,1),('equipo',5,3,'T',1,1),('equipo',6,1,NULL,1,0),('telefono',4,3,'T',1,1)");
$pdo->exec('CREATE TABLE telefonos (id INTEGER, estado TEXT)');
$pdo->exec("INSERT INTO telefonos VALUES (4,'Activo')");
$pdo->exec('CREATE TABLE secciones (id INTEGER,nombre TEXT)');
$pdo->exec('CREATE TABLE ips_equipos (equipo_id INTEGER, es_principal INTEGER, ip TEXT, mac TEXT)');
$r = uaResumen($pdo, 'equipo', true);
comprobarResumen($r['ubicacion']['asignados'] === 3 && $r['ubicacion']['top'][0]['total'] === 2, 'Se perdió la agrupación de descendientes o se incluyeron bajas');
comprobarResumen(count($r['departamento']['top']) === 2, 'Se mezclaron departamentos homónimos');
comprobarResumen($r['departamento']['sin_asignacion'] === 2, 'No cuenta la asignación solo a sede');
comprobarResumen($r['seccion']['asignados'] === 1, 'Se inventaron secciones');
comprobarResumen($r['sap']['asignados'] === 1 && $r['sap']['pendientes'] === 3 && $r['sap']['sin_asignacion'] === 1, 'SAP se mezcló con física');
foreach ($r as $dimension) comprobarResumen($dimension['asignados'] + $dimension['pendientes'] + $dimension['sin_asignacion'] === 5, 'Hay activos fuera del recuento');
comprobarResumen($r['ubicacion']['pendientes'] === 1, 'Se heredó ubicación de otro tipo de activo');
comprobarResumen(uaResumen($pdo, 'telefono')['sap']['asignados'] === 1, 'No se cuentan los teléfonos');
$orden = uaOrdenFisicoConsulta($pdo, uaContextoConsulta($pdo));
$idsOrdenados = $pdo->query("SELECT e.id FROM equipos e LEFT JOIN activos_ubicaciones ua ON ua.tipo='equipo' AND ua.activo_id=e.id WHERE e.estado <> 'Baja definitiva' ORDER BY $orden, e.id")->fetchAll(PDO::FETCH_COLUMN);
comprobarResumen($idsOrdenados === [4,6,1,2,3], 'La ubicación se ordena por el dato antiguo o por ID en vez de por ruta');
$casos = [
    [['ubicacion' => 'fisica:1'], [1,6]],
    [['departamento_fisico' => 'fisica:2'], [1]],
    [['seccion_id' => 'fisica:3'], [1]],
    [['sap' => 'Z'], [1]],
    [['sap' => 'pendiente'], [2,4,6]],
    [['ubicacion' => 'sin'], [3]],
    [['ubicacion' => 'pendiente'], [4]],
    [['ubicacion' => 'fisica:4', 'sap' => 'T'], []],
    [['search' => ['value' => 'Sede A']], [1,6]],
    [['search' => ['value' => 'Unidad SAP']], [1]],
    [['historico' => '1', 'sap' => 'T'], [5]],
];
foreach ($casos as [$req, $esperados]) {
    [$stmt,$ctx] = equiposExportConsulta($pdo, $req);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    comprobarResumen(array_column($filas,'id') === $esperados, 'Exportación/filtro incorrecto: ' . json_encode($req));
}
$ctx = uaContextoConsulta($pdo);
comprobarResumen(uaTextoConsulta($ctx, ['fisica_revisada'=>0, 'fisica_id'=>3])['fisica'] === 'Pendiente de revisión', 'Se presenta un dato no revisado como actual');
comprobarResumen(uaTextoConsulta($ctx, ['sap_revisada'=>1, 'sap_codigo'=>null])['sap'] === 'Sin asignación (revisada)', 'Se confunde sin asignación con pendiente');
// El límite del ranking no debe limitar el recuento global.
$cat = ['fisicas'=>[], 'sap'=>[]]; $asignaciones = [];
for ($i=1; $i<=8; $i++) {
    $cat['fisicas'][] = ['id'=>$i,'nombre'=>'Sede '.$i,'nivel'=>'ubicacion','padre_id'=>null];
    $asignaciones[] = ['fisica_id'=>$i,'fisica_revisada'=>1,'total'=>1];
}
$top = uaCalcularResumen($cat,$asignaciones)['ubicacion'];
comprobarResumen(count($top['top']) === 5 && $top['asignados'] === 8, 'El top 5 oculta activos en los totales');
ob_start(); uaMostrarResumen($r, 'Equipos'); $html = ob_get_clean();
comprobarResumen(!str_contains($html, 'ANTIGUO') && str_contains($html, 'Pendientes de revisión'), 'La presentación vuelve a usar datos antiguos');
echo "OK: jerarquías físicas/SAP, homónimos, pendientes, sin asignación, bajas, aislamiento por tipo, top 5, búsqueda y filtros de exportación.\n";
