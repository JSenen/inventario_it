<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/config.php';
require __DIR__ . '/includes/directorio_tip.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
exigirDirectorioTip($pdo);
$_SESSION['directorio_tip_csrf'] ??= bin2hex(random_bytes(32));
function tipH($valor): string { return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$error = null;
$persona = ['tip'=>'', 'rango'=>'', 'nombre'=>'', 'apellidos'=>'', 'correo'=>'', 'movil'=>'', 'extension'=>''];
$tip = strtoupper(trim((string)($_GET['tip'] ?? '')));
if ($tip !== '' && !preg_match('/\A[A-Z0-9-]{1,20}\z/', $tip)) { http_response_code(400); exit('TIP no válida.'); }
$editar = false;
$filas = [];
$busqueda = '';
if ($tip !== '') {
    $stmt = $pdo->prepare('SELECT * FROM directorio_tip WHERE tip=?');
    $stmt->execute([$tip]);
    $ficha = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($ficha) { $persona = $ficha; $editar = true; }
    else $persona['tip'] = $tip;
    auditarDirectorioTip($pdo, 'CONSULTAR', $tip);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['directorio_tip_csrf'], $csrf)) { logActividad($pdo,'CSRF_RECHAZADO','Formulario rechazado por sesión o token no válido.',['modulo'=>'AUTH','nivel'=>'SECURITY']); http_response_code(403); exit('Formulario no válido.'); }
    try {
        $accion = $_POST['accion'] ?? '';
        if ($accion === 'guardar') {
            $persona = array_intersect_key($_POST, $persona);
            $editar = ($_POST['editar'] ?? '') === '1';
            guardarPersonaTip($pdo, $_POST, $editar);
            header('Location: directorio_tip.php?tip=' . rawurlencode(strtoupper(trim($_POST['tip']))) . '&guardado=1', true, 303);
            exit;
        } elseif ($accion === 'eliminar') {
            if (($_POST['confirmar_eliminacion'] ?? '') !== '1') throw new InvalidArgumentException('Confirma la eliminación de la ficha.');
            $tipBorrar = strtoupper(trim((string)($_POST['tip'] ?? '')));
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('DELETE FROM directorio_tip WHERE tip=?');
            $stmt->execute([$tipBorrar]);
            auditarDirectorioTip($pdo, 'ELIMINAR', $tipBorrar);
            $pdo->commit();
            header('Location: directorio_tip.php?eliminado=1', true, 303);
            exit;
        } elseif ($accion === 'buscar') {
            $busqueda = trim((string)($_POST['buscar'] ?? ''));
            if (preg_match_all('/./us', $busqueda) > 150) throw new InvalidArgumentException('La búsqueda es demasiado larga.');
            auditarDirectorioTip($pdo, 'BUSCAR');
        } else throw new InvalidArgumentException('Acción no válida.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = (int)($e->errorInfo[1] ?? 0) === 1062 ? 'Esa TIP ya tiene ficha. Búscala para editarla.' : 'No se pudo completar la operación.';
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
$mostrarListado = $tip === '' && !isset($_GET['nuevo']) && ($_POST['accion'] ?? '') !== 'guardar';
if ($mostrarListado) {
    try {
        $orden = $_POST['ordenar'] ?? $_POST['orden'] ?? 'tip';
        $listado = listarPersonasTip($pdo, $busqueda, (int)($_POST['pagina'] ?? 1), is_string($orden) ? $orden : 'tip');
        $ordenActual = ($listado['desc'] ? '-' : '') . $listado['campo'];
        $filas = $listado['filas'];
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') auditarDirectorioTip($pdo, 'LISTAR');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $mostrarListado = false;
    }
}
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
    <h2>Directorio privado por TIP</h2>
    <p class="text-muted">Acceso exclusivo de superusuario. Los nombres y correos no se incorporan al inventario, recibos ni exportaciones habituales. Las consultas y cambios quedan registrados.</p>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= tipH($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['guardado'])): ?><div class="alert alert-success" role="status">Ficha guardada.</div><?php endif; ?>
    <?php if (isset($_GET['eliminado'])): ?><div class="alert alert-success" role="status">Ficha personal eliminada. Las asignaciones por TIP se conservan.</div><?php endif; ?>
    <form id="buscar-directorio" method="post" class="d-flex gap-2 mb-3">
        <input type="hidden" name="orden" value="<?= tipH($ordenActual ?? 'tip') ?>">
        <input type="hidden" name="csrf" value="<?= tipH($_SESSION['directorio_tip_csrf']) ?>">
        <input type="hidden" name="accion" value="buscar">
        <label for="buscar-persona" class="visually-hidden">Buscar por TIP, rango, nombre o apellidos</label>
        <input type="search" id="buscar-persona" name="buscar" class="form-control" maxlength="150" value="<?= tipH($busqueda) ?>" placeholder="TIP, rango, nombre o apellidos" autocomplete="off">
        <button class="btn btn-primary">Buscar</button>
        <a href="directorio_tip.php" class="btn btn-outline-secondary text-nowrap">Ver listado</a>
        <a href="directorio_tip.php?nuevo=1" class="btn btn-outline-primary text-nowrap">Nueva ficha</a>
    </form>
    <?php if ($mostrarListado): ?>
        <h3 class="h5">Listado por TIP</h3>
        <p class="small text-muted" aria-live="polite"><?= (int)$listado['total'] ?> fichas · Página <?= (int)$listado['pagina'] ?> de <?= (int)$listado['paginas'] ?> · Orden <?= $listado['desc'] ? 'descendente' : 'ascendente' ?> por <?= COLUMNAS_DIRECTORIO_TIP[$listado['campo']] ?></p>
        <div class="table-responsive"><table class="table"><thead><tr>
        <?php foreach (COLUMNAS_DIRECTORIO_TIP as $clave => $titulo):
            $activa = $listado['campo'] === $clave;
            $invertir = $activa && !$listado['desc'];
        ?>
            <th scope="col" <?= $activa ? 'aria-sort="'.($listado['desc'] ? 'descending' : 'ascending').'"' : '' ?>>
                <button type="submit" form="buscar-directorio" name="ordenar" value="<?= $invertir ? '-' : '' ?><?= $clave ?>"
                    class="btn btn-link p-0 fw-bold text-nowrap text-decoration-none"
                    aria-label="Ordenar por <?= $titulo ?> en orden <?= $invertir ? 'descendente' : 'ascendente' ?>">
                    <?= $titulo ?> <span aria-hidden="true"><?= $activa ? ($listado['desc'] ? '↓' : '↑') : '↕' ?></span>
                </button>
            </th>
        <?php endforeach; ?>
            <th scope="col">Ficha</th></tr></thead><tbody>
        <?php foreach ($filas as $fila): ?>
            <tr><td><?= tipH($fila['tip']) ?></td><td><?= tipH($fila['rango']) ?></td><td><?= tipH($fila['nombre']) ?></td><td><?= tipH($fila['apellidos']) ?></td><td><?= tipH($fila['correo'] ?? '—') ?></td><td><?= tipH($fila['movil'] ?? '—') ?></td><td><?= tipH($fila['extension'] ?? '—') ?></td><td><a href="directorio_tip.php?tip=<?= rawurlencode($fila['tip']) ?>">Consultar / editar</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$filas): ?><tr><td colspan="8">No hay fichas que coincidan.</td></tr><?php endif; ?>
        </tbody></table></div>
        <?php if ($listado['paginas'] > 1): ?>
        <form method="post" class="d-flex gap-2 mb-3" aria-label="Páginas del directorio">
            <input type="hidden" name="csrf" value="<?= tipH($_SESSION['directorio_tip_csrf']) ?>"><input type="hidden" name="accion" value="buscar"><input type="hidden" name="buscar" value="<?= tipH($busqueda) ?>">
            <input type="hidden" name="orden" value="<?= tipH($ordenActual ?? 'tip') ?>">
            <button name="pagina" value="<?= (int)$listado['pagina'] - 1 ?>" class="btn btn-outline-secondary" <?= $listado['pagina'] <= 1 ? 'disabled' : '' ?>>Anterior</button>
            <button name="pagina" value="<?= (int)$listado['pagina'] + 1 ?>" class="btn btn-outline-secondary" <?= $listado['pagina'] >= $listado['paginas'] ? 'disabled' : '' ?>>Siguiente</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($tip !== '' || isset($_GET['nuevo']) || ($_POST['accion'] ?? '') === 'guardar'): ?>
        <div class="card"><div class="card-body">
            <h3 class="h5"><?= $editar ? 'Ficha personal' : 'Nueva ficha personal' ?></h3>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= tipH($_SESSION['directorio_tip_csrf']) ?>">
                <input type="hidden" name="accion" value="guardar"><input type="hidden" name="editar" value="<?= $editar ? '1' : '0' ?>">
                <div class="row g-3 mb-3">
                <?php foreach (['tip'=>['TIP',20], 'rango'=>['Rango / empleo (opcional)',100], 'nombre'=>['Nombre',100], 'apellidos'=>['Apellidos',150], 'correo'=>['Correo (opcional)',150], 'movil'=>['Móvil (opcional)',30], 'extension'=>['Extensión (opcional)',20]] as $campo=>[$etiqueta,$longitud]): ?>
                    <div class="col-md-6"><label for="persona-<?= $campo ?>" class="form-label"><?= tipH($etiqueta) ?></label><input id="persona-<?= $campo ?>" name="<?= $campo ?>" type="<?= $campo === 'correo' ? 'email' : (in_array($campo, ['movil','extension'], true) ? 'tel' : 'text') ?>" class="form-control" maxlength="<?= $longitud ?>" value="<?= tipH($persona[$campo] ?? '') ?>" <?= in_array($campo,['tip','nombre','apellidos'],true) ? 'required' : '' ?> <?= $campo === 'tip' && $editar ? 'readonly' : '' ?>></div>
                <?php endforeach; ?>
                </div>
                <button class="btn btn-primary">Guardar ficha</button>
                <?php if ($editar): ?><a href="usuario_asociado.php?tip=<?= rawurlencode($persona['tip']) ?>" class="btn btn-outline-secondary">Ver activos por TIP</a><?php endif; ?>
            </form>
            <?php if ($editar): ?>
            <form method="post" class="mt-3">
                <input type="hidden" name="csrf" value="<?= tipH($_SESSION['directorio_tip_csrf']) ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="tip" value="<?= tipH($persona['tip']) ?>">
                <label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="confirmar_eliminacion" value="1" required> Confirmo que quiero eliminar esta ficha personal.</label>
                <button class="btn btn-outline-danger">Eliminar ficha personal</button>
            </form>
            <?php endif; ?>
        </div></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
