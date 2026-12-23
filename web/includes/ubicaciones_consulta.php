<?php
require_once __DIR__ . '/ubicaciones_activos.php';

function uaContextoConsulta(PDO $pdo): array
{
    try {
        $cat = uaCatalogos($pdo);
        $pdo->query('SELECT tipo FROM activos_ubicaciones LIMIT 0');
        return ['disponible' => true, 'catalogos' => $cat];
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        return ['disponible' => false, 'catalogos' => ['fisicas' => [], 'sap' => []]];
    }
}

// La misma condición se aplica al listado y a sus exportaciones.
function uaFiltrosConsulta(array $contexto, array $req, array &$where, array &$params, string $alias = 'e'): void
{
    foreach (['ubicacion', 'departamento_fisico', 'seccion_id', 'sap'] as $campo) {
        $valor = $req[$campo] ?? '';
        if ($valor === '') continue;
        if (!$contexto['disponible']) {
            if ($valor !== 'pendiente') $where[] = '1 = 0';
            continue;
        }
        $esSap = $campo === 'sap';
        $revisada = $esSap ? 'sap_revisada' : 'fisica_revisada';
        $destino = $esSap ? 'sap_codigo' : 'fisica_id';
        if ($valor === 'pendiente') {
            $where[] = "COALESCE(ua.$revisada, 0) = 0";
        } elseif ($valor === 'sin') {
            $where[] = "ua.$revisada = 1 AND ua.$destino IS NULL";
        } elseif ($esSap || preg_match('/^fisica:(\d+)$/D', (string)$valor, $partes)) {
            $id = $esSap ? (string)$valor : (int)$partes[1];
            $nodos = $contexto['catalogos'][$esSap ? 'sap' : 'fisicas'];
            $key = $esSap ? 'codigo' : 'id';
            $parent = $esSap ? 'codigo_superior' : 'padre_id';
            $map = array_column($nodos, null, $key);
            if (!isset($map[$id])) { $where[] = '1 = 0'; continue; }
            $ids = [(string)$id => true];
            do {
                $antes = count($ids);
                foreach ($nodos as $nodo) {
                    if ($nodo[$parent] !== null && isset($ids[(string)$nodo[$parent]])) $ids[(string)$nodo[$key]] = true;
                }
            } while (count($ids) > $antes);
            $marcadores = [];
            foreach (array_keys($ids) as $i => $valorId) {
                $param = ':ua_' . $campo . '_' . $i;
                $marcadores[] = $param;
                $params[$param] = $valorId;
            }
            $where[] = "ua.$revisada = 1 AND ua.$destino IN (" . implode(',', $marcadores) . ')';
        } else {
            // Enlaces antiguos: consulta explícita del dato de referencia, sin inferir asignaciones.
            if (!in_array($campo, ['ubicacion', 'seccion_id'], true) || ($campo === 'seccion_id' && $alias !== 'e')) { $where[] = '1 = 0'; continue; }
            $where[] = "$alias.$campo = :ua_ref_$campo";
            $params[":ua_ref_$campo"] = $valor;
        }
    }
}

function uaTextoConsulta(array $contexto, array $fila): array
{
    $resultado = [];
    foreach (['fisica', 'sap'] as $campo) {
        $id = $fila[$campo === 'fisica' ? 'fisica_id' : 'sap_codigo'] ?? null;
        if (empty($fila[$campo . '_revisada'])) $texto = 'Pendiente de revisión';
        elseif ($id === null) $texto = 'Sin asignación (revisada)';
        else $texto = $campo === 'fisica'
            ? uaRuta($contexto['catalogos']['fisicas'], $id)
            : uaRuta($contexto['catalogos']['sap'], $id, 'codigo', 'codigo_superior', 'denominacion') . ' · ' . $id;
        $resultado[$campo] = $texto ?: 'Asignación no disponible';
    }
    return $resultado;
}

