<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Renderizado aislado: PDO se sustituye por dobles sin conexión y se omiten auth/config.
require_once __DIR__.'/../includes/seguridad.php';
require_once __DIR__.'/../includes/averias_ui.php';
$uri=$argv[1] ?? '/averias_list.php'; $ruta=parse_url($uri,PHP_URL_PATH); $archivo=basename($ruta);
if (!in_array($archivo,['averias_list.php','averia_ver.php','averia_cerrar.php','averia_nueva.php','averia_parte.php'],true)) throw new RuntimeException('Fixture no válido.');
parse_str(parse_url($uri,PHP_URL_QUERY) ?? '',$_GET);
$_POST=[]; $_SESSION=['usuario_id'=>1,'rol'=>$argv[2] ?? 'admin','tip'=>'FICTICIO','inventario_csrf'=>'TOKEN-FICTICIO','averias_contexto'=>'averias_list.php?equipo_id=42&estado=TODAS'];
$_SERVER['REQUEST_METHOD']='GET'; $_SERVER['PHP_SELF']=$ruta;
$cerrada=($_GET['fixture_estado'] ?? '')==='CERRADA';
$avFixture=['id'=>7,'equipo_id'=>42,'tipo_averia'=>'Fallo <b>ficticio</b>','descripcion'=>'No arranca. Prueba ficticia.','num_asunto'=>'RAU-FICTICIO','empresa_ext'=>'Taller ficticio','fecha_creacion'=>'2026-01-01 10:00:00','fecha_cierre'=>$cerrada?'2026-01-05 11:00:00':null,'solucion_aplicada'=>$cerrada?'Sustituida la fuente de alimentación.':null,'estado'=>$cerrada?'CERRADA':'ABIERTA','fase'=>$cerrada?'CERRADA':'EN_REPARACION','gestion'=>'EXTERNA','prioridad'=>'ALTA','responsable'=>'TIP-FICTICIA','proxima_revision'=>$cerrada?null:'2026-01-03','version'=>3,'actualizada_en'=>'2026-01-02 12:00:00','actualizada_por'=>'FICTICIO','etiqueta'=>'EQUIPO-FICTICIO','hostname'=>'PC-FICTICIO','numero_serie'=>'SERIE-FICTICIA','equipo_estado'=>$cerrada?'Almacén':'Averiado','equipo_tipo'=>'PC','marca'=>'Marca ficticia','modelo'=>'Modelo ficticio','equipo_imagen'=>null,'usuario_asignado'=>'TIP-FICTICIA','departamento'=>'Pruebas','ubicacion'=>'Sede ficticia','ip_principal'=>'198.51.100.10'];
class AvFixtureStatement extends PDOStatement {
    private int $indice=0;
    public function __construct(private array $filas) {}
    public function execute(?array $params=null): bool { return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed { return $this->filas[$this->indice++] ?? false; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->filas; }
    public function fetchColumn(int $column=0): mixed { $fila=$this->filas[$this->indice++] ?? null; return $fila ? array_values($fila)[$column] : false; }
}
class AvFixturePDO extends PDO {
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        global $avFixture;
        if (str_contains($query,'SUM(')) $filas=[['abiertas'=>1,'cerradas'=>0,'vencidas'=>1,'sin_responsable'=>0]];
        elseif (str_contains($query,'COUNT(*)')) $filas=[['total'=>1]];
        elseif (str_contains($query,'FROM usuarios')) $filas=[['rol'=>'admin']];
        elseif (str_contains($query,'FROM averias_actuaciones')) $filas=[['id'=>1,'averia_id'=>7,'tipo'=>'ACTUACION','texto'=>'Se comprueba la alimentación. <script>window.falloXss=true</script>','autor'=>'FICTICIO','fecha'=>'2026-01-02 12:00:00','cambios'=>json_encode(['fase'=>['antes'=>'ABIERTA','despues'=>'EN_REPARACION']])]];
        elseif (str_contains($query,'FROM averias WHERE equipo_id')) $filas=[];
        elseif (str_contains($query,'FROM equipos')) $filas=[['id'=>42,'etiqueta'=>'EQUIPO-FICTICIO','hostname'=>'PC-FICTICIO','numero_serie'=>'SERIE-FICTICIA','estado'=>'Activo','averia_abierta'=>null]];
        elseif (str_contains($query,'FROM averias a')) $filas=[$avFixture];
        else $filas=[];
        return new AvFixtureStatement($filas);
    }
}
$pdo=new AvFixturePDO();
$codigo=file_get_contents(__DIR__.'/../'.$archivo);
foreach (['auth.php','config.php','includes/averias_ui.php','includes/header.php','includes/footer.php'] as $omitido) $codigo=str_replace("require_once __DIR__.'/".$omitido."';",'',$codigo);
$codigo=str_replace('ensureAveriasSchema($pdo);','',$codigo);
ob_start('inventarioProtegerFormularios');
if ($archivo!=='averia_parte.php') echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="inventario-user" content="FICTICIO"><meta name="inventario-csrf" content="TOKEN-FICTICIO"><link rel="stylesheet" href="vendor/bootstrap/css/bootstrap.min.css"><script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script><script src="assets/js/seguridad.js"></script></head><body><div class="container app-main">';
eval('?>'.$codigo);
if ($archivo!=='averia_parte.php') echo '</div><script src="assets/js/app_popups.js"></script></body></html>';
ob_end_flush();
