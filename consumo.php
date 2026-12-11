<?php
/**
 * Registro de consumo de agua (HU-03, RF-05, RF-06). Solo master y admin.
 * Al guardar un consumo, los litros se descuentan del nivel de la cisterna elegida:
 * se crea una lectura automática con el nuevo nivel (nivel anterior − litros).
 */
require_once __DIR__ . '/includes/app.php';
requiere_rol('master', 'admin');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (post('accion') === 'eliminar') {
        $id = (int) post('id');
        // Se borra también la lectura automática que generó (el nivel regresa al anterior)
        $db->prepare('DELETE FROM lecturas WHERE id_consumo = ?')->execute([$id]);
        $db->prepare('DELETE FROM consumos WHERE id_consumo = ?')->execute([$id]);
        flash('ok', 'Registro eliminado. Si había descontado agua de una cisterna, el nivel regresó al anterior.');
        redirigir('consumo.php');
    }

    $fecha = post('fecha');
    $toma = (int) post('id_toma') ?: null;
    $idCisterna = (int) post('id_cisterna');
    $ini = (float) post('lectura_inicial');
    $fin = (float) post('lectura_final');
    $periodo = post('periodo');
    $obs = post('observaciones');

    $st = $db->prepare("SELECT * FROM cisternas WHERE id_cisterna = ? AND estado = 'activa'");
    $st->execute([$idCisterna]);
    $cisterna = $st->fetch();

    $errores = [];
    if (!$cisterna) {
        $errores[] = 'Elige la cisterna de la que salió el agua.';
    }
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
    } else {
        // Evita errores de dedo (ej. 7,400,000 en lugar de 740,000) que arruinan indicadores y gráficas
        $maximo = ['diario' => 200000, 'semanal' => 1000000, 'mensual' => 4000000][$periodo];
        if ($fin - $ini > $maximo) {
            $errores[] = 'El consumo calculado (' . litros($fin - $ini) . ') es demasiado grande para un periodo '
                . $periodo . ' (máximo ' . litros($maximo) . '). Revisa las lecturas del medidor.';
        }
    }

    if ($errores) {
        foreach ($errores as $err) {
            flash('error', $err);
        }
    } else {
        $litrosCalc = $fin - $ini; // RF-06: consumo calculado del periodo

        // Nivel actual de la cisterna = su última lectura
        $st = $db->prepare('SELECT nivel_litros FROM lecturas WHERE id_cisterna = ? ORDER BY fecha DESC, id_lectura DESC LIMIT 1');
        $st->execute([$idCisterna]);
        $nivelAntes = $st->fetchColumn();

        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO consumos (fecha, id_toma, id_cisterna, lectura_inicial, lectura_final, litros, periodo, observaciones, id_usuario)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$fecha, $toma, $idCisterna, $ini, $fin, $litrosCalc, $periodo, $obs ?: null, usuario()['id']]);
            $idConsumo = (int) $db->lastInsertId();

            if ($nivelAntes !== false) {
                $nivelDespues = (int) max(0, round($nivelAntes - $litrosCalc));
                $st = $db->prepare('SELECT nombre FROM tomas WHERE id_toma = ?');
                $st->execute([$toma]);
                $nombreToma = $st->fetchColumn() ?: 'toma';
                $db->prepare('INSERT INTO lecturas (id_cisterna, fecha, nivel_litros, observaciones, id_usuario, id_consumo)
                              VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$idCisterna, date('Y-m-d H:i:s'), $nivelDespues,
                               'Automático: consumo #' . $idConsumo . ' (' . $nombreToma . ', ' . litros($litrosCalc) . ')',
                               usuario()['id'], $idConsumo]);
            }
            $db->commit();
        } catch (Throwable $ex) {
            $db->rollBack();
            throw $ex;
        }

        flash('ok', 'Consumo registrado: ' . litros($litrosCalc) . '.');
        if ($nivelAntes === false) {
            flash('aviso', $cisterna['nombre'] . ' no tiene ningún nivel registrado, así que no se pudo descontar. Registra primero su nivel en "Niveles".');
        } else {
            $pct = $nivelDespues / $cisterna['capacidad_litros'] * 100;
            flash('info', sprintf('%s bajó de %s a %s (%.0f%%).', $cisterna['nombre'], litros($nivelAntes), litros($nivelDespues), $pct));
            if ($litrosCalc > $nivelAntes) {
                flash('aviso', 'El consumo es mayor que el agua que había en ' . $cisterna['nombre'] . '; el nivel quedó en 0 L. Revisa los datos o registra el nivel real.');
            } elseif ($pct < (float) config('nivel_alerta', 25)) {
                flash('error', 'Alerta: el nivel de ' . $cisterna['nombre'] . ' está por debajo del mínimo.');
            }
        }
    }
    redirigir('consumo.php');
}

