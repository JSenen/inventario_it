# Manual de uso

El manual completo y la ayuda por tarea se encuentran en **Manual** dentro de la aplicación (`manual_usuario.php`).

## Ubicación física y SAP

La ubicación física responde a «¿dónde está?», con ubicación → departamento → sección. SAP responde a «¿de qué unidad depende?». Se guardan de forma independiente.

Ejemplo: un equipo de GEAS puede encontrarse en **UNIDAD PORTUARIA BARCELONA → departamento local → sección local**, y pertenecer en SAP a **ZONA → OPERACIONES → GEAS**.

Para aprovechar lo existente, abre **Ubicaciones físicas / SAP → Aprovechar ubicaciones existentes**, busca el nombre, elige destino o nombre nuevo y recupera departamentos/secciones si corresponde. Revisa la propuesta y confirma. Los valores anteriores se conservan como referencia.

Para asignar: selecciona los activos → elige destino físico → elige SAP → revisa → confirma. Puedes cambiar solo una de las dos relaciones.

| Opción | Significado |
| --- | --- |
| Pendiente | Todavía no se ha revisado ese dato. |
| Conservar | Mantiene el valor y su estado de revisión. |
| Sin asignación | Confirma la revisión y deja ese dato vacío. |

## Mover, renombrar o eliminar ramas

En el organizador físico, crea o edita una rama del tipo correspondiente. Una sección pertenece a su departamento; un departamento, a su ubicación. Antes de guardar un cambio de superior, revisa la rama completa que se trasladará. Las secciones homónimas de otros departamentos son independientes.

La organización anterior dispone de sus propias acciones en **Revisar organización anterior**. Para eliminar una rama con contenido, utiliza el traslado que ofrece su pantalla; no borres tablas ni catálogos directamente. La vista previa muestra el alcance. El árbol físico permite crear, renombrar y cambiar de superior; las acciones de eliminación de la organización anterior permanecen en su pantalla específica.

## Estados y relaciones

- **Alta de equipos y teléfonos:** el estado inicial es Almacén, también si no se envía ninguna elección. En Almacén se puede guardar sin usuario asignado ni destino físico/SAP. En equipos, Activo y Prestado requieren usuario.
- **Renovación y SIM:** si el original tiene una SIM, marca **Traspasar la SIM al sustituto** para moverla. El sustituto debe estar libre de SIM. Si no marcas la opción, se conservan las asignaciones actuales. También puedes renovar un teléfono sin SIM. El recibo refleja si hubo traslado y se conserva el historial de asignaciones.
- **Baja:** cambia el estado de uso; no equivale a borrar el historial ni eliminar el registro.
- **Desvincular monitor:** rompe su relación con el PC y lo envía a Almacén. Su ubicación física queda pendiente; SAP se conserva.
- **Almacén:** indica disponibilidad en almacén; revisa además la sede física real.
- **Liberar SIM:** cierra la relación vigente y deja la SIM disponible. No borra su historial.
- **Reservar IP:** solo para una dirección sin equipo asociado. Si está ocupada, revisa y libera expresamente la asignación antes de reservar.

## Encontrar y consultar activos

El buscador global acepta etiqueta, ALFIL, IP, MAC, IMEI, ICCID o TIP. No muestra datos personales del directorio privado. Los listados tienen vista esencial y completa y recuerdan contexto al volver de una ficha.

La ficha resume estado, TIP, ubicación física y SAP. Los formularios se dividen en bloques. Los colores acompañan a los nombres de estados; rojo identifica operaciones destructivas.

## QR y comprobaciones

En la ficha pulsa **Etiqueta QR** y comprueba la dirección antes de imprimir. El lector debe acceder al servidor e iniciar sesión; después del acceso se abre la ficha solicitada. No se incluyen nombres, TIP ni credenciales en el código.

Los administradores pueden consultar **Administración → Calidad de datos** y **Administración → Diagnóstico de instalación**. Son herramientas de revisión: no corrigen registros automáticamente.

## Actualización o recuperación

Utiliza únicamente el procedimiento de [Administración y mantenimiento](../web/README.md). Una recarga del navegador no prepara la base ni sustituye una copia de seguridad.

## Redes y direcciones IP

En **Redes → Direcciones IP y reservas**, filtra por red o estado y busca por IP, MAC, equipo o usuario. Los contadores de cada red mantienen su ocupación total aunque filtres las filas.

