<?php
// database/seed_tickets.php
// Modulo D: datos semilla de tickets (15+ tickets con comentarios e historial).
// Complementa database/seed.php (usuarios de Ariel) sin pisarlo.
//
// Uso:  php database/seed_tickets.php          (no duplica si ya hay tickets)
//       php database/seed_tickets.php --force   (borra y vuelve a cargar)
//
// Requiere que existan usuarios en la coleccion "usuarios" (correr antes seed.php).
// Los tickets apuntan al activo por activo_codigo (texto), tal como se acordó.

require_once __DIR__ . '/../config/db.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

// ---------------------------------------------------------------------------
// Utilidades de fecha: se guardan como UTCDateTime (acuerdo del equipo)
// ---------------------------------------------------------------------------
$AHORA_MS = (int) round(microtime(true) * 1000);
function haceHoras(float $h, int $ahoraMs): UTCDateTime
{
    return new UTCDateTime((int) round($ahoraMs - $h * 3600 * 1000));
}

// ---------------------------------------------------------------------------
// 1. Usuarios (los crea database/seed.php de Ariel)
// ---------------------------------------------------------------------------
$usuarios = db()->usuarios;
$tickets  = db()->tickets;

function buscarUsuario($usuarios, string $email): ?ObjectId
{
    $u = $usuarios->findOne(['email' => $email]);
    return $u ? new ObjectId((string) $u['_id']) : null;
}

$reporteros = [
    buscarUsuario($usuarios, 'atorres@espe.edu.ec'),
    buscarUsuario($usuarios, 'cruiz@espe.edu.ec'),
];
$tecnicos = [
    buscarUsuario($usuarios, 'ajuarez@espe.edu.ec'),
    buscarUsuario($usuarios, 'destrella@espe.edu.ec'),
];

// filtrar los que existan
$reporteros = array_values(array_filter($reporteros));
$tecnicos   = array_values(array_filter($tecnicos));

if (count($reporteros) === 0) {
    echo "ERROR: no hay usuarios 'usuario' en la base. Corre primero:" . PHP_EOL;
    echo "       php database/seed.php" . PHP_EOL;
    exit(1);
}

// ---------------------------------------------------------------------------
// 2. Idempotencia
// ---------------------------------------------------------------------------
$existentes = $tickets->countDocuments([]);
$force = in_array('--force', $argv ?? [], true);
if ($existentes > 0) {
    if (!$force) {
        echo "Ya hay $existentes tickets. Usa --force para borrar y recargar." . PHP_EOL;
        exit(0);
    }
    $tickets->deleteMany([]);
    echo "Tickets anteriores eliminados (--force)." . PHP_EOL;
}

// ---------------------------------------------------------------------------
// 3. SLA por prioridad (acuerdo: horas corridas)
// ---------------------------------------------------------------------------
$SLA = ['Crítica' => 2, 'Alta' => 4, 'Media' => 12, 'Baja' => 24];

// ---------------------------------------------------------------------------
// 4. Activos referenciados (los crea el modulo B de Ariel con estos codigos)
// ---------------------------------------------------------------------------
$activos = [
    'ACT-LAB01-045', 'ACT-LAB01-046', 'ACT-LAB02-012', 'ACT-LAB02-013',
    'ACT-AULA1-007', 'ACT-AULA2-003', 'ACT-ADM-021', 'ACT-BIB-009',
];

