<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/configuracion.php';

/**
 * Reportes y métricas del dashboard (RF-13 y Wireframes Admin pág. 2 y 16).
 * Se consideran "venta" los pedidos pagados, preparados o entregados.
 */
const ESTADOS_VENTA = "('pagado','preparado','entregado')";

function reporte_ventas_por_periodo(string $desde, string $hasta): array
{
    $stmt = db()->prepare(
        "SELECT DATE(created_at) AS fecha, COUNT(*) AS cantidad_pedidos, COALESCE(SUM(total), 0) AS total_vendido
         FROM pedidos
         WHERE estado IN " . ESTADOS_VENTA . "
           AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
         GROUP BY DATE(created_at) ORDER BY fecha"
    );
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}

function reporte_ventas_por_mes(int $meses = 6): array
{
    $offsetMeses = max(0, $meses - 1);
    $stmt = db()->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, DATE_FORMAT(created_at, '%b') AS mes_label,
                COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS total
         FROM pedidos
         WHERE estado IN " . ESTADOS_VENTA . "
           AND created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL {$offsetMeses} MONTH)
         GROUP BY ym, mes_label ORDER BY ym ASC"
    );
    return $stmt->fetchAll();
}

function reporte_productos_mas_vendidos(string $desde, string $hasta, int $limite = 15): array
{
    $stmt = db()->prepare(
        "SELECT pi.nombre_producto, SUM(pi.cantidad) AS unidades, SUM(pi.subtotal) AS total,
                COALESCE((SELECT i.url FROM imagenes i WHERE i.producto_id = pi.producto_id ORDER BY i.orden LIMIT 1), 'placeholder.svg') AS imagen
         FROM pedido_items pi JOIN pedidos p ON p.id = pi.pedido_id
         WHERE p.estado IN " . ESTADOS_VENTA . "
           AND p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)
         GROUP BY pi.nombre_producto, pi.producto_id
         ORDER BY unidades DESC LIMIT " . (int)$limite
    );
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}

function reporte_ventas_por_talle(string $desde, string $hasta): array
{
    $stmt = db()->prepare(
        "SELECT pi.talle, SUM(pi.cantidad) AS unidades
         FROM pedido_items pi JOIN pedidos p ON p.id = pi.pedido_id
         WHERE p.estado IN " . ESTADOS_VENTA . "
           AND p.created_at >= ? AND p.created_at < DATE_ADD(?, INTERVAL 1 DAY)
         GROUP BY pi.talle
         ORDER BY FIELD(pi.talle,'XS','S','M','L','XL','XXL','36','38','40','42','44','Único'), unidades DESC"
    );
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}

function reporte_stock_critico(?int $umbral = null): array
{
    $u = $umbral ?? (int)config_obtener('stock_critico_umbral', (string)STOCK_CRITICO_UMBRAL);
    $stmt = db()->prepare(
        'SELECT p.id AS producto_id, p.nombre AS producto, v.id AS variante_id, v.talle, v.color, v.stock, v.sku,
                COALESCE(p.stock_minimo, ?) AS stock_minimo
         FROM variantes v JOIN productos p ON p.id = v.producto_id
         WHERE v.activo = 1 AND p.estado = "activo" AND v.stock <= COALESCE(p.stock_minimo, ?)
         ORDER BY v.stock ASC, p.nombre'
    );
    $stmt->execute([$u, $u]);
    return $stmt->fetchAll();
}

function reporte_resumen_estados(?string $desde = null, ?string $hasta = null): array
{
    if ($desde && $hasta) {
        $stmt = db()->prepare(
            "SELECT estado, COUNT(*) AS cantidad FROM pedidos
             WHERE created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY estado"
        );
        $stmt->execute([$desde, $hasta]);
    } else {
        $stmt = db()->query("SELECT estado, COUNT(*) AS cantidad FROM pedidos GROUP BY estado");
    }
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['estado']] = (int)$row['cantidad'];
    }
    return $map;
}

function reporte_cancelaciones_por_motivo(string $desde, string $hasta): array
{
    $stmt = db()->prepare(
        "SELECT COALESCE(NULLIF(motivo_cancelacion, ''), 'Sin especificar') AS motivo, COUNT(*) AS cantidad
         FROM pedidos
         WHERE estado = 'cancelado'
           AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
         GROUP BY motivo ORDER BY cantidad DESC LIMIT 8"
    );
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}

function reporte_reclamos_por_motivo(string $desde, string $hasta): array
{
    $stmt = db()->prepare(
        "SELECT COALESCE(NULLIF(motivo, ''), 'Otro') AS motivo, COUNT(*) AS cantidad
         FROM reclamos
         WHERE created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
         GROUP BY motivo ORDER BY cantidad DESC LIMIT 8"
    );
    $stmt->execute([$desde, $hasta]);
    return $stmt->fetchAll();
}
