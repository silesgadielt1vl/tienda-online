<?php
require_once __DIR__ . '/helpers.php';

/**
 * Notificaciones por correo desacopladas (RF-14 / caso borde 9) con plantilla HTML
 * alineada al wireframe (Usuario pág. 13).
 */
function notificacion_encolar(
    ?int $pedido_id,
    ?int $usuario_id,
    string $para_email,
    string $asunto,
    string $cuerpo,
    string $tipo = 'general',
    ?int $reclamo_id = null
): int {
    $stmt = db()->prepare(
        'INSERT INTO notificaciones (tipo, pedido_id, reclamo_id, usuario_id, para_email, asunto, cuerpo, estado, intentos)
         VALUES (?, ?, ?, ?, ?, ?, ?, "pendiente", 0)'
    );
    $stmt->execute([$tipo, $pedido_id, $reclamo_id, $usuario_id, $para_email, $asunto, $cuerpo]);
    $id = (int)db()->lastInsertId();

    notificacion_intentar_envio($id);
    return $id;
}

function notificacion_intentar_envio(int $notificacion_id): bool
{
    $stmt = db()->prepare('SELECT * FROM notificaciones WHERE id = ?');
    $stmt->execute([$notificacion_id]);
    $n = $stmt->fetch();
    if (!$n || $n['estado'] === 'enviado') {
        return (bool)$n && $n['estado'] === 'enviado';
    }

    $enviado = false;
    $errorMsg = null;
    try {
        $headers = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>' . "\r\n"
                 . 'Content-Type: text/html; charset=UTF-8' . "\r\n";
        $enviado = @mail($n['para_email'], $n['asunto'], $n['cuerpo'], $headers);
        if (!$enviado) {
            $errorMsg = 'Sin servidor SMTP local configurado (mail() devolvió false).';
        }
    } catch (\Throwable $e) {
        $enviado = false;
        $errorMsg = $e->getMessage();
    }

    if ($enviado) {
        db()->prepare('UPDATE notificaciones SET estado = "enviado", enviado_at = NOW(), intentos = intentos + 1, ultimo_error = NULL WHERE id = ?')
            ->execute([$notificacion_id]);
    } else {
        db()->prepare('UPDATE notificaciones SET estado = "fallido", intentos = intentos + 1, ultimo_error = ? WHERE id = ?')
            ->execute([$errorMsg, $notificacion_id]);
    }
    return $enviado;
}

function notificaciones_reintentar_pendientes(int $limite = 50): array
{
    $stmt = db()->prepare(
        "SELECT id FROM notificaciones WHERE estado IN ('pendiente','fallido') AND intentos < 5 ORDER BY id ASC LIMIT " . (int)$limite
    );
    $stmt->execute();
    $resultados = [];
    foreach ($stmt->fetchAll() as $row) {
        $resultados[$row['id']] = notificacion_intentar_envio((int)$row['id']);
    }
    return $resultados;
}

function mail_wrapper_html(string $contenido): string
{
    return '<div style="font-family:Inter,Segoe UI,Arial,sans-serif;background:#F1F5F9;padding:24px;">'
         . '<div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:12px;overflow:hidden;border:1px solid #E2E8F0;">'
         . '<div style="background:#4F46E5;padding:18px 24px;color:#FFFFFF;font-size:20px;font-weight:700;">TuTienda</div>'
         . '<div style="padding:24px;color:#0F172A;font-size:14px;line-height:1.55;">' . $contenido . '</div>'
         . '</div></div>';
}

