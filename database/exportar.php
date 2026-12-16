<?php
// database/exportar.php
// Exporta las colecciones de MongoDB Atlas a archivos JSON (entregable 3 del proyecto).
//
// Uso (desde la carpeta del proyecto):   php database/exportar.php
// Genera:  database/export/activos.json, tickets.json y usuarios.json
//
// El formato es MongoDB Extended JSON ({"$oid": ...}, {"$date": ...}), asi los
// archivos se pueden volver a importar con Compass (Add Data > Import JSON)
// o con:  mongoimport --uri "<MONGO_URI>/helpdesk" --collection tickets --jsonArray --file tickets.json

require_once __DIR__ . '/../config/db.php';

$carpeta = __DIR__ . '/export';
if (!is_dir($carpeta)) {
    mkdir($carpeta, 0777, true);
}

foreach (['activos', 'tickets', 'usuarios'] as $nombre) {
    $documentos = db()->selectCollection($nombre)->find([], ['sort' => ['_id' => 1]])->toArray();

    $json = json_encode($documentos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents("$carpeta/$nombre.json", $json);

    echo str_pad($nombre, 10) . count($documentos) . " documentos -> database/export/$nombre.json" . PHP_EOL;
}

echo PHP_EOL . "Listo." . PHP_EOL;
