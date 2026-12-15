<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$aplicar=false;$reglas=false;$respaldo=null;
foreach(array_slice($argv,1) as $arg){
    if($arg==='--aplicar')$aplicar=true;
    elseif($arg==='--instalar-reglas')$reglas=true;
    elseif(str_starts_with($arg,'--respaldo='))$respaldo=substr($arg,11);
    elseif($arg==='--ayuda'){echo "Uso: php tools/macs_normalizar.php [--aplicar] [--instalar-reglas] [--respaldo=/ruta/privada/copia.json]\nSin opciones solo analiza; nunca inventa MAC ni borra duplicados.\n";exit;}
    else{fwrite(STDERR,"Opción no válida. Usa --ayuda.\n");exit(1);}
}
require __DIR__.'/../config.php';require __DIR__.'/../includes/mac_mantenimiento.php';
try{
    $plan=planNormalizacionMac($pdo);
    echo 'Filas: '.$plan['total'].'; correctas: '.$plan['correctas'].'; vacías: '.$plan['vacias'].'; por normalizar: '.count($plan['cambios']).'; no válidas: '.count($plan['invalidas'])."\n";
    if($plan['invalidas'])echo 'IDs para revisión (sin modificar): '.implode(', ',array_column($plan['invalidas'],'id'))."\n";
    if($aplicar&&$plan['cambios']){
        $respaldo??=sys_get_temp_dir().'/inventario-mac-'.date('Ymd-His').'-'.bin2hex(random_bytes(5)).'.json';
        $padre=realpath(dirname($respaldo));$web=realpath(__DIR__.'/..');
        if(!$padre||$padre===$web||str_starts_with($padre,$web.DIRECTORY_SEPARATOR))throw new RuntimeException('El respaldo debe estar fuera de la carpeta web y su carpeta debe existir.');
        $respaldo=$padre.DIRECTORY_SEPARATOR.basename($respaldo);$mask=umask(0077);try{$f=@fopen($respaldo,'xb');}finally{umask($mask);}
        if(!$f)throw new RuntimeException('No se pudo crear el respaldo privado. No se modificaron las MAC.');
        try{$json=json_encode(['fecha'=>gmdate('c'),'tabla'=>'ips_equipos','respaldo_antes_normalizacion'=>$plan['cambios']],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(fwrite($f,$json)!==strlen($json)||!fflush($f))throw new RuntimeException('No se pudo completar el respaldo. No se modificaron las MAC.');}finally{fclose($f);}
        echo 'Respaldo previo (permisos privados): '.$respaldo."\n";
        $_SESSION=['tip'=>'CONSOLA-MAC'];$n=aplicarNormalizacionMac($pdo,$plan['cambios']);echo "MAC normalizadas: $n.\n";
    }
    if($reglas){instalarReglasMac($pdo);echo "Reglas de MAC instaladas para INSERT y cambios de MAC por UPDATE.\n";}
    if(!$aplicar&&!$reglas)echo "Solo análisis: no se ha modificado la base de datos.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
