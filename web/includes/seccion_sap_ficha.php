<?php if ($seccionSap): ?>
    <tr>
        <th>Sección SAP</th>
        <td><?= htmlspecialchars($seccionSap['denominacion'] . ' — ' . $seccionSap['codigo']) ?></td>
    </tr>
    <?php if ($seccionSap['superior_codigo'] !== null): ?>
        <tr>
            <th>Ubicación superior de la sección SAP</th>
            <td><?= htmlspecialchars($seccionSap['superior_nombre'] . ' — ' . $seccionSap['superior_codigo']) ?></td>
        </tr>
    <?php endif; ?>
    <?php if ($seccionSap['segundo_superior_codigo'] !== null): ?>
        <tr>
            <th>Siguiente nivel superior SAP</th>
            <td><?= htmlspecialchars($seccionSap['segundo_superior_nombre'] . ' — ' . $seccionSap['segundo_superior_codigo']) ?></td>
        </tr>
    <?php endif; ?>
<?php elseif ($nombreSeccion !== null): ?>
    <tr><th>Sección</th><td><?= htmlspecialchars($nombreSeccion) ?></td></tr>
<?php endif; ?>
