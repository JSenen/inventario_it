<?php
require_once __DIR__ . '/telefonos_ip.php';
require_once __DIR__ . '/ubicaciones_activos_ui.php';
function tipExigirPreparado(PDO $pdo): void
{
    if (tipDisponible($pdo)) return;
    http_response_code(503);
    require __DIR__ . '/header.php';
    echo '<main class="py-4"><h1 class="h3">Teléfonos IP</h1><p class="alert alert-info">Este apartado está pendiente de activación por el administrador.</p><a href="telefonos.php">Volver a telefonía</a></main>';
    require __DIR__ . '/footer.php';
    exit;
}
function tipOpcionesFisicas(array $nodos, $seleccion, bool $filtrar=false): void
{
    echo '<option value="">' . ($filtrar ? 'Todas las ubicaciones' : 'Sin ubicación asignada') . '</option>';
    if ($filtrar) echo '<option value="sin"' . ($seleccion === 'sin' ? ' selected' : '') . '>Sin ubicación asignada</option>';
    foreach (uaOrdenFisicoFormulario($nodos) as $nodo) {
        echo '<option value="' . (int)$nodo['id'] . '"' . ((string)$seleccion === (string)$nodo['id'] ? ' selected' : '') . '>' . tipH(uaRuta($nodos, $nodo['id'])) . '</option>';
    }
}
