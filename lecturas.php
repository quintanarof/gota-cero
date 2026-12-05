<?php
/** Registro del nivel de las cisternas (HU-02, RF-04). Solo master y admin. */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master', 'admin');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (post('accion') === 'eliminar') {
        // Las lecturas automáticas se quitan borrando su consumo, no desde aquí
        $st = $db->prepare('DELETE FROM lecturas WHERE id_lectura = ? AND id_consumo IS NULL');
        $st->execute([(int) post('id')]);
        flash('ok', $st->rowCount() ? 'Lectura eliminada.' : 'Esa lectura la generó un consumo: para quitarla, elimina el consumo.');
        redirigir('lecturas.php');
    }

    $idC = (int) post('id_cisterna');
    $fecha = post('fecha');
    $modo = post('modo');
    $valor = (float) post('nivel');

    $st = $db->prepare('SELECT * FROM cisternas WHERE id_cisterna = ?');
    $st->execute([$idC]);
    $cis = $st->fetch();

    $nivel = $modo === 'porcentaje' ? round($cis['capacidad_litros'] * $valor / 100) : round($valor);

    if (!$cis || !$fecha || post('nivel') === '') {
        flash('error', 'Completa todos los campos.');
    } elseif ($nivel < 0 || $nivel > $cis['capacidad_litros']) {
        flash('error', 'El nivel debe estar entre 0 y la capacidad de la cisterna (' . litros($cis['capacidad_litros']) . ').');
    } elseif (strtotime($fecha) > time() + 60) {
        flash('error', 'La fecha no puede ser futura.');
    } else {
        $db->prepare('INSERT INTO lecturas (id_cisterna, fecha, nivel_litros, observaciones, id_usuario) VALUES (?, ?, ?, ?, ?)')
            ->execute([$idC, str_replace('T', ' ', $fecha), $nivel, post('observaciones') ?: null, usuario()['id']]);
        $pct = $nivel / $cis['capacidad_litros'] * 100;
        flash('ok', sprintf('Nivel registrado: %s (%.0f%%).', litros($nivel), $pct));
        if ($pct < (float) config('nivel_alerta', 25)) {
            flash('error', 'Alerta: el nivel de ' . $cis['nombre'] . ' está por debajo del mínimo.');
        }
    }
    redirigir('lecturas.php');
}

$cisternas = $db->query("SELECT * FROM cisternas WHERE estado = 'activa' ORDER BY nombre")->fetchAll();
$registros = $db->query('SELECT l.*, c.nombre cisterna, c.capacidad_litros, u.nombre usuario FROM lecturas l
                         JOIN cisternas c ON c.id_cisterna = l.id_cisterna
                         LEFT JOIN usuarios u ON u.id_usuario = l.id_usuario
                         ORDER BY l.fecha DESC, l.id_lectura DESC LIMIT 60')->fetchAll();

$titulo = 'Niveles de cisterna';
require __DIR__ . '/includes/header.php';
?>
<h1>Registrar nivel de cisterna</h1>
<div class="rejilla-form">
    <form method="post" class="card">
        <?= csrf_campo() ?>
        <label>Cisterna
            <select name="id_cisterna" required>
                <?php foreach ($cisternas as $c): ?>
                    <option value="<?= $c['id_cisterna'] ?>"><?= e($c['nombre']) ?> (cap. <?= litros($c['capacidad_litros']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Fecha y hora <input type="datetime-local" name="fecha" value="<?= date('Y-m-d\TH:i') ?>" required></label>
        <div class="fila-2">
            <label>Nivel <input type="number" step="0.01" min="0" name="nivel" required></label>
            <label>Capturar en
                <select name="modo">
                    <option value="litros">Litros</option>
                    <option value="porcentaje">Porcentaje (%)</option>
                </select>
            </label>
        </div>
        <label>Observaciones <input name="observaciones" maxlength="255"></label>
        <button class="btn btn-bloque">Guardar lectura</button>
    </form>

    <div class="card">
        <h2>Historial de lecturas</h2>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Cisterna</th><th>Nivel</th><th>%</th><th>Capturó</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($registros as $r): $pct = $r['nivel_litros'] / $r['capacidad_litros'] * 100; ?>
                <tr>
                    <td><?= fecha_mx($r['fecha'], true) ?></td>
                    <td><?= e($r['cisterna']) ?></td>
                    <td class="num"><?= litros($r['nivel_litros']) ?></td>
                    <td><div class="barra"><div style="width:<?= round($pct) ?>%" class="<?= $pct < config('nivel_alerta', 25) ? 'bajo' : '' ?>"></div></div><?= round($pct) ?>%</td>
                    <td><?= e($r['usuario'] ?? '—') ?>
                        <?php if ($r['id_consumo']): ?><br><span class="etiqueta p-media" title="<?= e($r['observaciones']) ?>">Por consumo #<?= (int) $r['id_consumo'] ?></span><?php endif; ?></td>
                    <td>
                        <?php if ($r['id_consumo']): ?>
                            <a class="btn-icono" href="consumo.php" title="Se elimina desde Consumo (borrando el consumo #<?= (int) $r['id_consumo'] ?>)">↗</a>
                        <?php else: ?>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id_lectura'] ?>">
                            <button class="btn-icono" data-confirmar="¿Eliminar esta lectura?" title="Eliminar">✕</button>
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
