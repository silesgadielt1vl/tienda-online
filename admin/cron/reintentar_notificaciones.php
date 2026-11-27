<?php
/**
 * Reintenta el envío de mails pendientes/fallidos. Igual que con el
 * cancelador de pedidos: no hace falta ningún .bat, se puede abrir esta
 * URL en el navegador o correr "php admin/cron/reintentar_notificaciones.php"
 * desde una terminal cuando se quiera forzar un reintento.
 */
require_once __DIR__ . '/../../includes/mailer.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (php_sapi_name() !== 'cli') {
    require_role(['administrador', 'operador']);
    header('Content-Type: text/plain; charset=utf-8');
}

$resultados = notificaciones_reintentar_pendientes(100);
$enviados = count(array_filter($resultados));
echo "Notificaciones reintentadas: " . count($resultados) . ". Enviadas con éxito: {$enviados}." . PHP_EOL;
