<?php

/** Solo preparación explícita; nunca realiza DDL dentro de una operación de negocio. */
function ensureActividadLogsSchema(PDO $pdo): void
{
    if ($pdo->inTransaction()) throw new LogicException('Prepara el esquema de auditoría antes de iniciar la transacción.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS actividad_logs (
        id INT AUTO_INCREMENT PRIMARY KEY, usuario_tip VARCHAR(20) NOT NULL, accion VARCHAR(255) NOT NULL,
        modulo VARCHAR(80) DEFAULT NULL, nivel VARCHAR(20) NOT NULL DEFAULT 'INFO', detalles TEXT,
        ip VARCHAR(45), ruta VARCHAR(255), metodo VARCHAR(10), user_agent VARCHAR(255),
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columnas = $pdo->query('SHOW COLUMNS FROM actividad_logs')->fetchAll(PDO::FETCH_COLUMN);
    $clasificar = !in_array('visibilidad',$columnas,true);
    foreach (['modulo'=>'VARCHAR(80)', 'nivel'=>"VARCHAR(20) DEFAULT 'INFO'", 'ruta'=>'VARCHAR(255)', 'metodo'=>'VARCHAR(10)', 'user_agent'=>'VARCHAR(255)',
        'usuario_id'=>'INT', 'entidad'=>'VARCHAR(60)', 'entidad_id'=>'VARCHAR(100)', 'cambios'=>'LONGTEXT', 'solicitud_id'=>'CHAR(32)', 'visibilidad'=>"VARCHAR(12) NOT NULL DEFAULT 'operacion'"] as $nombre=>$tipo) {
        if (!in_array($nombre,$columnas,true)) $pdo->exec("ALTER TABLE actividad_logs ADD COLUMN $nombre $tipo");
    }
    $indices=$pdo->query('SHOW INDEX FROM actividad_logs')->fetchAll(PDO::FETCH_ASSOC);
    $nombres=array_column($indices,'Key_name');
    foreach (['idx_logs_periodo'=>'visibilidad, creado_en, id','idx_logs_actor'=>'usuario_tip, creado_en, id','idx_logs_objeto'=>'entidad, entidad_id, creado_en','idx_logs_solicitud'=>'solicitud_id'] as $nombre=>$campos) {
        if (!in_array($nombre,$nombres,true)) $pdo->exec("CREATE INDEX $nombre ON actividad_logs ($campos)");
    }
    // Clasifica eventos antiguos sin alterar su acción, contenido ni fecha.
    if ($clasificar) $pdo->exec("UPDATE actividad_logs SET visibilidad='seguridad' WHERE visibilidad='operacion' AND (nivel='SECURITY' OR modulo IN ('AUTH','CUENTAS','DIRECTORIO') OR accion IN ('LOGIN_OK','LOGIN_FALLIDO','LOGOUT','CLAVE_CAMBIADA','CLAVE_RESTABLECIDA','CUENTA_CREADA','CUENTA_EDITADA','CUENTA_ELIMINADA'))");
}

function logsTexto($valor, int $maximo): string
{
    $valor=is_scalar($valor) ? (string)$valor : '';
    if (!preg_match('//u',$valor)) $valor=preg_replace('/[^\x20-\x7e]/','?', $valor);
    $valor=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',' ', $valor);
    preg_match('/\A.{0,'.$maximo.'}/us',$valor,$m);
    return $m[0] ?? '';
}

function logsSolicitudId(): string { static $id; return $id ??= bin2hex(random_bytes(16)); }

function logsClaveSensible(string $clave): bool
{
    return (bool)preg_match('/password|passwd|hash|clave|contrase|token|secret|csrf|cookie|authorization|session|firma|(?:^|_)(?:pin|puk|nombre|apellidos|correo|email|movil|telefono_personal|usuario_asignado|usuario_destino|tecnico|notas|observaciones|descripcion)(?:$|_)/iu',$clave);
}

function logsSanearTexto(string $texto): string
{
    $texto=logsTexto($texto,12000);
    $json=json_decode($texto,true);
    if (is_array($json)) return json_encode(logsSanearDatos($json),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    $claves='password_hash|password|passwd|clave|contraseña|token|csrf|secret|session_id|PHPSESSID|firma_token|pin|puk|movil|apellidos|correo|email';
    $texto=preg_replace('/((?:'.$claves.')\s*["\x27]?\s*[:=]\s*)(["\x27]).*?\2/isu','$1[PROTEGIDO]',$texto);

    $texto=preg_replace('/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i','[CORREO PROTEGIDO]',$texto);
    $texto=preg_replace('/\bBearer\s+[^\s,;]+/i','Bearer [PROTEGIDO]',$texto);
    $texto=preg_replace('/((?:password|passwd|password_hash|clave|contraseña|token|csrf|secret|session_id|PHPSESSID|firma_token|pin|puk|movil)\s*["\x27]?\s*[:=]\s*["\x27]?)[^,;&\r\n"\x27]+/iu','$1[PROTEGIDO]',$texto);
    return $texto;
}

function logsSanearDatos(array $datos, int $nivel=0): array
{
    if ($nivel>5) return ['resumen'=>'[LÍMITE]'];
    $resultado=[];
    foreach (array_slice($datos,0,100,true) as $clave=>$valor) {
        if ((string)$clave==='usuario_asignado' && is_array($valor)) {
            $resultado[$clave]=[];
            foreach ($valor as $lado=>$tip) $resultado[$clave][$lado]=$tip===null || $tip==='' || $tip==='VARIOS' || (is_string($tip)&&preg_match('/\A[A-Z][0-9]{5}[A-Z]\z/i',$tip)) ? $tip : '[PROTEGIDO]';
        } elseif (logsClaveSensible((string)$clave)) $resultado[$clave]='[PROTEGIDO]';
        elseif (is_array($valor)) $resultado[$clave]=logsSanearDatos($valor,$nivel+1);
        elseif (is_string($valor)) $resultado[$clave]=logsSanearTexto($valor);
        elseif (is_scalar($valor) || $valor===null) $resultado[$clave]=$valor;
    }
    return $resultado;
}

function logsRutaSegura($ruta): ?string
{
    if (!is_string($ruta) || $ruta==='') return null;
    $partes=parse_url($ruta); if ($partes===false) return null;
    $salida=logsSanearTexto(rawurldecode($partes['path'] ?? '/'));
    parse_str($partes['query'] ?? '',$parametros);
    $permitidos=[];
    foreach (['id','equipo_id','telefono_id','sim_id','tipo','tab','accion','page','pagina'] as $clave) {
        if (isset($parametros[$clave]) && is_string($parametros[$clave]) && preg_match('/\A[a-zA-Z0-9_-]{1,60}\z/',$parametros[$clave])) $permitidos[$clave]=$parametros[$clave];
    }
    if ($permitidos) $salida.='?'.http_build_query($permitidos);
    return logsTexto($salida,255);
}

/** Inserción sin DDL. En transacción falla de forma estricta; fuera deja respaldo técnico. */
function logActividad(PDO $pdo, string $accion, string $detalles='', array $context=[]): bool
{
    $nivel=strtoupper(logsTexto($context['nivel'] ?? 'INFO',20));
    if (!in_array($nivel,['INFO','WARN','ERROR','SECURITY'],true)) $nivel='INFO';
    $modulo=logsTexto($context['modulo'] ?? strtoupper(pathinfo($_SERVER['SCRIPT_NAME'] ?? '',PATHINFO_FILENAME)),80) ?: 'GENERAL';
    $seguridad=$nivel==='SECURITY' || in_array(strtoupper($modulo),['AUTH','CUENTAS','DIRECTORIO'],true) || preg_match('/\A(?:LOGIN_|LOGOUT$|CUENTA_|CLAVE_|CSRF_|SUPER_)/i',$accion);
    $tip=logsTexto($_SESSION['tip'] ?? 'DESCONOCIDO',20);
    if (!preg_match('/\A[A-Z0-9_-]{1,20}\z/i',$tip)) $tip='NO_VALIDO';
    $registro=['u'=>$tip, 'a'=>logsTexto($accion,255), 'm'=>$modulo, 'n'=>$nivel, 'd'=>logsSanearTexto($detalles),
        'ip'=>filter_var($_SERVER['REMOTE_ADDR'] ?? '',FILTER_VALIDATE_IP) ?: null,
        'r'=>logsRutaSegura($context['ruta'] ?? ($_SERVER['REQUEST_URI'] ?? null)), 'me'=>logsTexto($context['metodo'] ?? ($_SERVER['REQUEST_METHOD'] ?? ''),10),
        'ua'=>logsTexto(logsSanearTexto((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),255),
        'uid'=>isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null,
        'ent'=>logsTexto($context['entidad'] ?? '',60) ?: null, 'eid'=>logsTexto($context['entidad_id'] ?? '',100) ?: null,
        'c'=>isset($context['cambios']) && is_array($context['cambios']) ? json_encode(logsSanearDatos($context['cambios']),JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) : null,
        'sid'=>logsSolicitudId(), 'v'=>$seguridad ? 'seguridad' : 'operacion'];
    try {
        $stmt=$pdo->prepare('INSERT INTO actividad_logs (usuario_tip,accion,modulo,nivel,detalles,ip,ruta,metodo,user_agent,usuario_id,entidad,entidad_id,cambios,solicitud_id,visibilidad) VALUES (:u,:a,:m,:n,:d,:ip,:r,:me,:ua,:uid,:ent,:eid,:c,:sid,:v)');
        $stmt->execute($registro); return true;
    } catch (Throwable $e) {
        // No vuelca SQL, contraseñas ni excepciones originales al respaldo.
        error_log('AUDITORIA_RESPALDO '.json_encode($registro,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE));
        if ($pdo->inTransaction() || ($context['critico'] ?? false)) throw new RuntimeException('No se pudo registrar la auditoría. La operación se ha cancelado; comprueba el esquema y la conexión de logs.',0,$e);
        return false;
    }
}

function logCambioActividad(PDO $pdo, string $accion, string $entidad, $id, array $antes, array $despues, array $campos, array $context=[]): bool
{
    $cambios=[];
    foreach ($campos as $campo) {
        $anterior=$antes[$campo] ?? null; $nuevo=$despues[$campo] ?? null;
        if ((string)$anterior !== (string)$nuevo) $cambios[$campo]=['antes'=>$anterior,'despues'=>$nuevo];
    }
    return logActividad($pdo,$accion,$cambios ? 'Campos modificados: '.implode(', ',array_keys($cambios)) : 'Operación registrada sin cambios en los campos auditables.',
        array_merge($context,['entidad'=>$entidad,'entidad_id'=>(string)$id,'cambios'=>$cambios]));
}

/** Datos antiguos también se ocultan al consultar o exportar. No reescribe el histórico. */
function logsRegistroSeguro(array $fila): array
{
    $fila['detalles']=logsSanearTexto((string)($fila['detalles'] ?? ''));
    $fila['ruta']=logsRutaSegura($fila['ruta'] ?? null);
    $fila['user_agent']=logsSanearTexto((string)($fila['user_agent'] ?? ''));
    if (!empty($fila['cambios'])) {
        $c=json_decode($fila['cambios'],true);
        $fila['cambios']=is_array($c) ? json_encode(logsSanearDatos($c),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE) : '[NO DISPONIBLE]';
    }
    return $fila;
}

function camposAuditoria(string $tabla): array
{
    $campos=[
        'equipos'=>['tipo','etiqueta','numero_alfil','hostname','marca','modelo','numero_serie','estado','ubicacion','departamento','seccion_id','usuario_asignado','notas'],
        'telefonos'=>['etiqueta','numero_alfil','marca','modelo','numero_serie','estado','ubicacion','departamento','seccion','usuario_asignado','observaciones'],
        'sims'=>['etiqueta','numero_corto','operador','estado','observaciones'],
        'departamentos'=>['nombre','descripcion','correo','extension'], 'secciones'=>['nombre','descripcion','correo','extension'],
        'ubicaciones'=>['nombre','descripcion','ubicacion_tecnica_sap'], 'redes'=>['nombre','direccion_red','mascara','gateway','vlan'],
        'materiales'=>['numero_alfil','referencia','categoria','unidad','stock_actual','stock_minimo','ubicacion','coste_unitario','notas'],
        'ips_equipos'=>['red_id','ip','equipo_id','mac','estado','es_principal'],
        'usuarios'=>['tip','rol']
    ];
    if (!isset($campos[$tabla])) throw new InvalidArgumentException('Entidad de auditoría no válida.');
    return $campos[$tabla];
}

function filaAuditoria(PDO $pdo,string $tabla,int $id,bool $bloquear=false): array
{
    $campos=camposAuditoria($tabla);
    // Solo selecciona columnas auditables existentes; admite instalaciones antiguas.
    $columnas=$pdo->query("SHOW COLUMNS FROM $tabla")->fetchAll(PDO::FETCH_COLUMN);
    $campos=array_values(array_intersect($campos,$columnas));
    $stmt=$pdo->prepare('SELECT '.implode(',',$campos)." FROM $tabla WHERE id=?".($bloquear?' FOR UPDATE':''));$stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function auditarFilaActual(PDO $pdo,string $accion,string $tabla,int $id,array $antes): void
{
    $despues=filaAuditoria($pdo,$tabla,$id);
    // Los nombres de unidades son datos organizativos, no nombres de personas.
    $renombre=['departamentos'=>'departamento','secciones'=>'seccion','ubicaciones'=>'ubicacion','redes'=>'red'];
    if (isset($renombre[$tabla])) foreach (['antes','despues'] as $cual) {
        if (array_key_exists('nombre',${$cual})) { ${$cual}[$renombre[$tabla]]=${$cual}['nombre'];unset(${$cual}['nombre']); }
    }
    $campos=array_unique(array_merge(array_keys($antes),array_keys($despues)));
    // Los campos libres se comparan aquí y se ocultan por clave antes de persistir.
    logCambioActividad($pdo,$accion,$tabla,$id,$antes,$despues,$campos,['modulo'=>$tabla==='usuarios'?'CUENTAS':strtoupper($tabla)]);
}

function ejecutarCatalogoAuditado(PDO $pdo,string $tabla,?int $id,string $sql,array $parametros,string $accion): int
{
    $propia=!$pdo->inTransaction();if ($propia) $pdo->beginTransaction();
    try {
        $antes=$id?filaAuditoria($pdo,$tabla,$id,true):[];
        $stmt=$pdo->prepare($sql);$stmt->execute($parametros);
        $id??=(int)$pdo->lastInsertId();
        auditarFilaActual($pdo,$accion,$tabla,$id,$antes);
        if ($propia) $pdo->commit();return $id;
    } catch (Throwable $e) { if ($propia&&$pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
