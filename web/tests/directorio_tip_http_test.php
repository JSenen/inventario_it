<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/directorio_tip.php';
$stmt = $pdo->prepare('SELECT id FROM usuarios WHERE UPPER(TRIM(tip))=?');
$stmt->execute([strtoupper((string)($argv[1] ?? ''))]);
$id = (int)$stmt->fetchColumn();
if (!$id || !puedeDirectorioTip($pdo, $id)) throw new RuntimeException('Indica una cuenta ya autorizada para la prueba HTTP.');
function solicitarTip(string $ruta, ?string $cookie = null, ?string $post = null): array {
    $cabeceras = $cookie ? 'Cookie: PHPSESSID='.$cookie."\r\n" : '';
    if ($post !== null) $cabeceras .= "Content-Type: application/x-www-form-urlencoded\r\n";
    $contexto = stream_context_create(['http'=>['method'=>$post === null ? 'GET' : 'POST','header'=>$cabeceras,'content'=>$post ?? '', 'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $cuerpo = file_get_contents('http://127.0.0.1/'.$ruta, false, $contexto);
    preg_match('/\s(\d{3})\s/', $http_response_header[0], $codigo);
    return [(int)$codigo[1], $cuerpo, $http_response_header];
}
function comprobarHttpTip(bool $valor, string $mensaje): void { if (!$valor) throw new RuntimeException($mensaje); }
$sesiones = [];
try {
    foreach (['ordinaria'=>2147483647, 'privada'=>$id] as $tipo=>$uid) {
        $sid = bin2hex(random_bytes(24));
        session_id($sid);
        session_start();
        $_SESSION = ['usuario_id'=>$uid, 'rol'=>'admin','tip'=>'PRUEBA-LOCAL'];
        session_write_close();
        $sesiones[$tipo] = $sid;
    }
    [$codigo] = solicitarTip('directorio_tip.php');
    comprobarHttpTip($codigo === 302, 'Acceso anónimo no redirigido');
    foreach (['directorio_tip.php','directorio_tip.php?tip=TEST-01','admin_datos.php?tab=sql','usuario_editar.php?id='.$id,'usuario_borrar.php?id='.$id] as $ruta) {
        [$codigo, $cuerpo] = solicitarTip($ruta, $sesiones['ordinaria']);
        comprobarHttpTip($codigo === 403, 'Ruta no protegida: '.$ruta);
        comprobarHttpTip(!str_contains($cuerpo, 'name="nombre"'), 'Formulario privado expuesto');
    }
    [$codigo,$cuerpo] = solicitarTip('directorio_tip.php', $sesiones['privada']);
    comprobarHttpTip($codigo === 200 && str_contains($cuerpo, 'Listado por TIP') && str_contains($cuerpo, 'Orden ascendente por TIP'), 'No se muestra listado inicial');
    [$codigo,$cuerpo,$cabeceras] = solicitarTip('directorio_tip.php?nuevo=1', $sesiones['privada']);
    comprobarHttpTip($codigo === 200 && str_contains($cuerpo,'Nueva ficha personal'), 'Formulario privado no accesible al superusuario');
    comprobarHttpTip((bool)array_filter($cabeceras, fn($h)=>stripos($h,'Cache-Control:')===0 && str_contains($h,'no-store')), 'Falta no-store');
    comprobarHttpTip(str_contains($cuerpo, 'name="movil"') && str_contains($cuerpo, 'name="extension"'), 'Faltan campos de contacto privado');
    [$codigo,$cuerpo] = solicitarTip('mi_cuenta.php', $sesiones['privada']);
    comprobarHttpTip($codigo === 200 && str_contains($cuerpo, 'Cambiar mi contraseña'), 'No hay cambio de contraseña propio');
    [$codigo,$cuerpo] = solicitarTip('usuario_editar.php?id='.$id, $sesiones['privada']);
    comprobarHttpTip($codigo === 200 && str_contains($cuerpo, 'name="superusuario"'), 'No hay gestión de superusuarios');
    [$codigo] = solicitarTip('mi_cuenta.php', $sesiones['privada'], 'actual=x&nueva=NuevaClave123&confirmacion=NuevaClave123');
    comprobarHttpTip($codigo === 403, 'Cambio de contraseña sin CSRF admitido');
    [$codigo] = solicitarTip('directorio_tip.php', $sesiones['privada'], 'accion=guardar&tip=TEST-01');
    comprobarHttpTip($codigo === 403, 'POST sin CSRF admitido');
    foreach (['departamento_nuevo.php','secciones_nuevo.php'] as $ruta) {
        [$codigo,$cuerpo] = solicitarTip($ruta, $sesiones['privada']);
        comprobarHttpTip($codigo === 200 && str_contains($cuerpo, 'name="extension"') && str_contains($cuerpo, 'name="correo"'), 'Faltan datos de contacto en '.$ruta);
    }
    [$codigo,$cuerpo] = solicitarTip('ubicaciones_sap_revision.php', $sesiones['privada']);
    comprobarHttpTip($codigo === 200 && str_contains($cuerpo, 'id="extension-rama"'), 'Falta editor de extensión por rama');
    [$codigo] = solicitarTip('tools/directorio_tip_acceso.php?tip=TEST-01');
    comprobarHttpTip($codigo === 404, 'Concesión de permisos disponible por web');
} finally {
    foreach ($sesiones as $sid) { session_id($sid); session_start(); $_SESSION=[]; session_destroy(); }
}
echo "OK HTTP: anónimo, admin, superusuario, consola SQL, protección de cuenta, CSRF, caché y CLI inaccesible por web\n";
