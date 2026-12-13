<?php
require_once __DIR__ . '/directorio_tip.php';

function ensureCuentasSeguridadSchema(PDO $pdo): void
{
    $columna = $pdo->query("SHOW COLUMNS FROM usuarios WHERE Field='password_hash'")->fetch(PDO::FETCH_ASSOC);
    if ($columna && strtolower($columna['Type']) !== 'varchar(255)') $pdo->exec('ALTER TABLE usuarios MODIFY password_hash VARCHAR(255) NOT NULL');
}

function verificarClaveInventario(string $clave, string $hash): bool
{
    return preg_match('/\A[a-f0-9]{64}\z/i', $hash)
        ? hash_equals(strtolower($hash), hash('sha3-256', $clave))
        : password_verify($clave, $hash);
}

function validarClaveInventario(string $clave, string $confirmacion): void
{
    if ($clave !== $confirmacion) throw new InvalidArgumentException('Las contraseñas no coinciden.');
    if (strlen($clave) < 8 || strlen($clave) > 72) throw new InvalidArgumentException('La contraseña debe tener entre 8 y 72 caracteres.');
}

function guardarCuentaInventario(PDO $pdo, int $id, string $rol, ?bool $superusuario, string $clave, string $confirmacion, string $claveActual): void
{
    if (!in_array($rol, ['admin','usuario'], true)) throw new InvalidArgumentException('Rol no válido.');
    if ($clave !== '' || $confirmacion !== '') validarClaveInventario($clave, $confirmacion);
    ensureCuentasSeguridadSchema($pdo);
    $actor = (int)($_SESSION['usuario_id'] ?? 0);
    $pdo->beginTransaction();
    try {
        // Serializa cambios de privilegios para conservar siempre un superusuario.
        $pdo->query('SELECT usuario_id FROM directorio_tip_accesos FOR UPDATE')->fetchAll();
        $stmt = $pdo->prepare('SELECT rol, password_hash FROM usuarios WHERE id=? FOR UPDATE');
        $stmt->execute([$actor]);
        $cuentaActor = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cuentaActor || $cuentaActor['rol'] !== 'admin') throw new RuntimeException('Acceso restringido.');
        $actorSuper = puedeDirectorioTip($pdo, $actor);
        $eraSuper = tienePermisoDirectorioTip($pdo, $id);
        $superusuario ??= $eraSuper;
        if (($eraSuper || $superusuario !== $eraSuper) && !$actorSuper) throw new RuntimeException('Esta cuenta requiere permiso de superusuario.');
        if ($superusuario && $rol !== 'admin') throw new InvalidArgumentException('Un superusuario debe conservar el rol de administrador. Retira primero su permiso.');
        if (($superusuario !== $eraSuper || ($clave !== '' && ($eraSuper || $id === $actor))) && !verificarClaveInventario($claveActual, $cuentaActor['password_hash'])) {
            throw new InvalidArgumentException('Introduce tu contraseña actual para autorizar este cambio.');
        }
        if ($eraSuper && !$superusuario) {
            $total = (int)$pdo->query("SELECT COUNT(*) FROM directorio_tip_accesos a JOIN usuarios u ON u.id=a.usuario_id WHERE u.rol='admin'")->fetchColumn();
            if ($total <= 1) throw new RuntimeException('No puedes retirar el permiso al último superusuario. Nombra primero a otro.');
        }
        $stmt = $pdo->prepare('SELECT tip, rol FROM usuarios WHERE id=? FOR UPDATE');
        $stmt->execute([$id]);
        $destinatario = $stmt->fetch(PDO::FETCH_ASSOC);
        $tip = $destinatario['tip'] ?? false;
        if ($tip === false) throw new RuntimeException('La cuenta ya no existe.');
        if ($clave !== '') {
            $stmt = $pdo->prepare('UPDATE usuarios SET rol=?, password_hash=? WHERE id=?');
            $stmt->execute([$rol, password_hash($clave, PASSWORD_DEFAULT), $id]);
        } else {
            $stmt = $pdo->prepare('UPDATE usuarios SET rol=? WHERE id=?');
            $stmt->execute([$rol, $id]);
        }
        if ($eraSuper !== $superusuario) {
            $stmt = $pdo->prepare($superusuario ? 'INSERT INTO directorio_tip_accesos (usuario_id) VALUES (?)' : 'DELETE FROM directorio_tip_accesos WHERE usuario_id=?');
            $stmt->execute([$id]);
            auditarDirectorioTip($pdo, $superusuario ? 'CONCEDER_SUPER' : 'REVOCAR_SUPER', $tip);
        }
        logActividad($pdo,'CUENTA_EDITADA','Rol y permisos de cuenta revisados.',['modulo'=>'CUENTAS','nivel'=>'SECURITY','entidad'=>'usuarios','entidad_id'=>(string)$id,'cambios'=>['rol'=>['antes'=>$destinatario['rol'],'despues'=>$rol],'superusuario'=>['antes'=>$eraSuper,'despues'=>$superusuario]]]);
        if ($clave !== '') logActividad($pdo,'CLAVE_RESTABLECIDA','Credencial actualizada sin registrar su contenido.',['modulo'=>'CUENTAS','nivel'=>'SECURITY','entidad'=>'usuarios','entidad_id'=>(string)$id]);
        $pdo->commit();
        if ($actor === $id) $_SESSION['rol'] = $rol;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}

