<?php
// api/auth.php  -  Modulo A: autenticacion
//
// POST   /api/auth.php   {"email": "...", "password": "..."}  -> inicia sesion
// GET    /api/auth.php                                        -> datos del usuario logueado
// DELETE /api/auth.php                                        -> cierra sesion
//
// Codigos: 200 ok, 400 datos incompletos, 401 credenciales malas o sin sesion,
//          403 usuario desactivado, 405 metodo no permitido

require_once __DIR__ . '/../config/helpers.php';

switch (metodo()) {

    // ------------------------------------------------ iniciar sesion
    case 'POST':
        $datos    = leer_json();
        $email    = strtolower(trim($datos['email'] ?? ''));
        $password = $datos['password'] ?? '';

        if ($email === '' || $password === '') {
            error_json('Correo y contraseña son obligatorios', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_json('El correo no tiene un formato valido', 400);
        }

        // buscamos el usuario por correo en la coleccion "usuarios"
        $usuario = db()->usuarios->findOne(['email' => $email]);

        // password_verify compara la clave escrita con el hash guardado
        if (!$usuario || !password_verify($password, $usuario['password'])) {
            error_json('Correo o contraseña incorrectos', 401);
        }
        if (empty($usuario['activo'])) {
            error_json('El usuario esta desactivado', 403);
        }

        // nuevo id de sesion para evitar robo de sesion (session fixation)
        session_regenerate_id(true);

        // en la sesion se guarda lo necesario, nunca la contraseña
        $_SESSION['usuario'] = [
            'id'     => (string) $usuario['_id'],
            'nombre' => $usuario['nombre'],
            'email'  => $usuario['email'],
            'rol'    => $usuario['rol'],
            'cargo'  => $usuario['cargo'] ?? '',
        ];

        responder(['estado' => 'ok', 'mensaje' => 'Bienvenido', 'usuario' => $_SESSION['usuario']]);
        break;

    // ------------------------------------------------ quien esta logueado
    case 'GET':
        responder(['estado' => 'ok', 'usuario' => exigir_sesion()]);
        break;

    // ------------------------------------------------ cerrar sesion
    case 'DELETE':
        $_SESSION = [];
        session_destroy();
        responder(['estado' => 'ok', 'mensaje' => 'Sesion cerrada']);
        break;

    default:
        error_json('Metodo no permitido', 405);
}
