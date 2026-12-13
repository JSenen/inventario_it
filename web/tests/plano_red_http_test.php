<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config.php';
require __DIR__.'/../includes/plano_red.php';
$stmt=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");
$stmt->execute([strtoupper((string)($argv[1]??''))]);$admin=(int)$stmt->fetchColumn();
if (!$admin) throw new RuntimeException('Indica la TIP de una cuenta administradora existente.');
function redHttp(string $ruta, ?string $cookie=null, ?array $datos=null, ?string $csrf=null): array {
    $cabeceras=$cookie ? 'Cookie: PHPSESSID='.$cookie."\r\n" : '';
    if ($datos!==null) $cabeceras.="Content-Type: application/json\r\n";
    if ($csrf!==null) $cabeceras.='X-CSRF-Token: '.$csrf."\r\n";
    $contexto=stream_context_create(['http'=>['method'=>$datos===null?'GET':'POST','header'=>$cabeceras,'content'=>$datos===null?'':json_encode($datos),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $cuerpo=file_get_contents('http://127.0.0.1/'.$ruta,false,$contexto);
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$codigo);
    return [(int)$codigo[1],$cuerpo];
}
function redHttpCheck(bool $condicion,string $mensaje): void { if (!$condicion) throw new RuntimeException($mensaje); }
$sesiones=[];
try {
    foreach (['consulta'=>2147483647,'edicion'=>$admin] as $tipo=>$id) {
        $sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$id,'rol'=>$tipo==='edicion'?'admin':'usuario','tip'=>'PRUEBA-PLANO'];session_write_close();$sesiones[$tipo]=$sid;
    }
    [$codigo]=redHttp('plano_red_api.php?tipo=intranet');redHttpCheck($codigo===401,'API sin autenticación permitida');
    [$codigo,$html]=redHttp('plano_red.php?tipo=intranet',$sesiones['consulta']);
    redHttpCheck($codigo===200 && str_contains($html,'Modo consulta') && !str_contains($html,'id="plano-guardar"'),'Consulta tiene controles de edición');
    [$codigo,$html]=redHttp('plano_red.php?tipo=internet',$sesiones['edicion']);
    redHttpCheck($codigo===200 && str_contains($html,'id="plano-guardar"'),'Administrador sin editor');
    preg_match('~<script id="plano-datos" type="application/json">(.*?)</script>~s',$html,$boot);
    $datos=json_decode($boot[1],true,32,JSON_THROW_ON_ERROR);$csrf=$datos['csrf'];
    redHttpCheck($datos['plano']['tipo']==='internet','Se mezcló el plano seleccionado');
    foreach (['intranet','internet'] as $tipo) {
        [$codigo,$cuerpo]=redHttp('plano_red_api.php?tipo='.$tipo,$sesiones['consulta']);$respuesta=json_decode($cuerpo,true,32,JSON_THROW_ON_ERROR);
        redHttpCheck($codigo===200 && $respuesta['plano']['tipo']===$tipo,'No puede leerse cada plano por separado');
    }
    $vacio=['tipo'=>'internet','version'=>4294967296,'documento'=>['nodos'=>[],'enlaces'=>[]]];
    [$codigo]=redHttp('plano_red_api.php',$sesiones['consulta'],$vacio);redHttpCheck($codigo===403,'Consulta pudo guardar');
    [$codigo]=redHttp('plano_red_api.php',$sesiones['edicion'],$vacio);redHttpCheck($codigo===403,'Guardado sin CSRF admitido');
    // La versión excede el máximo de la columna: siempre produce conflicto, sin escribir.
    [$codigo]=redHttp('plano_red_api.php',$sesiones['edicion'],$vacio,$csrf);redHttpCheck($codigo===409,'Faltó protección de versión concurrente');
    $mal=$vacio;$mal['documento']=['nodos'=>[],'enlaces'=>[['id'=>'eMal','origen'=>'nFuera','destino'=>'nOtro','medio'=>'cobre']]];
    [$codigo]=redHttp('plano_red_api.php',$sesiones['edicion'],$mal,$csrf);redHttpCheck($codigo===422,'Conexión fuera del plano admitida');
    [$codigo]=redHttp('plano_red_api.php?tipo=desconocido',$sesiones['consulta']);redHttpCheck($codigo===422,'Plano desconocido admitido');
    [$codigo]=redHttp('plano_red_api.php?accion=equipos&q=',$sesiones['consulta']);redHttpCheck($codigo===403,'Consulta accedió a búsqueda de edición');
    [$codigo,$cuerpo]=redHttp('plano_red_api.php?accion=equipos&q=ETIQUETA-INEXISTENTE-PRUEBA-PLANO',$sesiones['edicion']);
    redHttpCheck($codigo===200 && json_decode($cuerpo,true)['equipos']===[],'Búsqueda del inventario no responde');
    [$codigo,$html]=redHttp('plano_red_referencia.php',$sesiones['consulta']);redHttpCheck($codigo===200 && str_contains($html,'Volver al editor de red'),'Referencia anterior inaccesible');
} finally { foreach ($sesiones as $sid) { session_id($sid);session_start();$_SESSION=[];session_destroy(); } }
echo "OK HTTP: planos separados, consulta/edición, autenticación, CSRF, conflictos, inventario y referencia; sin guardar datos de prueba\n";
