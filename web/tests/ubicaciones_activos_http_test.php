<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';
function uhcheck($v,$m){if(!$v)throw new RuntimeException($m);}
$s=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");$s->execute([strtoupper($argv[1]??'')]);$uid=(int)$s->fetchColumn();if(!$uid)throw new RuntimeException('Indica una cuenta administradora existente.');
function uhreq($sid,$ruta,$datos=null){$o=['header'=>'Cookie: PHPSESSID='.$sid."\r\n",'follow_location'=>0,'ignore_errors'=>true];if($datos!==null){$o['method']='POST';$o['header'].="Content-Type: application/json\r\n";$o['content']=json_encode($datos);} $h=file_get_contents('http://127.0.0.1/'.$ruta,false,stream_context_create(['http'=>$o]));preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return[(int)$m[1],$h];}
$sid=bin2hex(random_bytes(24));$token=bin2hex(random_bytes(32));session_id($sid);session_start();$_SESSION=['usuario_id'=>$uid,'tip'=>'TEST','rol'=>'admin','ua_csrf'=>$token];session_write_close();
try {
 [$c,$h]=uhreq($sid,'organizar_ubicaciones.php');uhcheck($c===200&&str_contains($h,'organizador-ubicaciones'),'Falla pantalla');
 [$c,$h]=uhreq($sid,'organizar_ubicaciones_api.php');$data=json_decode($h,true);uhcheck($c===200&&isset($data['fisicas'],$data['sap'],$data['activos'],$data['candidatas']),'Falla catálogo/listado');
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['accion'=>'guardar']);uhcheck($c===403,'CSRF omitido aceptado');
 if($data['activos']){$a=$data['activos'][0];[$c,$h]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'previsualizar','activos'=>[['tipo'=>$a['tipo'],'id'=>$a['id']]],'cambios'=>['fisica'=>'quitar','sap'=>'mantener']]);$p=json_decode($h,true);uhcheck($c===200&&isset($p['token'],$p['activos'][0]['antes']),'Falla vista previa');}
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'guardar','token'=>'incorrecto']);uhcheck($c===409,'Se guarda sin vista previa válida');
 if($data['candidatas']){$g=$data['candidatas'][0];[$c,$h]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'importar_previa','ubicaciones'=>[['clave'=>$g['clave'],'nombre'=>$g['nombre'],'destino'=>'','padre'=>'']],'asignar'=>false,'estructura'=>true]);$p=json_decode($h,true);uhcheck($c===200&&isset($p['token'],$p['plan']['filas'][0])&&$p['plan']['activos']===0&&$p['plan']['estructura']===true,'Falla propuesta de incorporación sin guardar');}
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'nodo','nombre'=>'NO GUARDAR','nivel'=>'departamento','padre'=>'']);uhcheck($c===409,'Se permite departamento sin ubicación');
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'importar_guardar','token'=>'incorrecto']);uhcheck($c===409,'Se incorpora sin vista previa válida');
 session_id($sid);session_start();$_SESSION['rol']='usuario';session_write_close();
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'nodo','nombre'=>'NO GUARDAR']);uhcheck($c===403,'Usuario puede modificar árbol');
 [$c,$h]=uhreq($sid,'organizar_ubicaciones_api.php');uhcheck($c===200&&json_decode($h,true)['candidatas']===[],'Consulta de usuario incorrecta');
 [$c]=uhreq($sid,'organizar_ubicaciones_api.php',['csrf'=>$token,'accion'=>'importar_previa','ubicaciones'=>[],'asignar'=>false]);uhcheck($c===403,'Usuario puede incorporar candidatas');
} finally {session_id($sid);session_start();$_SESSION=[];session_destroy();}
echo "OK HTTP: editor, árboles, listado, vista previa sin guardar, CSRF, tokens y permisos de consulta/edición.\n";
