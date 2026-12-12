# Inventario IT

Aplicación web en PHP para gestionar el inventario de equipos informáticos de un departamento, el control de IPs, la gestión de redes y la gestión de averías (con generación de partes/imprimibles).

Está pensada para uso interno en un departamento IT.

---

## Funcionalidades principales

- **Inventario de equipos**

  - Alta, edición, baja y visualización de equipos.
  - Campos: tipo, marca, modelo, número de serie, hostname, usuario asignado, departamento, ubicación, proveedor, fecha de alta, coste, estado, notas…
  - Campo de **imagen del equipo** (ruta a fichero) para tener una referencia visual.

- **Control de IPs**

  - Asociación de IP principal a cada equipo.
  - Control de IPs libres/ocupadas.

- **Gestión de redes**

  - Gestión básica de redes y relación con los equipos.

- **Gestión de averías**
  - Apertura y cierre de averías asociadas a un equipo.
  - Dos números de asunto: asunto interno (GATI / ID propio) y número de referencia del proveedor externo.
  - Listado de averías con buscador.
  - **Generación de parte de avería en HTML imprimible/PDF**, incluyendo:
    - Datos del equipo.
    - Datos de la avería.
    - Imagen del equipo (si está configurada).
    - Logo del departamento (opcional).

---

## Estructura básica del proyecto

(Suponiendo estructura similar a:)

```text
inventario-it/
└── web/
    ├── Dockerfile
    ├── config.php
    ├── index.php                # Listado principal de equipos
    ├── equipo_nuevo.php         # Alta de equipo
    ├── equipo_editar.php        # Edición de equipo
    ├── equipo_ver.php           # Ficha de equipo
    ├── equipo_borrar.php
    ├── averias_list.php         # Listado de averías
    ├── averia_parte.php         # Parte imprimible de avería
    ├── averia_cerrar.php
    ├── redes.php                # Gestión de redes
    ├── get_ips_libres.php       # Control de IPs
    ├── includes/                # Cabeceras, conexiones, funciones comunes
    ├── vendor/                  # Dependencias (si se usa Composer)
    ├── uploads/
    │   └── equipos/             # Imágenes de los equipos
    └── assets/
        └── logo_departamento.png  # Logo del departamento (opcional)
```

## PERMISOS UPLOAD

sudo chown -R www-data:www-data /home/jsenen/inventario-it/web/uploads
sudo chmod -R 775 /home/jsenen/inventario-it/web/uploads

# Migración del proyecto Inventario-IT a otro PC

Este documento explica cómo **mover el proyecto completo** (código + base de datos + imágenes + configuración) a otro ordenador, ya sea para clonarlo, migrarlo o ponerlo en producción.

Incluye procedimientos tanto para instalaciones **con Docker** como para **LAMP clásico (Apache + PHP + MySQL/MariaDB)**.

---

## 📁 1. Qué hay que copiar

Para que el proyecto funcione igual en otro PC necesitas tres cosas:

1. **Código completo del proyecto**, normalmente en:
2. **Base de datos MySQL/MariaDB**: contiene equipos, usuarios, averías, redes, logs, etc.
3. **Carpeta de imágenes**:
   Ya contiene las imágenes de los equipos, necesarias para que todo se vea igual.

---

## 🗄️ 2. Exportar la base de datos del PC original

### ✔️ Si MySQL/MariaDB está instalado en el sistema (LAMP)

Ejecutar:

```bash
mysqldump -u TU_USUARIO -p inventario_it > inventario_it_backup.sql
docker ps
docker exec -i inventario-db \
    mysqldump -u TU_USUARIO -p inventario_it > inventario_it_backup.sql
scp -r usuario@IP_ORIGEN:/ruta/inventario-it ~/inventario-it
scp usuario@IP_ORIGEN:/ruta/inventario_it_backup.sql ~/
mysql -u TU_USUARIO -p -e "CREATE DATABASE inventario_it CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u TU_USUARIO -p inventario_it < inventario_it_backup.sql
```

## PERMISOS Carpetas

cd ~/inventario-it/web
mkdir -p uploads/equipos
sudo chown -R www-data:www-data uploads
sudo chmod -R 775 uploads

## Organización visual de equivalencias SAP / Alfil

En **Ubicaciones → Equivalencias SAP**, el selector «Organizar vista» permite navegar
por ubicación → departamento → sección del inventario, por la jerarquía del catálogo
SAP o mediante la tabla. El buscador y el filtro de estado se aplican a las tres vistas.
La vista SAP incluye propuestas pendientes de validar; el estado de cada grupo indica
si la relación está confirmada. Los grupos sin destino aparecen en una rama aparte.

Los administradores pueden pulsar «Asignar», «Revisar» o «Editar» y elegir el
departamento directamente en el árbol SAP del editor. Si necesitan una sección,
cambian «Al pulsar una unidad, asignarla como» a «Sección» y eligen un descendiente.
La relación se guarda con «Guardar equivalencia»; elegir un departamento reinicia
la sección del editor. Los nombres locales y la jerarquía oficial SAP se conservan:
esta pantalla organiza equivalencias de los grupos que tienen equipos o teléfonos,
no mueve ni renombra los catálogos locales.

