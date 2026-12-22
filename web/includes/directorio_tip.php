<?php
require_once __DIR__.'/logger.php';

function ensureDirectorioTipSchema(PDO $pdo): void
{
    if ($pdo->inTransaction()) throw new LogicException('Prepara el directorio antes de la transacción.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS directorio_tip_accesos (
        usuario_id INT PRIMARY KEY,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS directorio_tip (
        tip VARCHAR(20) COLLATE utf8mb4_bin PRIMARY KEY,
        rango VARCHAR(100) NOT NULL DEFAULT '',
        nombre VARCHAR(100) NOT NULL,
        apellidos VARCHAR(150) NOT NULL,
        correo VARCHAR(150) DEFAULT NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec('ALTER TABLE directorio_tip ADD COLUMN IF NOT EXISTS movil VARCHAR(30) DEFAULT NULL, ADD COLUMN IF NOT EXISTS extension VARCHAR(20) DEFAULT NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS directorio_tip_auditoria (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        accion VARCHAR(20) NOT NULL,
        tip VARCHAR(20) DEFAULT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columnas=$pdo->query('SHOW COLUMNS FROM directorio_tip_auditoria')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['ip'=>'VARCHAR(45)','ruta'=>'VARCHAR(255)','metodo'=>'VARCHAR(10)','solicitud_id'=>'CHAR(32)'] as $campo=>$tipo) if (!in_array($campo,$columnas,true)) $pdo->exec("ALTER TABLE directorio_tip_auditoria ADD COLUMN $campo $tipo");
    $indices=$pdo->query('SHOW INDEX FROM directorio_tip_auditoria')->fetchAll(PDO::FETCH_ASSOC);
    if (!in_array('idx_directorio_fecha',array_column($indices,'Key_name'),true)) $pdo->exec('CREATE INDEX idx_directorio_fecha ON directorio_tip_auditoria (creado_en,id)');
}

function tienePermisoDirectorioTip(PDO $pdo, int $usuarioId): bool
{
    if ($usuarioId <= 0) return false;
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM directorio_tip_accesos WHERE usuario_id=?');
        $stmt->execute([$usuarioId]);
        return (bool)$stmt->fetchColumn();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') return false;
        throw $e;
    }
}

function puedeDirectorioTip(PDO $pdo, ?int $usuarioId = null): bool
{
    $usuarioId ??= (int)($_SESSION['usuario_id'] ?? 0);
    if (!tienePermisoDirectorioTip($pdo, $usuarioId)) return false;
    $stmt = $pdo->prepare("SELECT 1 FROM usuarios WHERE id=? AND rol='admin'");
    $stmt->execute([$usuarioId]);
    return (bool)$stmt->fetchColumn();
}

function exigirDirectorioTip(PDO $pdo): void
{
    if (!puedeDirectorioTip($pdo)) {
        logActividad($pdo,'ACCESO_PRIVADO_DENEGADO','Intento de acceso sin permiso de superusuario.',['modulo'=>'DIRECTORIO','nivel'=>'SECURITY']);
        http_response_code(403);
        exit('Acceso restringido al directorio privado.');
    }
}

function validarPersonaTip(array $datos): array
{
    $persona = [];
    foreach (['tip'=>20, 'rango'=>100, 'nombre'=>100, 'apellidos'=>150, 'correo'=>150, 'movil'=>30, 'extension'=>20] as $campo=>$limite) {
        $valor = $datos[$campo] ?? '';
        if (!is_string($valor) || !preg_match('/\A[^\r\n\x00]*\z/u', $valor) || preg_match_all('/./us', $valor) > $limite) {
            throw new InvalidArgumentException('Revisa el formato y la longitud de los campos.');
        }
        $persona[$campo] = trim($valor);
    }
    $persona['tip'] = strtoupper($persona['tip']);
    if (!preg_match('/\A[A-Z0-9-]{1,20}\z/', $persona['tip'])) throw new InvalidArgumentException('La TIP debe contener letras, números o guiones (máximo 20).');
    if ($persona['nombre'] === '' || $persona['apellidos'] === '') throw new InvalidArgumentException('Indica el nombre y los apellidos.');
    if ($persona['correo'] !== '' && !filter_var($persona['correo'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('El correo no tiene un formato válido.');
    $persona['correo'] = $persona['correo'] === '' ? null : $persona['correo'];
    foreach (['movil','extension'] as $campo) {
        if ($persona[$campo] !== '' && !preg_match('/\A[0-9+(). \/-]+\z/', $persona[$campo])) throw new InvalidArgumentException('El móvil y la extensión solo admiten números y signos telefónicos.');
        $persona[$campo] = $persona[$campo] === '' ? null : $persona[$campo];
    }
    return $persona;
}

function auditarDirectorioTip(PDO $pdo, string $accion, ?string $tip = null): void
{
    $tip=$tip===null?null:logsTexto($tip,20);
    $stmt = $pdo->prepare('INSERT INTO directorio_tip_auditoria (usuario_id, accion, tip, ip, ruta, metodo, solicitud_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([(int)($_SESSION['usuario_id'] ?? 0), logsTexto($accion,20), $tip,
        filter_var($_SERVER['REMOTE_ADDR'] ?? '',FILTER_VALIDATE_IP) ?: null, logsRutaSegura($_SERVER['REQUEST_URI'] ?? null), logsTexto($_SERVER['REQUEST_METHOD'] ?? '',10), logsSolicitudId()]);
}

function guardarPersonaTip(PDO $pdo, array $datos, bool $editar): void
{
    exigirDirectorioTip($pdo);
    $p = validarPersonaTip($datos);
    $pdo->beginTransaction();
    try {
        if ($editar) {
            $stmt = $pdo->prepare('SELECT tip FROM directorio_tip WHERE tip=? FOR UPDATE');
            $stmt->execute([$p['tip']]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('La ficha ya no existe.');
            $stmt = $pdo->prepare('UPDATE directorio_tip SET rango=?, nombre=?, apellidos=?, correo=?, movil=?, extension=? WHERE tip=?');
            $stmt->execute([$p['rango'], $p['nombre'], $p['apellidos'], $p['correo'], $p['movil'], $p['extension'], $p['tip']]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO directorio_tip (tip, rango, nombre, apellidos, correo, movil, extension) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$p['tip'], $p['rango'], $p['nombre'], $p['apellidos'], $p['correo'], $p['movil'], $p['extension']]);
        }
        auditarDirectorioTip($pdo, $editar ? 'EDITAR' : 'CREAR', $p['tip']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Listado privado paginado, estable y ordenado por TIP. */
const COLUMNAS_DIRECTORIO_TIP = [
    'tip'=>'TIP', 'rango'=>'Rango', 'nombre'=>'Nombre', 'apellidos'=>'Apellidos',
    'correo'=>'Correo', 'movil'=>'Móvil', 'extension'=>'Extensión',
];

function listarPersonasTip(PDO $pdo, string $busqueda = '', int $pagina = 1, string $orden = 'tip'): array
{
    exigirDirectorioTip($pdo);
    if (preg_match_all('/./us', $busqueda) > 150) throw new InvalidArgumentException('La búsqueda es demasiado larga.');
    $like = '%' . strtr($busqueda, ['='=>'==', '%'=>'=%', '_'=>'=_']) . '%';
    $donde = "WHERE tip LIKE ? ESCAPE '=' OR nombre LIKE ? ESCAPE '=' OR apellidos LIKE ? ESCAPE '=' OR rango LIKE ? ESCAPE '='";
    $parametros = [$like, $like, $like, $like];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM directorio_tip $donde");
    $stmt->execute($parametros);
    $total = (int)$stmt->fetchColumn();
    $paginas = max(1, (int)ceil($total / 50));
    $pagina = min(max(1, $pagina), $paginas);
    $desc = str_starts_with($orden, '-');
    $campo = $desc ? substr($orden, 1) : $orden;
    if (!isset(COLUMNAS_DIRECTORIO_TIP[$campo])) {
        $campo = 'tip';
        $desc = false;
    }
    $ordenSql = $campo . ($desc ? ' DESC' : ' ASC');
    if ($campo !== 'tip') $ordenSql .= ', tip ASC';
    $offset = ($pagina - 1) * 50;
    $stmt = $pdo->prepare("SELECT tip, rango, nombre, apellidos, correo, movil, extension FROM directorio_tip $donde ORDER BY $ordenSql LIMIT 50 OFFSET $offset");
    $stmt->execute($parametros);
    return ['filas'=>$stmt->fetchAll(PDO::FETCH_ASSOC), 'total'=>$total, 'pagina'=>$pagina, 'paginas'=>$paginas, 'campo'=>$campo, 'desc'=>$desc];
}
