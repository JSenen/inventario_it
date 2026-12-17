<?php
require_once __DIR__ . '/ubicaciones_activos.php';

// Agrupa por ID y rama completa: los nombres repetidos en distintas sedes no se mezclan.
function uaCalcularResumen(array $catalogos, array $asignaciones): array
{
    $map = [];
    foreach ($catalogos['fisicas'] as $nodo) $map[(string)$nodo['id']] = $nodo;
    $sap = [];
    foreach ($catalogos['sap'] as $nodo) $sap[(string)$nodo['codigo']] = $nodo;
    $resultado = [];
    foreach (['ubicacion', 'departamento', 'seccion', 'sap'] as $dimension) {
        $resultado[$dimension] = ['grupos' => [], 'pendientes' => 0, 'sin_asignacion' => 0, 'asignados' => 0];
    }
    foreach ($asignaciones as $asignacion) {
        $ancestros = [];
        $id = $asignacion['fisica_id'] ?? null;
        $vistos = [];
        while ($id !== null && isset($map[(string)$id]) && !isset($vistos[(string)$id])) {
            $vistos[(string)$id] = true;
            $nodo = $map[(string)$id];
            $ancestros[$nodo['nivel']] ??= $nodo['id'];
            $id = $nodo['padre_id'];
        }
        foreach ($resultado as $dimension => &$resumen) {
            $esSap = $dimension === 'sap';
            if (empty($asignacion[$esSap ? 'sap_revisada' : 'fisica_revisada'])) {
                $resumen['pendientes'] += (int)$asignacion['total'];
                continue;
            }
            $destino = $esSap ? ($asignacion['sap_codigo'] ?? null) : ($ancestros[$dimension] ?? null);
            if ($destino === null || ($esSap && !isset($sap[(string)$destino]))) {
                $resumen['sin_asignacion'] += (int)$asignacion['total'];
                continue;
            }
            $clave = (string)$destino;
            if (!isset($resumen['grupos'][$clave])) {
                $nombre = $esSap
                    ? uaRuta($catalogos['sap'], $destino, 'codigo', 'codigo_superior', 'denominacion') . ' · ' . $destino
                    : uaRuta($catalogos['fisicas'], $destino);
                $resumen['grupos'][$clave] = ['nombre' => $nombre, 'total' => 0];
            }
            $resumen['grupos'][$clave]['total'] += (int)$asignacion['total'];
            $resumen['asignados'] += (int)$asignacion['total'];
        }
        unset($resumen);
    }
    foreach ($resultado as &$resumen) {
        usort($resumen['grupos'], static fn($a, $b) => ($b['total'] <=> $a['total']) ?: strcmp($a['nombre'], $b['nombre']));
        $resumen['top'] = array_slice($resumen['grupos'], 0, 5);
    }
    unset($resumen);
    return $resultado;
}

function uaResumen(PDO $pdo, string $tipo, bool $excluirBajas = false): array
{
    $tabla = uaTabla($tipo);
    $where = $excluirBajas ? "WHERE a.estado <> 'Baja definitiva'" : '';
    try {
        $catalogos = uaCatalogos($pdo);
        $stmt = $pdo->prepare("SELECT u.fisica_id, u.sap_codigo, u.fisica_revisada, u.sap_revisada, COUNT(*) total
            FROM $tabla a LEFT JOIN activos_ubicaciones u ON u.tipo = ? AND u.activo_id = a.id
            $where GROUP BY u.fisica_id, u.sap_codigo, u.fisica_revisada, u.sap_revisada");
        $stmt->execute([$tipo]);
        return uaCalcularResumen($catalogos, $stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        // Un servidor sin preparar tampoco debe presentar datos antiguos como actuales.
        $total = (int)$pdo->query("SELECT COUNT(*) FROM $tabla a $where")->fetchColumn();
        return uaCalcularResumen(['fisicas' => [], 'sap' => []], [['total' => $total]]);
    }
}

function uaMostrarResumen(array $resumen, string $titulo): void
{
    $h = static fn($texto) => htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
    echo '<section class="mt-3"><h2 class="h5">' . $h($titulo) . '</h2><p class="small text-muted">Asignaciones revisadas del nuevo organizador. Cada activo cuenta una vez por dimensión. Los datos anteriores se conservan como referencia.</p><div class="row g-3">';
    foreach (['ubicacion' => 'Ubicación física', 'departamento' => 'Departamento físico', 'seccion' => 'Sección física', 'sap' => 'Ubicación técnica SAP'] as $dimension => $nombre) {
        $r = $resumen[$dimension];
        echo '<div class="col-md-6"><div class="card h-100"><div class="card-header"><strong>' . $h($nombre) . ' · Top 5</strong></div><div class="card-body"><table class="table table-sm"><thead><tr><th>Rama</th><th class="text-end">Nº activos</th></tr></thead><tbody>';
        foreach ($r['top'] as $grupo) {
            echo '<tr><td>' . $h($grupo['nombre']) . '</td><td class="text-end">' . (int)$grupo['total'] . '</td></tr>';
        }
        if (!$r['top']) echo '<tr><td colspan="2">Sin asignaciones revisadas en esta dimensión.</td></tr>';
        echo '</tbody></table><p class="small mb-0">Asignados: <strong>' . $r['asignados'] . '</strong> · Pendientes de revisión: <strong>' . $r['pendientes'] . '</strong> · Revisados sin asignación en este nivel: <strong>' . $r['sin_asignacion'] . '</strong></p></div></div></div>';
    }
    echo '</div></section>';
}
