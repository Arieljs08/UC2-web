<?php
// api/activos.php  -  Modulo B: CRUD de activos TI
//
// GET    /api/activos.php                    -> lista (admin) con conteo de tickets ($lookup)
// GET    /api/activos.php?buscar=texto       -> lista filtrada por codigo, tipo, marca, modelo o ubicacion
// GET    /api/activos.php?codigo=ACT-...     -> un activo + su historial de tickets (lo usa el QR)
// POST   /api/activos.php                    -> crea un activo (admin)
// PUT    /api/activos.php?codigo=ACT-...     -> edita un activo (admin)
// DELETE /api/activos.php?codigo=ACT-...     -> elimina un activo sin tickets (admin)
//
// Codigos: 200 ok, 201 creado, 400 datos invalidos, 401 sin sesion, 403 sin permiso,
//          404 no encontrado, 405 metodo no permitido, 409 codigo repetido o activo con tickets

require_once __DIR__ . '/../config/helpers.php';

use MongoDB\BSON\Regex;
use MongoDB\BSON\UTCDateTime;

const TIPOS_ACTIVO   = ['Computadora', 'Laptop', 'Impresora', 'Proyector', 'Monitor', 'Red', 'Otro'];
const ESTADOS_ACTIVO = ['Operativo', 'En reparacion', 'De baja'];
const CAMPOS_ACTIVO  = ['tipo', 'marca', 'modelo', 'serie', 'ubicacion', 'estado'];

/** Codigo del activo en el formato acordado: ACT-<LUGAR>-<NUMERO>, ej. ACT-LAB01-045 */
function codigo_valido(string $codigo): bool
{
    return (bool) preg_match('/^ACT-[A-Z0-9]+-\d{3}$/', $codigo);
}

/** Valida los campos que vienen del formulario. Devuelve solo los permitidos. */
function validar_activo(array $d, bool $todosObligatorios): array
{
    $datos = [];
    foreach (CAMPOS_ACTIVO as $campo) {
        if (array_key_exists($campo, $d)) {
            $datos[$campo] = trim((string) $d[$campo]);
        }
        if ($todosObligatorios && ($datos[$campo] ?? '') === '' && $campo !== 'serie') {
            error_json("El campo '$campo' es obligatorio", 400);
        }
    }
    if (isset($datos['tipo']) && !in_array($datos['tipo'], TIPOS_ACTIVO, true)) {
        error_json('Tipo invalido. Use: ' . implode(', ', TIPOS_ACTIVO), 400);
    }
    if (isset($datos['estado']) && !in_array($datos['estado'], ESTADOS_ACTIVO, true)) {
        error_json('Estado invalido. Use: ' . implode(', ', ESTADOS_ACTIVO), 400);
    }
    return $datos;
}

$activos = db()->activos;
$tickets = db()->tickets;
$codigo  = strtoupper(trim($_GET['codigo'] ?? ''));

