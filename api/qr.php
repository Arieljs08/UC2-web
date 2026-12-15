<?php
// api/qr.php  -  Modulo B: imagen PNG del codigo QR de un activo
//
// GET /api/qr.php?codigo=ACT-LAB01-045              -> muestra la imagen (image/png)
// GET /api/qr.php?codigo=ACT-LAB01-045&descargar=1  -> la descarga como archivo
//
// Codigos: 200 imagen, 400 falta el codigo, 401 sin sesion, 403 no es admin,
//          404 el activo no existe, 405 metodo no permitido

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/qr.php';

if (metodo() !== 'GET') {
    error_json('Metodo no permitido', 405);
}

exigir_rol('admin');

$codigo = strtoupper(trim($_GET['codigo'] ?? ''));
if ($codigo === '') {
    error_json('Falta el parametro codigo', 400);
}

// solo se genera QR para activos registrados
if (!db()->activos->findOne(['codigo' => $codigo])) {
    error_json('Activo no encontrado', 404);
}

$qr = generar_qr($codigo);

header('Content-Type: ' . $qr->getMimeType());
if (!empty($_GET['descargar'])) {
    header('Content-Disposition: attachment; filename="QR-' . $codigo . '.png"');
}
echo $qr->getString();
