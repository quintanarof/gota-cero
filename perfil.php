<?php
/** Mi cuenta: cualquier usuario puede cambiar su propia contraseña. */
require_once __DIR__ . '/includes/app.php';
requiere_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $actual = $_POST['actual'] ?? '';
    $nueva = $_POST['nueva'] ?? '';
    $st = db()->prepare('SELECT contrasena FROM usuarios WHERE id_usuario = ?');
    $st->execute([usuario()['id']]);
    $hash = $st->fetchColumn();

    if (!password_verify($actual, $hash)) {
        flash('error', 'La contraseña actual no es correcta.');
    } elseif (strlen($nueva) < 8 || !preg_match('/[A-Za-z]/', $nueva) || !preg_match('/\d/', $nueva)) {
        flash('error', 'La nueva contraseña debe tener al menos 8 caracteres, con letras y números.');
    } elseif ($nueva !== ($_POST['confirmar'] ?? '')) {
        flash('error', 'Las contraseñas nuevas no coinciden.');
    } else {
        db()->prepare('UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?')
            ->execute([password_hash($nueva, PASSWORD_DEFAULT), usuario()['id']]);
        flash('ok', 'Contraseña actualizada.');
    }
    redirigir('perfil.php');
}

$titulo = 'Mi cuenta';
require __DIR__ . '/includes/header.php';
$u = usuario();
?>
<h1>Mi cuenta</h1>
<div class="rejilla-2">
    <div class="card">
        <h2>Datos</h2>
        <p><strong>Nombre:</strong> <?= e($u['nombre']) ?></p>
        <p><strong>Correo:</strong> <?= e($u['correo']) ?></p>
        <p><strong>Rol:</strong> <span class="rol rol-<?= e($u['rol']) ?>"><?= ROLES[$u['rol']] ?></span></p>
        <p class="tenue">
            <?php if ($u['rol'] === 'master'): ?>Tienes acceso total y puedes registrar administradores.
            <?php elseif ($u['rol'] === 'admin'): ?>Puedes registrar consumos, niveles, fugas y mantenimiento.
            <?php else: ?>Puedes consultar la información y reportar fugas.<?php endif; ?>
        </p>
    </div>
    <form method="post" class="card">
        <h2>Cambiar contraseña</h2>
        <?= csrf_campo() ?>
        <label>Contraseña actual <input type="password" name="actual" required></label>
        <label>Nueva contraseña <input type="password" name="nueva" minlength="8" required></label>
        <label>Confirmar nueva <input type="password" name="confirmar" minlength="8" required></label>
        <button class="btn">Guardar</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
