<?php
// api/estado.php
// Prueba de conexion: GET /api/estado.php
// Sirve para comprobar que PHP llega a MongoDB Atlas antes de programar los modulos.

require_once __DIR__ . '/../config/helpers.php';

if (metodo() !== 'GET') {
    error_json('Metodo no permitido', 405);
}

try {
    // "ping" es un comando de MongoDB que solo responde ok si hay conexion
    db()->command(['ping' => 1]);

    $colecciones = [];
    foreach (db()->listCollections() as $coleccion) {
        $colecciones[] = $coleccion->getName();
    }

    responder([
        'estado'      => 'ok',
        'mensaje'     => 'Conexion a MongoDB correcta',
        'base'        => $_ENV['MONGO_DB'],
        'colecciones' => $colecciones,
        'php'         => PHP_VERSION,
        'ext_mongodb' => phpversion('mongodb'),
    ]);
} catch (Throwable $e) {
    error_json('No se pudo conectar a MongoDB: ' . $e->getMessage(), 500);
}
