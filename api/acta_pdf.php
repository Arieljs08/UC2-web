<?php
// api/acta_pdf.php
// Modulo E: genera el acta de cierre de un ticket en PDF usando dompdf y config/qr.php.
//
// GET /api/acta_pdf.php?id=<ticket_id>  -> PDF del acta de cierre (solo admin)
//
// Codigos: 200 ok (application/pdf), 400 id invalido, 401 sin sesion,
//          403 sin permiso, 404 ticket no encontrado, 405 metodo no permitido,
//          409 ticket no esta Cerrado

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/qr.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

if (metodo() !== 'GET') {
    error_json('Metodo no permitido', 405);
}

exigir_rol('admin');

$ticketId = $_GET['id'] ?? '';
if (!is_string($ticketId) || !preg_match('/^[0-9a-fA-F]{24}$/', $ticketId)) {
    error_json('ID de ticket invalido', 400);
}

$db = db();
$t = $db->tickets->findOne(['_id' => new ObjectId($ticketId)]);
if (!$t) {
    error_json('Ticket no encontrado', 404);
}

if (($t['estado'] ?? '') !== 'Cerrado') {
    error_json('Solo se puede generar el acta si el ticket esta Cerrado', 409);
}

/** Escapa texto para HTML seguro en dompdf. */
function h(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/** Formatea una fecha UTCDateTime a hora local legible. */
function fmtFecha($valor): string
{
    if ($valor instanceof UTCDateTime) {
        return $valor->toDateTime()
            ->setTimezone(new DateTimeZone(date_default_timezone_get()))
            ->format('d/m/Y H:i');
    }
    return '—';
}

// Datos relacionados: activo, reportante y tecnico
$activoCodigo = (string) ($t['activo_codigo'] ?? '');
$activo = $activoCodigo !== '' ? $db->activos->findOne(['codigo' => $activoCodigo]) : null;

$reportante = !empty($t['reportado_por'])
    ? $db->usuarios->findOne(['_id' => $t['reportado_por']])
    : null;

$tecnico = !empty($t['tecnico_id'])
    ? $db->usuarios->findOne(['_id' => $t['tecnico_id']])
    : null;

// Cumplimiento SLA
$cumplioSlaTexto = 'Sin fecha de resolucion';
$cumplioSlaClase = 'badge-warn';
if (!empty($t['resuelto_en']) && !empty($t['fecha_limite'])
    && $t['resuelto_en'] instanceof UTCDateTime
    && $t['fecha_limite'] instanceof UTCDateTime
) {
    if ($t['resuelto_en']->toDateTime()->getTimestamp() <= $t['fecha_limite']->toDateTime()->getTimestamp()) {
        $cumplioSlaTexto = 'Cumplio SLA';
        $cumplioSlaClase = 'badge-ok';
    } else {
        $cumplioSlaTexto = 'Incumplio SLA';
        $cumplioSlaClase = 'badge-bad';
    }
}

// QR del activo en base64 reutilizando config/qr.php
$qrDataUri = $activoCodigo !== '' ? generar_qr($activoCodigo, 140)->getDataUri() : '';

$numero          = h((string) ($t['numero'] ?? 'TCK'));
$estadoEsc       = h((string) ($t['estado'] ?? ''));
$tituloEsc       = h((string) ($t['titulo'] ?? ''));
$descripcionEsc  = nl2br(h((string) ($t['descripcion'] ?? '')));
$prioridadEsc    = h((string) ($t['prioridad'] ?? ''));
$slaHorasEsc     = (int) ($t['sla_horas'] ?? 0);
$activoCodigoEsc = h($activoCodigo);
$nombreReporta   = h($reportante['nombre'] ?? 'Usuario');
$nombreTecnico   = h($tecnico['nombre'] ?? 'No asignado');
$creadoStr       = h(fmtFecha($t['creado_en'] ?? null));
$limiteStr       = h(fmtFecha($t['fecha_limite'] ?? null));
$resueltoStr     = h(fmtFecha($t['resuelto_en'] ?? null));
$comentarios     = $t['comentarios'] ?? [];
$historial       = $t['historial_estados'] ?? [];
$fechaEmision    = (new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get())))->format('d/m/Y H:i');

$filasHistorial = '';
foreach ($historial as $item) {
    $filasHistorial .= '<tr>'
        . '<td>' . h($item['estado'] ?? '') . '</td>'
        . '<td>' . h(fmtFecha($item['fecha'] ?? null)) . '</td>'
        . '<td>' . h($item['por'] ?? '') . '</td>'
        . '</tr>';
}
if ($filasHistorial === '') {
    $filasHistorial = '<tr><td colspan="3">Sin registros de historial</td></tr>';
}

$filasComentarios = '';
foreach ($comentarios as $c) {
    $filasComentarios .= '<tr>'
        . '<td>' . h($c['autor'] ?? '') . '</td>'
        . '<td>' . h($c['texto'] ?? '') . '</td>'
        . '<td>' . h(fmtFecha($c['fecha'] ?? null)) . '</td>'
        . '</tr>';
}
if ($filasComentarios === '') {
    $filasComentarios = '<tr><td colspan="3">Sin comentarios registrados</td></tr>';
}

