<?php
require_once __DIR__.'/logger.php';
function prepararUbicacionesActivos(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ubicaciones_fisicas (id INT AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(150) NOT NULL,padre_id INT NULL,nivel VARCHAR(20) NOT NULL DEFAULT 'ubicacion',version INT NOT NULL DEFAULT 1,INDEX(padre_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columnas=$pdo->query('SHOW COLUMNS FROM ubicaciones_fisicas')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('nivel',$columnas,true))$pdo->exec("ALTER TABLE ubicaciones_fisicas ADD COLUMN nivel VARCHAR(20) NOT NULL DEFAULT 'ubicacion'");
    $pdo->exec("CREATE TABLE IF NOT EXISTS activos_ubicaciones (tipo VARCHAR(12) NOT NULL,activo_id INT NOT NULL,fisica_id INT NULL,sap_codigo VARCHAR(100) NULL,fisica_revisada TINYINT NOT NULL DEFAULT 0,sap_revisada TINYINT NOT NULL DEFAULT 0,version INT NOT NULL DEFAULT 1,PRIMARY KEY(tipo,activo_id),INDEX(fisica_id),INDEX(sap_codigo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function uaTabla(string $tipo): string {return ['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims'][$tipo]??throw new InvalidArgumentException('Tipo de activo no válido.');}
function uaEstado(PDO $pdo,string $tipo,int $id,bool $bloquear=false): array {
    $tabla=uaTabla($tipo);$s=$pdo->prepare("SELECT * FROM $tabla WHERE id=?".($bloquear?' FOR UPDATE':''));$s->execute([$id]);$activo=$s->fetch(PDO::FETCH_ASSOC);
    if (!$activo) throw new InvalidArgumentException('El activo ya no existe.');
    $s=$pdo->prepare('SELECT * FROM activos_ubicaciones WHERE tipo=? AND activo_id=?'.($bloquear?' FOR UPDATE':''));$s->execute([$tipo,$id]);$u=$s->fetch(PDO::FETCH_ASSOC)?:['tipo'=>$tipo,'activo_id'=>$id,'fisica_id'=>null,'sap_codigo'=>null,'fisica_revisada'=>0,'sap_revisada'=>0,'version'=>0];
    $u['huella']=hash('sha256',json_encode([$activo,$u],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return $u;
}
function uaCatalogos(PDO $pdo): array {
    return ['fisicas'=>$pdo->query('SELECT * FROM ubicaciones_fisicas ORDER BY nombre,id')->fetchAll(PDO::FETCH_ASSOC),'sap'=>$pdo->query('SELECT codigo,denominacion,codigo_superior FROM ubicaciones_tecnicas_sap ORDER BY denominacion,codigo')->fetchAll(PDO::FETCH_ASSOC)];
}
function uaRuta(array $nodos,$id,string $key='id',string $parent='padre_id',string $label='nombre'): string {
    $map=[];foreach ($nodos as $n) $map[(string)$n[$key]]=$n;$ruta=[];$vistos=[];
    while ($id!==null && $id!=='' && isset($map[(string)$id]) && !isset($vistos[(string)$id])) {$vistos[(string)$id]=true;$n=$map[(string)$id];array_unshift($ruta,$n[$label]);$id=$n[$parent];}
    return implode(' → ',$ruta);
}
function uaDestino(PDO $pdo,array $cambios): array {
    $salida=[];
    foreach (['fisica','sap'] as $campo) {
        $v=$cambios[$campo]??'mantener';if (!is_string($v)) throw new InvalidArgumentException('Destino no válido.');
        if ($v==='mantener') continue;
        if ($v==='quitar') {$salida[$campo]=null;continue;}
        if ($campo==='fisica') {if (!ctype_digit($v)) throw new InvalidArgumentException('Ubicación física no válida.');$s=$pdo->prepare('SELECT id FROM ubicaciones_fisicas WHERE id=?');}
        else $s=$pdo->prepare('SELECT codigo FROM ubicaciones_tecnicas_sap WHERE codigo=?');
        if ($pdo->inTransaction()) { $sql=$s->queryString.' FOR UPDATE';$s=$pdo->prepare($sql); }
        $s->execute([$v]);if (!$s->fetchColumn()) throw new InvalidArgumentException('El destino ya no existe.');$salida[$campo]=$campo==='fisica'?(int)$v:$v;
    }
    if (!$salida) throw new InvalidArgumentException('Elige al menos una asignación que quieras cambiar.');return $salida;
}
function uaGuardar(PDO $pdo,string $tipo,int $id,array $cambios,?string $huella=null): void {
    if (!$pdo->inTransaction()) throw new LogicException('La asignación requiere una transacción.');
    $antes=uaEstado($pdo,$tipo,$id,true);
    if ($huella!==null && !hash_equals($antes['huella'],$huella)) throw new InvalidArgumentException('El activo ha cambiado desde la vista previa. Revisa de nuevo el lote.');
    $despues=$antes;foreach ($cambios as $c=>$v) {if (!in_array($c,['fisica','sap'],true)) throw new InvalidArgumentException('Cambio no válido.');$despues[$c==='fisica'?'fisica_id':'sap_codigo']=$v;$despues[$c.'_revisada']=1;}
    $s=$pdo->prepare('INSERT INTO activos_ubicaciones (tipo,activo_id,fisica_id,sap_codigo,fisica_revisada,sap_revisada,version) VALUES (?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE fisica_id=VALUES(fisica_id),sap_codigo=VALUES(sap_codigo),fisica_revisada=VALUES(fisica_revisada),sap_revisada=VALUES(sap_revisada),version=version+1');
    $s->execute([$tipo,$id,$despues['fisica_id'],$despues['sap_codigo'],$despues['fisica_revisada'],$despues['sap_revisada']]);
    logCambioActividad($pdo,'ASIGNAR_UBICACIONES',$tipo,$id,$antes,$despues,['fisica_id','sap_codigo','fisica_revisada','sap_revisada'],['modulo'=>'UBICACIONES']);
}
function uaAplicarLote(PDO $pdo,array $activos,array $cambios,?string $catalogoHuella=null): void {
    if (!$activos || count($activos)>500) throw new InvalidArgumentException('Selecciona de 1 a 500 activos.');
    usort($activos,fn($a,$b)=>[$a['tipo'],(int)$a['id']]<=>[$b['tipo'],(int)$b['id']]);
    $pdo->beginTransaction();try {
        if ($catalogoHuella!==null) {
            $pdo->query('SELECT id FROM ubicaciones_fisicas ORDER BY id FOR UPDATE')->fetchAll();
            $pdo->query('SELECT codigo FROM ubicaciones_tecnicas_sap ORDER BY codigo FOR UPDATE')->fetchAll();
            if (!hash_equals($catalogoHuella,hash('sha256',json_encode(uaCatalogos($pdo),JSON_THROW_ON_ERROR)))) throw new InvalidArgumentException('La jerarquía física o SAP ha cambiado. Genera otra vista previa.');
        }
        $vistos=[];$destinos=uaDestino($pdo,$cambios);foreach ($activos as $a) {$k=$a['tipo'].':'.$a['id'];if (isset($vistos[$k])) continue;$vistos[$k]=true;uaGuardar($pdo,$a['tipo'],(int)$a['id'],$destinos,$a['huella']);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function uaClaveNombre(string $nombre): string {return mb_strtoupper(preg_replace('/\s+/u',' ',trim($nombre)),'UTF-8');}
function uaGuardarNodo(PDO $pdo,int $id,string $nombre,?int $padre,?int $version=null,string $nivel='ubicacion'): int {
    $nombre=trim($nombre);if ($nombre===''||mb_strlen($nombre)>150) throw new InvalidArgumentException('Indica un nombre de hasta 150 caracteres.');
    $propia=!$pdo->inTransaction();if($propia)$pdo->beginTransaction();try {
        // Serializa cambios de jerarquía para impedir ciclos por cambios simultáneos.
        $nodos=$pdo->query('SELECT * FROM ubicaciones_fisicas ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);$map=[];foreach($nodos as $n)$map[(int)$n['id']]=$n;
        if ($id && (!isset($map[$id]) || (int)$map[$id]['version']!==$version)) throw new InvalidArgumentException('La ubicación ha cambiado. Recarga el árbol.');
        if(!in_array($nivel,['ubicacion','departamento','seccion'],true))throw new InvalidArgumentException('Tipo de rama no válido.');
        $nivelPadre=$padre!==null?($map[$padre]['nivel']??null):null;
        if($nivel==='departamento'&&$nivelPadre!=='ubicacion')throw new InvalidArgumentException('Un departamento debe pertenecer a una ubicación.');
        if($nivel==='seccion'&&$nivelPadre!=='departamento')throw new InvalidArgumentException('Una sección debe pertenecer a un departamento.');
        if($nivel==='ubicacion'&&$padre!==null&&$nivelPadre!=='ubicacion')throw new InvalidArgumentException('Una ubicación solo puede depender de otra ubicación.');
        foreach($nodos as $h)if((int)($h['padre_id']??0)===$id&&$id){$hn=$h['nivel']??'ubicacion';if(($hn==='departamento'&&$nivel!=='ubicacion')||($hn==='seccion'&&$nivel!=='departamento')||($hn==='ubicacion'&&$nivel!=='ubicacion'))throw new InvalidArgumentException('El tipo elegido no es compatible con las ramas que contiene.');}
        $p=$padre;$vistos=[];while($p!==null){if($p===$id||isset($vistos[$p]))throw new InvalidArgumentException('Una ubicación no puede depender de sí misma ni de sus descendientes.');$vistos[$p]=true;if(!isset($map[$p]))throw new InvalidArgumentException('La ubicación superior no existe.');$p=$map[$p]['padre_id']===null?null:(int)$map[$p]['padre_id'];}
        foreach($nodos as $n)if((int)$n['id']!==$id && ($n['padre_id']===null?null:(int)$n['padre_id'])===$padre && uaClaveNombre($n['nombre'])===uaClaveNombre($nombre))throw new InvalidArgumentException('Ya existe ese nombre dentro de la ubicación superior.');
        if($id){$s=$pdo->prepare('UPDATE ubicaciones_fisicas SET nombre=?,padre_id=?,nivel=?,version=version+1 WHERE id=?');$s->execute([$nombre,$padre,$nivel,$id]);}else{$s=$pdo->prepare('INSERT INTO ubicaciones_fisicas(nombre,padre_id,nivel) VALUES (?,?,?)');$s->execute([$nombre,$padre,$nivel]);$id=(int)$pdo->lastInsertId();}
        logCambioActividad($pdo,'ORGANIZAR_UBICACION_FISICA','ubicaciones_fisicas',$id,['ubicacion_fisica'=>$map[$id]['nombre']??null,'padre_id'=>$map[$id]['padre_id']??null,'nivel'=>$map[$id]['nivel']??null],['ubicacion_fisica'=>$nombre,'padre_id'=>$padre,'nivel'=>$nivel],['ubicacion_fisica','padre_id','nivel'],['modulo'=>'UBICACIONES']);if($propia)$pdo->commit();return $id;
    }catch(Throwable $e){if($propia&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function uaLista(PDO $pdo): array {
    $partes=[];foreach(['equipo'=>'equipos','telefono'=>'telefonos','sim'=>'sims'] as $tipo=>$tabla){
        $nombre=$tipo==='sim'?"CONCAT(COALESCE(a.etiqueta,''),' · ',a.numero)":"CONCAT(COALESCE(a.etiqueta,''),' · ',COALESCE(a.marca,''),' ',COALESCE(a.modelo,''))";
        $org=$tipo==='sim'?"COALESCE((SELECT CONCAT(COALESCE(t.ubicacion,''),' / ',COALESCE(t.departamento,''),' / ',COALESCE(t.seccion,'')) FROM telefono_sim ts JOIN telefonos t ON t.id=ts.telefono_id WHERE ts.sim_id=a.id AND ts.fecha_liberacion IS NULL ORDER BY ts.id DESC LIMIT 1),(SELECT CONCAT(COALESCE(e.ubicacion,''),' / ',COALESCE(e.departamento,''),' / ',COALESCE(s2.nombre,'')) FROM equipo_sim es JOIN equipos e ON e.id=es.equipo_id LEFT JOIN secciones s2 ON s2.id=e.seccion_id WHERE es.sim_id=a.id AND es.fecha_liberacion IS NULL ORDER BY es.id DESC LIMIT 1),'Sin organización de referencia')":($tipo==='equipo'?"CONCAT(COALESCE(a.ubicacion,''),' / ',COALESCE(a.departamento,''),' / ',COALESCE(s.nombre,''))":"CONCAT(COALESCE(a.ubicacion,''),' / ',COALESCE(a.departamento,''),' / ',COALESCE(a.seccion,''))");
        $join=$tipo==='equipo'?' LEFT JOIN secciones s ON s.id=a.seccion_id ':'';
        $partes[]="SELECT '$tipo' tipo,a.id,$nombre nombre,$org organizacion,a.estado,u.fisica_id,u.sap_codigo,COALESCE(u.fisica_revisada,0) fisica_revisada,COALESCE(u.sap_revisada,0) sap_revisada FROM $tabla a $join LEFT JOIN activos_ubicaciones u ON u.tipo='$tipo' AND u.activo_id=a.id";
    }return $pdo->query(implode(' UNION ALL ',$partes).' ORDER BY tipo,id')->fetchAll(PDO::FETCH_ASSOC);
}
