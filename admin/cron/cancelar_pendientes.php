<?php
/**
 * Cancela pedidos pendientes de pago cuya reserva de stock venció (30 min
 * por defecto). Esto YA pasa solo cuando alguien navega el sitio (se llama
 * desde header.php y desde el backoffice), así que correr este script a
 * mano casi nunca es necesario. Se deja como utilidad explícita, sin pedir
 * ningún .bat ni tarea programada: simplemente abrí esta URL en el
 * navegador, o ejecutala con PHP desde la terminal si preferís:
 *   php admin/cron/cancelar_pendientes.php
 */
require_once __DIR__ . '/../../includes/pedidos.php';

// Si el pedido viene de un navegador, sólo un admin puede dispararlo a mano
// desde acá sin querer; si viene de CLI, no hay sesión y lo dejamos correr.
if (php_sapi_name() !== 'cli') {
    require_role(['administrador', 'operador']);
    header('Content-Type: text/plain; charset=utf-8');
}

$cancelados = pedidos_cancelar_vencidos();
echo "Pedidos cancelados por vencimiento de reserva: {$cancelados}" . PHP_EOL;
