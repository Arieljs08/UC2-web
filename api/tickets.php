<?php
// api/tickets.php
// Modulo D: CRUD de tickets, asignacion, estados, comentarios y calculo de SLA.
//
// GET    /api/tickets.php            -> lista (admin: todos, usuario: los suyos) con semaforo SLA
// GET    /api/tickets.php?id=...     -> un ticket con comentarios e historial
// POST   /api/tickets.php            -> crea ticket y calcula fecha_limite (admin o usuario)
// PATCH  /api/tickets.php?id=...     -> cambia estado o tecnico, agrega al historial (admin)
// DELETE /api/tickets.php?id=...     -> elimina ticket (admin)
//
// Codigos: 200 ok, 201 creado, 400 datos invalidos, 401 sin sesion,
//          403 sin permiso, 404 no encontrado, 405 metodo no permitido

require_once __DIR__ . '/../config/helpers.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

// ---------------------------------------------------------------------------
// Constantes del dominio (acordadas con el equipo, ver plan)
// ---------------------------------------------------------------------------
const PRIORIDADES = ['Crítica', 'Alta', 'Media', 'Baja'];
const ESTADOS     = ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'];

// horas de SLA segun la prioridad
const SLA_HORAS = [
    'Crítica' => 2,
    'Alta'    => 4,
    'Media'   => 12,
    'Baja'    => 24,
];

/** Convierte ObjectId y UTCDateTime a texto/ISO para el JSON de salida. */
function a_json($valor)
{
    if ($valor instanceof ObjectId)    return (string) $valor;
    if ($valor instanceof UTCDateTime) return $valor->toDateTime()->format('c');
    if (is_array($valor)) {
        $salida = [];
        foreach ($valor as $k => $v) {
            $salida[$k] = a_json($v);
        }
        return $salida;
    }
    return $valor;
}

/** Devuelve el semaforo SLA (Verde/Amarillo/Rojo) de un ticket. */
function semaforo(array $t): string
{
    $ahora  = (new UTCDateTime())->toDateTime()->getTimestamp();
    $creado = $t['creado_en']->toDateTime()->getTimestamp();
    $limite = $t['fecha_limite']->toDateTime()->getTimestamp();
    $estado = $t['estado'];

    // ticket ya resuelto o cerrado: cumplio si resuelto_en <= fecha_limite
    if (in_array($estado, ['Resuelto', 'Cerrado'], true)) {
        $resuelto = $t['resuelto_en'] ?? null;
        if ($resuelto === null) {
            return 'Amarillo'; // cerrado sin marca de resolucion
        }
        return ($resuelto->toDateTime()->getTimestamp() <= $limite) ? 'Verde' : 'Rojo';
    }

    // abierto o en proceso: % del tiempo transcurrido frente al total
    $total        = $limite - $creado;
    $transcurrido = $ahora - $creado;
    $porcentaje   = $total > 0 ? ($transcurrido / $total) * 100 : 100;

    if ($porcentaje >= 100) return 'Rojo';
    if ($porcentaje >= 75)  return 'Amarillo';
    return 'Verde';
}

/** Agrega el semaforo y convierte los tipos BSON para la respuesta JSON. */
function enriquecer(array $t): array
{
    $t['semaforo'] = semaforo($t);
    return a_json($t);
}

/** Genera el siguiente numero correlativo: TCK-0001, TCK-0002, ... */
function siguienteNumero($tickets): string
{
    $ultimo = $tickets->findOne([], ['sort' => ['numero' => -1]]);
    if ($ultimo && preg_match('/^TCK-(\d+)$/', $ultimo['numero'], $m)) {
        return 'TCK-' . str_pad((int) $m[1] + 1, 4, '0', STR_PAD_LEFT);
    }
    return 'TCK-0001';
}

/** true si $id es un ObjectId valido de 24 hexadecimales. */
function esId($id): bool
{
    return is_string($id) && preg_match('/^[0-9a-fA-F]{24}$/', $id);
}

// ---------------------------------------------------------------------------
// Enrutamiento por metodo HTTP
// ---------------------------------------------------------------------------
$tickets  = db()->tickets;
$usuarios = db()->usuarios;

