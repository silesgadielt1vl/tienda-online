<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pricing.php';
require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/configuracion.php';
require_once __DIR__ . '/inventario.php';

/**
 * Cálculo de envío por CP usando zonas_envio configurables.
 */
function calcular_envio_por_cp(string $cp, string $tipo = 'estandar'): float
{
    $res = calcular_envio_detallado($cp);
    if ($res['ok']) {
        return $tipo === 'express' ? $res['opciones']['express']['costo'] : $res['opciones']['estandar']['costo'];
    }
    return 4500.00;
}

class PedidoException extends \RuntimeException {}

/**
 * Crea un pedido a partir del carrito del usuario logueado (RF-05).
 * Usa transacción + SELECT ... FOR UPDATE para evitar sobreventa por concurrencia.
 */
function pedido_crear(array $usuario, array $datosEntrega, ?string $cuponCodigo, string $tipoEnvio = 'estandar'): array
{
    $carritoId = carrito_obtener_o_crear_id();

    $itemsCarrito = db()->prepare('SELECT variante_id, cantidad FROM carrito_items WHERE carrito_id = ? ORDER BY variante_id ASC');
    $itemsCarrito->execute([$carritoId]);
    $items = $itemsCarrito->fetchAll();

    if (!$items) {
        return ['ok' => false, 'error' => 'Tu carrito está vacío.'];
    }

    $envioDetalle = calcular_envio_detallado($datosEntrega['cp']);
    if (!$envioDetalle['ok']) {
        return ['ok' => false, 'error' => $envioDetalle['error']];
    }
    $tipoEnvio = ($tipoEnvio === 'express') ? 'express' : 'estandar';
    $costoEnvio = $envioDetalle['opciones'][$tipoEnvio]['costo'];
    $zonaId = (int)$envioDetalle['zona']['id'];

    $minutosReserva = (int)config_obtener('minutos_reserva_stock', (string)MINUTOS_RESERVA_STOCK);
    $minutosReserva = max(5, $minutosReserva);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $detalle = [];
        $subtotal = 0.0;
        $descuentoAutomaticoTotal = 0.0;

        foreach ($items as $it) {
            $lockStmt = $pdo->prepare(
                'SELECT v.id, v.stock, v.activo, v.precio_override, v.talle, v.color, v.sku,
                        p.id AS producto_id, p.nombre AS producto_nombre, p.sku AS producto_sku, p.precio AS producto_precio,
                        p.categoria_id, p.estado AS producto_estado
                 FROM variantes v JOIN productos p ON p.id = v.producto_id
                 WHERE v.id = ? FOR UPDATE'
            );
            $lockStmt->execute([$it['variante_id']]);
            $v = $lockStmt->fetch();

            if (!$v || !$v['activo'] || $v['producto_estado'] !== 'activo') {
                throw new PedidoException('Un producto de tu carrito ya no está disponible. Volvé al carrito para revisarlo.');
            }

            $cantidad = (int)$it['cantidad'];
            if ($cantidad <= 0 || $cantidad > (int)$v['stock']) {
                throw new PedidoException(
                    $v['producto_nombre'] . ' (' . $v['talle'] . ' · ' . $v['color'] . '): quedan ' . (int)$v['stock'] . ' unidades disponibles.'
                );
            }

            $precioUnit = precio_efectivo_variante($v, [
                'id' => $v['producto_id'], 'precio' => $v['producto_precio'], 'categoria_id' => $v['categoria_id'],
            ]);
            $precioLista = $v['precio_override'] !== null ? (float)$v['precio_override'] : (float)$v['producto_precio'];
            $sub = round($precioUnit * $cantidad, 2);
            $subtotal += $sub;
            $descuentoAutomaticoTotal += round(($precioLista - $precioUnit) * $cantidad, 2);

            $upd = $pdo->prepare('UPDATE variantes SET stock = stock - ? WHERE id = ? AND stock >= ?');
            $upd->execute([$cantidad, $v['id'], $cantidad]);
            if ($upd->rowCount() !== 1) {
                throw new PedidoException('No se pudo reservar el stock de "' . $v['producto_nombre'] . '". Intentá de nuevo.');
            }

            $detalle[] = [
                'producto_id'     => (int)$v['producto_id'],
                'variante_id'     => (int)$v['id'],
                'nombre_producto' => $v['producto_nombre'],
                'sku_snap'        => $v['sku'] ?: $v['producto_sku'],
                'talle'           => $v['talle'],
                'color'           => $v['color'],
                'precio_lista'    => round($precioLista, 2),
                'precio_unitario' => $precioUnit,
                'cantidad'        => $cantidad,
                'subtotal'        => $sub,
            ];
        }

        $subtotal = round($subtotal, 2);
        $descuentoAutomaticoTotal = round($descuentoAutomaticoTotal, 2);

        $cuponId = null;
        $cuponCodigoFinal = null;
        $cuponDescuento = 0.0;

        if ($cuponCodigo) {
            $cuponLock = $pdo->prepare('SELECT * FROM cupones WHERE codigo = ? FOR UPDATE');
            $cuponLock->execute([trim(strtoupper($cuponCodigo))]);
            $cupon = $cuponLock->fetch();

            if (!$cupon || !$cupon['activo'] || date('Y-m-d') < $cupon['fecha_inicio'] || date('Y-m-d') > $cupon['fecha_fin']) {
                throw new PedidoException('El cupón ingresado está vencido o inactivo.');
            }
            if ((int)$cupon['usos_actuales'] >= (int)$cupon['usos_max']) {
                throw new PedidoException('El cupón alcanzó su límite de usos.');
            }
            if (!empty($cupon['un_uso_por_usuario'])) {
                $uStmt = $pdo->prepare('SELECT COUNT(*) FROM cupon_usos WHERE cupon_id = ? AND usuario_id = ?');
                $uStmt->execute([$cupon['id'], $usuario['id']]);
                if ((int)$uStmt->fetchColumn() > 0) {
                    throw new PedidoException('Ya utilizaste este cupón anteriormente.');
                }
            }
            if ($subtotal < (float)$cupon['monto_minimo']) {
                throw new PedidoException('El cupón requiere una compra mínima de ' . money($cupon['monto_minimo']) . '.');
            }

            if ($cupon['tipo'] === 'porcentaje') {
                $cuponDescuento = $subtotal * ((float)$cupon['valor'] / 100.0);
                if (!empty($cupon['tope_descuento']) && (float)$cupon['tope_descuento'] > 0) {
                    $cuponDescuento = min($cuponDescuento, (float)$cupon['tope_descuento']);
                }
                $cuponDescuento = round(min($cuponDescuento, $subtotal), 2);
            } else {
                $cuponDescuento = round(min((float)$cupon['valor'], $subtotal), 2);
            }

            $pdo->prepare('UPDATE cupones SET usos_actuales = usos_actuales + 1 WHERE id = ?')->execute([$cupon['id']]);
            $cuponId = (int)$cupon['id'];
            $cuponCodigoFinal = $cupon['codigo'];
        }

        $total = round(max(0, $subtotal - $cuponDescuento + $costoEnvio), 2);

        $insPedido = $pdo->prepare(
            'INSERT INTO pedidos (numero, usuario_id, estado, estado_pago, subtotal, descuento_total, cupon_id, cupon_codigo,
                                   cupon_descuento, zona_envio_id, tipo_envio, costo_envio, total, nombre_contacto, email_contacto,
                                   telefono_contacto, direccion_entrega, cp, localidad, provincia, reserva_expira)
             VALUES (?, ?, "pendiente_pago", "pendiente", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . $minutosReserva . ' MINUTE))'
        );
        $insPedido->execute([
            'TMP-' . bin2hex(random_bytes(4)),
            $usuario['id'], $subtotal, $descuentoAutomaticoTotal, $cuponId, $cuponCodigoFinal,
            $cuponDescuento, $zonaId, $tipoEnvio, $costoEnvio, $total,
            $datosEntrega['nombre_contacto'], $datosEntrega['email_contacto'], $datosEntrega['telefono_contacto'],
            $datosEntrega['direccion_entrega'], $datosEntrega['cp'], $datosEntrega['localidad'], $datosEntrega['provincia'],
        ]);
        $pedidoId = (int)$pdo->lastInsertId();

        $numero = generar_numero_pedido($pedidoId);
        $pdo->prepare('UPDATE pedidos SET numero = ? WHERE id = ?')->execute([$numero, $pedidoId]);

        if ($cuponId) {
            $pdo->prepare('INSERT INTO cupon_usos (cupon_id, pedido_id, usuario_id) VALUES (?, ?, ?)')
                ->execute([$cuponId, $pedidoId, $usuario['id']]);
        }

        $insItem = $pdo->prepare(
            'INSERT INTO pedido_items (pedido_id, producto_id, variante_id, nombre_producto, sku_snap, talle, color, precio_lista, precio_unitario, cantidad, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($detalle as $d) {
            $insItem->execute([
                $pedidoId, $d['producto_id'], $d['variante_id'], $d['nombre_producto'], $d['sku_snap'],
                $d['talle'], $d['color'], $d['precio_lista'], $d['precio_unitario'], $d['cantidad'], $d['subtotal'],
            ]);
            movimiento_stock_registrar($pdo, $d['variante_id'], 'venta', -$d['cantidad'], $pedidoId, $usuario['id'], 'Venta #' . $numero);
        }

        $pdo->prepare('INSERT INTO pedido_historial_estados (pedido_id, estado, usuario_id, origen, comentario) VALUES (?, "pendiente_pago", ?, "cliente", "Pedido creado · stock descontado")')
            ->execute([$pedidoId, $usuario['id']]);

        $pdo->prepare('DELETE FROM carrito_items WHERE carrito_id = ?')->execute([$carritoId]);

        $pdo->commit();
    } catch (PedidoException $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (\Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo generar el pedido. Intentá de nuevo. (' . $e->getMessage() . ')'];
    }

    $pedido = pedido_obtener_por_id($pedidoId);
    $itemsPedido = pedido_obtener_items($pedidoId);
    mail_confirmacion_pedido($pedido, $itemsPedido);

    return ['ok' => true, 'error' => null, 'pedido' => $pedido];
}

