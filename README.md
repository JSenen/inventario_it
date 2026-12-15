# Inventario IT

Documentación revisada el **15 de diciembre de 2026**.

Aplicación web en PHP para la gestión interna de inventario IT: equipos, redes/IP, móviles/SIM, averías, materiales, verificaciones, recibos con firma y trazabilidad operativa.

## Estado actual del proyecto

Implementado:

- Gestión de equipos:
  - Alta, edición, ficha y baja lógica.
  - Flujo recomendado de alta/asignación: registrar equipos nuevos en `Almacén` y, al asignarlos a una unidad, completar datos de destino (departamento/sección/ubicación/usuario), pasar a `Activo` y emitir recibo de movimiento.
  - Asociación de IP principal.
  - Asociación de monitores (`pc_monitores`).
  - Renovación de equipos y generación de recibos.
  - Ficha de equipo con estado visual por color y acceso directo a SIM asociada en equipos PTI.
  - Renovación iniciable desde la ficha para transferir relaciones al nuevo equipo cuando aplica.
- PTI:
  - Asignación de SIM (`equipo_sim`).
  - Asignación de DOCK (`equipo_dock`).
- Móviles/SIM:
  - Altas, edición, historial y renovaciones de teléfonos.
  - Asignación/liberación/cambio de SIM en teléfono.
  - Gestión de SIM con `etiqueta`, `número`, `número corto`, `ICCID`, operador, estado y observaciones.
  - Filtros por estado y operador en listado de SIMs.
  - Exportación de SIMs (Excel), además de copia/CSV/impresión desde DataTables.
  - Ficha de teléfono con estado visual por color.
  - Ficha de SIM con acceso directo a teléfono o equipo PTI asignado.
  - Renovación iniciable desde la ficha para mantener trazabilidad y generar recibo.
- Redes:
  - Catálogo de redes y control/búsqueda de IP.
  - Editor visual con planos independientes para Intranet corporativa e Internet.
  - Racks y elementos vinculables al inventario, conexiones con puertos, filtros, zoom y distribución guardada.
- Averías:
  - Apertura/cierre/listado y parte imprimible.
- Material/fungibles:
  - Gestión de stock y movimientos.
- Verificaciones (revistas):
  - Registro de verificaciones por equipo.
  - Buscador general (etiqueta, número de serie, etc.).
  - Listado mostrando `Etiqueta / Número de serie`.
  - Reportes con filtros y agrupaciones (fechas, unidades, equipos).
  - Exportación en CSV, Excel (`.xls`) y vista imprimible PDF.
- Recibos:
  - Recibos de movimiento, renovación de equipo ,renovación de teléfono y baja definitiva
  - Firma digital por token.
  - Envío opcional por correo a la sección con popup de confirmación.
  - Fallback a `mailto:` si falla el envío desde servidor.
- Administración:
  - Catálogos (usuarios, tipos, servicios, ubicaciones, departamentos, secciones).
  - Correo y extensión opcionales en departamentos y secciones.
  - Árbol del inventario y jerarquía SAP/Alfil, con equivalencias, adopción de nombres SAP y secciones propias.
  - Corrección de nombres y eliminación por rama con traslado de los registros.
  - Directorio privado por TIP con permiso independiente de superusuario.
  - Cambio de contraseña propia y concesión/revocación de superusuarios desde Usuarios → Editar.
- Archivos adjuntos en las fichas de equipos y teléfonos, con apertura en una pestaña nueva.
- Manual de usuario:
  - `manual_usuario.php` accesible desde barra de navegación.
- Dashboard y logs de actividad.

## Stack técnico

- PHP 8.2 + Apache
- MariaDB 11
- Bootstrap 5
- DataTables (listados)
- Docker Compose para entorno local

## Estructura del repositorio

```text
inventario-it/
├── db/
│   └── inventario_schema.sql
├── web/
│   ├── *.php
│   ├── includes/
│   ├── assets/
│   ├── uploads/
│   └── vendor/
├── docker-compose.yml
└── README.md
```

## Puesta en marcha (Docker)

Requisitos:

- Docker
- Docker Compose

Pasos:

1. Levantar servicios:

```bash
docker compose up -d --build
```

2. Acceder a:

- App: `http://localhost:8080`
- phpMyAdmin: `http://localhost:8081`

3. Revisa las credenciales de MariaDB en `docker-compose.yml` y la conexión de `web/config.php`; deben coincidir con las del servidor. El servicio de base de datos se llama `db` y el contenedor `inventario_db`.
4. La base principal es `inventario_it`. Los scripts de `db/` se ejecutan al inicializar un volumen vacío; no se vuelven a aplicar automáticamente a un volumen existente.
5. No se crea una cuenta administradora activa por defecto. Prepara la primera cuenta en `usuarios` con rol `admin` y un hash generado mediante `password_hash` de PHP. Después puedes gestionar las cuentas desde la aplicación.
6. Si utilizas Portátiles formación, instala y configura también `laptop_loans` siguiendo su [README](laptop-loans/README.md). El Compose actual monta el módulo, pero los scripts de `db/` no crean esa segunda base.

Para una instalación Apache/PHP sin Docker, publica `web/` como raíz de la aplicación, configura `web/config.php` y permite al proceso PHP escribir en `web/uploads/`. Las instrucciones y nombres de contenedor de este documento corresponden al Compose del repositorio.

