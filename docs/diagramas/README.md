# Diagramas de la base de datos

Abre [index.html](index.html) en un navegador. Funciona sin internet y no requiere
instalar nada en el servidor. Copia la carpeta completa para conservar los enlaces.

- [Mapa general](bbdd-general.svg): 58 tablas agrupadas por módulos.
- [Equipos, redes y mantenimiento](bbdd-equipos.svg).
- [Telefonía móvil, SIM y telefonía IP](bbdd-telefonia.svg).
- [Ubicación física, organización y SAP](bbdd-organizacion.svg).
- [Materiales, adjuntos y bajas](bbdd-materiales.svg).
- [Usuarios, directorio y auditoría](bbdd-seguridad.svg).
- [Préstamos de formación](bbdd-prestamos.svg), base independiente `laptop_loans`.

Cada diagrama también está disponible como PNG. SVG conserva la nitidez al ampliar.
Los diagramas de módulos incluyen campos y tipos extraídos y las tablas de otros
módulos a las que apuntan sus relaciones.

## Interpretación y límites

La flecha va desde la tabla dependiente hacia la tabla referenciada. Una línea
continua identifica una clave foránea declarada en los archivos DDL; una discontinua
identifica una relación lógica comprobada en el código. `PK` identifica una clave
primaria detectada. No se expresa cardinalidad ni obligatoriedad de las relaciones.

Esta es una reconstrucción documental del repositorio `11a1f3e`, de 21/12/2026.
No se ha conectado con la base del servidor. Una FK declarada en el repositorio
podría no estar instalada allí. Los campos se obtienen mediante análisis estático
de CREATE/ALTER y algunas adiciones dinámicas transcritas: no es un diccionario
exhaustivo del esquema efectivo. No incluye registros, credenciales ni datos de uso.

No todas las relaciones están declaradas como FK: las ubicaciones de activos y
los adjuntos, por ejemplo, utilizan un tipo y un identificador de activo. Las
asignaciones por nombres/TIP, las referencias contenidas en JSON y los catálogos
consumidos por nombre no se representan de forma exhaustiva. Una tabla sin flechas
puede seguir participando en operaciones de la aplicación.

Para documentar exactamente el servidor se necesita una exportación **solo de la
estructura**, sin registros, de las bases instaladas. No es necesario dar salida a
internet al servidor para obtenerla.

## Regenerar

En un equipo con Python 3 y Graphviz ya instalados:

```sh
python3 docs/diagramas/generar_diagramas.py
```

El generador no ejecuta SQL, no utiliza la red y no lee archivos de configuración.
Escribe SVG, PNG, fuentes Graphviz DOT, un catálogo JSON y el visor local en esta
carpeta. Sus transcripciones manuales y la identificación de versión deben
revisarse al cambiar el esquema.
