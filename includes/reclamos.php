<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pedidos.php';
require_once __DIR__ . '/mailer.php';

/**
 * Gestión integral de reclamos (Cliente + Backoffice, Wireframes Usuario pág. 11-12 y Admin pág. 10-11).
 */
function reclamo_subir_adjunto(array $file): ?string
{
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return null;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        return null;
    }
    $dir = __DIR__ . '/../uploads/reclamos';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $nombre = 'rec-' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $dir . '/' . $nombre)) {
        return $nombre;
    }
    return null;
}

function reclamo_crear(
    int $usuario_id,
    int $pedido_id,
    ?int $pedido_item_id,
    ?int $motivo_id,
    string $motivo_texto,
    string $descripcion,
    string $solucion_esperada = 'Cambio del producto',
    ?string $adjunto = null
): array {
    $pedido = pedido_obtener_por_id($pedido_id);
    if (!$pedido || (int)$pedido['usuario_id'] !== $usuario_id) {
        return ['ok' => false, 'error' => 'Pedido no válido.'];
    }
    if ($pedido['estado_pago'] !== 'aprobado' && !in_array($pedido['estado'], ['pagado', 'preparado', 'entregado'], true)) {
        return ['ok' => false, 'error' => 'Solo podés reclamar pedidos propios que ya fueron pagados.'];
    }
    if (strlen(trim($descripcion)) < 5) {
        return ['ok' => false, 'error' => 'Contanos el detalle del problema (mínimo 5 caracteres).'];
    }

    if ($motivo_id) {
        $mStmt = db()->prepare('SELECT nombre FROM motivos_reclamo WHERE id = ?');
        $mStmt->execute([$motivo_id]);
        $mNom = $mStmt->fetchColumn();
        if ($mNom) $motivo_texto = $mNom;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO reclamos (numero, pedido_id, pedido_item_id, usuario_id, motivo_id, motivo, solucion_esperada, estado, prioridad)
             VALUES (?, ?, ?, ?, ?, ?, ?, "abierto", "normal")'
        );
        $ins->execute([
            'TMP-' . bin2hex(random_bytes(4)),
            $pedido_id, $pedido_item_id ?: null, $usuario_id, $motivo_id ?: null,
            $motivo_texto, $solucion_esperada,
        ]);
        $reclamoId = (int)$pdo->lastInsertId();
        $numero = generar_numero_reclamo($reclamoId);
        $pdo->prepare('UPDATE reclamos SET numero = ? WHERE id = ?')->execute([$numero, $reclamoId]);

        $pdo->prepare('INSERT INTO reclamo_mensajes (reclamo_id, autor_id, texto, interno, adjunto) VALUES (?, ?, ?, 0, ?)')
            ->execute([$reclamoId, $usuario_id, trim($descripcion), $adjunto]);

        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo registrar el reclamo.'];
    }

    $rec = reclamo_obtener($reclamoId);
    mail_reclamo_actualizado($rec, 'Recibimos tu reclamo ' . $numero . '. Nuestro equipo lo revisará pronto.');
    return ['ok' => true, 'error' => null, 'reclamo' => $rec];
}

function reclamo_obtener(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT r.*, p.numero AS pedido_numero, p.estado AS pedido_estado, p.total AS pedido_total,
                u.nombre AS cliente_nombre, u.email AS cliente_email, u.telefono AS cliente_telefono,
                ua.nombre AS asignado_nombre,
                pi.nombre_producto AS item_nombre, pi.talle AS item_talle, pi.color AS item_color, pi.cantidad AS item_cantidad
         FROM reclamos r
         JOIN pedidos p ON p.id = r.pedido_id
         JOIN usuarios u ON u.id = r.usuario_id
         LEFT JOIN usuarios ua ON ua.id = r.asignado_a
         LEFT JOIN pedido_items pi ON pi.id = r.pedido_item_id
         WHERE r.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row && empty($row['numero'])) {
        $row['numero'] = generar_numero_reclamo((int)$row['id']);
    }
    return $row ?: null;
}

function reclamo_mensajes(int $reclamo_id, bool $incluirInternos = false): array
{
    $sql = 'SELECT rm.*, u.nombre AS autor_nombre, ro.nombre AS autor_rol
            FROM reclamo_mensajes rm
            JOIN usuarios u ON u.id = rm.autor_id
            JOIN roles ro ON ro.id = u.rol_id
            WHERE rm.reclamo_id = ?';
    if (!$incluirInternos) {
        $sql .= ' AND rm.interno = 0';
    }
    $sql .= ' ORDER BY rm.id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$reclamo_id]);
    return $stmt->fetchAll();
}

function reclamo_agregar_mensaje(int $reclamo_id, int $autor_id, string $texto, bool $interno = false, ?string $adjunto = null): array
{
    $texto = trim($texto);
    if ($texto === '' && !$adjunto) {
        return ['ok' => false, 'error' => 'Escribí un mensaje o adjuntá una imagen.'];
    }
    $rec = reclamo_obtener($reclamo_id);
    if (!$rec) {
        return ['ok' => false, 'error' => 'Reclamo no encontrado.'];
    }
    db()->prepare('INSERT INTO reclamo_mensajes (reclamo_id, autor_id, texto, interno, adjunto) VALUES (?, ?, ?, ?, ?)')
        ->execute([$reclamo_id, $autor_id, $texto ?: '(Archivo adjunto)', $interno ? 1 : 0, $adjunto]);

    if (!$interno && (int)$autor_id !== (int)$rec['usuario_id']) {
        if ($rec['estado'] === 'abierto') {
            db()->prepare('UPDATE reclamos SET estado = "en_proceso" WHERE id = ?')->execute([$reclamo_id]);
        }
        mail_reclamo_actualizado($rec, "Nueva respuesta de atención al cliente:\n" . $texto);
    }
    return ['ok' => true, 'error' => null];
}

function reclamo_resolver(
    int $reclamo_id,
    int $admin_id,
    string $estado,
    string $resolucion,
    string $detalle,
    bool $cancelarYReponer = false
): array {
    $rec = reclamo_obtener($reclamo_id);
    if (!$rec) {
        return ['ok' => false, 'error' => 'Reclamo no encontrado.'];
    }
    if (!in_array($estado, ['resuelto', 'rechazado', 'en_proceso', 'abierto'], true)) {
        return ['ok' => false, 'error' => 'Estado inválido.'];
    }

    if ($cancelarYReponer && $estado === 'resuelto') {
        pedido_cancelar(
            (int)$rec['pedido_id'],
            $admin_id,
            'Cancelación aprobada por reclamo ' . $rec['numero'] . ($detalle ? ': ' . $detalle : ''),
            'admin',
            true,
            true
        );
    }

    db()->prepare('UPDATE reclamos SET estado = ?, resolucion = ?, respuesta_admin = ? WHERE id = ?')
        ->execute([$estado, $resolucion, $detalle, $reclamo_id]);

    if ($detalle !== '') {
        db()->prepare('INSERT INTO reclamo_mensajes (reclamo_id, autor_id, texto, interno) VALUES (?, ?, ?, 0)')
            ->execute([$reclamo_id, $admin_id, 'Resolución (' . $resolucion . '): ' . $detalle]);
    }

    $recAct = reclamo_obtener($reclamo_id);
    mail_reclamo_actualizado($recAct, 'Tu reclamo ' . $recAct['numero'] . ' pasó a estado: ' . estado_reclamo_label($estado) . ($detalle ? '. ' . $detalle : ''));
    return ['ok' => true, 'error' => null];
}