## Actualizar un servidor existente

1. Haz una copia de la base de datos, del código actual y de los archivos subidos. Conserva también la configuración propia del servidor.
2. Sube **todos los archivos modificados y los nuevos** de la versión, manteniendo las carpetas. No sustituyas `web/config.php` por las credenciales de otro entorno ni sobrescribas `web/uploads/` con los archivos del equipo de desarrollo.
3. Con el volumen `./web:/var/www/html` del Compose actual, los cambios PHP se leen desde los archivos montados. No suele hacer falta reiniciar contenedores por cambiar código. Si despliegas el código dentro de una imagen, reconstruye/recrea el servicio; si has cambiado variables de entorno o dependencias, aplica también esos cambios.
4. Abre Administración → Ubicaciones → Equivalencias SAP y los catálogos de departamentos/secciones. Sus helpers crean o amplían las tablas auxiliares y los campos de contacto que falten. La cuenta de base de datos de la aplicación necesita permisos para esos ajustes.
6. Si es la primera instalación del directorio privado en ese servidor, provisiona su primer superusuario con el comando de la sección siguiente. Subir archivos no copia los permisos de la base local.
7. Recarga completamente el navegador (`Ctrl+F5` o `Cmd+Shift+R`). No es necesario cerrar y volver a abrir el navegador.
8. Comprueba el acceso, el árbol, los contactos y el directorio con las cuentas adecuadas. Si PHP conserva código anterior mediante OPcache, recarga el servicio PHP/Apache según la configuración del servidor.

No importes de nuevo `db/inventario_schema.sql` sobre una base en uso como procedimiento de actualización: es un esquema de instalación y contiene sentencias no idempotentes. El esquema del directorio y sus campos opcionales también puede prepararse ejecutando de nuevo el comando de provisión para una cuenta ya autorizada.

## Configuración de correo

El envío de correo de recibos usa `web/includes/mail_helper.php` (función nativa `mail()` de PHP).

Variables de entorno soportadas:

- `MAIL_ENABLED`: `1`/`0` para activar o desactivar envío real.
- `MAIL_FROM`: remitente (ej. `no-reply@inventario.local`).
- `MAIL_FROM_NAME`: nombre del remitente.

En el entorno Docker local actual está desactivado por defecto:

- `MAIL_ENABLED=0`

Esto permite probar el flujo funcional (popup, logs, fallback `mailto:`) sin depender de un servidor SMTP real.

## Cuentas, contraseñas y superusuarios

El acceso usa la tabla `usuarios`. Las contraseñas nuevas usan `password_hash` y se verifican con `password_verify`; siguen admitiéndose los hashes SHA3-256 heredados. La columna de hashes se amplía a `VARCHAR(255)` cuando corresponde, conservando las contraseñas existentes.

Cualquier cuenta autenticada puede usar **Mi cuenta / cambiar contraseña**, indicando su contraseña actual y repitiendo la nueva (8–72 caracteres). No cambia su rol ni sus permisos.

El permiso de **Superusuario** es independiente del rol base `admin`: un administrador ordinario no obtiene acceso al directorio privado ni a la consola SQL. Las listas de cuentas muestran **Usuario**, **Administrador** o **Superusuario** según corresponda.

Para conceder el primer permiso en cada servidor, la cuenta debe existir y tener rol Administrador. Sustituye `TIP_AUTORIZADA` por su TIP:

```sh
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA
```

El comando crea las tablas del directorio y prepara sus campos si faltan. Solo se ejecuta por consola; no puede usarse a través del navegador. No concede permisos automáticamente a otras cuentas.

Después, un superusuario puede ir a **Administración → Usuarios → Editar**, mantener el rol Administrador, marcar o desmarcar **Superusuario** y confirmar con su propia contraseña actual. La gestión web impide retirar el permiso al último superusuario. Un administrador ordinario no puede modificar ni borrar una cuenta protegida. Los cambios de permiso tienen efecto inmediato y quedan auditados.

## Organización de ubicaciones y equivalencias SAP / Alfil

Desde **Administración → Ubicaciones → Equivalencias SAP**, elige **Árbol de mi inventario**, **Árbol según SAP / Alfil** o **Tabla**. Puedes buscar por nombre/código, filtrar por estado y desplegar o plegar las ramas.

| Acción | Alcance y resultado |
| --- | --- |
| Asignar / Revisar / Editar SAP | Selecciona departamento y sección descendiente desde el árbol o por código. Las propuestas no se confirman hasta guardar. |
| Adoptar los nombres SAP | Marcado inicialmente: cambia el departamento en toda esa ubicación y la sección del grupo seleccionado si eliges sección SAP. Sin sección SAP conserva el nombre local. Desmárcalo para guardar solo la equivalencia. |
| Corregir nombres | Corrige una sección dentro de su ubicación/departamento, un departamento dentro de su ubicación o una ubicación completa. Incluye los grupos ocultos por los filtros. |
| Añadir sección propia | Crea una sección sin código SAP, disponible aunque aún no tenga equipos ni teléfonos. |
| Eliminar sección | Solo afecta a esa rama. Si tiene registros, exige trasladarlos a otra sección de la misma ubicación/departamento. |
| Eliminar departamento | Solo afecta a esa ubicación. Si contiene secciones, equipos o teléfonos, exige trasladarlos a otro departamento de la misma ubicación. |
| Extensión telefónica | Asigna una extensión particular al departamento de esa ubicación o a la sección de ese departamento y ubicación. |

