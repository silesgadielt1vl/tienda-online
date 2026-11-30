<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/pagos.php';
require_once __DIR__ . '/../includes/configuracion.php';
require_permiso('pedidos.ver');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pedido = pedido_obtener_por_id($id);

if ($pedido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'cambiar_estado') {
        require_permiso('pedidos.estado');
        $nuevo = $_POST['nuevo_estado'] ?? '';
        $comentario = trim($_POST['comentario'] ?? '');
        $res = pedido_cambiar_estado($id, $nuevo, (int)$usuarioAdmin['id'], $comentario ?: null, 'admin');
        flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Estado del pedido actualizado.' : $res['error']);
    } elseif ($accion === 'cancelar_modal') {
        require_permiso('pedidos.cancelar');
        $motivo = trim($_POST['motivo_cancelacion'] ?? '');
        $comInterno = trim($_POST['comentario_interno'] ?? '');
        $textoMotivo = $motivo . ($comInterno !== '' ? (' — ' . $comInterno) : '');
        $reponer = isset($_POST['reponer_stock']);
        $enviarMail = isset($_POST['enviar_mail']);
        $ok = pedido_cancelar($id, (int)$usuarioAdmin['id'], $textoMotivo ?: 'Cancelado desde backoffice', 'admin', $reponer, $enviarMail);
        flash_set($ok ? 'success' : 'error', $ok ? 'Pedido cancelado y stock repuesto.' : 'No se pudo cancelar el pedido (desde Preparado o Entregado ya no se puede cancelar).');
    } elseif ($accion === 'marcar_pago_manual') {
        require_permiso('pagos.manual');
        $res = pago_marcar_manual($id, (int)$usuarioAdmin['id']);
        flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Pedido marcado como pagado manualmente.' : $res['error']);
    }
    redirect('pedido_detalle.php?id=' . $id);
}

$titulo = 'Detalle del pedido';
$seccion_activa = 'pedidos.php';
require __DIR__ . '/_layout_top.php';

if (!$pedido) {
    echo '<div class="card">Pedido no encontrado. <a href="pedidos.php">Volver</a></div>';
    require __DIR__ . '/_layout_bottom.php';
    exit;
}

$pedido = pedido_obtener_por_id($id);
$items = pedido_obtener_items($id);
$historial = pedido_obtener_historial($id);
$eventosPago = db()->prepare('SELECT * FROM pago_eventos WHERE pedido_id = ? ORDER BY id DESC');
$eventosPago->execute([$id]);
$eventosPago = $eventosPago->fetchAll();

$reclamosPed = db()->prepare('SELECT * FROM reclamos WHERE pedido_id = ? ORDER BY id DESC');
$reclamosPed->execute([$id]);
$reclamosPed = $reclamosPed->fetchAll();

$motivosCancel = motivos_cancelacion_listar(true);
$siguienteEstado = match ($pedido['estado']) {
    'pagado'    => 'preparado',
    'preparado' => 'entregado',
    default     => null,
};
?>

