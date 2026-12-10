<?php
// config/db.php
// Conexion a MongoDB Atlas.
// Los datos (usuario, clave, nombre de la base) se leen del archivo .env
// con la libreria vlucas/phpdotenv, asi no quedan escritos en el codigo.

require_once __DIR__ . '/../vendor/autoload.php';

use MongoDB\Client;
use MongoDB\Database;

// carga el .env que esta en la raiz del proyecto
$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();
$dotenv->required(['MONGO_URI', 'MONGO_DB']);

// hora de Ecuador para las fechas de los tickets y el calculo del SLA
date_default_timezone_set($_ENV['APP_ZONA'] ?? 'America/Guayaquil');

/**
 * Devuelve la base de datos de MongoDB.
 * La conexion se abre una sola vez por peticion (static).
 * typeMap hace que los documentos lleguen como arreglos de PHP,
 * asi se pueden mandar directo con json_encode.
 */
function db(): Database
{
    static $db = null;

    if ($db === null) {
        $cliente = new Client($_ENV['MONGO_URI'], [], [
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
        ]);
        $db = $cliente->selectDatabase($_ENV['MONGO_DB']);
    }

    return $db;
}
