<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/reclamos.php';
require_permiso('reclamos.gestionar');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$reclamo = reclamo_obtener($id);

if ($reclamo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'enviar_mensaje') {
        $texto = trim($_POST['mensaje'] ?? '');
        $interno = isset($_POST['interno']);
        $adjunto = !empty($_FILES['adjunto']['tmp_name']) ? reclamo_subir_adjunto($_FILES['adjunto']) : null;
        $res = reclamo_agregar_mensaje($id, (int)$usuarioAdmin['id'], $texto, $interno, $adjunto);
        flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? ($interno ? 'Nota interna agregada.' : 'Respuesta enviada al cliente.') : $res['error']);
    } elseif ($accion === 'actualizar_gestion') {
        $est = $_POST['estado'] ?? $reclamo['estado'];
        if (!in_array($est, ['abierto', 'en_proceso', 'resuelto', 'rechazado'], true)) {
            $est = $reclamo['estado'];
        }
        $asig = ($_POST['asignado_a'] ?? '') !== '' ? (int)$_POST['asignado_a'] : null;
        $prio = $_POST['prioridad'] ?? 'normal';
        if (!in_array($prio, ['baja', 'normal', 'alta'], true)) {
            $prio = 'normal';
        }
        $cambioEstado = ($est !== $reclamo['estado']);
        db()->prepare('UPDATE reclamos SET estado = ?, asignado_a = ?, prioridad = ? WHERE id = ?')->execute([$est, $asig, $prio, $id]);
        if ($cambioEstado) {
            $recAct = reclamo_obtener($id);
            mail_reclamo_actualizado($recAct, 'Tu reclamo ' . $recAct['numero'] . ' cambió de estado a: ' . estado_reclamo_label($est) . '.');
        }
        flash_set('success', 'Gestión del reclamo actualizada.');
    } elseif ($accion === 'resolver') {
        $resultado = $_POST['resultado'] ?? 'Cambio de producto';
        $estadoFin = ($resultado === 'Rechazado (sin lugar)') ? 'rechazado' : 'resuelto';
        $detalle = trim($_POST['detalle'] ?? '');
        $cancelar = isset($_POST['reponer_stock']) && tiene_permiso('pedidos.cancelar');
        reclamo_resolver($id, (int)$usuarioAdmin['id'], $estadoFin, $resultado, $detalle, $cancelar);
        flash_set('success', 'Reclamo resuelto y cliente notificado.');
    }
    redirect('reclamo_detalle.php?id=' . $id);
}

$titulo = 'Detalle del reclamo';
$seccion_activa = 'reclamos.php';
require __DIR__ . '/_layout_top.php';

if (!$reclamo) {
    echo '<div class="card">Reclamo no encontrado. <a href="reclamos.php">Volver</a></div>';
    require __DIR__ . '/_layout_bottom.php';
    exit;
}

$reclamo = reclamo_obtener($id);
$mensajes = reclamo_mensajes($id, true);
$staff = db()->query("SELECT u.id, u.nombre FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE r.nombre IN ('administrador','operador') AND u.activo = 1 ORDER BY u.nombre")->fetchAll();
$num = $reclamo['numero'] ?: generar_numero_reclamo($id);
?>

<div class="page-head">
    <div>
        <div class="page-kicker"><a href="reclamos.php" style="color:var(--muted);">Reclamos</a> &rsaquo; #<?= h($num) ?></div>
        <div style="display:flex;align-items:center;gap:12px;">
            <h1 class="page-title">Reclamo #<?= h($num) ?></h1>
            <span class="badge-estado estado-<?= h($reclamo['estado']) ?>"><?= h(estado_reclamo_label($reclamo['estado'])) ?></span>
        </div>
        <div style="font-size:.82rem;color:var(--muted);margin-top:2px;">
            Creado el <?= date('d/m/Y', strtotime($reclamo['created_at'])) ?> por <?= h($reclamo['cliente_nombre']) ?> &middot; <?= h($reclamo['motivo']) ?>
        </div>
    </div>
</div>

