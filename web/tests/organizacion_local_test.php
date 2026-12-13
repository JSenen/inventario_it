<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Integración sobre tablas TEMPORARY: nunca modifica las tablas persistentes.
require __DIR__ . '/../config.php';
require __DIR__.'/fixtures_logs.php';
prepararLogsTemporales($pdo);
require __DIR__ . '/../includes/secciones_departamento.php';
require __DIR__ . '/../includes/organizacion_local.php';
require __DIR__ . '/../includes/telefonia_organizacion.php';
function comprobar($condicion, $mensaje) { if (!$condicion) throw new RuntimeException($mensaje); }
foreach (['ubicaciones', 'departamentos', 'secciones'] as $tabla) {
    $pdo->exec("CREATE TEMPORARY TABLE $tabla (id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100), descripcion VARCHAR(255), extension VARCHAR(20), correo VARCHAR(150), ubicacion_tecnica_sap VARCHAR(100), secciones_configuradas INT DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$pdo->exec('CREATE TEMPORARY TABLE ramas_locales (ubicacion VARCHAR(100) COLLATE utf8mb4_bin, departamento VARCHAR(100) COLLATE utf8mb4_bin, seccion VARCHAR(100) COLLATE utf8mb4_bin, PRIMARY KEY (ubicacion, departamento, seccion)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE secciones_excluidas (ubicacion VARCHAR(100) COLLATE utf8mb4_bin, departamento VARCHAR(100) COLLATE utf8mb4_bin, seccion VARCHAR(100) COLLATE utf8mb4_bin, PRIMARY KEY (ubicacion, departamento, seccion)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE departamentos_excluidos (ubicacion VARCHAR(100) COLLATE utf8mb4_bin, departamento VARCHAR(100) COLLATE utf8mb4_bin, PRIMARY KEY (ubicacion, departamento)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE ramas_extensiones (ubicacion VARCHAR(100) COLLATE utf8mb4_bin, departamento VARCHAR(100) COLLATE utf8mb4_bin, seccion VARCHAR(100) COLLATE utf8mb4_bin, extension VARCHAR(20), PRIMARY KEY (ubicacion, departamento, seccion)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE equipos (id INT AUTO_INCREMENT PRIMARY KEY, ubicacion VARCHAR(100), departamento VARCHAR(100), seccion_id INT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE telefonos (id INT AUTO_INCREMENT PRIMARY KEY, ubicacion VARCHAR(100), departamento VARCHAR(100), seccion VARCHAR(100)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE equivalencias_sap (ubicacion VARCHAR(100), departamento VARCHAR(100), seccion VARCHAR(100), departamento_sap VARCHAR(100), seccion_sap VARCHAR(100), PRIMARY KEY (ubicacion, departamento, seccion)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec('CREATE TEMPORARY TABLE departamentos_secciones (departamento_id INT, seccion_id INT, PRIMARY KEY(departamento_id,seccion_id)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO ubicaciones (nombre, ubicacion_tecnica_sap) VALUES ('Zona', 'SAP-SEDE')");
$pdo->exec("INSERT INTO departamentos (nombre, secciones_configuradas) VALUES ('Personal',1),('Logística',1)");
$pdo->exec("INSERT INTO secciones (nombre) VALUES ('Secretaría')");
$pdo->exec("INSERT INTO equipos (ubicacion,departamento,seccion_id) VALUES ('Zona','Personal',1),('Zona','Logística',1),('Puerto','Personal',1)");
$pdo->exec("INSERT INTO telefonos (ubicacion,departamento,seccion) VALUES ('Zona','Personal','Secretaría'),('Zona','Logística','Secretaría')");
$pdo->exec("INSERT INTO equivalencias_sap VALUES ('ZONA','PERSONAL','SECRETARÍA','DEP1','SEC1'),('ZONA','LOGÍSTICA','SECRETARÍA','DEP2','SEC2')");
$origen = ['ubicacion'=>'ZONA','departamento'=>'PERSONAL','seccion'=>'SECRETARÍA'];
renombrarRamaLocal($pdo, $origen, 'seccion', 'Administración');
comprobar($pdo->query('SELECT seccion_id FROM equipos WHERE id=2')->fetchColumn() == 1, 'Sección homónima de otro departamento alterada');
comprobar($pdo->query('SELECT seccion_id FROM equipos WHERE id=3')->fetchColumn() == 1, 'Otra ubicación alterada');
comprobar($pdo->query('SELECT seccion FROM telefonos WHERE id=1')->fetchColumn() === 'Administración', 'Teléfono no corregido');
comprobar($pdo->query("SELECT seccion_sap FROM equivalencias_sap WHERE seccion='ADMINISTRACIÓN'")->fetchColumn() === 'SEC1', 'Equivalencia perdida');
comprobar($pdo->query('SELECT COUNT(*) FROM departamentos_secciones')->fetchColumn() == 1, 'Secciones permitidas fuera de alcance');
$origen['seccion'] = 'ADMINISTRACIÓN';
renombrarRamaLocal($pdo, $origen, 'departamento', 'Gestión');
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=1')->fetchColumn() === 'Gestión', 'Departamento no corregido');
renombrarRamaLocal($pdo, ['ubicacion'=>'ZONA','departamento'=>'GESTIÓN','seccion'=>'ADMINISTRACIÓN'], 'ubicacion', 'Sede central');
comprobar($pdo->query("SELECT ubicacion_tecnica_sap FROM ubicaciones WHERE nombre='Sede central'")->fetchColumn() === 'SAP-SEDE', 'Código de sede perdido');
comprobar($pdo->query('SELECT ubicacion FROM equipos WHERE id=2')->fetchColumn() === 'Sede central', 'Ubicación no aplicada a la rama completa');
$pdo->exec("INSERT INTO equivalencias_sap VALUES ('SEDE CENTRAL','GESTIÓN','SECRETARÍA','DISTINTO',NULL)");
try {
    renombrarRamaLocal($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'GESTIÓN','seccion'=>'ADMINISTRACIÓN'], 'seccion', 'Secretaría');
    throw new LogicException('No se detectó la colisión SAP');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'equivalencias SAP diferentes'), 'Error inesperado: '.$e->getMessage());
}
comprobar($pdo->query('SELECT seccion FROM telefonos WHERE id=1')->fetchColumn() === 'Administración', 'La colisión no revirtió el cambio');
$pdo->exec("UPDATE equivalencias_sap SET departamento_sap='DEP1', seccion_sap='SEC1' WHERE departamento_sap='DISTINTO'");
renombrarRamaLocal($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'GESTIÓN','seccion'=>'ADMINISTRACIÓN'], 'seccion', 'Secretaría');
comprobar($pdo->query("SELECT COUNT(*) FROM equivalencias_sap WHERE departamento='GESTIÓN'")->fetchColumn() == 1, 'Equivalencias compatibles no agrupadas');
echo "OK: alcance, homónimos, teléfonos, catálogos, SAP, colisión y agrupación compatible\n";
$pdo->exec("INSERT INTO ubicaciones (nombre, ubicacion_tecnica_sap) VALUES ('Otra sede', 'OTRO-SAP')");
try {
    renombrarRamaLocal($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'GESTIÓN','seccion'=>'SECRETARÍA'], 'ubicacion', 'Otra sede');
    throw new LogicException('No se detectó la colisión de sede');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'códigos SAP de sede diferentes'), 'Error inesperado en sede');
}
comprobar($pdo->query('SELECT ubicacion FROM equipos WHERE id=1')->fetchColumn() === 'Sede central', 'Colisión de sede alteró los equipos');
echo "OK: colisión de códigos de sede bloqueada\n";

