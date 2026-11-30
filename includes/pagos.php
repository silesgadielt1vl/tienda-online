<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pedidos.php';

/**
 * Lógica de pagos del lado de LA TIENDA (RF-06):
 *   1) La redirección del navegador NUNCA confirma el pago.
 *   2) La notificación viaja firmada con HMAC-SHA256.
 *   3) Idempotencia por evento_externo_id UNIQUE.
 *   4) Reconciliación mediante consulta directa al simulador.
 */
function pago_firmar(string $pedidoNumero, string $resultado, string $monto, string $eventoId): string
{
    $base = $pedidoNumero . '|' . $resultado . '|' . $monto . '|' . $eventoId;
    return hash_hmac('sha256', $base, PASARELA_HMAC_SECRET);
}

function pago_procesar_notificacion(array $payload): array
{
    $pedidoNumero  = trim($payload['pedido'] ?? '');
    $resultado     = trim($payload['resultado'] ?? '');
    $monto         = trim((string)($payload['monto'] ?? ''));
    $eventoId      = trim($payload['evento_id'] ?? '');
    $firmaRecibida = trim($payload['firma'] ?? '');

    if ($pedidoNumero === '' || $resultado === '' || $monto === '' || $eventoId === '' || $firmaRecibida === '') {
        return ['ok' => false, 'http' => 400, 'mensaje' => 'Faltan campos obligatorios.'];
    }
    if (!in_array($resultado, ['aprobado', 'rechazado', 'pendiente'], true)) {
        return ['ok' => false, 'http' => 400, 'mensaje' => 'Resultado de pago inválido.'];
    }

    $pedido = pedido_obtener_por_numero($pedidoNumero);
    if (!$pedido) {
        return ['ok' => false, 'http' => 404, 'mensaje' => 'El pedido no existe.'];
    }

    $firmaEsperada = pago_firmar($pedidoNumero, $resultado, $monto, $eventoId);
    $firmaValida = hash_equals($firmaEsperada, $firmaRecibida);

    try {
        $ins = db()->prepare(
            'INSERT INTO pago_eventos (pedido_id, evento_externo_id, tipo, payload_json, firma_valida, procesado)
             VALUES (?, ?, ?, ?, ?, 0)'
        );
        $ins->execute([$pedido['id'], $eventoId, $resultado, json_encode($payload, JSON_UNESCAPED_UNICODE), $firmaValida ? 1 : 0]);
    } catch (\PDOException $e) {
        return ['ok' => true, 'http' => 200, 'mensaje' => 'Evento duplicado, ya procesado anteriormente (idempotencia).'];
    }

    if (!$firmaValida) {
        return ['ok' => false, 'http' => 401, 'mensaje' => 'Firma HMAC inválida. Se ignora la notificación.'];
    }

    if (!is_numeric($monto) || abs((float)$monto - (float)$pedido['total']) > 0.01) {
        db()->prepare('UPDATE pago_eventos SET procesado = 0 WHERE evento_externo_id = ?')->execute([$eventoId]);
        return ['ok' => false, 'http' => 409, 'mensaje' => 'El importe notificado no coincide con el total del pedido.'];
    }

    $aplicado = pago_aplicar_resultado($pedido, $resultado, $eventoId);

    db()->prepare('UPDATE pago_eventos SET procesado = 1 WHERE evento_externo_id = ?')->execute([$eventoId]);

    return ['ok' => true, 'http' => 200, 'mensaje' => $aplicado];
}

