<?php
// api/dashboard.php
// Modulo E: estadisticas para el dashboard con MongoDB aggregate.
//
// GET /api/dashboard.php  -> devuelve datos para los 3 graficos (solo admin)
//
// Codigos: 200 ok, 401 sin sesion, 403 sin permiso, 405 metodo no permitido

require_once __DIR__ . '/../config/helpers.php';

if (metodo() !== 'GET') {
    error_json('Metodo no permitido', 405);
}

exigir_rol('admin');

$tickets = db()->tickets;

// 1. Tickets por estado (grafico de dona)
$porEstadoCursor = $tickets->aggregate([
    ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
    ['$sort' => ['_id' => 1]],
]);

$porEstado = [];
$totalTickets = 0;
$abiertos = 0;
$resueltosCerrados = 0;

foreach ($porEstadoCursor as $doc) {
    $estado = (string) ($doc['_id'] ?? 'Desconocido');
    $total  = (int) ($doc['total'] ?? 0);
    $porEstado[] = [
        'estado' => $estado,
        'total'  => $total,
    ];
    $totalTickets += $total;
    if (in_array($estado, ['Abierto', 'En Proceso'], true)) {
        $abiertos += $total;
    } elseif (in_array($estado, ['Resuelto', 'Cerrado'], true)) {
        $resueltosCerrados += $total;
    }
}

// 2. Tickets atendidos por tecnico (grafico de barras)
$porTecnicoCursor = $tickets->aggregate([
    ['$match' => ['estado' => ['$in' => ['Resuelto', 'Cerrado']]]],
    ['$group' => ['_id' => '$tecnico_id', 'total' => ['$sum' => 1]]],
    ['$lookup' => [
        'from'         => 'usuarios',
        'localField'   => '_id',
        'foreignField' => '_id',
        'as'           => 'tecnico',
    ]],
    ['$sort' => ['total' => -1]],
]);

$porTecnico = [];
foreach ($porTecnicoCursor as $doc) {
    $tecnicoDoc = $doc['tecnico'][0] ?? null;
    $porTecnico[] = [
        'tecnico_id' => $doc['_id'] !== null ? (string) $doc['_id'] : null,
        'nombre'     => $tecnicoDoc['nombre'] ?? 'Sin asignar',
        'total'      => (int) ($doc['total'] ?? 0),
    ];
}

// 3. Cumplimiento SLA por semana ISO (grafico de barras agrupadas)
$slaSemanalCursor = $tickets->aggregate([
    ['$match' => ['resuelto_en' => ['$ne' => null]]],
    ['$group' => [
        '_id'       => ['$isoWeek' => '$creado_en'],
        'cumplidos' => ['$sum' => ['$cond' => [['$lte' => ['$resuelto_en', '$fecha_limite']], 1, 0]]],
        'total'     => ['$sum' => 1],
    ]],
    ['$sort' => ['_id' => 1]],
]);

$slaSemanal = [];
$totalCumplidos = 0;
$totalEvaluados = 0;

foreach ($slaSemanalCursor as $doc) {
    $cumplidos   = (int) ($doc['cumplidos'] ?? 0);
    $total       = (int) ($doc['total'] ?? 0);
    $incumplidos = $total - $cumplidos;

    $slaSemanal[] = [
        'semana'      => (int) ($doc['_id'] ?? 0),
        'cumplidos'   => $cumplidos,
        'incumplidos' => $incumplidos,
        'total'       => $total,
    ];

    $totalCumplidos += $cumplidos;
    $totalEvaluados += $total;
}

$porcentajeSla = $totalEvaluados > 0
    ? round(($totalCumplidos / $totalEvaluados) * 100, 1)
    : 0.0;

responder([
    'estado' => 'ok',
    'resumen' => [
        'total_tickets'      => $totalTickets,
        'abiertos'           => $abiertos,
        'resueltos_cerrados' => $resueltosCerrados,
        'cumplimiento_sla'   => $porcentajeSla,
    ],
    'por_estado'  => $porEstado,
    'por_tecnico' => $porTecnico,
    'sla_semanal' => $slaSemanal,
]);
