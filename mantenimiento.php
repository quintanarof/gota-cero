<?php
/** Acciones de mantenimiento (HU-17, RF-19). Solo master y admin. */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master', 'admin');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (post('accion') === 'eliminar') {
        $db->prepare('DELETE FROM mantenimientos WHERE id_mantenimiento = ?')->execute([(int) post('id')]);
        flash('ok', 'Registro eliminado.');
        redirigir('mantenimiento.php');
    }

    $fecha = post('fecha');
    $actividad = post('actividad');
    $responsable = post('responsable');
    $idFuga = (int) post('id_fuga') ?: null;
    $costo = (float) post('costo');

    if (!$fecha || $actividad === '' || $responsable === '' || $costo < 0) {
        flash('error', 'Fecha, actividad y responsable son obligatorios.');
    } else {
        $db->prepare('INSERT INTO mantenimientos (id_fuga, fecha, actividad, responsable, observaciones, costo, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$idFuga, $fecha, $actividad, $responsable, post('observaciones') ?: null, $costo, usuario()['id']]);
        if ($idFuga && post('cerrar_fuga') === '1') {
            $db->prepare("UPDATE fugas SET estado = 'atendida', fecha_atencion = COALESCE(fecha_atencion, NOW()) WHERE id_fuga = ?")->execute([$idFuga]);
        }
        flash('ok', 'Mantenimiento registrado.');
    }
    redirigir('mantenimiento.php');
}

$fugaSel = (int) ($_GET['fuga'] ?? 0);
$fugas = $db->query("SELECT id_fuga, ubicacion, estado FROM fugas ORDER BY (estado = 'atendida'), id_fuga DESC LIMIT 100")->fetchAll();
$registros = $db->query('SELECT m.*, f.ubicacion FROM mantenimientos m LEFT JOIN fugas f ON f.id_fuga = m.id_fuga
                         ORDER BY m.fecha DESC, m.id_mantenimiento DESC LIMIT 60')->fetchAll();

$titulo = 'Mantenimiento';
require __DIR__ . '/includes/header.php';
?>
<h1>Acciones de mantenimiento</h1>
<div class="rejilla-form">
    <form method="post" class="card">
        <?= csrf_campo() ?>
        <label>Fecha <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" required></label>
        <label>Fuga relacionada (opcional)
            <select name="id_fuga">
                <option value="">— Ninguna —</option>
                <?php foreach ($fugas as $f): ?>
                    <option value="<?= $f['id_fuga'] ?>" <?= $fugaSel === (int) $f['id_fuga'] ? 'selected' : '' ?>>
                        #<?= $f['id_fuga'] ?> · <?= e($f['ubicacion']) ?> (<?= str_replace('_', ' ', $f['estado']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="check"><input type="checkbox" name="cerrar_fuga" value="1" checked> Marcar la fuga como atendida</label>
        <label>Actividad realizada <input name="actividad" maxlength="200" required></label>
        <label>Responsable <input name="responsable" maxlength="100" required></label>
        <label>Costo ($) <input type="number" name="costo" min="0" step="0.01" value="0"></label>
        <label>Observaciones <input name="observaciones" maxlength="255"></label>
        <button class="btn btn-bloque">Guardar</button>
    </form>
    <div class="card">
        <h2>Historial</h2>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Actividad</th><th>Fuga</th><th>Responsable</th><th>Costo</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($registros as $r): ?>
                <tr>
                    <td><?= fecha_mx($r['fecha']) ?></td>
                    <td><?= e($r['actividad']) ?><?= $r['observaciones'] ? '<br><small class="tenue">' . e($r['observaciones']) . '</small>' : '' ?></td>
                    <td><?= $r['id_fuga'] ? '#' . $r['id_fuga'] . ' ' . e($r['ubicacion']) : '—' ?></td>
                    <td><?= e($r['responsable']) ?></td>
                    <td class="num"><?= dinero($r['costo']) ?></td>
                    <td>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id_mantenimiento'] ?>">
                            <button class="btn-icono" data-confirmar="¿Eliminar este registro?" title="Eliminar">✕</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
