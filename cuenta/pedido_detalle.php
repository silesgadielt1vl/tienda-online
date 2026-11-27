<?php
require_once __DIR__ . '/../includes/pedidos.php';

$usuario = require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pedido = pedido_obtener_por_id($id);

if (!$pedido || (int)$pedido['usuario_id'] !== (int)$usuario['id']) {
    http_response_code(403);
    $titulo = 'No autorizado';
    require __DIR__ . '/../header.php';
    echo '<div class="card" style="text-align:center;padding:42px;"><h2>Acceso restringido</h2><p style="color:var(--muted);">No tenés permiso para consultar este pedido.</p><a class="btn btn-primario" href="' . BASE_URL . '/cuenta/pedidos.php">Volver a mis pedidos</a></div>';
    require __DIR__ . '/../footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cancelar_pedido') {
    csrf_check();
    if ($pedido['estado'] === 'pendiente_pago') {
        $motivo = trim($_POST['motivo'] ?? 'Cancelado por el cliente');
        pedido_cancelar($id, (int)$usuario['id'], $motivo, 'cliente');
        flash_set('success', 'Pedido cancelado y stock repuesto.');
    } else {
        flash_set('error', 'Este pedido ya no puede cancelarse directamente. Iniciá un reclamo.');
    }
    redirect(BASE_URL . '/cuenta/pedido_detalle.php?id=' . $id);
}

$items = pedido_obtener_items($id);
$historial = pedido_obtener_historial($id);

$puedeCancelar = $pedido['estado'] === 'pendiente_pago';
$puedeReclamar = in_array($pedido['estado'], ['pagado', 'preparado', 'entregado'], true);

$pasosOrden = ['pendiente_pago' => 1, 'pagado' => 2, 'preparado' => 3, 'entregado' => 4];
$histPorEstado = [];
foreach ($historial as $h2) {
    $histPorEstado[$h2['estado']] = $h2;
}