Para asignar una IP, selecciona el equipo y abre su edición. **Cambiar IP** lleva directamente a la edición del equipo vinculado. **Reservar** aparta una dirección libre sin asociarla a un equipo. **Liberar IP / Liberar reserva** pide confirmación y elimina la relación del inventario; la configuración del dispositivo se revisa aparte. Las acciones de modificación requieren administrador.

Los filtros y las redes abiertas se conservan tras reservar o liberar. **Localizar una IP** permite buscar por dirección completa o parcial y acceder a su red o equipo.

## Averías y seguimiento

El panel abre las averías pendientes y permite filtrar por equipo, estado/fase, prioridad, gestión, responsable y revisión. Busca por GATI, etiqueta, hostname, serie, IP o texto de la avería. Los contadores se calculan con los filtros de búsqueda y seguimiento, sin el filtro de estado. Los resultados se paginan de 50 en 50.

Para abrir una avería, selecciona el equipo y confirma sus datos: pasará a Averiado. Si ya existe una abierta, continúa la misma. La ficha reúne descripción, gestión interna/externa, asunto externo, responsable, prioridad, próxima revisión e historial. Las fases Abierta, En reparación y Pendiente de respuesta/material permanecen abiertas hasta el cierre explícito. Cada actuación registra su fecha y TIP; los cambios conservan los valores anteriores. Una edición concurrente obliga a recargar antes de guardar.

**Resolver y cerrar** exige solución/motivo y estado final del equipo. Puedes conservar su estado o elegir Activo, Averiado, Almacén o Baja. No se cambian automáticamente usuario, IP ni ubicación. Si existen otras averías abiertas antiguas, el equipo debe continuar Averiado. No se permite saltarse el cierre cambiando su estado desde edición, verificación o renovación. Al dar de alta un equipo Averiado o actualizarlo así desde una verificación se abre una incidencia pendiente de diagnóstico cuando no tiene otra.

La próxima revisión es una fecha de control; se considera vencida al pasar ese día y no envía notificaciones. Los filtros se conservan al volver de la ficha. Las cuentas de consulta pueden leer fichas e imprimir partes; solo los administradores guardan cambios. El parte usa el ID de avería e incluye actuaciones y solución. Las averías antiguas permanecen con sus datos; no se inventa un historial anterior.


## Telefonía IP

En **Telefonía → Teléfonos IP** se inventarían terminales de cualquier marca y modelo registrados en el catálogo. Las entradas iniciales son **Cisco 7821 y 8861**. Cada ficha incluye modelo, extensión, dirección IP, ubicación física, MAC, número de serie, estado y observaciones.

Los administradores pueden dar de alta y editar los terminales. El modelo es obligatorio; los demás datos pueden completarse después. La extensión conserva los ceros iniciales. La MAC admite formatos con separadores o continuos y se guarda normalizada. Las MAC y los números de serie informados identifican un único terminal; las extensiones pueden compartirse.

Selecciona la rama completa del catálogo físico actual: **ubicación → departamento → sección**. El filtro por una rama incluye sus descendientes. Las ubicaciones se administran desde el organizador existente; la asignación del teléfono IP se cambia desde su ficha.

El listado permite buscar por extensión, IP, modelo, MAC, serie, observaciones o ruta física; también filtrar por modelo, estado y ubicación. **Exportar CSV** descarga todos los registros que cumplen los filtros. La IP se registra manualmente como dato de inventario.

**Baja** permanece en el listado general. **Baja definitiva** pasa al histórico y deja de contar en las tarjetas y el top de ubicaciones. Desde **Ver bajas definitivas** se puede consultar, filtrar, exportar o editar el terminal para corregir su estado.

### Marcas, modelos e imágenes de telefonía IP

Desde **Teléfonos IP → Marcas y modelos**, un administrador puede crear y editar marcas y sus modelos. Añade primero la marca y después el modelo; aparecerá en el selector de los teléfonos sin cambiar el código. Los nombres repetidos se rechazan dentro de una misma marca. Modelos con el mismo nombre de distintas marcas permanecen separados.

Cada modelo admite una imagen de referencia JPEG, PNG o WebP de hasta 5 MB, 4096 píxeles por lado y 6 megapíxeles. La imagen se comparte en las fichas y en el listado de sus terminales. Desde la edición del modelo se puede sustituir o quitar. Los modelos iniciales quedan preparados para que subas su imagen.

Desmarca **Disponible para asignar a nuevos teléfonos** para retirar un modelo del selector de altas. Los terminales existentes conservan el vínculo y pueden seguir editándose, también en el histórico. Corregir el nombre o la imagen del modelo actualiza su presentación en las fichas; añadir otro modelo conserva las asignaciones anteriores.