function cambiarClavePropia(PDO $pdo, string $actual, string $nueva, string $confirmacion): void
{
    validarClaveInventario($nueva, $confirmacion);
    ensureCuentasSeguridadSchema($pdo);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id=? FOR UPDATE');
        $stmt->execute([(int)($_SESSION['usuario_id'] ?? 0)]);
        $hash = $stmt->fetchColumn();
        if (!$hash || !verificarClaveInventario($actual, $hash)) throw new InvalidArgumentException('La contraseña actual no es correcta.');
        $stmt = $pdo->prepare('UPDATE usuarios SET password_hash=? WHERE id=?');
        $stmt->execute([password_hash($nueva, PASSWORD_DEFAULT), (int)$_SESSION['usuario_id']]);
        logActividad($pdo,'CLAVE_CAMBIADA','Contraseña propia actualizada; no se registra la contraseña ni su hash.',['modulo'=>'CUENTAS','nivel'=>'SECURITY','entidad'=>'usuarios','entidad_id'=>(string)$_SESSION['usuario_id']]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); if ($e instanceof InvalidArgumentException) logActividad($pdo,'CLAVE_CAMBIO_RECHAZADO','Cambio de contraseña rechazado; no se registra la credencial.',['modulo'=>'CUENTAS','nivel'=>'SECURITY']); throw $e; }
}

function eliminarCuentaInventario(PDO $pdo, int $id): void
{
    $actor = (int)($_SESSION['usuario_id'] ?? 0);
    if ($id === $actor) throw new InvalidArgumentException('No puedes eliminar tu propia cuenta.');
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT usuario_id FROM directorio_tip_accesos FOR UPDATE')->fetchAll();
        $stmt = $pdo->prepare("SELECT 1 FROM usuarios WHERE id=? AND rol='admin' FOR UPDATE");
        $stmt->execute([$actor]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Acceso restringido.');
        if (tienePermisoDirectorioTip($pdo, $id) && !puedeDirectorioTip($pdo)) throw new RuntimeException('Esta cuenta requiere permiso de superusuario.');
        $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id=?');
        $stmt->execute([$id]);
        logActividad($pdo,'CUENTA_ELIMINADA','Cuenta de acceso eliminada.',['modulo'=>'CUENTAS','nivel'=>'SECURITY','entidad'=>'usuarios','entidad_id'=>(string)$id]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