$titulo = 'Pedido #' . $pedido['numero'];
$cuentaSeccion = 'pedidos';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <div style="margin-bottom:8px;"><a href="<?= BASE_URL ?>/cuenta/pedidos.php" style="font-size:.86rem;font-weight:600;">&larr; Volver a Mis pedidos</a></div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px;flex-wrap:wrap;">
            <div>
                <h1 style="margin:0;font-size:1.65rem;font-weight:800;">Pedido #<?= h($pedido['numero']) ?></h1>
                <div style="font-size:.84rem;color:var(--muted);">Realizado el <?= h(date('d/m/Y H:i', strtotime($pedido['created_at']))) ?></div>
            </div>
            <div style="display:flex;gap:8px;">
                <span class="badge-estado estado-<?= h($pedido['estado']) ?>"><?= h(estado_pedido_label($pedido['estado'])) ?></span>
                <span class="badge-estado estado-<?= h($pedido['estado_pago']) ?>"><?= h(estado_pago_label($pedido['estado_pago'])) ?></span>
            </div>
        </div>

        <div class="split-2col">
            <div style="display:flex;flex-direction:column;gap:18px;">
                <div class="card">
                    <h3 class="card-title">Seguimiento del pedido</h3>
                    <ul class="timeline">
                        <?php
                        $etapas = [
                            ['pendiente_pago', 'Pedido creado · Pendiente de pago'],
                            ['pagado', 'Pago aprobado'],
                            ['preparado', 'Preparado'],
                            ['entregado', 'Entregado'],
                        ];
                        $actualIdx = $pasosOrden[$pedido['estado']] ?? 0;
                        foreach ($etapas as $idx => [$cod, $label]):
                            $nPaso = $idx + 1;
                            $cls = '';
                            if ($pedido['estado'] === 'cancelado') {
                                $cls = isset($histPorEstado[$cod]) ? 'done' : '';
                            } else {
                                if ($nPaso < $actualIdx || $pedido['estado'] === 'entregado') $cls = 'done';
                                elseif ($nPaso === $actualIdx) $cls = 'current';
                            }
                        ?>
                        <li class="<?= $cls ?>">
                            <span class="timeline-dot"></span>
                            <div style="font-weight:600;font-size:.9rem;"><?= h($label) ?></div>
                            <div style="font-size:.78rem;color:var(--muted);">
                                <?= isset($histPorEstado[$cod]) ? h(date('d/m/Y H:i', strtotime($histPorEstado[$cod]['created_at']))) : 'Pendiente' ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                        <?php if ($pedido['estado'] === 'cancelado'): ?>
                        <li class="cancelled">
                            <span class="timeline-dot"></span>
                            <div style="font-weight:700;color:var(--danger);">Cancelado</div>
                            <div style="font-size:.82rem;color:var(--muted);">
                                <?= isset($histPorEstado['cancelado']) ? h(date('d/m/Y H:i', strtotime($histPorEstado['cancelado']['created_at']))) . ' · ' : '' ?>
                                <?= h($pedido['motivo_cancelacion'] ?? '') ?>
                            </div>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="card" style="padding:0;overflow:hidden;">
                    <div style="padding:16px 20px;border-bottom:1px solid var(--border);font-weight:700;">Artículos</div>
                    <table class="tabla">
                        <thead>
                            <tr><th>Artículo</th><th>Cant.</th><th>Precio pagado</th><th>Subtotal</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:12px;">
                                        <img src="<?= BASE_URL ?>/uploads/productos/<?= h($it['imagen']) ?>" style="width:46px;height:46px;border-radius:8px;object-fit:cover;background:#F1F5F9;">
                                        <div>
                                            <div style="font-weight:700;"><?= h($it['nombre_producto']) ?></div>
                                            <div style="font-size:.78rem;color:var(--muted);">Talle <?= h($it['talle']) ?> &middot; <?= h($it['color']) ?></div>
                                            <?php if ($it['producto_estado'] !== 'activo'): ?>
                                                <span class="pill pill-neutral" style="margin-top:4px;font-size:.7rem;">Ya no se comercializa</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?= (int)$it['cantidad'] ?></td>
                                <td><?= money($it['precio_unitario']) ?></td>
                                <td><strong><?= money($it['subtotal']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="display:flex;flex-direction:column;gap:16px;">
                <div class="card">
                    <h3 class="card-title">Resumen</h3>
                    <div class="resumen-linea"><span>Subtotal</span><span><?= money($pedido['subtotal'] + $pedido['descuento_total']) ?></span></div>
                    <?php if ($pedido['descuento_total'] > 0): ?>
                        <div class="resumen-linea"><span>Descuentos</span><span style="color:var(--success);">-<?= money($pedido['descuento_total']) ?></span></div>
                    <?php endif; ?>
                    <?php if ($pedido['cupon_codigo']): ?>
                        <div class="resumen-linea"><span>Cupón <?= h($pedido['cupon_codigo']) ?></span><span style="color:var(--success);">-<?= money($pedido['cupon_descuento']) ?></span></div>
                    <?php endif; ?>
                    <div class="resumen-linea"><span>Envío <?= h($pedido['tipo_envio'] ?? 'estándar') ?></span><span><?= money($pedido['costo_envio']) ?></span></div>
                    <div class="resumen-total"><span>Total</span><span><?= money($pedido['total']) ?></span></div>
                </div>

                <div class="card">
                    <h3 class="card-title">Entrega</h3>
                    <div style="font-weight:600;"><?= h($pedido['nombre_contacto']) ?></div>
                    <div style="color:var(--muted);font-size:.86rem;margin-top:2px;">
                        <?= h($pedido['direccion_entrega']) ?>, <?= h($pedido['localidad']) ?>, <?= h($pedido['provincia']) ?><br>
                        CP <?= h($pedido['cp']) ?> &middot; Envío <?= h($pedido['tipo_envio'] ?? 'estándar') ?>
                    </div>
                </div>

                <div class="card">
                    <h3 class="card-title">Pago</h3>
                    <div style="font-size:.86rem;color:var(--muted);">
                        Pasarela simulada &middot; Estado: <strong style="color:var(--text);"><?= h(estado_pago_label($pedido['estado_pago'])) ?></strong>
                    </div>
                    <?php if ($pedido['estado'] === 'pendiente_pago'): ?>
                        <a class="btn btn-primario btn-sm btn-block" style="margin-top:12px;"
                           href="<?= PASARELA_URL ?>/iniciar.php?<?= http_build_query(['pedido' => $pedido['numero'], 'monto' => $pedido['total'], 'return' => BASE_URL . '/pedido/retorno.php?numero=' . $pedido['numero']]) ?>">
                            Ir a pagar ahora
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($puedeReclamar || $puedeCancelar): ?>
                <div class="card">
                    <h3 class="card-title">¿Necesitás ayuda?</h3>
                    <?php if ($puedeReclamar): ?>
                        <a class="btn btn-outline-primary btn-block" href="<?= BASE_URL ?>/cuenta/reclamo.php?pedido_id=<?= $pedido['id'] ?>" style="margin-bottom:10px;">
                            Iniciar un reclamo
                        </a>
                    <?php endif; ?>
                    <?php if ($puedeCancelar): ?>
                        <form method="post" onsubmit="return confirm('¿Seguro que querés cancelar este pedido y liberar el stock?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="cancelar_pedido">
                            <input type="hidden" name="motivo" value="A pedido del cliente">
                            <button type="submit" class="btn btn-outline-peligro btn-block">Cancelar pedido</button>
                        </form>
                        <p style="font-size:.75rem;color:var(--muted);margin:8px 0 0;">Cancelar está disponible mientras el pedido está pendiente de pago.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