function pedido_obtener_por_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM pedidos WHERE id = ?');
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    return $p ?: null;
}

function pedido_obtener_por_numero(string $numero): ?array
{
    $stmt = db()->prepare('SELECT * FROM pedidos WHERE numero = ?');
    $stmt->execute([$numero]);
    $p = $stmt->fetch();
    return $p ?: null;
}

function pedido_obtener_items(int $pedido_id): array
{
    $stmt = db()->prepare(
        'SELECT pi.*, p.estado AS producto_estado,
                COALESCE(
                    (SELECT i.url FROM imagenes i WHERE i.producto_id = pi.producto_id AND i.color = pi.color ORDER BY i.orden LIMIT 1),
                    (SELECT i2.url FROM imagenes i2 WHERE i2.producto_id = pi.producto_id ORDER BY i2.orden LIMIT 1),
                    "placeholder.svg"
                ) AS imagen
         FROM pedido_items pi
         LEFT JOIN productos p ON p.id = pi.producto_id
         WHERE pi.pedido_id = ? ORDER BY pi.id'
    );
    $stmt->execute([$pedido_id]);
    return $stmt->fetchAll();
}

function pedido_obtener_historial(int $pedido_id): array
{
    $stmt = db()->prepare(
        'SELECT h.*, u.nombre AS usuario_nombre FROM pedido_historial_estados h
         LEFT JOIN usuarios u ON u.id = h.usuario_id WHERE h.pedido_id = ? ORDER BY h.id'
    );
    $stmt->execute([$pedido_id]);
    return $stmt->fetchAll();
}

