<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';
$s=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");$s->execute([strtoupper($argv[1]??'')]);$uid=(int)$s->fetchColumn();if(!$uid)throw new RuntimeException('Indica una TIP de administrador existente.');
function sgCheck($v,$msg){if(!$v)throw new RuntimeException($msg);}
function sgRequest($ruta,$sid=null,$post=null,$token=null){
    $headers=($sid?'Cookie: PHPSESSID='.$sid."\r\n":'').($post!==null?"Content-Type: application/x-www-form-urlencoded\r\n":'').($token?'X-Inventario-CSRF: '.$token."\r\n":'');
    $ctx=stream_context_create(['http'=>['method'=>$post===null?'GET':'POST','header'=>$headers,'content'=>$post??'','ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
    $body=file_get_contents('http://127.0.0.1/'.$ruta,false,$ctx);preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return [(int)$m[1],$body];
}
$sesiones=[];$token=bin2hex(random_bytes(32));
try{
    foreach(['admin'=>$uid,'sin_permiso'=>2147483647] as $tipo=>$id){$sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$id,'rol'=>'admin','tip'=>'PRUEBA-LOCAL','inventario_csrf'=>$token];session_write_close();$sesiones[$tipo]=$sid;}
    foreach(['tipo_borrar.php?id=1','servicio_borrar.php?id=1','equipo_borrar.php?id=1'] as $ruta){[$code]=sgRequest($ruta);sgCheck($code===302,'Acción sin autenticación: '.$ruta);}
    $antes=[];foreach(['equipos','sims','tipos_equipo','tipos_servicio','ubicaciones','pc_monitores','ips_equipos'] as $tabla)$antes[$tabla]=(int)$pdo->query("SELECT COUNT(*) FROM `$tabla`")->fetchColumn();
    foreach(['equipo_borrar.php?id=1','tipo_borrar.php?id=1','servicio_borrar.php?id=1','ubicacion_borrar.php?id=1','sim_liberar.php?sim_id=1','monitor_desvincular.php?id=1&pc=2'] as $ruta){
        [$code,$body]=sgRequest($ruta,$sesiones['admin']);sgCheck($code===200&&str_contains($body,'Confirmar operación')&&str_contains($body,'name="_csrf"'),'GET modifica o no ofrece confirmación: '.$ruta);
        [$code]=sgRequest($ruta,$sesiones['sin_permiso']);sgCheck($code===403,'Permiso basado solo en sesión: '.$ruta);
        [$code]=sgRequest($ruta,$sesiones['admin'],'id=0');sgCheck($code===403,'POST sin CSRF admitido: '.$ruta);
    }
    foreach(['ip_reservar.php','ip_liberar.php','ip_cambiar_estado.php','ficheros.php','tipo_nuevo.php','equipo_editar.php?id=1','guardar_firma.php'] as $ruta){
        [$code]=sgRequest($ruta,$sesiones['admin'],'id=0');sgCheck($code===403,'POST antiguo sin CSRF: '.$ruta);
        [$code]=sgRequest($ruta,$sesiones['sin_permiso'],'id=0',$token);sgCheck($code===403,'Administrador revocado admitido: '.$ruta);
    }
    [$code]=sgRequest('ip_reservar.php',$sesiones['admin'],'red_id=0&ip=invalida',$token);sgCheck($code===409,'Formulario válido bloqueado antes de validar datos');
    foreach(['buscar.php?q=ZZZPRUEBAINEXISTENTE','calidad_datos.php','diagnostico.php','organizar_ubicaciones.php'] as $ruta){[$code,$body]=sgRequest($ruta,$sesiones['admin']);sgCheck($code===200&&!str_contains($body,'Fatal error'),'Pantalla nueva no disponible: '.$ruta);}
    foreach(['calidad_datos.php','diagnostico.php'] as $ruta){[$code]=sgRequest($ruta,$sesiones['sin_permiso']);sgCheck($code===403,'Herramienta administrativa accesible sin permiso');}
    foreach($antes as $tabla=>$total)sgCheck((int)$pdo->query("SELECT COUNT(*) FROM `$tabla`")->fetchColumn()===$total,'La prueba de lectura alteró '.$tabla);
}finally{foreach($sesiones as $sid){session_id($sid);session_start();$_SESSION=[];session_destroy();}}

echo "OK HTTP: GET sin mutaciones, POST con CSRF, permisos reales, nuevas pantallas y recuentos intactos.\n";
