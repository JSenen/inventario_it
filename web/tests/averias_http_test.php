<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Solo lecturas y solicitudes rechazadas. Las denegaciones pueden generar auditoría.
require __DIR__.'/../config.php';
$uid=(int)$pdo->query("SELECT id FROM usuarios WHERE rol='admin' ORDER BY id LIMIT 1")->fetchColumn();
if (!$uid) throw new RuntimeException('La comprobación requiere una cuenta administradora ya existente.');
$id=(int)$pdo->query('SELECT id FROM averias ORDER BY id LIMIT 1')->fetchColumn();
function ahCheck(bool $ok,string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function ahRequest(string $ruta,?string $sid=null,?array $post=null,?string $token=null): array {
    $headers=($sid?'Cookie: PHPSESSID='.$sid."\r\n":'').($post!==null?"Content-Type: application/x-www-form-urlencoded\r\n":'').($token?'X-Inventario-CSRF: '.$token."\r\n":'');
    $contexto=stream_context_create(['http'=>['method'=>$post===null?'GET':'POST','header'=>$headers,'content'=>$post!==null?http_build_query($post):'','ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
    $html=file_get_contents('http://127.0.0.1/'.$ruta,false,$contexto);
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m); return [(int)$m[1],(string)$html];
}
$sesiones=[]; $token=bin2hex(random_bytes(32));
$antes=$pdo->query('SELECT id,equipo_id,estado,fecha_cierre,solucion_aplicada FROM averias ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
try {
    foreach (['admin'=>[$uid,'admin'],'consulta'=>[$uid,'usuario'],'revocado'=>[2147483647,'admin']] as $tipo=>[$usuario,$rol]) {
        $sid=bin2hex(random_bytes(24)); session_id($sid); session_start();
        $_SESSION=['usuario_id'=>$usuario,'rol'=>$rol,'tip'=>'PRUEBA-AVERIAS','inventario_csrf'=>$token]; session_write_close(); $sesiones[$tipo]=$sid;
    }
    foreach (['averias_list.php','averia_nueva.php','averia_ver.php?id='.$id,'averia_cerrar.php?id='.$id,'averia_parte.php?id='.$id] as $ruta) {
        [$codigo]=ahRequest($ruta); ahCheck($codigo===302,'Se permite acceso anónimo a '.$ruta);
    }
    foreach (['averia_nueva.php','averia_cerrar.php?id='.$id] as $ruta) {
        [$codigo]=ahRequest($ruta,$sesiones['consulta']); ahCheck($codigo===403,'Consulta accede al formulario de modificación.');
    }
    foreach (['averia_nueva.php','averia_ver.php?id=0','averia_cerrar.php?id=0'] as $ruta) {
        [$codigo]=ahRequest($ruta,$sesiones['admin'],['id_averia'=>0]); ahCheck($codigo===403,'Se acepta POST sin CSRF.');
        [$codigo]=ahRequest($ruta,$sesiones['consulta'],['id_averia'=>0],$token); ahCheck($codigo===403,'Consulta modifica averías.');
        [$codigo]=ahRequest($ruta,$sesiones['revocado'],['id_averia'=>0],$token); ahCheck($codigo===403,'Permisos comprobados solo en sesión.');
    }
    foreach (['admin','consulta'] as $tipo) {
        [$codigo,$html]=ahRequest('averias_list.php?estado=TODAS&busqueda=ZZZ_PRUEBA_INEXISTENTE',$sesiones[$tipo]);
        ahCheck($codigo===200 && str_contains($html,'No hay averías que coincidan') && !str_contains($html,'Fatal error'),'El panel real no funciona.');
        if ($tipo==='consulta') ahCheck(!str_contains($html,'href="averia_nueva.php'),'Se ofrece apertura a consulta.');
    }
    foreach (['averia_ver.php?id=2147483647','averia_cerrar.php?id=2147483647'] as $ruta) {
        [$codigo]=ahRequest($ruta,$sesiones['admin'],['id_averia'=>2147483647],$token); ahCheck($codigo===404,'El formulario válido no valida la existencia de la avería.');
    }
    if ($id) {
        [$codigo,$html]=ahRequest('averia_ver.php?id='.$id,$sesiones['consulta']);
        ahCheck($codigo===200 && !str_contains($html,'name="actuacion"') && !str_contains($html,'href="averia_cerrar.php'),'La ficha no respeta la consulta.');
        [$codigo,$html]=ahRequest('averia_parte.php?id='.$id,$sesiones['consulta']);
        ahCheck($codigo===200 && str_contains($html,'Parte de avería GATI-'.$id),'El parte no conserva el número de avería.');
    }
    $despues=$pdo->query('SELECT id,equipo_id,estado,fecha_cierre,solucion_aplicada FROM averias ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    ahCheck($antes===$despues,'La prueba de lectura y rechazo ha alterado averías.');
} finally { foreach ($sesiones as $sid) { session_id($sid); session_start(); $_SESSION=[]; session_destroy(); } }
echo "OK HTTP averías: autenticación, permisos reales, consulta, CSRF, panel, ficha y parte; sin modificar averías.\n";