Las secciones y departamentos homónimos de otras ramas se conservan. Los nombres existentes se agrupan al corregirlos; las equivalencias SAP, códigos de sede o extensiones particulares incompatibles bloquean la fusión. Las operaciones de traslado y corrección se guardan en transacciones.

Al eliminar una rama se retiran sus equivalencias SAP del origen y se mantienen las del destino. No se borra el catálogo SAP ni la entrada compartida del catálogo local. Las exclusiones evitan volver a ofrecer esa rama eliminada en los formularios de su ámbito.

**Correo y extensión son opcionales** en los formularios y listados de departamentos y secciones. El correo pertenece a la entrada compartida del catálogo; la extensión admite además una asignación por rama desde el árbol. Una extensión particular vacía indica que esa rama no tiene extensión. Al renombrar creando una entrada nueva se conservan correo y extensión anteriores.

## Directorio privado por TIP

En **Administración → Directorio privado por TIP**, los superusuarios pueden crear, consultar, editar y eliminar fichas con **TIP, nombre y apellidos**, además de **rango/empleo, correo, móvil y extensión opcionales**.

Al entrar se muestra el listado ordenado por TIP ascendente. Incluye los contactos y se pagina en bloques de 50 fichas. La búsqueda por TIP, rango, nombre o apellidos se conserva al pasar de página; **Ver listado** recupera la vista inicial.

Los equipos, teléfonos, recibos y exportaciones habituales continúan usando la TIP. Desde la ficha de equipo y Activos por TIP, solo los superusuarios ven **Consultar ficha privada**. Añadir una persona al directorio no crea una cuenta de acceso ni modifica las asignaciones de dispositivos. Eliminar su ficha tampoco las borra.

El acceso se comprueba en el servidor en cada petición. La búsqueda privada usa POST y las respuestas impiden el almacenamiento en caché. La auditoría privada registra cuenta, acción, TIP cuando procede y fecha, sin copiar nombres, correos ni términos de búsqueda. Las tablas privadas no están disponibles en el editor general de datos.

Esta restricción protege el acceso mediante la aplicación: los datos se almacenan sin cifrado adicional en MariaDB y están incluidos en sus copias de seguridad. Las personas con acceso directo al servidor o a la base pueden acceder a ellos.

## Plano de red interactivo

En **Redes → Plano red**, selecciona **Intranet corporativa · 10.52…** o **Internet · racks y routers propios**. Cada plano conserva sus propios elementos, conexiones y posiciones. Las IP se utilizan para consultar/buscar dispositivos; la pertenencia y el cableado se registran expresamente, sin exploración automática de la red.

Los administradores pueden:

1. **Añadir elemento**: rack, router, switch, firewall, panel de parcheo, toma, equipo, punto de acceso u otro. Cada elemento admite ubicación, notas y asociación opcional a un rack de ese plano.
2. **Buscar dispositivo** en el formulario para vincular una ficha existente por etiqueta, IP, hostname, serie o tipo. La ficha y las IP registradas se consultan desde el plano; no se modifican los datos del inventario al dibujar.
3. **Añadir conexión** entre dos elementos del mismo plano, indicando puertos opcionales, medio (cobre, fibra, Wi-Fi u otro) y notas. Un puerto identificado no puede estar ocupado por dos conexiones.
4. Arrastrar elementos, editar sus coordenadas, ordenarlos automáticamente o usar **Deshacer**. La búsqueda y los filtros de ubicación/rack facilitan recorrer el plano; **Ajustar vista** encuadra los elementos visibles.
5. Pulsar **Guardar plano** para persistir los cambios. La página avisa si sales con cambios sin guardar. Si otra persona ha guardado una versión nueva, se bloquea la sobrescritura y tus cambios permanecen en pantalla para revisarlos antes de recargar.

Las cuentas sin rol Administrador tienen modo consulta. Los guardados requieren permiso comprobado en el servidor y CSRF, y quedan registrados en actividad. Eliminar un elemento del plano retira sus conexiones y deja sin rack a sus elementos asociados; conserva los equipos del inventario.

**Ver dibujo anterior** abre el SVG original como referencia si está en `web/assets/plano_racks_zona.drawio.svg`. El nuevo editor no necesita ese archivo; el contenido del SVG se utiliza como referencia para construir el plano, sin conversión automática. La tabla `planos_red` se prepara al abrir el editor y se incluye en la copia de `inventario_it`.

## Archivos adjuntos

Las fichas de equipos, teléfonos y SIM ofrecen **Ver** para abrir sus adjuntos en otra pestaña y **Descargar** para guardarlos mediante una ruta autenticada. PDF, TXT e imágenes suelen visualizarse en el navegador; otros formatos o la configuración del navegador pueden provocar la descarga. No hay que activar esta apertura. La sección Ficheros/recursos usa su propio enlace de descarga forzada.

