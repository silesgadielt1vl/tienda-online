<?php
/**
 * Reconciliación manual: para pedidos pendientes de pago cuya notificación
 * nunca llegó, consulta el estado real al simulador (pago-simulador/consultar.php).
 * Útil para el caso borde "el cliente pagó y cerró el navegador sin volver".
 */
require_once __DIR__ . '/../../includes/pagos.php';

if (php_sapi_name() !== 'cli') {
    require_role(['administrador', 'operador']);
    header('Content-Type: text/plain; charset=utf-8');
}

$resultados = pago_reconciliar_pendientes(50);
echo "Pedidos reconciliados: " . count($resultados) . PHP_EOL;
foreach ($resultados as $numero => $detalle) {
    echo " - {$numero}: " . (is_array($detalle) ? json_encode($detalle) : $detalle) . PHP_EOL;
}
