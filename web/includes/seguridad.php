<?php
/** Política común para las rutas del inventario. Los módulos privados añaden sus permisos. */
function inventarioCsrf(): string
{
    return $_SESSION['inventario_csrf'] ??= bin2hex(random_bytes(32));
}

function inventarioError(int $codigo, string $mensaje): never
{
    if ($codigo===403) {
        global $pdo;
        if (isset($pdo) && $pdo instanceof PDO) {
            require_once __DIR__.'/logger.php';
            logActividad($pdo,'OPERACION_RECHAZADA',$mensaje,['modulo'=>'AUTH','nivel'=>'SECURITY']);
        }
    }
    http_response_code($codigo);
    header('Cache-Control: no-store, private');
    $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
        || str_ends_with(basename($_SERVER['SCRIPT_NAME'] ?? ''), '_api.php');
    if ($json) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error'=>$mensaje]); }
    else { header('Content-Type: text/plain; charset=utf-8'); echo $mensaje; }
    exit;
}

function inventarioExigirAdmin(PDO $pdo): void
{
    if (($_SESSION['rol'] ?? '') !== 'admin') inventarioError(403, 'Solo un administrador puede realizar esta operación.');
    $s = $pdo->prepare('SELECT rol FROM usuarios WHERE id=?');
    $s->execute([(int)($_SESSION['usuario_id'] ?? 0)]);
    $rol = $s->fetchColumn();
    if ($rol !== 'admin') inventarioError(403, 'Solo un administrador puede realizar esta operación.');
    $_SESSION['rol'] = $rol;
}

function inventarioTokenValido(string $ruta): bool
{
    $token = $_SERVER['HTTP_X_INVENTARIO_CSRF'] ?? $_POST['_csrf'] ?? null;
    if (is_string($token) && hash_equals(inventarioCsrf(), $token)) return true;
    // Los formularios recientes conservan su token propio, ligado a su ruta.
    $tokens = [
        'mi_cuenta.php'=>'mi_cuenta_csrf', 'directorio_tip.php'=>'directorio_tip_csrf',
        'usuario_nuevo.php'=>'usuarios_csrf', 'usuario_editar.php'=>'usuarios_csrf', 'usuario_borrar.php'=>'usuarios_csrf',
        'admin_datos.php'=>'datos_csrf', 'logs_mantenimiento.php'=>'logs_csrf',
        'departamento_nuevo.php'=>'contactos_catalogos_csrf', 'departamento_editar.php'=>'contactos_catalogos_csrf',
        'secciones_nuevo.php'=>'contactos_catalogos_csrf', 'secciones_editar.php'=>'contactos_catalogos_csrf',
        'departamentos_secciones.php'=>'secciones_departamento_csrf', 'equipos_rama.php'=>'mover_equipos_csrf',
        'traslados_sap.php'=>'traslados_sap_csrf', 'material_editar.php'=>'material_csrf',
        'material_nuevo.php'=>'material_csrf', 'material_movimiento.php'=>'material_csrf', 'material_sacar1.php'=>'material_csrf',
        'organizar_ubicaciones_api.php'=>'ua_csrf', 'plano_red_api.php'=>'plano_red_csrf',
    ];
    $clave = $tokens[$ruta] ?? null;
    if (!$clave || empty($_SESSION[$clave])) return false;
    $token = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if ($ruta === 'organizar_ubicaciones_api.php') {
        $datos = json_decode(file_get_contents('php://input'), true);
        $token = is_array($datos) ? ($datos['csrf'] ?? null) : null;
    }
    return is_string($token) && hash_equals($_SESSION[$clave], $token);
}