function uaCeldaUbicacion(array $textos, array $fila): string
{
    $html = htmlspecialchars($textos['fisica']);
    if (empty($fila['sap_revisada'])) {
        $html .= '<br><small class="text-muted">SAP: ' . htmlspecialchars($textos['sap']) . '</small>';
    }
    return $html;
}

function uaBusquedaConsulta(array $contexto, string $busqueda, array &$params): string
{
    if (!$contexto['disponible']) return '';
    $partes = [];
    foreach (['fisicas', 'sap'] as $campo) {
        $sap = $campo === 'sap';
        $ids = [];
        foreach ($contexto['catalogos'][$campo] as $nodo) {
            $id = $nodo[$sap ? 'codigo' : 'id'];
            $texto = $sap
                ? uaRuta($contexto['catalogos']['sap'], $id, 'codigo', 'codigo_superior', 'denominacion') . ' · ' . $id
                : uaRuta($contexto['catalogos']['fisicas'], $id);
            if (mb_stripos($texto, $busqueda, 0, 'UTF-8') !== false) {
                $param = ':ua_busqueda_' . $campo . '_' . count($ids);
                $ids[] = $param;
                $params[$param] = $id;
            }
        }
        if ($ids) $partes[] = 'ua.' . ($sap ? 'sap_revisada' : 'fisica_revisada') . ' = 1 AND ua.' . ($sap ? 'sap_codigo' : 'fisica_id') . ' IN (' . implode(',', $ids) . ')';
    }
    return $partes ? '(' . implode(' OR ', $partes) . ')' : '';
}

function uaOrdenFisicoConsulta(PDO $pdo, array $contexto, string $alias = 'e'): string
{
    if (!$contexto['disponible']) return $alias . '.id';
    $casos = [];
    foreach ($contexto['catalogos']['fisicas'] as $nodo) {
        $casos[] = 'WHEN ' . (int)$nodo['id'] . ' THEN ' . $pdo->quote(uaRuta($contexto['catalogos']['fisicas'], $nodo['id']));
    }
    $ruta = $casos ? "CASE ua.fisica_id " . implode(' ', $casos) . " ELSE 'Asignación no disponible' END" : "'Asignación no disponible'";
    return "CASE WHEN COALESCE(ua.fisica_revisada,0) = 0 THEN 'Pendiente de revisión' WHEN ua.fisica_id IS NULL THEN 'Sin asignación (revisada)' ELSE $ruta END";
}

function uaMostrarFiltrosConsulta(array $contexto): void
{
    foreach (['ubicacion'=>['Ubicación física','filtroUbicacion'], 'departamento'=>['Departamento físico','filtroDepartamentoFisico'], 'seccion'=>['Sección física','filtroSeccion'], 'sap'=>['Ubicación técnica SAP','filtroSap']] as $nivel => [$titulo,$id]) {
        echo '<div class="col-sm-6 col-md-3"><label class="form-label small" for="' . $id . '">' . $titulo . '</label><select class="form-select form-select-sm" id="' . $id . '"><option value="">Todas las asignaciones</option>';
        if ($nivel === 'ubicacion' || $nivel === 'sap') echo '<option value="pendiente">Pendiente de revisión</option><option value="sin">Sin asignación (revisada)</option>';
        $esSap = $nivel === 'sap';
        foreach ($contexto['catalogos'][$esSap ? 'sap' : 'fisicas'] as $nodo) {
            if (!$esSap && $nodo['nivel'] !== $nivel) continue;
            $valor = $esSap ? $nodo['codigo'] : 'fisica:' . $nodo['id'];
            $texto = $esSap ? uaRuta($contexto['catalogos']['sap'], $nodo['codigo'], 'codigo', 'codigo_superior', 'denominacion') . ' · ' . $nodo['codigo'] : uaRuta($contexto['catalogos']['fisicas'], $nodo['id']);
            echo '<option value="' . htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        echo '</select></div>';
    }
}