$grupoSap = ['ubicacion'=>'SEDE CENTRAL','departamento'=>'GESTIÓN','seccion'=>'SECRETARÍA'];
crearSeccionLocal($pdo, $grupoSap, 'Jefe Conductores');
crearSeccionLocal($pdo, $grupoSap, 'Jefe Conductores');
comprobar($pdo->query('SELECT COUNT(*) FROM ramas_locales')->fetchColumn() == 1, 'Sección propia duplicada');
$relaciones = cargarSeccionesPorDepartamento($pdo);
comprobar(seccionPermitida($relaciones, 'Sede central', 'Gestión', 'Jefe Conductores'), 'Sección propia no disponible');
comprobar(!seccionPermitida($relaciones, 'Puerto', 'Logística', 'Jefe Conductores'), 'Sección propia filtrada fuera de su rama');
$catalogo = ['DEP1'=>['denominacion'=>'Departamento de Material Móvil'], 'SEC1'=>['denominacion'=>'Equipo Conductores']];
confirmarOrganizacionSap($pdo, $grupoSap, 'DEP1', 'SEC1', $catalogo, true);
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=1')->fetchColumn() === 'Departamento de Material Móvil', 'Confirmar SAP no renombró departamento');
comprobar($pdo->query('SELECT seccion FROM telefonos WHERE id=1')->fetchColumn() === 'Equipo Conductores', 'Confirmar SAP no renombró sección');
comprobar($pdo->query('SELECT departamento FROM ramas_locales')->fetchColumn() === 'DEPARTAMENTO DE MATERIAL MÓVIL', 'Sección propia no siguió al departamento');
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=3')->fetchColumn() === 'Personal', 'Confirmar SAP alteró otra sede');
$antes = $pdo->query('SELECT departamento FROM equipos WHERE id=2')->fetchColumn();
confirmarOrganizacionSap($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'LOGÍSTICA','seccion'=>'SECRETARÍA'], 'DEP1', null, $catalogo, false);
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=2')->fetchColumn() === $antes, 'Opción conservar nombres ignorada');
// Un nombre SAP demasiado largo debe revertir también la equivalencia inicial.
$catalogo['LARGO'] = ['denominacion'=>str_repeat('x', 101)];
try {
    confirmarOrganizacionSap($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'LOGÍSTICA','seccion'=>'SECRETARÍA'], 'LARGO', null, $catalogo, true);
    throw new LogicException('No se validó longitud del nombre SAP');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), '100 caracteres'), 'Error inesperado al validar nombre SAP');
}
comprobar($pdo->query("SELECT departamento_sap FROM equivalencias_sap WHERE departamento='LOGÍSTICA'")->fetchColumn() === 'DEP1', 'Error SAP no revirtió equivalencia');
echo "OK: confirmar SAP, nombres oficiales, secciones propias sin activos, aislamiento y transacción completa\n";

