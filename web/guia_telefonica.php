<?php
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

define('GUIA_TELEFONICA_PUBLICA', true);
$entradas = [];
$error = false;
try {
    require __DIR__.'/config.php';
    $nodos = $pdo->query('SELECT id, nombre, padre_id, nivel FROM ubicaciones_fisicas')
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $filas = $pdo->query("SELECT DISTINCT extension, fisica_id FROM telefonos_ip
        WHERE estado = 'Activo' AND TRIM(extension) <> '' ORDER BY extension, fisica_id");
    foreach ($filas as $fila) {
        $id = $fila['fisica_id'];
        $ruta = [];
        $vistos = [];
        while (isset($nodos[$id]) && !isset($vistos[$id])) {
            $vistos[$id] = true;
            $nodo = $nodos[$id];
            array_unshift($ruta, $nodo);
            $id = $nodo['padre_id'];
        }
        $lugares = $unidades = [];
        foreach ($ruta as $nodo) {
            if ($nodo['nivel'] === 'ubicacion') $lugares[] = $nodo['nombre'];
            else $unidades[] = $nodo['nombre'];
        }
        $entradas[] = [trim($fila['extension']), implode(' → ', $lugares), implode(' → ', $unidades)];
    }
    usort($entradas, static fn($a, $b) => strnatcmp($a[0], $b[0]));
} catch (PDOException $e) {
    http_response_code(503);
    $error = true;
}
function guiaH(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Guía telefónica</title>
<link rel="stylesheet" href="vendor/bootstrap/css/bootstrap.min.css">
<style>
body{background:#f1f5f9;color:#163352}
main{max-width:980px;margin:auto;padding:clamp(16px,4vw,48px) 16px}
header{background:#12375b;color:white;padding:clamp(20px,4vw,36px);border-radius:18px}
h1{font-weight:700;letter-spacing:-.03em}
header p{color:#d5e9fb}
input[type=search]{border:0;padding:14px 18px;font-size:1.05rem}
table{table-layout:fixed}
.table>:not(caption)>*>*{padding:15px;vertical-align:middle;overflow-wrap:anywhere}
thead th{font-size:.9rem;background:#e4edf6!important}
tbody th{font-size:1.15rem;color:#095c99!important}
th:first-child{width:20%}
@media(max-width:600px){
thead{position:absolute;clip-path:inset(100%);width:1px;height:1px;overflow:hidden}
tbody tr{display:block;border-bottom:1px solid #d5e0eb;padding:10px 0}
.table tbody tr>*{display:block;width:100%;border:0;padding:3px 14px}
tbody td:before{content:attr(data-label) " · ";color:#53687d;font-size:.85rem}
}
</style>
</head>
<body>
<main>
<header>
<h1>Guía telefónica</h1>
<p>Consulta las extensiones activas por ubicación, departamento o sección.</p>
<?php if (!$error): ?>
<label class="visually-hidden" for="buscar">Buscar por extensión o ubicación</label>
<input id="buscar" type="search" class="form-control" placeholder="Buscar número o ubicación…" autocomplete="off" hidden>
<?php endif ?>
</header>
<?php if ($error): ?>
<p class="alert alert-warning mt-4">La guía no está disponible en este momento. Inténtalo más tarde.</p>
<?php else: ?>
<div class="d-flex justify-content-between align-items-center my-3">
<strong id="total" role="status">Resultados (<?= count($entradas) ?>)</strong>
<button id="limpiar" type="button" class="btn btn-link" hidden>Limpiar búsqueda</button>
</div>
<div class="bg-white shadow-sm rounded-3 overflow-hidden">
<table class="table table-hover mb-0" aria-label="Extensiones activas">
<thead><tr><th scope="col">Extensión</th><th scope="col">Ubicación</th><th scope="col">Departamento y sección</th></tr></thead>
<tbody>
<?php foreach ($entradas as [$extension, $lugar, $unidad]): ?>
<tr>
<th scope="row"><?= guiaH($extension) ?></th>
<td data-label="Ubicación"><?= guiaH($lugar !== '' ? $lugar : 'Sin asignar') ?></td>
<td data-label="Unidad"><?= guiaH($unidad !== '' ? $unidad : '—') ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
<p id="vacio" class="p-4 mb-0 text-center" <?= $entradas ? 'hidden' : '' ?>><?= $entradas ? 'No hay coincidencias. Prueba con otro número o lugar.' : 'No hay extensiones activas.' ?></p>
</div>
<script>
const campo = document.getElementById('buscar');
const limpiar = document.getElementById('limpiar');
const normalizar = texto => texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const filas = Array.from(document.querySelectorAll('tbody tr'), fila => {
    const numero = fila.cells[0].textContent.replace(/[ -]/g, '');
    return {fila, texto: normalizar(fila.textContent + ' ' + numero)};
});
function filtrar() {
    const palabras = normalizar(campo.value.trim()).split(/\s+/);
    let cantidad = 0;
    for (const {fila, texto} of filas) {
        fila.hidden = !palabras.every(palabra => texto.includes(palabra));
        if (!fila.hidden) cantidad++;
    }
    document.getElementById('total').textContent = 'Resultados (' + cantidad + ')';
    document.getElementById('vacio').hidden = cantidad > 0;
    limpiar.hidden = !campo.value;
}
campo.hidden = false;
campo.addEventListener('input', filtrar);
limpiar.addEventListener('click', () => { campo.value = ''; filtrar(); campo.focus(); });
filtrar();
</script>
<?php endif ?>
</main>
</body>
</html>