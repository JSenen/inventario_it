# Administración y mantenimiento

Esta es la **guía única de actualización y recuperación**. Revisada el 18 de diciembre de 2026.

- [Puesta en marcha](../docs/puesta_en_marcha.md).
- [Manual de uso](../docs/manual_de_uso.md).
- [Referencia técnica de módulos](../docs/referencia_tecnica.md).

## Antes de actualizar

1. Comprueba qué versión vas a desplegar y conserva la anterior para poder volver atrás.
2. Haz una copia coherente de la base principal, de préstamos si se utiliza, de `web/uploads/`, de `laptop-loans/storage/` y de las configuraciones propias del servidor.
3. Durante la copia y el cambio evita operaciones de escritura. Una copia SQL aislada no contiene las imágenes, firmas ni documentos.
4. Comprueba primero la versión en un entorno de prueba con una copia de datos adecuada.

## Copia de seguridad

Desde la carpeta del proyecto, con los contenedores actuales:

```sh
docker exec inventario_db sh -c 'exec mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --databases inventario_it' > inventario_it.sql
```

Si está instalada la base de préstamos:

```sh
docker exec inventario_db sh -c 'exec mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --databases laptop_loans' > laptop_loans.sql
```

Comprueba que los comandos terminan correctamente y que los archivos contienen una exportación completa. Copia también las carpetas y configuraciones indicadas arriba a una ubicación protegida fuera del directorio público. Utiliza nombres con fecha para conservar versiones; los ejemplos sobrescriben un archivo del mismo nombre.

## Actualización del servidor existente

1. Despliega **todos los archivos cambiados y nuevos**, manteniendo su estructura, incluida la parte modificada de `laptop-loans/`. Conserva las credenciales locales, las subidas y el almacenamiento.
2. Si el código está montado como volumen, los PHP se leen de esos archivos. Si está dentro de una imagen o hay cambios de imagen/dependencias, reconstruye y recrea el servicio según tu despliegue. Los cambios de entorno también requieren recrearlo. Con OPcache puede ser necesario recargar PHP/Apache.
3. Antes de operar, prepara las funciones recientes. Estos comandos conservan los datos existentes:

```sh
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --preparar
docker exec inventario_php php /var/www/html/tools/materiales_preparar.php
docker exec inventario_php php /var/www/html/tools/ubicaciones_activos_preparar.php
docker exec inventario_php php /var/www/html/tools/averias_preparar.php
docker exec inventario_php php /var/www/html/tools/telefonos_ip_preparar.php
```

4. Abre Equivalencias SAP y los catálogos de departamentos/secciones si procedes de una versión anterior: sus helpers preparan las tablas auxiliares y contactos que falten. La cuenta de base de datos necesita permisos de esquema para los helpers actuales.
5. Recarga completamente el navegador (`Ctrl+F5` o `Cmd+Shift+R`). Los formularios antiguos abiertos antes del despliegue pueden ser rechazados por falta de token: recarga y repite la operación.
6. Comprueba login, consulta, edición, buscador, organizador, adjuntos, recibos y acceso directo a préstamos. Comprueba con un usuario de consulta que no puede modificar, y con superusuario las funciones privadas.
7. Revisa **Diagnóstico** y **Calidad de datos**. Ninguna de estas pantallas modifica registros automáticamente.

**No vuelvas a importar `db/inventario_schema.sql` sobre una base existente.** Es un archivo histórico de instalación, con operaciones no idempotentes e importaciones de tablas antiguas.

Telefonía IP utiliza `telefonos_ip` y los catálogos `telefonos_ip_marcas` y `telefonos_ip_modelos`, preparados con el comando anterior y con ubicación vinculada al catálogo físico actual. La preparación migra los modelos anteriores a IDs del catálogo conservando los terminales. Las imágenes de referencia se guardan en `uploads/telefonos_ip/modelos/`; esta carpeta necesita escritura para PHP y forma parte de la copia de subidas. El comando es idempotente y conserva el inventario existente. No exige una nueva tabla propia para buscador, calidad, diagnóstico o QR. El traslado de monitores usa las tablas de ubicaciones ya preparadas. No se asignan destinos físicos automáticamente.

Las altas de equipos, teléfonos móviles y teléfonos IP utilizan Almacén por defecto. La renovación de equipos y móviles ofrece el traslado opcional de SIM, conservando el histórico. Despliega también `includes/altas_activos.php`, `includes/renovaciones_sim.php`, `includes/equipos_schema.php`, `includes/recibos_pdf_helper.php` y los recibos actualizados. Esta actualización no añade dependencias ni requiere reconstruir la imagen Docker: basta con transferir el código al volumen del servidor aislado y recargar PHP/Apache si utiliza OPcache.

Antes de guardar una renovación, `ensureRecibosSchema()` añade automáticamente `renovaciones.sim_movida` si falta, fuera de la transacción de negocio. La cuenta SQL necesita permiso ALTER. Los registros antiguos conservan NULL (traslado no registrado); los nuevos guardan 0 o 1. No hay que reimportar la base. El traslado comprueba la asignación actual y los conflictos en `equipo_sim` y `telefono_sim`; un error revierte los cambios de base de la renovación.

## Primer superusuario y cambios de contraseña

En el servidor de destino, para una cuenta existente con rol Administrador:

```sh
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA
```

