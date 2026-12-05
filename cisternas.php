<?php
/** Cisternas, tomas de agua y parámetros generales (RF-03). Solo master y admin. */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master', 'admin');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = post('accion');
    $id = (int) post('id');
    $nombre = post('nombre');
    $ubicacion = post('ubicacion');
    $estado = post('estado') === 'inactiva' ? 'inactiva' : 'activa';

    if ($accion === 'cisterna') {
        $capacidad = (int) post('capacidad_litros');
        if ($nombre === '' || $ubicacion === '' || $capacidad <= 0) {
            flash('error', 'Nombre, ubicación y capacidad (mayor a 0) son obligatorios.');
        } elseif ($id) {
            $db->prepare('UPDATE cisternas SET nombre = ?, ubicacion = ?, capacidad_litros = ?, estado = ? WHERE id_cisterna = ?')
                ->execute([$nombre, $ubicacion, $capacidad, $estado, $id]);
            flash('ok', 'Cisterna actualizada.');
        } else {
            $db->prepare('INSERT INTO cisternas (nombre, ubicacion, capacidad_litros, estado) VALUES (?, ?, ?, ?)')
                ->execute([$nombre, $ubicacion, $capacidad, $estado]);
            flash('ok', 'Cisterna registrada.');
        }
    }

    if ($accion === 'toma') {
        $medidor = post('numero_medidor');
        $cisToma = (int) post('id_cisterna') ?: null;
        if ($nombre === '' || $ubicacion === '') {
            flash('error', 'Nombre y ubicación de la toma son obligatorios.');
        } elseif ($id) {
            $db->prepare('UPDATE tomas SET nombre = ?, ubicacion = ?, numero_medidor = ?, id_cisterna = ?, estado = ? WHERE id_toma = ?')
                ->execute([$nombre, $ubicacion, $medidor ?: null, $cisToma, $estado, $id]);
            flash('ok', 'Toma actualizada.');
        } else {
            $db->prepare('INSERT INTO tomas (nombre, ubicacion, numero_medidor, id_cisterna, estado) VALUES (?, ?, ?, ?, ?)')
                ->execute([$nombre, $ubicacion, $medidor ?: null, $cisToma, $estado]);
            flash('ok', 'Toma registrada.');
        }
    }

    if ($accion === 'config') {
        $alumnos = (int) post('alumnos');
        $nivel = (float) post('nivel_alerta');
        $factor = (float) post('factor_anormal');
        if ($alumnos < 1 || $nivel <= 0 || $nivel >= 100 || $factor <= 1) {
            flash('error', 'Valores no válidos: alumnos ≥ 1, nivel entre 1 y 99, factor mayor a 1.');
        } else {
            $st = $db->prepare('UPDATE configuracion SET valor = ? WHERE clave = ?');
            $st->execute([$alumnos, 'alumnos']);
            $st->execute([$nivel, 'nivel_alerta']);
            $st->execute([$factor, 'factor_anormal']);
            flash('ok', 'Parámetros guardados.');
        }
    }
    redirigir('cisternas.php');
}

