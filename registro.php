<?php
/** Registro público: cualquier persona puede crear una cuenta con rol "usuario" (solo consulta). */
require_once __DIR__ . '/includes/app.php';

if (usuario()) {
    redirigir('index.php');
}

$errores = [];
$datos = ['nombre' => '', 'correo' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $datos['nombre'] = post('nombre');
    $datos['correo'] = mb_strtolower(post('correo'));
    $c1 = post_crudo('contrasena');
    $c2 = post_crudo('confirmar');

    if (mb_strlen($datos['nombre']) < 3) {
        $errores[] = 'Escribe tu nombre completo.';
    }
    if (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo no es válido.';
    }
    if (strlen($c1) < 8 || !preg_match('/[A-Za-z]/', $c1) || !preg_match('/\d/', $c1)) {
        $errores[] = 'La contraseña debe tener al menos 8 caracteres, con letras y números.';
    }
    if ($c1 !== $c2) {
        $errores[] = 'Las contraseñas no coinciden.';
    }
    if (!$errores) {
        $st = db()->prepare('SELECT 1 FROM usuarios WHERE correo = ?');
        $st->execute([$datos['correo']]);
        if ($st->fetch()) {
            $errores[] = 'Ya existe una cuenta con ese correo.';
        }
    }
    if (!$errores) {
        // El rol se fija en el servidor: desde aquí nunca se puede crear un administrador.
        $hash = password_hash($c1, PASSWORD_DEFAULT);
        $st = db()->prepare("INSERT INTO usuarios (nombre, correo, contrasena, rol) VALUES (?, ?, ?, 'usuario')");
        $st->execute([$datos['nombre'], $datos['correo'], $hash]);
        $id = (int) db()->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['usuario'] = ['id' => $id, 'nombre' => $datos['nombre'], 'correo' => $datos['correo'],
                                'rol' => 'usuario', 'huella' => huella_contrasena($hash)];
        flash('ok', '¡Cuenta creada! Bienvenido(a) a Gota Cero.');
        redirigir('index.php');
    }
}

$titulo = 'Crear cuenta';
require __DIR__ . '/includes/header.php';
?>
<div class="acceso">
    <div class="acceso-marca">
        <div class="gota-grande"><?= gota_svg() ?></div>
        <h1>Gota Cero</h1>
        <p>Crea tu cuenta para consultar el consumo de agua de la escuela y reportar fugas.<br><small>CBTIS 166</small></p>
        <div class="acceso-puntos">
            <span>Consulta el nivel de las cisternas</span><span>Reporta fugas desde tu celular</span>
        </div>
    </div>
    <div class="acceso-form-lado">
    <form method="post" class="card acceso-form">
        <h2>Crear cuenta</h2>
        <p class="sub">Solo te toma un minuto.</p>
        <?php foreach ($errores as $err): ?>
            <div class="aviso aviso-error"><?= e($err) ?></div>
        <?php endforeach; ?>
        <?= csrf_campo() ?>
        <label>Nombre completo
            <input name="nombre" value="<?= e($datos['nombre']) ?>" maxlength="100" required>
        </label>
        <label>Correo
            <input type="email" name="correo" value="<?= e($datos['correo']) ?>" maxlength="120" required>
        </label>
        <label>Contraseña <small>(mín. 8, letras y números)</small>
            <input type="password" name="contrasena" minlength="8" required>
        </label>
        <label>Confirmar contraseña
            <input type="password" name="confirmar" minlength="8" required>
        </label>
        <button class="btn btn-bloque">Registrarme</button>
        <p class="centro">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></p>
    </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
