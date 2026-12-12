# Inventario IT: instalación y mantenimiento de la aplicación web

Revisado el **12 de diciembre de 2026**.

El [README principal](../README.md) describe las funciones, roles y actualización del servidor. El [manual integrado](manual_usuario.php) explica las tareas de usuario. Este documento reúne las rutas de archivos, preparación del esquema, copias de seguridad y pruebas para mantener el despliegue.

## Carpetas y servicios

| Ruta en el repositorio | Uso |
| --- | --- |
| `web/` | Aplicación PHP; montada en `/var/www/html` dentro de `inventario_php`. |
| `web/includes/` | Helpers de datos, permisos, contactos, adjuntos y recibos. |
| `web/uploads/` | Imágenes, adjuntos y recibos de la aplicación. Debe conservarse al actualizar. |
| `web/uploads/adjuntos/` | Adjuntos por tipo de activo e ID. |
| `web/uploads/recibos/` | PDF de recibos generados. |
| `web/tools/` | Comandos de mantenimiento; el comando de permisos solo admite CLI. |
| `web/tests/` | Pruebas CLI con tablas temporales y comprobaciones HTTP. |
| `db/` | Esquema inicial y catálogo SAP; no es una colección de migraciones para reaplicar. |
| `laptop-loans/` | Módulo de Portátiles formación, con configuración, base y almacenamiento propios. |

Los nombres del Compose actual son `inventario_php`, `inventario_db` e `inventario_phpmyadmin`. La aplicación se publica en el puerto 8080 y phpMyAdmin en el 8081. La conexión principal se configura en `web/config.php`; debe coincidir con la base y credenciales del servidor.

El proceso PHP necesita escritura en `uploads/` y sus subcarpetas. Ajusta propietario y permisos al usuario que ejecuta Apache/PHP en tu servidor. No copies como sustituto una carpeta de subidas vacía desde desarrollo.

## Instalación o actualización

Para levantar el entorno del repositorio:

```sh
docker compose up -d --build
```

En una actualización con el volumen de código montado basta normalmente con desplegar todos los archivos modificados y nuevos, conservando configuración y subidas, y hacer una recarga completa del navegador. Cambios de imagen, dependencias o variables de entorno requieren reconstruir o recrear el servicio correspondiente. OPcache puede requerir recargar PHP/Apache si el servidor mantiene código anterior.

Los scripts de inicialización de `db/` se ejecutan sobre un volumen vacío. No vuelvas a importar el esquema inicial en una base existente para actualizarla. El repositorio no crea por defecto una cuenta administradora activa ni instala automáticamente la base de Portátiles formación; consulta el [README de ese módulo](../laptop-loans/README.md).

### Preparar las funciones recientes

1. Abre Administración → Ubicaciones → Equivalencias SAP. Se preparan las equivalencias, secciones por departamento, ramas locales, exclusiones y contactos telefónicos.
2. Abre los catálogos de departamentos y secciones: los campos opcionales de correo y extensión se añaden si faltan.
3. Para el directorio privado, la primera cuenta autorizada debe existir y tener rol Administrador. Ejecuta en **el servidor de destino**, sustituyendo la TIP:

```sh
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA
```

El comando prepara las tablas y columnas del directorio y concede el permiso a esa cuenta. Puede repetirse para una cuenta ya autorizada si necesitas preparar campos nuevos. Copiar código desde otro equipo no copia sus permisos.

Los siguientes permisos pueden gestionarse desde Usuarios → Editar por un superusuario, con su contraseña actual. La web impide retirar el permiso al último superusuario. Para mantenimiento directo también existe:

```sh
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA --revocar
```

La cuenta de conexión necesita permisos de creación y modificación de esquema para los helpers automáticos. Los ajustes de la columna de contraseñas conservan los hashes existentes; las claves nuevas usan `password_hash` y se mantienen compatibles las claves SHA3 heredadas.

## Datos de organización y contactos

| Tabla o campo | Función |
| --- | --- |
| `ubicaciones_tecnicas_sap` | Códigos, denominaciones y superiores del catálogo SAP. |
| `equivalencias_sap` | Relación confirmada entre ubicación/departamento/sección local y códigos SAP. |
| `departamentos_secciones` | Selección explícita de secciones disponibles por departamento. |
| `ramas_locales` | Secciones propias visibles sin necesidad de equipos o teléfonos asignados. |
| `secciones_excluidas` | Secciones retiradas solo de una ubicación y departamento. |
| `departamentos_excluidos` | Departamentos retirados solo de una ubicación. |
| `departamentos.correo`, `secciones.correo` | Correo opcional de la entrada compartida del catálogo. |
| `departamentos.extension`, `secciones.extension` | Extensión opcional de la entrada compartida del catálogo. |
| `ramas_extensiones` | Extensión particular de una rama, con prioridad sobre el catálogo. |

En `ramas_extensiones`, una sección vacía identifica el contacto del departamento en esa ubicación. Un valor de extensión vacío guardado desde el árbol indica explícitamente que la rama no tiene extensión. Las correcciones conservan estos contactos y detectan fusiones con extensiones incompatibles. Al crear una nueva entrada del catálogo por renombrado se conservan correo y extensión anteriores.

