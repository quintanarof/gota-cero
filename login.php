<?php
require_once __DIR__ . '/includes/app.php';

if (usuario()) {
    redirigir('index.php');
}

$error = '';
$correo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $correo = mb_strtolower(post('correo'));
    $contrasena = post_crudo('contrasena');

    $st = db()->prepare('SELECT * FROM usuarios WHERE correo = ?');
    $st->execute([$correo]);
    $fila = $st->fetch();

    // Freno contra fuerza bruta: por navegador (sesión) y por cuenta (base de datos).
    // El bloqueo por cuenta funciona aunque el atacante borre sus cookies.
    $intentos = $_SESSION['intentos'] ?? ['n' => 0, 't' => time()];
    $cuentaBloqueada = $fila && $fila['bloqueado_hasta'] && strtotime($fila['bloqueado_hasta']) > time();

    if (($intentos['n'] >= 5 && time() - $intentos['t'] < 300) || $cuentaBloqueada) {
        $error = 'Demasiados intentos fallidos. Espera 15 minutos e inténtalo de nuevo.';
    } elseif ($fila && password_verify($contrasena, $fila['contrasena'])) {
        if ($fila['estado'] !== 'activo') {
            $error = 'Tu cuenta está desactivada. Contacta al administrador.';
        } else {
            db()->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?')
                ->execute([$fila['id_usuario']]);
            session_regenerate_id(true);
            unset($_SESSION['intentos']);
            $_SESSION['usuario'] = [
                'id'     => (int) $fila['id_usuario'],
                'nombre' => $fila['nombre'],
                'correo' => $fila['correo'],
                'rol'    => $fila['rol'],
                'huella' => huella_contrasena($fila['contrasena']),
            ];
            redirigir((int) $fila['debe_cambiar'] === 1 ? 'perfil.php' : 'index.php');
        }
    } else {
        $_SESSION['intentos'] = ['n' => $intentos['n'] + 1, 't' => time()];
        if ($fila) {
            // 5 fallos seguidos bloquean la cuenta 15 minutos
            db()->prepare('UPDATE usuarios SET intentos_fallidos = intentos_fallidos + 1,
                               bloqueado_hasta = IF(intentos_fallidos >= 5, ?, bloqueado_hasta)
                           WHERE id_usuario = ?')
                ->execute([date('Y-m-d H:i:s', time() + 900), $fila['id_usuario']]);
        }
        $error = 'Correo o contraseña incorrectos.';
    }
}

$titulo = 'Iniciar sesión';
require __DIR__ . '/includes/header.php';
?>
<div class="acceso">
    <div class="acceso-marca">
        <div class="gota-grande"><?= gota_svg() ?></div>
        <h1>Gota Cero</h1>
        <p>Sistema de Monitoreo y Reducción del Consumo de Agua Escolar<br><small>CBTIS 166</small></p>
        <div class="acceso-puntos">
            <span>Niveles de cisternas</span><span>Consumo por toma</span><span>Reporte de fugas</span><span>Reportes mensuales</span>
        </div>
    </div>
    <div class="acceso-form-lado">
    <form method="post" class="card acceso-form" autocomplete="on">
        <h2>Bienvenido(a)</h2>
        <p class="sub">Inicia sesión para continuar.</p>
        <?php if (isset($_GET['inactivo'])): ?>
            <div class="aviso aviso-error">Tu cuenta fue desactivada.</div>
        <?php endif; ?>
        <?php if (isset($_GET['expirada'])): ?>
            <div class="aviso aviso-aviso">La contraseña de tu cuenta cambió. Vuelve a iniciar sesión.</div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="aviso aviso-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?= csrf_campo() ?>
        <label>Correo
            <input type="email" name="correo" value="<?= e($correo) ?>" required autofocus>
        </label>
        <label>Contraseña
            <input type="password" name="contrasena" required>
        </label>
        <button class="btn btn-bloque">Entrar</button>
        <p class="centro">¿No tienes cuenta? <a href="registro.php">Regístrate como usuario</a></p>
    </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