En cada grupo, **Corregir nombres** permite cambiar una sección solo en su
ubicación y departamento, un departamento dentro de su ubicación o una ubicación
completa. El diálogo indica cuántos grupos abarca el cambio, incluidos los ocultos
por filtros. Se actualizan equipos, teléfonos y equivalencias en una transacción.
Las secciones homónimas de otras ramas conservan sus nombres. Al usar un nombre
existente se agrupan los registros; las equivalencias o códigos de sede SAP
incompatibles bloquean la operación. Los catálogos anteriores se conservan para
no afectar a otros usos; no se borran entradas antiguas automáticamente.

Prueba de integración (solo CLI, tablas temporales sin cambios persistentes):
`docker exec inventario_php php /var/www/html/tests/organizacion_local_test.php`.

Al confirmar una equivalencia, **Adoptar los nombres SAP en el inventario** está
marcado inicialmente. Aplica la denominación exacta del departamento SAP a toda
la rama de esa ubicación y, si se elige sección SAP, cambia el nombre de la sección
del grupo seleccionado. Sin sección SAP se conserva la sección local. Puede
desmarcarse para guardar únicamente la equivalencia. La confirmación y los
cambios de nombres se guardan juntos; un error revierte toda la operación.

**Añadir sección propia** crea una rama local en la ubicación y departamento
elegidos sin inventar un código SAP. Aparece con cero activos y está disponible
en los formularios de equipos y teléfonos de esa rama. En la vista SAP se sitúa
bajo el departamento si sus equivalencias confirmadas identifican un único
código; si no, queda en «Sin equivalencia SAP». Estas ramas se guardan en
`ramas_locales`, creada automáticamente al abrir Equivalencias SAP.

**Eliminar sección** actúa solo en la ubicación y departamento del grupo. Una
sección vacía se elimina directamente; si contiene equipos o teléfonos hay que
elegir otra sección de la misma rama. Los registros se trasladan en una única
transacción, se elimina la equivalencia SAP del origen y se conserva la del
destino. No se elimina ninguna entrada del catálogo compartido ni del catálogo
SAP. `secciones_excluidas` evita que la sección eliminada siga apareciendo en los
formularios de esa rama a través de configuraciones generales del departamento.
«Añadir sección propia» permite recuperarla si vuelve a ser necesaria. El antiguo
acceso de borrado del catálogo remite ahora a esta gestión por ramas.

**Eliminar departamento** actúa sobre todo el departamento de la ubicación
seleccionada, incluidos los grupos ocultos por los filtros. Si contiene secciones
(incluso vacías), equipos o teléfonos exige otro departamento de la misma
ubicación como destino. Traslada las secciones y sus registros conservando sus
nombres; las secciones homónimas quedan agrupadas. Las equivalencias SAP del
origen se retiran y las del destino permanecen; las nuevas ramas trasladadas
pueden revisarse después. La operación completa es transaccional.

El catálogo global y los departamentos homónimos de otras ubicaciones se
conservan. La tabla `departamentos_excluidos`, creada al abrir el árbol, impide
seleccionar el departamento eliminado en formularios de equipos y teléfonos
de esa ubicación. Una corrección explícita del nombre de otro departamento
puede recuperar ese nombre. El antiguo acceso de borrado global remite al árbol.

## Directorio privado por TIP

En **Administración → Directorio privado por TIP**, las cuentas con permiso
especial pueden consultar, crear, editar y eliminar fichas con TIP, rango/empleo,
nombre, apellidos, correo, móvil y extensión opcionales. Rango es opcional para poder registrar una
ficha aunque aún no se conozca. La TIP se normaliza a mayúsculas; no se modifica
la asignación de los equipos ni se crea una cuenta de acceso al añadir una ficha.

El inventario, los recibos y sus exportaciones mantienen la TIP. Solo las cuentas
autorizadas ven «Consultar ficha privada» en la ficha de equipo y en Activos por
TIP. Los datos personales se consultan en una página separada; no se incluyen
en HTML, JSON ni búsquedas de las pantallas de inventario. La búsqueda privada
se envía por POST para no incorporar nombres a la URL, muestra el listado inicial y los resultados ordenados por TIP, con páginas de
50 fichas y botones Anterior/Siguiente. La búsqueda se conserva al cambiar
de página sin incluir nombres en la URL. Las respuestas privadas usan
`Cache-Control: no-store` y `Referrer-Policy: no-referrer`.

El permiso de superusuario del directorio es independiente del rol `admin`.
Conceder el rol de administrador desde la web no concede este permiso. Un
superusuario puede concederlo o retirarlo en **Usuarios → Editar**, marcando
**Superusuario** y verificando su propia contraseña actual. La cuenta debe tener
el rol Administrador. No se permite retirar el permiso al último superusuario.
Los cambios de permiso quedan en la auditoría privada y tienen efecto inmediato.