/**
 * Cancela un pedido y repone el stock UNA SOLA VEZ (idempotente).
 */
function pedido_cancelar(int $pedido_id, ?int $usuario_id, string $motivo, string $origen = 'admin', bool $reponerStock = true, bool $enviarMail = true): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
        $stmt->execute([$pedido_id]);
        $pedido = $stmt->fetch();

        if (!$pedido || in_array($pedido['estado'], ['cancelado', 'entregado', 'preparado'], true)) {
            $pdo->rollBack();
            return false;
        }

        if ($reponerStock) {
            $items = $pdo->prepare('SELECT variante_id, cantidad FROM pedido_items WHERE pedido_id = ?');
            $items->execute([$pedido_id]);
            foreach ($items->fetchAll() as $it) {
                if ($it['variante_id'] === null) continue;
                $pdo->prepare('UPDATE variantes SET stock = stock + ? WHERE id = ?')
                    ->execute([$it['cantidad'], $it['variante_id']]);
                movimiento_stock_registrar(
                    $pdo,
                    (int)$it['variante_id'],
                    'cancelacion',
                    (int)$it['cantidad'],
                    $pedido_id,
                    $usuario_id,
                    'Cancelación #' . $pedido['numero'] . ' (' . $motivo . ')'
                );
            }
        }

        $pdo->prepare('UPDATE pedidos SET estado = "cancelado", motivo_cancelacion = ?, cancelacion_origen = ? WHERE id = ?')
            ->execute([$motivo, $origen, $pedido_id]);

        $pdo->prepare('INSERT INTO pedido_historial_estados (pedido_id, estado, usuario_id, origen, comentario) VALUES (?, "cancelado", ?, ?, ?)')
            ->execute([$pedido_id, $usuario_id, $origen, $motivo]);

        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        return false;
    }

    if ($enviarMail) {
        $pedidoActualizado = pedido_obtener_por_id($pedido_id);
        mail_cambio_estado_pedido($pedidoActualizado, 'cancelado (' . $motivo . ')');
    }
    return true;
}

