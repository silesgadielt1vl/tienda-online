<?php
/**
 * Este endpoint SÍ es el "servidor" del simulador: hace la llamada POST
 * servidor-a-servidor hacia el webhook de la tienda (pago/notificar.php).
 * Se dispara desde el JS de procesar.php (botón "reenviar" o automático).
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$params = $_GET ?: $_POST;
$pedido = $params['pedido'] ?? '';
$monto = $params['monto'] ?? '';
$resultado = $params['resultado'] ?? '';
$eventoId = $params['evento_id'] ?? '';
$firma = $params['firma'] ?? '';
$delay = max(0, min(8, (int)($params['delay'] ?? 0)));

if ($delay > 0) {
    ignore_user_abort(true);
    sleep($delay);
}

$destino = BASE_URL . '/pago/notificar.php';
$body = http_build_query([
    'pedido' => $pedido, 'monto' => $monto, 'resultado' => $resultado,
    'evento_id' => $eventoId, 'firma' => $firma,
]);

$ch = curl_init($destino);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 5,
]);
$respuesta = curl_exec($ch);
$error = curl_error($ch);

if ($respuesta === false) {
    echo json_encode(['ok' => false, 'mensaje' => 'No se pudo contactar a la tienda: ' . $error]);
    exit;
}

$data = json_decode($respuesta, true);
echo json_encode(['ok' => $data['ok'] ?? false, 'mensaje' => $data['mensaje'] ?? $respuesta]);
