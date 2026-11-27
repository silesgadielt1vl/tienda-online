<?php
/**
 * Endpoint de consulta de estado (RF-06): permite reconciliar pedidos cuya
 * notificación nunca llegó, preguntándole directamente al "proveedor".
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$pedido = trim($_GET['pedido'] ?? '');
if ($pedido === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Falta el parámetro pedido']);
    exit;
}

$stmt = db()->prepare('SELECT resultado, monto, updated_at FROM pago_simulador_estados WHERE pedido_numero = ?');
$stmt->execute([$pedido]);
$row = $stmt->fetch();

if (!$row) {
    echo json_encode(['resultado' => null, 'mensaje' => 'Todavía no se eligió un resultado para este pedido en la pasarela.']);
    exit;
}

echo json_encode(['resultado' => $row['resultado'], 'monto' => $row['monto'], 'actualizado' => $row['updated_at']]);
