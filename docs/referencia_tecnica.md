# Referencia técnica de módulos

La guía vigente de despliegue, actualización y recuperación está en [Administración y mantenimiento](../web/README.md). Este documento conserva los detalles de tablas y módulos; para desplegar utiliza siempre esa guía.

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

## Editor de planos de red

`plano_red.php` muestra dos planos independientes: `intranet` e `internet`. La interfaz utiliza HTML/SVG y recursos locales (`assets/plano_red.css` y `assets/js/plano_red.js`); no depende de un editor externo ni envía el plano a servicios de terceros.

El helper `includes/plano_red.php` crea `planos_red` con una fila por infraestructura. Cada fila almacena el documento de elementos/conexiones, una versión y los datos de última modificación. Las filas iniciales están vacías. Abrir la pantalla no importa ni deduce cableado desde las IP o desde el SVG anterior.

| Operación | Comportamiento |
| --- | --- |
| Consulta | Disponible a cuentas autenticadas; filtros, zoom, detalle y enlaces a fichas. |
| Edición | Rol Administrador comprobado en la base; las cuentas con permiso de superusuario también conservan ese rol base. |
| Inventario | Vínculo opcional por ID de equipo, mostrando etiqueta, hostname e IP registradas al cargar. La búsqueda devuelve hasta 30 resultados y no incluye datos del directorio privado. |
| Posiciones | Arrastre, flechas de teclado, coordenadas en formulario o distribución automática. |
| Conexiones | Extremos del mismo plano, puertos opcionales y medio cobre/fibra/Wi-Fi/otro. |
| Guardado | POST JSON con CSRF, validación, transacción, revisión de versión y auditoría `PLANO_RED_GUARDAR`. |

`plano_red_api.php` ofrece lectura del plano, búsqueda de equipos para edición y guardado. Un documento admite hasta 500 elementos y 1000 conexiones; la petición de guardado admite hasta 1 MiB. Se rechazan identificadores repetidos, racks externos al plano, puertos duplicados, coordenadas fuera de rango y equipos vinculados que ya no existan. Un mismo equipo solo aparece una vez en cada plano. Los conflictos de versión devuelven HTTP 409 sin sustituir el documento vigente.

**Guardar plano** es explícito; los cambios temporales y el historial de deshacer viven en la pestaña hasta guardar o salir. Ante un error de guardado se conservan en pantalla. El editor no realiza sondeos, descubrimiento de dispositivos ni comprobaciones de disponibilidad de red.

`plano_red_referencia.php` conserva la vista del dibujo anterior. Mantén su archivo `assets/plano_racks_zona.drawio.svg` en el servidor si lo utilizas; si falta, se muestra un aviso y el editor sigue funcionando. La nueva topología se construye en el editor usando el dibujo como referencia.

Al desplegar, incluye los PHP nuevos, el helper, el JS y el CSS; no basta con sustituir `plano_red.php`. No se necesita un comando de provisión específico: el esquema se crea al abrir la pantalla con los permisos habituales de creación de tablas. Las copias de `inventario_it` incluyen los planos.

Pruebas con tablas temporales y verificación HTTP sin guardar documentos reales:

```sh
docker exec inventario_php php /var/www/html/tests/plano_red_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/plano_red_http_test.php TIP_ADMINISTRADORA
```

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

## Mantenimiento de auditoría

`includes/logger.php` inserta eventos sin ejecutar DDL. `ensureActividadLogsSchema` solo debe invocarse fuera de transacciones; el comando de preparación y las pantallas de consulta preparan el esquema explícitamente. Las operaciones auditadas incorporan su evento antes del commit; las lecturas e incidencias informativas disponen de respaldo en el log técnico PHP si falla la tabla. El prefijo del respaldo es `AUDITORIA_RESPALDO` y el contenido también está saneado.

`actividad_logs` incorpora `usuario_id`, `entidad`, `entidad_id`, `cambios`, `solicitud_id` y `visibilidad`. Los índices combinados cubren ámbito/fecha, actor/fecha, objeto y solicitud. La clasificación de los eventos antiguos se realiza al añadir `visibilidad`, conservando los valores originales. `directorio_tip_auditoria` conserva metadatos de petición, pero ningún valor personal de las fichas.

`actividad_logs.php` muestra el ámbito operativo. `auditoria_seguridad.php` exige permiso de superusuario y combina eventos de seguridad con auditoría del directorio. La misma restricción se aplica a exportaciones y a la configuración; cambiar parámetros de URL no amplía los permisos. Los eventos antiguos se sanean al mostrarlos o exportarlos, sin alterar los originales en la base. El CSV neutraliza los valores que puedan interpretarse como fórmulas.