$infoActivo = $activo
    ? h(($activo['tipo'] ?? '') . ' ' . ($activo['marca'] ?? '') . ' ' . ($activo['modelo'] ?? ''))
        . ' | Serie: ' . h($activo['serie'] ?? '—')
        . ' | Ubicacion: ' . h($activo['ubicacion'] ?? '—')
    : 'Equipo registrado con codigo ' . $activoCodigoEsc;

$bloqueQr = $qrDataUri !== ''
    ? '<img src="' . $qrDataUri . '" alt="QR Activo" width="105" height="105"><br>'
        . '<span style="font-size: 9px; color: #555;">' . $activoCodigoEsc . '</span>'
    : '<span style="font-size: 9px; color: #555;">Sin QR</span>';

$html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #222; margin: 24px; }
    .header { border-bottom: 3px solid #00703c; padding-bottom: 10px; margin-bottom: 16px; }
    .header table { width: 100%; border-collapse: collapse; }
    .titulo { font-size: 18px; font-weight: bold; color: #00703c; margin: 0; }
    .subtitulo { font-size: 11px; color: #555; margin: 2px 0 0 0; }
    .section-title { background: #eef5f0; color: #005a2b; font-weight: bold; padding: 5px 8px; margin: 14px 0 6px 0; border-left: 4px solid #00703c; }
    table.grid { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.grid th, table.grid td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
    table.grid th { background: #f7f7f7; width: 22%; }
    .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 10px; color: #fff; }
    .badge-ok { background: #198754; }
    .badge-warn { background: #d97706; }
    .badge-bad { background: #dc3545; }
    .firmas { width: 100%; margin-top: 38px; border-collapse: collapse; }
    .firmas td { width: 50%; text-align: center; padding: 10px 24px; vertical-align: bottom; }
    .linea-firma { border-top: 1px solid #333; margin-top: 42px; padding-top: 5px; font-size: 10px; }
    .pie { margin-top: 22px; font-size: 9px; color: #666; text-align: right; }
</style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <p class="titulo">ACTA DE CIERRE DE SOPORTE TI</p>
                    <p class="subtitulo">HelpDesk ESPE &mdash; Ticket {$numero}</p>
                </td>
                <td style="text-align: right; width: 150px;">
                    {$bloqueQr}
                </td>
            </tr>
        </table>
    </div>

    <div class="section-title">1. Datos del Ticket</div>
    <table class="grid">
        <tr>
            <th>Numero</th><td><strong>{$numero}</strong></td>
            <th>Estado</th><td>{$estadoEsc}</td>
        </tr>
        <tr>
            <th>Titulo</th><td colspan="3">{$tituloEsc}</td>
        </tr>
        <tr>
            <th>Descripcion</th><td colspan="3">{$descripcionEsc}</td>
        </tr>
        <tr>
            <th>Prioridad / SLA</th><td>{$prioridadEsc} ({$slaHorasEsc} h)</td>
            <th>Cumplimiento SLA</th><td><span class="badge {$cumplioSlaClase}">{$cumplioSlaTexto}</span></td>
        </tr>
        <tr>
            <th>Creado el</th><td>{$creadoStr}</td>
            <th>Fecha limite SLA</th><td>{$limiteStr}</td>
        </tr>
        <tr>
            <th>Resuelto el</th><td>{$resueltoStr}</td>
            <th>Reportado por</th><td>{$nombreReporta}</td>
        </tr>
        <tr>
            <th>Tecnico asignado</th><td colspan="3">{$nombreTecnico}</td>
        </tr>
    </table>

    <div class="section-title">2. Datos del Activo TI</div>
    <table class="grid">
        <tr>
            <th>Codigo</th><td>{$activoCodigoEsc}</td>
            <th>Detalle</th><td>{$infoActivo}</td>
        </tr>
    </table>

    <div class="section-title">3. Historial de Estados</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width: 25%;">Estado</th>
                <th style="width: 30%;">Fecha</th>
                <th style="width: 45%;">Registrado por</th>
            </tr>
        </thead>
        <tbody>{$filasHistorial}</tbody>
    </table>

    <div class="section-title">4. Comentarios Tecnicos</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width: 25%;">Autor</th>
                <th style="width: 50%;">Comentario</th>
                <th style="width: 25%;">Fecha</th>
            </tr>
        </thead>
        <tbody>{$filasComentarios}</tbody>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <div class="linea-firma">
                    <strong>{$nombreTecnico}</strong><br>
                    Tecnico Responsable
                </div>
            </td>
            <td>
                <div class="linea-firma">
                    <strong>{$nombreReporta}</strong><br>
                    Usuario Solicitante
                </div>
            </td>
        </tr>
    </table>

    <div class="pie">Documento generado el {$fechaEmision}</div>
</body>
</html>
HTML;

$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$nombreArchivo = 'acta_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($t['numero'] ?? 'ticket')) . '.pdf';
$dompdf->stream($nombreArchivo, ['Attachment' => false]);
