<?php
require_once __DIR__ . '/helpers.php';

/**
 * Reglas de precios y descuentos (RF-07 / RF-12 y caso borde 4):
 *   1) Los DESCUENTOS AUTOMÁTICOS (por producto o por categoría) se aplican
 *      primero sobre el precio base de cada variante. Si hay más de uno vigente,
 *      gana el que produce la mayor rebaja real (no se acumulan entre sí).
 *   2) El CUPÓN (uno solo por pedido) se aplica después, sobre el subtotal
 *      ya calculado con descuentos automáticos. Soporta tope_descuento y
 *      un_uso_por_usuario.
 */

/** Devuelve el mejor descuento automático vigente para un producto o null */
function descuento_vigente_para_producto(int $producto_id, ?int $categoria_id, float $precioBase = 100.0): ?array
{
    $stmt = db()->prepare(
        "SELECT id, nombre, tipo, valor, tope_descuento, fecha_inicio, fecha_fin FROM descuentos
         WHERE activo = 1 AND CURDATE() BETWEEN fecha_inicio AND fecha_fin
           AND ((aplica_a = 'producto' AND producto_id = ?)
                OR (aplica_a = 'categoria' AND categoria_id = ?))"
    );
    $stmt->execute([$producto_id, $categoria_id]);
    $mejores = $stmt->fetchAll();
    if (!$mejores) {
        return null;
    }

    $mejor = null;
    $mejorRebaja = -1.0;
    foreach ($mejores as $d) {
        $rebaja = $d['tipo'] === 'porcentaje'
            ? $precioBase * ((float)$d['valor'] / 100.0)
            : (float)$d['valor'];
        if (!empty($d['tope_descuento']) && (float)$d['tope_descuento'] > 0) {
            $rebaja = min($rebaja, (float)$d['tope_descuento']);
        }
        if ($rebaja > $mejorRebaja) {
            $mejorRebaja = $rebaja;
            $mejor = $d;
        }
    }
    return $mejor;
}

/** Precio unitario efectivo de una variante, ya con descuento automático aplicado (nunca negativo) */
function precio_efectivo_variante(array $variante, array $producto): float
{
    $base = $variante['precio_override'] !== null ? (float)$variante['precio_override'] : (float)$producto['precio'];
    $desc = descuento_vigente_para_producto(
        (int)$producto['id'],
        $producto['categoria_id'] !== null ? (int)$producto['categoria_id'] : null,
        $base
    );
    if (!$desc) {
        return round($base, 2);
    }
    $rebaja = $desc['tipo'] === 'porcentaje'
        ? $base * ((float)$desc['valor'] / 100.0)
        : (float)$desc['valor'];
    if (!empty($desc['tope_descuento']) && (float)$desc['tope_descuento'] > 0) {
        $rebaja = min($rebaja, (float)$desc['tope_descuento']);
    }
    return round(max($base - $rebaja, 0), 2);
}

/** Valida un cupón contra un subtotal y usuario (opcional) */
function validar_cupon(string $codigo, float $subtotal, ?int $usuario_id = null): array
{
    $codigo = trim(strtoupper($codigo));
    if ($codigo === '') {
        return ['ok' => false, 'error' => 'Ingresá un código de cupón.'];
    }
    $stmt = db()->prepare('SELECT * FROM cupones WHERE codigo = ?');
    $stmt->execute([$codigo]);
    $cupon = $stmt->fetch();

    if (!$cupon) {
        return ['ok' => false, 'error' => 'El cupón no existe.'];
    }
    if (!$cupon['activo']) {
        return ['ok' => false, 'error' => 'El cupón no está activo.'];
    }
    $hoy = date('Y-m-d');
    if ($hoy < $cupon['fecha_inicio'] || $hoy > $cupon['fecha_fin']) {
        return ['ok' => false, 'error' => 'Cupón vencido o fuera de vigencia.'];
    }
    if ((int)$cupon['usos_actuales'] >= (int)$cupon['usos_max']) {
        return ['ok' => false, 'error' => 'Cupón agotado (alcanzó su límite de usos).'];
    }
    if ($usuario_id !== null && !empty($cupon['un_uso_por_usuario'])) {
        $uStmt = db()->prepare('SELECT COUNT(*) FROM cupon_usos WHERE cupon_id = ? AND usuario_id = ?');
        $uStmt->execute([$cupon['id'], $usuario_id]);
        if ((int)$uStmt->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Ya utilizaste este cupón anteriormente.'];
        }
    }
    if ($subtotal < (float)$cupon['monto_minimo']) {
        return ['ok' => false, 'error' => 'Compra mínima ' . money($cupon['monto_minimo']) . '.'];
    }

    if ($cupon['tipo'] === 'porcentaje') {
        $descuento = $subtotal * ((float)$cupon['valor'] / 100.0);
        if (!empty($cupon['tope_descuento']) && (float)$cupon['tope_descuento'] > 0) {
            $descuento = min($descuento, (float)$cupon['tope_descuento']);
        }
        $descuento = round(min($descuento, $subtotal), 2);
    } else {
        $descuento = round(min((float)$cupon['valor'], $subtotal), 2);
    }

    return ['ok' => true, 'error' => null, 'cupon' => $cupon, 'descuento' => $descuento];
}

