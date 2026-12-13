<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
require __DIR__.'/../config.php';
function uiCheck($ok,string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
$stmt=$pdo->prepare("SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=? AND rol='admin'");$stmt->execute([strtoupper((string)($argv[1]??''))]);$uid=(int)$stmt->fetchColumn();
if (!$uid) throw new RuntimeException('Indica una cuenta administradora existente.');
$sid=bin2hex(random_bytes(24));session_id($sid);session_start();$_SESSION=['usuario_id'=>$uid,'rol'=>'admin','tip'=>'PRUEBA-UI'];session_write_close();
function uiGet(string $ruta,string $sid): array { $ctx=stream_context_create(['http'=>['header'=>'Cookie: PHPSESSID='.$sid."\r\n",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);$html=file_get_contents('http://127.0.0.1/'.$ruta,false,$ctx);preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);return [(int)$m[1],$html]; }
try {
    foreach (['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims'] as $tipo=>$tabla) {
        $prefijo=['equipo'=>'equipo','telefono'=>'telefonos','sim'=>'sims'][$tipo];
        $id=(int)$pdo->query("SELECT id FROM $tabla ORDER BY id LIMIT 1")->fetchColumn();
        foreach (['nuevo'=>'create','editar'=>'edit','ver'=>'view'] as $accion=>$modo) {
            if ($accion!=='nuevo'&&!$id) continue;
            [$estado,$html]=uiGet($prefijo.'_'.$accion.'.php'.($accion==='nuevo'?'':'?id='.$id),$sid);
            uiCheck($estado===200,'No responde '.$prefijo.'_'.$accion);
            uiCheck(str_contains($html,'data-asset-kind="'.$tipo.'"')&&str_contains($html,'data-asset-mode="'.$modo.'"'),'Falta presentación común en '.$prefijo.'_'.$accion);
            uiCheck(substr_count($html,'assets/js/activos_ui.js')===1,'Script compartido duplicado o ausente');
            uiCheck(!str_contains($html,'Fatal error')&&!str_contains($html,'Warning:'),'Error de renderizado en '.$prefijo.'_'.$accion);
            if ($tipo==='sim'&&$accion!=='ver') {
                foreach (['pin','puk'] as $campo) if (preg_match('/<input\b(?=[^>]*\bname="'.$campo.'")[^>]*>/s',$html,$m)) uiCheck(str_contains($m[0],'type="password"'),'Secreto visible al cargar el formulario');
            }
        }
    }
    [$codigo]=uiGet('adjunto_descargar.php?id=0',$sid);uiCheck($codigo===400,'Descarga admite ID inválido');
    [$codigo]=uiGet('adjunto_descargar.php?id=2147483647',$sid);uiCheck($codigo===404,'Descarga inexistente no protegida');
} finally { session_id($sid);session_start();$_SESSION=[];session_destroy(); }
echo "OK HTTP: nueve pantallas, recursos comunes, PIN/PUK enmascarados y validación de descargas; sin guardar dispositivos\n";
