<?php
// api/comentarios.php
// Modulo D: agrega un comentario a un ticket (documento anidado con $push).
//
// POST   /api/comentarios.php?ticket=<id>   {"texto": "..."}   -> agrega comentario
//
// Codigos: 201 creado, 400 datos invalidos, 401 sin sesion,
//          403 sin permiso, 404 ticket no encontrado, 405 metodo no permitido

require_once __DIR__ . '/../config/helpers.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

if (metodo() !== 'POST') {
    error_json('Metodo no permitido', 405);
}

$usuario = exigir_sesion(); // admin o usuario

// validar id del ticket
$ticketId = $_GET['ticket'] ?? '';
if (!is_string($ticketId) || !preg_match('/^[0-9a-fA-F]{24}$/', $ticketId)) {
    error_json('ID de ticket invalido', 400);
}
$id = new ObjectId($ticketId);

$tickets = db()->tickets;
$t = $tickets->findOne(['_id' => $id]);
if (!$t) {
    error_json('Ticket no encontrado', 404);
}

// solo el dueno o un admin pueden comentar
if ($usuario['rol'] !== 'admin' && (string) $t['reportado_por'] !== (string) $usuario['id']) {
    error_json('No tiene permisos para comentar en este ticket', 403);
}

// validar texto
$d = leer_json();
$texto = trim((string) ($d['texto'] ?? ''));
if ($texto === '') {
    error_json("El campo 'texto' es obligatorio", 400);
}

// documento anidado {autor, texto, fecha}
$comentario = [
    'autor' => $usuario['nombre'],
    'texto' => $texto,
    'fecha' => new UTCDateTime(),
];

// $push agrega el comentario dentro del arreglo del ticket
$resultado = $tickets->updateOne(
    ['_id' => $id],
    ['$push' => ['comentarios' => $comentario]]
);

if ($resultado->getModifiedCount() === 0) {
    error_json('No se pudo agregar el comentario', 500);
}

// responder con el comentario convertido a JSON (fecha en ISO)
$comentario['fecha'] = $comentario['fecha']->toDateTime()->format('c');

responder([
    'estado'     => 'ok',
    'mensaje'    => 'Comentario agregado',
    'comentario' => $comentario,
], 201);
