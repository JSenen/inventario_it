<?php
require_once 'auth.php';
if (($_SESSION['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Acceso restringido.');
}
require_once __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
    <h2>Eliminar un departamento</h2>
    <p>La eliminación se gestiona por ubicación para conservar los departamentos compartidos con otras sedes.</p>
    <p>En el árbol, pulsa «Eliminar departamento». Si contiene secciones, equipos o teléfonos, selecciona otro departamento de la misma ubicación para trasladarlos.</p>
    <a class="btn btn-primary" href="ubicaciones_sap_revision.php">Abrir árbol de ubicaciones</a>
    <a class="btn btn-outline-secondary" href="admin_catalogos.php?tab=departamentos">Volver a departamentos</a>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