Conserva todo `web/uploads/` en las copias y traslados: incluye imágenes, adjuntos y recibos, no solo fotografías de equipos.

## Módulos principales (rutas)

- Dashboard: `web/dashboard.php`
- Equipos: `web/index.php`
- Nuevo equipo: `web/equipo_nuevo.php`
- Editar equipo: `web/equipo_editar.php`
- Ficha equipo: `web/equipo_ver.php`
- Redes/IP: `web/redes.php`, `web/redes_gestion.php`, `web/buscar_ip.php`
- Móviles/SIM: `web/telefonos.php`, `web/sims.php`
- Ficha SIM: `web/sims_ver.php`
- Averías: `web/averias_list.php`
- Materiales: `web/materiales.php`
- Verificaciones: `web/verificaciones.php`
- Reportes verificaciones: `web/verificaciones_reportes.php`
- Recibo movimiento: `web/recibo_movimiento.php`
- Recibo renovación equipo: `web/recibo_renovacion.php`
- Recibo renovación teléfono: `web/recibo_renovacion_telefono.php`
- Manual de usuario: `web/manual_usuario.php`
- Administración catálogos: `web/admin_catalogos.php`
- Plano de red: `web/plano_red.php`, API `web/plano_red_api.php`, referencia `web/plano_red_referencia.php`
- Árbol y equivalencias SAP: `web/ubicaciones_sap_revision.php`
- Catálogo técnico SAP: `web/ubicaciones_sap_catalogo.php`
- Traslados pendientes SAP: `web/traslados_sap.php`
- Directorio privado: `web/directorio_tip.php`
- Contraseña propia: `web/mi_cuenta.php`
- Bajas definitivas: `web/bajas_definitivas.php`
- Logs (solo admin): `web/actividad_logs.php`


## Editor de datos

Abre **Administración → Editor de datos** con una cuenta administradora. Puedes filtrar, ordenar y exportar las tablas a CSV, editar celdas, aplicar un valor común a las filas seleccionadas o pegar datos tabulados de Excel. Para pegar desde Excel, incluye la columna **id** y los nombres exactos de las columnas editables. Revisa los valores anteriores y nuevos y confirma el lote. Cada lote admite hasta 200 filas y 2000 celdas. Las relaciones, las asignaciones, los estados y los movimientos que necesitan reglas específicas se consultan en el editor y se modifican desde sus pantallas.

### Consola SQL

El acceso a la consola requiere **Superusuario**, además de una cuenta SQL **dedicada y de solo lectura** en MariaDB. Concede únicamente SELECT sobre las tablas o columnas de inventario que necesites. Este ejemplo habilita un conjunto de columnas de equipos, teléfonos, SIM y materiales. Cambia la contraseña del ejemplo por una generada para tu instalación.

~~~sql
CREATE USER 'inventario_consulta'@'%' IDENTIFIED BY 'REEMPLAZAR_POR_UN_SECRETO';
GRANT SELECT (id, etiqueta, marca, modelo, estado, ubicacion)
    ON inventario_it.equipos TO 'inventario_consulta'@'%';
GRANT SELECT (id, marca, modelo, estado, ubicacion)
    ON inventario_it.telefonos TO 'inventario_consulta'@'%';
GRANT SELECT (id, numero, operador, estado)
    ON inventario_it.sims TO 'inventario_consulta'@'%';
GRANT SELECT (id, referencia, descripcion, stock_actual, stock_minimo)
    ON inventario_it.materiales TO 'inventario_consulta'@'%';
~~~

Configura **INVENTARIO_SQL_USER** e **INVENTARIO_SQL_PASSWORD** en el entorno del despliegue (por ejemplo, en el archivo local de variables de Docker Compose) y recrea el servicio PHP. **INVENTARIO_SQL_HOST** es opcional y utiliza `db` por defecto. Con permisos por columna, indica las columnas explícitamente en la consulta. La consola admite una consulta SELECT por ejecución, con un máximo de 500 filas y un límite de tiempo de 5 segundos. El editor de tablas funciona independientemente de esta cuenta.

## Registro de actividad, seguridad y conservación

**Actividad** muestra los eventos operativos a cuentas administradoras. **Auditoría de seguridad**, exclusiva de superusuarios, reúne accesos, cambios de cuentas y permisos, contraseñas y operaciones del directorio privado. No muestra nombres ni datos de contacto del directorio.

La auditoría registra TIP e ID de quien actúa, módulo, acción, nivel, fecha, objeto afectado, IP y un identificador de solicitud para correlacionar eventos de una misma petición. Los cambios de campos auditables incluyen valores anteriores y nuevos. Se cubren equipos, teléfonos, SIM, organización local y SAP, catálogos, stock, adjuntos, cuentas y planos de red, además de los eventos ya existentes.

Los campos libres, correos, credenciales, hashes, tokens, PIN/PUK y datos personales identificados se ocultan antes de guardar. Las URL conservan solo parámetros operativos permitidos; no se guardan búsquedas ni tokens de firma. La consulta y el CSV también ocultan datos sensibles reconocibles en registros antiguos, sin reescribirlos. Las asignaciones conservan TIP con formato reconocido; los nombres libres de usuarios se protegen.