switch (metodo()) {

    // ------------------------------------------------ ver uno / listar
    case 'GET':
        // ---- un activo + historial: lo usa la vista movil del QR (admin y usuario) ----
        if ($codigo !== '') {
            exigir_sesion();
            $activo = $activos->findOne(['codigo' => $codigo]);
            if (!$activo) {
                error_json('Activo no encontrado', 404);
            }

            // historial de fallas del equipo, la mas reciente primero
            $historial = $tickets->find(
                ['activo_codigo' => $codigo],
                [
                    'sort'       => ['creado_en' => -1],
                    'projection' => ['numero' => 1, 'titulo' => 1, 'estado' => 1, 'prioridad' => 1, 'creado_en' => 1],
                ]
            )->toArray();

            $activo['historial'] = $historial;
            responder(limpiar_bson($activo));
        }

        // ---- listado (admin) ----
        exigir_rol('admin');

        $filtro = [];
        $buscar = trim($_GET['buscar'] ?? '');
        if ($buscar !== '') {
            $regex  = new Regex(preg_quote($buscar), 'i'); // busqueda sin importar mayusculas
            $filtro = ['$or' => [
                ['codigo' => $regex], ['tipo' => $regex], ['marca' => $regex],
                ['modelo' => $regex], ['ubicacion' => $regex],
            ]];
        }

        // pipeline: une cada activo con sus tickets ($lookup) y cuenta los abiertos
        $pipeline = [
            ['$match' => $filtro ?: new stdClass()], // sin busqueda: {} = todos
            ['$lookup' => [
                'from'         => 'tickets',
                'localField'   => 'codigo',
                'foreignField' => 'activo_codigo',
                'as'           => 'tickets',
            ]],
            ['$addFields' => [
                'total_tickets'    => ['$size' => '$tickets'],
                'tickets_abiertos' => ['$size' => ['$filter' => [
                    'input' => '$tickets',
                    'as'    => 't',
                    'cond'  => ['$in' => ['$$t.estado', ['Abierto', 'En Proceso']]],
                ]]],
            ]],
            ['$project' => ['tickets' => 0]],
            ['$sort' => ['codigo' => 1]],
        ];

        $lista = $activos->aggregate($pipeline)->toArray();
        responder(['activos' => limpiar_bson($lista), 'total' => count($lista)]);
        break;

    // ------------------------------------------------ crear
    case 'POST':
        exigir_rol('admin');
        $d = leer_json();

        $nuevoCodigo = strtoupper(trim((string) ($d['codigo'] ?? '')));
        if (!codigo_valido($nuevoCodigo)) {
            error_json('Codigo invalido. Formato: ACT-LUGAR-000 (ej. ACT-LAB01-045)', 400);
        }
        if ($activos->findOne(['codigo' => $nuevoCodigo])) {
            error_json("Ya existe un activo con el codigo $nuevoCodigo", 409);
        }

        $nuevo = ['codigo' => $nuevoCodigo] + validar_activo($d, true);
        $nuevo['serie']     = $nuevo['serie'] ?? '';
        $nuevo['creado_en'] = new UTCDateTime();

        $resultado = $activos->insertOne($nuevo);
        $nuevo['_id'] = $resultado->getInsertedId();

        responder(limpiar_bson($nuevo), 201);
        break;

    // ------------------------------------------------ editar
    case 'PUT':
        exigir_rol('admin');
        if ($codigo === '') {
            error_json('Falta el parametro codigo', 400);
        }

        $cambios = validar_activo(leer_json(), false);
        if (!$cambios) {
            error_json('No hay campos para actualizar', 400);
        }
        foreach ($cambios as $campo => $valor) {
            if ($valor === '' && $campo !== 'serie') {
                error_json("El campo '$campo' no puede quedar vacio", 400);
            }
        }

        $resultado = $activos->updateOne(['codigo' => $codigo], ['$set' => $cambios]);
        if ($resultado->getMatchedCount() === 0) {
            error_json('Activo no encontrado', 404);
        }

        responder(limpiar_bson($activos->findOne(['codigo' => $codigo])));
        break;

    // ------------------------------------------------ eliminar
    case 'DELETE':
        exigir_rol('admin');
        if ($codigo === '') {
            error_json('Falta el parametro codigo', 400);
        }
        if (!$activos->findOne(['codigo' => $codigo])) {
            error_json('Activo no encontrado', 404);
        }

        // si el equipo tiene tickets no se borra, para no perder su historial
        $cantidad = $tickets->countDocuments(['activo_codigo' => $codigo]);
        if ($cantidad > 0) {
            error_json("No se puede eliminar: el activo tiene $cantidad ticket(s). Cambie su estado a 'De baja'.", 409);
        }

        $activos->deleteOne(['codigo' => $codigo]);
        responder(['estado' => 'ok', 'mensaje' => 'Activo eliminado']);
        break;

    default:
        error_json('Metodo no permitido', 405);
}
