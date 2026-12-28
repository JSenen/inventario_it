<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
// Solo lecturas y formularios deliberadamente inválidos; no crea activos.
function arCheck(bool $ok, string $mensaje): void { if (!$ok) throw new RuntimeException($mensaje); }
function arRequest(string $ruta, string $sid, ?array $post = null): DOMXPath {
    $opts = ['header' => "Cookie: PHPSESSID=$sid\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15];
    if ($post !== null) {
        $opts['method'] = 'POST';
        $opts['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['content'] = http_build_query($post);
    }
    $body = file_get_contents('http://127.0.0.1/' . $ruta, false, stream_context_create(['http' => $opts]));
    arCheck(str_contains($http_response_header[0], ' 200 '), 'Respuesta incorrecta: ' . $ruta);
    arCheck(!preg_match('/Fatal error|Warning:|<b>Warning<\/b>/', $body), 'Error al renderizar: ' . $ruta);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $body, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($doc);
}
function arCounts(PDO $pdo): array {
    $r = [];
    foreach (['equipos', 'telefonos', 'telefonos_ip', 'sims', 'equipo_sim', 'telefono_sim'] as $tabla) {
        $r[$tabla] = (int)$pdo->query("SELECT COUNT(*) FROM $tabla")->fetchColumn();
    }
    return $r;
}
$uid = (int)$pdo->query("SELECT id FROM usuarios WHERE rol='admin' ORDER BY id LIMIT 1")->fetchColumn();
arCheck($uid > 0, 'Se necesita una cuenta administradora existente.');
$antes = arCounts($pdo);
$sid = bin2hex(random_bytes(24));
$token = bin2hex(random_bytes(32));
session_id($sid); session_start();
$_SESSION = ['usuario_id' => $uid, 'rol' => 'admin', 'tip' => 'TEST-ALTAS', 'inventario_csrf' => $token];
session_write_close();
try {
    $listado = arRequest('renovaciones.php', $sid);
    arCheck(str_contains($listado->document->textContent, 'Recibos de renovaciones'), 'No carga el historial de renovaciones con el indicador de SIM.');
    foreach (['equipo_nuevo.php', 'telefonos_nuevo.php', 'telefono_ip_nuevo.php'] as $ruta) {
        $x = arRequest($ruta, $sid);
        $estado = $ruta === 'equipo_nuevo.php' ? '//input[@name="estado" and @checked]/@value' : '//select[@name="estado"]/option[@selected]/@value';
        arCheck($x->evaluate('string(' . $estado . ')') === 'Almacén', 'Estado inicial incorrecto: ' . $ruta);
        arCheck($x->query('//input[@name="usuario_asignado" and @required]')->length === 0, 'Almacén exige usuario: ' . $ruta);
        arCheck($x->query('//input[@name="_csrf"]')->length > 0, 'Falta protección CSRF.');
    }
    foreach (['equipo_nuevo.php', 'telefonos_nuevo.php'] as $ruta) {
        $x = arRequest($ruta, $sid, ['_csrf' => $token]); // Sin tipo/marca/IMEI: no puede guardar.
        arCheck(!str_contains($x->document->textContent, 'Indica el usuario asignado.'), 'Alta sin estado sigue exigiendo usuario.');
        arCheck($x->query('//*[@name="estado"]')->length > 0, 'No conserva el formulario tras error.');
    }
    foreach (['equipo' => ['equipos', 'equipo_renovar.php'], 'telefono' => ['telefonos', 'telefono_renovar.php']] as $tipo => [$tabla, $ruta]) {
        // Si hay fixtures/activos existentes, comprobar versiones con y sin SIM.
        foreach ([false, true] as $conSim) {
            $relacion = $tipo === 'equipo' ? 'equipo_sim' : 'telefono_sim';
            $cantidad = $conSim ? '=1' : '=0';
            $id = (int)$pdo->query("SELECT a.id FROM $tabla a WHERE (SELECT COUNT(*) FROM $relacion r WHERE r.{$tipo}_id=a.id AND r.fecha_liberacion IS NULL)$cantidad ORDER BY a.id LIMIT 1")->fetchColumn();
            if (!$id) continue;
            $x = arRequest($ruta . '?id=' . $id, $sid);
            arCheck($x->query('//input[@name="trasladar_sim"]')->length === (int)$conSim, 'Opción de SIM incorrecta.');
            arCheck($x->query('//button[@type="submit" and @disabled]')->length === 0, 'La renovación sin SIM está bloqueada.');
            arCheck($x->query('//input[@name="trasladar_sim" and @checked]')->length === 0, 'Traslado preseleccionado sin elección.');
        }
    }
    arCheck(arCounts($pdo) === $antes, 'Las comprobaciones modificaron el inventario.');
} finally {
    session_id($sid); session_start(); $_SESSION = []; session_destroy();
}
echo "OK HTTP: altas en Almacén sin usuario obligatorio, validación sin estado y formularios de renovación; sin crear activos.\n";
