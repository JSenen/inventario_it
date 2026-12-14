<?php
require __DIR__.'/auth.php';require __DIR__.'/config.php';require __DIR__.'/includes/ubicaciones_activos.php';require __DIR__.'/includes/ubicaciones_importacion.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
function uaJson($v,int $code=200): never {http_response_code($code);echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
try {
    if ($_SERVER['REQUEST_METHOD']==='GET') uaJson(uaCatalogos($pdo)+['activos'=>uaLista($pdo),'candidatas'=>(($_SESSION['rol']??'')==='admin'?uaCandidatas($pdo):[])]);
    if ($_SERVER['REQUEST_METHOD']!=='POST') uaJson(['error'=>'Método no permitido.'],405);
    if (($_SESSION['rol']??'')!=='admin') uaJson(['error'=>'Solo los administradores pueden reorganizar activos.'],403);
    $datos=json_decode(file_get_contents('php://input',false,null,0,2000000),true,64,JSON_THROW_ON_ERROR);
    if (!is_string($datos['csrf']??null)||!hash_equals($_SESSION['ua_csrf']??'', $datos['csrf'])||empty($_SESSION['ua_csrf'])) uaJson(['error'=>'Formulario caducado. Recarga la página.'],403);
    $accion=$datos['accion']??'';
    if ($accion==='importar_previa') {
        if(!is_array($datos['ubicaciones']??null)||!is_bool($datos['asignar']??null))throw new InvalidArgumentException('Propuesta de incorporación no válida.');
        $plan=uaPlanImportacion($pdo,$datos['ubicaciones'],$datos['asignar'],($datos['estructura']??false)===true);$token=bin2hex(random_bytes(24));
        $_SESSION['ua_importacion']=['token'=>$token,'caduca'=>time()+600,'plan'=>$plan];uaJson(['token'=>$token,'plan'=>$plan]);
    }
    if ($accion==='importar_guardar') {
        $previa=$_SESSION['ua_importacion']??null;if(!$previa||$previa['caduca']<time()||!is_string($datos['token']??null)||!hash_equals($previa['token'],$datos['token']))throw new InvalidArgumentException('La vista previa de incorporación ha caducado. Revísala de nuevo.');
        $r=uaAplicarImportacion($pdo,$previa['plan']);unset($_SESSION['ua_importacion']);uaJson($r);
    }
    if ($accion==='nodo') {
        $id=uaGuardarNodo($pdo,(int)($datos['id']??0),(string)($datos['nombre']??''),empty($datos['padre'])?null:(int)$datos['padre'],isset($datos['version'])?(int)$datos['version']:null,is_string($datos['nivel']??null)?$datos['nivel']:'ubicacion');uaJson(['id'=>$id]);
    }
    if ($accion==='previsualizar') {
        $items=$datos['activos']??[];if (!is_array($items)||!$items||count($items)>500)throw new InvalidArgumentException('Selecciona de 1 a 500 activos.');
        $cambios=$datos['cambios']??[];if (!is_array($cambios))throw new InvalidArgumentException('Destinos no válidos.');$destinos=uaDestino($pdo,$cambios);$activos=[];$vistos=[];
        foreach($items as $i){$tipo=(string)($i['tipo']??'');$id=(int)($i['id']??0);$k=$tipo.':'.$id;if(isset($vistos[$k]))continue;$vistos[$k]=true;$antes=uaEstado($pdo,$tipo,$id);$activos[]=['tipo'=>$tipo,'id'=>$id,'huella'=>$antes['huella'],'antes'=>$antes];}
        $catalogos=uaCatalogos($pdo);$catalogoHuella=hash('sha256',json_encode($catalogos,JSON_THROW_ON_ERROR));
        $token=bin2hex(random_bytes(24));$_SESSION['ua_lote']=['token'=>$token,'catalogo'=>$catalogoHuella,'caduca'=>time()+600,'activos'=>$activos,'cambios'=>$cambios];
        uaJson(['token'=>$token,'activos'=>$activos,'destinos'=>$destinos,'catalogos'=>$catalogos]);
    }
    if ($accion==='guardar') {
        $lote=$_SESSION['ua_lote']??null;if (!$lote||$lote['caduca']<time()||!is_string($datos['token']??null)||!hash_equals($lote['token'],$datos['token']))throw new InvalidArgumentException('La vista previa ha caducado. Revisa de nuevo el lote.');
        uaAplicarLote($pdo,$lote['activos'],$lote['cambios'],$lote['catalogo']);unset($_SESSION['ua_lote']);uaJson(['guardados'=>count($lote['activos'])]);
    }
    throw new InvalidArgumentException('Acción no válida.');
} catch (InvalidArgumentException|JsonException $e) {uaJson(['error'=>$e->getMessage()],409);}catch(Throwable $e){error_log('Organización de activos: '.$e->getMessage());uaJson(['error'=>'No se pudo completar la operación. No se han aplicado asignaciones. Comprueba la preparación del módulo.'],500);}
