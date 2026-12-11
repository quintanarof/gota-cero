<?php
/**
 * Administración de usuarios (HU-01, RF-02). SOLO la cuenta master.
 * El master puede registrar administradores, cambiar roles (admin/usuario),
 * activar/desactivar cuentas y restablecer contraseñas.
 * Los administradores NO tienen acceso a esta página.
 */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = post('accion');

    if ($accion === 'crear') {
        $nombre = post('nombre');
        $correo = mb_strtolower(post('correo'));
        $pass = post_crudo('contrasena');
        $rol = post('rol') === 'usuario' ? 'usuario' : 'admin'; // nunca se crea otro master
        $st = $db->prepare('SELECT 1 FROM usuarios WHERE correo = ?');
        $st->execute([$correo]);
        if (mb_strlen($nombre) < 3 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Nombre y correo válidos son obligatorios.');
        } elseif (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
            flash('error', 'La contraseña debe tener al menos 8 caracteres, con letras y números.');
        } elseif ($st->fetch()) {
            flash('error', 'Ya existe una cuenta con ese correo.');
        } else {
            // La contraseña inicial es temporal: la persona debe cambiarla al entrar por primera vez
            $db->prepare('INSERT INTO usuarios (nombre, correo, contrasena, rol, creado_por, debe_cambiar) VALUES (?, ?, ?, ?, ?, 1)')
                ->execute([$nombre, $correo, password_hash($pass, PASSWORD_DEFAULT), $rol, usuario()['id']]);
            flash('ok', ROLES[$rol] . " registrado: $correo (deberá cambiar su contraseña al entrar).");
        }
        redirigir('usuarios.php');
    }

    // Las demás acciones actúan sobre una cuenta que NO sea master
    $id = (int) post('id');
    $st = $db->prepare("SELECT * FROM usuarios WHERE id_usuario = ? AND rol <> 'master'");
    $st->execute([$id]);
    $obj = $st->fetch();
    if (!$obj) {
        flash('error', 'Usuario no válido.');
        redirigir('usuarios.php');
    }

    if ($accion === 'rol') {
        $nuevo = post('rol') === 'admin' ? 'admin' : 'usuario';
        $db->prepare('UPDATE usuarios SET rol = ? WHERE id_usuario = ?')->execute([$nuevo, $id]);
        flash('ok', "{$obj['nombre']} ahora es " . ROLES[$nuevo] . '.');
    } elseif ($accion === 'estado') {
        $nuevo = $obj['estado'] === 'activo' ? 'inactivo' : 'activo';
        $db->prepare('UPDATE usuarios SET estado = ? WHERE id_usuario = ?')->execute([$nuevo, $id]);
        flash('ok', "Cuenta de {$obj['nombre']} " . ($nuevo === 'activo' ? 'activada' : 'desactivada') . '.');
    } elseif ($accion === 'reset') {
        // Temporal aleatoria y difícil de adivinar; además desbloquea la cuenta
        $temporal = 'Agua' . bin2hex(random_bytes(4)) . random_int(10, 99);
        $db->prepare('UPDATE usuarios SET contrasena = ?, debe_cambiar = 1, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_usuario = ?')
            ->execute([password_hash($temporal, PASSWORD_DEFAULT), $id]);
        flash('ok', "Contraseña temporal de {$obj['nombre']}: $temporal  (deberá cambiarla al entrar).");
    }
    redirigir('usuarios.php');
}

$filtro = get('rol');
$sql = 'SELECT u.*, c.nombre creador FROM usuarios u LEFT JOIN usuarios c ON c.id_usuario = u.creado_por';
$params = [];
if (isset(ROLES[$filtro])) {
    $sql .= ' WHERE u.rol = ?';
    $params[] = $filtro;
}
$sql .= " ORDER BY FIELD(u.rol,'master','admin','usuario'), u.nombre";
$st = $db->prepare($sql);
$st->execute($params);
$usuarios = $st->fetchAll();
$conteo = $db->query('SELECT rol, COUNT(*) FROM usuarios GROUP BY rol')->fetchAll(PDO::FETCH_KEY_PAIR);

$titulo = 'Usuarios';
require __DIR__ . '/includes/header.php';
?>
<h1>Usuarios y administradores</h1>
<div class="rejilla-form">
    <form method="post" class="card">
        <h2>Registrar cuenta</h2>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="crear">
        <label>Nombre completo <input name="nombre" maxlength="100" required></label>
        <label>Correo <input type="email" name="correo" maxlength="120" required></label>
        <label>Contraseña inicial <input type="text" name="contrasena" minlength="8" autocomplete="new-password" required>
            <small class="tenue">Mín. 8 caracteres con letras y números. Compártela con la persona.</small></label>
        <label>Rol
            <select name="rol">
                <option value="admin">Administrador (puede registrar datos)</option>
                <option value="usuario">Usuario (solo consulta)</option>
            </select>
        </label>
        <button class="btn btn-bloque">Registrar</button>
    </form>

    <div class="card">
        <div class="encabezado">
            <h2>Cuentas</h2>
            <div class="filtros">
                <a href="usuarios.php" class="chip <?= $filtro === '' ? 'activo' : '' ?>">Todas (<?= array_sum($conteo) ?>)</a>
                <?php foreach (ROLES as $k => $v): ?>
                    <a href="?rol=<?= $k ?>" class="chip <?= $filtro === $k ? 'activo' : '' ?>"><?= $v ?> (<?= $conteo[$k] ?? 0 ?>)</a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Alta</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr class="<?= $u['estado'] === 'inactivo' ? 'inactivo' : '' ?>">
                    <td><?= e($u['nombre']) ?></td>
                    <td><?= e($u['correo']) ?></td>
                    <td>
                        <?php if ($u['rol'] === 'master'): ?>
                            <span class="rol rol-master">Master</span>
                        <?php else: ?>
                            <form method="post"><?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="rol"><input type="hidden" name="id" value="<?= $u['id_usuario'] ?>">
                                <select name="rol" onchange="this.form.submit()">
                                    <option value="admin" <?= $u['rol'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
                                    <option value="usuario" <?= $u['rol'] === 'usuario' ? 'selected' : '' ?>>Usuario</option>
                                </select>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td><span class="etiqueta <?= $u['estado'] === 'activo' ? 'e-atendida' : 'e-pendiente' ?>"><?= ucfirst($u['estado']) ?></span></td>
                    <td><small><?= fecha_mx($u['creado_en']) ?><?= $u['creador'] ? '<br>por ' . e($u['creador']) : '' ?></small></td>
                    <td class="acciones-fila">
                        <?php if ($u['rol'] !== 'master'): ?>
                            <form method="post"><?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $u['id_usuario'] ?>">
                                <button class="btn btn-chico btn-secundario"><?= $u['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?></button>
                            </form>
                            <form method="post"><?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="reset"><input type="hidden" name="id" value="<?= $u['id_usuario'] ?>">
                                <button class="btn btn-chico btn-secundario" data-confirmar="¿Generar una contraseña temporal para <?= e($u['nombre']) ?>?">Restablecer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