`logs_politica` separa los días activos de operación y seguridad/directorio. Los dos valores empiezan en 0. `logs_mantenimiento.php` permite configurar la política y ejecutar lotes con reautenticación; **Archivo histórico** permite consultar `actividad_logs_archivo` y `directorio_tip_auditoria_archivo`. Cada lote bloquea la política, copia los eventos seleccionados y retira sus filas activas en la misma transacción; si hay conflicto se cancela el lote completo. No hay eliminación definitiva ni tarea programada por defecto. El archivo ocupa espacio en la misma base y debe conservarse en los backups.

El comando de consola permite preparar, simular o archivar. `--archivar` procesa un lote por defecto, con máximo 1000 eventos por fuente. `--lotes=N` permite entre 1 y 100 ejecuciones; `--simular` nunca mueve datos aunque aparezca junto a `--archivar`.

```sh
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --preparar
docker exec inventario_php php /var/www/html/tools/logs_mantenimiento.php --simular
docker exec inventario_php php /var/www/html/tests/logger_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/logs_http_test.php TIP_SUPERUSUARIO
```

Las pruebas de logger usan exclusivamente tablas temporales y eventos ficticios; comprueban secretos, diferencias de campos, rollback, partición de seguridad, intervalos de fecha y archivado. La prueba HTTP no cambia la política ni mueve eventos reales, aunque sus consultas y rechazos generan la auditoría normal de la aplicación.

## Interfaz común de activos

Altas, ediciones y fichas de equipos, teléfonos y SIM comparten `includes/asset_presentacion.php`, `assets/activos_ui.css` y `assets/js/activos_ui.js`. Se conservan los controles y las reglas de cada formulario; el script reorganiza sus bloques, añade navegación, errores enlazados, copiado y aviso de cambios pendientes. Los colores son semánticos y mantienen etiquetas textuales. PIN/PUK quedan enmascarados y se ocultan de nuevo a los 60 segundos o al cambiar de pestaña.

`adjunto_descargar.php` requiere sesión, comprueba el activo y limita la ruta real a `uploads/adjuntos`, incluidos enlaces simbólicos. Envía descarga forzada; Ver conserva la apertura del navegador. Esta actualización visual no requiere cambios de esquema.

Comprobación HTTP de las nueve pantallas, con una cuenta administradora existente y sin guardar activos:

```bash
docker exec --user www-data -i inventario_php php /var/www/html/tests/activos_ui_http_test.php A58656F
```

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

## Averías y seguimiento

`includes/averias.php` centraliza apertura, actualización, sincronización desde el equipo y cierre. `averias.estado` conserva ABIERTA/CERRADA para compatibilidad. La preparación aditiva crea `averias_control` (fase, gestión explícita, prioridad, responsable, próxima revisión, versión y última edición) y `averias_actuaciones` (eventos con fecha, TIP, texto y cambios). Ambas referencian la avería original. Si faltan `fecha_cierre` o `solucion_aplicada`, se añaden sin completar registros históricos. No se fusionan ni se cierran averías antiguas automáticamente.

Las operaciones bloquean primero el equipo y después la avería/control, comprueban estado y versión y guardan cambios, actuaciones y auditoría en una transacción. Dos aperturas para el mismo equipo se serializan sobre su fila; la segunda continúa la avería existente mediante un aviso. Un cierre repetido o desactualizado se rechaza y no cambia otro equipo: el equipo se obtiene de la avería, nunca de un ID enviado por el formulario. La solución y el estado final son obligatorios; el cierre solo permite abandonar Averiado cuando no quedan otras averías abiertas. Los fallos de historial o auditoría revierten la operación.

La edición del equipo conserva la versión mostrada inicialmente y sincroniza los datos descriptivos sin sobrescribir actuaciones ni metadatos de seguimiento. La verificación que actualiza el equipo y la renovación comprueban las averías abiertas. Las altas y verificaciones que marcan Averiado crean una incidencia pendiente de diagnóstico si no existe otra. Los controles que se registran sin actualizar el equipo no modifican sus averías. El editor SQL administrativo y las escrituras SQL externas siguen siendo herramientas excepcionales: las incoherencias heredadas se señalan en el panel y la ficha, sin corregirlas automáticamente.

`averias_list.php` combina filtros de servidor, búsquedas por todas las IP del equipo sin duplicar filas, resumen y paginación de 50. `averia_nueva.php` selecciona un equipo mediante búsqueda de hasta 30 resultados. `averia_ver.php` muestra seguimiento e historial; `averia_cerrar.php` exige cierre explícito; `averia_parte.php` produce el parte imprimible con el ID GATI, datos actuales del equipo, actuaciones y solución. La próxima revisión usa una fecha sin notificaciones ni tareas programadas.