<div class="split-2col">
    <div class="card">
        <h3 class="card-title">Conversación</h3>
        <div class="chat-thread">
            <?php foreach ($mensajes as $m):
                $esStaff = in_array($m['autor_rol'], ['administrador', 'operador'], true);
                $cls = $m['interno'] ? 'internal' : ($esStaff ? 'mine' : 'theirs');
            ?>
            <div class="chat-bubble <?= $cls ?>">
                <?php if ($m['interno']): ?><strong>Nota interna (el cliente no la ve):</strong> <?php endif; ?>
                <?= nl2br(h($m['texto'])) ?>
                <?php if ($m['adjunto']): ?>
                    <div style="margin-top:8px;">
                        <a href="<?= BASE_URL ?>/uploads/reclamos/<?= h($m['adjunto']) ?>" target="_blank">
                            <img src="<?= BASE_URL ?>/uploads/reclamos/<?= h($m['adjunto']) ?>" style="max-width:140px;border-radius:8px;">
                        </a>
                    </div>
                <?php endif; ?>
                <div class="chat-meta"><?= h($m['autor_nombre']) ?> &middot; <?= date('d/m H:i', strtotime($m['created_at'])) ?></div>
            </div>
            <?php endforeach; ?>
        </div>

        <form method="post" enctype="multipart/form-data" style="margin-top:18px;border-top:1px solid var(--border);padding-top:16px;">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="enviar_mensaje">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div style="display:flex;gap:8px;align-items:center;">
                <input type="text" name="mensaje" class="form-control" placeholder="Escribí respuesta al cliente..." style="flex:1;">
                <label class="btn btn-secundario btn-sm" style="margin:0;" title="Adjuntar imagen">
                    <?= ui_icon('upload') ?><input type="file" name="adjunto" accept="image/*" style="display:none;">
                </label>
                <button type="submit" class="btn btn-primario">Enviar</button>
            </div>
            <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;color:var(--muted);margin-top:8px;cursor:pointer;">
                <input type="checkbox" name="interno" value="1"> Nota interna (no visible al cliente)
            </label>
        </form>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px;">
        <form method="post" class="card">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="actualizar_gestion">
            <input type="hidden" name="id" value="<?= $id ?>">
            <h3 class="card-title">Gestión</h3>
            <div class="form-group">
                <label class="form-label">Estado</label>
                <select name="estado" class="form-control">
                    <option value="abierto" <?= $reclamo['estado'] === 'abierto' ? 'selected' : '' ?>>Abierto</option>
                    <option value="en_proceso" <?= $reclamo['estado'] === 'en_proceso' ? 'selected' : '' ?>>En análisis</option>
                    <option value="resuelto" <?= $reclamo['estado'] === 'resuelto' ? 'selected' : '' ?>>Resuelto</option>
                    <option value="rechazado" <?= $reclamo['estado'] === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Asignado a</label>
                <select name="asignado_a" class="form-control">
                    <option value="">Sin asignar</option>
                    <?php foreach ($staff as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $reclamo['asignado_a'] == $s['id'] ? 'selected' : '' ?>><?= h($s['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Prioridad</label>
                <select name="prioridad" class="form-control">
                    <option value="baja" <?= $reclamo['prioridad'] === 'baja' ? 'selected' : '' ?>>Baja</option>
                    <option value="normal" <?= $reclamo['prioridad'] === 'normal' ? 'selected' : '' ?>>Normal</option>
                    <option value="alta" <?= $reclamo['prioridad'] === 'alta' ? 'selected' : '' ?>>Alta</option>
                </select>
            </div>
            <button type="submit" class="btn btn-secundario btn-block">Guardar gestión</button>
        </form>

        <form method="post" class="card">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="resolver">
            <input type="hidden" name="id" value="<?= $id ?>">
            <h3 class="card-title">Resolución</h3>
            <div class="form-group">
                <label class="form-label">Resultado</label>
                <select name="resultado" class="form-control">
                    <option value="Cambio de producto">Cambio de producto</option>
                    <option value="Reintegro / Cancelación">Reintegro / Cancelación</option>
                    <option value="Rechazado (sin lugar)">Rechazado (sin lugar)</option>
                    <option value="Sin acción">Sin acción</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Detalle</label>
                <textarea name="detalle" class="form-control" rows="3" placeholder="Se coordina cambio o cancelación..."><?= h($reclamo['respuesta_admin'] ?? '') ?></textarea>
            </div>
            <?php if (tiene_permiso('pedidos.cancelar') && in_array($reclamo['pedido_estado'], ['pendiente_pago', 'pagado'], true)): ?>
            <label style="display:flex;align-items:center;gap:8px;font-size:.84rem;margin-bottom:14px;cursor:pointer;">
                <input type="checkbox" name="reponer_stock" value="1"> Cancelar pedido y reponer stock (idempotente)
            </label>
            <?php endif; ?>
            <button type="submit" class="btn btn-exito btn-block">Resolver y notificar al cliente</button>
        </form>

        <div class="card">
            <h3 class="card-title">Pedido vinculado</h3>
            <div style="font-weight:700;">#<?= h($reclamo['pedido_numero']) ?> &middot; <?= h(estado_pedido_label($reclamo['pedido_estado'])) ?></div>
            <?php if ($reclamo['item_nombre']): ?>
                <div style="font-size:.82rem;color:var(--muted);margin:4px 0 8px;">
                    <?= h($reclamo['item_nombre']) ?> &middot; <?= h($reclamo['item_talle']) ?> &middot; <?= h($reclamo['item_color']) ?> &middot; x<?= (int)$reclamo['item_cantidad'] ?>
                </div>
            <?php endif; ?>
            <a href="pedido_detalle.php?id=<?= $reclamo['pedido_id'] ?>" style="font-size:.86rem;font-weight:600;">Ver pedido &rarr;</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