La preparación del esquema está separada de las inserciones: el logger no crea tablas ni índices durante una transacción. En cambios transaccionales, si falla su auditoría se cancela el guardado. Para eventos informativos fuera de transacción, el fallo deja un respaldo saneado en el registro técnico de PHP (`AUDITORIA_RESPALDO`) sin bloquear la consulta, el inicio ni el cierre de sesión. El respaldo no debe confundirse con un evento confirmado en la tabla.

Las pantallas ofrecen filtros por periodo, cuenta, acción, módulo, nivel y objeto, detalle desplegable, correlación por solicitud y CSV de hasta 10 000 eventos con protección frente a fórmulas. Por defecto los activos muestran 30 días; el archivo histórico se consulta por separado. Los filtros de fechas usan intervalos sobre la columna indexada y los contadores responden a los filtros actuales.

### Preparar una instalación existente

Antes de usar la versión nueva, ejecuta en cada servidor:

```sh
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --preparar
```

Conserva el histórico y añade metadatos, índices, tablas de archivo y política. Clasifica los eventos antiguos de autenticación/seguridad sin cambiar sus textos ni fechas. El script es solo de consola. No vuelvas a importar el esquema inicial para actualizar.

### Conservación y archivo

En **Auditoría de seguridad → Conservación y archivado**, un superusuario puede configurar por separado los días de permanencia de actividad y seguridad/directorio. **0**, el valor inicial, conserva los registros activos sin archivado. Se admiten entre 30 y 3650 días. Guardar la política exige la contraseña actual y no mueve registros.

**Archivar lote** requiere confirmación y contraseña: mueve hasta 1000 eventos de cada fuente, de forma transaccional, conservándolos en **Archivo histórico**. No existe purga definitiva ni se ha configurado ninguna tarea automática. El archivo sigue en la misma base: mejora el tamaño de las consultas activas, pero no reduce el espacio total ocupado.

Para simulación o mantenimiento desde consola:

```sh
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --simular
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --archivar --lotes=1
```

La simulación prevalece si se combina con `--archivar`. La ejecución respeta la política guardada; con ambos valores a 0 no archiva nada. Una eventual programación del comando corresponde al responsable del servidor y no está activada por esta actualización. Incluye también las tablas de archivo en las copias de seguridad.

## Copias de seguridad, pruebas y documentación

Las copias deben incluir `inventario_it`, todos los archivos de `web/uploads/` y la configuración del despliegue. Si utilizas Portátiles formación, añade su base `laptop_loans`, configuración y almacenamiento de recibos. Los permisos del directorio se guardan en la base de datos; una copia completa los conserva, mientras que subir solo el código no los transfiere.

Consulta [web/README.md](web/README.md) para comandos de copia/restauración, tablas auxiliares y pruebas. El [manual integrado](web/manual_usuario.php) está orientado al uso diario e incluye un índice por tareas. El módulo de portátiles mantiene su [documentación propia](laptop-loans/README.md).

## Notas importantes

- Configuración DB actual en `web/config.php`.
- Varias tablas auxiliares se crean/ajustan en runtime para compatibilidad (`equipo_sim`, `equipo_dock`, `equipos_verificaciones`, `actividad_logs`, ajustes de `secciones`).
- Este `README.md` raíz es la referencia principal del proyecto.
- El manual operativo para usuarios finales está integrado en `web/manual_usuario.php`.

## Mejoras recomendadas

1. Mover credenciales y configuración a `.env` gestionado por entorno.
2. Consolidar migraciones SQL versionadas.
3. Ampliar las pruebas existentes de ramas, contactos, directorio y cuentas a renovaciones, verificaciones, exportaciones y firmas.
4. Integrar envío SMTP corporativo (relay interno) para no depender de `mail()` local.

## Presentación de equipos, teléfonos y SIM

Las nueve pantallas de alta, edición y consulta comparten bloques de identificación, asignación, relaciones, estado y notas. Los datos secundarios se despliegan cuando hacen falta. Guardar y Cancelar permanecen accesibles y se avisa al salir con cambios pendientes. Los errores enlazan con el campo correspondiente.

Los campos usan fondo neutro; azul para acciones y foco, verde para asignación/actividad, ámbar para avisos y cambios pendientes, rojo para errores/bajas y gris para estados neutros. Cada estado conserva su texto. Hay botones para copiar identificadores y direcciones. PIN y PUK se muestran ocultos, con revelado temporal de 60 segundos; esta protección visual no sustituye los permisos existentes.

La actualización incluye `web/assets/activos_ui.css`, `web/assets/js/activos_ui.js`, `web/includes/asset_presentacion.php`, `web/includes/adjunto_descarga.php`, `web/adjunto_descargar.php` y las nueve páginas de activos. No requiere migración de base de datos. Recarga sin caché tras subirlos.

## Materiales y fungibles: stock y trazabilidad

El módulo incorpora filtros por categoría, ubicación y estado, resumen de disponibilidad, formularios comunes, compatibilidad al crear y editar, imágenes validadas y movimientos de entrada/salida/ajuste. El stock se modifica exclusivamente mediante movimientos después del alta. Cada movimiento nuevo guarda la TIP de la sesión, destinatario opcional y saldo anterior/posterior. Los ajustes se almacenan como entrada o salida con motivo `[AJUSTE]`, conservando el esquema de tipos existente. Los registros antiguos no se rellenan con datos supuestos.

