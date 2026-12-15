# Puesta en marcha

## Entorno

El Compose del repositorio utiliza MariaDB, Apache/PHP y phpMyAdmin. La aplicación principal se monta desde `web/`; préstamos desde `laptop-loans/`.

1. Prepara la configuración y las credenciales de `docker-compose.yml`, `web/config.php` y préstamos para tu entorno. No sustituyas configuraciones de producción por las locales.
2. Para una instalación con datos, restaura una copia coherente de base y archivos según la [guía de mantenimiento](../web/README.md).
3. Arranca los servicios:

```sh
docker compose up -d --build
```

La aplicación se publica normalmente en `http://localhost:8080`. phpMyAdmin usa 8081; limita su acceso a la administración de tu servidor.

**Base vacía:** los SQL de `db/` se ejecutan solamente al inicializar un volumen vacío. El esquema histórico contiene importaciones dependientes de tablas antiguas; no es una migración universal ni debe aplicarse sobre una base existente. Valida la instalación vacía en un entorno de prueba antes de usarla. No se crea una cuenta administradora activa por defecto.

## Primer acceso

Prepara la base y una cuenta propia de administrador mediante el procedimiento de administración de tu instalación. No publiques contraseñas iniciales compartidas. El primer permiso de superusuario se concede con la herramienta CLI de la [guía de mantenimiento](../web/README.md); los siguientes pueden gestionarse desde Usuarios.

Después del primer acceso, revisa **Diagnóstico**, **Calidad de datos** y **Mi cuenta**. Prepara las funciones recientes y recupera las ubicaciones existentes con vista previa antes de organizar activos.

## URL de los QR

Configura `INVENTARIO_PUBLIC_URL` con la URL base que usen los lectores, especialmente si hay proxy HTTPS. `localhost` solo funciona desde el mismo dispositivo. Leer una etiqueta no concede acceso: la ficha exige iniciar sesión.

## Documentación siguiente

- [Manual de uso](manual_de_uso.md).
- [Actualización, copias y recuperación](../web/README.md).
- [Configuración del módulo de préstamos](../laptop-loans/README.md).
