<?php
require_once __DIR__ . '/logger.php';

/** Preparación aditiva; nunca ejecutar DDL dentro de una operación de negocio. */
function ensureAveriasSchema(PDO $pdo): void
{
    static $ready;
    $ready ??= new WeakMap();
    if (isset($ready[$pdo])) return;
    if ($pdo->inTransaction()) throw new LogicException('Prepara el seguimiento de averías antes de iniciar la transacción.');
    $columnas=$pdo->query('SHOW COLUMNS FROM averias')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['fecha_cierre'=>'DATETIME NULL','solucion_aplicada'=>'TEXT NULL'] as $columna=>$tipo) {
        if (!in_array($columna,$columnas,true)) $pdo->exec("ALTER TABLE averias ADD COLUMN $columna $tipo");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS averias_control (
        averia_id INT PRIMARY KEY,
        fase VARCHAR(20) NOT NULL DEFAULT 'ABIERTA',
        gestion VARCHAR(10) NOT NULL,
        prioridad VARCHAR(10) NOT NULL DEFAULT 'NORMAL',
        responsable VARCHAR(100) NOT NULL DEFAULT '',
        proxima_revision DATE NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        actualizada_por VARCHAR(100) NOT NULL DEFAULT '',
        INDEX idx_revision (proxima_revision), INDEX idx_responsable (responsable),
        FOREIGN KEY (averia_id) REFERENCES averias(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS averias_actuaciones (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        averia_id INT NOT NULL,
        tipo VARCHAR(30) NOT NULL,
        texto TEXT NOT NULL,
        autor VARCHAR(100) NOT NULL,
        fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        cambios LONGTEXT NULL,
        INDEX idx_averia_fecha (averia_id, fecha, id),
        FOREIGN KEY (averia_id) REFERENCES averias(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ready[$pdo] = true;
}

function avFases(): array { return ['ABIERTA'=>'Abierta', 'EN_REPARACION'=>'En reparación', 'PENDIENTE'=>'Pendiente de respuesta / material']; }
function avPrioridades(): array { return ['BAJA'=>'Baja', 'NORMAL'=>'Normal', 'ALTA'=>'Alta', 'URGENTE'=>'Urgente']; }
function avEstadosEquipo(): array { return ['CONSERVAR'=>'Conservar el estado actual', 'Activo'=>'Activo', 'Averiado'=>'Averiado · quedan otras reparaciones', 'Almacén'=>'Almacén', 'Baja'=>'Baja', 'Baja definitiva'=>'Baja definitiva']; }
function avH($valor): string { return htmlspecialchars(is_scalar($valor) ? (string)$valor : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function avFecha($valor, bool $hora = true): string
{
    if (!$valor || str_starts_with((string)$valor, '0000-')) return '—';
    $fecha = strtotime((string)$valor);
    return $fecha === false ? '—' : date($hora ? 'd/m/Y H:i' : 'd/m/Y', $fecha);
}
function avGestionHeredada(array $a): string
{
    if (!empty($a['gestion'])) return $a['gestion'];
    return trim((string)($a['num_asunto'] ?? '')) !== '' || (trim((string)($a['empresa_ext'] ?? '')) !== '' && !str_starts_with(strtoupper(trim($a['empresa_ext'])), 'GATI')) ? 'EXTERNA' : 'INTERNA';
}
function avTexto($valor, string $campo, int $max, bool $obligatorio = false): string
{
    if (!is_string($valor)) throw new InvalidArgumentException("El campo $campo no es válido.");
    $valor = trim($valor);
    if (($obligatorio && $valor === '') || mb_strlen($valor) > $max) throw new InvalidArgumentException("Revisa $campo: " . ($obligatorio ? 'es obligatorio y ' : '') . "admite hasta $max caracteres.");
    return $valor;
}
function avValidarDatos(array $d): array
{
    $v = [];
    foreach (['tipo_averia'=>[100,true], 'descripcion'=>[10000,false], 'num_asunto'=>[50,false], 'empresa_ext'=>[100,false], 'responsable'=>[100,false]] as $campo=>[$max,$obligatorio]) {
        $v[$campo] = avTexto($d[$campo] ?? '', $campo, $max, $obligatorio);
    }
    foreach (['fase'=>avFases(), 'prioridad'=>avPrioridades(), 'gestion'=>['INTERNA'=>'Interna','EXTERNA'=>'Externa']] as $campo=>$opciones) {
        $valor = $d[$campo] ?? ($campo === 'fase' ? 'ABIERTA' : ($campo === 'prioridad' ? 'NORMAL' : 'INTERNA'));
        if (!is_string($valor) || !isset($opciones[$valor])) throw new InvalidArgumentException("Selecciona un valor válido para $campo.");
        $v[$campo] = $valor;
    }
    $revision = avTexto($d['proxima_revision'] ?? '', 'próxima revisión', 10);
    if ($revision !== '') {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $revision);
        if (!$fecha || $fecha->format('Y-m-d') !== $revision || $revision < '1000-01-01') throw new InvalidArgumentException('La fecha de próxima revisión no es válida.');
    }
    $v['proxima_revision'] = $revision !== '' ? $revision : null;
    if ($v['gestion'] === 'INTERNA') $v['num_asunto'] = '';
    return $v;
}
function avSelect(): string
{
    return "SELECT a.*, c.fase, c.gestion, COALESCE(c.prioridad,'NORMAL') AS prioridad,
        COALESCE(c.responsable,'') AS responsable, c.proxima_revision, COALESCE(c.version,1) AS version,
        c.actualizada_en, c.actualizada_por, e.etiqueta, e.hostname, e.numero_serie, e.estado AS equipo_estado,
        e.tipo AS equipo_tipo, e.marca, e.modelo, e.imagen AS equipo_imagen, e.usuario_asignado, e.departamento, e.ubicacion,
        (SELECT MIN(ip.ip) FROM ips_equipos ip WHERE ip.equipo_id=e.id AND ip.es_principal=1) AS ip_principal
        FROM averias a JOIN equipos e ON e.id=a.equipo_id LEFT JOIN averias_control c ON c.averia_id=a.id";
}
function avObtener(PDO $pdo, int $id): ?array
{
    $s = $pdo->prepare(avSelect().' WHERE a.id=?'); $s->execute([$id]);
    $a = $s->fetch(PDO::FETCH_ASSOC);
    if (!$a) return null;
    $a['gestion'] = avGestionHeredada($a);
    $a['fase'] = $a['estado'] === 'CERRADA' ? 'CERRADA' : ($a['fase'] ?: 'ABIERTA');
    return $a;
}
function avActor(): string { return mb_substr((string)($_SESSION['tip'] ?? 'DESCONOCIDO'),0,100); }
function avEvento(PDO $pdo, int $id, string $tipo, string $texto, array $cambios = []): void
{
    $s = $pdo->prepare('INSERT INTO averias_actuaciones (averia_id,tipo,texto,autor,cambios) VALUES (?,?,?,?,?)');
    $s->execute([$id,$tipo,$texto,avActor(),$cambios ? json_encode($cambios,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null]);
    logActividad($pdo,'AVERIA_'.$tipo,'Movimiento registrado en GATI-'.$id,['modulo'=>'AVERIAS','entidad'=>'averias','entidad_id'=>(string)$id]);
}
function avControl(PDO $pdo, array $a): array
{
    $s = $pdo->prepare('INSERT IGNORE INTO averias_control (averia_id,gestion) VALUES (?,?)');
    $s->execute([(int)$a['id'],avGestionHeredada($a)]);
    $s = $pdo->prepare('SELECT * FROM averias_control WHERE averia_id=? FOR UPDATE'); $s->execute([(int)$a['id']]);
    return $s->fetch(PDO::FETCH_ASSOC);
}
/** Todas las operaciones bloquean primero el equipo, igual que su edición. */
function avBloquear(PDO $pdo, int $id, int $version): array
{
    $s = $pdo->prepare('SELECT equipo_id FROM averias WHERE id=?'); $s->execute([$id]); $equipo = (int)$s->fetchColumn();
    if (!$equipo) throw new InvalidArgumentException('La avería no existe.');
    $s = $pdo->prepare('SELECT * FROM equipos WHERE id=? FOR UPDATE'); $s->execute([$equipo]); $e = $s->fetch(PDO::FETCH_ASSOC);
    if (!$e) throw new InvalidArgumentException('El equipo ya no existe.');
    $s = $pdo->prepare('SELECT * FROM averias WHERE id=? FOR UPDATE'); $s->execute([$id]); $a = $s->fetch(PDO::FETCH_ASSOC);
    if (!$a || (int)$a['equipo_id'] !== $equipo) throw new InvalidArgumentException('La avería ha cambiado. Recarga la ficha.');
    $c = avControl($pdo,$a);
    if ($a['estado'] !== 'ABIERTA') throw new InvalidArgumentException('Esta avería ya está cerrada. No se ha guardado ningún cambio.');
    if ($version !== (int)$c['version']) throw new InvalidArgumentException('Otra persona ha actualizado esta avería. Recarga la ficha y revisa sus cambios antes de guardar.');
    return [$a,$c,$e];
}
function avActualizarControl(PDO $pdo, int $id, array $d): void
{
    $s = $pdo->prepare('UPDATE averias_control SET fase=?, gestion=?, prioridad=?, responsable=?, proxima_revision=?, version=version+1, actualizada_en=NOW(), actualizada_por=? WHERE averia_id=?');
    $s->execute([$d['fase'],$d['gestion'],$d['prioridad'],$d['responsable'],$d['proxima_revision'],avActor(),$id]);
}
function avTransaccion(PDO $pdo, callable $fn): mixed
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try { $resultado = $fn(); if ($propia) $pdo->commit(); return $resultado; }
    catch (Throwable $e) { if ($propia && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function avAbrir(PDO $pdo, int $equipo, array $datos): int
{
    $d = avValidarDatos($datos);
    return avTransaccion($pdo,function () use ($pdo,$equipo,$d) {
        $s=$pdo->prepare('SELECT * FROM equipos WHERE id=? FOR UPDATE'); $s->execute([$equipo]); $e=$s->fetch(PDO::FETCH_ASSOC);
        if (!$e) throw new InvalidArgumentException('Selecciona un equipo existente.');
        if (in_array($e['estado'],['Baja','Baja definitiva','Extraviado'],true)) throw new InvalidArgumentException('Revisa primero el estado del equipo: está de baja o extraviado.');
        $s=$pdo->prepare("SELECT id FROM averias WHERE equipo_id=? AND estado='ABIERTA' FOR UPDATE"); $s->execute([$equipo]);
        if ($s->fetchColumn()) throw new InvalidArgumentException('Este equipo ya tiene una avería abierta. Continúa su seguimiento desde la ficha existente.');
        $s=$pdo->prepare("INSERT INTO averias (equipo_id,tipo_averia,num_asunto,descripcion,empresa_ext,estado) VALUES (?,?,?,?,?,'ABIERTA')");
        $s->execute([$equipo,$d['tipo_averia'],$d['num_asunto'],$d['descripcion'],$d['empresa_ext']]); $id=(int)$pdo->lastInsertId();
        avControl($pdo,['id'=>$id,'gestion'=>$d['gestion']]);
        avActualizarControl($pdo,$id,$d);
        $s=$pdo->prepare("UPDATE equipos SET estado='Averiado' WHERE id=?"); $s->execute([$equipo]);
        logCambioActividad($pdo,'AVERIA_ESTADO_EQUIPO','equipos',$equipo,['estado'=>$e['estado']],['estado'=>'Averiado'],['estado'],['modulo'=>'AVERIAS']);
        $cambios=[];
        foreach ($d as $campo=>$valor) $cambios[$campo]=['antes'=>null,'despues'=>$valor];
        $cambios['estado_equipo']=['antes'=>$e['estado'],'despues'=>'Averiado'];
        avEvento($pdo,$id,'APERTURA','Avería abierta. Equipo marcado como Averiado.',$cambios);
        return $id;
    });
}
function avGuardar(PDO $pdo, int $id, int $version, array $datos, string $nota = ''): void
{
    $d=avValidarDatos($datos); $nota=avTexto($nota,'actuación',10000);
    avTransaccion($pdo,function () use ($pdo,$id,$version,$d,$nota) {
        [$a,$c] = avBloquear($pdo,$id,$version);
        $antes=array_merge($a,$c); $cambios=[];
        foreach ($d as $campo=>$valor) if ((string)($antes[$campo] ?? '') !== (string)$valor) $cambios[$campo]=['antes'=>$antes[$campo] ?? null,'despues'=>$valor];
        if (!$cambios && $nota === '') throw new InvalidArgumentException('No hay cambios que guardar. Escribe una actuación o modifica los datos de seguimiento.');
        $s=$pdo->prepare('UPDATE averias SET tipo_averia=?, descripcion=?, num_asunto=?, empresa_ext=? WHERE id=?');
        $s->execute([$d['tipo_averia'],$d['descripcion'],$d['num_asunto'],$d['empresa_ext'],$id]);
        avActualizarControl($pdo,$id,$d);
        avEvento($pdo,$id,$cambios ? 'ACTUALIZACION' : 'ACTUACION',$nota ?: 'Datos de seguimiento actualizados.',$cambios);
    });
}
function avCerrar(PDO $pdo, int $id, int $version, string $solucion, string $estadoFinal): void
{
    $solucion=avTexto($solucion,'solución aplicada',10000,true);
    if (!isset(avEstadosEquipo()[$estadoFinal])) throw new InvalidArgumentException('Selecciona el estado final del equipo.');
    avTransaccion($pdo,function () use ($pdo,$id,$version,$solucion,$estadoFinal) {
        [$a,$c,$e]=avBloquear($pdo,$id,$version);
        $nuevo=$estadoFinal === 'CONSERVAR' ? $e['estado'] : $estadoFinal;
        $s=$pdo->prepare("SELECT id FROM averias WHERE equipo_id=? AND estado='ABIERTA' AND id<>? FOR UPDATE"); $s->execute([(int)$a['equipo_id'],$id]);
        if ($s->fetchColumn() && $nuevo !== 'Averiado') throw new InvalidArgumentException('El equipo tiene otras averías abiertas. Conserva su estado Averiado y revisa las restantes.');
        $s=$pdo->prepare("UPDATE averias SET estado='CERRADA', fecha_cierre=NOW(), solucion_aplicada=? WHERE id=? AND estado='ABIERTA'"); $s->execute([$solucion,$id]);
        if ($s->rowCount() !== 1) throw new InvalidArgumentException('La avería ya no está abierta. Recarga la ficha.');
        $s=$pdo->prepare('UPDATE equipos SET estado=?, fecha_baja=CASE WHEN ? IN (\'Baja\',\'Baja definitiva\') THEN COALESCE(fecha_baja,NOW()) ELSE fecha_baja END WHERE id=?');
        $s->execute([$nuevo,$nuevo,(int)$a['equipo_id']]);
        $c['proxima_revision']=null; avActualizarControl($pdo,$id,$c);
        logCambioActividad($pdo,'AVERIA_ESTADO_EQUIPO','equipos',(int)$a['equipo_id'],['estado'=>$e['estado']],['estado'=>$nuevo],['estado'],['modulo'=>'AVERIAS']);
        avEvento($pdo,$id,'CIERRE',$solucion,['estado_equipo'=>['antes'=>$e['estado'],'despues'=>$nuevo]]);
    });
}
/** Se llama con el equipo bloqueado, antes de cambiar su estado desde otro formulario. */
function avValidarCambioEquipo(PDO $pdo, int $equipo, string $nuevo): void
{
    if (strcasecmp($nuevo,'Averiado') === 0) return;
    $s=$pdo->prepare("SELECT id FROM averias WHERE equipo_id=? AND estado='ABIERTA' FOR UPDATE"); $s->execute([$equipo]);
    if ($s->fetchColumn()) throw new InvalidArgumentException('El equipo tiene una avería abierta. Ciérrala desde Gestión de averías e indica allí su estado final antes de cambiarlo aquí.');
}
/** Compatibilidad del formulario del equipo con el seguimiento y su control de versiones. */
function avSincronizarEquipo(PDO $pdo, int $equipo, array $datos, int $idEsperado, int $version): int
{
    $s=$pdo->prepare("SELECT * FROM averias WHERE equipo_id=? AND estado='ABIERTA' ORDER BY id DESC FOR UPDATE"); $s->execute([$equipo]); $abiertas=$s->fetchAll(PDO::FETCH_ASSOC);
    if (count($abiertas)>1) throw new InvalidArgumentException('El equipo tiene varias averías abiertas antiguas. Revísalas desde Gestión de averías antes de editar sus datos.');
    if (!$abiertas) {
        if ($idEsperado>0) throw new InvalidArgumentException('La avería que estabas editando ya se ha cerrado. Recarga el equipo antes de continuar.');
        return avAbrir($pdo,$equipo,$datos);
    }
    $id=(int)$abiertas[0]['id'];
    if ($id!==$idEsperado) throw new InvalidArgumentException('Se ha abierto otra avería para este equipo. Recarga la ficha para revisar los datos.');
    [$a,$c]=avBloquear($pdo,$id,$version);
    $d=avValidarDatos(array_merge($a,$c,$datos));
    $actual=array_merge($a,$c);
    foreach ($d as $campo=>$valor) {
        if ((string)($actual[$campo] ?? '') !== (string)$valor) {
            avGuardar($pdo,$id,$version,$d,'Datos de avería actualizados desde la edición del equipo.');
            break;
        }
    }
    return $id;
}
