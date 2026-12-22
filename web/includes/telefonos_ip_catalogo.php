<?php
require_once __DIR__ . '/logger.php';

function tipNombreCatalogo($valor): string
{
    if (!is_string($valor) || preg_match('//u',$valor)!==1 || preg_match('/[\x00-\x1f]/', $valor)) throw new InvalidArgumentException('Indica un nombre válido en una sola línea.');
    $nombre = trim(preg_replace('/\s+/u', ' ', $valor));
    if (!$nombre || mb_strlen($nombre) > 100 || mb_strlen(mb_strtoupper($nombre,'UTF-8')) > 100) throw new InvalidArgumentException('El nombre debe tener entre 1 y 100 caracteres.');
    return $nombre;
}
function tipMarcas(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM telefonos_ip_marcas ORDER BY nombre,id')->fetchAll(PDO::FETCH_ASSOC);
}
function tipModelos(PDO $pdo, bool $soloActivos=false, ?int $incluirId=null): array
{
    $where = $soloActivos ? 'WHERE m.activo=1' : '';
    if ($soloActivos && $incluirId) $where .= ' OR m.id=' . (int)$incluirId;
    return $pdo->query("SELECT m.*, b.nombre marca FROM telefonos_ip_modelos m JOIN telefonos_ip_marcas b ON b.id=m.marca_id $where ORDER BY b.nombre,m.nombre,m.id")->fetchAll(PDO::FETCH_ASSOC);
}
function tipMarcaBuscar(PDO $pdo, int $id): ?array
{
    $s=$pdo->prepare('SELECT * FROM telefonos_ip_marcas WHERE id=?');$s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: null;
}
function tipModeloBuscar(PDO $pdo, int $id): ?array
{
    $s=$pdo->prepare('SELECT m.*,b.nombre marca FROM telefonos_ip_modelos m JOIN telefonos_ip_marcas b ON b.id=m.marca_id WHERE m.id=?');$s->execute([$id]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: null;
}
function tipMarcaGuardar(PDO $pdo, $nombre, int $id=0, int $version=0): int
{
    $nombre=tipNombreCatalogo($nombre);
    $pdo->beginTransaction();
    try {
        $antes=$id ? tipMarcaBuscar($pdo,$id) : [];
        if ($id && (!$antes || (int)$antes['version']!==$version)) throw new InvalidArgumentException('La marca ha cambiado. Recarga el catálogo.');
        $valores=[$nombre,mb_strtoupper($nombre,'UTF-8')];
        if ($id) {
            $s=$pdo->prepare('UPDATE telefonos_ip_marcas SET nombre=?,clave=?,version=version+1 WHERE id=? AND version=?');
            $s->execute([...$valores,$id,$version]);
            if ($s->rowCount()!==1) throw new InvalidArgumentException('La marca ha cambiado. Recarga el catálogo.');
        } else {
            $s=$pdo->prepare('INSERT INTO telefonos_ip_marcas(nombre,clave) VALUES(?,?)');$s->execute($valores);$id=(int)$pdo->lastInsertId();
        }
        logCambioActividad($pdo,$antes?'EDITAR_MARCA_IP':'CREAR_MARCA_IP','telefonos_ip_marcas',$id,$antes,['nombre'=>$nombre],['nombre'],['modulo'=>'TELEFONIA_IP']);
        $pdo->commit();return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && str_starts_with((string)$e->getCode(),'23')) throw new InvalidArgumentException('Ya existe una marca con ese nombre.');
        throw $e;
    }
}
function tipModeloGuardar(PDO $pdo, array $entrada, int $id=0, int $version=0, ?string $imagenNueva=null, bool $quitarImagen=false): int
{
    $nombre=tipNombreCatalogo($entrada['nombre']??null);
    $marca=$entrada['marca_id']??'';
    if (!is_string($marca) || !preg_match('/\A[1-9][0-9]{0,9}\z/D',$marca)) throw new InvalidArgumentException('Selecciona una marca.');
    $activo=$entrada['activo']??'0';
    if (!in_array($activo,['0','1'],true)) throw new InvalidArgumentException('Estado del modelo no válido.');
    if ($imagenNueva!==null && !tipRutaImagenModelo($imagenNueva)) throw new InvalidArgumentException('La imagen del modelo no es válida.');
    $pdo->beginTransaction();
    try {
        $antes=$id ? tipModeloBuscar($pdo,$id) : [];
        if ($id && (!$antes || (int)$antes['version']!==$version)) throw new InvalidArgumentException('El modelo ha cambiado. Recarga el catálogo.');
        if (!tipMarcaBuscar($pdo,(int)$marca)) throw new InvalidArgumentException('La marca ya no existe. Selecciona otra.');
        $imagen=$imagenNueva ?? ($quitarImagen ? null : ($antes['imagen']??null));
        $datos=['marca_id'=>(int)$marca,'nombre'=>$nombre,'clave'=>mb_strtoupper($nombre,'UTF-8'),'activo'=>(int)$activo,'imagen'=>$imagen];
        if ($id) {
            $s=$pdo->prepare('UPDATE telefonos_ip_modelos SET marca_id=?,nombre=?,clave=?,activo=?,imagen=?,version=version+1 WHERE id=? AND version=?');
            $s->execute([...array_values($datos),$id,$version]);
            if ($s->rowCount()!==1) throw new InvalidArgumentException('El modelo ha cambiado. Recarga el catálogo.');
        } else {
            $s=$pdo->prepare('INSERT INTO telefonos_ip_modelos(marca_id,nombre,clave,activo,imagen) VALUES(?,?,?,?,?)');
            $s->execute(array_values($datos));$id=(int)$pdo->lastInsertId();
        }
        logCambioActividad($pdo,$antes?'EDITAR_MODELO_IP':'CREAR_MODELO_IP','telefonos_ip_modelos',$id,$antes,$datos,['marca_id','nombre','activo','imagen'],['modulo'=>'TELEFONIA_IP']);
        $pdo->commit();return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && str_starts_with((string)$e->getCode(),'23')) throw new InvalidArgumentException('Ya existe ese modelo en la marca seleccionada.');
        throw $e;
    }
}
function tipRutaImagenModelo($ruta): ?string
{
    return is_string($ruta) && preg_match('/\Auploads\/telefonos_ip\/modelos\/[a-f0-9]{32}\.(?:png|jpg|webp)\z/D',$ruta) ? $ruta : null;
}
function tipValidarArchivoImagen(string $archivo): array
{
    if (!is_file($archivo) || filesize($archivo)>5*1024*1024) throw new InvalidArgumentException('La imagen admite un máximo de 5 MB.');
    $info=@getimagesize($archivo);$mime=class_exists(finfo::class) ? (new finfo(FILEINFO_MIME_TYPE))->file($archivo) : ($info['mime'] ?? null);
    if (!$info || !in_array($mime,['image/jpeg','image/png','image/webp'],true) || $mime!==($info['mime']??'') || $info[0]>4096 || $info[1]>4096 || $info[0]*$info[1]>6000000) throw new InvalidArgumentException('Usa una imagen JPEG, PNG o WebP de hasta 4096 píxeles por lado y 6 megapíxeles.');
    return [$mime,$info[0],$info[1]];
}
function tipSubirImagenModelo(array $archivo): ?string
{
    $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new InvalidArgumentException('La imagen supera el límite de subida del servidor. Prueba con un archivo más pequeño, de hasta 5 MB.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])) {
        throw new InvalidArgumentException('No se pudo recibir la imagen. Selecciona de nuevo el archivo y vuelve a intentarlo.');
    }
    [$mime]=tipValidarArchivoImagen($archivo['tmp_name']);
    $decodificar=['image/jpeg'=>'imagecreatefromjpeg','image/png'=>'imagecreatefrompng','image/webp'=>'imagecreatefromwebp'][$mime];
    $convertir = function_exists($decodificar) && function_exists($mime === 'image/jpeg' ? 'imagejpeg' : 'imagepng');
    $imagen = null;
    if ($convertir) {
        $imagen = @$decodificar($archivo['tmp_name']);
        if (!$imagen) throw new InvalidArgumentException('No se pudo leer la imagen.');
    } else {
        // Sin GD comprobamos también el cierre del archivo o la longitud del contenedor.
        $datos = file_get_contents($archivo['tmp_name']);
        $completo = $datos !== false && match ($mime) {
            'image/jpeg' => str_ends_with($datos, "\xff\xd9"),
            'image/png' => str_ends_with($datos, "\x00\x00\x00\x00IEND\xae\x42\x60\x82"),
            'image/webp' => unpack('V', substr($datos, 4, 4))[1] === strlen($datos) - 8,
        };
        if (!$completo) throw new InvalidArgumentException('La imagen está incompleta o dañada.');
    }
    $directorio=__DIR__.'/../uploads/telefonos_ip/modelos';
    $extension = match ($mime) {
        'image/jpeg' => '.jpg',
        'image/png' => '.png',
        'image/webp' => $convertir ? '.png' : '.webp',
    };
    $ruta='uploads/telefonos_ip/modelos/'.bin2hex(random_bytes(16)).$extension;
    try {
        if ((!is_dir($directorio) && !@mkdir($directorio, 0775, true) && !is_dir($directorio))
            || !is_writable($directorio)) {
            throw new InvalidArgumentException('El servidor no puede escribir en la carpeta de imágenes de telefonía IP.');
        }
        $destino = __DIR__ . '/../' . $ruta;
        if ($convertir) {
            imagesavealpha($imagen, true);
            $ok = $mime === 'image/jpeg' ? @imagejpeg($imagen, $destino, 85) : @imagepng($imagen, $destino, 6);
        } else {
            $ok = @move_uploaded_file($archivo['tmp_name'], $destino);
        }
        if (!$ok || !is_file($destino) || !filesize($destino)) {
            tipDescartarImagenModelo($ruta);
            throw new InvalidArgumentException('No se pudo guardar la imagen en el servidor.');
        }
        return $ruta;
    } finally { if ($imagen) imagedestroy($imagen); }
}
function tipDescartarImagenModelo(?string $ruta): void
{
    if ($ruta && tipRutaImagenModelo($ruta)) @unlink(__DIR__.'/../'.$ruta);
}
