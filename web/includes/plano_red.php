<?php

const PLANO_RED_TIPOS = ['intranet', 'internet'];
const PLANO_RED_ELEMENTOS = ['rack', 'router', 'switch', 'firewall', 'panel', 'toma', 'equipo', 'ap', 'otro'];
class PlanoRedConflicto extends RuntimeException {}

function ensurePlanoRedSchema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS planos_red (
        tipo VARCHAR(12) PRIMARY KEY,
        documento LONGTEXT NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 0,
        actualizado_por INT DEFAULT NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $stmt = $pdo->prepare('INSERT IGNORE INTO planos_red (tipo, documento) VALUES (?, ?)');
    foreach (PLANO_RED_TIPOS as $tipo) $stmt->execute([$tipo, '{"nodos":[],"enlaces":[]}']);
}

function validarTipoPlanoRed(string $tipo): void
{
    if (!in_array($tipo, PLANO_RED_TIPOS, true)) throw new InvalidArgumentException('Elige Intranet corporativa o Internet.');
}

function puedeEditarPlanoRed(PDO $pdo, int $usuarioId): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM usuarios WHERE id=? AND rol='admin'");
    $stmt->execute([$usuarioId]);
    return (bool)$stmt->fetchColumn();
}

function textoPlanoRed($valor, int $maximo, bool $obligatorio = false, bool $multilinea = false): string
{
    if (!is_string($valor) || !preg_match('//u', $valor) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $valor)
        || (!$multilinea && preg_match('/[\r\n\t]/', $valor)) || preg_match_all('/./us', $valor) > $maximo) {
        throw new InvalidArgumentException('Revisa la longitud y el formato de los textos del plano.');
    }
    $valor = trim($valor);
    if ($obligatorio && $valor === '') throw new InvalidArgumentException('Cada elemento necesita un nombre.');
    return $valor;
}

function idPlanoRed($valor): string
{
    if (!is_string($valor) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,63}\z/', $valor)) throw new InvalidArgumentException('Identificador de elemento o conexión no válido.');
    return $valor;
}

function validarDocumentoPlanoRed(array $datos): array
{
    if (!isset($datos['nodos'], $datos['enlaces']) || !is_array($datos['nodos']) || !array_is_list($datos['nodos']) || !is_array($datos['enlaces']) || !array_is_list($datos['enlaces'])
        || count($datos['nodos']) > 500 || count($datos['enlaces']) > 1000) throw new InvalidArgumentException('El plano admite hasta 500 elementos y 1000 conexiones.');
    $nodos = []; $enlaces = []; $equipos = [];
    foreach ($datos['nodos'] as $dato) {
        if (!is_array($dato)) throw new InvalidArgumentException('Elemento no válido.');
        $id = idPlanoRed($dato['id'] ?? null);
        if (isset($nodos[$id])) throw new InvalidArgumentException('Hay elementos duplicados.');
        $tipo = $dato['tipo'] ?? null;
        if (!in_array($tipo, PLANO_RED_ELEMENTOS, true)) throw new InvalidArgumentException('Tipo de elemento no válido.');
        foreach (['x','y'] as $eje) {
            $valor = $dato[$eje] ?? null;
            if ((!is_int($valor) && !is_float($valor)) || !is_finite((float)$valor) || $valor < 0 || $valor > 8000) throw new InvalidArgumentException('Las posiciones deben estar entre 0 y 8000.');
        }
        $equipo = $dato['equipo_id'] ?? null;
        if ($equipo !== null && (!is_int($equipo) || $equipo < 1)) throw new InvalidArgumentException('Vínculo al inventario no válido.');
        if ($equipo !== null && isset($equipos[$equipo])) throw new InvalidArgumentException('Un equipo del inventario solo puede aparecer una vez en cada plano.');
        if ($equipo !== null) $equipos[$equipo] = true;
        $rack = $dato['rack_id'] ?? null;
        if ($rack !== null) $rack = idPlanoRed($rack);
        $nodos[$id] = ['id'=>$id, 'tipo'=>$tipo, 'nombre'=>textoPlanoRed($dato['nombre'] ?? '', 100, true),
            'ubicacion'=>textoPlanoRed($dato['ubicacion'] ?? '', 100), 'notas'=>textoPlanoRed($dato['notas'] ?? '', 500, false, true),
            'equipo_id'=>$equipo, 'rack_id'=>$rack, 'x'=>round($dato['x'], 1), 'y'=>round($dato['y'], 1)];
    }
    foreach ($nodos as $nodo) {
        if ($nodo['rack_id'] !== null && ($nodo['tipo'] === 'rack' || !isset($nodos[$nodo['rack_id']]) || $nodos[$nodo['rack_id']]['tipo'] !== 'rack')) throw new InvalidArgumentException('El rack debe pertenecer a este mismo plano y ser de tipo Rack.');
    }
    $puertos = [];
    foreach ($datos['enlaces'] as $dato) {
        if (!is_array($dato)) throw new InvalidArgumentException('Conexión no válida.');
        $id = idPlanoRed($dato['id'] ?? null);
        if (isset($enlaces[$id])) throw new InvalidArgumentException('Hay conexiones duplicadas.');
        $origen = idPlanoRed($dato['origen'] ?? null); $destino = idPlanoRed($dato['destino'] ?? null);
        if ($origen === $destino || !isset($nodos[$origen], $nodos[$destino])) throw new InvalidArgumentException('La conexión debe unir dos elementos distintos del mismo plano.');
        $medio = $dato['medio'] ?? '';
        if (!in_array($medio, ['cobre','fibra','wifi','otro'], true)) throw new InvalidArgumentException('Medio de conexión no válido.');
        $po = textoPlanoRed($dato['puerto_origen'] ?? '', 40); $pd = textoPlanoRed($dato['puerto_destino'] ?? '', 40);
        foreach ([[$origen,$po],[$destino,$pd]] as [$extremo,$puerto]) {
            if ($puerto === '') continue;
            $clave = $extremo . ':' . strtoupper($puerto);
            if (isset($puertos[$clave])) throw new InvalidArgumentException('Un puerto ya está utilizado en otra conexión. Usa un nombre de puerto distinto o deja el puerto sin especificar.');
            $puertos[$clave] = true;
        }
        $enlaces[$id] = ['id'=>$id, 'origen'=>$origen, 'destino'=>$destino, 'puerto_origen'=>$po, 'puerto_destino'=>$pd,
            'medio'=>$medio, 'notas'=>textoPlanoRed($dato['notas'] ?? '', 500, false, true)];
    }
    return ['nodos'=>array_values($nodos), 'enlaces'=>array_values($enlaces)];
}

