<?php
// database/seed.php
// Carga los datos semilla en MongoDB Atlas: usuarios (modulo A) y activos (modulo B).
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
    ['nombre' => 'Ariel Juarez',          'email' => 'ajuarez@espe.edu.ec', 'clave' => 'Tecnico123', 'rol' => 'admin',   'cargo' => 'Tecnico'],
    ['nombre' => 'Daniel Estrella',       'email' => 'destrella@espe.edu.ec','clave' => 'Tecnico123', 'rol' => 'admin',   'cargo' => 'Tecnico'],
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

echo "Usuarios en la base: " . $usuarios->countDocuments() . PHP_EOL;

// ---------------------------------------------------------------
// ACTIVOS (modulo B)
// Los 8 primeros codigos son los que usan los tickets de seed_tickets.php
// ---------------------------------------------------------------
$activos = db()->activos;
$activos->createIndex(['codigo' => 1], ['unique' => true]);

$listaActivos = [
    ['ACT-LAB01-045', 'Computadora', 'Dell',    'OptiPlex 7090',          '5CD1234A45', 'Laboratorio 1',      'Operativo'],
    ['ACT-LAB01-046', 'Computadora', 'Dell',    'OptiPlex 7090',          '5CD1234A46', 'Laboratorio 1',      'Operativo'],
    ['ACT-LAB01-047', 'Computadora', 'Dell',    'OptiPlex 7090',          '5CD1234A47', 'Laboratorio 1',      'Operativo'],
    ['ACT-LAB02-012', 'Computadora', 'HP',      'ProDesk 400 G7',         'MXL2210B12', 'Laboratorio 2',      'Operativo'],
    ['ACT-LAB02-013', 'Computadora', 'HP',      'ProDesk 400 G7',         'MXL2210B13', 'Laboratorio 2',      'Operativo'],
    ['ACT-LAB02-014', 'Monitor',     'Samsung', 'S24R350 24"',            'ZZ7H900314', 'Laboratorio 2',      'Operativo'],
    ['ACT-AULA1-007', 'Proyector',   'Epson',   'PowerLite X49',          'X5LK7700P7', 'Aula 1',             'En reparacion'],
    ['ACT-AULA2-003', 'Computadora', 'Lenovo',  'ThinkCentre M70q',       'PC2NB0A3',   'Aula 2',             'Operativo'],
    ['ACT-ADM-021',   'Impresora',   'HP',      'LaserJet Pro M404dn',    'PHBQ921021', 'Administracion',     'Operativo'],
    ['ACT-ADM-022',   'Laptop',      'HP',      'ProBook 450 G9',         '5CG3301022', 'Administracion',     'Operativo'],
    ['ACT-BIB-009',   'Laptop',      'Lenovo',  'ThinkPad E14',           'PF3XK0B9',   'Biblioteca',         'Operativo'],
    ['ACT-RED-001',   'Red',         'Cisco',   'Catalyst 2960 24 puertos','FOC1932X01', 'Cuarto de redes',    'Operativo'],
];

echo PHP_EOL . "== Activos ==" . PHP_EOL;
foreach ($listaActivos as [$codigo, $tipo, $marca, $modelo, $serie, $ubicacion, $estado]) {
    $resultado = $activos->updateOne(
        ['codigo' => $codigo],
        ['$setOnInsert' => [
            'codigo'    => $codigo,
            'tipo'      => $tipo,
            'marca'     => $marca,
            'modelo'    => $modelo,
            'serie'     => $serie,
            'ubicacion' => $ubicacion,
            'estado'    => $estado,
            'creado_en' => new UTCDateTime(),
        ]],
        ['upsert' => true]
    );
    echo ($resultado->getUpsertedCount() ? '  creado     ' : '  ya existia ') . $codigo . PHP_EOL;
}

echo PHP_EOL . "Listo. Usuarios: " . $usuarios->countDocuments() . ", activos: " . $activos->countDocuments() . PHP_EOL;
