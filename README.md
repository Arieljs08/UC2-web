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

## Estructura

```
helpdesk/
├── api/          endpoints REST (responden JSON)
├── config/       db.php (conexion) y helpers.php (respuestas JSON, sesion, roles)
├── database/     seed.php y export/ con las colecciones exportadas
├── assets/       css y js del frontend
├── postman/      coleccion de Postman
├── composer.json
└── .env.example
```

## Endpoints

| Metodo y ruta         | Descripcion                  |
| --------------------- | ---------------------------- |
| `GET /api/estado.php` | Prueba de conexion a MongoDB |

_(se completa con cada modulo)_
