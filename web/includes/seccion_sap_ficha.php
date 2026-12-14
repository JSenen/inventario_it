<?php if ($nombreDepartamento !== null || $departamentoSap): ?>
    <tr>
        <th><?php if ($departamentoSap): ?><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> <?php endif; ?>Departamento anterior · referencia</th>
        <td>
            <?= htmlspecialchars(trim($nombreDepartamento ?? '') ?: ($departamentoSap['denominacion'] ?? '')) ?>
            <?php if ($departamentoSap): ?>
                <span class="fw-semibold" title="<?= htmlspecialchars($departamentoSap['denominacion']) ?>">· <?= htmlspecialchars($departamentoSap['codigo']) ?></span>
            <?php endif; ?>
        </td>
    </tr>
<?php endif; ?>
<?php if ($seccionSap): ?>
    <tr>
        <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> Sección</th>
        <td>
            <?= htmlspecialchars(trim($nombreSeccion ?? '') ?: $seccionSap['denominacion']) ?>
            <span class="fw-semibold" title="<?= htmlspecialchars($seccionSap['denominacion']) ?>">· <?= htmlspecialchars($seccionSap['codigo']) ?></span>
        </td>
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
    <tr><th>Sección anterior · referencia</th><td><?= htmlspecialchars($nombreSeccion) ?></td></tr>
<?php endif; ?>
