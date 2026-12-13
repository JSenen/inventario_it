<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require __DIR__.'/../config.php';
$s=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");$s->execute([strtoupper($argv[1]??'')]);$uid=(int)$s->fetchColumn();if (!$uid) throw new RuntimeException('Indica una cuenta administradora existente.');
$sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$uid,'tip'=>'TEST-UI','rol'=>'admin','material_csrf'=>bin2hex(random_bytes(32))];$token=$_SESSION['material_csrf'];session_write_close();
function peticionMaterial(string $ruta,string $sid,?array $post=null): array {$opts=['header'=>'Cookie: PHPSESSID='.$sid."\r\n",'ignore_errors'=>true,'follow_location'=>0];if ($post!==null) {$opts['method']='POST';$opts['header'].="Content-Type: application/x-www-form-urlencoded\r\n";$opts['content']=http_build_query($post);} $html=file_get_contents('http://127.0.0.1/'.$ruta,false,stream_context_create(['http'=>$opts]));preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return [(int)$m[1],$html];}
function mhcheck($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
try {
    $id=(int)$pdo->query('SELECT id FROM materiales ORDER BY id LIMIT 1')->fetchColumn();
    $paginas=['materiales.php','material_nuevo.php'];if ($id) $paginas=array_merge($paginas,['material_editar.php?id='.$id,'material_ver.php?id='.$id,'material_movimiento.php?id='.$id]);
    foreach ($paginas as $ruta) {[$codigo,$html]=peticionMaterial($ruta,$sid);mhcheck($codigo===200 && !str_contains($html,'Fatal error') && !str_contains($html,'Warning:'),'Error al renderizar '.$ruta);mhcheck(str_contains($html,'data-asset-kind="material"'),'Falta interfaz común');}
    foreach (['material_nuevo.php','material_sacar1.php',...($id?['material_editar.php?id='.$id,'material_movimiento.php?id='.$id]:[])] as $ruta) {[$codigo]=peticionMaterial($ruta,$sid,[]);mhcheck($codigo===403,'POST sin CSRF admitido: '.$ruta);}
    // Validación del alta, con CSRF válido, sin posibilidad de insertar.
    [$codigo,$html]=peticionMaterial('material_nuevo.php',$sid,['csrf'=>$token,'referencia'=>'','descripcion'=>'','stock_actual'=>'-1','stock_minimo'=>'-2','unidad'=>'ud']);mhcheck($codigo===200&&str_contains($html,'Este campo es obligatorio.'),'Validación de alta incorrecta');
    $resultado='OK HTTP: '.count($paginas).' pantallas, CSRF y validación de alta; sin guardar activos ni existencias.'."\n";
} finally {session_id($sid);session_start();$_SESSION=[];session_destroy();}

echo $resultado;
