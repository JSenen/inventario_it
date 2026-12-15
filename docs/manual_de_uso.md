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
