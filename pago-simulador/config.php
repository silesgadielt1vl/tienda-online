<?php
/**
 * El simulador se piensa como un módulo aparte (RF-06): la tienda nunca
 * sabe si del otro lado está este simulador o una pasarela real, sólo
 * conoce el "contrato": iniciar un pago, recibir una notificación firmada,
 * y poder consultar el estado. Por simplicidad de instalación en un único
 * XAMPP local, este módulo vive en la misma base de datos y reutiliza el
 * secreto compartido de config/config.php, pero sus archivos están
 * completamente separados del resto de la tienda.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

function simulador_firmar(string $pedidoNumero, string $resultado, string $monto, string $eventoId): string
{
    $base = $pedidoNumero . '|' . $resultado . '|' . $monto . '|' . $eventoId;
    return hash_hmac('sha256', $base, PASARELA_HMAC_SECRET);
}
