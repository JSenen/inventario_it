<?php
require_once 'auth.php';
require_once 'config.php';
require_once __DIR__ . '/includes/ubicaciones_resumen.php';
require_once __DIR__ . '/includes/ubicaciones_consulta.php';
$historico = ($_GET['historico'] ?? '0') === '1';
$contextoUbicaciones = uaContextoConsulta($pdo);
$resumenUbicaciones = uaResumen($pdo, 'telefono', true);
require_once 'includes/header.php';

// ------ Datos resumen ------

// Total teléfonos
$totalTelefonos = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado <> 'Baja definitiva'")->fetchColumn();

// Teléfonos activos
$totalTelefonosActivos = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado = 'Activo'")->fetchColumn();

// Teléfonos almacén
$totalTelefonosAlmacen = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado = 'Almacén'")->fetchColumn();

// Telefonos Averiados
$totalTelefonosAveriados = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado = 'Averiado'")->fetchColumn();

// Telefonos en baja
$totalTelefonosBaja = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado = 'Baja'")->fetchColumn();

// Telefonos en Extraviado
$totalTelefonosExtraviados = (int)$pdo->query("SELECT COUNT(*) FROM telefonos WHERE estado = 'Extraviado'")->fetchColumn();

$operadoresFiltro = $pdo->query("
    SELECT DISTINCT operador
    FROM sims
    WHERE operador IS NOT NULL AND operador <> ''
    ORDER BY operador ASC
")->fetchAll(PDO::FETCH_COLUMN);


// ------ SIMs asignadas por operador ------
$sqlOperador = "
    SELECT operador, COUNT(*) AS total
    FROM sims
    WHERE estado <> 'Baja definitiva'
    GROUP BY operador
";
$simPorOperador = $pdo->query($sqlOperador)->fetchAll(PDO::FETCH_ASSOC);

?>

<!--<div class="container mt-4">-->

    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0"><?= $historico ? 'Histórico de teléfonos · Baja definitiva' : 'Teléfonos' ?></h1>
        <a href="telefonos.php<?= $historico ? '' : '?historico=1' ?>" class="btn btn-outline-secondary"><?= $historico ? 'Volver al listado general' : 'Ver histórico de bajas definitivas' ?></a>
        <a href="telefonos_nuevo.php" class="btn btn-primary">Nuevo teléfono</a>
    </div>

    <?php if (!$historico): ?>
    <details class="filter-options mb-3">
        <summary>Resumen</summary>
    <div class="row mb-4">

        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card border-primary">
                <div class="card-body">
                    <h5 class="card-title">Teléfonos totales</h5>
                    <p class="fs-3"><?= $totalTelefonos ?></p>
                </div>
            </div>
        </div>

        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-secondary h-100">
                <div class="card-body">
                    <h5 class="card-title">Teléfonos almacén</h5>
                    <p class="fs-3"><?= $totalTelefonosAlmacen ?></p>
                </div>
            </div>
        </div>

        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-success h-100">
                <div class="card-body py-2">
                    <h5 class="card-title">Teléfonos activos</h5>
                    <p class="fs-3"><?= $totalTelefonosActivos ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-warning h-100">
                <div class="card-body">
                    <h5 class="card-title">Teléfonos averiados</h5>
                    <p class="fs-3"><?= $totalTelefonosAveriados ?></p>
                </div>
            </div>
        </div>      
        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-danger h-100">
                <div class="card-body">
                    <h5 class="card-title">Teléfonos baja</h5>
                    <p class="fs-3"><?= $totalTelefonosBaja ?></p>
                </div>
            </div>
        </div>  
        <div class="col-md-2 col-sm-4 mb-2">
            <div class="card text-bg-black h-100">
                <div class="card-body">
                    <h5 class="card-title">Teléfonos Extraviados</h5>
                    <p class="fs-3"><?= $totalTelefonosExtraviados ?></p>
                </div>
            </div>
        </div>  
       
    </div>

    <!-- DOS COLUMNAS -->
    <div class="row g-3 mb-4">

        <!-- SIM POR OPERADOR -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header">SIMs por operador</div>
                <div class="card-body">
                    <?php if (!$simPorOperador): ?>
                        <p class="text-muted">No hay datos.</p>
                    <?php else: ?>
                        <table class="table table-sm table-striped">
                            <thead>
                                <tr>
                                    <th>Operador</th>
                                    <th class="text-end">SIMs</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($simPorOperador as $o): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($o['operador'] ?: 'Desconocido') ?></td>
                                        <td class="text-end"><?= (int)$o['total'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
<?php uaMostrarResumen($resumenUbicaciones, 'Distribución actual de teléfonos (sin bajas definitivas)'); ?>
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
                    <div class="col-sm-3 col-md-2">
                        <label class="form-label mb-0 small text-muted">Estado</label>
                        <select id="filtroEstado" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($historico ? ['Baja definitiva'] : ['Activo', 'Averiado', 'Baja', 'Prestado', 'Almacén', 'Extraviado'] as $estadoFiltro): ?>
                                <option value="<?= htmlspecialchars($estadoFiltro) ?>"><?= htmlspecialchars($estadoFiltro) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php uaMostrarFiltrosConsulta($contextoUbicaciones); ?>
                    <div class="col-sm-3 col-md-3">
                        <label class="form-label mb-0 small text-muted">Operador SIM</label>
                        <select id="filtroOperador" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($operadoresFiltro as $op): ?>
                                <option value="<?= htmlspecialchars($op) ?>"><?= htmlspecialchars($op) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-3 col-md-2">
                        <label class="form-label mb-0 small text-muted">SIM asignada</label>
                        <select id="filtroSim" class="form-select form-select-sm">
                            <option value="">Todas</option>
                            <option value="con">Con SIM</option>
                            <option value="sin">Sin SIM</option>
                        </select>
                    </div>
                    <div class="col-sm-12 col-md-2 d-flex">
                        <button id="limpiarFiltros" class="btn btn-outline-secondary btn-sm w-100">Limpiar</button>
                    </div>
                </div>
            </details>
        </div>
    </div>

    <!-- LISTADO -->
    <table id="tablaTelefonos" class="table table-striped table-bordered">
        <thead>
            <tr>
                <th><img src="assets/sap-logo.svg" class="sap-logo-icon" width="26" height="13" alt=""> ALFIL</th>
                <th>Etiqueta</th>
                <th>Imagen</th>
                <th>Marca / Modelo</th>
                <th>Nº Serie</th>
                <th>IMEI</th>
                <th>Usuario</th>
                <th>Ubicación física / SAP</th>
                <th>SIM nº</th>
                <th>Operador</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>
    </table>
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
<!--</div>-->

<script>
$(document).ready(function () {
    $('#tablaTelefonos').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: 'telefonos_data.php',
            type: 'GET',
            data: function (d) {
                d.historico = <?= $historico ? '1' : '0' ?>;
                d.ubicacion = $('#filtroUbicacion').val() || '';
                d.departamento_fisico = $('#filtroDepartamentoFisico').val() || '';
                d.seccion_id = $('#filtroSeccion').val() || '';
                d.sap = $('#filtroSap').val() || '';
                d.estado       = $('#filtroEstado').val() || '';

                d.operador     = $('#filtroOperador').val() || '';
                d.sim_asignada = $('#filtroSim').val() || '';
            }
        },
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
            action: function (e, dt) {
            var params = dt.ajax.params();

            var query = $.param(params);

            window.location.href = 'telefonos_export.php?' + query;
            }
        },
        'csv',
        'print'
        ],

        columns: [
            { data: 'numero_alfil' },
            { data: 'etiqueta' },
            { data: 'imagen', orderable: false, searchable: false },
            { data: 'marca_modelo' },
            { data: 'numero_serie' },
            { data: 'imei' },
            { data: 'usuario_asignado' },
            { data: 'departamento' },
            { data: 'sim_numero' },
            { data: 'sim_operador' },
            { data: 'estado' },
            { data: 'acciones', orderable: false, searchable: false }
        ],
        createdRow: function (row, data, dataIndex) {
            // Índice de la columna "Estado"
            var indiceEstado = 10;

            var $celda = $(this.api().cell(row, indiceEstado).node());
            var estado = $celda.text().toLowerCase().trim()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '');

            if (estado === 'activo') {
                $celda.addClass('estado-activo');
            } else if (estado === 'averiado') {
                $celda.addClass('estado-averiado');
            } else if (estado === 'baja') {
                $celda.addClass('estado-baja');
            } else if (estado === 'baja definitiva') {
                $celda.addClass('estado-baja-definitiva');
            } else if ( estado === 'almacen') {
                $celda.addClass('estado-almacen');
            } else if (estado === 'prestado') {
                $celda.addClass('estado-prestado');
            }   

           

            
        },
        

        // Traducción al castellano
        language: {
            search: "Buscar:",
            searchPlaceholder: "Etiqueta, IMEI, usuario…",
            url: 'vendor/datatables/i18n/es-ES.json'
        }
    });

    $('#filtroEstado, #filtroUbicacion, #filtroDepartamentoFisico, #filtroSeccion, #filtroSap, #filtroOperador, #filtroSim').on('change', function () {
        $('#tablaTelefonos').DataTable().ajax.reload();
    });

    $('#limpiarFiltros').on('click', function () {
        $('#filtroEstado').val('');
        $('#filtroUbicacion, #filtroDepartamentoFisico, #filtroSeccion, #filtroSap').val('');
        $('#filtroOperador').val('');
        $('#filtroSim').val('');
        $('#tablaTelefonos').DataTable().ajax.reload();
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>