El árbol permite guardar equivalencias sin cambiar nombres o adoptar las denominaciones SAP. La adopción de nombres está marcada inicialmente: renombra el departamento en esa ubicación y la sección del grupo elegido si hay sección SAP. Las secciones propias pueden mantenerse sin código SAP. Los borrados por rama exigen traslado si hay contenido, conservan las ramas homónimas de otros ámbitos y no eliminan el catálogo SAP.

## Directorio privado y cuentas

| Tabla | Contenido |
| --- | --- |
| `directorio_tip` | TIP, nombre y apellidos; rango, correo, móvil y extensión opcionales. |
| `directorio_tip_accesos` | Cuentas administradoras con permiso independiente de superusuario. |
| `directorio_tip_auditoria` | Cuenta, acción, TIP cuando procede y fecha; sin nombres ni términos de búsqueda. |

El listado aparece al entrar, ordenado por TIP y paginado de 50 en 50. Las búsquedas y su paginación usan POST. Las respuestas privadas usan `Cache-Control: no-store` y `Referrer-Policy: no-referrer`.

Los helpers comprueban el permiso contra la base en cada petición. El inventario y sus exportaciones habituales no incorporan los datos personales del directorio. La consola SQL requiere superusuario y una conexión dedicada de solo lectura; el editor de tablas mantiene una lista permitida que excluye las tablas privadas.

**Mi cuenta / cambiar contraseña** permite cambiar la clave propia con la actual y confirmación de la nueva. En Usuarios → Editar, modificar una cuenta protegida exige permiso de superusuario; cambiar su contraseña o sus permisos exige además la contraseña actual de quien realiza el cambio.

El permiso se aplica a la aplicación. La base y sus copias contienen los datos personales sin cifrado adicional; el acceso directo al servidor o MariaDB permite leerlos. La auditoría permanece al eliminar una ficha y las asignaciones por TIP no se borran.

## Adjuntos y apertura de archivos

Los adjuntos de equipos y teléfonos se enlazan con apertura en una pestaña nueva. PDF, TXT, JPG y PNG suelen visualizarse; el navegador puede descargarlos según su configuración o si no dispone de visor. No hace falta activar una opción. Los recursos de Ficheros usan `descargar.php`, que fuerza la descarga.

Las rutas de los adjuntos están en `adjuntos_activos`; copiar solo esa tabla sin `uploads/` deja enlaces sin archivo. En un traslado conserva toda la carpeta, incluidos imágenes, adjuntos y recibos.

## Copia y restauración con el Compose del repositorio

Ejecuta estos ejemplos desde la raíz del proyecto y adapta los nombres si el despliegue usa otros. Los comandos leen la contraseña de MariaDB desde el entorno del contenedor.

Copia consistente de la base principal:

```sh
docker exec inventario_db sh -c 'exec mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --databases inventario_it' > inventario_it.sql
tar -czf archivos_inventario.tar.gz web/uploads
```

Conserva además el código y la configuración del servidor. Si utilizas Portátiles formación, copia también su configuración, `laptop-loans/storage/` y su base:

```sh
docker exec inventario_db sh -c 'exec mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --databases laptop_loans' > laptop_loans.sql
```

Para restaurar una copia de la base principal, sobre el servidor de destino preparado y teniendo en cuenta que sustituye sus datos:

```sh
docker exec -i inventario_db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD"' < inventario_it.sql
```

Restaura también los archivos de `web/uploads/` en su ruta original y sus permisos de escritura. Si el módulo de portátiles está instalado, restaura su SQL y almacenamiento, y comprueba los permisos del usuario de base de datos sobre `laptop_loans`.

Una copia completa de `inventario_it` conserva los permisos de superusuario. La provisión manual es necesaria al desplegar el directorio con una base que todavía no los tenga. Tras restaurar, comprueba login, fichas, adjuntos, recibos y acceso al directorio con las cuentas adecuadas. No es obligatorio exportar imágenes Docker si puedes reconstruirlas o descargarlas en el destino.

## Comprobaciones disponibles

Estas pruebas usan datos ficticios en tablas temporales de sus conexiones y no cambian los registros persistentes de inventario:

```sh
docker exec inventario_php php /var/www/html/tests/organizacion_local_test.php
docker exec inventario_php php /var/www/html/tests/directorio_tip_test.php
docker exec inventario_php php /var/www/html/tests/cuentas_seguridad_test.php
docker exec inventario_php php /var/www/html/tests/telefonia_organizacion_test.php
```

La prueba HTTP requiere una cuenta ya autorizada y se ejecuta con el usuario de Apache para compartir correctamente las sesiones temporales. Comprueba permisos, caché, CSRF, formularios y listado inicial sin añadir fichas personales persistentes:

```sh
docker exec --user www-data inventario_php php /var/www/html/tests/directorio_tip_http_test.php TIP_AUTORIZADA
```

La prueba HTTP realiza consultas a la aplicación y puede generar sus registros normales de auditoría. Los scripts de pruebas y de provisión rechazan el acceso HTTP.