// ---------------------------------------------------------------------------
// 5. Definicion de tickets
//    creado_hace  = horas desde que se creo hasta ahora
//    resuelto_en_h = horas despues de creado en que se resolvio (null si sigue abierto)
//    El semaforo resultante se calcula solo al consultar la API.
// ---------------------------------------------------------------------------
$definiciones = [
    // numero, activo, titulo, descripcion, prioridad, estado, creado_hace, resuelto_en_h, resuelto_por
    ['ACT-LAB01-045', 'No enciende la pantalla',        'El equipo no da imagen; el LED de encendido si se ilumina.',                         'Alta',    'Abierto',     1.0,  null, null],
    ['ACT-LAB01-046', 'Teclado no responde',            'Varias teclas no registran pulsacion (espacio, enter, e).',                           'Media',   'Abierto',     5.0,  null, null],
    ['ACT-LAB02-012', 'Se apaga solo',                  'Se apaga de forma aleatoria a los pocos minutos de uso.',                            'Baja',    'Abierto',    30.0,  null, null],
    ['ACT-LAB02-013', 'No reconoce el mouse',           'El mouse USB no es detectado en ningun puerto.',                                     'Alta',    'Abierto',     3.0,  null, null],
    ['ACT-AULA1-007', 'Proyector sin imagen',           'El proyector enciende pero no muestra la señal de la computadora.',                  'Crítica', 'En Proceso',  1.5,  null, 0],
    ['ACT-AULA2-003', 'Internet intermitente',          'La conexion se corta cada pocos minutos en el aula.',                                'Media',   'En Proceso', 14.0,  null, 1],
    ['ACT-ADM-021',   'Impresora atascada',             'Atasco de papel recurrente; no completa los trabajos de impresion.',                 'Alta',    'En Proceso',  3.5,  null, 0],
    ['ACT-BIB-009',   'No carga la bateria',            'La bateria se descarga aun conectado al cargador.',                                  'Baja',    'En Proceso',  2.0,  null, 1],
    ['ACT-LAB01-045', 'Lentitud extrema',               'Demora minutos en abrir aplicaciones; disco al 100%.',                               'Media',   'Resuelto',   10.0,  2.0,  0],
    ['ACT-LAB02-012', 'Ruido en los ventiladores',      'Ventiladores hacen ruido excesivo y el equipo se recalienta.',                        'Alta',    'Resuelto',   15.0,  6.0,  1],
    ['ACT-AULA1-007', 'Pantalla con lineas',            'Aparecen lineas verticales en la pantalla intermitentemente.',                        'Crítica', 'Resuelto',    6.0,  5.0,  0],
    ['ACT-AULA2-003', 'Audio sin sonido',               'No se escucha audio por los altavoces; con auriculares si funciona.',                'Media',   'Resuelto',   16.0, 11.0,  1],
    ['ACT-ADM-021',   'No abre el navegador',           'El navegador se cierra inesperadamente al iniciar.',                                 'Baja',    'Cerrado',    40.0, 10.0,  0],
    ['ACT-BIB-009',   'Sobrecalentamiento',             'El equipo se apaga por temperatura; pasta termica reseca.',                         'Media',   'Cerrado',    30.0, 18.0,  1],
    ['ACT-LAB01-046', 'No enciende',                    'No responde al boton de encendido; fuente de poder danada.',                         'Alta',    'Cerrado',    25.0,  3.0,  0],
    ['ACT-LAB02-013', 'Pantalla azul',                  'Pantalla azul de la muerte al ejecutar software de diseno.',                         'Crítica', 'Cerrado',     8.0,  1.5,  1],
    ['ACT-AULA1-007', 'Camara no detectada',            'La camara web no es reconocida por el sistema.',                                     'Media',   'Abierto',     0.5,  null, null],
    ['ACT-AULA2-003', 'Puerto USB suelto',              'El puerto USB frontal hace mal contacto; no carga dispositivos.',                    'Alta',    'En Proceso',  3.0,  null, 1],
];