function pago_aplicar_resultado(array $pedido, string $resultado, string $referenciaExterna): string
{
    $pdo = db();
    $enviarMail = false;
    $mensaje = 'Pago sigue pendiente, sin cambios.';

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
        $lock->execute([$pedido['id']]);
        $pedidoActual = $lock->fetch();
        if (!$pedidoActual) {
            $pdo->rollBack();
            return 'El pedido no existe.';
        }

        if ($resultado === 'aprobado') {
            if ($pedidoActual['estado_pago'] === 'aprobado') {
                $pdo->commit();
                return 'El pedido ya estaba marcado como pagado (idempotente, no se repite).';
            }
            if ($pedidoActual['estado'] === 'cancelado') {
                $pdo->commit();
                return 'El pedido ya estaba cancelado cuando llegó la aprobación; requiere revisión manual.';
            }
            $pdo->prepare('UPDATE pedidos SET estado_pago = "aprobado", estado = "pagado" WHERE id = ?')->execute([$pedidoActual['id']]);
            $pdo->prepare('INSERT INTO pedido_historial_estados (pedido_id, estado, usuario_id, origen, comentario) VALUES (?, "pagado", NULL, "sistema", "Pago aprobado por la pasarela (notificación verificada)")')
                ->execute([$pedidoActual['id']]);
            $pdo->prepare('INSERT INTO pagos (pedido_id, monto, estado, referencia_externa, manual) VALUES (?, ?, "aprobado", ?, 0)')
                ->execute([$pedidoActual['id'], $pedidoActual['total'], $referenciaExterna]);
            $enviarMail = true;
            $mensaje = 'Pago aprobado y aplicado al pedido.';
        } elseif ($resultado === 'rechazado') {
            if ($pedidoActual['estado_pago'] === 'aprobado') {
                $pdo->commit();
                return 'Llegó un rechazo tardío pero el pedido ya estaba pagado; se ignora.';
            }
            $pdo->prepare('UPDATE pedidos SET estado_pago = "rechazado" WHERE id = ?')->execute([$pedidoActual['id']]);
            $pdo->prepare('INSERT INTO pagos (pedido_id, monto, estado, referencia_externa, manual) VALUES (?, ?, "rechazado", ?, 0)')
                ->execute([$pedidoActual['id'], $pedidoActual['total'], $referenciaExterna]);
            $mensaje = 'Pago rechazado registrado. El pedido sigue pendiente de pago hasta que venza la reserva o el cliente reintente.';
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($enviarMail) {
        $pedidoActualizado = pedido_obtener_por_id((int)$pedido['id']);
        mail_cambio_estado_pedido($pedidoActualizado, 'Pagado');
    }
    return $mensaje;
}

/** Permite al administrador marcar manualmente un pago como aprobado */
function pago_marcar_manual(int $pedido_id, int $admin_id): array
{
    $pedido = pedido_obtener_por_id($pedido_id);
    if (!$pedido) {
        return ['ok' => false, 'error' => 'Pedido no encontrado.'];
    }
    if ($pedido['estado'] === 'cancelado') {
        return ['ok' => false, 'error' => 'No se puede aprobar el pago de un pedido cancelado.'];
    }
    if ($pedido['estado_pago'] === 'aprobado') {
        return ['ok' => true, 'error' => null];
    }

    $pdo = db();
    $pdo->prepare('UPDATE pedidos SET estado_pago = "aprobado", estado = "pagado" WHERE id = ?')->execute([$pedido_id]);
    $pdo->prepare('INSERT INTO pedido_historial_estados (pedido_id, estado, usuario_id, origen, comentario) VALUES (?, "pagado", ?, "admin", "Marcado como pagado manualmente por el administrador")')
        ->execute([$pedido_id, $admin_id]);
    $pdo->prepare('INSERT INTO pagos (pedido_id, monto, estado, referencia_externa, manual) VALUES (?, ?, "aprobado", ?, 1)')
        ->execute([$pedido_id, $pedido['total'], 'MANUAL-' . $pedido['numero']]);

    $pedidoActualizado = pedido_obtener_por_id($pedido_id);
    mail_cambio_estado_pedido($pedidoActualizado, 'Pagado');
    return ['ok' => true, 'error' => null];
}

/**
 * Reconciliación (RF-06, caso borde 8): consulta el estado real al simulador.
 */
function pago_reconciliar_pendientes(int $limite = 20, ?string $soloPedidoNumero = null): array
{
    if ($soloPedidoNumero !== null) {
        $stmt = db()->prepare("SELECT * FROM pedidos WHERE numero = ? LIMIT 1");
        $stmt->execute([$soloPedidoNumero]);
    } else {
        $stmt = db()->prepare(
            "SELECT * FROM pedidos WHERE estado = 'pendiente_pago' AND estado_pago IN ('pendiente','rechazado') ORDER BY created_at ASC LIMIT " . (int)$limite
        );
        $stmt->execute();
    }
    $resultados = [];

    foreach ($stmt->fetchAll() as $pedido) {
        $url = PASARELA_URL . '/consultar.php?pedido=' . urlencode($pedido['numero']);
        $contexto = stream_context_create(['http' => ['timeout' => 3]]);
        $respuesta = @file_get_contents($url, false, $contexto);
        if ($respuesta === false) {
            $resultados[$pedido['numero']] = 'No se pudo consultar al simulador.';
            continue;
        }
        $data = json_decode($respuesta, true);
        if (!$data || empty($data['resultado'])) {
            $resultados[$pedido['numero']] = 'Sin información del simulador todavía.';
            continue;
        }
        $eventoId = 'reconciliacion-' . $pedido['numero'] . '-' . $data['resultado'];
        $firma = pago_firmar($pedido['numero'], $data['resultado'], (string)$pedido['total'], $eventoId);
        $resultados[$pedido['numero']] = pago_procesar_notificacion([
            'pedido' => $pedido['numero'], 'resultado' => $data['resultado'],
            'monto' => (string)$pedido['total'], 'evento_id' => $eventoId, 'firma' => $firma,
        ]);
    }

    return $resultados;
}
