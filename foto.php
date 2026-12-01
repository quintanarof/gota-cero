<?php
/** Muestra la fotografía de una fuga (guardada en la base de datos). */
require_once __DIR__ . '/includes/app.php';
requiere_login();

$st = db()->prepare('SELECT foto, foto_tipo FROM fugas WHERE id_fuga = ? AND foto IS NOT NULL');
$st->execute([(int) ($_GET['id'] ?? 0)]);
$fila = $st->fetch();

if (!$fila || !in_array($fila['foto_tipo'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit('Foto no encontrada');
}
header('Content-Type: ' . $fila['foto_tipo']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
echo $fila['foto'];