<div class="page-head">
    <div>
        <div class="page-kicker"><a href="pedidos.php" style="color:var(--muted);">Pedidos</a> &rsaquo; #<?= h($pedido['numero']) ?></div>
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <h1 class="page-title">Detalle del pedido #<?= h($pedido['numero']) ?></h1>
            <span class="badge-estado estado-<?= h($pedido['estado']) ?>"><?= h(estado_pedido_label($pedido['estado'])) ?></span>
            <span class="badge-estado estado-<?= h($pedido['estado_pago']) ?>"><?= h(estado_pago_label($pedido['estado_pago'])) ?></span>
        </div>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <?php if ($siguienteEstado && tiene_permiso('pedidos.estado')): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cambiar_estado">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="nuevo_estado" value="<?= $siguienteEstado ?>">
                <button type="submit" class="btn btn-primario">&#10003; Cambiar a <?= h(estado_pedido_label($siguienteEstado)) ?></button>
            </form>
        <?php endif; ?>
        <?php if (in_array($pedido['estado'], ['pendiente_pago', 'pagado'], true) && tiene_permiso('pedidos.cancelar')): ?>
            <button type="button" class="btn btn-outline-peligro" onclick="document.getElementById('modal-cancelar').classList.add('open')">
                Cancelar pedido
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="split-2col">
    <div style="display:flex;flex-direction:column;gap:18px;">
        <div class="table-wrap">
            <table class="tabla">
                <thead>
                    <tr><th>Artículo (precio al comprar)</th><th>Variante</th><th>Cant.</th><th>Precio</th><th>Subtotal</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <img src="<?= BASE_URL ?>/uploads/productos/<?= h($it['imagen']) ?>" style="width:40px;height:40px;border-radius:6px;object-fit:cover;">
                                <div>
                                    <strong><?= h($it['nombre_producto']) ?></strong>
                                    <div style="font-size:.76rem;color:var(--muted);"><?= h($it['sku_snap'] ?? '') ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= h($it['talle']) ?> &middot; <?= h($it['color']) ?></td>
                        <td><?= (int)$it['cantidad'] ?></td>
                        <td><?= money($it['precio_unitario']) ?></td>
                        <td><strong><?= money($it['subtotal']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="grid-2" style="margin-bottom:0;">
            <div class="card">
                <h3 class="card-title">Historial de estados</h3>
                <ul class="timeline">
                    <?php foreach (array_reverse($historial) as $h2): ?>
                    <li class="<?= $h2['estado'] === 'cancelado' ? 'cancelled' : 'done' ?>">
                        <span class="timeline-dot"></span>
                        <div style="font-weight:700;font-size:.86rem;"><?= h(estado_pedido_label($h2['estado'])) ?></div>
                        <div style="font-size:.78rem;color:var(--muted);">
                            <?= date('d/m H:i', strtotime($h2['created_at'])) ?> &middot; <?= h($h2['usuario_nombre'] ?? ucfirst($h2['origen'] ?? 'Sistema')) ?>
                            <?= $h2['comentario'] ? (' · ' . h($h2['comentario'])) : '' ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="card">
                <h3 class="card-title">Eventos de pago</h3>
                <?php if (!$eventosPago): ?>
                    <p style="font-size:.84rem;color:var(--muted);margin:0 0 12px;">Sin notificaciones webhook registradas.</p>
                <?php else: foreach ($eventosPago as $ev): ?>
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--border);font-size:.82rem;">
                        <div>
                            <strong><?= date('H:i', strtotime($ev['created_at'])) ?></strong> <?= h($ev['tipo']) ?>
                            <div style="font-size:.73rem;color:var(--muted);"><?= h($ev['evento_externo_id']) ?></div>
                        </div>
                        <span class="pill <?= $ev['firma_valida'] ? ($ev['procesado'] ? 'pill-success' : 'pill-neutral') : 'pill-danger' ?>">
                            <?= $ev['firma_valida'] ? ($ev['procesado'] ? 'Válido' : 'Ignorado') : 'Firma inválida' ?>
                        </span>
                    </div>
                <?php endforeach; endif; ?>

                <?php if ($pedido['estado_pago'] !== 'aprobado' && $pedido['estado'] !== 'cancelado' && tiene_permiso('pagos.manual')): ?>
                    <form method="post" style="margin-top:14px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="marcar_pago_manual">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button type="submit" class="btn btn-secundario btn-sm btn-block">Marcar pago manual</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px;">
        <div class="card">
            <h3 class="card-title">Cliente</h3>
            <div style="font-weight:700;"><?= h($pedido['nombre_contacto']) ?></div>
            <div style="font-size:.84rem;color:var(--muted);margin:2px 0 10px;">
                <?= h($pedido['email_contacto']) ?> &middot; <?= h($pedido['telefono_contacto']) ?>
            </div>
            <?php if ($pedido['usuario_id']): ?>
                <a href="clientes.php?ver=<?= $pedido['usuario_id'] ?>" style="font-size:.84rem;font-weight:600;">Ver historial del cliente &rarr;</a>
            <?php endif; ?>
        </div>

        <div class="card">
            <h3 class="card-title">Entrega</h3>
            <div style="font-size:.86rem;line-height:1.6;">
                <?= h($pedido['direccion_entrega']) ?>, <?= h($pedido['localidad']) ?><br>
                CP <?= h($pedido['cp']) ?> &middot; <?= h($pedido['provincia']) ?><br>
                Envío <?= h($pedido['tipo_envio'] ?? 'estándar') ?> &middot; Costo guardado: <strong><?= money($pedido['costo_envio']) ?></strong>
            </div>
        </div>

        <div class="card">
            <h3 class="card-title">Totales</h3>
            <div class="resumen-linea"><span>Subtotal</span><span><?= money($pedido['subtotal'] + $pedido['descuento_total']) ?></span></div>
            <div class="resumen-linea"><span>Descuentos</span><span style="color:var(--success);">-<?= money($pedido['descuento_total']) ?></span></div>
            <?php if ($pedido['cupon_codigo']): ?>
                <div class="resumen-linea"><span>Cupón <?= h($pedido['cupon_codigo']) ?></span><span style="color:var(--success);">-<?= money($pedido['cupon_descuento']) ?></span></div>
            <?php endif; ?>
            <div class="resumen-linea"><span>Envío</span><span><?= money($pedido['costo_envio']) ?></span></div>
            <div class="resumen-total"><span>Total</span><span><?= money($pedido['total']) ?></span></div>
        </div>

        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <h3 class="card-title" style="margin:0;">Reclamos</h3>
                <span class="pill pill-neutral"><?= count($reclamosPed) ?></span>
            </div>
            <?php if (!$reclamosPed): ?>
                <p style="font-size:.84rem;color:var(--muted);margin:8px 0 0;">Sin reclamos asociados.</p>
            <?php else: foreach ($reclamosPed as $rp): ?>
                <div style="margin-top:8px;">
                    <a href="reclamo_detalle.php?id=<?= $rp['id'] ?>" style="font-weight:700;">#<?= h($rp['numero'] ?: generar_numero_reclamo((int)$rp['id'])) ?></a>
                    <span class="badge-estado estado-<?= h($rp['estado']) ?>"><?= h(estado_reclamo_label($rp['estado'])) ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<!-- Modal Cancelar pedido con motivo (Wireframe Admin pág. 9) -->
