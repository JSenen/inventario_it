<?php
function herramientaH($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

function herramientaColumnas(PDO $pdo, string $tabla): array
{
    if (!in_array($tabla,['equipos','telefonos','sims','materiales','ips_equipos'],true)) throw new InvalidArgumentException('Tabla no permitida.');
    try { return $pdo->query("SHOW COLUMNS FROM `$tabla`")->fetchAll(PDO::FETCH_COLUMN); }
    catch (PDOException $e) { if($e->getCode()==='42S02')return []; throw $e; }
}

function buscarInventario(PDO $pdo, string $consulta, int $pagina=1): array
{
    $consulta=trim($consulta);
    if (strlen($consulta)<2 || strlen($consulta)>120) throw new InvalidArgumentException('Escribe entre 2 y 120 caracteres.');
    $config=[
        'equipo'=>['equipos',['etiqueta','numero_alfil','numero_serie','hostname','imei','usuario_asignado','marca','modelo']],
        'telefono'=>['telefonos',['etiqueta','numero_alfil','imei','usuario_asignado','numero','numero_corto','marca','modelo']],
        'sim'=>['sims',['etiqueta','numero_alfil','iccid','numero','numero_corto']],
        'material'=>['materiales',['referencia','descripcion','codigo_alfil','numero_alfil']],
    ];
    $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$consulta).'%';
    $partes=[]; $params=[];
    foreach($config as $tipo=>[$tabla,$campos]) {
        $columnas=herramientaColumnas($pdo,$tabla); if(!$columnas)continue;
        $campos=array_values(array_intersect($campos,$columnas)); if(!$campos)continue;
        $where=[];
        foreach($campos as $campo){$where[]="a.`$campo` LIKE ? ESCAPE '!'";$params[]=$like;}
        if($tipo==='equipo' && herramientaColumnas($pdo,'ips_equipos')) {
            $mac=preg_match('/\A[0-9a-f:.\s-]+\z/i',$consulta)?strtoupper(preg_replace('/[^a-f0-9]/i','',$consulta)):'';
            if(strlen($mac)<4)$mac='';
            $where[]="EXISTS (SELECT 1 FROM ips_equipos i WHERE i.equipo_id=a.id AND (i.ip LIKE ? ESCAPE '!' OR i.mac LIKE ? ESCAPE '!'".($mac!==''?" OR REPLACE(REPLACE(REPLACE(UPPER(i.mac),':',''),'-',''),'.','') LIKE ?":"").'))';
            array_push($params,$like,$like); if($mac!=='')$params[]='%'.$mac.'%';
        }
        if($tipo==='sim') {
            $where[]="EXISTS (SELECT 1 FROM telefono_sim ts JOIN telefonos t ON t.id=ts.telefono_id WHERE ts.sim_id=a.id AND ts.fecha_liberacion IS NULL AND t.usuario_asignado LIKE ? ESCAPE '!')";
            $where[]="EXISTS (SELECT 1 FROM equipo_sim es JOIN equipos e ON e.id=es.equipo_id WHERE es.sim_id=a.id AND es.fecha_liberacion IS NULL AND e.usuario_asignado LIKE ? ESCAPE '!')";
            array_push($params,$like,$like);
        }
        $nombre=in_array('etiqueta',$columnas,true)?"COALESCE(NULLIF(a.etiqueta,''),CONCAT('$tipo #',a.id))":'a.referencia';
        $detalle=in_array('modelo',$columnas,true)?"CONCAT(COALESCE(a.marca,''),' ',COALESCE(a.modelo,''))":($tipo==='material'?'a.descripcion':"COALESCE(a.numero,'')");
        $estado=in_array('estado',$columnas,true)?'a.estado':"''";
        $partes[]="SELECT '$tipo' tipo,a.id,$nombre nombre,$detalle detalle,$estado estado FROM `$tabla` a WHERE (".implode(' OR ',$where).')';
    }
    if(!$partes)return ['filas'=>[],'total'=>0,'pagina'=>1];
    $union=implode(' UNION ALL ',$partes);
    $s=$pdo->prepare("SELECT COUNT(*) FROM ($union) resultados"); $s->execute($params); $total=(int)$s->fetchColumn();
    $pagina=max(1,min($pagina,max(1,(int)ceil($total/30)))); $offset=($pagina-1)*30;
    $s=$pdo->prepare("SELECT * FROM ($union) resultados ORDER BY tipo,nombre,id LIMIT 30 OFFSET $offset"); $s->execute($params);
    return ['filas'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'pagina'=>$pagina];
}

function herramientaEnlace(string $tipo, int $id): string
{
    return (['equipo'=>'equipo_ver.php','telefono'=>'telefonos_ver.php','sim'=>'sims_ver.php','material'=>'material_ver.php'][$tipo]??throw new InvalidArgumentException('Tipo no válido.')).'?id='.$id;
}
