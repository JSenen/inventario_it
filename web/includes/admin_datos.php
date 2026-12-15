<?php
require_once __DIR__.'/mac.php';

function datosCatalogo(): array
{
    // Las columnas de relaciones y estados se consultan aquí y se gestionan desde sus fichas.
    return [
        'equipos' => ['Equipos', 'etiqueta numero_alfil marca modelo numero_serie proveedor coste fecha_compra notas ubicacion departamento seccion_id', 'tipo estado usuario_asignado hostname licencias fecha_baja'],
        'telefonos' => ['Teléfonos', 'etiqueta numero_alfil marca modelo proveedor coste observaciones ubicacion departamento seccion', 'imei numero_serie usuario_asignado estado fecha_alta fecha_baja'],
        'sims' => ['SIM', 'etiqueta numero_alfil numero_corto operador tarifa observaciones', 'numero iccid estado fecha_alta fecha_baja'],
        'materiales' => ['Materiales', 'descripcion categoria stock_minimo proveedor coste_unitario notas', 'referencia unidad stock_actual ubicacion'],
        'ubicaciones' => ['Ubicaciones', 'descripcion', 'nombre'],
        'departamentos' => ['Departamentos', 'descripcion', 'nombre'],
        'secciones' => ['Secciones', 'descripcion', 'nombre'],
        'tipos_equipo' => ['Tipos de equipo', 'descripcion', 'nombre'],
        'tipos_servicio' => ['Servicios', '', 'nombre'],
        'estados_equipo' => ['Estados de equipo', 'descripcion', 'nombre'],
        'redes' => ['Redes', 'notas', 'nombre direccion_red mascara gateway vlan'],
        'ips_equipos' => ['Direcciones IP', 'notas mac', 'equipo_id red_id ip es_principal estado'],
        'pc_monitores' => ['Asignaciones de monitores', '', 'id_pc id_monitor'],
        'equipo_sim' => ['Asignaciones de SIM a equipos', '', 'equipo_id sim_id fecha_asignacion fecha_liberacion'],
        'equipo_dock' => ['Asignaciones de DOCK', '', 'equipo_id dock_equipo_id fecha_asignacion fecha_liberacion'],
        'telefono_sim' => ['Asignaciones de SIM a teléfonos', '', 'telefono_id sim_id fecha_asignacion fecha_liberacion'],
        'materiales_movimientos' => ['Movimientos de material', '', 'material_id equipo_id fecha tipo cantidad motivo usuario notas'],
        'equipos_movimientos' => ['Movimientos de equipos', '', 'id_equipo fecha tipo usuario_destino tecnico estado_origen estado_destino observaciones'],
        'equipos_verificaciones' => ['Verificaciones', '', 'equipo_id fecha ubicacion estado_equipo usuario_verificador ip seccion departamento notas'],
        'averias' => ['Averías de equipos', '', 'equipo_id fecha_reporte fecha_cierre descripcion estado observaciones'],
        'partes_telefono' => ['Partes de teléfonos', '', 'telefono_id fecha tipo observaciones'],
        'renovaciones' => ['Renovaciones de equipos', '', 'equipo_old_id equipo_new_id fecha estado_old ip_move mon_accion firmado'],
        'renovaciones_telefonos' => ['Renovaciones de teléfonos', '', 'telefono_old_id telefono_new_id fecha firmado'],
        'materiales_compatibilidad' => ['Compatibilidad de materiales', '', 'material_id modelo_impresora created_at'],
        'licencias' => ['Licencias', '', 'nombre_software num_licencias fecha_compra fecha_expiracion proveedor'],
        'licencias_asignadas' => ['Asignaciones de licencias', '', 'licencia_id equipo_id fecha_asignacion fecha_liberacion'],
    ];
}

function datosId(string $name): string
{
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $name)) {
        throw new InvalidArgumentException('Identificador de base de datos no válido.');
    }
    return chr(96) . $name . chr(96);
}

