<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../config.php';require __DIR__.'/../includes/logs_consulta.php';
$stmt=$pdo->prepare('SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=?');$stmt->execute([strtoupper((string)($argv[1]??''))]);$id=(int)$stmt->fetchColumn();
if (!$id||!puedeDirectorioTip($pdo,$id)) throw new RuntimeException('Indica una cuenta ya autorizada como superusuario.');
function logsHttp(string $ruta,?string $sesion=null,?array $post=null): array {
    $cabeceras=$sesion?'Cookie: PHPSESSID='.$sesion."\r\n":'';
    if ($post!==null) $cabeceras.="Content-Type: application/x-www-form-urlencoded\r\n";
    $contexto=stream_context_create(['http'=>['method'=>$post===null?'GET':'POST','header'=>$cabeceras,'content'=>$post===null?'':http_build_query($post),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
    $cuerpo=file_get_contents('http://127.0.0.1/'.$ruta,false,$contexto);preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return [(int)$m[1],$cuerpo,$http_response_header];
}
function logsHttpCheck(bool $v,string $mensaje): void { if (!$v) throw new RuntimeException($mensaje); }
$sesiones=[];$politicaAntes=null;
try {
    foreach (['sin_permiso'=>2147483647,'superusuario'=>$id] as $tipo=>$uid) { $sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$uid,'rol'=>'admin','tip'=>'PRUEBA-LOGS'];session_write_close();$sesiones[$tipo]=$sid; }
    [$codigo]=logsHttp('actividad_logs.php');logsHttpCheck($codigo===302,'Logs anónimos no protegidos');
    foreach (['actividad_logs.php','auditoria_seguridad.php','logs_mantenimiento.php'] as $ruta) { [$codigo]=logsHttp($ruta,$sesiones['sin_permiso']);logsHttpCheck($codigo===403,'Ruta sin permiso admitida: '.$ruta); }
    [$codigo,$html,$cabeceras]=logsHttp('actividad_logs.php',$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($html,'actividad operativa'),'Actividad no accesible');
    logsHttpCheck(!preg_match('/<code>LOGIN_(?:OK|FALLIDO)<\/code>/',$html),'Accesos de seguridad mezclados en actividad');
    logsHttpCheck((bool)array_filter($cabeceras,fn($h)=>stripos($h,'Cache-Control:')===0&&str_contains($h,'no-store')),'Logs almacenables en caché');
    [$codigo,$html]=logsHttp('auditoria_seguridad.php',$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($html,'Auditoría de seguridad'),'Vista privada inaccesible');
    [$codigo,$html]=logsHttp('actividad_logs.php?desde=2026-99-99',$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($html,'Introduce fechas válidas'),'Fechas inválidas no controladas');
    [$codigo,$html]=logsHttp('actividad_logs.php?archivo=1',$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($html,'Archivo histórico'),'Archivo inaccesible');
    [$codigo,$csv]=logsHttp('actividad_logs.php?csv=1&q=PRUEBA_SIN_RESULTADOS_'.bin2hex(random_bytes(8)),$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($csv,'solicitud_id'),'CSV no disponible');
    [$codigo,$html]=logsHttp('logs_mantenimiento.php',$sesiones['superusuario']);logsHttpCheck($codigo===200&&str_contains($html,'No se eliminan registros definitivamente'),'Mantenimiento inaccesible');
    $politicaAntes=politicaLogs($pdo);
    [$codigo]=logsHttp('logs_mantenimiento.php',$sesiones['superusuario'],['accion'=>'archivar']);logsHttpCheck($codigo===403,'Archivado sin CSRF admitido');
    preg_match('/name="csrf" value="([a-f0-9]+)"/',$html,$m);
    [$codigo,$html]=logsHttp('logs_mantenimiento.php',$sesiones['superusuario'],['accion'=>'politica','csrf'=>$m[1],'dias_operacion'=>30,'dias_seguridad'=>60,'clave_actual'=>'']);
    logsHttpCheck($codigo===200&&str_contains($html,'Confirma con tu contraseña actual'),'Política no requiere reautenticación');
    logsHttpCheck(politicaLogs($pdo)===$politicaAntes,'La prueba cambió la política real');
    [$codigo]=logsHttp('tools/logs_mantenimiento.php?archivar=1');logsHttpCheck($codigo===404,'Mantenimiento CLI expuesto por HTTP');
} finally { foreach ($sesiones as $sid) { session_id($sid);session_start();$_SESSION=[];session_destroy(); } }
echo "OK HTTP: accesos, vistas separadas, caché, filtros, CSV, archivo y mantenimiento protegido; sin cambiar política ni archivar datos reales\n";