$grupoBorrar = ['ubicacion'=>'SEDE CENTRAL','departamento'=>'DEPARTAMENTO DE MATERIAL MÓVIL','seccion'=>'EQUIPO CONDUCTORES'];
try {
    eliminarSeccionLocal($pdo, $grupoBorrar);
    throw new LogicException('Se eliminó una sección ocupada sin destino');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'contiene equipos'), 'Error inesperado al bloquear sección ocupada');
}
try {
    eliminarSeccionLocal($pdo, $grupoBorrar, ['ubicacion'=>'PUERTO','departamento'=>'PERSONAL','seccion'=>'SECRETARÍA']);
    throw new LogicException('Se aceptó un destino fuera de la rama');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'misma ubicación'), 'Error inesperado validando destino');
}
$destino = $grupoBorrar;
$destino['seccion'] = 'JEFE CONDUCTORES';
eliminarSeccionLocal($pdo, $grupoBorrar, $destino);
comprobar($pdo->query('SELECT seccion FROM telefonos WHERE id=1')->fetchColumn() === 'JEFE CONDUCTORES', 'Teléfono no trasladado');
comprobar($pdo->query('SELECT s.nombre FROM equipos e JOIN secciones s ON s.id=e.seccion_id WHERE e.id=1')->fetchColumn() === 'Jefe Conductores', 'Equipo no trasladado');
comprobar($pdo->query('SELECT seccion_id FROM equipos WHERE id=3')->fetchColumn() == 1, 'El borrado afectó otra ubicación');
comprobar($pdo->query("SELECT COUNT(*) FROM equivalencias_sap WHERE departamento='DEPARTAMENTO DE MATERIAL MÓVIL' AND seccion='EQUIPO CONDUCTORES'")->fetchColumn() == 0, 'Equivalencia eliminada aún presente');
$relaciones = cargarSeccionesPorDepartamento($pdo);
comprobar(!seccionPermitida($relaciones, $grupoBorrar['ubicacion'], $grupoBorrar['departamento'], $grupoBorrar['seccion']), 'Sección eliminada disponible en formularios');
crearSeccionLocal($pdo, $destino, 'Sección vacía');
$vacia = $destino;
$vacia['seccion'] = 'SECCIÓN VACÍA';
eliminarSeccionLocal($pdo, $vacia);
comprobar($pdo->query("SELECT COUNT(*) FROM ramas_locales WHERE seccion='SECCIÓN VACÍA'")->fetchColumn() == 0, 'Sección vacía no eliminada');
comprobar($pdo->query("SELECT COUNT(*) FROM secciones WHERE nombre='Sección vacía'")->fetchColumn() == 1, 'Se borró el catálogo compartido');
crearSeccionLocal($pdo, $destino, 'Sección vacía');
comprobar(seccionPermitida(cargarSeccionesPorDepartamento($pdo), $vacia['ubicacion'], $vacia['departamento'], $vacia['seccion']), 'No se pudo recrear la sección');
echo "OK: eliminación vacía, bloqueo sin destino, traslado, aislamiento, exclusión y recreación\n";