switch (metodo()) {

    // ------------------------------------------------ listar / ver uno
    case 'GET':
        $usuario = exigir_sesion();
        $esAdmin = $usuario['rol'] === 'admin';

        if (isset($_GET['id'])) {
            // ---- ver un ticket ----
            if (!esId($_GET['id'])) {
                error_json('ID de ticket invalido', 400);
            }
            $t = $tickets->findOne(['_id' => new ObjectId($_GET['id'])]);
            if (!$t) {
                error_json('Ticket no encontrado', 404);
            }
            // solo el dueno o un admin pueden verlo
            if (!$esAdmin && (string) $t['reportado_por'] !== (string) $usuario['id']) {
                error_json('No tiene permisos para ver este ticket', 403);
            }
            responder(enriquecer($t));
        }

        // ---- listar: admin ve todos, usuario solo los suyos ----
        $filtro = $esAdmin ? [] : ['reportado_por' => new ObjectId($usuario['id'])];
        $lista  = [];
        foreach ($tickets->find($filtro, ['sort' => ['creado_en' => -1]]) as $t) {
            $lista[] = enriquecer($t);
        }
        responder(['tickets' => $lista, 'total' => count($lista)]);
        break;

    // ------------------------------------------------ crear
    case 'POST':
        $usuario = exigir_sesion(); // admin o usuario pueden crear
        $d       = leer_json();

        // campos obligatorios
        foreach (['activo_codigo', 'titulo', 'descripcion', 'prioridad'] as $campo) {
            $valor = trim((string) ($d[$campo] ?? ''));
            if ($valor === '') {
                error_json("El campo '$campo' es obligatorio", 400);
            }
        }
        if (!in_array($d['prioridad'], PRIORIDADES, true)) {
            error_json('Prioridad invalida. Use: ' . implode(', ', PRIORIDADES), 400);
        }

        // tecnico_id opcional (solo admin puede asignarlo al crear)
        $tecnicoId = null;
        if (!empty($d['tecnico_id'])) {
            if ($usuario['rol'] !== 'admin') {
                error_json('Solo un administrador puede asignar tecnico', 403);
            }
            if (!esId($d['tecnico_id'])) {
                error_json('ID de tecnico invalido', 400);
            }
            $tecnicoId = new ObjectId($d['tecnico_id']);
        }

        // SLA y fecha limite = creado_en + sla_horas (horas corridas)
        $prioridad  = $d['prioridad'];
        $slaHoras   = SLA_HORAS[$prioridad];
        $creadoEn   = new UTCDateTime();
        $fechaLimite = new UTCDateTime(
            ($creadoEn->toDateTime()->getTimestamp() + $slaHoras * 3600) * 1000
        );

        $nuevo = [
            'numero'            => siguienteNumero($tickets),
            'activo_codigo'     => trim((string) $d['activo_codigo']),
            'titulo'            => trim((string) $d['titulo']),
            'descripcion'       => trim((string) $d['descripcion']),
            'prioridad'         => $prioridad,
            'estado'            => 'Abierto',
            'reportado_por'     => new ObjectId($usuario['id']),
            'tecnico_id'        => $tecnicoId,
            'creado_en'         => $creadoEn,
            'sla_horas'         => $slaHoras,
            'fecha_limite'      => $fechaLimite,
            'resuelto_en'       => null,
            'comentarios'       => [],
            'historial_estados' => [
                ['estado' => 'Abierto', 'fecha' => $creadoEn, 'por' => $usuario['nombre']],
            ],
        ];

        $resultado = $tickets->insertOne($nuevo);
        $nuevo['_id'] = $resultado->getInsertedId();

        responder(enriquecer($nuevo), 201);
        break;

    // ------------------------------------------------ cambiar estado o tecnico
    case 'PATCH':
        $usuario = exigir_rol('admin');
        if (!esId($_GET['id'] ?? null)) {
            error_json('ID de ticket invalido', 400);
        }
        $id = new ObjectId($_GET['id']);

        $t = $tickets->findOne(['_id' => $id]);
        if (!$t) {
            error_json('Ticket no encontrado', 404);
        }

        $d = leer_json();
        $set = [];
        $historial = $t['historial_estados'];

        // cambio de estado
        if (isset($d['estado'])) {
            if (!in_array($d['estado'], ESTADOS, true)) {
                error_json('Estado invalido. Use: ' . implode(', ', ESTADOS), 400);
            }
            if ($d['estado'] !== $t['estado']) {
                $set['estado'] = $d['estado'];
                $historial[] = ['estado' => $d['estado'], 'fecha' => new UTCDateTime(), 'por' => $usuario['nombre']];

                // al pasar a Resuelto o Cerrado se guarda resuelto_en (solo la primera vez)
                if (in_array($d['estado'], ['Resuelto', 'Cerrado'], true) && empty($t['resuelto_en'])) {
                    $set['resuelto_en'] = new UTCDateTime();
                }
            }
        }

        // cambio de tecnico
        if (array_key_exists('tecnico_id', $d)) {
            if ($d['tecnico_id'] === null || $d['tecnico_id'] === '') {
                $set['tecnico_id'] = null;
            } else {
                if (!esId($d['tecnico_id'])) {
                    error_json('ID de tecnico invalido', 400);
                }
                $set['tecnico_id'] = new ObjectId($d['tecnico_id']);
            }
        }

        if (empty($set)) {
            error_json('No hay cambios que aplicar', 400);
        }

        $set['historial_estados'] = $historial;
        $tickets->updateOne(['_id' => $id], ['$set' => $set]);

        $actualizado = $tickets->findOne(['_id' => $id]);
        responder(enriquecer($actualizado));
        break;

    // ------------------------------------------------ eliminar
    case 'DELETE':
        exigir_rol('admin');
        if (!esId($_GET['id'] ?? null)) {
            error_json('ID de ticket invalido', 400);
        }
        $resultado = $tickets->deleteOne(['_id' => new ObjectId($_GET['id'])]);
        if ($resultado->getDeletedCount() === 0) {
            error_json('Ticket no encontrado', 404);
        }
        responder(['estado' => 'ok', 'mensaje' => 'Ticket eliminado']);
        break;

    default:
        error_json('Metodo no permitido', 405);
}
