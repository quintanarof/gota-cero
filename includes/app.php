<?php
/**
 * Archivo base: se incluye al inicio de cada página.
 * Contiene la conexión, la sesión, el control de roles y funciones de apoyo.
 */

require_once __DIR__ . '/../config/db.php';

// ---------- Sesión segura ----------
$esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'secure'   => $esHttps,
    'samesite' => 'Lax',
]);
session_name('GOTACERO');
session_start();

// ---------- Roles ----------
const ROLES = [
    'master'  => 'Master',
    'admin'   => 'Administrador',
    'usuario' => 'Usuario',
];

/** Usuario que inició sesión (o null). */
function usuario(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function es_master(): bool
{
    return (usuario()['rol'] ?? '') === 'master';
}

/** master y admin pueden capturar y modificar datos. */
function es_admin(): bool
{
    return in_array(usuario()['rol'] ?? '', ['master', 'admin'], true);
}

/** Obliga a haber iniciado sesión. */
function requiere_login(): void
{
    if (!usuario()) {
        header('Location: login.php');
        exit;
    }
    // Si el master desactivó la cuenta mientras estaba conectada, se cierra la sesión.
    $st = db()->prepare('SELECT estado, rol FROM usuarios WHERE id_usuario = ?');
    $st->execute([usuario()['id']]);
    $fila = $st->fetch();
    if (!$fila || $fila['estado'] !== 'activo') {
        session_destroy();
        header('Location: login.php?inactivo=1');
        exit;
    }
    $_SESSION['usuario']['rol'] = $fila['rol'];
}

/** Obliga a tener alguno de los roles indicados. */
function requiere_rol(string ...$roles): void
{
    requiere_login();
    if (!in_array(usuario()['rol'], $roles, true)) {
        http_response_code(403);
        $titulo = 'Acceso denegado';
        require __DIR__ . '/header.php';
        echo '<div class="card"><h2>Acceso denegado</h2><p>Tu rol no tiene permiso para entrar a esta sección.</p>'
            . '<a class="btn" href="index.php">Volver al inicio</a></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}

// ---------- Protección CSRF para formularios ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function verificar_csrf(): void
{
    if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Solicitud no válida (token CSRF). Recarga la página e inténtalo de nuevo.');
    }
}

// ---------- Utilidades ----------
/** Escapa texto para imprimirlo en HTML (evita XSS). */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = [$tipo, $mensaje];
}

function redirigir(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Valor de la tabla configuracion. */
function config(string $clave, $defecto = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = db()->query('SELECT clave, valor FROM configuracion')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$clave] ?? $defecto;
}

function litros($n): string
{
    return number_format((float) $n, 0, '.', ',') . ' L';
}

function dinero($n): string
{
    return '$' . number_format((float) $n, 2, '.', ',');
}

function fecha_mx(?string $f, bool $hora = false): string
{
    if (!$f) {
        return '—';
    }
    return date($hora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($f));
}

/** 'AAAA-MM' -> 'noviembre 2026' */
function strftime_es(string $periodo): string
{
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
              'septiembre', 'octubre', 'noviembre', 'diciembre'];
    [$a, $m] = explode('-', $periodo);
    return $meses[(int) $m - 1] . ' ' . $a;
}

/** Lee un campo POST como texto recortado. */
function post(string $campo): string
{
    return trim((string) ($_POST[$campo] ?? ''));
}

/** Ícono de gota roja (SVG) usado como logotipo de Gota Cero. */
function gota_svg(): string
{
    return '<svg class="gota-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2s-7 8-7 12.5a7 7 0 0 0 14 0C19 10 12 2 12 2z"/></svg>';
}

/** Lista de tomas de agua activas para los <select>. */
function tomas_activas(): array
{
    return db()->query("SELECT id_toma, nombre FROM tomas WHERE estado = 'activa' ORDER BY nombre")->fetchAll();
}

/** Lista de cisternas activas para los <select>. */
function cisternas_activas(): array
{
    return db()->query("SELECT id_cisterna, nombre FROM cisternas WHERE estado = 'activa' ORDER BY nombre")->fetchAll();
}
