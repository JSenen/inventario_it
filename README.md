# Inventario IT

Aplicación interna PHP/MariaDB para equipos, telefonía/SIM, redes, materiales, préstamos de formación, recibos y trazabilidad.

Documentación revisada el **15 de diciembre de 2026**.

## Documentación

- [Puesta en marcha](docs/puesta_en_marcha.md): entorno, configuración y primer acceso.
- [Manual de uso](docs/manual_de_uso.md): tareas habituales y ejemplos; también disponible en el menú **Manual** de la aplicación.
- [Administración y mantenimiento](web/README.md): **guía única para actualizar, hacer copias y recuperar el servicio**.
- [Referencia técnica de módulos](docs/referencia_tecnica.md): tablas, relaciones y herramientas existentes.
- [Préstamos de formación](laptop-loans/README.md): configuración particular del módulo.

## Funciones

- Telefonía IP con catálogo editable de marcas y modelos e imagen de referencia (incluye Cisco 7821 y 8861): extensión, IP, ubicación física actual, MAC, número de serie e histórico de bajas definitivas.
- Equipos, teléfonos y SIM: identificación, asignación por TIP, relaciones, documentos, averías y movimientos.
- Ubicación física con estructura **ubicación → departamento → sección**, independiente de la jerarquía técnica SAP.
- Organizador por pasos: seleccionar activos, destino físico, destino SAP y revisión antes de guardar. Importación de organización anterior con vista previa.
- Redes/IP y dos planos independientes para intranet corporativa e internet.
- Materiales y fungibles: existencias, mínimos, entradas, salidas, ajustes y ALFIL opcional.
- Recibos, firma, renovaciones y préstamos de formación.
- Buscador global por etiqueta, ALFIL, IP/MAC, IMEI, ICCID y TIP asignada. No busca nombres ni correos privados.
- Calidad de datos y diagnóstico de instalación para administradores, con comprobaciones de solo lectura.
- Etiquetas QR locales que enlazan a fichas protegidas por inicio de sesión.

## Acceso y protección de cambios

Los usuarios consultan inventario; los administradores lo gestionan. El directorio privado y las operaciones reservadas a superusuario mantienen sus controles adicionales. Cualquier cuenta puede cambiar su propia contraseña desde **Mi cuenta**.

Las operaciones de modificación requieren POST, permiso y token CSRF. Abrir un enlace antiguo de borrado muestra una confirmación y no ejecuta la operación. Los permisos para modificar se comprueban en la base, también después de retirar el rol de administrador.

Reservar una IP ocupada se rechaza: hay que liberarla explícitamente. Desvincular un monitor lo envía a **Almacén** en una transacción, deja su ubicación física pendiente de revisar y conserva SAP. El acceso directo de préstamos admite hashes modernos y SHA3 heredados.

## Uso de las fichas y listados

Las fichas resumen estado, TIP, ubicación física y SAP. Los formularios agrupan identificación, asignación, red, seguimiento y documentación; los campos secundarios se pueden desplegar. Los listados ofrecen **Vista esencial** y **Vista completa** y recuerdan filtros, página y posición al volver de una ficha o edición.

El color acompaña al texto: azul para la acción principal, rojo para acciones destructivas y estados identificados por su nombre.

## Despliegue

Consulta [Puesta en marcha](docs/puesta_en_marcha.md) para una instalación nueva y [Administración y mantenimiento](web/README.md) para un servidor existente. Copiar código no sustituye los pasos de preparación, las copias ni la comprobación de permisos.

La variable opcional `INVENTARIO_PUBLIC_URL` define la URL base que se imprime en los QR, por ejemplo `https://inventario.ejemplo/inventario`. Debe ser accesible desde el lector; no debe contener credenciales, parámetros ni fragmentos. Sin ella se utiliza el origen de la petición.

No sobrescribas la configuración del servidor, `web/uploads/` ni el almacenamiento de préstamos al actualizar.