**Actualización necesaria en cada servidor**, después de la copia de seguridad y de subir todos los archivos nuevos y modificados, antes de usar materiales:

```bash
docker exec inventario_php php /var/www/html/tools/materiales_preparar.php
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --preparar
```

Sin Docker, ejecuta `php tools/materiales_preparar.php` desde la carpeta web usando la configuración de ese servidor. El comando de materiales es repetible: añade `actor_tip`, `destinatario_tip`, `stock_antes` y `stock_despues` a `materiales_movimientos`, sin modificar existencias ni históricos. No reimportes el SQL inicial sobre una base en uso.

Archivos del módulo: las seis páginas `material*.php`, `includes/materiales_servicio.php`, `includes/materiales_ui.php`, `includes/material_formulario.php`, `tools/materiales_preparar.php`, `assets/js/materiales_ui.js` y los componentes compartidos `includes/asset_presentacion.php`, `assets/js/activos_ui.js`, `assets/activos_ui.css`. Conserva `uploads/materiales` y la configuración del servidor. Recarga completamente después de actualizar.

Las imágenes nuevas se validan por contenido real y dimensiones, se limitan a 5 MB y se almacenan con nombre aleatorio y extensión controlada. Las anteriores se conservan al reemplazarlas. Los formularios incorporan CSRF; stock, movimiento y auditoría se guardan en la misma transacción con bloqueo de fila.

Pruebas:

```bash
docker exec inventario_php php /var/www/html/tests/materiales_test.php
docker exec inventario_php php /var/www/html/tests/materiales_concurrencia_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/materiales_http_test.php A58656F
```

La prueba de servicio usa tablas temporales. La prueba concurrente crea y retira su propio material de prueba y usa auditoría temporal; verifica que dos salidas simultáneas con una unidad generen un solo movimiento. La prueba HTTP consulta pantallas y envía formularios inválidos sin guardar activos ni existencias.

Los materiales admiten **Código ALFIL opcional** (hasta 50 caracteres), conservando ceros iniciales. Se puede crear o editar, consultar y copiar desde la ficha, y buscar/exportar desde el listado. Ejecuta de nuevo `tools/materiales_preparar.php` en cada servidor para añadir `materiales.numero_alfil`; los materiales existentes quedan sin código hasta que lo registres.

## Ubicación física y ubicación técnica SAP independientes

En **Ubicaciones físicas / SAP** se gestionan tres vistas: árbol de ubicaciones físicas (sedes, edificios, plantas o dependencias), organización local de referencia y jerarquía oficial SAP. Cada equipo, teléfono y SIM puede tener una ubicación física y un código SAP diferentes, con revisión independiente. Ejemplo: equipo físicamente en Unidad Portuaria Barcelona y asignado técnicamente a GEAS dentro de la jerarquía SAP.

Los valores existentes de ubicación/departamento/sección y las equivalencias de grupos se conservan. No se convierte automáticamente una ubicación antigua en un destino físico ni una equivalencia de grupo en una asignación individual revisada. Las fichas muestran los nuevos datos explícitos y los anteriores como organización local. Los cambios de la organización local no reescriben estas asignaciones.

Uso:

1. Un administrador crea la jerarquía física con **Crear ubicación física**. **Editar** permite cambiar nombre y superior; se impiden ciclos y nombres duplicados bajo el mismo superior.
2. Selecciona una rama de la organización local para localizar activos existentes. Las ramas físicas/SAP filtran las asignaciones nuevas que ya se han revisado; buscar en el árbol SAP no asigna activos.
3. Selecciona equipos, teléfonos o SIM (máximo 500 por lote; páginas de 50). La selección se conserva al cambiar de filtro, rama o página. Puedes vaciarla antes de preparar otro lote.
4. Elige destino físico, destino SAP o ambos. **Conservar valor actual** deja intacto ese dato y su revisión. **Sin asignación** lo vacía y lo marca como revisado.
5. **Revisar cambios** muestra el antes y después por activo. **Confirmar y guardar lote** aplica todo en una transacción con auditoría. La vista previa caduca a los 10 minutos. Si un activo cambia desde la revisión, el lote completo se cancela.

Los usuarios ordinarios consultan; solo administradores editan. Los nueve formularios y fichas de activos incluyen las ubicaciones independientes. Una SIM tiene asignación propia: no se traslada automáticamente al mover su teléfono o equipo; selecciónala también cuando corresponda. Los activos nuevos o sustitutos comienzan pendientes salvo asignación explícita. Los departamentos y secciones propios se siguen gestionando desde el árbol local enlazado.

**Actualización en cada servidor**, después de copiar todos los archivos nuevos y modificados y antes de usar el organizador:

```bash
docker exec inventario_php php /var/www/html/tools/ubicaciones_activos_preparar.php
```

Sin Docker, ejecuta `php tools/ubicaciones_activos_preparar.php` desde la carpeta web con la configuración del servidor. Es repetible y crea `ubicaciones_fisicas` y `activos_ubicaciones`; no modifica activos ni realiza asignaciones automáticas. Requiere el catálogo `ubicaciones_tecnicas_sap` existente y la auditoría preparada como se indica arriba. Las instalaciones nuevas incluyen `db/ubicaciones_activos.sql`. No reimportes el SQL inicial sobre una base existente.

