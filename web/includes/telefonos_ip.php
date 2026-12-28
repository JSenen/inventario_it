<?php
require_once __DIR__ . '/mac.php';
require_once __DIR__ . '/telefonos_ip_catalogo.php';
require_once __DIR__ . '/ubicaciones_activos.php';
require_once __DIR__ . '/altas_activos.php';

function tipH($valor): string { return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8'); }
function tipFrom(): string { return 'FROM telefonos_ip t LEFT JOIN telefonos_ip_modelos m ON m.id=t.modelo_id LEFT JOIN telefonos_ip_marcas b ON b.id=m.marca_id'; }
function tipSelect(): string { return 't.*,m.nombre modelo_nombre,b.nombre marca_nombre,m.imagen modelo_imagen'; }
function tipEtiquetaModelo(array $fila): string { return trim(($fila['marca_nombre']??'') . ' ' . ($fila['modelo_nombre']??$fila['modelo']??'')); }
function tipEstados(): array { return ['Activo', 'Almacén', 'Averiado', 'Baja', 'Baja definitiva']; }
function tipDisponible(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT modelo_id FROM telefonos_ip LIMIT 0');
        $pdo->query('SELECT id FROM telefonos_ip_marcas LIMIT 0');
        $pdo->query('SELECT id FROM telefonos_ip_modelos LIMIT 0');
        $pdo->query('SELECT id, nombre, padre_id, nivel FROM ubicaciones_fisicas LIMIT 0');
        return true;
    } catch (PDOException $e) {
        if (!in_array($e->getCode(), ['42S02','42S22'], true)) throw $e;
        return false;
    }
}
function tipCatalogo(PDO $pdo): array
{
    return $pdo->query('SELECT id, nombre, padre_id, nivel FROM ubicaciones_fisicas ORDER BY nombre, id')->fetchAll(PDO::FETCH_ASSOC);
}
function tipBuscar(PDO $pdo, int $id): ?array
{
    $s = $pdo->prepare('SELECT ' . tipSelect() . ' ' . tipFrom() . ' WHERE t.id=?');
    $s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: null;
}
function tipValidar(array $entrada): array
{
    $datos = [];
    foreach (['modelo_id'=>10, 'extension'=>30, 'ip'=>45, 'mac'=>256, 'numero_serie'=>100, 'estado'=>30, 'observaciones'=>10000, 'fisica_id'=>10] as $campo=>$limite) {
        $valor = $entrada[$campo] ?? '';
        if (!is_string($valor) || mb_strlen($valor) > $limite || ($campo !== 'observaciones' && preg_match('/[\r\n\x00]/', $valor))) {
            throw new InvalidArgumentException('El campo ' . $campo . ' no tiene un formato válido.');
        }
        $datos[$campo] = trim($valor);
    }
    if (!preg_match('/\A[1-9][0-9]{0,9}\z/D', $datos['modelo_id'])) throw new InvalidArgumentException('Selecciona un modelo del catálogo.');
    $datos['modelo_id'] = (int)$datos['modelo_id'];
    if (!in_array($datos['estado'], tipEstados(), true)) throw new InvalidArgumentException('Selecciona un estado válido.');
    if ($datos['extension'] !== '' && !preg_match('/\A[0-9+*# -]{1,30}\z/D', $datos['extension'])) throw new InvalidArgumentException('La extensión solo admite números, espacios y los signos +, *, # o -.');
    if ($datos['ip'] !== '' && !filter_var($datos['ip'], FILTER_VALIDATE_IP)) throw new InvalidArgumentException('Introduce una dirección IP válida.');
    if ($datos['ip'] !== '') $datos['ip'] = inet_ntop(inet_pton($datos['ip']));
    $datos['mac'] = normalizarMac($datos['mac']);
    $datos['numero_serie'] = mb_strtoupper($datos['numero_serie'], 'UTF-8');
    if (mb_strlen($datos['numero_serie']) > 100) throw new InvalidArgumentException('El número de serie admite hasta 100 caracteres.');
    if ($datos['fisica_id'] !== '' && !preg_match('/\A[1-9][0-9]{0,9}\z/D', $datos['fisica_id'])) throw new InvalidArgumentException('Selecciona una ubicación física válida.');
    foreach (['extension','ip','numero_serie','fisica_id'] as $campo) if ($datos[$campo] === '') $datos[$campo] = null;
    if ($datos['fisica_id'] !== null) $datos['fisica_id'] = (int)$datos['fisica_id'];
    return $datos;
}
function tipGuardar(PDO $pdo, array $entrada, int $id=0, int $version=0): int
{
    if (!$id) $entrada['estado'] = altaEstadoInicial($entrada);
    $datos = tipValidar($entrada);
    $pdo->beginTransaction();
    try {
        $antes = $id ? tipBuscar($pdo, $id) : [];
        if ($id && (!$antes || (int)$antes['version'] !== $version)) throw new InvalidArgumentException('El teléfono ha cambiado. Recarga la ficha antes de guardar.');
        $bloqueo=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $s=$pdo->prepare('SELECT * FROM telefonos_ip_modelos WHERE id=?'.$bloqueo);$s->execute([$datos['modelo_id']]);$modelo=$s->fetch(PDO::FETCH_ASSOC);
        if (!$modelo || (!(int)$modelo['activo'] && (!$antes || (int)$antes['modelo_id']!==$datos['modelo_id']))) throw new InvalidArgumentException('Selecciona un modelo activo del catálogo.');
        $datos['modelo']=$modelo['nombre'];
        if ($datos['fisica_id'] !== null) {
            $s = $pdo->prepare('SELECT id FROM ubicaciones_fisicas WHERE id=?');
            $s->execute([$datos['fisica_id']]);
            if (!$s->fetchColumn()) throw new InvalidArgumentException('La ubicación física ya no existe. Selecciona otra.');
        }
        $campos = array_keys($datos);
        $valores = array_values($datos);
        if ($id) {
            $set = implode(', ', array_map(static fn($campo)=>"$campo=?", $campos));
            $s = $pdo->prepare("UPDATE telefonos_ip SET $set, version=version+1, actualizado_en=CURRENT_TIMESTAMP WHERE id=? AND version=?");
            $s->execute([...$valores, $id, $version]);
            if ($s->rowCount() !== 1) throw new InvalidArgumentException('Otro usuario ha cambiado el teléfono. Recarga la ficha.');
        } else {
            $s = $pdo->prepare('INSERT INTO telefonos_ip (' . implode(',', $campos) . ') VALUES (' . implode(',', array_fill(0, count($campos), '?')) . ')');
            $s->execute($valores);
            $id = (int)$pdo->lastInsertId();
        }
        logCambioActividad($pdo, $antes ? 'EDITAR_TELEFONO_IP' : 'CREAR_TELEFONO_IP', 'telefonos_ip', $id, $antes, $datos, $campos, ['modulo'=>'TELEFONIA_IP']);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && str_starts_with((string)$e->getCode(), '23')) throw new InvalidArgumentException('Ya existe un teléfono IP con esa MAC o ese número de serie.');
        throw $e;
    }
}
function tipConsulta(array $req, array $nodos): array
{
    $historico = ($req['historico'] ?? '') === '1';
    $where = ["t.estado " . ($historico ? '=' : '<>') . " 'Baja definitiva'"];
    $params = [];
    $filtros = [];
    foreach (['q'=>120, 'modelo'=>100, 'modelo_id'=>10, 'estado'=>30, 'fisica_id'=>20] as $campo=>$limite) {
        $filtros[$campo] = is_string($req[$campo] ?? null) ? mb_substr(trim($req[$campo]), 0, $limite) : '';
    }
    foreach (['modelo','modelo_id','estado'] as $campo) if ($filtros[$campo] !== '') {
        $where[] = "t.$campo=:$campo";
        $params[":$campo"] = $filtros[$campo];
    }
    if ($filtros['fisica_id'] === 'sin') $where[] = 't.fisica_id IS NULL';
    elseif ($filtros['fisica_id'] !== '') {
        $id = $filtros['fisica_id'];
        $ids = [];
        foreach ($nodos as $nodo) if ((string)$nodo['id'] === $id) $ids[(int)$id] = true;
        do {
            $antes = count($ids);
            foreach ($nodos as $nodo) if ($nodo['padre_id'] !== null && isset($ids[(int)$nodo['padre_id']])) $ids[(int)$nodo['id']] = true;
        } while (count($ids) > $antes);
        $where[] = $ids ? 't.fisica_id IN (' . implode(',', array_keys($ids)) . ')' : '1=0';
    }
    if ($filtros['q'] !== '') {
        $params[':q'] = '%' . $filtros['q'] . '%';
        $partes = [];
        foreach (['extension','ip','modelo','mac','numero_serie','observaciones'] as $campo) $partes[] = "t.$campo LIKE :q";
        $partes[]='m.nombre LIKE :q';$partes[]='b.nombre LIKE :q';
        $macBusqueda = preg_replace('/[^0-9a-f]/i', '', $filtros['q']);
        if (strlen($macBusqueda) === 12 && preg_match('/\A[0-9a-f:.\s-]+\z/i', $filtros['q'])) {
            try {
                $params[':q_mac'] = normalizarMac($filtros['q']);
                $partes[] = 't.mac=:q_mac';
            } catch (InvalidArgumentException $e) { /* Un texto de búsqueda no tiene que ser una MAC válida. */ }
        }
        $ids = [];
        foreach ($nodos as $nodo) if (mb_stripos(uaRuta($nodos, $nodo['id']), $filtros['q'], 0, 'UTF-8') !== false) $ids[] = (int)$nodo['id'];
        if ($ids) $partes[] = 't.fisica_id IN (' . implode(',', $ids) . ')';
        $where[] = '(' . implode(' OR ', $partes) . ')';
    }
    return ['where'=>'WHERE ' . implode(' AND ', $where), 'params'=>$params, 'historico'=>$historico, 'filtros'=>$filtros];
}
function tipResumen(PDO $pdo, array $nodos): array
{
    $grupos = $pdo->query("SELECT t.estado,t.modelo_id,t.fisica_id,m.nombre modelo_nombre,b.nombre marca_nombre,COUNT(*) total " . tipFrom() . " WHERE t.estado <> 'Baja definitiva' GROUP BY t.estado,t.modelo_id,t.fisica_id,m.nombre,b.nombre")->fetchAll(PDO::FETCH_ASSOC);
    $r = ['total'=>0, 'Activo'=>0, 'Almacén'=>0, 'Averiado'=>0, 'Baja'=>0, 'sin_ubicacion'=>0, 'modelos'=>[], 'ubicaciones'=>[]];
    foreach ($grupos as $g) {
        $total = (int)$g['total'];
        $r['total'] += $total;
        $r[$g['estado']] = ($r[$g['estado']] ?? 0) + $total;
        $modeloId=(int)$g['modelo_id'];
        if (!isset($r['modelos'][$modeloId])) $r['modelos'][$modeloId]=['nombre'=>tipEtiquetaModelo($g),'total'=>0];
        $r['modelos'][$modeloId]['total'] += $total;
        if ($g['fisica_id'] === null) { $r['sin_ubicacion'] += $total; continue; }
        $id = (int)$g['fisica_id'];
        if (!isset($r['ubicaciones'][$id])) $r['ubicaciones'][$id] = ['nombre'=>uaRuta($nodos, $id) ?: 'Ubicación no disponible', 'total'=>0];
        $r['ubicaciones'][$id]['total'] += $total;
    }
    usort($r['ubicaciones'], static fn($a,$b)=>($b['total'] <=> $a['total']) ?: strcmp($a['nombre'],$b['nombre']));
    $r['ubicaciones'] = array_slice($r['ubicaciones'], 0, 5);
    return $r;
}
