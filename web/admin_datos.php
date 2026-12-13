<?php
require_once __DIR__ . '/auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido a administradores.');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/logger.php';
require_once __DIR__ . '/includes/admin_datos.php';

function datosH($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$_SESSION['datos_csrf'] ??= bin2hex(random_bytes(32));
$schema = datosEsquema($pdo);
$tab = ($_GET['tab'] ?? '') === 'sql' ? 'sql' : 'tablas';
require_once __DIR__ . '/includes/directorio_tip.php';
$puedeConsolaSql = puedeDirectorioTip($pdo);
if ($tab === 'sql' && !$puedeConsolaSql) { http_response_code(403); exit('La consola SQL requiere permiso de superusuario.'); }
$table = is_string($_GET['tabla'] ?? null) && isset($schema[$_GET['tabla']]) ? $_GET['tabla'] : array_key_first($schema);
$definition = $schema[$table] ?? ['columns' => [], 'editable' => []];
$columns = $definition['columns'];
$editable = $definition['editable'];
$sort = is_string($_GET['orden'] ?? null) && isset($columns[$_GET['orden']]) ? $_GET['orden'] : array_key_first($columns);
$direction = ($_GET['dir'] ?? '') === 'desc' ? 'DESC' : 'ASC';
$search = '';
if (is_string($_GET['q'] ?? null) && preg_match('/\A.{0,200}/us', trim($_GET['q']), $match)) {
    $search = $match[0];
}
$filter = is_string($_GET['campo'] ?? null) && isset($columns[$_GET['campo']]) ? $_GET['campo'] : '';
$page = max(1, (int)($_GET['pagina'] ?? 1));
$perPage = (int)($_GET['por_pagina'] ?? 50);
if (!in_array($perPage, [25, 50, 100, 200], true)) {
    $perPage = 50;
}
$error = '';
$preview = [];
$draftToken = '';
$sql = '';
$sqlResult = null;
$pending = [];
$sqlEnabled = getenv('INVENTARIO_SQL_USER') && getenv('INVENTARIO_SQL_PASSWORD');

$listParams = ['tabla' => $table, 'campo' => $filter, 'q' => $search, 'orden' => $sort, 'dir' => strtolower($direction), 'por_pagina' => $perPage];
$listUrl = 'admin_datos.php?' . http_build_query($listParams + ['pagina' => $page]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['accion'] ?? '';
    try {
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || !hash_equals($_SESSION['datos_csrf'], $csrf)) {
            throw new InvalidArgumentException('La sesión del formulario ha caducado. Recarga la página.');
        }

        if ($action === 'sql' && $tab === 'sql' && is_string($_POST['sql'] ?? null)) {
            $sql = $_POST['sql'];
            if (getenv('INVENTARIO_SQL_USER') === $user) {
                throw new RuntimeException('La consola necesita una cuenta distinta a la de la aplicación.');
            }
            $sqlResult = datosConsultaSql($sql);
        } elseif ($action === 'preview' && $tab === 'tablas' && $editable) {
            $payload = $_POST['cambios'] ?? '';
            if (!is_string($payload) || strlen($payload) > 400000) {
                throw new InvalidArgumentException('El lote es demasiado grande.');
            }
            $changes = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
            $pending = is_array($changes) ? $changes : [];
            $preview = datosPrevisualizar($pdo, $table, $editable, $pending);
            if (!$preview) {
                throw new InvalidArgumentException('No hay cambios respecto a la base de datos.');
            }
            $draftToken = bin2hex(random_bytes(32));
            $_SESSION['datos_borrador'] = ['token' => $draftToken, 'table' => $table, 'preview' => $preview, 'expires' => time() + 900];
        } elseif ($action === 'save' && $tab === 'tablas' && $editable) {
            $draft = $_SESSION['datos_borrador'] ?? [];
            $token = $_POST['borrador'] ?? '';
            if (!isset($draft['token']) || !is_string($token) || !hash_equals($draft['token'], $token)
                || $draft['table'] !== $table || $draft['expires'] < time()) {
                throw new InvalidArgumentException('La vista previa ha caducado. Prepara el lote de nuevo.');
            }
            unset($_SESSION['datos_borrador']);
            datosGuardar($pdo, $table, $editable, $draft['preview']);
            $_SESSION['datos_guardado'] = count($draft['preview']);
            header('Location: ' . $listUrl, true, 303);
            exit;
        } else {
            throw new InvalidArgumentException('Acción no disponible.');
        }
    } catch (PDOException $e) {
        error_log('admin_datos: ' . $e->getMessage());
        $native = (int)($e->errorInfo[1] ?? 0);
        $error = $tab === 'sql'
            ? 'La consulta ha fallado. Comprueba los permisos, los nombres de las columnas y la sintaxis de MariaDB.'
            : ($native === 1062 ? 'Hay un valor duplicado. Se ha revertido el lote.' : 'La base de datos rechazó el lote. Se han revertido los cambios.');
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    } catch (JsonException $e) {
        $error = 'El contenido del lote no es válido.';
    }
}

