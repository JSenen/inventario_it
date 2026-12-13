<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}
require_once __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
    <h2>Eliminar una sección</h2>
    <p>La eliminación se gestiona por ubicación y departamento para conservar las secciones compartidas con otras ramas.</p>
    <p>En el árbol, pulsa «Eliminar sección». Si tiene equipos o teléfonos, selecciona otra sección de la misma rama para trasladarlos.</p>
    <a class="btn btn-primary" href="ubicaciones_sap_revision.php">Abrir árbol de ubicaciones</a>
    <a class="btn btn-outline-secondary" href="admin_catalogos.php?tab=secciones">Volver a secciones</a>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
