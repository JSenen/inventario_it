<?php
require_once __DIR__.'/ubicaciones_activos.php';
function uaH($v): string {return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function uaTexto(array $catalogos,string $tipo,array $u): string {
    if (!(int)$u[$tipo.'_revisada']) return 'Pendiente de revisar';
    $id=$u[$tipo==='fisica'?'fisica_id':'sap_codigo'];if ($id===null)return 'Sin asignación (revisada)';
    $ruta=$tipo==='fisica'?uaRuta($catalogos['fisicas'],$id):uaRuta($catalogos['sap'],$id,'codigo','codigo_superior','denominacion');return ($ruta?:$id).($tipo==='sap'?' · '.$id:'');
}
// uaCatalogos ya ordena por nombre. Mantener ese orden entre hermanos.
function uaOrdenFisicoFormulario(array $nodos): array {
    $hijos = [];
    foreach ($nodos as $nodo) {
        $hijos[$nodo['padre_id']][] = $nodo;
    }

    $ordenados = [];
    $pendientes = array_reverse($hijos[''] ?? []);
    while ($pendientes) {
        $nodo = array_pop($pendientes);
        $id = $nodo['id'];
        $ordenados[$id] = $nodo;
        foreach (array_reverse($hijos[$id] ?? []) as $hijo) {
            $pendientes[] = $hijo;
        }
    }
    // Conservar también los nodos sin una rama válida.
    return array_values($ordenados + array_column($nodos, null, 'id'));
}

function uaFormulario(PDO $pdo,string $tipo,int $id=0): void {
    if (($_SESSION['rol']??'')!=='admin')return;
    try {$cat=uaCatalogos($pdo);$u=$id?uaEstado($pdo,$tipo,$id):['fisica_id'=>null,'sap_codigo'=>null,'fisica_revisada'=>0,'sap_revisada'=>0,'huella'=>''];}
    catch(PDOException $e){echo '<p>La separación de ubicaciones está pendiente de preparación en el servidor.</p>';return;}
    $cat['fisicas'] = uaOrdenFisicoFormulario($cat['fisicas']);
    $_SESSION['ua_csrf']??=bin2hex(random_bytes(32));
    echo '<div class="card mb-3 ua-form-panel"><div class="card-body"><h2 class="h5">Ubicación física y ubicación técnica SAP</h2><p class="form-text">Elige la rama completa: ubicación, departamento y sección. SAP se guarda por separado. Los datos anteriores se conservan como referencia. Conservar no marca el dato como revisado.</p><input type="hidden" name="ua_csrf" value="'.uaH($_SESSION['ua_csrf']).'"><input type="hidden" name="ua_huella" value="'.uaH($u['huella']).'">';
    foreach(['fisica'=>'Ubicación física · departamento y sección','sap'=>'Ubicación técnica SAP'] as $campo=>$label){echo '<div class="mb-3"><label class="form-label" for="ua-'.$campo.'">'.$label.'</label><select class="form-select" name="ua_'.$campo.'" id="ua-'.$campo.'"><option value="mantener">Conservar: '.uaH(uaTexto($cat,$campo,$u)).'</option><option value="quitar"'.(($_POST['ua_'.$campo]??'')==='quitar'?' selected':'').'>Sin asignación · marcar revisada</option>';
        foreach($cat[$campo==='fisica'?'fisicas':'sap'] as $n){$valor=$n[$campo==='fisica'?'id':'codigo'];$ruta=$campo==='fisica'?uaRuta($cat['fisicas'],$valor):uaRuta($cat['sap'],$valor,'codigo','codigo_superior','denominacion');echo '<option value="'.uaH($valor).'"'.(($_POST['ua_'.$campo]??'mantener')===(string)$valor?' selected':'').'>'.uaH($ruta.($campo==='sap'?' · '.$valor:'')).'</option>';}
        echo '</select></div>';
    }
    echo '<a href="organizar_ubicaciones.php'.($id?'?tipo='.rawurlencode($tipo).'&amp;id='.$id:'').'">Abrir organizador visual</a></div></div>';
}
function uaGuardarFormulario(PDO $pdo,string $tipo,int $id,bool $nuevo=false): void {
    if (!isset($_POST['ua_fisica'])&&!isset($_POST['ua_sap']))return;
    if (($_SESSION['rol']??'')!=='admin'||!is_string($_POST['ua_csrf']??null)||empty($_SESSION['ua_csrf'])||!hash_equals($_SESSION['ua_csrf'],$_POST['ua_csrf']))throw new InvalidArgumentException('Formulario de ubicaciones no válido.');
    if (($_POST['ua_fisica']??'mantener')==='mantener'&&($_POST['ua_sap']??'mantener')==='mantener')return;
    $cambios=uaDestino($pdo,['fisica'=>$_POST['ua_fisica']??'mantener','sap'=>$_POST['ua_sap']??'mantener']);
    if (!$nuevo&&(!is_string($_POST['ua_huella']??null)||$_POST['ua_huella']===''))throw new InvalidArgumentException('Recarga la ficha antes de cambiar las ubicaciones.');
    // La fila del activo ya puede haber cambiado por la edición; comparar asignaciones con el estado leído antes del POST.
    $esperado=$GLOBALS['ua_estado_inicial']??null;
    if (!$nuevo && (!$esperado||!hash_equals($esperado['huella'],$_POST['ua_huella'])))throw new InvalidArgumentException('Las ubicaciones han cambiado. Recarga la ficha.');
    if (!$nuevo) {$actual=uaEstado($pdo,$tipo,$id,true);foreach(['fisica_id','sap_codigo','fisica_revisada','sap_revisada','version'] as $k)if((string)$actual[$k]!== (string)$esperado[$k])throw new InvalidArgumentException('Otro usuario ha cambiado las ubicaciones. Recarga la ficha.');}
    uaGuardar($pdo,$tipo,$id,$cambios);
}
function uaFicha(PDO $pdo,string $tipo,int $id): void {
    echo '<section class="card p-3 mb-3" aria-label="Ubicación física y SAP"><h2 class="h5">Ubicación física y ubicación técnica SAP</h2>';
    try {$u=uaEstado($pdo,$tipo,$id);$cat=uaCatalogos($pdo);$ramas=uaDesglosarUbicacion($cat['fisicas'],$u['fisica_id']);echo '<dl><dt>Ubicación física</dt><dd>'.uaH(uaTexto($cat,'fisica',$u)).'</dd>'.($ramas['departamento']!==null?'<dt>Departamento de la ubicación</dt><dd>'.uaH($ramas['departamento']).'</dd>':'').($ramas['seccion']!==null?'<dt>Sección del departamento</dt><dd>'.uaH($ramas['seccion']).'</dd>':'').'<dt>Ubicación técnica SAP</dt><dd>'.uaH(uaTexto($cat,'sap',$u)).'</dd></dl><p class="small text-muted">La rama superior indica la estructura local revisada. Los campos anteriores que aparecen debajo se conservan como referencia para reorganizar el inventario; SAP es independiente.</p>';
        echo '<a href="organizar_ubicaciones.php?tipo='.rawurlencode($tipo).'&amp;id='.$id.'">Consultar'.(($_SESSION['rol']??'')==='admin'?' / reorganizar':'').' en el editor visual</a>';
    }catch(PDOException $e){echo '<p>Pendiente de preparar la separación de ubicaciones en este servidor.</p>';}
    echo '</section>';
}
function uaSapFicha(PDO $pdo,string $tipo,int $id): ?array {
    try {$u=uaEstado($pdo,$tipo,$id);if(!(int)$u['sap_revisada']||$u['sap_codigo']===null)return null;$s=$pdo->prepare('SELECT s.codigo,s.denominacion,s.codigo_superior,p.denominacion superior FROM ubicaciones_tecnicas_sap s LEFT JOIN ubicaciones_tecnicas_sap p ON p.codigo=s.codigo_superior WHERE s.codigo=?');$s->execute([$u['sap_codigo']]);return $s->fetch(PDO::FETCH_ASSOC)?:null;}catch(PDOException $e){return null;}
}

function uaDesglosarUbicacion(array $nodos,$id): array {
    $map=array_column($nodos,null,'id');$r=['departamento'=>null,'seccion'=>null];$vistos=[];
    while($id!==null&&isset($map[$id])&&!isset($vistos[$id])){$vistos[$id]=true;$n=$map[$id];$nivel=$n['nivel']??'ubicacion';if(array_key_exists($nivel,$r)&&$r[$nivel]===null)$r[$nivel]=$n['nombre'];$id=$n['padre_id'];}
    return $r;
}
