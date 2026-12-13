<?php
require_once __DIR__.'/logger.php';

function ensureTelefoniaOrganizacionSchema(PDO $pdo): void
{
    foreach (['departamentos','secciones'] as $tabla) {
        $pdo->exec("ALTER TABLE $tabla ADD COLUMN IF NOT EXISTS extension VARCHAR(20) DEFAULT NULL, ADD COLUMN IF NOT EXISTS correo VARCHAR(150) DEFAULT NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS ramas_extensiones (
        ubicacion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        departamento VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        seccion VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
        extension VARCHAR(20) DEFAULT NULL,
        PRIMARY KEY (ubicacion, departamento, seccion)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function validarExtensionOrganizacion($valor): ?string
{
    if (!is_string($valor) || !preg_match('/\A[0-9+(). \/-]{0,20}\z/', $valor)) throw new InvalidArgumentException('La extensión admite hasta 20 caracteres numéricos y signos telefónicos.');
    return trim($valor) === '' ? null : trim($valor);
}

function guardarExtensionRama(PDO $pdo, array $grupo, string $nivel, $valor): void
{
    if (!in_array($nivel, ['departamento','seccion'], true) || $grupo['departamento'] === '' || ($nivel === 'seccion' && $grupo['seccion'] === '')) throw new InvalidArgumentException('Elige un departamento o sección existente.');
    $extension=validarExtensionOrganizacion($valor);$seccion=$nivel==='departamento'?'':$grupo['seccion'];
    $propia=!$pdo->inTransaction();if ($propia) $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('SELECT extension FROM ramas_extensiones WHERE ubicacion=? AND departamento=? AND seccion=? FOR UPDATE');$stmt->execute([$grupo['ubicacion'],$grupo['departamento'],$seccion]);$anterior=$stmt->fetchColumn();
        $stmt=$pdo->prepare('INSERT INTO ramas_extensiones (ubicacion, departamento, seccion, extension) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE extension=VALUES(extension)');$stmt->execute([$grupo['ubicacion'],$grupo['departamento'],$seccion,$extension]);
        logCambioActividad($pdo,'EXTENSION_RAMA','rama',hash('sha256',serialize([$grupo['ubicacion'],$grupo['departamento'],$seccion])),['extension'=>$anterior===false?null:$anterior],['extension'=>$extension],['extension'],['modulo'=>'ORGANIZACION']);
        if ($propia) $pdo->commit();
    } catch (Throwable $e) { if ($propia&&$pdo->inTransaction()) $pdo->rollBack();throw $e; }

}

function validarCorreoOrganizacion($valor): ?string
{
    if (!is_string($valor) || strlen($valor) > 150) throw new InvalidArgumentException('El correo admite hasta 150 caracteres.');
    $valor = trim($valor);
    if ($valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('El correo electrónico no tiene un formato válido.');
    return $valor === '' ? null : $valor;
}
