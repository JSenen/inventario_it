<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../includes/seguridad.php';
function stCheck($v,$msg){if(!$v)throw new RuntimeException($msg);}
$_SESSION=[];$_POST=[];$_SERVER=[];
$token=inventarioCsrf();stCheck(strlen($token)===64&&inventarioCsrf()===$token,'Token de sesión inestable');
stCheck(!inventarioTokenValido('equipo_borrar.php'),'Formulario vacío admitido');
$_POST=['_csrf'=>[]];stCheck(!inventarioTokenValido('equipo_borrar.php'),'Token de tipo incorrecto admitido');
$_POST=['_csrf'=>$token];stCheck(inventarioTokenValido('equipo_borrar.php'),'Token común rechazado');
$_POST=[];$_SERVER['HTTP_X_INVENTARIO_CSRF']=$token;stCheck(inventarioTokenValido('ip_reservar.php'),'Token de AJAX rechazado');
$_SERVER=[];$_SESSION['usuarios_csrf']='TOKEN-CUENTAS';$_POST=['csrf'=>'TOKEN-CUENTAS'];
stCheck(inventarioTokenValido('usuario_editar.php')&&!inventarioTokenValido('equipo_borrar.php'),'Token de módulo aceptado fuera de su ruta');
$script='<script>const html=\'<form method="post">\';</script>';
stCheck(inventarioProtegerFormularios($script)===$script,'Se modifica código JavaScript');
$html=inventarioProtegerFormularios('<form method="post" action="equipo_borrar.php"><button>Guardar</button></form><form method="get"></form>');
stCheck(substr_count($html,'name="_csrf"')===1&&str_contains($html,$token),'Formulario sin JS no protegido');
stCheck(str_contains(inventarioProtegerFormularios('<form method="post" action=""></form>'),'name="_csrf"'),'Acción vacía sin token');
foreach(['https://otro.test','//otro.test','&#47;&#47;otro.test'] as $url){$html='<form method="post" action="'.$url.'"></form>';stCheck(inventarioProtegerFormularios($html)===$html,'Token enviado a formulario externo');}
stCheck(!str_contains(inventarioProtegerFormularios('<form method=post action=https://otro.test></form>'),'name="_csrf"'),'Token filtrado por acción sin comillas');
echo "OK: tokens de sesión, formularios sin JS, AJAX, aislamiento entre módulos y formularios externos.\n";
