<?php
/** Encabezado y menú lateral. Requiere $titulo definido antes de incluirlo. */
$u = usuario();
$actual = basename($_SERVER['SCRIPT_NAME']);

// [archivo, texto, ícono]
$menu = [['index.php', 'Inicio', 'inicio']];
if ($u) {
    if (es_admin()) {
        $menu[] = ['consumo.php', 'Consumo', 'consumo'];
        $menu[] = ['lecturas.php', 'Niveles', 'niveles'];
    }
    $menu[] = ['fugas.php', 'Fugas', 'fugas'];
    if (es_admin()) {
        $menu[] = ['mantenimiento.php', 'Mantenimiento', 'mantenimiento'];
        $menu[] = ['cisternas.php', 'Cisternas y tomas', 'cisternas'];
    }
    $menu[] = ['reportes.php', 'Reportes', 'reportes'];
    if (es_master()) {
        $menu[] = ['usuarios.php', 'Usuarios', 'usuarios'];
    }
}
$inicial = $u ? mb_strtoupper(mb_substr($u['nombre'], 0, 1)) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#7a1022">
    <title><?= $actual === 'index.php' ? 'Gota Cero' : e($titulo ?? '') . ' · Gota Cero' ?></title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><path fill='%23a6192e' d='M50 5s-30 34-30 53a30 30 0 0 0 60 0C80 39 50 5 50 5z'/></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="assets/css/estilos.css?v=<?= filemtime(__DIR__ . '/../assets/css/estilos.css') ?>">
</head>
<body class="<?= $u ? 'con-sesion' : 'sin-sesion' ?>">
<?php if ($u): ?>
<input type="checkbox" id="menu-toggle" hidden>
<aside class="lateral">
    <a class="marca" href="index.php">
        <span class="marca-gota"><?= gota_svg() ?></span>
        <span class="marca-texto">Gota Cero<small>CBTIS 166</small></span>
    </a>
    <nav class="menu">
        <span class="menu-titulo">Menú</span>
        <?php foreach ($menu as [$archivo, $texto, $ico]): ?>
            <a href="<?= $archivo ?>" class="<?= $actual === $archivo ? 'activo' : '' ?>"><?= icono($ico) ?><span><?= $texto ?></span></a>
        <?php endforeach; ?>
    </nav>
    <div class="lateral-pie">
        <a href="perfil.php" class="usuario-chip <?= $actual === 'perfil.php' ? 'activo' : '' ?>" title="Mi cuenta">
            <span class="avatar"><?= e($inicial) ?></span>
            <span class="usuario-datos"><strong><?= e(explode(' ', $u['nombre'])[0]) ?></strong><small><?= ROLES[$u['rol']] ?></small></span>
        </a>
        <a href="logout.php" class="salir" title="Cerrar sesión"><?= icono('salir') ?><span>Salir</span></a>
    </div>
</aside>
<label for="menu-toggle" class="velo" aria-hidden="true"></label>
<div class="principal">
    <header class="barra-sup">
        <label for="menu-toggle" class="hamburguesa" aria-label="Abrir menú"><?= icono('menu') ?></label>
        <div class="barra-titulo"><?= e($titulo ?? '') ?></div>
        <div class="barra-fecha"><?= icono('calendario') ?> <?= fecha_mx(date('Y-m-d')) ?></div>
    </header>
<?php endif; ?>
<main class="contenedor">
<?php foreach ($_SESSION['flash'] ?? [] as [$tipo, $msg]): ?>
    <div class="aviso aviso-<?= e($tipo) ?>"><?= e($msg) ?></div>
<?php endforeach; unset($_SESSION['flash']); ?>
