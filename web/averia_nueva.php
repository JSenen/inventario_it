<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/includes/averias_ui.php';
inventarioExigirAdmin($pdo);
ensureAveriasSchema($pdo);
$error=null; $equipo=null; $candidatos=[]; $abierta=0;
$equipoId=(int)($_POST['equipo_id'] ?? $_GET['equipo_id'] ?? 0);
$buscar=is_string($_GET['buscar'] ?? null) ? mb_substr(trim($_GET['buscar']),0,100) : '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try { $id=avAbrir($pdo,$equipoId,$_POST); header('Location: averia_ver.php?id='.$id.'&msg=creada'); exit; }
    catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('Apertura avería: '.$e->getMessage()); $error='No se pudo abrir la avería. No se ha guardado ningún cambio.'; }
}
if ($equipoId>0) {
    $s=$pdo->prepare('SELECT id,etiqueta,hostname,numero_serie,estado FROM equipos WHERE id=?'); $s->execute([$equipoId]); $equipo=$s->fetch(PDO::FETCH_ASSOC);
    if (!$equipo) $error='El equipo seleccionado no existe.';
    $s=$pdo->prepare("SELECT id FROM averias WHERE equipo_id=? AND estado='ABIERTA' ORDER BY id DESC LIMIT 1"); $s->execute([$equipoId]); $abierta=(int)$s->fetchColumn();
}
if ($buscar!=='') {
    $s=$pdo->prepare("SELECT e.id,e.etiqueta,e.hostname,e.numero_serie,e.estado,
        (SELECT MIN(a.id) FROM averias a WHERE a.equipo_id=e.id AND a.estado='ABIERTA') AS averia_abierta
        FROM equipos e WHERE e.etiqueta LIKE ? OR e.hostname LIKE ? OR e.numero_serie LIKE ? OR e.id=?
        ORDER BY e.etiqueta,e.hostname,e.id LIMIT 30");
    $b='%'.$buscar.'%'; $s->execute([$b,$b,$b,ctype_digit($buscar)?(int)$buscar:0]); $candidatos=$s->fetchAll(PDO::FETCH_ASSOC);
}
require_once __DIR__.'/includes/header.php';
?>
<link rel="stylesheet" href="assets/averias.css?v=1">
<main class="averias-workspace">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><h1 class="h3">Abrir avería</h1><a class="btn btn-outline-secondary" href="<?= avH(avVolver()) ?>">Volver a averías</a></div>
    <?php avMensajeError($error); ?>
    <?php if (!$equipo): ?>
        <section class="card card-body"><h2 class="h5">1. Selecciona el equipo</h2><form method="get" class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label" for="buscar">Etiqueta, hostname, serie o ID</label><input class="form-control" type="search" id="buscar" name="buscar" value="<?= avH($buscar) ?>" maxlength="100" required></div><div class="col-md-3"><button class="btn btn-primary" type="submit">Buscar equipo</button></div></form>
        <?php if ($buscar!==''): ?>
            <p class="small text-muted mt-3">Se muestran hasta 30 equipos. Concreta la búsqueda si no encuentras el equipo.</p>
            <?php if (!$candidatos): ?><p>No hay equipos que coincidan.</p><?php else: ?>
            <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Equipo</th><th>Serie</th><th>Estado</th><th>Acción</th></tr></thead><tbody><?php foreach ($candidatos as $e): ?><tr><td><?= avH($e['etiqueta'] ?: 'EQ-'.$e['id']) ?><br><small><?= avH($e['hostname']) ?></small></td><td><?= avH($e['numero_serie']) ?></td><td><?= avH($e['estado']) ?></td><td><?php if ($e['averia_abierta']): ?><a href="averia_ver.php?id=<?= (int)$e['averia_abierta'] ?>" class="btn btn-sm btn-outline-primary">Continuar GATI-<?= (int)$e['averia_abierta'] ?></a><?php else: ?><a href="averia_nueva.php?equipo_id=<?= (int)$e['id'] ?>" class="btn btn-sm btn-primary">Seleccionar</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php endif; ?>
        <?php endif; ?></section>
    <?php elseif ($abierta): ?>
        <div class="alert alert-info">Este equipo ya tiene una avería abierta. Continúa su seguimiento para conservar todas las actuaciones juntas.</div><a class="btn btn-primary" href="averia_ver.php?id=<?= $abierta ?>">Abrir GATI-<?= $abierta ?></a>
    <?php else: ?>
        <div class="card card-body mb-3"><p class="mb-1"><strong><?= avH($equipo['etiqueta'] ?: 'EQ-'.$equipoId) ?></strong> · <?= avH($equipo['hostname']) ?> · Serie: <?= avH($equipo['numero_serie']) ?></p><p class="mb-0">Estado actual: <?= avH($equipo['estado']) ?>. Al abrir la avería pasará a <strong>Averiado</strong>. <a href="averia_nueva.php">Elegir otro equipo</a></p></div>
        <section class="card card-body"><h2 class="h5 mb-3">2. Describe la avería y su seguimiento</h2><form method="post" data-confirm-message="Se abrirá la avería y el equipo pasará a estado Averiado. ¿Confirmar?" data-confirm-title="Abrir avería"><input type="hidden" name="equipo_id" value="<?= $equipoId ?>"><?php avCampos($_POST); ?><div class="mt-3 d-flex gap-2"><button class="btn btn-primary" type="submit">Abrir avería</button><a class="btn btn-outline-secondary" href="<?= avH(avVolver()) ?>">Cancelar</a></div></form></section>
    <?php endif; ?>
</main>
<?php require_once __DIR__.'/includes/footer.php'; ?>