/**
 * Calcula los totales de un conjunto de ítems [{variante_id, cantidad, precio_visto?}]
 * contra la base de datos actual.
 */
function calcular_items_detallados(array $items_variante_cantidad): array
{
    $detalle = [];
    $subtotal = 0.0;
    $subtotalLista = 0.0;
    $descuentoAutoTotal = 0.0;
    $problemas = [];

    foreach ($items_variante_cantidad as $it) {
        $varStmt = db()->prepare(
            'SELECT v.*, p.id AS producto_id, p.nombre AS producto_nombre, p.sku AS producto_sku, p.precio AS producto_precio,
                    p.categoria_id, p.estado AS producto_estado,
                    COALESCE(
                        (SELECT i.url FROM imagenes i WHERE i.producto_id = p.id AND i.color = v.color ORDER BY i.orden LIMIT 1),
                        (SELECT i2.url FROM imagenes i2 WHERE i2.producto_id = p.id ORDER BY i2.orden LIMIT 1),
                        "placeholder.svg"
                    ) AS imagen
             FROM variantes v JOIN productos p ON p.id = v.producto_id
             WHERE v.id = ?'
        );
        $varStmt->execute([$it['variante_id']]);
        $v = $varStmt->fetch();

        if (!$v || !$v['activo'] || $v['producto_estado'] !== 'activo') {
            $problemas[] = 'Un producto de tu carrito ya no está disponible y fue quitado.';
            continue;
        }

        $cantidadOriginal = max(1, (int)$it['cantidad']);
        $cantidad = $cantidadOriginal;
        $sinStock = false;
        if ((int)$v['stock'] <= 0) {
            $problemas[] = 'Sin stock: ' . $v['producto_nombre'] . ' (' . $v['talle'] . ' · ' . $v['color'] . ') — lo sacamos del total.';
            $sinStock = true;
            $cantidad = 0;
        } elseif ($cantidad > (int)$v['stock']) {
            $cantidad = (int)$v['stock'];
            $problemas[] = 'Ajustamos ' . $v['producto_nombre'] . ' (' . $v['talle'] . ' · ' . $v['color'] . ') a ' . $cantidad . ' unidades por stock disponible.';
        }

        $precioLista = $v['precio_override'] !== null ? (float)$v['precio_override'] : (float)$v['producto_precio'];
        $precioUnit = precio_efectivo_variante($v, [
            'id' => $v['producto_id'], 'precio' => $v['producto_precio'], 'categoria_id' => $v['categoria_id'],
        ]);
        $descInfo = descuento_vigente_para_producto((int)$v['producto_id'], $v['categoria_id'] !== null ? (int)$v['categoria_id'] : null, $precioLista);

        $precioAnterior = isset($it['precio_visto']) && $it['precio_visto'] !== null ? (float)$it['precio_visto'] : null;
        $cambioPrecio = ($precioAnterior !== null && abs($precioAnterior - $precioUnit) > 0.5 && !$sinStock);
        if ($cambioPrecio) {
            $problemas[] = 'El precio de ' . $v['producto_nombre'] . ' cambió de ' . money($precioAnterior) . ' a ' . money($precioUnit) . ' desde que lo agregaste.';
        }

        $sub = $sinStock ? 0.0 : round($precioUnit * $cantidad, 2);
        $subLista = $sinStock ? 0.0 : round($precioLista * $cantidad, 2);
        if (!$sinStock) {
            $subtotal += $sub;
            $subtotalLista += $subLista;
            $descuentoAutoTotal += round(($precioLista - $precioUnit) * $cantidad, 2);
        }

        $detalle[] = [
            'variante_id'      => (int)$v['id'],
            'producto_id'      => (int)$v['producto_id'],
            'nombre_producto'  => $v['producto_nombre'],
            'sku'              => $v['sku'] ?: $v['producto_sku'],
            'talle'            => $v['talle'],
            'color'            => $v['color'],
            'imagen'           => $v['imagen'],
            'cantidad'         => $sinStock ? 0 : $cantidad,
            'precio_lista'     => round($precioLista, 2),
            'precio_unitario'  => $precioUnit,
            'precio_anterior'  => $cambioPrecio ? $precioAnterior : null,
            'descuento_info'   => $descInfo,
            'subtotal'         => $sub,
            'subtotal_lista'   => $subLista,
            'stock_disponible' => (int)$v['stock'],
            'sin_stock'        => $sinStock,
        ];
    }

    return [
        'items'                => $detalle,
        'subtotal_lista'       => round($subtotalLista, 2),
        'descuento_auto_total' => round($descuentoAutoTotal, 2),
        'subtotal'             => round($subtotal, 2),
        'problemas'            => $problemas,
    ];
}
