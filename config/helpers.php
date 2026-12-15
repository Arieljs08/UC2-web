<?php
// config/helpers.php
// Funciones que usan todos los endpoints de la API:
// responder en JSON, leer el cuerpo JSON y revisar la sesion y el rol.

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Responde en JSON con el codigo HTTP indicado y termina. */
function responder($datos, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Responde un error en JSON: {"estado":"error","mensaje":"..."} */
function error_json(string $mensaje, int $codigo = 400): void
{
    responder(['estado' => 'error', 'mensaje' => $mensaje], $codigo);
}

/** Lee el cuerpo de la peticion; si no es JSON valido responde 400. */
function leer_json(): array
{
    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        error_json('El cuerpo de la peticion debe ser JSON valido', 400);
    }
    return $datos;
}

/** Metodo HTTP de la peticion (GET, POST, PUT, PATCH, DELETE). */
function metodo(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

/** Exige que haya un usuario logueado (401 si no). Devuelve sus datos. */
function exigir_sesion(): array
{
    if (empty($_SESSION['usuario'])) {
        error_json('Debe iniciar sesion', 401);
    }
    return $_SESSION['usuario'];
}

/** Exige un rol: 'admin' (Administrador / Tecnico) o 'usuario' (Usuario Final). 403 si no alcanza. */
function exigir_rol(string $rol): array
{
    $usuario = exigir_sesion();
    if ($usuario['rol'] !== $rol) {
        error_json('No tiene permisos para esta accion', 403);
    }
    return $usuario;
}

/**
 * Convierte los tipos de MongoDB a valores simples para el JSON:
 * ObjectId -> texto, UTCDateTime -> fecha ISO (hora de Ecuador).
 */
function limpiar_bson($valor)
{
    if ($valor instanceof MongoDB\BSON\ObjectId) {
        return (string) $valor;
    }
    if ($valor instanceof MongoDB\BSON\UTCDateTime) {
        return $valor->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('c');
    }
    if (is_array($valor)) {
        return array_map('limpiar_bson', $valor);
    }
    return $valor;
}
