<?php
require_once 'auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Manual de usuario</h1>
        <div class="text-muted small">Inventario IT · Revisado el 15/12/2026</div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-body">
            <p class="mb-2">
                Esta guía explica el uso diario de la aplicación: alta y gestión de equipos, móviles/SIM, redes, averías,
                verificaciones, reportes, recibos, organización SAP y directorio privado por TIP.
            </p>
            <p class="mb-0 text-muted small">
                Consejo: usa el menú lateral para moverte por módulos y la opción de búsqueda/filtros en cada listado.
            </p>
        </div>
    </div>

    <nav class="card mb-3 shadow-sm" aria-label="Índice del manual">
        <div class="card-body"><h2 class="h6">Ir a una tarea</h2><p><a href="#ayuda-ubicaciones">Física y SAP</a> · <a href="#ayuda-estados">Estados y desvinculación</a> · <a href="#ayuda-consulta">Buscar y QR</a> · <a href="#ayuda-mantenimiento">Actualizar y recuperar</a></p><ol class="row row-cols-1 row-cols-md-2 row-cols-xl-3 mb-0">
            <li class="col mb-1"><a href="#manual-1">Acceso y menú principal</a></li>
            <li class="col mb-1"><a href="#manual-2">Gestión de equipos</a></li>
            <li class="col mb-1"><a href="#manual-3">Redes e IPs</a></li>
            <li class="col mb-1"><a href="#manual-4">Móviles y SIM</a></li>
            <li class="col mb-1"><a href="#manual-5">Material / fungibles</a></li>
            <li class="col mb-1"><a href="#manual-6">Activos por TIP</a></li>
            <li class="col mb-1"><a href="#manual-7">Averías</a></li>
            <li class="col mb-1"><a href="#manual-8">Controles de inventario</a></li>
            <li class="col mb-1"><a href="#manual-9">Recibos y firma</a></li>
            <li class="col mb-1"><a href="#manual-10">Administración y catálogos</a></li>
            <li class="col mb-1"><a href="#manual-11">Buenas prácticas</a></li>
            <li class="col mb-1"><a href="#manual-12">Copias de seguridad y traslado a otro equipo</a></li>
            <li class="col mb-1"><a href="#manual-13">Organizar ubicaciones con SAP / Alfil</a></li>
            <li class="col mb-1"><a href="#manual-14">Secciones propias y eliminación por rama</a></li>
            <li class="col mb-1"><a href="#manual-15">Correo y extensiones de departamentos y secciones</a></li>
            <li class="col mb-1"><a href="#manual-16">Directorio privado por TIP</a></li>
            <li class="col mb-1"><a href="#manual-17">Contraseña y gestión de superusuarios</a></li>
            <li class="col mb-1"><a href="#manual-18">Adjuntos y actualización del servidor</a></li>
            <li class="col mb-1"><a href="#manual-19">Crear el plano de Intranet e Internet</a></li>
            <li class="col mb-1"><a href="#manual-20">Actividad, auditoría de seguridad y archivo</a></li>
        <li class="col mb-1"><a href="#manual-23">Unificar y corregir direcciones MAC</a></li>
            <li class="col mb-1"><a href="#manual-22">Separar ubicación física y SAP</a></li>
            <li class="col mb-1"><a href="#manual-21">Formularios, colores y consulta de activos</a></li>
        </ol></div>
    </nav>

    <section class="card p-3 mb-3" id="ayuda-ubicaciones">
        <h2 class="h5">Organizar ubicación física y SAP, paso a paso</h2>
        <p><strong>Física:</strong> dónde está el activo, con ubicación → departamento → sección. <strong>SAP:</strong> la unidad de la que depende. Son relaciones independientes.</p>
        <p>Ejemplo: GEAS puede tener como ubicación física <strong>UNIDAD PORTUARIA BARCELONA → departamento local → sección local</strong>, y como dependencia SAP <strong>ZONA → OPERACIONES → GEAS</strong>.</p>
        <ol><li>En <a href="organizar_ubicaciones.php">Ubicaciones físicas / SAP</a>, selecciona los activos de la lista.</li><li>Pulsa Continuar y elige su destino físico completo.</li><li>Elige SAP o conserva lo que ya tienen.</li><li>Pulsa Revisar cambios, comprueba los valores anteriores y propuestos, y confirma el lote.</li></ol>
        <dl><dt>Pendiente de revisar</dt><dd>Aún no se ha confirmado ese dato.</dd><dt>Conservar</dt><dd>No cambia ni el valor actual ni su estado de revisión.</dd><dt>Sin asignación</dt><dd>Confirma que has revisado el dato y quieres dejarlo vacío.</dd></dl>
        <h3 class="h6">Recuperar lo que ya existe</h3><p>Abre «Aprovechar ubicaciones existentes», busca las candidatas y elige un destino existente o un nombre al crear. Marca la recuperación de departamentos y secciones si corresponde. Revisa la incorporación antes de confirmarla. Los activos ya revisados no se trasladan mediante esta importación.</p>
        <h3 class="h6">Mover o eliminar departamentos y secciones</h3><p>En el árbol físico puedes crear, renombrar o cambiar el superior de una rama. Una sección se coloca bajo su departamento y este bajo su ubicación. Para las acciones de eliminación de la organización anterior, abre «Revisar organización anterior»: si tiene contenido, elige el traslado que ofrece su pantalla y revisa el alcance. Una sección con el mismo nombre en otro departamento es independiente. No elimines registros directamente desde tablas para reorganizar ramas.</p>
    </section>
    <section class="card p-3 mb-3" id="ayuda-estados">
        <h2 class="h5">Baja, desvinculación y almacén</h2>
        <ul><li><strong>Baja:</strong> cambia el estado de uso; no equivale a borrar el registro o su historial.</li><li><strong>Desvincular monitor:</strong> elimina su relación con el PC y lo envía a Almacén. La ubicación física queda pendiente para indicar el almacén real; SAP se conserva. Todo se guarda conjuntamente.</li><li><strong>Almacén:</strong> indica su estado de disponibilidad. Comprueba también dónde está físicamente.</li><li><strong>Liberar SIM:</strong> cierra la relación vigente y deja la SIM disponible, conservando el historial.</li><li><strong>Reservar IP:</strong> se rechaza si tiene equipo asociado o está marcada como usada. Revisa primero su asignación y utiliza Liberar explícitamente si corresponde.</li></ul>
        <p>Los borrados y cambios requieren permiso de administrador y un formulario válido. Un enlace antiguo de borrado abre una confirmación; visitarlo no borra el registro.</p>
    </section>
    <section class="card p-3 mb-3" id="ayuda-consulta">
        <h2 class="h5">Encontrar activos, consultar fichas e imprimir QR</h2>
        <p><a href="buscar.php">Buscar en inventario</a> localiza por etiqueta, ALFIL, IP, MAC, IMEI, ICCID o TIP asignada. No busca nombres, apellidos o correos del directorio privado.</p>
        <p>Los listados ofrecen Vista esencial y Vista completa. Al volver de una ficha o edición se conservan filtros, página y posición. La ficha resume estado, TIP, ubicación física y SAP. Los formularios agrupan identificación, asignación, red, seguimiento y documentos; despliega los bloques opcionales cuando los necesites.</p>
        <p>Azul identifica la acción principal y rojo las operaciones destructivas. Los estados siempre se identifican también por texto.</p>
        <p>Desde una ficha pulsa Etiqueta QR. Revisa que la dirección sea accesible desde el lector e imprime. El QR solo contiene el enlace; consultar la ficha exige iniciar sesión y tener acceso al servidor. Después del acceso se recupera la ficha solicitada.</p>
        <p>Los administradores tienen <a href="calidad_datos.php">Calidad de datos</a> para revisar pendientes y posibles incoherencias, y <a href="diagnostico.php">Diagnóstico</a> para comprobar requisitos y esquema. Son consultas sin corrección automática.</p>
    </section>
    <section class="card p-3 mb-3" id="ayuda-mantenimiento">
        <h2 class="h5">Actualizar el servidor y recuperar una copia</h2>
        <p>El procedimiento completo y único está en <strong>web/README.md · Administración y mantenimiento</strong> del repositorio. Antes de actualizar, conserva una copia coherente de bases, subidas, almacenamiento de préstamos, código y configuración.</p>
        <ol><li>Despliega todos los archivos modificados y nuevos, conservando configuración y archivos del servidor.</li><li>Ejecuta los comandos de preparación que indica la guía. Reconstruye o recrea servicios si cambian imagen, dependencias o entorno.</li><li>Recarga el navegador y comprueba acceso, permisos, fichas, préstamos, documentos y diagnóstico.</li></ol>
        <p>Para recuperar, restaura código, base y archivos correspondientes a la misma copia, comprueba permisos y verifica el servicio antes de permitir nuevas escrituras. No reimportes el esquema inicial sobre la base en uso. Una recarga del navegador no actualiza la base ni sustituye una copia recuperable.</p>
    </section>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-1" class="h6 mb-0">1. Acceso y menú principal</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Inicia sesión con tu TIP y contraseña.</li>
                <li>En el menú lateral tienes los módulos: Equipos, Redes, Telefonía, Material, Averías, Controles de inventario, Activos por TIP, Bajas definitivas, Administración y Recibos.</li>
                <li>Si accedes al módulo de <strong>Portátiles formación (laptop-loans)</strong> desde Inventario IT con sesión activa, entrarás por SSO con tu TIP sin volver a autenticarte.</li>
                <li>Tu TIP y el nivel de acceso aparecen en el menú lateral. Desde allí puedes abrir «Mi cuenta / cambiar contraseña».</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-2" class="h6 mb-0">2. Gestión de equipos</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li><strong>Alta:</strong> entra en Equipos y pulsa nuevo equipo. Completa tipo, etiqueta, serie, ubicación, departamento, sección, estado y usuario si procede.</li>
                <li><strong>Entrada de equipo nuevo:</strong> el estado inicial es <strong>Almacén</strong> y puedes guardarlo sin usuario ni destino físico/SAP. En el momento de asignarlo a una unidad, completa departamento, sección, ubicación y usuario; cambia el estado a <strong>Activo</strong> y genera el recibo de movimiento. Activo y Prestado requieren usuario asignado.</li>
                <li><strong>Edición:</strong> desde la ficha del equipo puedes cambiar datos, estado, red/IP, monitores y relaciones PTI.</li>
                <li><strong>Traslado interno:</strong> si cambias ubicación, departamento o sección, el sistema pide confirmación antes de guardar y genera dos recibos de movimiento: <strong>baja</strong> en destino anterior y <strong>alta</strong> en destino nuevo.</li>
                <li><strong>PTI:</strong> los equipos PTI permiten asignar SIM y DOCK de forma opcional.</li>
                <li><strong>Ficha:</strong> en detalle verás datos técnicos, relaciones (SIM/DOCK/monitores), IP y acciones rápidas. Si hay SIM asignada en un PTI, su etiqueta enlaza a la ficha de esa SIM.</li>
                <li><strong>Renovación:</strong> el sustituto hereda usuario y organización del original y queda Activo. Si existe una SIM asociada, puedes marcar <strong>Traspasar la SIM al equipo sustituto</strong>; el sustituto debe estar libre de SIM. Si no marcas la opción, se conservan las asignaciones actuales. El recibo refleja si se trasladó la SIM.</li>
                <li><strong>Estado visual:</strong> en listados y fichas, el estado se muestra con colores para identificar rápidamente activo, averiado, baja, almacén, prestado o privado.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-3" class="h6 mb-0">3. Redes e IPs</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li><strong>Direcciones IP y reservas:</strong> consulta la disponibilidad por red. Busca por IP, MAC, equipo o usuario y filtra por red o estado. Los contadores muestran la ocupación total de cada red, aunque filtres las filas.</li>
                <li><strong>Asignar o cambiar IP:</strong> selecciona el equipo y abre su edición para elegir red e IP. Desde una asignación existente puedes pulsar <strong>Cambiar IP</strong>.</li>
                <li><strong>Reservar:</strong> abre una red y elige una dirección libre. La reserva aparta la IP sin vincularla a un equipo.</li>
                <li><strong>Liberar IP / Liberar reserva:</strong> revisa la confirmación antes de eliminar la relación del inventario. La operación no cambia la configuración del dispositivo. Tras reservar o liberar se conservan los filtros y las redes abiertas.</li>
                <li><strong>Localizar una IP:</strong> busca una dirección completa o parcial y abre su red o el equipo relacionado.</li>
                <li><strong>Configurar redes:</strong> crea o edita nombre, dirección y máscara. Las modificaciones, reservas y liberaciones requieren ser administrador; las cuentas de consulta pueden ver la disponibilidad.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-4" class="h6 mb-0">4. Móviles y SIM</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Gestiona teléfonos y tarjetas SIM desde su menú específico.</li>
                <li>En SIM puedes registrar: etiqueta, número, número corto, ICCID, operador, PIN/PUK, estado y observaciones.</li>
                <li>Las pantallas de <strong>Nueva SIM</strong> y <strong>Editar SIM</strong> están organizadas por bloques (identificación/estado, línea/operador, seguridad/notas) para agilizar la carga de datos.</li>
                <li>El listado de SIM incluye filtros por estado y operador, y permite exportar resultados.</li>
                <li>Asigna, cambia o libera SIMs en teléfonos según disponibilidad.</li>
                <li>Si una SIM está vinculada, en su ficha tendrás acceso directo al teléfono o al equipo PTI asociado.</li>
                <li>Los teléfonos nuevos, incluidos los IP, comienzan en <strong>Almacén</strong> sin necesidad de usuario asignado. Desde la ficha del móvil puedes renovar y generar el recibo, aunque no tenga SIM. Si tiene una, el traslado al sustituto es opcional; al desmarcarlo se conservan las asignaciones actuales.</li>
                <li>En el parte de entrega de teléfono, si el terminal procede de una renovación, se muestra también el teléfono retirado y dado de baja.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-5" class="h6 mb-0">5. Material / fungibles</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>El listado resume cuántos materiales están <strong>Disponibles</strong>, <strong>Bajo mínimo</strong> o <strong>Agotados</strong>. Filtra por categoría, ubicación y estado, o busca por referencia, descripción y modelos compatibles. Excel, CSV e impresión usan los filtros actuales.</li>
                <li>Alta y edición comparten identificación, almacén, compatibilidad, compra e imagen. El <strong>Código ALFIL</strong> es opcional: puedes registrarlo cuando lo conozcas y buscarlo desde el listado. Indica los modelos compatibles uno por línea. Las imágenes admitidas son JPG, PNG, GIF y WebP, hasta 5 MB; puedes elegir una existente. Al sustituirla se conserva el archivo anterior.</li>
                <li>El stock inicial genera un movimiento de entrada. Después, usa <strong>Entrada</strong> para sumar, <strong>Salida</strong> para retirar o <strong>Ajustar existencias</strong> para introducir el total real contado. La edición de los datos del material no cambia el stock.</li>
                <li>Indica cantidad y motivo. Se muestra el resultado previsto; una salida superior a las existencias se rechaza. Si las existencias cambian mientras haces un ajuste, se avisa para revisarlo antes de guardar.</li>
                <li>La TIP de quien registra se obtiene de la sesión. Puedes indicar otra TIP como destinataria y asociar un equipo mediante búsqueda por etiqueta, hostname, serie o TIP. <strong>Sacar 1</strong> solicita confirmación y queda desactivado sin existencias.</li>
                <li>La ficha muestra existencias, mínimo, estado e imagen. El historial incluye motivo, notas, equipo, TIP de registro, destinatario y saldo anterior/posterior. Filtra por operación, fechas y motivo/TIP; se pagina de 25 en 25. Los registros antiguos conservan su información original y no se inventan saldos ni actores.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-6" class="h6 mb-0">6. Activos por TIP</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Desde <strong>Activos por TIP</strong> puedes ver en una sola pantalla todo lo asociado a un usuario: equipos, teléfonos y SIMs activas.</li>
                <li>Tienes accesos directos a esta vista desde fichas de equipo, teléfono y SIM mediante el botón <strong>Ver todo por TIP</strong>.</li>
                <li>Incluye un bloque de <strong>TIPs destacados</strong> para acceso rápido; el valor <strong>VARIOS</strong> se excluye del ranking.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-7" class="h6 mb-0">7. Averías</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>En <strong>Averías y seguimiento</strong> se muestran primero las abiertas. El resumen permite consultar abiertas, revisiones vencidas, abiertas sin responsable y cerradas. Filtra por fase, prioridad, gestión interna/externa, responsable y fecha de revisión. La búsqueda acepta GATI, etiqueta, hostname, serie, IP, descripción y asunto externo.</li>
                <li><strong>Abrir avería:</strong> selecciona el equipo por etiqueta, hostname, serie o ID; describe el problema e indica prioridad, responsable y próxima revisión. Al confirmar, el equipo pasa a <strong>Averiado</strong>. Si ya tiene una avería abierta, continúa la existente.</li>
                <li>Desde la ficha del equipo puedes abrir o continuar su avería y consultar todo su histórico. Dar de alta un equipo como Averiado, o marcarlo así al actualizar la ficha desde una verificación, abre una incidencia pendiente de diagnóstico cuando no existe otra.</li>
                <li>La ficha de avería conserva descripción, empresa/unidad reparadora y número externo. Las fases son <strong>Abierta</strong>, <strong>En reparación</strong> y <strong>Pendiente de respuesta/material</strong>. El cierre se realiza por separado.</li>
                <li>Escribe las pruebas realizadas o respuestas recibidas en <strong>Añadir actuación</strong> y pulsa <strong>Guardar seguimiento</strong>. Cada actuación y cambio queda registrado con fecha y TIP. No se sustituyen actuaciones anteriores. Si otra persona ha guardado, recarga y revisa sus cambios antes de repetir.</li>
                <li>La próxima revisión es una fecha de control: aparece vencida desde el día siguiente. No envía notificaciones automáticamente. Los filtros y el equipo se conservan al volver de una ficha.</li>
                <li><strong>Resolver y cerrar:</strong> indica una solución o motivo y selecciona expresamente el estado final del equipo. No se activa automáticamente ni se liberan IP, usuario o ubicación. Si quedan otras averías antiguas abiertas, debe seguir Averiado. La edición, verificación y renovación del equipo no permiten saltarse el cierre.</li>
                <li><strong>Imprimir parte</strong> incluye el número GATI correcto, los datos actuales del equipo, el seguimiento, las actuaciones y la solución de cierre. Usa Imprimir / Guardar PDF. Los administradores modifican; las cuentas de consulta pueden leer las fichas y los partes.</li>
                <li>Las averías antiguas se conservan. Se infiere su gestión interna/externa de los datos disponibles hasta que se guarda una clasificación explícita; no se inventan actuaciones, responsables, soluciones ni fechas anteriores. Las incoherencias con el estado del equipo se señalan para revisión.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-8" class="h6 mb-0">8. Controles de inventario</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>En <strong>Controles de inventario</strong> puedes registrar verificaciones rápidas de inventario.</li>
                <li>Usa filtros por ubicación/departamento/sección/estado y el buscador general (serie, etiqueta, IP, etc.).</li>
                <li>Desde <strong>Administración &gt; Reportes verificaciones</strong> puedes agrupar datos y descargar en CSV, Excel o PDF.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-9" class="h6 mb-0">9. Recibos y firma</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Consulta recibos de movimientos y renovaciones desde el menú <strong>Recibos</strong>.</li>
                <li>En listados de renovaciones y movimientos se muestra el histórico completo con buscador y paginación.</li>
                <li>Los recibos se generan automáticamente en PDF y se guardan en servidor, además de poder imprimirse/descargarse.</li>
                <li>Para cada recibo se conserva versión <strong>sin firma</strong> y, al firmar, se genera versión <strong>firmada</strong>; la versión vigente es la que se abre por defecto desde los listados.</li>
                <li>En renovaciones de teléfono, la columna SIM muestra la etiqueta/número de la SIM trasladada con enlace directo a su ficha.</li>
                <li>Cuando aplica, puedes gestionar firma digital desde los enlaces de firma.</li>
                <li>En renovaciones/movimientos puede mostrarse opción de envío por correo al destino si está configurado.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-10" class="h6 mb-0">10. Administración y catálogos</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Gestiona maestros: usuarios, tipos de equipo, servicios, ubicaciones, departamentos y secciones.</li>
                <li>Mantener estos catálogos actualizados mejora la calidad de datos en toda la aplicación.</li>
                <li>Departamentos y secciones admiten correo electrónico y extensión opcionales en sus formularios y catálogos. El envío de recibos depende también de la configuración de correo del servidor.</li>
            </ul>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header"><h2 id="manual-11" class="h6 mb-0">11. Buenas prácticas</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Aunque la aplicación lo autogestiona, antes de crear un equipo, revisa si ya existe por número de serie o etiqueta.</li>
                <li>Cuando cambies estado a Activo o Prestado, informa siempre usuario y ubicación actual.</li>
                <li>Registra notas útiles (incidencias, cambios importantes, particularidades).</li>
                <li>Usa verificaciones periódicas para mantener inventario y ubicación al día.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-12" class="h6 mb-0">12. Copias de seguridad y traslado a otro equipo</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>Conserva la base <code>inventario_it</code>, el código y la configuración del servidor.</li>
                <li>Copia toda la carpeta <code>web/uploads/</code> del proyecto: contiene imágenes, adjuntos y recibos. Dentro del contenedor corresponde a <code>/var/www/html/uploads/</code>.</li>
                <li>Si utilizas Portátiles formación, conserva también su base <code>laptop_loans</code>, configuración y carpeta de almacenamiento.</li>
                <li>Restaura bases y archivos en el destino, ajusta la conexión y permisos de escritura, y comprueba el acceso y los adjuntos.</li>
                <li>Una copia completa de la base conserva los permisos de superusuario. Subir solo archivos PHP no transfiere los permisos de otro servidor.</li>
                <li>No es necesario exportar las imágenes Docker si puedes reconstruir o descargar el entorno en el destino.</li>
            </ul>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-13" class="h6 mb-0">13. Organizar ubicaciones con SAP / Alfil</h2></div>
        <div class="card-body">
            <p>Entra en <strong>Administración → Ubicaciones → Equivalencias SAP</strong>. El selector «Organizar vista» permite ver el árbol de tu inventario, el árbol según SAP / Alfil o una tabla. Usa la búsqueda, los filtros de estado y los botones para desplegar o plegar ramas.</p>
            <ol>
                <li>Pulsa <strong>Asignar SAP</strong>, <strong>Revisar SAP</strong> o <strong>Editar SAP</strong> en el grupo.</li>
                <li>Elige el departamento desde el árbol SAP o introduce su código. Si necesitas sección, cambia el selector del árbol a «Sección» y elige una descendiente del departamento.</li>
                <li>Revisa <strong>Adoptar los nombres SAP en el inventario</strong>, que está marcado inicialmente: cambia el departamento de toda esa ubicación y la sección de ese grupo si eliges sección SAP. Sin sección SAP conserva el nombre local. Desmárcalo para guardar solo la relación.</li>
                <li>Guarda la equivalencia. Las propuestas «Por validar» no se confirman hasta guardar.</li>
            </ol>
            <p>Con <strong>Corregir nombres</strong> puedes corregir una sección de un departamento y ubicación, un departamento dentro de su ubicación o una ubicación completa. La pantalla indica cuántos grupos abarca el cambio, incluidos los ocultos por los filtros.</p>
            <p class="mb-0">Los nombres iguales se agrupan dentro del ámbito elegido. Las secciones homónimas de otros departamentos permanecen intactas. Si hay equivalencias, códigos de sede o extensiones particulares incompatibles, debes revisarlos antes de agrupar.</p>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-14" class="h6 mb-0">14. Secciones propias y eliminación por rama</h2></div>
        <div class="card-body">
            <p><strong>Añadir sección propia</strong> crea una sección en la ubicación y departamento del grupo sin necesitar código SAP. Por ejemplo, puedes tener «Equipo Conductores» asociado a SAP y añadir «Jefe Conductores» para tu organización interna. La sección aparece aunque no tenga equipos ni teléfonos.</p>
            <ul>
                <li><strong>Eliminar sección:</strong> si está vacía, puede eliminarse sin traslado. Si tiene equipos o teléfonos, exige otra sección del mismo departamento y ubicación como destino.</li>
                <li><strong>Eliminar departamento:</strong> afecta a toda esa rama de la ubicación. Si contiene secciones, equipos o teléfonos, exige otro departamento de la misma ubicación para trasladarlos.</li>
                <li>Si no hay destino disponible, cancela y prepara primero el departamento o la sección receptora. Los filtros no limitan el alcance de la operación.</li>
                <li>Al trasladar se retiran las equivalencias SAP del origen y se mantienen las del destino. Las secciones con igual nombre se agrupan.</li>
                <li>Se conservan los homónimos de otras ramas y el catálogo SAP. Los accesos «Eliminar en árbol» de los catálogos llevan a esta gestión por ámbito.</li>
            </ul>
            <p class="mb-0">Los cambios se aplican al guardar o confirmar en el diálogo. Elegir un destino o abrir el editor todavía no modifica los registros.</p>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-15" class="h6 mb-0">15. Correo y extensiones de departamentos y secciones</h2></div>
        <div class="card-body">
            <p>En el alta o edición de un departamento o sección puedes indicar <strong>correo electrónico</strong> y <strong>extensión telefónica</strong>, ambos opcionales. Se muestran en los catálogos.</p>
            <p>El correo y la extensión del catálogo pertenecen a la entrada compartida. Si dos secciones con el mismo nombre necesitan extensiones diferentes, pulsa <strong>Extensión telefónica</strong> en el árbol y elige el departamento de esa ubicación o la sección de ese departamento y ubicación.</p>
            <p class="mb-0">La extensión particular tiene prioridad sobre la del catálogo. Si guardas el campo vacío, esa rama queda sin extensión. Los contactos particulares se conservan al renombrar; una fusión con extensiones distintas requiere revisarlas antes.</p>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-16" class="h6 mb-0">16. Directorio privado por TIP</h2></div>
        <div class="card-body">
            <p>Solo los <strong>superusuarios</strong> pueden abrir <strong>Administración → Directorio privado por TIP</strong>. Al entrar aparece el listado por TIP ascendente, con páginas de 50 fichas. «Anterior» y «Siguiente» permiten recorrerlo completo.</p>
            <ul>
                <li>Busca por TIP, rango, nombre o apellidos. La búsqueda se conserva al cambiar de página; <strong>Ver listado</strong> vuelve a la vista inicial.</li>
                <li>Con <strong>Nueva ficha</strong> registra TIP, nombre y apellidos. Rango/empleo, correo, móvil y extensión son opcionales.</li>
                <li>En <strong>Consultar / editar</strong> puedes actualizar o eliminar la ficha personal, o consultar sus activos por TIP.</li>
                <li>Desde la ficha de equipo y Activos por TIP, los superusuarios tienen el acceso <strong>Consultar ficha privada</strong>.</li>
                <li>Crear una ficha no crea una cuenta de acceso ni cambia las asignaciones. Eliminarla tampoco borra equipos, teléfonos o asignaciones por TIP.</li>
            </ul>
            <p class="mb-0">El inventario, sus recibos y exportaciones habituales siguen utilizando la TIP. Las consultas y cambios del directorio se auditan. Esta restricción se aplica al acceso desde la aplicación; la base de datos y sus copias contienen los datos personales.</p>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-17" class="h6 mb-0">17. Contraseña y gestión de superusuarios</h2></div>
        <div class="card-body">
            <p>Cualquier usuario, incluido el superusuario, puede entrar en <strong>Mi cuenta / cambiar contraseña</strong>. Introduce la contraseña actual, una nueva de 8–72 caracteres y su confirmación. Cambiarla no modifica tus permisos.</p>
            <p>Las listas de usuarios distinguen <strong>Usuario</strong>, <strong>Administrador</strong> y <strong>Superusuario</strong>. Ser administrador no concede por sí solo acceso al directorio privado ni a la consola SQL.</p>
            <ol>
                <li>Para nombrar a otro superusuario, entra con una cuenta que ya tenga ese permiso y abre <strong>Administración → Usuarios → Editar</strong> en la cuenta elegida.</li>
                <li>Conserva el rol <strong>Administrador</strong> y marca <strong>Superusuario</strong>.</li>
                <li>Introduce tu propia contraseña actual y guarda. El permiso tiene efecto inmediato.</li>
                <li>Para retirarlo, desmarca la opción y confirma del mismo modo. La web impide retirar el permiso al último superusuario.</li>
            </ol>
            <p class="mb-0">La primera autorización de cada servidor la realiza su responsable por consola. Un administrador ordinario no puede modificar ni borrar una cuenta protegida. Los cambios de permisos quedan registrados.</p>
        </div>
    </div>

    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-18" class="h6 mb-0">18. Adjuntos y actualización del servidor</h2></div>
        <div class="card-body">
            <p><strong>Adjuntos:</strong> desde la ficha de un equipo, teléfono o SIM, pulsa <strong>Ver</strong> para abrir el archivo o <strong>Descargar</strong> para guardarlo. Se solicita abrirlo en una pestaña nueva: PDF, TXT e imágenes suelen visualizarse; otros formatos o la configuración del navegador pueden provocar la descarga. No hay que activar esta opción. La sección Ficheros utiliza descarga forzada.</p>
            <p><strong>Actualizar:</strong> tras una copia de seguridad, el responsable del servidor debe subir todos los archivos nuevos y modificados respetando sus carpetas, conservando la configuración y las subidas del servidor. Con el código montado como volumen normalmente no hace falta reiniciar Docker por un cambio PHP; con código dentro de una imagen o cambios de dependencias/configuración, hay que aplicar también el despliegue correspondiente.</p>
            <p>Después, haz una recarga completa (<kbd>Ctrl</kbd>+<kbd>F5</kbd> o <kbd>Cmd</kbd>+<kbd>Shift</kbd>+<kbd>R</kbd>). No necesitas reiniciar el navegador. Para esta actualización, prepara por consola las columnas de materiales y el esquema de auditoría siguiendo el README; la primera activación del directorio privado debe ejecutarse en ese servidor.</p>
            <p class="mb-0">No vuelvas a importar el esquema inicial sobre una base en uso como forma de actualizar. Las instrucciones técnicas y el comando de activación están en el README del proyecto.</p>
        </div>
    </div>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-19" class="h6 mb-0">19. Crear el plano de Intranet e Internet</h2></div>
        <div class="card-body">
            <p>En <strong>Redes → Plano de red</strong> puedes elegir entre <strong>Intranet corporativa · 10.52…</strong> e <strong>Internet · racks y routers propios</strong>. Cada infraestructura guarda su plano por separado. Los administradores pueden editar; el resto de cuentas lo consulta.</p>
            <ol>
                <li>Pulsa <strong>Añadir elemento</strong> y elige su tipo: rack, router, switch, firewall, panel de parcheo, toma, equipo, punto de acceso u otro.</li>
                <li>Indica nombre, ubicación y notas cuando proceda. Usa <strong>Buscar dispositivo</strong> para vincularlo con una ficha del inventario por etiqueta, hostname, IP, serie o tipo. Racks y tomas pueden existir sin ficha. El vínculo permite abrir el inventario desde el detalle.</li>
                <li>Si pertenece a un rack, selecciónalo en el formulario. Arrastra los elementos para colocarlos o edita sus posiciones X e Y. Con un elemento enfocado puedes usar las flechas; <kbd>Mayús</kbd> aumenta el paso. <strong>Ordenar plano</strong> distribuye todos los elementos, incluidos los ocultos por los filtros.</li>
                <li>Pulsa <strong>Añadir conexión</strong> o <strong>Conectar con…</strong> desde un elemento. Elige origen y destino, sus puertos si los conoces, y el medio: cobre, fibra, Wi-Fi u otro. Cada puerto identificado solo admite una conexión.</li>
                <li>Selecciona elementos o conexiones para ver sus datos y editarlos. Usa los filtros de ubicación y rack, la búsqueda, el zoom y <strong>Ajustar vista</strong> para recorrer el plano. El listado inferior permite consultar las conexiones de los elementos visibles.</li>
                <li>Pulsa <strong>Guardar plano</strong>. Antes de guardarlo puedes usar <strong>Deshacer</strong>. Si otra persona ha guardado una versión más reciente, se avisa y se conservan tus cambios en pantalla; revisa la situación antes de recargar.</li>
            </ol>
            <p>Eliminar un elemento retira sus conexiones del plano y deja sus elementos asociados sin rack. Los dispositivos del inventario se conservan. Los cambios se aplican al guardar; salir o cambiar de infraestructura con cambios pendientes provoca un aviso del navegador.</p>
            <p class="mb-0">Las IP ayudan a encontrar equipos, pero no determinan el cableado ni añaden dispositivos automáticamente. <strong>Ver dibujo anterior</strong> permite consultar el SVG de draw.io si se conserva en el servidor; úsalo como referencia para construir el plano nuevo.</p>
        </div>
    </div>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-20" class="h6 mb-0">20. Actividad, auditoría de seguridad y archivo</h2></div>
        <div class="card-body">
            <p><strong>Actividad</strong> muestra a los administradores lo ocurrido en el inventario: altas, ediciones, organización, stock, adjuntos y planos. <strong>Auditoría de seguridad</strong> está reservada a superusuarios y reúne accesos, cuentas, contraseñas, permisos y consultas/cambios del directorio privado, sin mostrar los datos personales de las fichas.</p>
            <ol>
                <li>Selecciona <strong>Registros activos</strong> o <strong>Archivo histórico</strong>. Por defecto, la actividad activa corresponde a los últimos 30 días. Puedes ampliar o reducir el periodo.</li>
                <li>Filtra por TIP de quien actúa, acción, módulo, nivel, tipo de objeto o ID. El buscador permite localizar una solicitud concreta para relacionar sus eventos.</li>
                <li>Abre <strong>Ver valores anteriores y nuevos</strong> para revisar cambios de campos auditables. Los campos personales, credenciales y textos libres protegidos no muestran sus valores.</li>
                <li><strong>Exportar CSV</strong> descarga hasta 10 000 eventos con los filtros y permisos actuales. El contenido sensible reconocido sigue oculto en la exportación.</li>
            </ol>
            <p>En <strong>Conservación y archivado</strong>, un superusuario puede configurar los días activos de actividad y de seguridad/directorio por separado: <strong>0 significa sin archivado</strong>; los demás valores admitidos son de 30 a 3650 días. Guardar la política requiere su contraseña actual y no mueve eventos.</p>
            <p><strong>Archivar lote</strong> requiere confirmación y contraseña, conserva los eventos en Archivo histórico y procesa hasta 1000 por fuente. No se realiza ninguna purga definitiva ni hay una programación automática activada. El archivo sigue dentro de la base y debe incluirse en las copias.</p>
            <p class="mb-0">Si falla la auditoría de un cambio transaccional, se cancela el guardado. Un fallo al registrar una consulta o un acceso informativo deja un respaldo técnico para que lo revise el responsable del servidor. En una actualización hay que preparar el esquema de auditoría con el comando del README antes de usar los guardados nuevos.</p>
        </div>
    </div>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-21" class="h6 mb-0">21. Formularios, colores y consulta de activos</h2></div>
        <div class="card-body">
            <p>Crear, editar y consultar equipos, teléfonos y SIM mantiene el mismo orden por bloques. Usa los enlaces superiores para ir a identificación, asignación, relaciones, estado o notas. Despliega los apartados secundarios cuando los necesites. Los campos específicos de PTI e incidencias aparecen según el tipo y estado elegidos.</p>
            <p><strong>Guardar y Cancelar</strong> permanecen en la parte inferior. El indicador avisa de cambios pendientes y el navegador pide confirmación si intentas salir sin guardarlos. Los errores muestran un resumen con enlaces al campo que debes revisar.</p>
            <p>Los campos tienen fondo neutro. Azul identifica acciones y selección; verde, actividad o asignación; ámbar, avisos y cambios pendientes; rojo, errores y bajas; gris, estados neutros. El texto acompaña al color. En consulta aparece un resumen con los datos principales y accesos a los elementos relacionados.</p>
            <p class="mb-0">Usa <strong>Copiar</strong> junto a identificadores y direcciones para evitar transcribirlos. PIN y PUK aparecen ocultos: pulsa <strong>Mostrar</strong> cuando necesites consultarlos. Se ocultan de nuevo a los 60 segundos o al cambiar de pestaña. Este enmascaramiento es visual y mantiene los permisos de acceso actuales.</p>
        </div>
    </div>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-22" class="h6 mb-0">22. Separar ubicación física y ubicación técnica SAP</h2></div>
        <div class="card-body">
            <p><strong>Encontrar una unidad SAP:</strong> en las fichas y en el organizador, pulsa <strong>Buscar o cambiar la unidad SAP</strong>. Escribe parte del nombre o código, por ejemplo GEAS o Puerto. Puedes filtrar por unidades de Zona o por una Comandancia. Los resultados muestran la unidad y su código primero, y debajo su jerarquía completa. Pulsa el resultado y guarda como siempre. Buscar no aplica cambios hasta que confirmas el formulario o lote.</p>
            <p><strong>La relación se mantiene dentro del árbol:</strong> Ubicación → Departamento → Sección. Por ejemplo: <strong>ZONA → MANDO OPERACIONES → PLANA MAYOR OPERACIONES</strong>. Cada departamento pertenece a su ubicación y cada sección a su departamento; las secciones con igual nombre de departamentos distintos se conservan separadas. SAP se asigna por separado.</p>
            <p>En el menú <strong>Ubicaciones físicas / SAP</strong> verás tres árboles: estructura local revisada, datos anteriores de referencia y catálogo SAP. Un equipo puede estar físicamente en <strong>Unidad Portuaria Barcelona</strong> y pertenecer técnicamente al <strong>GEAS</strong>. Cada dato se revisa y guarda por separado.</p>
            <p><strong>Para reutilizar lo que ya tienes:</strong> abre <strong>Aprovechar ubicaciones que ya existen en el inventario</strong>. Verás los nombres del catálogo y los usados en equipos y teléfonos, con sus variantes y recuentos. Marca los que sean lugares físicos. Puedes cambiar el nombre al crear, elegir un superior o llevar varias candidatas a un mismo destino físico existente. Deja marcada <strong>Recuperar también los departamentos y sus secciones</strong> para traer la jerarquía que ya tienes, incluidas las ramas locales sin activos. La vista previa muestra esas ramas y el destino completo de cada activo.</p>
            <p>Deja marcada <strong>Asignar también los equipos y teléfonos pendientes</strong> si quieres asignar los activos que todavía no tienen revisión física. Los ya revisados y SAP se conservan. Desmárcala para incorporar solo los nombres. Pulsa <strong>Revisar incorporación</strong>, revisa los destinos y despliega la lista de activos incluidos; después pulsa <strong>Confirmar incorporación</strong>. No se guarda nada antes de confirmar. El límite es de 100 candidatas y 500 activos por lote. Para una ubicación con más activos, incorpora primero solo su nombre y después asígnalos en varios lotes desde el listado.</p>
            <ol>
                <li>Con permiso de administrador, pulsa <strong>Crear ubicación física</strong> para añadir una ubicación, departamento o sección. Elige el tipo de rama: los departamentos necesitan una ubicación superior y las secciones un departamento. También puedes usar los botones <strong>+ Departamento</strong> y <strong>+ Sección</strong> del árbol. Elige su superior si corresponde. <strong>Editar</strong> permite renombrarla o cambiarla de rama sin perder sus activos.</li>
                <li>Abre una rama de <strong>Organización del inventario</strong> para encontrar los activos existentes. Puedes buscar por etiqueta o nombres y filtrar por tipo y datos pendientes. Los árboles físico y SAP muestran activos ya asignados a esas ramas; un activo pendiente se busca por su organización de referencia.</li>
                <li>Marca los activos que quieras revisar. El selector superior marca solo la página visible. La selección se conserva entre páginas y filtros; el contador indica el total. El máximo por lote es 500. Usa <strong>Vaciar selección</strong> antes de preparar otro grupo.</li>
                <li>Elige la ubicación física, la unidad SAP o ambas. <strong>Conservar valor actual</strong> no cambia ese dato. <strong>Sin asignación</strong> lo deja vacío, pero revisado.</li>
                <li>Pulsa <strong>Revisar cambios</strong>, comprueba el antes y después y confirma con <strong>Guardar lote</strong>. La vista previa caduca a los 10 minutos. Si otra persona ha modificado algún activo, se cancela todo el lote para revisarlo de nuevo.</li>
            </ol>
            <p>Los valores antiguos de ubicación, departamento y sección se conservan como <strong>organización local de referencia</strong>; no se adoptan automáticamente como ubicación física ni como asignación SAP revisada. Para renombrar o reorganizar las ramas revisadas, usa <strong>Editar</strong> en el árbol. Si trasladas un departamento a otra ubicación, sus secciones y activos siguen dentro de él; SAP se conserva. El enlace a los datos anteriores permite revisar las referencias originales.</p>
            <p>Las altas, ediciones y fichas de equipo, teléfono y SIM incluyen los dos datos. Las SIM tienen su propia asignación: si también deben trasladarse, selecciónalas expresamente. Un equipo sustituto comienza pendiente salvo que lo asignes. Los usuarios ordinarios consultan; los administradores guardan cambios.</p>
            <p class="mb-0">Al actualizar el servidor, hay que ejecutar el comando de preparación de ubicaciones del README. Se crean tablas auxiliares sin reasignar ni cambiar los activos existentes.</p>
        </div>
    </div>
    <div class="card mb-3 shadow-sm">
        <div class="card-header"><h2 id="manual-23" class="h6 mb-0">23. Unificar y corregir direcciones MAC</h2></div>
        <div class="card-body">
            <p>Al crear o editar un equipo, puedes introducir la MAC como <code>aabbccddeeff</code>, <code>aa-bb-cc-dd-ee-ff</code>, <code>aa:bb:cc:dd:ee:ff</code> o <code>aabb.ccdd.eeff</code>. Todas se guardan como <strong>AA:BB:CC:DD:EE:FF</strong>. También se eliminan los espacios al copiar. No necesitas escribir las mayúsculas ni los dos puntos.</p>
            <p>Si la MAC está incompleta o contiene letras fuera de A–F, se avisa junto al campo y no se guarda el formulario hasta corregirla. Puedes dejarla vacía si no la conoces. No introduzcas números supuestos para rellenar el campo.</p>
            <p>Para corregir una MAC ya registrada, edita su equipo o abre <strong>Administración → Editor de datos → Direcciones IP</strong>, filtra por ID y modifica la celda MAC. Revisa la propuesta antes de confirmar. La dirección IP y las asignaciones se mantienen.</p>
            <p class="mb-0">El responsable del servidor dispone del comando del README para analizar y normalizar los datos anteriores e instalar las reglas de la base. Las MAC que no sean interpretables se dejan intactas para revisión, y no se borran registros ni direcciones repetidas. La columna actual tiene 17 caracteres; el formulario convierte el valor antes de guardarlo.</p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