/**
 * Cancela automáticamente pedidos pendientes de pago cuya reserva venció.
 */
function pedidos_cancelar_vencidos(): int
{
    $stmt = db()->prepare(
        "SELECT id FROM pedidos WHERE estado = 'pendiente_pago' AND reserva_expira IS NOT NULL AND reserva_expira < NOW()"
    );
    $stmt->execute();
    $cancelados = 0;
    foreach ($stmt->fetchAll() as $row) {
        if (pedido_cancelar((int)$row['id'], null, 'Pago vencido / no realizado', 'sistema', true, true)) {
            $cancelados++;
        }
    }
    return $cancelados;
}

/** Transición general de estado operativo (RF-10), valida y deja registro */
function pedido_cambiar_estado(int $pedido_id, string $nuevo_estado, int $usuario_id, ?string $comentario = null, string $origen = 'admin'): array
{
    $transicionesValidas = [
        'pendiente_pago' => ['pagado', 'cancelado'],
        'pagado'         => ['preparado', 'cancelado'],
        'preparado'      => ['entregado'],
        'entregado'      => [],
        'cancelado'      => [],
    ];

    $pedido = pedido_obtener_por_id($pedido_id);
    if (!$pedido) {
        return ['ok' => false, 'error' => 'El pedido no existe.'];
    }
    if ($nuevo_estado === 'cancelado') {
        $ok = pedido_cancelar($pedido_id, $usuario_id, $comentario ?: 'Cancelado manualmente por el backoffice.', $origen);
        return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'No se pudo cancelar (los pedidos entregados o ya cancelados no se cancelan).'];
    }

    if (!in_array($nuevo_estado, $transicionesValidas[$pedido['estado']] ?? [], true)) {
        return ['ok' => false, 'error' => 'Transición no permitida de "' . estado_pedido_label($pedido['estado']) . '" a "' . estado_pedido_label($nuevo_estado) . '".'];
    }

    $pdo = db();
    $pdo->prepare('UPDATE pedidos SET estado = ? WHERE id = ?')->execute([$nuevo_estado, $pedido_id]);
    $pdo->prepare('INSERT INTO pedido_historial_estados (pedido_id, estado, usuario_id, origen, comentario) VALUES (?, ?, ?, ?, ?)')
        ->execute([$pedido_id, $nuevo_estado, $usuario_id, $origen, $comentario ?: ('Cambio a ' . estado_pedido_label($nuevo_estado))]);

    $pedidoActualizado = pedido_obtener_por_id($pedido_id);
    mail_cambio_estado_pedido($pedidoActualizado, estado_pedido_label($nuevo_estado));

    return ['ok' => true, 'error' => null];
}
