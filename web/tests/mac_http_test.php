<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config.php';
function mhttpCheck($v,$msg){if(!$v)throw new RuntimeException($msg);}
$s=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");$s->execute([strtoupper($argv[1]??'')]);$uid=(int)$s->fetchColumn();if(!$uid)throw new RuntimeException('Indica una cuenta administradora existente.');
$sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$uid,'tip'=>'TEST-MAC','rol'=>'admin','inventario_csrf'=>bin2hex(random_bytes(32))];$csrf=$_SESSION['inventario_csrf'];session_write_close();
function mhttp($ruta,$sid,$post=null){$o=['header'=>'Cookie: PHPSESSID='.$sid."\r\n",'follow_location'=>0,'ignore_errors'=>true];if($post!==null){global $csrf;$post['_csrf']=$csrf;$o['method']='POST';$o['header'].="Content-Type: application/x-www-form-urlencoded\r\n";$o['content']=http_build_query($post);} $h=file_get_contents('http://127.0.0.1/'.$ruta,false,stream_context_create(['http'=>$o]));preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return[(int)$m[1],$h];}
try{
    $id=(int)$pdo->query('SELECT id FROM equipos ORDER BY id LIMIT 1')->fetchColumn();$rutas=['equipo_nuevo.php'];if($id)$rutas[]='equipo_editar.php?id='.$id;
    foreach($rutas as $ruta){
        [$c,$h]=mhttp($ruta,$sid);mhttpCheck($c===200&&substr_count($h,'assets/js/mac_ui.js')===1&&str_contains($h,'id="mac-ayuda"'),'Falta ayuda o script de MAC en '.$ruta);
        foreach(['aabbccddeeff'=>'AA:BB:CC:DD:EE:FF','aa-bb-cc-dd-ee-ff'=>'AA:BB:CC:DD:EE:FF','aabb.ccdd.eeff'=>'AA:BB:CC:DD:EE:FF','incorrecta'=>null] as $entrada=>$normal){
            // Tipo vacío garantiza que nunca se cree ni se actualice un equipo.
            [$c,$h]=mhttp($ruta,$sid,['estado'=>'Almacén','tipo'=>'','mac'=>$entrada]);
            mhttpCheck($c===200&&!str_contains($h,'Fatal error')&&!str_contains($h,'Warning:'),'Fallo de renderizado de validación');
            preg_match('/data-asset-errors="([^"]*)"/',$h,$m);$errores=json_decode(html_entity_decode($m[1]??'',ENT_QUOTES,'UTF-8'),true);
            mhttpCheck(str_contains(implode(' ',$errores??[]),'Tipo es obligatorio'),'Falta barrera de guardado de prueba');
            if($normal===null)mhttpCheck(isset($errores['mac']),'El servidor acepta MAC inválida');
            else {mhttpCheck(!isset($errores['mac']),'Formato válido rechazado');preg_match('/<input\b(?=[^>]*\bname="mac")[^>]*\bvalue="([^"]*)"[^>]*>/',$h,$m);mhttpCheck(($m[1]??null)===$normal,'POST no normalizado');}
        }
    }
    [$c,$h]=mhttp('admin_datos.php?tabla=ips_equipos',$sid);mhttpCheck($c===200&&str_contains($h,'data-campo="mac"'),'MAC no editable en la tabla de IP');
    [$c]=mhttp('tools/macs_normalizar.php',$sid);mhttpCheck($c===404,'Mantenimiento accesible por web');
}finally{session_id($sid);session_start();$_SESSION=[];session_destroy();}
echo "OK HTTP: alta y edición normalizan/rechazan MAC en servidor y muestran ayuda; sin guardar activos ni IP.\n";
