<?php
// config/qr.php  -  Modulo B: generacion del codigo QR de un activo
//
// El QR guarda la URL de la vista movil del activo:
//     URL_MOVIL/movil.html?codigo=ACT-LAB01-045
// Al escanearlo con la camara del celular se abre esa pagina (modulo C).
// Lo usan api/qr.php (imagen para la etiqueta) y el acta PDF (modulo E).

require_once __DIR__ . '/db.php';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;

/** URL que va dentro del QR para un activo. */
function url_movil(string $codigo): string
{
    $base = rtrim($_ENV['URL_MOVIL'] ?? '', '/');

    // si no se configuro URL_MOVIL en el .env, se arma con el servidor actual
    if ($base === '' && isset($_SERVER['HTTP_HOST'])) {
        $carpeta = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
        $base = 'http://' . $_SERVER['HTTP_HOST'] . $carpeta;
    }

    return $base . '/movil.html?codigo=' . rawurlencode($codigo);
}

/**
 * Genera el QR (PNG) de un activo con su codigo escrito debajo.
 * Uso: generar_qr('ACT-LAB01-045')->getString()   -> bytes del PNG
 *      generar_qr('ACT-LAB01-045')->getDataUri()  -> "data:image/png;base64,..." (para el PDF)
 */
function generar_qr(string $codigo, int $tamano = 300): ResultInterface
{
    $builder = new Builder(
        writer: new PngWriter(),
        data: url_movil($codigo),
        errorCorrectionLevel: ErrorCorrectionLevel::Medium, // se lee aunque la etiqueta este un poco danada
        size: $tamano,
        margin: 10,
        labelText: $codigo,
    );

    return $builder->build();
}