// Cisterna predeterminada de cada toma y nivel actual de cada cisterna (para el formulario)
$cisternaDeToma = $db->query('SELECT id_toma, id_cisterna FROM tomas')->fetchAll(PDO::FETCH_KEY_PAIR);
$cisternasForm = $db->query("SELECT c.id_cisterna, c.nombre, c.capacidad_litros,
        (SELECT l.nivel_litros FROM lecturas l WHERE l.id_cisterna = c.id_cisterna ORDER BY l.fecha DESC, l.id_lectura DESC LIMIT 1) nivel
    FROM cisternas c WHERE c.estado = 'activa' ORDER BY c.nombre")->fetchAll();

// Última lectura final de cada toma (para proponer la lectura inicial)
$ultimas = $db->query('SELECT id_toma, lectura_final FROM consumos c1
                       WHERE id_consumo = (SELECT MAX(id_consumo) FROM consumos c2 WHERE c2.id_toma = c1.id_toma)')
              ->fetchAll(PDO::FETCH_KEY_PAIR);

$registros = $db->query('SELECT c.*, t.nombre toma, ci.nombre cisterna, u.nombre usuario FROM consumos c
                         LEFT JOIN tomas t ON t.id_toma = c.id_toma
                         LEFT JOIN cisternas ci ON ci.id_cisterna = c.id_cisterna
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
        <label>Cisterna de la que salió el agua
            <select name="id_cisterna" id="selCisterna" required>
                <?php foreach ($cisternasForm as $c): ?>
                    <option value="<?= $c['id_cisterna'] ?>"><?= e($c['nombre']) ?> (ahora: <?= $c['nivel'] !== null ? litros($c['nivel']) : 'sin nivel' ?>)</option>
                <?php endforeach; ?>
            </select>
            <small>Los litros del consumo se restarán del nivel de esta cisterna.</small>
        </label>
        <div class="fila-2">
            <label>Lectura inicial (L) <input type="number" step="0.01" min="0" name="lectura_inicial" id="ini" required></label>
            <label>Lectura final (L) <input type="number" step="0.01" min="0" name="lectura_final" id="fin" required></label>
        </div>
        <p class="calculado">Consumo calculado: <strong id="calc">—</strong><br><span id="efecto" class="tenue"></span></p>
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
            <thead><tr><th>Fecha</th><th>Toma</th><th>Cisterna</th><th>Inicial</th><th>Final</th><th>Consumo</th><th>Obs.</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($registros as $r): ?>
                <tr>
                    <td><?= fecha_mx($r['fecha']) ?></td>
                    <td><?= e($r['toma'] ?? '—') ?></td>
                    <td><?= e($r['cisterna'] ?? '—') ?></td>
                    <td class="num"><?= number_format($r['lectura_inicial'], 0) ?></td>
                    <td class="num"><?= number_format($r['lectura_final'], 0) ?></td>
                    <td class="num"><strong><?= litros($r['litros']) ?></strong></td>
                    <td><?= e($r['observaciones'] ?? '') ?></td>
                    <td>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $r['id_consumo'] ?>">
                            <button class="btn-icono" data-confirmar="¿Eliminar este consumo? Si descontó agua de una cisterna, el nivel regresará al anterior." title="Eliminar">✕</button>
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
const cisternaDeToma = <?= json_encode($cisternaDeToma) ?>;
const cisternas = <?= json_encode(array_column($cisternasForm, null, 'id_cisterna')) ?>;
const sel = document.getElementById('selToma'), selC = document.getElementById('selCisterna'),
      ini = document.getElementById('ini'), fin = document.getElementById('fin'),
      calc = document.getElementById('calc'), efecto = document.getElementById('efecto');
const L = n => Math.round(n).toLocaleString('es-MX') + ' L';
function proponer() {
    ini.value = ultimas[sel.value] ?? '';
    if (cisternaDeToma[sel.value]) selC.value = cisternaDeToma[sel.value];
    recalcular();
}
function recalcular() {
    const d = parseFloat(fin.value) - parseFloat(ini.value);
    calc.textContent = isNaN(d) ? '—' : (d < 0 ? 'La lectura final es menor' : L(d));
    // Vista previa del efecto en la cisterna
    const c = cisternas[selC.value];
    if (!c || isNaN(d) || d < 0) { efecto.textContent = ''; return; }
    if (c.nivel === null) { efecto.textContent = c.nombre + ' no tiene nivel registrado: no se descontará.'; return; }
    const despues = Math.max(0, c.nivel - d);
    efecto.textContent = c.nombre + ': ' + L(c.nivel) + ' → ' + L(despues) + ' (' + Math.round(despues / c.capacidad_litros * 100) + '%)';
}
sel.addEventListener('change', proponer); selC.addEventListener('change', recalcular);
ini.addEventListener('input', recalcular); fin.addEventListener('input', recalcular);
proponer();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