function datosEsquema(PDO $pdo): array
{
    $result = [];
    $query = $pdo->query("
        SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE,
               COLUMN_KEY, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE
        FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        ORDER BY ORDINAL_POSITION
    ");
    $metadata = [];
    foreach ($query as $column) {
        $metadata[$column['TABLE_NAME']][$column['COLUMN_NAME']] = $column;
    }
    foreach (datosCatalogo() as $name => [$label, $edit, $read]) {
        if (empty($metadata[$name])) {
            continue;
        }
        $columns = $metadata[$name];
        $primary = array_keys(array_filter($columns, fn($column) => $column['COLUMN_KEY'] === 'PRI'));
        $editable = $primary === ['id'] ? array_intersect_key($columns, array_flip(explode(' ', $edit))) : [];
        $visible = array_intersect_key($columns, array_flip(explode(' ', "id $edit $read")));
        $result[$name] = ['label' => $label, 'columns' => $visible, 'editable' => $editable];
    }
    return $result;
}

function datosValor(array $column, $value)
{
    if ($value === null) {
        if ($column['IS_NULLABLE'] !== 'YES') {
            throw new InvalidArgumentException('Esta columna no admite NULL.');
        }
        return null;
    }
    if (!is_string($value) || strlen($value) > 64000 || !preg_match('/\A.{0,16000}\z/us', $value)) {
        throw new InvalidArgumentException('Valor de texto no válido o demasiado largo.');
    }
    if ($column['COLUMN_NAME'] === 'mac') { $value=normalizarMac($value);if($value===null){if($column['IS_NULLABLE']!=='YES')throw new InvalidArgumentException('La MAC no puede quedar vacía.');return null;} }
    $length = $column['CHARACTER_MAXIMUM_LENGTH'];
    if ($length !== null && preg_match_all('/./us', $value) > (int)$length) {
        throw new InvalidArgumentException('El valor supera la longitud de la columna.');
    }
    $name = $column['COLUMN_NAME'];
    if ($name === 'numero_alfil' && preg_match('/[\r\n]/', $value)) {
        throw new InvalidArgumentException('Número ALFIL debe ocupar una sola línea.');
    }
    if (in_array($name, ['marca', 'modelo', 'operador', 'descripcion', 'categoria'], true)
        && $column['IS_NULLABLE'] === 'NO' && trim($value) === '') {
        throw new InvalidArgumentException('Este campo no admite valores vacíos.');
    }
    switch ($column['DATA_TYPE']) {
        case 'date':
            if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
                || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
                throw new InvalidArgumentException('Usa AAAA-MM-DD para las fechas.');
            }
            break;
        case 'int':
        case 'smallint':
        case 'mediumint':
        case 'tinyint':
        case 'bigint':
            if (!preg_match('/\A\d{1,10}\z/', $value) || (float)$value > 2147483647) {
                throw new InvalidArgumentException('Introduce un entero entre 0 y 2147483647.');
            }
            $value = (string)(int)$value;
            break;
        case 'decimal':
            $scale = (int)$column['NUMERIC_SCALE'];
            $digits = (int)$column['NUMERIC_PRECISION'] - $scale;
            if (!preg_match('/\A(\d+)(?:\.(\d+))?\z/', $value, $parts)
                || strlen(ltrim($parts[1], '0')) > $digits || strlen($parts[2] ?? '') > $scale) {
                throw new InvalidArgumentException('Introduce un importe válido con punto decimal.');
            }
            $value = (ltrim($parts[1], '0') ?: '0') . ($scale ? '.' . str_pad($parts[2] ?? '', $scale, '0') : '');
            break;
        case 'char':
        case 'varchar':
        case 'text':
        case 'tinytext':
        case 'mediumtext':
        case 'longtext':
            break;
        default:
            throw new InvalidArgumentException('Esta columna requiere su formulario específico.');
    }
    return $value;
}

function datosCargarFilas(PDO $pdo, string $table, array $columns, array $ids, bool $lock = false): array
{
    $fields = implode(', ', array_map('datosId', array_unique(array_merge(['id'], $columns))));
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT $fields FROM " . datosId($table)
        . " WHERE id IN ($placeholders) ORDER BY id" . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute($ids);
    return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'id');
}