Sustituye la TIP. Después, otro superusuario puede conceder o retirar este permiso desde Usuarios, con su contraseña actual. Una copia completa de la base conserva los permisos existentes; copiar solo código no los crea.

Las cuentas cambian su contraseña desde **Mi cuenta**. El acceso principal y el acceso directo de préstamos aceptan hashes modernos y SHA3 heredados. No registres contraseñas en logs ni conviertas hashes modernos a SHA3.

## URL de etiquetas QR

Configura `INVENTARIO_PUBLIC_URL` con la URL base accesible desde los lectores. Ejemplo: `https://inventario.ejemplo/inventario`. En Compose está disponible como variable opcional del servicio PHP. Después de cambiarla recrea el servicio. Sin ella se utiliza el origen de la petición; detrás de un proxy HTTPS conviene definirla expresamente.

El QR contiene un enlace, sin sesión, credenciales ni datos personales, y no evita el inicio de sesión. El generador es local y admite URLs de hasta 134 bytes; una URL más larga muestra un aviso y no imprime un código truncado.

## Recuperación

1. Detén las escrituras y conserva el estado actual por si necesitas investigar el fallo.
2. Despliega el código correspondiente a la copia, junto con su configuración y dependencias.
3. Restaura la base **en el servidor de destino correcto**. Este paso sustituye datos; comprueba el nombre del contenedor y la copia antes de ejecutarlo:

```sh
docker exec -i inventario_db sh -c 'exec mariadb -uroot -p"$MYSQL_ROOT_PASSWORD"' < inventario_it.sql
```

Si procede, restaura también la base de préstamos con el mismo procedimiento y su archivo correspondiente.

4. Restaura `web/uploads/` y `laptop-loans/storage/` de la misma copia, así como sus permisos de escritura. Comprueba los permisos del usuario de conexión a ambas bases.
5. Comprueba acceso, activos, documentos, firmas, historial, préstamos y permisos antes de reabrir el servicio.

Volver solo al código anterior no revierte cambios de base. Una copia se considera comprobada cuando se ha restaurado y verificado en otro entorno; el diagnóstico web no puede certificarlo.

## Pruebas y comprobaciones

Pruebas de altas y renovación de SIM:

```sh
php web/tests/renovaciones_sim_test.php
php web/tests/telefonos_ip_test.php
docker exec inventario_php php /var/www/html/tests/renovaciones_sim_test.php --mysql
docker exec inventario_php php /var/www/html/tests/telefonos_ip_test.php --mysql
docker exec --user www-data inventario_php php /var/www/html/tests/altas_renovaciones_http_test.php
```

Las dos primeras utilizan SQLite en memoria; las variantes `--mysql`, tablas temporales. La comprobación HTTP utiliza una cuenta administradora existente con una sesión de prueba que elimina al terminar: consulta formularios y envía altas deliberadamente incompletas, sin crear activos. Comprueba los formularios de renovación con y sin SIM cuando hay activos existentes para esos casos.

Las pruebas de servicio siguientes trabajan con tablas temporales y no modifican el inventario persistente:

```sh
docker exec inventario_php php /var/www/html/tests/seguridad_test.php
docker exec inventario_php php /var/www/html/tests/operaciones_inventario_test.php
docker exec inventario_php php /var/www/html/tests/herramientas_inventario_test.php
docker exec inventario_php php /var/www/html/tests/cuentas_seguridad_test.php
docker exec inventario_php php /var/www/html/tests/ubicaciones_activos_test.php
```

Las comprobaciones HTTP de seguridad utilizan una cuenta administradora ya existente y peticiones rechazadas o de lectura:

```sh
docker exec --user www-data inventario_php php /var/www/html/tests/seguridad_general_http_test.php TIP_ADMIN
```

Consulta la referencia técnica para las pruebas de módulos, la normalización de MAC y el mantenimiento de auditoría. El panel de calidad detecta posibles problemas y enlaza su revisión; no normaliza, fusiona ni borra automáticamente.

La prueba de navegador `web/tests/interfaz_aislada_test.cjs` utiliza exclusivamente datos ficticios y rutas interceptadas: no abre una sesión ni consulta el servidor real. Requiere `playwright-core` disponible en Node y un navegador compatible instalado. Puedes indicar su ejecutable con `BROWSER_EXECUTABLE` y las dependencias con `NODE_PATH`. Comprueba confirmación, POST/CSRF, filtros, columnas, pasos del organizador y formularios en escritorio/móvil.

La prueba `web/tests/redes_interfaz_test.cjs` renderiza la plantilla de redes con datos ficticios y sin cargar la configuración ni abrir conexiones a la base. Requiere PHP en el PATH (o `PHP_EXECUTABLE`), Node 20 o posterior, `playwright-core` y un navegador compatible (`BROWSER_EXECUTABLE`). Verifica búsqueda y filtros, enlaces a equipos, conservación de contexto, confirmaciones, cancelación, errores, POST/CSRF, reservas, modo consulta y adaptación móvil.

El seguimiento de averías añade `averias_control` y `averias_actuaciones` sin reescribir los registros antiguos. Despliega los controladores, helpers, CSS e integraciones en equipos; prepara el esquema con el comando anterior y recarga los formularios abiertos. Véase [Averías y seguimiento](../docs/referencia_tecnica.md#averías-y-seguimiento) para comportamiento y pruebas de servicio, HTTP e interfaz.
