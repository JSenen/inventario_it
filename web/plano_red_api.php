<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
function respuestaPlanoRed(int $codigo, array $datos): void { http_response_code($codigo); echo json_encode($datos, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); exit; }
if (empty($_SESSION['usuario_id'])) respuestaPlanoRed(401, ['error'=>'Inicia sesión para consultar el plano.']);
require __DIR__.'/includes/seguridad.php';
inventarioProtegerPeticion();
require_once __DIR__ . '/config.php';
require __DIR__ . '/includes/logger.php';
require __DIR__ . '/includes/plano_red.php';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!puedeEditarPlanoRed($pdo, (int)$_SESSION['usuario_id'])) respuestaPlanoRed(403, ['error'=>'Solo los administradores pueden modificar el plano.']);
        $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($csrf) || empty($_SESSION['plano_red_csrf']) || !hash_equals($_SESSION['plano_red_csrf'], $csrf)) respuestaPlanoRed(403, ['error'=>'La sesión del formulario ha caducado. Recarga la página.']);
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) respuestaPlanoRed(415, ['error'=>'Formato de petición no válido.']);
        $cuerpo = file_get_contents('php://input', false, null, 0, 1048577);
        if (strlen($cuerpo) > 1048576) respuestaPlanoRed(413, ['error'=>'El plano supera el tamaño permitido.']);
        $datos = json_decode($cuerpo, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($datos) || !is_string($datos['tipo'] ?? null) || !is_int($datos['version'] ?? null) || !is_array($datos['documento'] ?? null)) throw new InvalidArgumentException('Petición de guardado no válida.');
        ensurePlanoRedSchema($pdo);
        $plano = guardarPlanoRed($pdo, (int)$_SESSION['usuario_id'], $datos['tipo'], $datos['version'], $datos['documento']);
        respuestaPlanoRed(200, ['plano'=>$plano]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') respuestaPlanoRed(405, ['error'=>'Método no permitido.']);
    if (($_GET['accion'] ?? '') === 'equipos') {
        if (!puedeEditarPlanoRed($pdo, (int)$_SESSION['usuario_id'])) respuestaPlanoRed(403, ['error'=>'Acceso restringido a edición.']);
        if (!is_string($_GET['q'] ?? '')) throw new InvalidArgumentException('Búsqueda no válida.');
        respuestaPlanoRed(200, ['equipos'=>buscarEquiposPlanoRed($pdo, $_GET['q'] ?? '')]);
    }
    $tipo = $_GET['tipo'] ?? 'intranet';
    if (!is_string($tipo)) throw new InvalidArgumentException('Plano no válido.');
    validarTipoPlanoRed($tipo); ensurePlanoRedSchema($pdo);
    $plano = cargarPlanoRed($pdo, $tipo);
    respuestaPlanoRed(200, ['plano'=>$plano, 'equipos'=>(object)equiposPlanoRed($pdo, array_column($plano['documento']['nodos'], 'equipo_id'))]);
} catch (PlanoRedConflicto $e) { respuestaPlanoRed(409, ['error'=>$e->getMessage()]); }
catch (DomainException $e) { respuestaPlanoRed(403, ['error'=>$e->getMessage()]); }
catch (InvalidArgumentException | JsonException $e) { respuestaPlanoRed(422, ['error'=>$e instanceof JsonException ? 'El formato del plano no es válido.' : $e->getMessage()]); }
catch (Throwable $e) { error_log('plano_red_api: '.$e->getMessage()); respuestaPlanoRed(500, ['error'=>'No se pudo completar la operación. Tus cambios no se han descartado.']); }
