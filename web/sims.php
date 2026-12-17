<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/sims_schema.php';
require_once __DIR__ . '/includes/ubicaciones_resumen.php';
require_once __DIR__ . '/includes/ubicaciones_consulta.php';
$historico = ($_GET['historico'] ?? '0') === '1';
$contextoUbicaciones = uaContextoConsulta($pdo);
$resumenUbicaciones = uaResumen($pdo, 'sim', true);
require_once 'includes/header.php';

ensureSimsSchema($pdo);


// Total SIMs
$totalSims = (int)$pdo->query("SELECT COUNT(*) FROM sims WHERE estado <> 'Baja definitiva'")->fetchColumn();

// SIMs disponibles
$totalSimsDisponibles = (int)$pdo->query("SELECT COUNT(*) FROM sims WHERE estado = 'Disponible'")->fetchColumn();

// SIMs en baja
$totalSimsBaja = (int)$pdo->query("SELECT COUNT(*) FROM sims WHERE estado = 'Baja'")->fetchColumn();

// SIMs en botiquin
$totalSimsBotiquin = (int)$pdo->query("SELECT COUNT(*) FROM sims WHERE estado = 'Botiquín'")->fetchColumn();


$operadores = $pdo->query("
    SELECT DISTINCT operador
    FROM sims
    WHERE estado " . ($historico ? '=' : '<>') . " 'Baja definitiva' AND operador IS NOT NULL AND operador <> ''
    ORDER BY operador ASC
")->fetchAll(PDO::FETCH_COLUMN);


?>
<div class="container mt-4">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0"><?= $historico ? 'Histórico de SIM · Baja definitiva' : 'Tarjetas SIM' ?></h1>
        <a href="sims.php<?= $historico ? '' : '?historico=1' ?>" class="btn btn-outline-secondary"><?= $historico ? 'Volver al listado general' : 'Ver histórico de bajas definitivas' ?></a>
        <a href="sims_nuevo.php" class="btn btn-primary">Nueva SIM</a>
    </div>

    <?php if (!$historico): ?>
    <details class="filter-options mb-3">
        <summary>Resumen</summary>
    <div class="row mb-4">
         <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-success h-100">
                <div class="card-body">
                    <h5 class="card-title">SIMs totales</h5>
                    <p class="fs-3"><?= $totalSims ?></p>
                </div>
            </div>
        </div>

        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-warning h-100">
                <div class="card-body">
                    <h5 class="card-title">SIMs disponibles</h5>
                    <p class="fs-3"><?= $totalSimsDisponibles ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-secondary h-100">
                <div class="card-body">
                    <h5 class="card-title">SIMs Botiquín</h5>
                    <p class="fs-3"><?= $totalSimsBotiquin ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-danger h-100">
                <div class="card-body">
                    <h5 class="card-title">SIMs baja</h5>
                    <p class="fs-3"><?= $totalSimsBaja ?></p>
                </div>
            </div>
        </div>
    </div>
<?php uaMostrarResumen($resumenUbicaciones, 'Distribución actual de SIM (sin bajas definitivas)'); ?>
    </details>

    <?php else: ?>
    <p class="alert alert-dark">Solo bajas definitivas. Estos registros quedan fuera del listado general y sus estadísticas.</p>
    <?php endif; ?>

    <!-- Filtros -->
    <div class="card mb-3">
        <div class="card-body py-2">
            <details class="filter-options">
                <summary>Filtros</summary>
                <div class="row g-2 align-items-end">
                    <div class="col-sm-4 col-md-3 col-lg-2">
                        <label class="form-label mb-0 small text-muted">Estado</label>
                        <select id="filtroEstado" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($historico ? ['Baja definitiva'] : ['Disponible', 'Asignada', 'Averiada', 'Baja', 'Botiquín'] as $estadoFiltro): ?>
                                <option value="<?= htmlspecialchars($estadoFiltro) ?>"><?= htmlspecialchars($estadoFiltro) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-3 col-lg-2">
                        <label class="form-label mb-0 small text-muted">Operador</label>
                        <select id="filtroOperador" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($operadores as $op): ?>
                                <option value="<?= htmlspecialchars($op) ?>"><?= htmlspecialchars($op) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php uaMostrarFiltrosConsulta($contextoUbicaciones); ?>
                    <div class="col-sm-4 col-md-3 col-lg-2 d-flex">
                        <button id="limpiarFiltros" class="btn btn-outline-secondary btn-sm w-100">Limpiar</button>
                    </div>
                </div>
            </details>
        </div>
    </div>

    <table id="tablaSims" class="table table-striped table-bordered">
        <thead>
            <tr>
                <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> ALFIL</th>
                <th>Etiqueta</th>
                <th>Número</th>
                <th>Número corto</th>
                <th>ICCID</th>
                <th>Operador</th>
                <th>PUK</th>
                <th>Estado</th>
                <th>Ubicación física / SAP</th>
                <th>Acciones</th>
            </tr>
        </thead>
    </table>
</div>
<!-- DataTables (puedes pasar a local más adelante si quieres) -->
<!-- jQuery local -->
<script src="vendor/jquery/jquery-3.7.1.min.js"></script>

<!-- DataTables núcleo -->
<script src="vendor/datatables/js/dataTables.min.js"></script>

<!-- Extensión Buttons -->
<script src="vendor/datatables/js/dataTables.buttons.min.js"></script>
<script src="vendor/datatables/js/jszip.min.js"></script>
<script src="vendor/datatables/js/pdfmake.min.js"></script>
<script src="vendor/datatables/js/vfs_fonts.js"></script>
<script src="vendor/datatables/js/buttons.html5.min.js"></script>
<script src="vendor/datatables/js/buttons.print.min.js"></script>

<!-- Idioma español -->
<script src="vendor/datatables/i18n/es-ES.json"></script>
<script>
$(document).ready(function () {

    $('#tablaSims').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        stateSave: true,
        stateSaveParams: function (settings, data) { data.historico = <?= $historico ? '1' : '0' ?>; },
        stateLoadParams: function (settings, data) { return data.historico === <?= $historico ? '1' : '0' ?>; },
        dom: 'Bfrtip',
        buttons: [
            'copy',
            {
                text: 'Excel',
                action: function (e, dt, node, config) {

                    var params = dt.ajax.params();

                    var query = $.param(params);

                    window.location.href = 'sims_export.php?' + query;
                }
            },
            'csv',
            'print'
        ],

        columns: [
            { data: 'numero_alfil' },
            { data: 'etiqueta' },
            { data: 'numero' },
            { data: 'numero_corto' },
            { data: 'iccid' },
            { data: 'operador' },
            { data: 'puk' },
            { data: 'estado' },
            { data: 'ubicacion' },
            { data: 'acciones', orderable: false, searchable: false }
        ],
        ajax: {
            url: 'sims_data.php',
            type: 'GET',
            data: function (d) {
                d.historico = <?= $historico ? '1' : '0' ?>;
                d.ubicacion = $('#filtroUbicacion').val() || '';
                d.departamento_fisico = $('#filtroDepartamentoFisico').val() || '';
                d.seccion_id = $('#filtroSeccion').val() || '';
                d.sap = $('#filtroSap').val() || '';
                d.estado   = $('#filtroEstado').val() || '';
                d.operador = $('#filtroOperador').val() || '';
            }
        },
           // 👇 AÑADIMOS ESTO
        createdRow: function (row, data, dataIndex) {
            // Índice de la columna "Estado"
            // ID(0), Imagen(1), Nº serie(2), Tipo(3), Marca(4),
            // Usuario(5), Servicio(6), Ubicación(7),
            // IP principal(8), Red(9), Estado(10), Acciones(11)

            var indiceEstado = 7;

            var $celda = $(this.api().cell(row, indiceEstado).node());
            var estado = $celda.text().toLowerCase().trim();

            if (estado === 'asignada') {
                $celda.addClass('estado-activo');
            } else if (estado === 'averiada') {
                $celda.addClass('estado-averiado');
            } else if (estado === 'baja') {
                $celda.addClass('estado-baja');
            } else if ( estado === 'disponible') {
                $celda.addClass('estado-almacen');
             
        }
        },

        // Traducción al castellano
        language: {
            search: "Buscar:",
            searchPlaceholder: "Número, ICCID, operador…",
            url: 'vendor/datatables/i18n/es-ES.json'
        }
    });

    $('#filtroEstado, #filtroOperador, #filtroUbicacion, #filtroDepartamentoFisico, #filtroSeccion, #filtroSap').on('change', function () {
        $('#tablaSims').DataTable().ajax.reload();
    });

    $('#limpiarFiltros').on('click', function () {
        $('#filtroEstado, #filtroUbicacion, #filtroDepartamentoFisico, #filtroSeccion, #filtroSap').val('');
        $('#filtroOperador').val('');
        $('#tablaSims').DataTable().ajax.reload();
    });

});
</script>

<?php require_once 'includes/footer.php'; ?>