function mail_confirmacion_pedido(array $pedido, array $items): void
{
    $asunto = 'Confirmación de tu pedido #' . $pedido['numero'];
    $filas = '';
    foreach ($items as $it) {
        $filas .= '<tr>'
                . '<td style="padding:10px 0;border-bottom:1px solid #E2E8F0;"><strong>' . h($it['nombre_producto']) . '</strong><br><span style="color:#64748B;font-size:12px;">Talle ' . h($it['talle']) . ' · ' . h($it['color']) . '</span></td>'
                . '<td style="padding:10px 8px;border-bottom:1px solid #E2E8F0;text-align:center;">x' . (int)$it['cantidad'] . '</td>'
                . '<td style="padding:10px 0;border-bottom:1px solid #E2E8F0;text-align:right;font-weight:600;">' . money($it['subtotal']) . '</td>'
                . '</tr>';
    }
    $urlPedido = BASE_URL . '/cuenta/pedido_detalle.php?id=' . (int)$pedido['id'];
    $cuponLinea = $pedido['cupon_codigo']
        ? '<tr><td style="color:#64748B;">Cupón ' . h($pedido['cupon_codigo']) . '</td><td style="text-align:right;color:#16A34A;">-' . money($pedido['cupon_descuento']) . '</td></tr>'
        : '';

    $inner = '
        <h2 style="margin:0 0 6px;font-size:20px;">¡Gracias por tu compra, ' . h($pedido['nombre_contacto']) . '!</h2>
        <p style="margin:0 0 18px;color:#64748B;">Recibimos tu pedido. Este correo es tu comprobante.</p>
        <div style="background:#F5F3FF;border-radius:10px;padding:14px 16px;margin-bottom:18px;display:flex;justify-content:space-between;">
            <div><div style="font-size:12px;color:#64748B;">Número de pedido</div><strong style="font-size:17px;">#' . h($pedido['numero']) . '</strong></div>
            <div style="text-align:right;"><div style="font-size:12px;color:#64748B;">Estado</div><span style="display:inline-block;background:#FEF3C7;color:#B45309;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;">' . h(estado_pedido_label($pedido['estado'])) . '</span></div>
        </div>
        <table style="width:100%;border-collapse:collapse;margin-bottom:14px;">
            <thead><tr style="color:#64748B;font-size:12px;text-align:left;"><th style="padding-bottom:6px;border-bottom:1px solid #E2E8F0;">Artículo</th><th style="padding-bottom:6px;border-bottom:1px solid #E2E8F0;text-align:center;">Cant.</th><th style="padding-bottom:6px;border-bottom:1px solid #E2E8F0;text-align:right;">Precio</th></tr></thead>
            <tbody>' . $filas . '</tbody>
        </table>
        <table style="width:100%;font-size:13px;line-height:1.8;margin-bottom:16px;">
            <tr><td style="color:#64748B;">Subtotal</td><td style="text-align:right;">' . money((float)$pedido['subtotal'] + (float)$pedido['descuento_total']) . '</td></tr>
            <tr><td style="color:#64748B;">Descuentos</td><td style="text-align:right;color:#16A34A;">-' . money($pedido['descuento_total']) . '</td></tr>
            ' . $cuponLinea . '
            <tr><td style="color:#64748B;">Envío (' . h($pedido['tipo_envio'] ?? 'estándar') . ')</td><td style="text-align:right;">' . money($pedido['costo_envio']) . '</td></tr>
            <tr><td style="font-weight:700;font-size:16px;padding-top:6px;">Total</td><td style="text-align:right;font-weight:700;font-size:16px;padding-top:6px;">' . money($pedido['total']) . '</td></tr>
        </table>
        <div style="background:#F8FAFC;border-radius:8px;padding:12px;font-size:13px;color:#334155;margin-bottom:20px;">
            <strong>Entrega:</strong> ' . h($pedido['direccion_entrega']) . ', ' . h($pedido['localidad']) . ', ' . h($pedido['provincia']) . ' (CP ' . h($pedido['cp']) . ')
        </div>
        <div style="text-align:center;">
            <a href="' . h($urlPedido) . '" style="display:inline-block;background:#4F46E5;color:#FFFFFF;text-decoration:none;padding:11px 24px;border-radius:8px;font-weight:600;">Ver mi pedido</a>
        </div>';

    notificacion_encolar((int)$pedido['id'], $pedido['usuario_id'] ?? null, $pedido['email_contacto'], $asunto, mail_wrapper_html($inner), 'confirmacion');
}

function mail_cambio_estado_pedido(array $pedido, string $nuevo_estado): void
{
    $asunto = 'Tu pedido #' . $pedido['numero'] . ' cambió de estado: ' . $nuevo_estado;
    $urlPedido = BASE_URL . '/cuenta/pedido_detalle.php?id=' . (int)$pedido['id'];
    $inner = '
        <h2 style="margin:0 0 8px;">Actualización de tu pedido #' . h($pedido['numero']) . '</h2>
        <p>El estado de tu pedido ahora es: <strong>' . h($nuevo_estado) . '</strong>.</p>
        <p style="margin-top:18px;"><a href="' . h($urlPedido) . '" style="display:inline-block;background:#4F46E5;color:#FFFFFF;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:600;">Ver detalle del pedido</a></p>';
    notificacion_encolar((int)$pedido['id'], $pedido['usuario_id'] ?? null, $pedido['email_contacto'], $asunto, mail_wrapper_html($inner), 'estado');
}

function mail_reclamo_actualizado(array $reclamo, string $mensaje): void
{
    $num = $reclamo['numero'] ?: generar_numero_reclamo((int)$reclamo['id']);
    $asunto = 'Actualización de reclamo #' . $num . ' (Pedido #' . $reclamo['pedido_numero'] . ')';
    $urlRec = BASE_URL . '/cuenta/reclamos.php?id=' . (int)$reclamo['id'];
    $inner = '
        <h2 style="margin:0 0 8px;">Reclamo #' . h($num) . '</h2>
        <p>' . nl2br(h($mensaje)) . '</p>
        <p style="margin-top:18px;"><a href="' . h($urlRec) . '" style="display:inline-block;background:#4F46E5;color:#FFFFFF;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:600;">Ver reclamo</a></p>';
    notificacion_encolar((int)$reclamo['pedido_id'], (int)$reclamo['usuario_id'], $reclamo['cliente_email'], $asunto, mail_wrapper_html($inner), 'reclamo', (int)$reclamo['id']);
}

function mail_recuperacion_password(string $email, string $token): void
{
    $link = BASE_URL . '/restablecer.php?token=' . urlencode($token);
    $asunto = 'Recuperación de contraseña - TuTienda';
    $inner = '
        <h2 style="margin:0 0 8px;">Recuperación de contraseña</h2>
        <p>Recibimos una solicitud para restablecer tu contraseña. Este enlace es válido por 60 minutos y de un solo uso:</p>
        <p style="margin:18px 0;"><a href="' . h($link) . '" style="display:inline-block;background:#4F46E5;color:#FFFFFF;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:600;">Crear nueva contraseña</a></p>
        <p style="font-size:12px;color:#64748B;">Si no solicitaste este cambio, podés ignorar este mensaje.</p>';
    notificacion_encolar(null, null, $email, $asunto, mail_wrapper_html($inner), 'recuperacion');
}