Para el primer permiso, o para mantenimiento desde el servidor:

```sh
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA
docker exec inventario_php php /var/www/html/tools/directorio_tip_acceso.php --tip=TIP_AUTORIZADA --revocar
```

El comando crea `directorio_tip`, `directorio_tip_accesos` y
`directorio_tip_auditoria` si faltan. No se conceden permisos automáticamente al
instalar ni al iniciar sesión. La cuenta A58656F fue autorizada expresamente en
esta instalación. En otro servidor hay que ejecutar el comando allí. El acceso
se comprueba contra la base de datos en cada petición; revocarlo es inmediato.
El comando no está disponible por HTTP; la gestión web se realiza desde Usuarios → Editar con las comprobaciones anteriores.

Los administradores ordinarios no pueden consultar la consola SQL ni modificar
o borrar una cuenta con permiso de directorio. La edición y creación de cuentas
requieren autenticación administrativa y CSRF; el borrado se confirma con POST.
Las tablas privadas no están en la lista de tablas del editor general.

La auditoría privada guarda ID de cuenta, acción, TIP consultada cuando procede
y fecha, sin copiar nombres, apellidos, correos ni términos de búsqueda. Las
consultas y escrituras se registran; los cambios y su auditoría se guardan en la
misma transacción. Eliminar una ficha personal no elimina las asignaciones por
TIP ni la cuenta de acceso. La auditoría se conserva.

La restricción protege el acceso a través de la aplicación. Los datos se guardan
en la base de datos sin cifrado adicional y forman parte de sus copias de
seguridad; los operadores con acceso directo a la base de datos o al servidor
pueden acceder a ellos.

Pruebas con fichas ficticias en tablas temporales y comprobación HTTP sin añadir
fichas personales persistentes:

```sh
docker exec inventario_php php /var/www/html/tests/directorio_tip_test.php
docker exec --user www-data inventario_php php /var/www/html/tests/directorio_tip_http_test.php TIP_AUTORIZADA
```

## Contraseña propia y contactos telefónicos

**Mi cuenta / cambiar contraseña**, en el menú lateral, permite a cualquier
cuenta autenticada —incluido el superusuario— cambiar su contraseña aportando
la actual y repitiendo la nueva (8–72 caracteres). No cambia su rol ni sus
permisos. Las contraseñas nuevas usan `password_hash`; el inicio de sesión
continúa admitiendo los hashes SHA3 heredados. La columna `password_hash` se
amplía a VARCHAR(255) conservando todos los hashes existentes.

En la lista de usuarios, las cuentas con permiso se muestran como
**Superusuario**; Administrador sigue siendo su rol base. Editar o restablecer
la contraseña de una cuenta protegida exige permiso de superusuario y, para
cambiar su contraseña, la contraseña actual de quien realiza el cambio.

El directorio privado admite **móvil** y **extensión** opcionales. Estos campos
no se añaden a los formularios ni a las exportaciones del inventario. Se guardan
como texto para conservar prefijos y ceros iniciales.

Departamentos y secciones tienen **Extensión telefónica (opcional)** en sus
formularios de alta y edición, visible en sus catálogos. Esa extensión es común
a la entrada del catálogo. Para secciones homónimas y departamentos de distintas
sedes, **Extensión telefónica** en el árbol permite establecer una extensión
particular del departamento en esa ubicación o de la sección en ese departamento
y ubicación. Esta asignación tiene prioridad sobre la extensión del catálogo;
guardar el campo vacío indica explícitamente que la rama no tiene extensión.

Las asignaciones particulares se guardan en `ramas_extensiones`, se conservan al
renombrar ramas y se retiran al eliminarlas. Si una fusión de ramas tiene
extensiones particulares distintas, se bloquea para revisarlas antes. Al
eliminar una sección con traslado se conserva la extensión del destino. Al
eliminar un departamento se retira su extensión y se trasladan las de sus
secciones, comprobando conflictos.

Pruebas adicionales aisladas:

```sh
docker exec inventario_php php /var/www/html/tests/cuentas_seguridad_test.php
docker exec inventario_php php /var/www/html/tests/telefonia_organizacion_test.php
```

Los departamentos también admiten **Correo electrónico (opcional)** en alta y
edición, visible y enlazado desde su catálogo. Las secciones mantienen su correo
opcional en sus formularios y catálogo. El correo se valida al guardar y puede
dejarse vacío. Al renombrar una rama creando una entrada nueva en el catálogo,
se conservan el correo y la extensión anteriores.

Al abrir **Directorio privado por TIP** se muestra directamente el listado por
TIP ascendente, con rango, nombre, apellidos, correo, móvil y extensión. Se
mantienen los permisos de superusuario y la auditoría de consultas (`LISTAR`).
La paginación permite recorrer todas las fichas y **Ver listado** vuelve a la
vista inicial desde una ficha o búsqueda.
