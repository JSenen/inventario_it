<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/equipos_export_consulta.php';
[$stmt, $contexto] = equiposExportConsulta($pdo, $_GET);

// Cabeceras para que el navegador lo trate como Excel
$filename = "equipos_export_" . date("Ymd_His") . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Cache-Control: max-age=0");

// Importante para caracteres especiales
echo "\xEF\xBB\xBF";

// Comenzamos una tabla HTML que Excel entiende perfectamente
?>
<table border="1">
    <thead>
        <tr>
            <th>ID</th>
            <th>Etiqueta</th>
            <th>Número serie</th>
            <th>Tipo</th>
            <th>Marca</th>
            <th>Modelo</th>
            <th>Usuario</th>
            <th>Ubicación física actual (ruta completa)</th>
            <th>Ubicación técnica SAP actual</th>
            <th>Departamento anterior (referencia)</th>
            <th>Sección anterior (referencia)</th>
            <th>Servicio</th>
            <th>Ubicación anterior (referencia)</th>
            <th>IP principal</th>
            <th>Estado</th>
        </tr>
    </thead>
    <tbody>
        <?php while ($row = $stmt->fetch(PDO::FETCH_ASSOC)): $actual = uaTextoConsulta($contexto, $row); ?>
            <tr>
                <td><?= htmlspecialchars($row['id']) ?></td>
                <td><?= htmlspecialchars($row['etiqueta'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['numero_serie'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['tipo'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['marca'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['modelo'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['usuario_asignado'] ?? '') ?></td>
                <td><?= htmlspecialchars($actual['fisica']) ?></td>
                <td><?= htmlspecialchars($actual['sap']) ?></td>
                <td><?= htmlspecialchars($row['departamento'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['seccion_nombre'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['hostname'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['ubicacion'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['ip_principal'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['estado'] ?? '') ?></td>
            </tr>
        <?php endwhile; ?>
    </tbody>
</table>
<?php
exit;
