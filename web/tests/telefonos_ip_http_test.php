<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
function tihCheck(bool $ok,string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function tihRequest(string $ruta, ?string $sid=null, ?array $post=null): array
{
    $headers = $sid ? 'Cookie: PHPSESSID=' . $sid . "\r\n" : '';
    $opts = ['header'=>$headers,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15];
    if ($post !== null) {
        $opts['method']='POST';
        $opts['header'].="Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['content']=http_build_query($post);
    }
    $body=file_get_contents('http://127.0.0.1/'.$ruta,false,stream_context_create(['http'=>$opts]));
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);
    return [(int)$m[1],$body];
}
function tihMultipart(string $ruta,string $sid,array $post,string $contenido,string $mime): array
{
    $boundary='tip'.bin2hex(random_bytes(16));$body='';
    foreach ($post as $nombre=>$valor) $body.="--$boundary\r\nContent-Disposition: form-data; name=\"$nombre\"\r\n\r\n$valor\r\n";
    $body.="--$boundary\r\nContent-Disposition: form-data; name=\"imagen\"; filename=\"modelo.png\"\r\nContent-Type: $mime\r\n\r\n$contenido\r\n--$boundary--\r\n";
    $opts=['method'=>'POST','header'=>'Cookie: PHPSESSID='.$sid."\r\nContent-Type: multipart/form-data; boundary=$boundary\r\n",'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15];
    $html=file_get_contents('http://127.0.0.1/'.$ruta,false,stream_context_create(['http'=>$opts]));
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return [(int)$m[1],$html];
}
$uid=(int)$pdo->query("SELECT id FROM usuarios WHERE rol='admin' ORDER BY id LIMIT 1")->fetchColumn();
if (!$uid) throw new RuntimeException('Hace falta una cuenta administradora existente para las comprobaciones HTTP.');
$antes=(int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip')->fetchColumn();
$antesModelos=(int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip_modelos')->fetchColumn();
$antesMarcas=(int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip_marcas')->fetchColumn();
$sesiones=[];$token=bin2hex(random_bytes(32));
try {
    foreach (['admin'=>[$uid,'admin'],'consulta'=>[2147483647,'usuario'],'revocado'=>[2147483647,'admin']] as $tipo=>[$id,$rol]) {
        $sid=bin2hex(random_bytes(24));session_id($sid);session_start();
        $_SESSION=['usuario_id'=>$id,'tip'=>'TEST-IP-HTTP','rol'=>$rol,'inventario_csrf'=>$token];
        session_write_close();$sesiones[$tipo]=$sid;
    }
    [$codigo]=tihRequest('telefonos_ip.php');tihCheck($codigo===302,'Se permite consultar sin autenticación');
    foreach (['telefonos_ip.php','telefonos_ip.php?historico=1','telefono_ip_nuevo.php','telefonos_ip_catalogo.php','telefonos_ip_catalogo.php?accion=modelo_nuevo','telefonos_ip_catalogo.php?accion=marca_nueva'] as $ruta) {
        [$codigo,$html]=tihRequest($ruta,$sesiones['admin']);
        tihCheck($codigo===200 && !str_contains($html,'Fatal error') && !str_contains($html,'Warning:') && !str_contains($html,'<b>Warning</b>'),'Fallo de renderizado: '.$ruta);
        tihCheck(str_contains($html,'href="telefonos_ip.php"'),'Falta acceso en el menú de '.$ruta.' ('.strlen($html).' bytes)');
    }
    [$codigo,$html]=tihRequest('telefono_ip_nuevo.php',$sesiones['admin']);
    tihCheck(str_contains($html,'name="_csrf"') && str_contains($html,'name="mac"') && str_contains($html,'name="extension"'),'Faltan campos o CSRF');
    [$codigo]=tihRequest('telefonos_ip_catalogo.php?accion=modelo_nuevo',$sesiones['admin'],[]);tihCheck($codigo===403,'Catálogo acepta POST sin CSRF');
    [$codigo]=tihRequest('telefono_ip_nuevo.php',$sesiones['admin'],[]);tihCheck($codigo===403,'Se acepta POST sin CSRF');
    [$codigo,$html]=tihRequest('telefono_ip_nuevo.php',$sesiones['admin'],['_csrf'=>$token,'version'=>'0','modelo_id'=>'invalido']);
    tihCheck($codigo===200 && str_contains($html,'Selecciona un modelo del catálogo.'),'No valida el modelo antes de guardar');
    [$codigo,$csv]=tihRequest('telefonos_ip_export.php?modelo=8861&fisica_id=sin',$sesiones['consulta']);
    tihCheck($codigo===200 && str_starts_with($csv,"\xEF\xBB\xBF") && str_contains($csv,'Extensión') && !str_contains($csv,'<!DOCTYPE'),'Exportación incorrecta');
    $modelo=$pdo->query('SELECT marca_id,nombre FROM telefonos_ip_modelos ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $post=['_csrf'=>$token,'version'=>'0','nombre'=>$modelo['nombre'],'marca_id'=>(string)$modelo['marca_id'],'activo'=>'1'];
    $archivosAntes=glob(__DIR__.'/../uploads/telefonos_ip/modelos/*')?:[];
    [$codigo,$html]=tihMultipart('telefonos_ip_catalogo.php?accion=modelo_nuevo',$sesiones['admin'],$post,'<svg xmlns="http://www.w3.org/2000/svg"></svg>','image/svg+xml');
    tihCheck($codigo===200 && str_contains($html,'Usa una imagen JPEG'),'La subida admite SVG');
    $imagen=imagecreatetruecolor(2,2);ob_start();imagepng($imagen);$png=ob_get_clean();imagedestroy($imagen);
    [$codigo,$html]=tihMultipart('telefonos_ip_catalogo.php?accion=modelo_nuevo',$sesiones['admin'],$post,$png,'image/png');
    tihCheck($codigo===200 && str_contains($html,'Ya existe ese modelo'),'No procesa/guarda una imagen PNG antes de rechazar el modelo duplicado');
    tihCheck((glob(__DIR__.'/../uploads/telefonos_ip/modelos/*')?:[])===$archivosAntes,'La subida deja una imagen huérfana al fallar el guardado');
    foreach (['consulta','revocado'] as $tipo) {
        [$codigo]=tihRequest('telefonos_ip_catalogo.php',$sesiones[$tipo]);tihCheck($codigo===403,'Permite gestionar el catálogo sin rol real');
        [$codigo,$html]=tihRequest('telefonos_ip.php',$sesiones[$tipo]);tihCheck($codigo===200,'Se bloquea la consulta autenticada');
        if ($tipo==='consulta') tihCheck(!str_contains($html,'href="telefono_ip_nuevo.php"'),'Se ofrece alta a un usuario de consulta');
        [$codigo]=tihRequest('telefono_ip_nuevo.php',$sesiones[$tipo]);tihCheck($codigo===403,'La edición se autoriza solo por la sesión');
        [$codigo]=tihRequest('telefono_ip_nuevo.php',$sesiones[$tipo],['_csrf'=>$token,'version'=>'0','modelo_id'=>'1']);tihCheck($codigo===403,'Un usuario sin permiso puede crear teléfonos');
    }
    [$codigo]=tihRequest('telefono_ip_ver.php?id=0',$sesiones['admin']);tihCheck($codigo===404,'Ficha inexistente no devuelve 404');
    [$codigo]=tihRequest('telefono_ip_editar.php?id=0',$sesiones['admin']);tihCheck($codigo===404,'Edición inexistente no devuelve 404');
    tihCheck((int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip_modelos')->fetchColumn()===$antesModelos && (int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip_marcas')->fetchColumn()===$antesMarcas,'Las pruebas alteraron el catálogo');
    tihCheck((int)$pdo->query('SELECT COUNT(*) FROM telefonos_ip')->fetchColumn()===$antes,'Las pruebas HTTP modificaron el inventario');
} finally {
    foreach ($sesiones as $sid) {session_id($sid);session_start();$_SESSION=[];session_destroy();}
}
echo "OK HTTP: menú, listado, histórico, alta, CSV, CSRF, permisos reales y fichas inexistentes; sin guardar terminales.\n";
