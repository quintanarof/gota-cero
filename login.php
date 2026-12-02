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
    $contrasena = $_POST['contrasena'] ?? '';

    // Freno simple contra ataques de fuerza bruta
    $intentos = $_SESSION['intentos'] ?? ['n' => 0, 't' => time()];
    if ($intentos['n'] >= 5 && time() - $intentos['t'] < 300) {
        $error = 'Demasiados intentos fallidos. Espera 5 minutos e inténtalo de nuevo.';
    } else {
        $st = db()->prepare('SELECT * FROM usuarios WHERE correo = ?');
        $st->execute([$correo]);
        $fila = $st->fetch();

        if ($fila && password_verify($contrasena, $fila['contrasena'])) {
            if ($fila['estado'] !== 'activo') {
                $error = 'Tu cuenta está desactivada. Contacta al administrador.';
            } else {
                session_regenerate_id(true);
                unset($_SESSION['intentos']);
                $_SESSION['usuario'] = [
                    'id'     => (int) $fila['id_usuario'],
                    'nombre' => $fila['nombre'],
                    'correo' => $fila['correo'],
                    'rol'    => $fila['rol'],
                ];
                redirigir('index.php');
            }
        } else {
            $_SESSION['intentos'] = ['n' => $intentos['n'] + 1, 't' => time()];
            $error = 'Correo o contraseña incorrectos.';
        }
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
