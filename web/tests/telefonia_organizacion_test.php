<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config.php';
require __DIR__.'/fixtures_logs.php';
prepararLogsTemporales($pdo);
require __DIR__.'/../includes/telefonia_organizacion.php';
function extensionCheck($condicion, string $mensaje): void { if (!$condicion) throw new RuntimeException($mensaje); }
$pdo->exec('CREATE TEMPORARY TABLE ramas_extensiones (ubicacion VARCHAR(100), departamento VARCHAR(100), seccion VARCHAR(100), extension VARCHAR(20), PRIMARY KEY(ubicacion,departamento,seccion)) ENGINE=InnoDB');
$grupo=['ubicacion'=>'ZONA','departamento'=>'PERSONAL','seccion'=>'SECRETARÍA'];
guardarExtensionRama($pdo,$grupo,'seccion','00123');
guardarExtensionRama($pdo,$grupo,'departamento','00789');
$otro=$grupo; $otro['departamento']='LOGÍSTICA';
guardarExtensionRama($pdo,$otro,'seccion','00456');
extensionCheck($pdo->query("SELECT extension FROM ramas_extensiones WHERE departamento='PERSONAL' AND seccion='SECRETARÍA'")->fetchColumn()==='00123','Extensión homónima alterada');
extensionCheck($pdo->query("SELECT extension FROM ramas_extensiones WHERE departamento='PERSONAL' AND seccion=''")->fetchColumn()==='00789','Extensión departamento incorrecta');
guardarExtensionRama($pdo,$grupo,'seccion','');
extensionCheck($pdo->query("SELECT extension IS NULL FROM ramas_extensiones WHERE departamento='PERSONAL' AND seccion='SECRETARÍA'")->fetchColumn()==1,'Extensión opcional no vaciada');
try { validarExtensionOrganizacion(str_repeat('1',21)); throw new LogicException('Longitud excesiva aceptada'); } catch (InvalidArgumentException $e) {}
try { validarExtensionOrganizacion('<script>'); throw new LogicException('Formato no telefónico aceptado'); } catch (InvalidArgumentException $e) {}
echo "OK: extensiones por rama, ceros iniciales, homónimos, departamento y vaciado opcional\n";

extensionCheck(validarCorreoOrganizacion('')===null,'Correo opcional no nulo');
extensionCheck(validarCorreoOrganizacion(' unidad@example.invalid ')==='unidad@example.invalid','Correo no normalizado');
try { validarCorreoOrganizacion('correo-invalido'); throw new LogicException('Correo inválido aceptado'); } catch (InvalidArgumentException $e) {}
echo "OK: correo de organización opcional y validado\n";