<div class="modal-backdrop" id="modal-cancelar">
    <div class="modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h2 style="margin:0;font-size:1.25rem;font-weight:800;">Cancelar pedido #<?= h($pedido['numero']) ?></h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-cancelar').classList.remove('open')">&times;</button>
        </div>

        <?php if ($pedido['estado_pago'] === 'aprobado'): ?>
        <div class="alert alert-warning" style="font-size:.84rem;">
            El pedido está <strong>Pagado</strong>. Cancelarlo repone el stock una sola vez y requiere gestionar el reintegro por fuera del sistema.
        </div>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="cancelar_modal">
            <input type="hidden" name="id" value="<?= $id ?>">

            <div class="form-group">
                <label class="form-label">Motivo de cancelación *</label>
                <?php foreach ($motivosCancel as $idx => $mc): ?>
                <label style="display:flex;align-items:center;gap:8px;padding:6px 0;font-size:.9rem;cursor:pointer;">
                    <input type="radio" name="motivo_cancelacion" value="<?= h($mc['nombre']) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                    <?= h($mc['nombre']) ?>
                </label>
                <?php endforeach; ?>
            </div>

            <div class="form-group">
                <label class="form-label">Comentario interno</label>
                <input type="text" name="comentario_interno" class="form-control" placeholder="Ej. El cliente pidió cancelar por WhatsApp">
            </div>

            <label style="display:flex;align-items:center;gap:8px;font-size:.88rem;margin:8px 0;">
                <input type="checkbox" name="reponer_stock" value="1" checked> Reponer stock de las variantes
            </label>
            <label style="display:flex;align-items:center;gap:8px;font-size:.88rem;margin:8px 0 14px;">
                <input type="checkbox" name="enviar_mail" value="1" checked> Enviar mail de cancelación con el motivo al cliente
            </label>

            <div style="display:flex;justify-content:space-between;align-items:center;">
                <button type="button" class="btn btn-secundario" onclick="document.getElementById('modal-cancelar').classList.remove('open')">Volver</button>
                <button type="submit" class="btn btn-peligro">Confirmar cancelación</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
