<?php
// database/seed.php
// Carga los datos semilla en MongoDB Atlas.
// Se ejecuta desde la terminal:   php database/seed.php
// (o en el navegador: http://localhost/espe/helpdesk/database/seed.php)
//
// Se puede correr varias veces: si un registro ya existe no lo duplica.

require_once __DIR__ . '/../config/db.php';

use MongoDB\BSON\UTCDateTime;

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

// ---------------------------------------------------------------
// USUARIOS
// rol 'admin'   = Administrador / Tecnico (atiende tickets, activos, metricas)
// rol 'usuario' = Usuario Final (reporta incidencias y ve sus tickets)
// ---------------------------------------------------------------
$usuarios = db()->usuarios;

// indice unico: no puede haber dos usuarios con el mismo correo
$usuarios->createIndex(['email' => 1], ['unique' => true]);

$lista = [
    ['nombre' => 'Administrador General', 'email' => 'admin@espe.edu.ec',   'clave' => 'Admin123',   'rol' => 'admin',   'cargo' => 'Administrador'],
    ['nombre' => 'Juan Perez',            'email' => 'jperez@espe.edu.ec',  'clave' => 'Tecnico123', 'rol' => 'admin',   'cargo' => 'Tecnico'],
    ['nombre' => 'Maria Lopez',           'email' => 'mlopez@espe.edu.ec',  'clave' => 'Tecnico123', 'rol' => 'admin',   'cargo' => 'Tecnico'],
    ['nombre' => 'Ana Torres',            'email' => 'atorres@espe.edu.ec', 'clave' => 'Usuario123', 'rol' => 'usuario', 'cargo' => 'Docente'],
    ['nombre' => 'Carlos Ruiz',           'email' => 'cruiz@espe.edu.ec',   'clave' => 'Usuario123', 'rol' => 'usuario', 'cargo' => 'Estudiante'],
];

echo "== Usuarios ==" . PHP_EOL;
foreach ($lista as $u) {
    // upsert + $setOnInsert: solo inserta si el correo todavia no existe
    $resultado = $usuarios->updateOne(
        ['email' => $u['email']],
        ['$setOnInsert' => [
            'nombre'    => $u['nombre'],
            'email'     => $u['email'],
            'password'  => password_hash($u['clave'], PASSWORD_DEFAULT), // contraseña cifrada
            'rol'       => $u['rol'],
            'cargo'     => $u['cargo'],
            'activo'    => true,
            'creado_en' => new UTCDateTime(),
        ]],
        ['upsert' => true]
    );

    echo ($resultado->getUpsertedCount() ? '  creado     ' : '  ya existia ') . $u['email'] . " ({$u['rol']})" . PHP_EOL;
}

echo PHP_EOL . "Listo. Usuarios en la base: " . $usuarios->countDocuments() . PHP_EOL;
