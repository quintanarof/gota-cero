<?php
/**
 * Conexión a la base de datos (PDO + MySQL/MariaDB).
 *
 * Los datos de conexión se leen de variables de entorno. En local vienen del
 * archivo .env (ver .env.example); en la nube (Render) se configuran en el
 * panel del servicio, así el mismo código funciona en ambos lados.
 */

date_default_timezone_set('America/Mexico_City');

/** Carga el archivo .env (si existe) sin pisar variables que ya existan. */
function cargar_env(string $ruta): void
{
    if (!is_file($ruta)) {
        return;
    }
    foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) {
            continue;
        }
        [$clave, $valor] = explode('=', $linea, 2);
        $clave = trim($clave);
        if (getenv($clave) === false) {
            $_ENV[$clave] = trim(trim($valor), "\"'");
        }
    }
}

/** Lee una variable de entorno con valor por defecto. */
function env(string $clave, $defecto = null)
{
    $valor = getenv($clave);
    if ($valor === false || $valor === '') {
        $valor = $_ENV[$clave] ?? $defecto;
    }
    return $valor;
}

cargar_env(dirname(__DIR__) . '/.env');

/** Devuelve la conexión PDO (una sola por petición). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        env('DB_HOST', '127.0.0.1'),
        env('DB_PORT', '3306'),
        env('DB_NAME', 'simcra')
    );

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // PROTECCIÓN CONTRA INYECCIÓN SQL:
        // 1) Todas las consultas con datos del usuario usan prepare() + execute([...]) con "?".
        //    PDO escapa cada valor según el juego de caracteres (charset=utf8mb4 en el DSN),
        //    así que un texto como  ' OR '1'='1  se guarda/compara como texto, nunca como SQL.
        //    Se usa la preparación emulada para hacer un solo viaje al servidor en la nube.
        PDO::ATTR_EMULATE_PREPARES   => true,
        // 2) Prohíbe ejecutar varias sentencias en una sola llamada (bloquea "; DROP TABLE ...").
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ];

    // Las bases de datos en la nube (TiDB Cloud, Aiven...) exigen conexión cifrada.
    $nube = strtolower((string) env('DB_SSL', 'false')) === 'true';
    if ($nube) {
        // Reutilizar la conexión entre peticiones evita repetir el saludo TLS (más de 1 s).
        $opciones[PDO::ATTR_PERSISTENT] = true;
        $ca = env('DB_SSL_CA', '');
        if ($ca === '') {
            foreach (['/etc/ssl/certs/ca-certificates.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt'] as $posible) {
                if (is_file($posible)) {
                    $ca = $posible;
                    break;
                }
            }
        }
        if ($ca !== '') {
            $opciones[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        }
        $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    try {
        $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), $opciones);
        try {
            // Comprueba que la conexión (posiblemente reutilizada) siga viva y con la zona horaria de México
            $zona = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
        } catch (PDOException $caida) {
            // La conexión persistente expiró: se abre una nueva
            $opciones[PDO::ATTR_PERSISTENT] = false;
            $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), $opciones);
            $zona = '';
        }
        if ($zona !== '-06:00') {
            $pdo->exec("SET time_zone = '-06:00'");
        }
    } catch (PDOException $ex) {
        http_response_code(500);
        error_log('Error de conexión: ' . $ex->getMessage());
        exit('No se pudo conectar a la base de datos. Revisa la configuración (.env).');
    }
    return $pdo;
}