// ¿Se está editando una cisterna o una toma?
$editCis = null;
$editToma = null;
if (isset($_GET['cisterna'])) {
    $st = $db->prepare('SELECT * FROM cisternas WHERE id_cisterna = ?');
    $st->execute([(int) $_GET['cisterna']]);
    $editCis = $st->fetch() ?: null;
}
if (isset($_GET['toma'])) {
    $st = $db->prepare('SELECT * FROM tomas WHERE id_toma = ?');
    $st->execute([(int) $_GET['toma']]);
    $editToma = $st->fetch() ?: null;
}
$cisternas = $db->query('SELECT * FROM cisternas ORDER BY estado, nombre')->fetchAll();
$tomas = $db->query('SELECT t.*, c.nombre cisterna FROM tomas t LEFT JOIN cisternas c ON c.id_cisterna = t.id_cisterna
                     ORDER BY t.estado, t.nombre')->fetchAll();

/** Opciones del select de estado. */
function opciones_estado(?array $fila): string
{
    $inactiva = ($fila['estado'] ?? '') === 'inactiva';
    return '<option value="activa">Activa</option><option value="inactiva"' . ($inactiva ? ' selected' : '') . '>Inactiva</option>';
}

$titulo = 'Cisternas y tomas';
require __DIR__ . '/includes/header.php';
?>
<h1>Cisternas, tomas y parámetros</h1>

<div class="rejilla-form">
    <form method="post" class="card" id="form-cisterna">
        <h2><?= $editCis ? 'Editar cisterna' : 'Nueva cisterna' ?></h2>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="cisterna">
        <input type="hidden" name="id" value="<?= $editCis['id_cisterna'] ?? '' ?>">
        <label>Nombre <input name="nombre" maxlength="80" value="<?= e($editCis['nombre'] ?? '') ?>" required></label>
        <label>Ubicación <input name="ubicacion" maxlength="150" value="<?= e($editCis['ubicacion'] ?? '') ?>" required></label>
        <label>Capacidad (litros) <input type="number" name="capacidad_litros" min="1" value="<?= e($editCis['capacidad_litros'] ?? '') ?>" required>
            <small class="tenue">Si no la conoces: largo × ancho × alto (en metros) × 1000.</small></label>
        <label>Estado <select name="estado"><?= opciones_estado($editCis) ?></select></label>
        <button class="btn btn-bloque">Guardar cisterna</button>
        <?php if ($editCis): ?><a href="cisternas.php" class="centro bloque">Cancelar</a><?php endif; ?>
    </form>
    <div class="card">
        <h2>Cisternas</h2>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Ubicación</th><th>Capacidad</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($cisternas as $c): ?>
                <tr>
                    <td><?= e($c['nombre']) ?></td>
                    <td><?= e($c['ubicacion']) ?></td>
                    <td class="num"><?= litros($c['capacidad_litros']) ?></td>
                    <td><span class="etiqueta <?= $c['estado'] === 'activa' ? 'e-atendida' : 'e-pendiente' ?>"><?= ucfirst($c['estado']) ?></span></td>
                    <td><a href="?cisterna=<?= $c['id_cisterna'] ?>#form-cisterna">Editar</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<div class="rejilla-form">
    <form method="post" class="card" id="form-toma">
        <h2><?= $editToma ? 'Editar toma' : 'Nueva toma de agua' ?></h2>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="toma">
        <input type="hidden" name="id" value="<?= $editToma['id_toma'] ?? '' ?>">
        <label>Nombre <input name="nombre" maxlength="80" value="<?= e($editToma['nombre'] ?? '') ?>" required></label>
        <label>Ubicación <input name="ubicacion" maxlength="150" value="<?= e($editToma['ubicacion'] ?? '') ?>" required></label>
        <label>Número de medidor (opcional) <input name="numero_medidor" maxlength="40" value="<?= e($editToma['numero_medidor'] ?? '') ?>"></label>
        <label>Descuenta de la cisterna
            <select name="id_cisterna">
                <option value="">— Elegir al registrar —</option>
                <?php foreach ($cisternas as $c): ?>
                    <option value="<?= $c['id_cisterna'] ?>" <?= (int) ($editToma['id_cisterna'] ?? 0) === (int) $c['id_cisterna'] ? 'selected' : '' ?>><?= e($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
            <small>Al registrar un consumo de esta toma, se propone esta cisterna para restarle los litros.</small>
        </label>
        <label>Estado <select name="estado"><?= opciones_estado($editToma) ?></select></label>
        <button class="btn btn-bloque">Guardar toma</button>
        <?php if ($editToma): ?><a href="cisternas.php" class="centro bloque">Cancelar</a><?php endif; ?>
    </form>
    <div class="card">
        <h2>Tomas de agua</h2>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Ubicación</th><th>Medidor</th><th>Descuenta de</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tomas as $t): ?>
                <tr>
                    <td><?= e($t['nombre']) ?></td>
                    <td><?= e($t['ubicacion']) ?></td>
                    <td><?= e($t['numero_medidor'] ?? '—') ?></td>
                    <td><?= e($t['cisterna'] ?? '—') ?></td>
                    <td><span class="etiqueta <?= $t['estado'] === 'activa' ? 'e-atendida' : 'e-pendiente' ?>"><?= ucfirst($t['estado']) ?></span></td>
                    <td><a href="?toma=<?= $t['id_toma'] ?>#form-toma">Editar</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<form method="post" class="card parametros">
    <h2>Parámetros del sistema</h2>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="config">
    <div class="fila-3">
        <label>Número de alumnos <input type="number" name="alumnos" min="1" value="<?= e(config('alumnos')) ?>" required></label>
        <label>Alerta de nivel bajo (%) <input type="number" name="nivel_alerta" min="1" max="99" step="1" value="<?= e(config('nivel_alerta')) ?>" required></label>
        <label>Factor de consumo anormal <input type="number" name="factor_anormal" min="1.05" step="0.05" value="<?= e(config('factor_anormal')) ?>" required>
            <small class="tenue">Ej. 1.25 = alerta si un día se consume 25% más que el promedio.</small></label>
    </div>
    <button class="btn">Guardar parámetros</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
