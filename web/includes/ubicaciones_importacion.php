<?php
require_once __DIR__.'/ubicaciones_activos.php';
function uaNormalizarNombre(string $nombre): string {
    return uaClaveNombre($nombre);
}
/** Propuestas calculadas a partir del catálogo local y de los valores realmente usados. No escribe datos. */
function uaNombreRama(string $nombre): string { $nombre=trim($nombre);return preg_match('/^-*$/D',$nombre)?'':$nombre; }
function uaCandidatas(PDO $pdo): array {
    $grupos=[];
    $agregar=function(string $nombre,?array $activo=null,?array $rama=null)use(&$grupos):void{
        $normal=uaNormalizarNombre($nombre);if($normal==='')return;$clave=hash('sha256',$normal);
        if(!isset($grupos[$clave]))$grupos[$clave]=['clave'=>$clave,'nombre'=>trim($nombre),'variantes'=>[],'activos'=>[],'pendientes'=>0,'revisados'=>0,'ramas'=>[]];
        $grupos[$clave]['variantes'][trim($nombre)]=trim($nombre);
        if($rama!==null && $rama['departamento']!=='')$grupos[$clave]['ramas'][serialize([uaNormalizarNombre($rama['departamento']),uaNormalizarNombre($rama['seccion'])])]=$rama;
        if($activo!==null){$grupos[$clave]['activos'][]=$activo;$grupos[$clave][(int)$activo['revisada']?'revisados':'pendientes']++;}
    };
    foreach($pdo->query('SELECT nombre FROM ubicaciones ORDER BY nombre,id') as $u)$agregar((string)$u['nombre']);
    foreach(['equipo'=>'equipos','telefono'=>'telefonos'] as $tipo=>$tabla){
        $seccion=$tipo==='equipo'?"COALESCE(s.nombre,'')":"COALESCE(a.seccion,'')";
        $join=$tipo==='equipo'?' LEFT JOIN secciones s ON s.id=a.seccion_id ':'';
        $s=$pdo->query("SELECT a.id,a.ubicacion,COALESCE(a.departamento,'') departamento,$seccion seccion,COALESCE(u.fisica_revisada,0) revisada FROM $tabla a $join LEFT JOIN activos_ubicaciones u ON u.tipo='$tipo' AND u.activo_id=a.id ORDER BY a.id");
        foreach($s as $a){$rama=['departamento'=>uaNombreRama($a['departamento']),'seccion'=>uaNombreRama($a['seccion'])];$agregar((string)($a['ubicacion']??''),['tipo'=>$tipo,'id'=>(int)$a['id'],'revisada'=>(int)$a['revisada']]+$rama,$rama);}
    }
    try {foreach($pdo->query('SELECT ubicacion,departamento,seccion FROM ramas_locales ORDER BY ubicacion,departamento,seccion') as $r)$agregar($r['ubicacion'],null,['departamento'=>uaNombreRama((string)($r['departamento']??'')),'seccion'=>uaNombreRama((string)($r['seccion']??''))]);}catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;}
    foreach($grupos as &$g){$g['variantes']=array_values($g['variantes']);sort($g['variantes'],SORT_STRING);$g['nombre']=$g['variantes'][0];$g['ramas']=array_values($g['ramas']);usort($g['ramas'],fn($a,$b)=>[uaNormalizarNombre($a['departamento']),uaNormalizarNombre($a['seccion'])]<=>[uaNormalizarNombre($b['departamento']),uaNormalizarNombre($b['seccion'])]);$g['total']=count($g['activos']);$g['huella']=hash('sha256',json_encode([$g['variantes'],$g['activos'],$g['ramas']],JSON_THROW_ON_ERROR));}unset($g);
    uasort($grupos,fn($a,$b)=>strcmp(uaNormalizarNombre($a['nombre']),uaNormalizarNombre($b['nombre'])));return array_values($grupos);
}
function uaPlanImportacion(PDO $pdo,array $solicitudes,bool $asignar,bool $estructura=false): array {
    if(!$solicitudes||count($solicitudes)>100)throw new InvalidArgumentException('Selecciona de 1 a 100 ubicaciones candidatas.');
    $candidatas=array_column(uaCandidatas($pdo),null,'clave');$fisicas=uaCatalogos($pdo)['fisicas'];$map=array_column($fisicas,null,'id');$filas=[];$vistas=[];$cuenta=0;
    foreach($solicitudes as $r){
        if(!is_array($r)||!is_string($r['clave']??null)||!isset($candidatas[$r['clave']]))throw new InvalidArgumentException('Una ubicación de origen ya no está disponible. Actualiza la lista.');
        if(isset($vistas[$r['clave']]))throw new InvalidArgumentException('Hay una ubicación de origen repetida.');$vistas[$r['clave']]=true;$g=$candidatas[$r['clave']];
        $destino=$r['destino']??'';if(!is_string($destino))throw new InvalidArgumentException('Destino no válido.');
        $nombre=is_string($r['nombre']??null)?trim($r['nombre']):'';$padre=$r['padre']??'';
        if(!is_string($padre)||($padre!==''&&!ctype_digit($padre)))throw new InvalidArgumentException('Ubicación superior no válida.');$padre=$padre===''?null:(int)$padre;
        if($destino!==''){
            if(!ctype_digit($destino)||!isset($map[(int)$destino]))throw new InvalidArgumentException('El destino físico ya no existe.');
            if(($map[(int)$destino]['nivel']??'ubicacion')!=='ubicacion')throw new InvalidArgumentException('El destino de una ubicación debe ser otra ubicación, no un departamento o sección.');
            $destino=(int)$destino;$nombre=$map[$destino]['nombre'];$padre=$map[$destino]['padre_id']===null?null:(int)$map[$destino]['padre_id'];
        }else{
            if($nombre===''||mb_strlen($nombre)>150)throw new InvalidArgumentException('Indica un nombre físico de hasta 150 caracteres.');
            if($padre!==null&&!isset($map[$padre]))throw new InvalidArgumentException('La ubicación superior ya no existe.');
            if($padre!==null&&($map[$padre]['nivel']??'ubicacion')!=='ubicacion')throw new InvalidArgumentException('Una ubicación debe estar bajo otra ubicación.');
            $coincidentes=[];foreach($fisicas as $n)if(($n['padre_id']===null?null:(int)$n['padre_id'])===$padre&&uaNormalizarNombre($n['nombre'])===uaNormalizarNombre($nombre))$coincidentes[]=$n;
            if(count($coincidentes)>1)throw new InvalidArgumentException('Hay varios destinos con el mismo nombre. Selecciona uno existente.');
            $destino=$coincidentes?(int)$coincidentes[0]['id']:null;
            if($coincidentes&&($coincidentes[0]['nivel']??'ubicacion')!=='ubicacion')throw new InvalidArgumentException('Ese nombre ya pertenece a un departamento o sección. Elige otro nombre físico.');
        }
        if($estructura)foreach($g['ramas'] as $rama)foreach($rama as $n)if(mb_strlen($n)>150)throw new InvalidArgumentException('Hay un departamento o sección con más de 150 caracteres. Corrige el nombre antes de incorporarlo.');
        $activos=[];if($asignar)foreach($g['activos'] as $a){if($a['revisada'])continue;$u=uaEstado($pdo,$a['tipo'],$a['id']);$activos[]=['tipo'=>$a['tipo'],'id'=>$a['id'],'huella'=>$u['huella'],'departamento'=>$a['departamento'],'seccion'=>$a['seccion']];}
        $cuenta+=count($activos);if($cuenta>500)throw new InvalidArgumentException('El lote supera 500 activos pendientes. Selecciona menos ubicaciones o desmarca la asignación de activos para incorporar solo los nombres.');
        $filas[]=['clave'=>$g['clave'],'origen'=>$g['nombre'],'variantes'=>$g['variantes'],'fuente_huella'=>$g['huella'],'nombre'=>$nombre,'padre'=>$padre,'destino'=>$destino,'ruta'=>$destino?uaRuta($fisicas,$destino):($padre!==null?uaRuta($fisicas,$padre).' → ':'').$nombre,'total'=>$g['total'],'revisados'=>$g['revisados'],'activos'=>$activos,'ramas'=>$estructura?$g['ramas']:[]];
    }
    $plan=['solicitudes'=>$solicitudes,'asignar'=>$asignar,'estructura'=>$estructura,'filas'=>$filas,'activos'=>$cuenta,'catalogo'=>hash('sha256',json_encode($fisicas,JSON_THROW_ON_ERROR))];
    $plan['huella']=hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));return $plan;
}
function uaAplicarImportacion(PDO $pdo,array $plan): array {
    $pdo->beginTransaction();try{
        // Mantiene estable tanto los destinos como los grupos de origen durante la confirmación.
        foreach(['ubicaciones_fisicas','ubicaciones','equipos','telefonos'] as $tabla)$pdo->query("SELECT id FROM $tabla ORDER BY id FOR UPDATE")->fetchAll();
        $pdo->query('SELECT id FROM secciones ORDER BY id FOR UPDATE')->fetchAll();
        try{$pdo->query('SELECT ubicacion,departamento,seccion FROM ramas_locales ORDER BY ubicacion,departamento,seccion FOR UPDATE')->fetchAll();}catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;}
        $actual=uaPlanImportacion($pdo,$plan['solicitudes'],$plan['asignar'],$plan['estructura']??false);
        if(!hash_equals($plan['huella'],$actual['huella']))throw new InvalidArgumentException('Han cambiado las ubicaciones o sus activos desde la vista previa. Revisa otra vez la importación.');
        $destinos=[];$creadas=0;$asignados=0;
        foreach($plan['filas'] as $f){
            $id=$f['destino'];$key=serialize([$f['padre'],uaNormalizarNombre($f['nombre'])]);
            if($id===null){if(isset($destinos[$key]))$id=$destinos[$key];else{$id=uaGuardarNodo($pdo,0,$f['nombre'],$f['padre']);$destinos[$key]=$id;$creadas++;}}
            $ramasDestino=[];
            foreach($f['ramas']??[] as $rama){
                $dep=uaReutilizarRama($pdo,$id,$rama['departamento'],'departamento',$creadas);
                $sec=$rama['seccion']===''?$dep:uaReutilizarRama($pdo,$dep,$rama['seccion'],'seccion',$creadas);
                $ramasDestino[serialize([uaNormalizarNombre($rama['departamento']),uaNormalizarNombre($rama['seccion'])])]=$sec;
            }
            foreach($f['activos'] as $a){$destinoActivo=$ramasDestino[serialize([uaNormalizarNombre($a['departamento']??''),uaNormalizarNombre($a['seccion']??'')])]??$id;uaGuardar($pdo,$a['tipo'],$a['id'],['fisica'=>$destinoActivo],$a['huella']);$asignados++;}
        }
        logActividad($pdo,'INCORPORAR_UBICACIONES','Incorporación revisada de ubicaciones existentes.',['modulo'=>'UBICACIONES','cambios'=>['ubicaciones_creadas'=>$creadas,'activos_asignados'=>$asignados]]);
        $pdo->commit();return ['creadas'=>$creadas,'asignados'=>$asignados];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function uaReutilizarRama(PDO $pdo,int $padre,string $nombre,string $nivel,int &$creadas): int {
    $s=$pdo->prepare('SELECT id,nombre,nivel FROM ubicaciones_fisicas WHERE padre_id=? ORDER BY id FOR UPDATE');$s->execute([$padre]);
    foreach($s as $n)if(uaNormalizarNombre($n['nombre'])===uaNormalizarNombre($nombre)){if($n['nivel']!==$nivel)throw new InvalidArgumentException('Una rama existente con ese nombre tiene otro tipo. Revisa la estructura antes de incorporar.');return (int)$n['id'];}
    $id=uaGuardarNodo($pdo,0,$nombre,$padre,null,$nivel);$creadas++;return $id;
}
