<?php
/** Dashboard / cuadro de mando: indicadores, alertas y gráficas. Lo ven todos los roles. */
require_once __DIR__ . '/includes/app.php';
requiere_login();

$db = db();
$alumnos = max(1, (int) config('alumnos', 1200));
$umbral = (float) config('nivel_alerta', 25);
$factor = (float) config('factor_anormal', 1.4);
$mesActual = date('Y-m');
$inicioMes = date('Y-m-01');

// Nivel actual de cada cisterna (última lectura)
$cisternas = $db->query("
    SELECT c.id_cisterna, c.nombre, c.ubicacion, c.capacidad_litros,
           (SELECT l.nivel_litros FROM lecturas l WHERE l.id_cisterna = c.id_cisterna
             ORDER BY l.fecha DESC, l.id_lectura DESC LIMIT 1) AS nivel,
           (SELECT l.fecha FROM lecturas l WHERE l.id_cisterna = c.id_cisterna
             ORDER BY l.fecha DESC, l.id_lectura DESC LIMIT 1) AS fecha_nivel
    FROM cisternas c WHERE c.estado = 'activa' ORDER BY c.nombre")->fetchAll();

// Consumo
$ultimoDia = $db->query('SELECT MAX(fecha) FROM consumos')->fetchColumn();
$consumoHoy = (float) $db->query('SELECT COALESCE(SUM(litros),0) FROM consumos WHERE fecha = CURDATE()')->fetchColumn();
$st = $db->prepare('SELECT COALESCE(SUM(litros),0) FROM consumos WHERE fecha >= ?');
$st->execute([$inicioMes]);
$consumoMes = (float) $st->fetchColumn();

// Promedio diario de los últimos 30 días (solo días con registro)
$prom30 = (float) $db->query("
    SELECT COALESCE(AVG(t.total),0) FROM (
        SELECT fecha, SUM(litros) total FROM consumos
        WHERE fecha >= CURDATE() - INTERVAL 30 DAY GROUP BY fecha) t")->fetchColumn();
$porAlumno = $prom30 / $alumnos;

// Consumo del mes anterior (mismo número de días) para comparar
$st = $db->prepare('SELECT COALESCE(SUM(litros),0) FROM consumos WHERE fecha >= ? AND fecha <= ?');
$st->execute([date('Y-m-01', strtotime('first day of last month')), date('Y-m-d', strtotime('-1 month'))]);
$consumoMesAnterior = (float) $st->fetchColumn();

// Consumo por toma en el mes
$st = $db->prepare("SELECT t.nombre, COALESCE(SUM(c.litros),0) litros FROM tomas t
                    LEFT JOIN consumos c ON c.id_toma = t.id_toma AND c.fecha >= ?
                    WHERE t.estado = 'activa' GROUP BY t.id_toma, t.nombre ORDER BY t.nombre");
$st->execute([$inicioMes]);
$porToma = $st->fetchAll();

// Fugas
$fugasAbiertas = (int) $db->query("SELECT COUNT(*) FROM fugas WHERE estado <> 'atendida'")->fetchColumn();
$horasAtencion = $db->query("SELECT AVG(TIMESTAMPDIFF(HOUR, fecha_reporte, fecha_atencion)) FROM fugas WHERE estado = 'atendida'")->fetchColumn();

// ---------- Alertas (HU-09 y HU-10) ----------
$alertas = [];
foreach ($cisternas as $c) {
    if ($c['nivel'] === null) {
        continue;
    }
    $pct = $c['nivel'] / $c['capacidad_litros'] * 100;
    if ($pct < $umbral) {
        $alertas[] = ['error', sprintf('Nivel bajo en %s: %.0f%% (%s). Revisa el suministro de las tomas.', $c['nombre'], $pct, litros($c['nivel']))];
    }
}
// Consumo anormal: algún día de los últimos 7 superó (promedio de los 30 días previos x factor).
// Se comparan días hábiles con días hábiles y fines de semana con fines de semana.
// Una sola consulta trae los totales diarios de 37 días y el cálculo se hace en PHP.
$totales = $db->query("SELECT fecha, SUM(litros) total FROM consumos
                       WHERE fecha >= CURDATE() - INTERVAL 37 DAY GROUP BY fecha")->fetchAll(PDO::FETCH_KEY_PAIR);
$finDeSemana = fn(string $f): bool => date('N', strtotime($f)) >= 6;
$hace7 = date('Y-m-d', strtotime('-7 days'));
foreach ($totales as $fecha => $total) {
    if ($fecha < $hace7) {
        continue;
    }
    $previos = [];
    foreach ($totales as $f2 => $t2) {
        if ($f2 < $fecha && $f2 >= date('Y-m-d', strtotime("$fecha -30 days")) && $finDeSemana($f2) === $finDeSemana($fecha)) {
            $previos[] = (float) $t2;
        }
    }
    $promPrevio = $previos ? array_sum($previos) / count($previos) : 0;
    if ($promPrevio > 0 && $total > $promPrevio * $factor) {
        $alertas[] = ['aviso', sprintf('Consumo anormal el %s: %s (%.0f%% arriba del promedio). Revisa posibles fugas.',
            fecha_mx($fecha), litros($total), ($total / $promPrevio - 1) * 100)];
    }
}
if ($fugasAbiertas > 0) {
    $alertas[] = ['info', "Hay $fugasAbiertas fuga(s) sin atender."];
}

// ---------- Datos para gráficas ----------
ksort($totales);
$serieDiaria = [];
foreach ($totales as $fecha => $total) {
    if ($fecha >= date('Y-m-d', strtotime('-29 days'))) {
        $serieDiaria[] = ['fecha' => $fecha, 'total' => $total];
    }
}
$serieMensual = array_reverse($db->query("SELECT DATE_FORMAT(fecha,'%Y-%m') mes, SUM(litros) litros FROM consumos
                                          GROUP BY mes ORDER BY mes DESC LIMIT 6")->fetchAll());
$variacion = $consumoMesAnterior > 0 ? ($consumoMes / $consumoMesAnterior - 1) * 100 : null;

$ultimasFugas = $db->query("SELECT id_fuga, ubicacion, prioridad, estado, fecha_reporte FROM fugas
                            WHERE estado <> 'atendida' ORDER BY FIELD(prioridad,'alta','media','baja'), fecha_reporte LIMIT 5")->fetchAll();

$recomendaciones = [
    'Reporta de inmediato cualquier llave que gotee: una gota por segundo desperdicia más de 30 litros al día.',
    'Cierra la llave mientras te enjabonas las manos.',
    'Usa el bebedero solo para tomar agua, no para jugar.',
    'Riega los jardines temprano o al atardecer para reducir la evaporación.',
    'Revisa que los depósitos de los sanitarios no se queden corriendo.',
];

$titulo = 'Inicio';
require __DIR__ . '/includes/header.php';
?>
<?php
$hora = (int) date('G');
$saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
?>
<section class="hero">
    <div>
        <div class="hero-saludo"><?= $saludo ?></div>
        <h1><?= e(explode(' ', usuario()['nombre'])[0]) ?>, cuidemos cada gota</h1>
        <p>Resumen del agua del plantel al <?= fecha_mx(date('Y-m-d H:i'), true) ?>.</p>
        <div class="acciones">
            <a class="btn btn-blanco" href="fugas.php#reportar"><?= icono('fugas') ?> Reportar fuga</a>
            <?php if (es_admin()): ?>
                <a class="btn btn-contorno" href="consumo.php"><?= icono('mas') ?> Consumo</a>
                <a class="btn btn-contorno" href="lecturas.php"><?= icono('mas') ?> Nivel</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="hero-dato">
        <span>Consumo de hoy</span>
        <strong><?= litros($consumoHoy) ?></strong>
        <small><?= $ultimoDia && $ultimoDia !== date('Y-m-d') ? 'Último registro: ' . fecha_mx($ultimoDia) : 'Registros de hoy' ?></small>
    </div>
</section>

<?php if ($alertas): ?>
<section class="alertas">
    <?php foreach ($alertas as [$tipo, $texto]): ?>
        <div class="aviso aviso-<?= $tipo ?>"><?= e($texto) ?></div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="kpis">
    <div class="kpi"><div class="kpi-ico"><?= icono('tendencia') ?></div><span>Consumo del mes</span><strong><?= litros($consumoMes) ?></strong>
        <small><?php if ($variacion !== null): ?><span class="<?= $variacion <= 0 ? 'texto-ok' : 'texto-mal' ?>"><?= $variacion <= 0 ? '▼' : '▲' ?> <?= number_format(abs($variacion), 1) ?>%</span> vs. mismo periodo del mes pasado<?php else: ?>Sin datos del mes pasado<?php endif; ?></small></div>
    <div class="kpi"><div class="kpi-ico"><?= icono('alumno') ?></div><span>Litros por alumno / día</span><strong><?= number_format($porAlumno, 1) ?> L</strong>
        <small>Promedio 30 días · <?= number_format($alumnos) ?> alumnos</small></div>
    <div class="kpi"><div class="kpi-ico"><?= icono('fugas') ?></div><span>Fugas sin atender</span><strong><?= $fugasAbiertas ?></strong>
        <small>Atención promedio: <?= $horasAtencion !== null ? round($horasAtencion) . ' h' : '—' ?></small></div>
    <div class="kpi"><div class="kpi-ico"><?= icono('cisternas') ?></div><span>Agua almacenada</span>
        <?php $totalNivel = array_sum(array_map(fn($c) => (int) $c['nivel'], $cisternas));
              $totalCap = array_sum(array_map(fn($c) => (int) $c['capacidad_litros'], $cisternas)); ?>
        <strong><?= litros($totalNivel) ?></strong>
        <small><?= $totalCap ? round($totalNivel / $totalCap * 100) . '% de la capacidad total' : 'Sin cisternas' ?></small></div>
</section>

<section class="rejilla-cisternas">
    <?php foreach ($cisternas as $c):
        $pct = $c['nivel'] !== null ? min(100, $c['nivel'] / $c['capacidad_litros'] * 100) : 0;
        $clase = $pct < $umbral ? 'bajo' : ($pct < 50 ? 'medio' : 'alto');
        $textoEstado = ['bajo' => 'Nivel bajo', 'medio' => 'Nivel medio', 'alto' => 'Nivel adecuado'][$clase]; ?>
        <div class="card cisterna">
            <div class="anillo <?= $clase ?>" style="--pct: <?= round($pct) ?>"><b><?= round($pct) ?>%<small>NIVEL</small></b></div>
            <div>
                <h3><?= e($c['nombre']) ?></h3>
                <p class="tenue"><?= e($c['ubicacion']) ?></p>
                <p><strong><?= $c['nivel'] !== null ? litros($c['nivel']) : 'Sin lecturas' ?></strong> de <?= litros($c['capacidad_litros']) ?></p>
                <small class="tenue">Última lectura: <?= fecha_mx($c['fecha_nivel'], true) ?></small><br>
                <span class="estado-cisterna"><?= $textoEstado ?></span>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$cisternas): ?>
        <div class="card">No hay cisternas registradas.<?= es_admin() ? ' <a href="cisternas.php">Registrar una</a>.' : '' ?></div>
    <?php endif; ?>
</section>

<section class="rejilla-2">
    <div class="card"><h2>Consumo diario (últimos 30 días)</h2><canvas id="gDiaria" height="220"></canvas></div>
    <div class="card"><h2>Consumo por toma (<?= strftime_es($mesActual) ?>)</h2><canvas id="gTomas" height="220"></canvas></div>
</section>

<section class="rejilla-2">
    <div class="card"><h2>Consumo por mes</h2><canvas id="gMensual" height="220"></canvas></div>
    <div class="card">
        <h2>Fugas pendientes</h2>
        <?php if ($ultimasFugas): ?>
        <table class="tabla">
            <thead><tr><th>#</th><th>Ubicación</th><th>Prioridad</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($ultimasFugas as $f): ?>
                <tr><td><?= $f['id_fuga'] ?></td><td><?= e($f['ubicacion']) ?></td>
                    <td><span class="etiqueta p-<?= $f['prioridad'] ?>"><?= ucfirst($f['prioridad']) ?></span></td>
                    <td><span class="etiqueta e-<?= $f['estado'] ?>"><?= ucfirst(str_replace('_', ' ', $f['estado'])) ?></span></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="tenue">No hay fugas pendientes.</p><?php endif; ?>
        <a class="ver-mas" href="fugas.php">Ver todas las fugas →</a>
    </div>
</section>

<section>
    <div class="card">
        <h2>Recomendaciones de ahorro</h2>
        <ul class="lista-tips">
            <?php foreach ($recomendaciones as $r): ?><li><?= gota_svg() ?> <?= e($r) ?></li><?php endforeach; ?>
        </ul>
    </div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
const diaria = <?= json_encode($serieDiaria) ?>;
const mensual = <?= json_encode($serieMensual) ?>;
const porToma = <?= json_encode($porToma) ?>;
const ROJO = '#a6192e', ROJO_CLARO = '#d9485f', GRIS = '#5c0f1b';
Chart.defaults.font.family = 'Poppins, system-ui, sans-serif';
Chart.defaults.color = '#8a6b71';
Chart.defaults.scale.grid.color = '#f3e6e9';
new Chart(document.getElementById('gDiaria'), {
    type: 'bar',
    data: {
        labels: diaria.map(d => d.fecha.slice(8, 10) + '/' + d.fecha.slice(5, 7)),
        datasets: [{ label: 'Litros', data: diaria.map(d => +d.total), backgroundColor: ROJO, borderRadius: 4 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
new Chart(document.getElementById('gTomas'), {
    type: 'doughnut',
    data: {
        labels: porToma.map(t => t.nombre),
        datasets: [{ data: porToma.map(t => +t.litros), backgroundColor: [ROJO, ROJO_CLARO, GRIS, '#f2a1ad', '#e0233d'], borderColor: '#fff', borderWidth: 2 }]
    },
    options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: c => ' ' + c.label + ': ' + c.parsed.toLocaleString('es-MX') + ' L' } } } }
});
new Chart(document.getElementById('gMensual'), {
    type: 'bar',
    data: {
        labels: mensual.map(m => m.mes),
        datasets: [{ label: 'Litros consumidos', data: mensual.map(m => +m.litros), backgroundColor: ROJO_CLARO, borderRadius: 4 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