function cargarPlanoRed(PDO $pdo, string $tipo): array
{
    validarTipoPlanoRed($tipo);
    $stmt = $pdo->prepare('SELECT documento, version, actualizado_en FROM planos_red WHERE tipo=?');
    $stmt->execute([$tipo]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) throw new RuntimeException('No se encuentra el plano.');
    $documento = json_decode($fila['documento'], true, 32, JSON_THROW_ON_ERROR);
    return ['tipo'=>$tipo, 'version'=>(int)$fila['version'], 'actualizado_en'=>$fila['actualizado_en'], 'documento'=>$documento];
}

function equiposPlanoRed(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_filter($ids, fn($id)=>is_int($id) && $id > 0)));
    if (!$ids) return [];
    $huecos = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT e.id, e.etiqueta, e.tipo, e.hostname, e.marca, e.modelo, e.ubicacion,
        (SELECT GROUP_CONCAT(DISTINCT ip.ip ORDER BY ip.ip SEPARATOR ', ') FROM ips_equipos ip WHERE ip.equipo_id=e.id) AS ips
        FROM equipos e WHERE e.id IN ($huecos)");
    $stmt->execute($ids);
    $resultado = [];
    foreach ($stmt as $fila) { $fila['id']=(int)$fila['id']; $resultado[$fila['id']]=$fila; }
    return $resultado;
}

function buscarEquiposPlanoRed(PDO $pdo, string $busqueda): array
{
    $busqueda = textoPlanoRed($busqueda, 100);
    $like = '%' . strtr($busqueda, ['='=>'==', '%'=>'=%', '_'=>'=_']) . '%';
    $stmt = $pdo->prepare("SELECT e.id FROM equipos e WHERE e.etiqueta LIKE ? ESCAPE '=' OR e.hostname LIKE ? ESCAPE '='
        OR e.numero_serie LIKE ? ESCAPE '=' OR e.tipo LIKE ? ESCAPE '=' OR EXISTS (SELECT 1 FROM ips_equipos ip WHERE ip.equipo_id=e.id AND ip.ip LIKE ? ESCAPE '=')
        ORDER BY e.etiqueta, e.id LIMIT 30");
    $stmt->execute(array_fill(0, 5, $like));
    return array_values(equiposPlanoRed($pdo, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
}

function guardarPlanoRed(PDO $pdo, int $usuarioId, string $tipo, int $version, array $datos): array
{
    validarTipoPlanoRed($tipo);
    if (!puedeEditarPlanoRed($pdo, $usuarioId)) throw new DomainException('Solo los administradores pueden modificar el plano.');
    if ($version < 0) throw new InvalidArgumentException('Versión no válida.');
    $documento = validarDocumentoPlanoRed($datos);
    $ids = array_column(array_filter($documento['nodos'], fn($n)=>$n['equipo_id'] !== null), 'equipo_id');
    // La auditoría se prepara antes de la transacción para evitar DDL durante el guardado.

    $pdo->beginTransaction();
    try {
        if (!puedeEditarPlanoRed($pdo, $usuarioId)) throw new DomainException('Ya no tienes permiso de edición.');
        $stmt = $pdo->prepare('SELECT version FROM planos_red WHERE tipo=? FOR UPDATE');
        $stmt->execute([$tipo]); $actual = $stmt->fetchColumn();
        if ($actual === false) throw new RuntimeException('No se encuentra el plano.');
        if ((int)$actual !== $version) throw new PlanoRedConflicto('Otra persona ha guardado este plano. Tus cambios siguen en pantalla; recarga para trabajar con la versión más reciente antes de volver a guardar.');
        if ($ids) {
            $stmt = $pdo->prepare('SELECT id FROM equipos WHERE id IN (' . implode(',',array_fill(0,count($ids),'?')) . ') FOR UPDATE');
            $stmt->execute($ids);
            if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) throw new InvalidArgumentException('Un equipo vinculado ya no existe. Edita ese elemento y quita su vínculo al inventario.');
        }
        $stmt = $pdo->prepare('UPDATE planos_red SET documento=?, version=version+1, actualizado_por=?, actualizado_en=CURRENT_TIMESTAMP WHERE tipo=?');
        $stmt->execute([json_encode($documento, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $usuarioId, $tipo]);
        logActividad($pdo, 'PLANO_RED_GUARDAR', $tipo . ': ' . count($documento['nodos']) . ' elementos, ' . count($documento['enlaces']) . ' conexiones', ['modulo'=>'REDES']);
        $resultado = cargarPlanoRed($pdo, $tipo);
        $pdo->commit();
        return $resultado;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
