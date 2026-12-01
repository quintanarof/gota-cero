<?php
/** Encabezado y menú. Requiere $titulo definido antes de incluirlo. */
$u = usuario();
$actual = basename($_SERVER['SCRIPT_NAME']);

$menu = [['index.php', 'Inicio']];
if ($u) {
    if (es_admin()) {
        $menu[] = ['consumo.php', 'Consumo'];
        $menu[] = ['lecturas.php', 'Niveles'];
    }
    $menu[] = ['fugas.php', 'Fugas'];
    if (es_admin()) {
        $menu[] = ['mantenimiento.php', 'Mantenimiento'];
        $menu[] = ['cisternas.php', 'Cisternas y tomas'];
    }
    $menu[] = ['reportes.php', 'Reportes'];
    if (es_master()) {
        $menu[] = ['usuarios.php', 'Usuarios'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#a6192e">
    <title><?= $actual === 'index.php' ? 'Gota Cero' : e($titulo ?? '') . ' · Gota Cero' ?></title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><path fill='%23a6192e' d='M50 5s-30 34-30 53a30 30 0 0 0 60 0C80 39 50 5 50 5z'/></svg>">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php if ($u): ?>
<header class="topbar">
    <a class="marca" href="index.php"><?= gota_svg() ?> Gota Cero <small>CBTIS 166</small></a>
    <input type="checkbox" id="menu-toggle" hidden>
    <label for="menu-toggle" class="hamburguesa" aria-label="Abrir menú">☰</label>
    <nav class="menu">
        <?php foreach ($menu as [$archivo, $texto]): ?>
            <a href="<?= $archivo ?>" class="<?= $actual === $archivo ? 'activo' : '' ?>"><?= $texto ?></a>
        <?php endforeach; ?>
        <span class="separador"></span>
        <a href="perfil.php" class="<?= $actual === 'perfil.php' ? 'activo' : '' ?>" title="Mi cuenta">
            <?= e(explode(' ', $u['nombre'])[0]) ?> <small class="rol rol-<?= e($u['rol']) ?>"><?= ROLES[$u['rol']] ?></small>
        </a>
        <a href="logout.php" class="salir">Salir</a>
    </nav>
</header>
<?php endif; ?>
<main class="contenedor">
<?php foreach ($_SESSION['flash'] ?? [] as [$tipo, $msg]): ?>
    <div class="aviso aviso-<?= e($tipo) ?>"><?= e($msg) ?></div>
<?php endforeach; unset($_SESSION['flash']); ?>