renombrarRamaLocal($pdo, $destino, 'departamento', 'Material móvil corregido');
$relaciones = cargarSeccionesPorDepartamento($pdo);
comprobar(!seccionPermitida($relaciones, 'Sede central', 'Material móvil corregido', 'Equipo Conductores'), 'Renombrar el departamento perdió la exclusión');
echo "OK: exclusiones conservadas al renombrar departamento\n";

$depOrigen = ['ubicacion'=>'SEDE CENTRAL','departamento'=>'MATERIAL MÓVIL CORREGIDO','seccion'=>'JEFE CONDUCTORES'];
$depDestino = ['ubicacion'=>'SEDE CENTRAL','departamento'=>'LOGÍSTICA','seccion'=>'SECRETARÍA'];
try {
    eliminarDepartamentoLocal($pdo, $depOrigen);
    throw new LogicException('Departamento ocupado eliminado sin traslado');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'contiene secciones'), 'Error inesperado en departamento ocupado');
}
try {
    eliminarDepartamentoLocal($pdo, $depOrigen, ['ubicacion'=>'PUERTO','departamento'=>'PERSONAL','seccion'=>'SECRETARÍA']);
    throw new LogicException('Destino de otra sede aceptado');
} catch (RuntimeException $e) {
    comprobar(str_contains($e->getMessage(), 'misma ubicación'), 'Error inesperado en sede destino');
}
$pdo->exec("INSERT INTO ramas_locales VALUES ('SEDE CENTRAL','LOGÍSTICA','JEFE CONDUCTORES')");
$pdo->exec("INSERT INTO equivalencias_sap VALUES ('SEDE CENTRAL','MATERIAL MÓVIL CORREGIDO','JEFE CONDUCTORES','ORIGEN',NULL), ('SEDE CENTRAL','LOGÍSTICA','JEFE CONDUCTORES','DESTINO',NULL)");
eliminarDepartamentoLocal($pdo, $depOrigen, $depDestino);
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=1')->fetchColumn() === 'LOGÍSTICA', 'Equipo no trasladado al departamento');
comprobar($pdo->query('SELECT departamento FROM telefonos WHERE id=1')->fetchColumn() === 'LOGÍSTICA', 'Teléfono no trasladado al departamento');
comprobar($pdo->query('SELECT departamento FROM equipos WHERE id=3')->fetchColumn() === 'Personal', 'Otra sede alterada al eliminar departamento');
comprobar($pdo->query("SELECT COUNT(*) FROM ramas_locales WHERE departamento='MATERIAL MÓVIL CORREGIDO'")->fetchColumn() == 0, 'Ramas origen no retiradas');
comprobar($pdo->query("SELECT COUNT(*) FROM ramas_locales WHERE departamento='LOGÍSTICA' AND seccion='SECCIÓN VACÍA'")->fetchColumn() == 1, 'Sección sin activos perdida');
comprobar($pdo->query("SELECT departamento_sap FROM equivalencias_sap WHERE departamento='LOGÍSTICA' AND seccion='JEFE CONDUCTORES'")->fetchColumn() === 'DESTINO', 'Equivalencia destino alterada');
comprobar($pdo->query("SELECT COUNT(*) FROM equivalencias_sap WHERE departamento='MATERIAL MÓVIL CORREGIDO'")->fetchColumn() == 0, 'Equivalencias origen no retiradas');
$relaciones = cargarSeccionesPorDepartamento($pdo);
comprobar(!departamentoPermitido($relaciones, 'Sede central', 'Material móvil corregido'), 'Departamento eliminado seleccionable');
comprobar(departamentoPermitido($relaciones, 'Puerto', 'Material móvil corregido'), 'Exclusión afectó otra sede');
comprobar(seccionPermitida($relaciones, 'Sede central', 'Logística', 'Sección vacía'), 'Sección trasladada no disponible');
$pdo->exec("INSERT INTO ramas_locales VALUES ('SEDE CENTRAL','VACÍO','')");
eliminarDepartamentoLocal($pdo, ['ubicacion'=>'SEDE CENTRAL','departamento'=>'VACÍO','seccion'=>'']);
comprobar($pdo->query("SELECT COUNT(*) FROM ramas_locales WHERE departamento='VACÍO'")->fetchColumn() == 0, 'Departamento vacío no eliminado');
echo "OK: eliminación de departamento, traslado completo, secciones vacías, fusión, SAP destino y aislamiento\n";