// ---------------------------------------------------------------------------
// 6. Insertar
// ---------------------------------------------------------------------------
echo "== Tickets ==" . PHP_EOL;
$indiceActivo = 0;
foreach ($definiciones as $i => $def) {
    [$activo, $titulo, $descripcion, $prioridad, $estado, $creadoHace, $resueltoEnH, $idxTecnico] = $def;

    $slaHoras = $SLA[$prioridad];
    $creadoEn = haceHoras($creadoHace, $AHORA_MS);
    $fechaLimite = haceHoras($creadoHace - $slaHoras, $AHORA_MS); // creado + sla_horas

    // resuelto_en: null si sigue abierto
    $resueltoEn = ($resueltoEnH === null) ? null : haceHoras($creadoHace - $resueltoEnH, $AHORA_MS);

    $reportadoPor = $reporteros[$i % count($reporteros)];
    $tecnicoId    = ($idxTecnico === null) ? null : ($tecnicos[$idxTecnico % count($tecnicos)] ?? null);

    // historial de estados segun el estado final
    $ruta = match ($estado) {
        'Abierto'     => ['Abierto'],
        'En Proceso'  => ['Abierto', 'En Proceso'],
        'Resuelto'    => ['Abierto', 'En Proceso', 'Resuelto'],
        'Cerrado'     => ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'],
    };
    $historial = [];
    $nPasos = count($ruta);
    foreach ($ruta as $paso => $nombreEstado) {
        // reparte los pasos entre creado_en y resuelto_en (o ahora)
        $fin = ($resueltoEn instanceof UTCDateTime)
            ? $resueltoEn->toDateTime()->getTimestamp()
            : (int) round($AHORA_MS / 1000);
        $inicio = $creadoEn->toDateTime()->getTimestamp();
        $fraccion = $nPasos > 1 ? $paso / ($nPasos - 1) : 0;
        $marca = (int) round(($inicio + ($fin - $inicio) * $fraccion) * 1000);
        $historial[] = [
            'estado' => $nombreEstado,
            'fecha'  => new UTCDateTime($marca),
            'por'    => $nombreEstado === 'Abierto' ? 'Usuario Final' : 'Tecnico',
        ];
    }

    // comentarios de ejemplo (algunos tickets quedan sin comentarios)
    $comentarios = [];
    if ($i % 3 !== 2) { // ~2 de cada 3 tickets llevan comentarios
        $comentarios[] = [
            'autor' => 'Usuario Final',
            'texto' => 'Se reporta la falla descrita; el equipo no funciona con normalidad.',
            'fecha' => $creadoEn,
        ];
        if ($tecnicoId !== null) {
            $comentarios[] = [
                'autor' => 'Tecnico',
                'texto' => 'En revision. Se realizan pruebas de diagnostico del componente afectado.',
                'fecha' => haceHoras($creadoHace - 1, $AHORA_MS),
            ];
        }
        if ($resueltoEn !== null) {
            $comentarios[] = [
                'autor' => 'Tecnico',
                'texto' => 'Incidencia resuelta. Se reemplaza/repara el componente y se verifican funciones.',
                'fecha' => $resueltoEn,
            ];
        }
    }

    $numero = 'TCK-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
    $documento = [
        'numero'            => $numero,
        'activo_codigo'     => $activo,
        'titulo'            => $titulo,
        'descripcion'       => $descripcion,
        'prioridad'         => $prioridad,
        'estado'            => $estado,
        'reportado_por'     => $reportadoPor,
        'tecnico_id'        => $tecnicoId,
        'creado_en'         => $creadoEn,
        'sla_horas'         => $slaHoras,
        'fecha_limite'      => $fechaLimite,
        'resuelto_en'       => $resueltoEn,
        'comentarios'       => $comentarios,
        'historial_estados' => $historial,
    ];

    $tickets->insertOne($documento);
    echo "  $numero  [$estado/$prioridad]  $titulo" . PHP_EOL;
}

// ---------------------------------------------------------------------------
// 7. Resumen
// ---------------------------------------------------------------------------
$total = $tickets->countDocuments([]);
echo PHP_EOL . "Listo. Tickets en la base: $total" . PHP_EOL . PHP_EOL;

echo "Por estado:" . PHP_EOL;
foreach ($tickets->aggregate([
    ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
    ['$sort' => ['_id' => 1]],
]) as $fila) {
    echo "  {$fila['_id']}: {$fila['total']}" . PHP_EOL;
}

echo PHP_EOL . "Por prioridad:" . PHP_EOL;
foreach ($tickets->aggregate([
    ['$group' => ['_id' => '$prioridad', 'total' => ['$sum' => 1]]],
    ['$sort' => ['_id' => 1]],
]) as $fila) {
    echo "  {$fila['_id']}: {$fila['total']}" . PHP_EOL;
}
