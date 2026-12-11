<?php if ($seccionSap): ?>
    <tr>
        <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Sección SAP</th>
        <td><?= htmlspecialchars($seccionSap['denominacion'] . ' — ' . $seccionSap['codigo']) ?></td>
    </tr>
    <?php if ($seccionSap['superior_codigo'] !== null): ?>
        <tr>
            <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Ubicación superior de la sección SAP</th>
            <td><?= htmlspecialchars($seccionSap['superior_nombre'] . ' — ' . $seccionSap['superior_codigo']) ?></td>
        </tr>
    <?php endif; ?>
    <?php if ($seccionSap['segundo_superior_codigo'] !== null): ?>
        <tr>
            <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Siguiente nivel superior SAP</th>
            <td><?= htmlspecialchars($seccionSap['segundo_superior_nombre'] . ' — ' . $seccionSap['segundo_superior_codigo']) ?></td>
        </tr>
    <?php endif; ?>
<?php elseif ($nombreSeccion !== null): ?>
    <tr><th>Sección</th><td><?= htmlspecialchars($nombreSeccion) ?></td></tr>
<?php endif; ?>