Archivos nuevos: `web/organizar_ubicaciones.php`, `web/organizar_ubicaciones_api.php`, `web/includes/ubicaciones_activos.php`, `web/includes/ubicaciones_activos_ui.php`, `web/assets/organizar_ubicaciones.css`, `web/assets/js/organizar_ubicaciones.js`, `web/tools/ubicaciones_activos_preparar.php` y el SQL auxiliar. Sube también las nueve pantallas de activos, la cabecera, el componente visual compartido y la pantalla de equivalencias modificados. Conserva la configuración y las carpetas de subidas.

Validación sin modificar asignaciones reales:

```bash
docker exec inventario_php php /var/www/html/tests/ubicaciones_activos_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/ubicaciones_activos_http_test.php A58656F
```

La prueba de servicio utiliza tablas temporales. La prueba HTTP consulta y genera una vista previa sin confirmarla; verifica permisos, CSRF y tokens de confirmación.

### Aprovechar las ubicaciones existentes

El organizador incluye **Aprovechar ubicaciones que ya existen en el inventario**, abierto inicialmente si el árbol físico está vacío. Lee tanto el catálogo `ubicaciones` como los valores usados en equipos y teléfonos, incluidos nombres que no estén en el catálogo. Las variantes que solo difieren en mayúsculas o espacios se proponen juntas, mostrando los nombres originales y los recuentos; no se modifica el origen.

Marca las candidatas que sean lugares físicos. Para cada una puedes indicar otro nombre y un superior existente, o reutilizar directamente una ubicación física existente. Varias candidatas con el mismo destino se agrupan. Si coinciden nombre y superior con una ubicación ya creada, se reutiliza sin duplicarla. Puedes incorporar primero las sedes y después sus dependencias.

La opción **Asignar también los equipos y teléfonos pendientes** permite trasladar solo los activos sin revisión física. Los que ya tengan ubicación física revisada, aunque esté vacía, se conservan; SAP y las SIM no se modifican. Desmárcala para recuperar únicamente los nombres. **Revisar incorporación** muestra destinos, recuentos y una lista desplegable de los activos incluidos. Solo **Confirmar incorporación** escribe los datos; la vista previa caduca a los 10 minutos. Si cambian las fuentes, los activos o el árbol físico, hay que revisarla de nuevo. Creación, agrupación, asignaciones y auditoría se confirman en una sola transacción.

Límites: 100 candidatas y 500 activos por lote. Si una candidata supera 500 activos pendientes, incorpora solo el nombre y utiliza después el listado del organizador para asignar sus activos en varios lotes. La lista de candidatas es global, aunque se abra el organizador desde la ficha de un único activo.

Esta ampliación no requiere otra migración si ya están preparadas las tablas de ubicaciones independientes. Incluye los nuevos `web/includes/ubicaciones_importacion.php` y `web/assets/js/ubicaciones_importacion.js`, además del organizador, API, servicio compartido, JavaScript principal y CSS modificados. Prueba de integración con tablas temporales: `docker exec inventario_php php /var/www/html/tests/ubicaciones_importacion_test.php`.

### Jerarquía local: ubicación → departamento → sección

La estructura revisada distingue tres tipos de rama. Un **departamento** pertenece a una **ubicación** y una **sección** a un **departamento**. Ejemplo: `ZONA → MANDO OPERACIONES → PLANA MAYOR OPERACIONES`. Se permiten también sububicaciones (por ejemplo, edificio o planta) dentro de otra ubicación. Las secciones homónimas de departamentos distintos son nodos diferentes.

Cada rama muestra su tipo y accesos para añadir departamentos o secciones según corresponda. En el formulario **Crear ubicación, departamento o sección** elige el tipo y el superior. El servidor valida padres, ciclos, nombres repetidos dentro del mismo superior y cambios de tipo incompatibles con los hijos. Mover un departamento conserva sus secciones y los activos asignados a ellas. SAP se mantiene independiente.

Al aprovechar ubicaciones existentes, **Recuperar también los departamentos y sus secciones de cada ubicación** viene marcado. La vista previa muestra las ramas que se crearán o reutilizarán y la sección/departamento de destino de cada activo pendiente. Se recuperan relaciones usadas por equipos/teléfonos y ramas locales explícitas sin activos; no se asigna un catálogo genérico de secciones a departamentos desconocidos. Si un activo tiene sección pero no departamento, se conserva su dato anterior y queda en la ubicación para revisarlo, sin inventar un padre.

Puedes recuperar toda la estructura dejando desmarcada la asignación de activos. Esto permite incorporar una ubicación grande y sus departamentos/secciones antes de asignar sus activos en lotes de hasta 500. Los registros ya revisados no se trasladan automáticamente. Los valores antiguos continúan disponibles como referencia y las fichas muestran la ruta revisada, su departamento y su sección.

**Actualización:** vuelve a ejecutar `docker exec inventario_php php /var/www/html/tools/ubicaciones_activos_preparar.php`. El comando añade `ubicaciones_fisicas.nivel`, conserva los nodos anteriores como ubicaciones y no mueve activos ni cambia sus asignaciones. Sube también el servicio/UI de ubicaciones, el importador, sus scripts, la API, la página del organizador, el componente visual compartido y `includes/seccion_sap_ficha.php` modificados. Los tests temporales cubren la jerarquía del ejemplo, secciones homónimas, ramas sin activos y traslados completos de departamentos.