function inventarioProtegerPeticion(): void
{
    $ruta = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($metodo, ['GET','HEAD','POST'], true)) { header('Allow: GET, HEAD, POST'); inventarioError(405, 'Método no permitido.'); }
    $acciones = ['equipo_borrar.php','monitor_desvincular.php','sim_liberar.php','ubicacion_borrar.php','tipo_borrar.php','servicio_borrar.php'];
    $formularioGestion = (bool)preg_match('/\A(?:equipo|telefonos|sims|material|usuario|tipo|servicio|ubicacion|departamento|secciones)_(?:nuevo|editar)\.php\z/', $ruta)
        || in_array($ruta,['equipo_renovar.php','telefono_renovar.php','averia_cerrar.php','material_movimiento.php'],true);
    if ($metodo !== 'POST' && !in_array($ruta, $acciones, true) && !$formularioGestion) return;
    global $pdo;
    require_once __DIR__.'/../config.php';
    // Las consultas de tabla y el cambio de contraseña propia no requieren administrar inventario.
    if (!in_array($ruta, ['equipos_data.php','mi_cuenta.php'], true)) inventarioExigirAdmin($pdo);
    if ($metodo !== 'POST') {
        if ($formularioGestion) return;
        if ($metodo === 'HEAD') { header('Allow: POST'); inventarioError(405, 'La operación requiere POST.'); }
        // Compatibilidad con enlaces guardados: GET solo muestra la confirmación, nunca modifica.
        require __DIR__.'/../includes/header.php';
        $titulos=['equipo_borrar.php'=>'eliminar equipo','monitor_desvincular.php'=>'enviar monitor a Almacén','sim_liberar.php'=>'liberar SIM','ubicacion_borrar.php'=>'eliminar ubicación del catálogo','tipo_borrar.php'=>'eliminar tipo de equipo','servicio_borrar.php'=>'eliminar servicio'];
        echo '<main class="container py-4"><h1 class="h4">Confirmar operación: '.htmlspecialchars($titulos[$ruta]).'</h1><p>La operación todavía no se ha realizado.</p><dl>';
        foreach (['id'=>'Registro','sim_id'=>'SIM','telefono_id'=>'Teléfono','pc'=>'Equipo de origen'] as $campo=>$label) if(is_string($_GET[$campo]??null))echo '<dt>'.$label.'</dt><dd>'.htmlspecialchars(substr($_GET[$campo],0,40),ENT_QUOTES).'</dd>';
        echo '</dl>';
        if($ruta==='monitor_desvincular.php')echo '<p>Se desvinculará del PC y pasará a Almacén. Su ubicación física quedará pendiente de revisar y SAP se conservará.</p>';
        echo '<form method="post">';
        foreach ($_GET as $nombre=>$valor) if (is_string($valor) && $nombre !== '_csrf') echo '<input type="hidden" name="'.htmlspecialchars($nombre, ENT_QUOTES).'" value="'.htmlspecialchars($valor, ENT_QUOTES).'">';
        echo '<button class="btn btn-danger" type="submit">Confirmar operación</button> <a class="btn btn-outline-secondary" href="index.php">Cancelar</a></form></main>';
        require __DIR__.'/../includes/footer.php';
        exit;
    }
    if (!inventarioTokenValido($ruta)) inventarioError(403, 'Formulario caducado o no válido. Recarga la página y vuelve a intentarlo.');
}

/** Añade el token a formularios HTML, también sin JavaScript. No se aplica a descargas. */
function inventarioProtegerFormularios(string $html): string
{
    return preg_replace_callback('/<script\b[^>]*>.*?<\/script\s*>|<form\b[^>]*>/is', static function ($m) {
        $tag = $m[0];
        if (stripos($tag,'<script')===0) return $tag;
        if (!preg_match('/\bmethod\s*=\s*["\x27]?post\b/i', $tag)) return $tag;
        if (preg_match('/\baction\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))/i',$tag,$accion)) {
            $url=html_entity_decode(($accion[1]??'')!==''?$accion[1]:(($accion[2]??'')!==''?$accion[2]:($accion[3]??'')),ENT_QUOTES|ENT_HTML5,'UTF-8');
            if (preg_match('/\A\s*(?:[a-z][a-z0-9+.-]*:|\/\/)/i',$url)) return $tag;
        }
        return $tag.'<input type="hidden" name="_csrf" value="'.htmlspecialchars(inventarioCsrf(), ENT_QUOTES).'">';
    }, $html);
}
