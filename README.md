# HelpDesk ESPE - Mesa de Ayuda con SLA y codigo QR

Sistema web para registrar y dar seguimiento a tickets de soporte tecnico.
Cada equipo tiene un codigo QR; al escanearlo con el celular se abre el equipo,
su historial de fallas y se puede reportar una incidencia en el sitio.

Proyecto de la asignatura **Aplicacion de Tecnologias Web** (NRC 36635), ESPE.

## Integrantes

| Integrante   | Modulos                                                                           |
| ------------ | --------------------------------------------------------------------------------- |
| Ariel Juarez | Arranque, A (autenticacion y roles), B (activos y QR), C (lectura QR con celular) |
| Daniel       | D (tickets y SLA), E (dashboard y acta PDF)                                       |

## Tecnologias

- PHP 8.x con API REST (JSON)
- MongoDB Atlas
- Composer: `mongodb/mongodb`, `dompdf/dompdf`, `endroid/qr-code`, `vlucas/phpdotenv`
- HTML5, CSS3, Bootstrap 5, JavaScript (Fetch API), Chart.js

## Instalacion

1. **Clonar** el repositorio dentro de `C:\xampp\htdocs\espe\`:
   ```
   git clone <url-del-repositorio> helpdesk
   ```
2. **Extension de MongoDB para PHP**
   - Ver la version con `php -v` (XAMPP usa la version _Thread Safe_).
   - Descargar `php_mongodb.dll` de https://pecl.php.net/package/mongodb (TS x64, misma version de PHP).
   - Copiarla a `C:\xampp\php\ext` y agregar `extension=mongodb` en `C:\xampp\php\php.ini`.
   - Reiniciar Apache y comprobar con `php -m | findstr mongodb`.
3. **Dependencias**
   ```
   composer install
   ```
4. **Configuracion**: copiar `.env.example` como `.env` y poner la cadena de conexion de MongoDB Atlas.
5. **Probar la conexion**: abrir http://localhost/espe/helpdesk/api/estado.php
   Debe responder `{"estado":"ok", ...}`.

## Carga de datos semilla (`seed.php` y `seed_tickets.php`)

Ejecutar los scripts en orden desde la raiz del proyecto (primero usuarios y activos, luego tickets):

1. **Cargar usuarios y activos** (`database/seed.php`):
   ```bash
   php database/seed.php
   ```
   *(Tambien se puede abrir `http://localhost/espe/helpdesk/database/seed.php` en el navegador. No duplica registros si ya existen).*

2. **Cargar tickets, comentarios e historial SLA** (`database/seed_tickets.php`, requiere que `seed.php` haya creado los usuarios):
   ```bash
   php database/seed_tickets.php
   ```
   Si se necesita limpiar y volver a generar los 18 tickets de prueba:
   ```bash
   php database/seed_tickets.php --force
   ```

## Usuarios de prueba

| Nombre                | Correo                 | Contrasena   | Rol       | Cargo         |
| --------------------- | ---------------------- | ------------ | --------- | ------------- |
| Administrador General | `admin@espe.edu.ec`    | `Admin123`   | `admin`   | Administrador |
| Juan Perez            | `jperez@espe.edu.ec`   | `Tecnico123` | `admin`   | Tecnico       |
| Maria Lopez           | `mlopez@espe.edu.ec`   | `Tecnico123` | `admin`   | Tecnico       |
| Ana Torres            | `atorres@espe.edu.ec`  | `Usuario123` | `usuario` | Docente       |
| Carlos Ruiz           | `cruiz@espe.edu.ec`    | `Usuario123` | `usuario` | Estudiante    |

## Como leer el codigo QR con el celular

Para que el codigo QR generado por el sistema abra la ficha del equipo desde un telefono en la misma red Wi-Fi:

1. Consultar la IP local de la PC que ejecuta Apache/XAMPP (en Windows con `ipconfig`, por ejemplo `192.168.1.50`; en Linux con `hostname -I`).
2. Configurar la variable `URL_MOVIL` en el archivo `.env` apuntando a esa IP (incluyendo el puerto si no es el 80, por ejemplo `:8080` en Docker):
   ```env
   URL_MOVIL=http://192.168.1.50/espe/helpdesk
   ```
