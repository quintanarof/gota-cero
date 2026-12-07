<?php
/**
 * Fugas (HU-06, HU-07, HU-08, HU-18 / RF-09, RF-10, RF-11).
 * - Cualquier usuario con sesión puede REPORTAR una fuga (con foto, desde el celular).
 * - Solo master y admin pueden cambiar el estado o eliminar reportes.
 */
require_once __DIR__ . '/includes/app.php';
requiere_login();
$db = db();

const TIPOS_FUGA = ['Llave / grifo', 'WC / depósito', 'Tubería', 'Bebedero', 'Cisterna / tinaco', 'Riego / jardín', 'Otro'];
const ESTADOS = ['pendiente' => 'Pendiente', 'en_proceso' => 'En proceso', 'atendida' => 'Atendida'];
const MAX_FOTO = 900 * 1024; // la foto se reduce en el navegador antes de enviarse

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = post('accion');

    if ($accion === 'estado' && es_admin()) {
        $id = (int) post('id');
        $estado = post('estado');
        if (isset(ESTADOS[$estado])) {
            $db->prepare("UPDATE fugas SET estado = ?, fecha_atencion = IF(? = 'atendida', COALESCE(fecha_atencion, NOW()), NULL)
                          WHERE id_fuga = ?")->execute([$estado, $estado, $id]);
            flash('ok', "Fuga #$id marcada como " . ESTADOS[$estado] . '.');
        }
        redirigir('fugas.php');
    }

    if ($accion === 'eliminar' && es_admin()) {
        $id = (int) post('id');
        $db->prepare('DELETE FROM fugas WHERE id_fuga = ?')->execute([$id]);
        flash('ok', "Reporte #$id eliminado.");
        redirigir('fugas.php');
    }

    if ($accion === 'reportar') {
        $ubicacion = post('ubicacion');
        $tipo = post('tipo');
        $descripcion = post('descripcion');
        $prioridad = post('prioridad');
        $foto = null;
        $fotoTipo = null;
        $errores = [];

        if ($ubicacion === '' || $descripcion === '') {
            $errores[] = 'La ubicación y la descripción son obligatorias.';
        }
        if (!in_array($tipo, TIPOS_FUGA, true)) {
            $errores[] = 'Selecciona el tipo de fuga.';
        }
        if (!in_array($prioridad, ['baja', 'media', 'alta'], true)) {
            $errores[] = 'Selecciona la prioridad.';
        }
        if (!empty($_FILES['foto']['name'])) {
            $f = $_FILES['foto'];
            $permitidos = ['image/jpeg', 'image/png', 'image/webp'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $errores[] = 'No se pudo subir la fotografía.';
            } elseif ($f['size'] > MAX_FOTO) {
                $errores[] = 'La fotografía es demasiado grande.';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                if (!in_array($mime, $permitidos, true)) {
                    $errores[] = 'La fotografía debe ser JPG, PNG o WEBP.';
                } else {
                    $foto = file_get_contents($f['tmp_name']);
                    $fotoTipo = $mime;
                }
            }
        }

        if ($errores) {
            foreach ($errores as $err) {
                flash('error', $err);
            }
        } else {
            $st = $db->prepare('INSERT INTO fugas (ubicacion, tipo, descripcion, foto, foto_tipo, prioridad, estado, fecha_reporte, id_usuario)
                                VALUES (?, ?, ?, ?, ?, ?, \'pendiente\', NOW(), ?)');
            $st->bindValue(1, $ubicacion);
            $st->bindValue(2, $tipo);
            $st->bindValue(3, $descripcion);
            $st->bindValue(4, $foto, $foto === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
            $st->bindValue(5, $fotoTipo);
            $st->bindValue(6, $prioridad);
            $st->bindValue(7, usuario()['id'], PDO::PARAM_INT);
            $st->execute();
            $id = (int) $db->lastInsertId();
            // Criterio de aceptación HU-06: número de reporte + confirmación
            flash('ok', "Reporte de fuga #$id enviado el " . date('d/m/Y H:i') . '. Estado: Pendiente. ¡Gracias por avisar!');
        }
        redirigir('fugas.php');
    }
    redirigir('fugas.php');
}

// Filtro por estado
// Solo se aceptan valores de una lista fija; el valor viaja como parámetro (consulta preparada)
$filtro = get('estado', 'abiertas');
$parametros = [];
if (in_array($filtro, ['pendiente', 'en_proceso', 'atendida'], true)) {
    $where = 'WHERE f.estado = ?';
    $parametros[] = $filtro;
} elseif ($filtro === 'todas') {
    $where = '';
} else {
    $filtro = 'abiertas';
    $where = "WHERE f.estado <> 'atendida'";
}
$st = $db->prepare("SELECT f.id_fuga, f.ubicacion, f.tipo, f.descripcion, f.prioridad, f.estado, f.fecha_reporte,
                           f.fecha_atencion, (f.foto IS NOT NULL) tiene_foto, u.nombre usuario
                    FROM fugas f LEFT JOIN usuarios u ON u.id_usuario = f.id_usuario
                    $where
                    ORDER BY (f.estado = 'atendida'), FIELD(f.prioridad,'alta','media','baja'), f.fecha_reporte DESC
                    LIMIT 100");
$st->execute($parametros);
$fugas = $st->fetchAll();

// Zonas con más fugas (HU-18)
$zonas = $db->query('SELECT ubicacion, COUNT(*) n FROM fugas GROUP BY ubicacion ORDER BY n DESC LIMIT 5')->fetchAll();

$titulo = 'Fugas';
require __DIR__ . '/includes/header.php';
?>
<h1>Fugas</h1>
<div class="rejilla-form">
    <form method="post" enctype="multipart/form-data" class="card" id="reportar">
        <h2>Reportar una fuga</h2>
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="reportar">
        <label>Ubicación <input name="ubicacion" maxlength="150" placeholder="Ej. Sanitarios hombres, edificio A" required></label>
        <label>Tipo
            <select name="tipo" required>
                <?php foreach (TIPOS_FUGA as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>Descripción <textarea name="descripcion" rows="3" maxlength="1000" placeholder="¿Qué observas?" required></textarea></label>
        <label>Prioridad
            <select name="prioridad">
                <option value="baja">Baja (gotea)</option>
                <option value="media" selected>Media (chorro constante)</option>
                <option value="alta">Alta (mucha agua / inundación)</option>
            </select>
        </label>
        <label>Fotografía (opcional)
            <input type="file" name="foto" id="foto" accept="image/*" capture="environment">
        </label>
        <img id="vistaPrevia" class="vista-previa" alt="" hidden>
        <button class="btn btn-bloque">Enviar reporte</button>
    </form>

    <div>
        <div class="card">
            <div class="encabezado">
                <h2>Reportes</h2>
                <div class="filtros">
                    <?php foreach (['abiertas' => 'Abiertas', 'pendiente' => 'Pendientes', 'en_proceso' => 'En proceso', 'atendida' => 'Atendidas', 'todas' => 'Todas'] as $k => $v): ?>
                        <a href="?estado=<?= $k ?>" class="chip <?= $filtro === $k ? 'activo' : '' ?>"><?= $v ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if (!$fugas): ?><p class="tenue">No hay reportes con este filtro.</p><?php endif; ?>
            <?php foreach ($fugas as $f): ?>
                <article class="fuga">
                    <?php if ($f['tiene_foto']): ?>
                        <a href="foto.php?id=<?= $f['id_fuga'] ?>" target="_blank"><img src="foto.php?id=<?= $f['id_fuga'] ?>" alt="Foto de la fuga" loading="lazy"></a>
                    <?php endif; ?>
                    <div class="fuga-cuerpo">
                        <div class="fuga-titulo">
                            <strong>#<?= $f['id_fuga'] ?> · <?= e($f['ubicacion']) ?></strong>
                            <span class="etiqueta p-<?= $f['prioridad'] ?>"><?= ucfirst($f['prioridad']) ?></span>
                            <span class="etiqueta e-<?= $f['estado'] ?>"><?= ESTADOS[$f['estado']] ?></span>
                        </div>
                        <p><?= nl2br(e($f['descripcion'])) ?></p>
                        <small class="tenue"><?= e($f['tipo']) ?> · Reportó <?= e($f['usuario'] ?? 'usuario eliminado') ?> el <?= fecha_mx($f['fecha_reporte'], true) ?>
                            <?php if ($f['fecha_atencion']): ?> · Atendida el <?= fecha_mx($f['fecha_atencion'], true) ?><?php endif; ?></small>
                        <?php if (es_admin()): ?>
                            <div class="fuga-acciones">
                                <form method="post"><?= csrf_campo() ?>
                                    <input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $f['id_fuga'] ?>">
                                    <select name="estado" onchange="this.form.submit()">
                                        <?php foreach (ESTADOS as $k => $v): ?>
                                            <option value="<?= $k ?>" <?= $k === $f['estado'] ? 'selected' : '' ?>><?= $v ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                                <a class="btn btn-chico btn-secundario" href="mantenimiento.php?fuga=<?= $f['id_fuga'] ?>">+ Mantenimiento</a>
                                <form method="post"><?= csrf_campo() ?>
                                    <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $f['id_fuga'] ?>">
                                    <button class="btn-icono" data-confirmar="¿Eliminar el reporte #<?= $f['id_fuga'] ?>?" title="Eliminar">✕</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="card">
            <h2>Zonas con más reportes</h2>
            <ul class="lista-simple">
                <?php foreach ($zonas as $z): ?><li><?= e($z['ubicacion']) ?> <strong><?= $z['n'] ?></strong></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<script>
// Reduce la foto en el navegador (máx. 1280 px, JPEG) para que suba rápido desde el celular.
document.getElementById('foto').addEventListener('change', async function () {
    const archivo = this.files[0];
    const vista = document.getElementById('vistaPrevia');
    if (!archivo) { vista.hidden = true; return; }
    try {
        const img = await createImageBitmap(archivo);
        const escala = Math.min(1, 1280 / Math.max(img.width, img.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * escala);
        canvas.height = Math.round(img.height * escala);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.75));
        const dt = new DataTransfer();
        dt.items.add(new File([blob], 'fuga.jpg', { type: 'image/jpeg' }));
        this.files = dt.files;
        vista.src = URL.createObjectURL(blob);
        vista.hidden = false;
    } catch (e) {
        vista.hidden = true;
    }
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