renombrarRamaLocal($pdo, $depDestino, 'ubicacion', 'Sede renombrada');
comprobar(!departamentoPermitido(cargarSeccionesPorDepartamento($pdo), 'Sede renombrada', 'Material móvil corregido'), 'Renombrar sede perdió exclusión del departamento');
echo "OK: exclusión de departamento conservada al renombrar ubicación\n";

$contacto=['ubicacion'=>'SEDE RENOMBRADA','departamento'=>'LOGÍSTICA','seccion'=>'JEFE CONDUCTORES'];
guardarExtensionRama($pdo,$contacto,'seccion','00123');
renombrarRamaLocal($pdo,$contacto,'seccion','Jefatura Conductores');
comprobar($pdo->query("SELECT extension FROM ramas_extensiones WHERE seccion='JEFATURA CONDUCTORES'")->fetchColumn()==='00123','Renombrar perdió extensión');
crearSeccionLocal($pdo,$contacto,'Otra sección');
$renombrada=$contacto; $renombrada['seccion']='JEFATURA CONDUCTORES';
$otra=$contacto; $otra['seccion']='OTRA SECCIÓN';
guardarExtensionRama($pdo,$otra,'seccion','00999');
try {
    renombrarRamaLocal($pdo,$renombrada,'seccion','Otra sección');
    throw new LogicException('Extensiones distintas fusionadas sin revisión');
} catch (RuntimeException $e) { comprobar(str_contains($e->getMessage(),'extensiones telefónicas distintas'),'Error inesperado de extensiones'); }
eliminarSeccionLocal($pdo,$renombrada,$otra);
comprobar($pdo->query("SELECT COUNT(*) FROM ramas_extensiones WHERE seccion='JEFATURA CONDUCTORES'")->fetchColumn()==0,'Contacto eliminado sigue presente');
comprobar($pdo->query("SELECT extension FROM ramas_extensiones WHERE seccion='OTRA SECCIÓN'")->fetchColumn()==='00999','Eliminar origen alteró extensión destino');
echo "OK: extensiones conservadas al renombrar, conflicto de fusión y borrado con traslado\n";
