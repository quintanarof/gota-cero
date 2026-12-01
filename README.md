# Gota Cero – Monitoreo y Reducción del Consumo de Agua Escolar (CBTIS 166)

Aplicación web en PHP 8 + MySQL/MariaDB (PDO), adaptable a celular.

## Instalación local (XAMPP)
1. Copia la carpeta `simcra` en `C:\xampp\htdocs\`.
2. En el XAMPP Control Panel inicia **Apache** y **MySQL**.
3. En phpMyAdmin (http://localhost/phpmyadmin) crea la base `simcra` (utf8mb4_unicode_ci)
   e importa `database/simcra.sql` y luego (opcional) `database/datos_ejemplo.sql`.
4. Copia `.env.example` como `.env` (ya viene configurado para XAMPP).
5. Abre http://localhost/simcra

Cuenta inicial: `master@simcra.mx` (la contraseña inicial la tiene el responsable del proyecto; cámbiala en "Mi cuenta").

## Publicación
- Servidor: Render (Docker, ver `Dockerfile` y `render.yaml`)
- Base de datos: TiDB Cloud (compatible con MySQL, conexión SSL)
- Documentación: carpeta `docs/`

## Roles
| Rol | Puede |
|---|---|
| Master | Todo + registrar administradores, cambiar roles, activar/desactivar cuentas |
| Administrador | Registrar consumo por toma, niveles de cisternas, fugas y mantenimiento; editar cisternas y tomas |
| Usuario (registro público) | Ver dashboard y reportes, ver fugas y **reportar** fugas |

## Estructura
- `config/db.php` conexión PDO (lee variables de entorno / `.env`)
- `includes/` sesión, roles, CSRF, encabezado y pie
- `database/` script de la base de datos y datos de ejemplo
- Una página PHP por módulo (`consumo.php`, `lecturas.php`, `fugas.php`, ...)
