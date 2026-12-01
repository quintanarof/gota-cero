<?php
/**
 * Reportes mensuales y comparación de periodos (HU-12, HU-13, HU-14, HU-15, HU-19 / RF-15, RF-16, RF-17).
 * Todos los roles pueden consultarlo. Se puede imprimir o guardar como PDF desde el navegador.
 */
require_once __DIR__ . '/includes/app.php';
requiere_login();

function valida_mes(?string $m, string $defecto): string
{
    return ($m && preg_match('/^\d{4}-\d{2}$/', $m)) ? $m : $defecto;
}

$mes = valida_mes($_GET['mes'] ?? null, date('Y-m'));
$comparar = valida_mes($_GET['comparar'] ?? null, date('Y-m', strtotime($mes . '-01 -1 month')));
$alumnos = max(1, (int) config('alumnos', 1200));

/** Calcula los indicadores de un mes. */
function indicadores(string $periodo, int $alumnos): array
{
    $db = db();
    $ini = $periodo . '-01';
    $fin = date('Y-m-t', strtotime($ini));

    $st = $db->prepare('SELECT COALESCE(SUM(litros),0) total, COUNT(DISTINCT fecha) dias FROM consumos WHERE fecha BETWEEN ? AND ?');
    $st->execute([$ini, $fin]);
    $c = $st->fetch();

    // Consumo de cada toma de agua
    $st = $db->prepare('SELECT t.nombre, COALESCE(SUM(c.litros),0) litros FROM tomas t
                        LEFT JOIN consumos c ON c.id_toma = t.id_toma AND c.fecha BETWEEN ? AND ?
                        GROUP BY t.id_toma, t.nombre ORDER BY t.nombre');
    $st->execute([$ini, $fin]);
    $tomas = $st->fetchAll();

    $st = $db->prepare("SELECT COUNT(*) n, SUM(estado = 'atendida') atendidas,
                               AVG(CASE WHEN estado = 'atendida' THEN TIMESTAMPDIFF(HOUR, fecha_reporte, fecha_atencion) END) horas
                        FROM fugas WHERE DATE(fecha_reporte) BETWEEN ? AND ?");
    $st->execute([$ini, $fin]);
    $f = $st->fetch();

    $st = $db->prepare('SELECT COALESCE(SUM(costo),0) FROM mantenimientos WHERE fecha BETWEEN ? AND ?');
    $st->execute([$ini, $fin]);
    $mant = (float) $st->fetchColumn();

    $promDia = $c['dias'] > 0 ? $c['total'] / $c['dias'] : 0;
    $datos = [
        'Consumo total'            => [(float) $c['total'], 'L'],
        'Días con registro'        => [(int) $c['dias'], ''],
        'Consumo promedio diario'  => [$promDia, 'L'],
        'Litros por alumno al día' => [$promDia / $alumnos, 'L1'],
    ];
    foreach ($tomas as $t) {
        $datos['Consumo ' . $t['nombre']] = [(float) $t['litros'], 'L'];
    }
    return $datos + [
        'Fugas reportadas'         => [(int) $f['n'], ''],
        'Fugas atendidas'          => [(int) $f['atendidas'], ''],
        'Tiempo promedio de atención' => [$f['horas'] !== null ? (float) $f['horas'] : null, 'h'],
        'Gasto en mantenimiento'   => [$mant, '$'],
    ];
}

function formato($valor, string $tipo): string
{
    if ($valor === null) {
        return '—';
    }
    return match ($tipo) {
        'L' => litros($valor),
        'L1' => number_format($valor, 1) . ' L',
        '$' => dinero($valor),
        'h' => round($valor) . ' h',
        default => number_format($valor),
    };
}

$a = indicadores($mes, $alumnos);
$b = indicadores($comparar, $alumnos);

// Impacto: agua ahorrada respecto al mes con el que se compara
$ahorro = $b['Consumo total'][0] - $a['Consumo total'][0];

$porDia = db()->prepare('SELECT fecha, SUM(litros) total FROM consumos WHERE DATE_FORMAT(fecha, \'%Y-%m\') = ? GROUP BY fecha ORDER BY fecha');
$porDia->execute([$mes]);
$serieA = $porDia->fetchAll();
$porDia->execute([$comparar]);
$serieB = $porDia->fetchAll();

$titulo = 'Reportes';
require __DIR__ . '/includes/header.php';
?>
<div class="encabezado">
    <h1>Reporte mensual</h1>
    <button class="btn btn-secundario no-imprimir" onclick="window.print()">Imprimir / PDF</button>
</div>

<form class="card filtros-reporte no-imprimir" method="get">
    <label>Mes del reporte <input type="month" name="mes" value="<?= e($mes) ?>"></label>
    <label>Comparar con <input type="month" name="comparar" value="<?= e($comparar) ?>"></label>
    <button class="btn">Ver</button>
</form>

<div class="card">
    <h2><?= ucfirst(strftime_es($mes)) ?> vs. <?= strftime_es($comparar) ?></h2>
    <div class="tabla-scroll">
    <table class="tabla">
        <thead><tr><th>Indicador</th><th><?= ucfirst(strftime_es($comparar)) ?></th><th><?= ucfirst(strftime_es($mes)) ?></th><th>Variación</th></tr></thead>
        <tbody>
        <?php foreach ($a as $nombre => [$valor, $tipo]):
            $antes = $b[$nombre][0] ?? null;
            $var = ($antes && $valor !== null && $nombre !== 'Días con registro')
                ? ($valor - $antes) / $antes * 100 : null;
            // Para la mayoría de indicadores bajar es bueno; para "fugas atendidas" subir es bueno
            $bueno = $var !== null && (($nombre === 'Fugas atendidas') ? $var >= 0 : $var <= 0); ?>
            <tr>
                <td><?= $nombre ?></td>
                <td class="num"><?= formato($antes, $tipo) ?></td>
                <td class="num"><strong><?= formato($valor, $tipo) ?></strong></td>
                <td class="num"><?php if ($var !== null): ?>
                    <span class="<?= $bueno ? 'texto-ok' : 'texto-mal' ?>"><?= $var > 0 ? '▲' : ($var < 0 ? '▼' : '') ?> <?= number_format(abs($var), 1) ?>%</span>
                <?php else: ?>—<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<section class="kpis">
    <div class="kpi"><span>Agua <?= $ahorro >= 0 ? 'ahorrada' : 'consumida de más' ?> vs. <?= strftime_es($comparar) ?></span>
        <strong class="<?= $ahorro >= 0 ? 'texto-ok' : 'texto-mal' ?>"><?= litros(abs($ahorro)) ?></strong>
        <small>≈ <?= number_format(abs($ahorro) / 1000, 1) ?> m³ de agua</small></div>
    <div class="kpi"><span>Litros por alumno al día</span>
        <strong><?= formato($a['Litros por alumno al día'][0], 'L1') ?></strong>
        <small>Antes: <?= formato($b['Litros por alumno al día'][0], 'L1') ?></small></div>
    <div class="kpi"><span>Fugas atendidas</span>
        <strong><?= $a['Fugas atendidas'][0] ?> / <?= $a['Fugas reportadas'][0] ?></strong>
        <small>Reportadas en <?= strftime_es($mes) ?></small></div>
</section>

<div class="card">
    <h2>Consumo diario: comparación</h2>
    <canvas id="gComp" height="110"></canvas>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
const A = <?= json_encode($serieA) ?>, B = <?= json_encode($serieB) ?>;
const dias = Array.from({ length: 31 }, (_, i) => i + 1);
const mapa = s => dias.map(d => { const r = s.find(x => +x.fecha.slice(8, 10) === d); return r ? +r.total : null; });
new Chart(document.getElementById('gComp'), {
    type: 'line',
    data: {
        labels: dias,
        datasets: [
            { label: <?= json_encode(ucfirst(strftime_es($mes))) ?>, data: mapa(A), borderColor: '#a6192e', backgroundColor: '#a6192e', spanGaps: true, tension: .25 },
            { label: <?= json_encode(ucfirst(strftime_es($comparar))) ?>, data: mapa(B), borderColor: '#e88a99', backgroundColor: '#e88a99', borderDash: [5, 4], spanGaps: true, tension: .25 }
        ]
    },
    options: { scales: { y: { beginAtZero: true }, x: { title: { display: true, text: 'Día del mes' } } } }
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
