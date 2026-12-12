<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/cuentas_seguridad.php';
function cuentaCheck($condicion, string $mensaje): void { if (!$condicion) throw new RuntimeException($mensaje); }
$pdo->exec('CREATE TEMPORARY TABLE usuarios (id INT PRIMARY KEY, tip VARCHAR(20), rol VARCHAR(20), password_hash VARCHAR(255)) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE directorio_tip_accesos (usuario_id INT PRIMARY KEY) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE directorio_tip_auditoria (usuario_id INT, accion VARCHAR(20), tip VARCHAR(20)) ENGINE=InnoDB');
$stmt=$pdo->prepare('INSERT INTO usuarios VALUES (?,?,?,?)');
foreach ([1,2,3] as $id) $stmt->execute([$id,'PRUEBA-'.$id,'admin',hash('sha3-256','ClaveInicial123')]);
$pdo->exec('INSERT INTO directorio_tip_accesos VALUES (1)');
$_SESSION=['usuario_id'=>1,'rol'=>'admin'];
try { guardarCuentaInventario($pdo,1,'admin',false,'','','ClaveInicial123'); throw new LogicException('Último superusuario revocado'); }
catch (RuntimeException $e) { cuentaCheck(str_contains($e->getMessage(),'último superusuario'),'Error inesperado en último superusuario'); }
try { guardarCuentaInventario($pdo,2,'admin',true,'','','incorrecta'); throw new LogicException('Permiso concedido sin contraseña'); }
catch (InvalidArgumentException $e) {}
guardarCuentaInventario($pdo,2,'admin',true,'','','ClaveInicial123');
cuentaCheck(puedeDirectorioTip($pdo,2),'No se concedió permiso');
$_SESSION=['usuario_id'=>3,'rol'=>'admin'];
try { guardarCuentaInventario($pdo,3,'admin',true,'','','ClaveInicial123'); throw new LogicException('Autopromoción de administrador'); }
catch (RuntimeException $e) { cuentaCheck(str_contains($e->getMessage(),'superusuario'),'Error inesperado en autopromoción'); }
try { guardarCuentaInventario($pdo,1,'admin',null,'ClaveRobada123','ClaveRobada123','ClaveInicial123'); throw new LogicException('Admin cambió clave protegida'); }
catch (RuntimeException $e) {}
$_SESSION=['usuario_id'=>1,'rol'=>'admin'];
guardarCuentaInventario($pdo,2,'admin',false,'','','ClaveInicial123');
cuentaCheck(!puedeDirectorioTip($pdo,2),'Revocación no efectiva');
try { cambiarClavePropia($pdo,'incorrecta','NuevaClave123','NuevaClave123'); throw new LogicException('Clave cambiada sin verificar actual'); }
catch (InvalidArgumentException $e) {}
cambiarClavePropia($pdo,'ClaveInicial123','NuevaClave123','NuevaClave123');
$hash=$pdo->query('SELECT password_hash FROM usuarios WHERE id=1')->fetchColumn();
cuentaCheck(verificarClaveInventario('NuevaClave123',$hash),'Clave moderna no verificable');
cuentaCheck(!verificarClaveInventario('ClaveInicial123',$hash),'Clave anterior aún válida');
cuentaCheck(verificarClaveInventario('ClaveInicial123',hash('sha3-256','ClaveInicial123')),'Clave heredada no verificable');
cuentaCheck(puedeDirectorioTip($pdo,1),'Cambiar clave perdió permiso');
cuentaCheck($pdo->query('SELECT COUNT(*) FROM directorio_tip_auditoria')->fetchColumn()==2,'Auditoría de privilegios incorrecta');
echo "OK: concesión, revocación, último superusuario, bloqueo de autopromoción, contraseña propia, SHA3 heredado y hash moderno\n";
