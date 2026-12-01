<?php
/** Registro de consumo de agua (HU-03, RF-05, RF-06). Solo master y admin. */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master', 'admin');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (post('accion') === 'eliminar') {
        $db->prepare('DELETE FROM consumos WHERE id_consumo = ?')->execute([(int) post('id')]);
        flash('ok', 'Registro eliminado.');
        redirigir('consumo.php');
    }

    $fecha = post('fecha');
    $toma = (int) post('id_toma') ?: null;
    $ini = (float) post('lectura_inicial');
    $fin = (float) post('lectura_final');
    $periodo = post('periodo');
    $obs = post('observaciones');

    $errores = [];
    if (!$fecha || $fecha > date('Y-m-d')) {
        $errores[] = 'La fecha es obligatoria y no puede ser futura.';
    }
    if (post('lectura_inicial') === '' || post('lectura_final') === '' || $ini < 0) {
        $errores[] = 'Captura la lectura inicial y final del medidor.';
    } elseif ($fin < $ini) {
        $errores[] = 'La lectura final no puede ser menor que la inicial.';
    }
    if (!in_array($periodo, ['diario', 'semanal', 'mensual'], true)) {
        $errores[] = 'Periodo no válido.';
    }

    if ($errores) {
        foreach ($errores as $err) {
            flash('error', $err);
        }
    } else {
        $litrosCalc = $fin - $ini; // RF-06: consumo calculado del periodo
        $db->prepare('INSERT INTO consumos (fecha, id_toma, lectura_inicial, lectura_final, litros, periodo, observaciones, id_usuario)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$fecha, $toma, $ini, $fin, $litrosCalc, $periodo, $obs ?: null, usuario()['id']]);
        flash('ok', 'Consumo registrado: ' . litros($litrosCalc) . '.');
    }
    redirigir('consumo.php');
}

// Última lectura final de cada toma (para proponer la lectura inicial)
$ultimas = $db->query('SELECT id_toma, lectura_final FROM consumos c1
                       WHERE id_consumo = (SELECT MAX(id_consumo) FROM consumos c2 WHERE c2.id_toma = c1.id_toma)')
              ->fetchAll(PDO::FETCH_KEY_PAIR);

$registros = $db->query('SELECT c.*, t.nombre toma, u.nombre usuario FROM consumos c
                         LEFT JOIN tomas t ON t.id_toma = c.id_toma
                         LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario
                         ORDER BY c.fecha DESC, c.id_consumo DESC LIMIT 60')->fetchAll();

$titulo = 'Registrar consumo';
require __DIR__ . '/includes/header.php';
?>
<h1>Registrar consumo de agua</h1>
<div class="rejilla-form">
    <form method="post" class="card" id="formConsumo">
        <?= csrf_campo() ?>
        <label>Fecha <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
        <label>Toma de agua (medidor)
            <select name="id_toma" id="selToma" required>
                <?php foreach (tomas_activas() as $c): ?>
                    <option value="<?= $c['id_toma'] ?>"><?= e($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="fila-2">
            <label>Lectura inicial (L) <input type="number" step="0.01" min="0" name="lectura_inicial" id="ini" required></label>
            <label>Lectura final (L) <input type="number" step="0.01" min="0" name="lectura_final" id="fin" required></label>
        </div>
        <p class="calculado">Consumo calculado: <strong id="calc">—</strong></p>
        <label>Periodo
            <select name="periodo">
                <option value="diario">Diario</option>
                <option value="semanal">Semanal</option>
                <option value="mensual">Mensual</option>
            </select>
        </label>
        <label>Observaciones <textarea name="observaciones" rows="2" maxlength="255"></textarea></label>
        <button class="btn btn-bloque">Guardar consumo</button>
    </form>

    <div class="card">
        <h2>Registros recientes</h2>
        <div class="tabla-scroll">
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Toma</th><th>Inicial</th><th>Final</th><th>Consumo</th><th>Obs.</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($registros as $r): ?>
                <tr>
                    <td><?= fecha_mx($r['fecha']) ?></td>
                    <td><?= e($r['toma'] ?? '—') ?></td>
                    <td class="num"><?= number_format($r['lectura_inicial'], 0) ?></td>
                    <td class="num"><?= number_format($r['lectura_final'], 0) ?></td>
                    <td class="num"><strong><?= litros($r['litros']) ?></strong></td>
                    <td><?= e($r['observaciones'] ?? '') ?></td>
                    <td>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id_consumo'] ?>">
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
<script>
const ultimas = <?= json_encode($ultimas) ?>;
const sel = document.getElementById('selToma'), ini = document.getElementById('ini'), fin = document.getElementById('fin'), calc = document.getElementById('calc');
function proponer() { ini.value = ultimas[sel.value] ?? ''; recalcular(); }
function recalcular() {
    const d = parseFloat(fin.value) - parseFloat(ini.value);
    calc.textContent = isNaN(d) ? '—' : (d < 0 ? 'La lectura final es menor' : d.toLocaleString('es-MX') + ' L');
}
sel.addEventListener('change', proponer); ini.addEventListener('input', recalcular); fin.addEventListener('input', recalcular);
proponer();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