Al desplegar, incluye todos esos PHP, `includes/averias_ui.php`, `assets/averias.css`, las integraciones en equipos/verificaciones, la cabecera y el manual. La preparación se ejecuta al abrir el módulo o antes de reabrir el servicio con:

```sh
docker exec inventario_php php /var/www/html/tools/averias_preparar.php
```

La cuenta de conexión necesita permisos de creación de tablas y, si faltan las columnas antiguas, de ALTER. Prepara también la auditoría con el procedimiento habitual. Los datos nuevos forman parte de la copia de `inventario_it`; no reimportes el SQL histórico de instalación. Recarga los formularios tras desplegar.

Pruebas:

```sh
docker exec inventario_php php /var/www/html/tests/averias_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/averias_http_test.php
node web/tests/averias_interfaz_test.cjs
```

La prueba de servicio utiliza tablas temporales, incluidas las simulaciones de fallo. La HTTP usa una cuenta administradora ya existente, sesiones de prueba que retira al finalizar, lecturas y solicitudes rechazadas; las denegaciones generan auditoría. La de navegador usa `fixtures_averias.php` con un PDO ficticio sin conexión, requiere PHP, Node 20+, `playwright-core` y un navegador compatible (`BROWSER_EXECUTABLE`); admite `PHP_EXECUTABLE` y las dependencias mediante `NODE_PATH`.


## Telefonía IP y catálogo de modelos

`telefonos_ip.php` y las fichas `telefono_ip_nuevo.php`, `telefono_ip_editar.php` y `telefono_ip_ver.php` gestionan un inventario independiente de móviles y SIM. `telefonos_ip_export.php` utiliza la misma consulta y filtros del listado. Las cuentas autenticadas consultan; la gestión exige rol Administrador comprobado en la base y POST con CSRF.

La tabla `telefonos_ip` almacena `modelo_id`, una copia de referencia del nombre `modelo`, `extension`, `ip`, `fisica_id`, `mac`, `numero_serie`, `estado`, `observaciones`, versión y fechas. `fisica_id` apunta al catálogo compartido `ubicaciones_fisicas`; se valida al guardar. No usa los textos de organización antigua. La tabla tiene claves únicas para MAC y serie, ambas opcionales; las extensiones e IP son datos opcionales y no reservan direcciones de `ips_equipos`. El resumen y el listado general excluyen `Baja definitiva`; el histórico contiene únicamente ese estado.

Las altas y ediciones son transaccionales, registran auditoría `TELEFONIA_IP` y detectan versiones obsoletas antes de sustituir datos. El esquema está en `db/telefonos_ip.sql` para instalaciones nuevas y en `includes/telefonos_ip_schema.php` para la herramienta CLI; las pruebas comprueban su coincidencia cuando ambos están disponibles. La actualización existente se prepara según la guía de mantenimiento. Las lecturas no ejecutan DDL.

Comprobaciones sin modificar terminales existentes:

```sh
php web/tests/telefonos_ip_test.php
docker exec inventario_php php /var/www/html/tests/telefonos_ip_test.php --mysql
docker exec --user www-data inventario_php php /var/www/html/tests/telefonos_ip_http_test.php
```

La prueba MariaDB usa tablas temporales. La prueba HTTP utiliza sesiones de comprobación que se destruyen al terminar y valida permisos, CSRF, filtros y renderizado sin insertar terminales.


`telefonos_ip_catalogo.php` administra `telefonos_ip_marcas` y `telefonos_ip_modelos`, con IDs estables, unicidad de nombre normalizado por marca, versión e indicador de disponibilidad para el modelo. Las fichas, filtros y resúmenes resuelven marca/modelo por ID; las consultas y exportaciones comparten los mismos joins. El campo anterior `modelo` se conserva como referencia compatible con enlaces antiguos.

La preparación `tools/telefonos_ip_preparar.php` crea el catálogo, amplía el campo de referencia, añade `modelo_id` y vincula los terminales anteriores. La primera preparación incluye Cisco 7821/8861; repetirla conserva las correcciones y desactivaciones del catálogo. La migración no cambia la versión ni los datos operativos del terminal. Los modelos desactivados no se asignan a nuevos terminales, pero se pueden conservar al editar uno que ya los utiliza.

La imagen opcional del modelo se almacena en `web/uploads/telefonos_ip/modelos/`, con nombre aleatorio. Se comprueba tamaño, MIME real, dimensiones y decodificación; se recodifica antes de guardar. No se admiten SVG ni URLs externas. Si falla el guardado del catálogo, se descarta la imagen recién subida. Incluye esta carpeta en las copias de subidas y permite escritura al usuario del servicio PHP. Las operaciones de catálogo requieren permisos reales de administrador y CSRF y quedan auditadas con `TELEFONIA_IP`.