function datosPrevisualizar(PDO $pdo, string $table, array $editable, array $changes): array
{
    if (!$changes || count($changes) > 200 || count($changes, COUNT_RECURSIVE) > 2200) {
        throw new InvalidArgumentException('Prepara entre 1 y 200 filas, con un máximo de 2000 celdas.');
    }
    $columns = [];
    $catalogs = [
        'ubicacion' => ['ubicaciones', 'nombre'],
        'departamento' => ['departamentos', 'nombre'],
        'seccion' => ['secciones', 'nombre'],
        'seccion_id' => ['secciones', 'id'],
    ];
    $allowed = [];
    foreach (array_intersect_key($catalogs, $editable) as $field => [$catalog, $column]) {
        $allowed[$field] = array_map('strval', $pdo->query('SELECT ' . datosId($column)
            . ' FROM ' . datosId($catalog))->fetchAll(PDO::FETCH_COLUMN));
    }
    foreach ($changes as $id => &$fields) {
        if (!is_int($id) || $id < 1 || !is_array($fields) || !$fields) {
            throw new InvalidArgumentException('Fila no válida.');
        }
        foreach ($fields as $field => &$value) {
            if (!isset($editable[$field])) {
                throw new InvalidArgumentException('La columna no está habilitada para edición.');
            }
            try {
                $value = datosValor($editable[$field], $value);
                if (isset($allowed[$field]) && $value !== null && !in_array($value, $allowed[$field], true)) {
                    throw new InvalidArgumentException('Introduce un valor del catálogo o utiliza NULL.');
                }
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("Fila $id, $field. " . $e->getMessage());
            }
            $columns[$field] = true;
        }
        unset($value);
    }
    unset($fields);
    $rows = datosCargarFilas($pdo, $table, array_keys($columns), array_keys($changes));
    $preview = [];
    foreach ($changes as $id => $fields) {
        if (!isset($rows[$id])) {
            throw new InvalidArgumentException("La fila $id ya no existe.");
        }
        foreach ($fields as $field => $new) {
            $old = isset($rows[$id][$field]) ? (string)$rows[$id][$field] : null;
            if ($old !== $new) {
                $preview[$id][$field] = ['before' => $old, 'after' => $new];
            }
        }
    }
    return $preview;
}

function datosGuardar(PDO $pdo, string $table, array $editable, array $preview): void
{
    $columns = [];
    foreach ($preview as $fields) {
        $columns += $fields;
    }
    if (array_diff_key($columns, $editable)) {
        throw new RuntimeException('Cambió el esquema de la tabla. Vuelve a preparar la edición.');
    }

    $pdo->beginTransaction();
    try {
        $rows = datosCargarFilas($pdo, $table, array_keys($columns), array_keys($preview), true);
        foreach ($preview as $id => $fields) {
            $sets = [];
            $params = [];
            foreach ($fields as $field => $change) {
                $current = isset($rows[$id][$field]) ? (string)$rows[$id][$field] : null;
                if (!isset($rows[$id]) || $current !== $change['before']) {
                    throw new RuntimeException("La fila $id cambió desde la vista previa. Vuelve a preparar la edición.");
                }
                $sets[] = datosId($field) . ' = ?';
                $params[] = $change['after'];
            }
            $params[] = $id;
            $stmt = $pdo->prepare('UPDATE ' . datosId($table) . ' SET ' . implode(', ', $sets) . ' WHERE id = ?');
            $stmt->execute($params);
        }
        logActividad($pdo, 'EDICION_MASIVA', json_encode([
            'tabla' => $table,
            'filas' => array_keys($preview),
            'columnas' => array_keys($columns),
        ], JSON_THROW_ON_ERROR), ['modulo' => 'ADMIN_DATOS','entidad'=>$table,'cambios'=>$preview]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function datosConsultaSql(string $query): array
{
    $host = getenv('INVENTARIO_SQL_HOST') ?: 'db';
    $user = getenv('INVENTARIO_SQL_USER');
    $secret = getenv('INVENTARIO_SQL_PASSWORD');
    if (!$user || !$secret || !preg_match('/\A[a-zA-Z0-9._-]+\z/', $host)) {
        throw new RuntimeException('Configura la cuenta SQL de solo lectura para habilitar la consola.');
    }
    $query = trim($query);
    if (str_ends_with($query, ';')) {
        $query = rtrim(substr($query, 0, -1));
    }
    if (!preg_match('/\ASELECT\b/i', $query) || strlen($query) > 16000) {
        throw new InvalidArgumentException('Introduce una consulta SELECT de hasta 16000 bytes.');
    }

    $pdo = new PDO("mysql:host=$host;dbname=inventario_it;charset=utf8mb4", $user, $secret, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ]);
    $pdo->exec('SET SESSION max_statement_time = 5');
    $pdo->exec('START TRANSACTION READ ONLY');
    $stmt = $pdo->prepare("SELECT * FROM (\n$query\n) AS inventario_consulta LIMIT 501");
    try {
        $stmt->execute();
        $columns = [];
        for ($i = 0; $i < $stmt->columnCount(); $i++) {
            $columns[] = $stmt->getColumnMeta($i)['name'];
        }
        $rows = [];
        $truncated = false;
        $bytes = 0;
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            foreach ($row as $value) {
                $bytes += strlen((string)$value);
            }
            if (count($rows) >= 500 || $bytes > 2_000_000) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }
        return [$columns, $rows, $truncated];
    } finally {
        $stmt->closeCursor();
        $pdo->exec('ROLLBACK');
    }
}

function datosCsvCelda($value): string
{
    $text = (string)($value ?? '');
    return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/', $text) ? "'" . $text : $text;
}
