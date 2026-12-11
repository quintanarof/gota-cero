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
ini_set('session.use_strict_mode', '1');      // no acepta identificadores de sesión inventados
ini_set('session.use_only_cookies', '1');
session_name('GOTACERO');
session_start();

// ---------- Encabezados de seguridad (contra clickjacking, XSS y robo de información) ----------
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: geolocation=(), microphone=()');
header("Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
    . "font-src 'self' https://fonts.gstatic.com; "
    . "img-src 'self' data: blob:; connect-src 'self'; "
    . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
if ($esHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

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
    // En cada página se vuelve a revisar la cuenta en la base de datos:
    //  - si el master la desactivó, se cierra la sesión;
    //  - si la contraseña cambió (en otro dispositivo), esta sesión ya no vale;
    //  - el rol siempre se toma de la BD, nunca de lo que diga el navegador.
    $st = db()->prepare('SELECT estado, rol, contrasena, debe_cambiar FROM usuarios WHERE id_usuario = ?');
    $st->execute([usuario()['id']]);
    $fila = $st->fetch();
    if (!$fila || $fila['estado'] !== 'activo') {
        cerrar_sesion();
        header('Location: login.php?inactivo=1');
        exit;
    }
    if (!hash_equals(huella_contrasena($fila['contrasena']), (string) (usuario()['huella'] ?? ''))) {
        cerrar_sesion();
        header('Location: login.php?expirada=1');
        exit;
    }
    $_SESSION['usuario']['rol'] = $fila['rol'];

    // Contraseña inicial o temporal: hay que cambiarla antes de usar el sistema
    if ((int) $fila['debe_cambiar'] === 1 && !in_array(basename($_SERVER['SCRIPT_NAME']), ['perfil.php', 'logout.php'], true)) {
        flash('aviso', 'Por seguridad, primero cambia tu contraseña inicial o temporal.');
        header('Location: perfil.php');
        exit;
    }
}

/** Huella corta de la contraseña guardada: si la contraseña cambia, las sesiones viejas dejan de servir. */
function huella_contrasena(string $hash): string
{
    return hash('sha256', $hash);
}

/** Cierra la sesión por completo (datos y cookie). */
function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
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
    if (!hash_equals(csrf_token(), post_crudo('csrf'))) {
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

/**
 * Lee un campo POST sin modificarlo (para contraseñas).
 * Si alguien manda un arreglo u otro tipo raro en lugar de texto, se trata como vacío.
 */
function post_crudo(string $campo): string
{
    $v = $_POST[$campo] ?? '';
    return is_scalar($v) ? (string) $v : '';
}

/** Lee un campo GET como texto (vacío si no es texto). */
function get(string $campo, string $defecto = ''): string
{
    $v = $_GET[$campo] ?? $defecto;
    return is_scalar($v) ? (string) $v : $defecto;
}

/** Lee un campo POST como texto recortado. */
function post(string $campo): string
{
    return trim(post_crudo($campo));
}

/** Ícono de gota roja (SVG) usado como logotipo de Gota Cero. */
function gota_svg(): string
{
    return '<svg class="gota-svg" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2s-7 8-7 12.5a7 7 0 0 0 14 0C19 10 12 2 12 2z"/></svg>';
}

/** Íconos de línea (SVG) para el menú y las tarjetas. */
function icono(string $nombre): string
{
    $trazos = [
        'inicio'        => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'consumo'       => '<path d="M12 3s-6 7-6 11a6 6 0 0 0 12 0c0-4-6-11-6-11z"/><path d="M9.5 15a2.5 2.5 0 0 0 2.5 2.5"/>',
        'niveles'       => '<rect x="4" y="3" width="16" height="18" rx="3"/><path d="M4 13c3-2 5 2 8 0s5-2 8 0"/>',
        'fugas'         => '<path d="M12 3l9 16H3z"/><path d="M12 10v4"/><circle cx="12" cy="17" r=".6"/>',
        'mantenimiento' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.6-.4-.4-2.6z"/>',
        'cisternas'     => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'reportes'      => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'usuarios'      => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.5c2 .6 3.2 2.5 3.6 5.5"/>',
        'perfil'        => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.2-6 8-6s7 2 8 6"/>',
        'salir'         => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>',
        'menu'          => '<path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/>',
        'calendario'    => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 3v4"/><path d="M16 3v4"/>',
        'alumno'        => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2.5 9 2.5 12 0v-5"/>',
        'tendencia'     => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'mas'           => '<path d="M12 5v14"/><path d="M5 12h14"/>',
    ];
    return '<svg class="ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($trazos[$nombre] ?? '') . '</svg>';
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
