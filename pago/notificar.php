<?php
/**
 * Webhook de la tienda: acá llega la notificación servidor-a-servidor que
 * manda el simulador de pagos (pago-simulador/procesar.php). Esta es la
 * ÚNICA vía que puede marcar un pedido como pagado (RF-06, regla 1).
 */
require_once __DIR__ . '/../includes/pagos.php';

header('Content-Type: application/json; charset=utf-8');

$payload = $_POST ?: json_decode(file_get_contents('php://input'), true) ?: [];

$resultado = pago_procesar_notificacion($payload);

http_response_code($resultado['http']);
echo json_encode(['ok' => $resultado['ok'], 'mensaje' => $resultado['mensaje']], JSON_UNESCAPED_UNICODE);