$rows = [];
$total = 0;
$lastPage = 1;
if ($tab === 'tablas' && $columns) {
    $where = '';
    $params = [];
    if ($search !== '') {
        $searchColumns = $filter === '' ? array_keys($columns) : [$filter];
        $terms = array_map(fn($name) => 'LOCATE(?, CAST(' . datosId($name) . ' AS CHAR)) > 0', $searchColumns);
        $where = ' WHERE (' . implode(' OR ', $terms) . ')';
        $params = array_fill(0, count($terms), $search);
    }

    $fields = implode(', ', array_map('datosId', array_keys($columns)));
    $from = ' FROM ' . datosId($table) . $where;
    $order = ' ORDER BY ' . datosId($sort) . ' ' . $direction;
    if ($sort !== 'id' && isset($columns['id'])) {
        $order .= ', id';
    }
    if (isset($_GET['csv'])) {
        $stmt = $pdo->prepare("SELECT $fields$from$order LIMIT 10000");
        $stmt->execute($params);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $table . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_keys($columns), ';', '"', '');
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            fputcsv($out, array_map('datosCsvCelda', $row), ';', '"', '');
        }
        exit;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*)$from");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $lastPage = max(1, (int)ceil($total / $perPage));
    $page = min($page, $lastPage);
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("SELECT $fields$from$order LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$saved = $_SESSION['datos_guardado'] ?? null;
unset($_SESSION['datos_guardado']);
require_once __DIR__ . '/includes/header.php';
?>

<header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <h1 class="h3 mb-0">Editor de datos</h1>
    <nav class="nav nav-pills" aria-label="Herramientas de datos">
        <a class="nav-link <?= $tab === 'tablas' ? 'active' : '' ?>" href="admin_datos.php">Tablas</a>
        <?php if ($puedeConsolaSql): ?><a class="nav-link <?= $tab === 'sql' ? 'active' : '' ?>" href="admin_datos.php?tab=sql">Consola SQL</a><?php endif; ?>
    </nav>
</header>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= datosH($error) ?></div>
<?php endif; ?>
<?php if ($saved !== null): ?>
    <div class="alert alert-success" role="status">Cambios guardados en <?= (int)$saved ?> filas.</div>
<?php endif; ?>

<?php if ($tab === 'sql'): ?>
    <section class="card mb-3">
        <div class="card-body">
            <?php if (!$sqlEnabled): ?>
                <p class="mb-0">La consola se habilita con una cuenta MariaDB de solo lectura y permisos de consulta sobre las tablas de inventario.</p>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= datosH($_SESSION['datos_csrf']) ?>">
                    <input type="hidden" name="accion" value="sql">
                    <label class="form-label fw-semibold" for="sql">Consulta SELECT</label>
                    <textarea class="form-control font-monospace mb-3" id="sql" name="sql" rows="8" maxlength="16000" spellcheck="false" required placeholder="SELECT id, etiqueta, marca, modelo FROM equipos ORDER BY id"><?= datosH($sql) ?></textarea>
                    <button class="btn btn-primary" type="submit">Ejecutar consulta</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <?php if ($sqlResult !== null): ?>
        <?php [$resultColumns, $resultRows, $truncated] = $sqlResult; ?>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <p class="mb-0" role="status"><?= count($resultRows) ?> filas<?= $truncated ? ' · Resultado limitado' : '' ?></p>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="datos-export-sql">Exportar resultados CSV</button>
        </div>
        <div class="table-responsive border rounded">
            <table class="table table-sm table-striped mb-0" id="datos-resultados">
                <thead><tr><?php foreach ($resultColumns as $column): ?><th scope="col"><?= datosH($column) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                    <?php foreach ($resultRows as $row): ?>
                        <tr><?php foreach ($row as $value): ?><td><?= datosH($value) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php elseif (!$columns): ?>
    <p class="text-muted">No se han encontrado tablas de inventario.</p>
<?php else: ?>
    <form method="get" class="card card-body mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="tabla">Tabla</label>
                <select class="form-select" name="tabla" id="tabla">
                    <?php foreach ($schema as $name => $meta): ?>
                        <option value="<?= datosH($name) ?>" <?= $name === $table ? 'selected' : '' ?>><?= datosH($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="campo">Buscar en</label>
                <select class="form-select" name="campo" id="campo">
                    <option value="">Todas las columnas</option>
                    <?php foreach ($columns as $name => $meta): ?>
                        <option value="<?= datosH($name) ?>" <?= $name === $filter ? 'selected' : '' ?>><?= datosH($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md">
                <label class="form-label" for="q">Texto</label>
                <input class="form-control" id="q" name="q" value="<?= datosH($search) ?>" maxlength="200">
            </div>
            <div class="col-md-auto">
                <label class="form-label" for="por_pagina">Filas por página</label>
                <select class="form-select" name="por_pagina" id="por_pagina">
                    <?php foreach ([25, 50, 100, 200] as $limit): ?>
                        <option value="<?= $limit ?>" <?= $limit === $perPage ? 'selected' : '' ?>><?= $limit ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-auto">
                <button class="btn btn-primary" type="submit">Aplicar</button>
            </div>
        </div>
    </form>

    <?php if ($preview): ?>
        <section class="card mb-3" aria-labelledby="datos-preview">
            <div class="card-body">
                <h2 class="h5" id="datos-preview">Confirmar cambios en <?= count($preview) ?> filas</h2>
                <div class="table-responsive mb-3" style="max-height: 45vh">
                    <table class="table table-sm">
                        <thead><tr><th>Fila</th><th>Columna</th><th>Antes</th><th>Después</th></tr></thead>
                        <tbody>
                            <?php foreach ($preview as $id => $fields): ?>
                                <?php foreach ($fields as $field => $change): ?>
                                    <tr>
                                        <td><?= (int)$id ?></td>
                                        <td><?= datosH($field) ?></td>
                                        <td><?php if ($change['before'] === null): ?><code>NULL</code><?php else: ?><?= datosH($change['before']) ?><?php endif; ?></td>
                                        <td><?php if ($change['after'] === null): ?><code>NULL</code><?php else: ?><?= datosH($change['after']) ?><?php endif; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <form method="post" class="d-flex gap-2">
                    <input type="hidden" name="csrf" value="<?= datosH($_SESSION['datos_csrf']) ?>">
                    <input type="hidden" name="accion" value="save">
                    <input type="hidden" name="borrador" value="<?= datosH($draftToken) ?>">
                    <button class="btn btn-success" type="submit">Guardar cambios</button>
                    <a class="btn btn-outline-secondary" href="<?= datosH($listUrl) ?>">Cancelar lote</a>
                </form>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($editable && $rows): ?>
        <form class="card card-body mb-3" id="datos-editar" method="post">
            <input type="hidden" name="csrf" value="<?= datosH($_SESSION['datos_csrf']) ?>">
            <input type="hidden" name="accion" value="preview">
            <input type="hidden" name="cambios" id="datos-cambios">
            <script type="application/json" id="datos-pendientes"><?= json_encode($preview ? [] : $pending, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="datos-columna">Columna</label>
                    <select class="form-select" id="datos-columna">
                        <?php foreach ($editable as $name => $meta): ?>
                            <option value="<?= datosH($name) ?>"><?= datosH($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md">
                    <label class="form-label" for="datos-valor">Valor para las filas seleccionadas</label>
                    <input class="form-control" id="datos-valor">
                </div>
                <div class="col-md-auto">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="datos-null">
                        <label class="form-check-label" for="datos-null">Usar NULL</label>
                    </div>
                </div>
                <div class="col-md-auto d-flex flex-wrap gap-2">
                    <button class="btn btn-outline-primary" type="button" id="datos-aplicar">Aplicar a selección</button>
                    <button class="btn btn-primary" type="submit">Revisar cambios</button>
                </div>
            </div>
            <details class="mt-3">
                <summary>Pegar un rango desde Excel</summary>
                <label for="datos-pegar" class="form-label mt-2">Pega texto tabulado con una cabecera que incluya id y los nombres de las columnas.</label>
                <textarea class="form-control font-monospace mb-2" id="datos-pegar" rows="4" placeholder="id&#9;marca&#9;modelo"></textarea>
                <button type="button" class="btn btn-outline-primary btn-sm" id="datos-importar">Preparar rango</button>
            </details>
            <p class="form-text mb-0 mt-2" id="datos-estado" role="status">También puedes editar cada celda marcada en la tabla.</p>
        </form>
    <?php endif; ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <p class="mb-0"><?= $total ?> filas · Página <?= $page ?> de <?= $lastPage ?><?= !$editable ? ' · Solo consulta' : '' ?></p>
        <a class="btn btn-outline-secondary btn-sm" href="admin_datos.php?<?= datosH(http_build_query($listParams + ['csv' => 1])) ?>">Exportar CSV<?= $total > 10000 ? ' (primeras 10 000 filas)' : '' ?></a>
    </div>
    <div class="table-responsive border rounded mb-3">
        <table class="table table-striped table-hover table-sm align-middle mb-0" id="datos-tabla">
            <thead class="table-light">
                <tr>
                    <?php if ($editable): ?><th scope="col"><input type="checkbox" class="form-check-input" id="datos-todos" aria-label="Seleccionar filas de la página"></th><?php endif; ?>
                    <?php foreach ($columns as $name => $meta): ?>
                        <?php $orderParams = array_replace($listParams, ['orden' => $name, 'dir' => $sort === $name && $direction === 'ASC' ? 'desc' : 'asc']); ?>
                        <th scope="col" class="text-nowrap">
                            <a class="link-body-emphasis" href="admin_datos.php?<?= datosH(http_build_query($orderParams)) ?>"><?= datosH($name) ?><?= $sort === $name ? ($direction === 'ASC' ? ' ↑' : ' ↓') : '' ?></a>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr data-id="<?= (int)($row['id'] ?? 0) ?>">
                        <?php if ($editable): ?><td><input type="checkbox" class="form-check-input datos-seleccion" aria-label="Seleccionar fila <?= (int)$row['id'] ?>"></td><?php endif; ?>
                        <?php foreach ($columns as $name => $meta): ?>
                            <?php $value = $row[$name]; ?>
                            <td>
                                <?php if (isset($editable[$name])): ?>
                                    <textarea class="form-control form-control-sm" style="min-width: 10rem" rows="1" data-campo="<?= datosH($name) ?>" data-null="<?= $value === null ? '1' : '0' ?>" placeholder="<?= $value === null ? 'NULL' : '' ?>" aria-label="<?= datosH($name) ?>, fila <?= (int)$row['id'] ?>">
<?= datosH($value) ?></textarea>
                                <?php else: ?>
                                    <span class="text-nowrap"><?= datosH($value ?? '—') ?></span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$rows): ?><p class="p-3 mb-0 text-muted">No hay filas con este filtro.</p><?php endif; ?>
    </div>
    <nav class="d-flex gap-2" aria-label="Paginación">
        <?php if ($page > 1): ?><a class="btn btn-outline-secondary btn-sm" href="admin_datos.php?<?= datosH(http_build_query($listParams + ['pagina' => $page - 1])) ?>">Anterior</a><?php endif; ?>
        <?php if ($page < $lastPage): ?><a class="btn btn-outline-secondary btn-sm" href="admin_datos.php?<?= datosH(http_build_query($listParams + ['pagina' => $page + 1])) ?>">Siguiente</a><?php endif; ?>
    </nav>
<?php endif; ?>

<script src="assets/js/admin_datos.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