## Direcciones MAC: formato único y datos existentes

El formato de almacenamiento es **AA:BB:CC:DD:EE:FF**, con seis pares hexadecimales en mayúsculas. Alta y edición de equipos aceptan `aabbccddeeff`, `aa-bb-cc-dd-ee-ff`, `aa:bb:cc:dd:ee:ff` y `aabb.ccdd.eeff`, además de espacios al copiar. El navegador lo presenta normalizado al salir del campo; el servidor vuelve a validar y normalizar, incluso con JavaScript desactivado. Una MAC incompleta o con caracteres no hexadecimales no permite guardar. El campo sigue siendo opcional: vacío se guarda como NULL. No se inventan direcciones ni se prohíbe que una interfaz tenga la misma MAC en varias IP.

En **Administración → Editor de datos → Direcciones IP**, MAC también es editable, con validación y vista previa del formato definitivo. IP, relaciones y estados mantienen sus restricciones anteriores. Esto permite corregir una MAC histórica inválida sin utilizar SQL.

Para revisar una base existente (sin cambios):

```bash
docker exec inventario_php php /var/www/html/tools/macs_normalizar.php
```

Para normalizar las existentes e instalar la protección de futuras escrituras SQL en MariaDB:

```bash
docker exec inventario_php php /var/www/html/tools/macs_normalizar.php --aplicar --instalar-reglas
```

`--aplicar` normaliza solo los valores interpretables y convierte cadenas vacías/espacios a NULL. Deja las MAC inválidas intactas e indica sus IDs para revisión. No borra filas ni fusiona duplicados. Crea antes un respaldo JSON privado (permisos 0600) fuera de la carpeta web y muestra su ruta, por defecto en `/tmp` dentro del contenedor. Copia ese respaldo fuera del contenedor para conservarlo tras recrearlo; también puedes especificar `--respaldo=/ruta/privada/copia.json` con una carpeta existente. No sobrescribe respaldos existentes. El cambio de datos y su auditoría se confirman juntos; ante un cambio concurrente o fallo de auditoría se cancela todo el lote.

`--instalar-reglas` requiere permiso TRIGGER y utiliza `CREATE OR REPLACE TRIGGER` de MariaDB. Instala reglas propias de INSERT y UPDATE de MAC en `ips_equipos`; las MAC inválidas antiguas que no se toquen no bloquean cambios en otras columnas. No se ejecuta DDL desde los formularios. Para escrituras SQL directas, el valor de entrada también debe caber en el VARCHAR(17) existente; los formularios normalizan antes de enviarlo. La validación no comprueba disponibilidad de red, fabricante, unicidad ni titularidad de la MAC.

Actualiza `equipo_nuevo.php`, `equipo_editar.php`, `equipo_ver.php`, `includes/admin_datos.php` y añade `includes/mac.php`, `includes/mac_mantenimiento.php`, `assets/js/mac_ui.js` y `tools/macs_normalizar.php`. Ejecuta el comando en cada servidor y recarga completamente los formularios. No hace falta importar de nuevo el esquema SQL.

Pruebas:

```bash
node web/tests/mac_ui_test.js
docker exec inventario_php php /var/www/html/tests/mac_test.php
docker exec inventario_php php /var/www/html/tests/mac_reglas_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/mac_http_test.php A58656F
```

El servicio usa tablas temporales. La prueba de triggers crea una tabla aislada con nombre aleatorio y la retira al terminar. La prueba HTTP fuerza un error de otro campo para comprobar la normalización sin guardar equipos ni IP.

### Selector SAP con búsqueda

En altas y ediciones de equipos, teléfonos y SIM y en las asignaciones del organizador, el selector SAP permite **Buscar o cambiar la unidad SAP**. Busca por nombre, código o palabras de la ruta, sin distinguir acentos ni mayúsculas. El filtro separa unidades de Zona, cada Comandancia y otras ramas del catálogo; se utiliza la jerarquía existente. Cada resultado muestra primero nombre y código, con la ruta completa debajo, sin el menú horizontal de rutas repetidas.

Escribe, por ejemplo, `GEAS`, `Puerto`, `UOPJ Barcelona` o parte del código. Pulsa el resultado para seleccionarlo y utiliza después el guardado habitual del formulario o la revisión del lote. La búsqueda no guarda nada por sí sola. Se mantienen las opciones Conservar y Sin asignación. Los resultados se muestran de 30 en 30 con **Mostrar más resultados**. Con teclado, flecha abajo o Intro desde el buscador lleva al primer resultado; Tab recorre los botones y Escape cierra la búsqueda.

La mejora conserva el select original y su valor enviado al servidor; sin JavaScript sigue disponible el desplegable original. Actualiza `includes/asset_presentacion.php` y `organizar_ubicaciones.php`, y añade `assets/js/sap_selector.js` y `assets/sap_selector.css`. No requiere migración ni reasignación de datos. Recarga completamente las pantallas tras actualizar. Prueba: `node web/tests/sap_selector_test.js`.
