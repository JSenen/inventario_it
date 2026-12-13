<?php
header('Cache-Control: no-store, private');
require_once __DIR__.'/asset_presentacion.php';
require_once __DIR__.'/materiales_servicio.php';
function mh($v): string {return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function materialToken(): string {return $_SESSION['material_csrf']??=bin2hex(random_bytes(32));}
function materialCsrf(): void {if (!is_string($_POST['csrf']??null)||!hash_equals(materialToken(),$_POST['csrf'])) {http_response_code(403);exit('La sesión del formulario ha caducado. Recarga la página.');}}
function materialBuscar(PDO $pdo,int $id): array {$s=$pdo->prepare('SELECT * FROM materiales WHERE id=?');$s->execute([$id]);$m=$s->fetch(PDO::FETCH_ASSOC);if (!$m) {http_response_code(404);exit('Material no encontrado.');}return $m;}
function materialEstado(array $m): string {return (int)$m['stock_actual']<=0?'Agotado':((int)$m['stock_actual']<=(int)$m['stock_minimo']?'Bajo mínimo':'Disponible');}
function materialBadge(array $m): string {$e=materialEstado($m);return '<span class="asset-state" data-state="'.($e==='Agotado'?'out':($e==='Bajo mínimo'?'warning':'ok')).'">'.$e.'</span>';}
function materialInicio(string $titulo,string $modo='view',array $errores=[]): void {global $pdo;require __DIR__.'/header.php';iniciarPresentacionActivo('material',$modo,$errores);echo '<div class="container-fluid py-3"><h1 class="h3">'.mh($titulo).'</h1>';if (!empty($_SESSION['material_flash'])) {echo '<div class="alert alert-info" role="status">'.mh($_SESSION['material_flash']).'</div>';unset($_SESSION['material_flash']);}}
function materialFin(): void {echo '</div>';cerrarPresentacionActivo();require __DIR__.'/footer.php';}
function materialCampo(string $nombre,string $label,$valor='',string $tipo='text',string $attrs=''): void {echo '<div class="col-md-6 mb-3"><label class="form-label" for="mat-'.mh($nombre).'">'.mh($label).'</label>';if ($tipo==='textarea') echo '<textarea class="form-control" rows="3" id="mat-'.mh($nombre).'" name="'.mh($nombre).'" '.$attrs.'>'.mh($valor).'</textarea>';else echo '<input class="form-control" id="mat-'.mh($nombre).'" name="'.mh($nombre).'" type="'.mh($tipo).'" value="'.mh($valor).'" '.$attrs.'>';echo '</div>';}
function materialErrores(array $errores): void {if ($errores) {echo '<div class="alert alert-danger" role="alert">';foreach ($errores as $e) echo '<p class="mb-1">'.mh($e).'</p>';echo '</div>';}}