3. Verificar que el celular y la PC esten conectados a la misma red Wi-Fi y que el firewall permita trafico entrante al puerto de Apache (80 u 8080).
4. Escanear la etiqueta QR del activo desde la camara del celular: abrira la vista movil del equipo con su historial de fallas y el formulario para reportar un ticket.

## Estructura

```
helpdesk/
├── api/          endpoints REST (responden JSON o PDF/PNG)
├── config/       db.php (conexion), helpers.php (respuestas JSON, sesion, roles) y qr.php
├── database/     seed.php, seed_tickets.php y export/ con las colecciones exportadas
├── assets/       css y js del frontend
├── postman/      coleccion de Postman (HelpDesk.postman_collection.json)
├── composer.json
├── composer.lock
└── .env.example
```

## Endpoints

Todos los endpoints protegidos usan sesion PHP mediante cookie (`PHPSESSID`). En Postman, ejecutar primero `POST /api/auth.php` para iniciar sesion. La coleccion lista para importar esta en `postman/HelpDesk.postman_collection.json`.

| Metodo | Ruta                                     | Descripcion                                                    | Codigos HTTP                     |
| ------ | ---------------------------------------- | -------------------------------------------------------------- | -------------------------------- |
| `GET`  | `/api/estado.php`                        | Prueba de conexion a MongoDB Atlas y estado de PHP             | `200`, `405`, `500`              |
| `POST` | `/api/auth.php`                          | Inicia sesion (guarda cookie `PHPSESSID`)                      | `200`, `400`, `401`, `403`, `405`|
| `GET`  | `/api/auth.php`                          | Devuelve los datos del usuario autenticado                     | `200`, `401`, `405`              |
| `DELETE`| `/api/auth.php`                         | Cierra la sesion actual                                        | `200`, `405`                     |
| `GET`  | `/api/activos.php`                       | Lista activos con conteo de tickets (`?buscar=` opcional)      | `200`, `401`, `403`, `405`       |
| `GET`  | `/api/activos.php?codigo=ACT-...`        | Detalle de un activo y su historial de tickets (vista QR)      | `200`, `401`, `404`, `405`       |
| `POST` | `/api/activos.php`                       | Crea un nuevo activo TI (solo `admin`)                         | `201`, `400`, `401`, `403`, `409`|
| `PUT`  | `/api/activos.php?codigo=ACT-...`        | Actualiza un activo existente (solo `admin`)                   | `200`, `400`, `401`, `403`, `404`|
| `DELETE`| `/api/activos.php?codigo=ACT-...`       | Elimina un activo sin tickets asociados (solo `admin`)         | `200`, `400`, `401`, `403`, `404`, `409`|
| `GET`  | `/api/qr.php?codigo=ACT-...`             | Genera imagen PNG del QR (`&descargar=1` para descarga)        | `200`, `400`, `401`, `403`, `404`, `405`|
| `GET`  | `/api/tickets.php`                       | Lista tickets con semaforo SLA (`admin`: todos, `usuario`: suyos)| `200`, `401`, `405`            |
| `GET`  | `/api/tickets.php?id=<id>`               | Obtiene un ticket con comentarios, historial y semaforo SLA    | `200`, `400`, `401`, `403`, `404`|
| `POST` | `/api/tickets.php`                       | Crea un ticket y calcula `fecha_limite` segun prioridad SLA    | `201`, `400`, `401`, `403`, `405`|
| `PATCH`| `/api/tickets.php?id=<id>`               | Cambia estado o tecnico asignado y registra en historial       | `200`, `400`, `401`, `403`, `404`|
| `DELETE`| `/api/tickets.php?id=<id>`              | Elimina un ticket (solo `admin`)                               | `200`, `400`, `401`, `403`, `404`|
| `POST` | `/api/comentarios.php?ticket=<id>`       | Agrega un comentario anidado al ticket (`$push`)               | `201`, `400`, `401`, `403`, `404`, `500`|
| `GET`  | `/api/dashboard.php`                     | Estadisticas agregadas (por estado, tecnico y SLA semanal)     | `200`, `401`, `403`, `405`       |
| `GET`  | `/api/acta_pdf.php?id=<id>`              | Genera el acta de cierre en PDF (solo tickets en estado `Cerrado`)| `200`, `400`, `401`, `403`, `404`, `409`|
