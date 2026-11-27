<?php
require_once __DIR__ . '/../includes/pedidos.php';
require_once __DIR__ . '/../includes/pagos.php';

$usuario = require_login();

$numero = trim($_GET['numero'] ?? '');
$pedido = $numero ? pedido_obtener_por_numero($numero) : null;

if (!$pedido || (int)$pedido['usuario_id'] !== (int)$usuario['id']) {
    http_response_code(404);
    $titulo = 'Pedido no encontrado';
    require __DIR__ . '/../header.php';
    echo '<div class="card" style="text-align:center;padding:42px;"><h2>Pedido no encontrado</h2><a class="btn btn-primario" href="' . BASE_URL . '/cuenta/pedidos.php">Ir a mis pedidos</a></div>';
    require __DIR__ . '/../footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cancelar_pedido') {
    csrf_check();
    if ($pedido['estado'] === 'pendiente_pago') {
        pedido_cancelar((int)$pedido['id'], (int)$usuario['id'], 'Cancelado por el cliente tras rechazo de pago', 'cliente');
        flash_set('info', 'El pedido fue cancelado y se liberó el stock reservado.');
        redirect(BASE_URL . '/pedido/retorno.php?numero=' . urlencode($pedido['numero']));
    }
}

// Reconciliación automática si el navegador volvió antes que el webhook
$simEstado = null;
if ($pedido['estado'] === 'pendiente_pago' && $pedido['estado_pago'] === 'pendiente') {
    // Sólo reconciliamos si existe estado en el simulador; si el usuario eligió "dejar pendiente", sigue pendiente
    pago_reconciliar_pendientes(1, $pedido['numero']);
    $pedido = pedido_obtener_por_numero($numero);
}

$estadoPago = $pedido['estado_pago'];
$estadoPed  = $pedido['estado'];
$verificando = ($estadoPed === 'pendiente_pago' && $estadoPago === 'pendiente');

$titulo = 'Confirmación #' . $pedido['numero'];
$modoCheckoutHeader = true;
$ocultarFooter = true;
require __DIR__ . '/../header.php';
?>

<div class="stepper">
    <div class="step-item done"><div class="step-circle">&#10003;</div><div class="step-label">Datos</div></div>
    <div class="step-line done"></div>
    <div class="step-item done"><div class="step-circle">&#10003;</div><div class="step-label">Envío</div></div>
    <div class="step-line done"></div>
    <div class="step-item done"><div class="step-circle">&#10003;</div><div class="step-label">Pago</div></div>
    <div class="step-line done"></div>
    <div class="step-item active"><div class="step-circle">4</div><div class="step-label">Confirmación</div></div>
</div>

<div class="card" style="max-width:560px;margin:0 auto;text-align:center;padding:38px 32px;">
    <?php if ($estadoPago === 'aprobado'): ?>
        <div style="width:58px;height:58px;border-radius:50%;background:var(--success-bg);color:var(--success);display:inline-flex;align-items:center;justify-content:center;font-size:1.7rem;margin-bottom:14px;">&#10003;</div>
        <h1 style="margin:0 0 6px;font-size:1.55rem;font-weight:800;">¡Gracias por tu compra!</h1>
        <p style="margin:0 0 20px;color:var(--muted);">Recibimos tu pago. Te enviamos el detalle por correo.</p>
    <?php elseif ($estadoPed === 'cancelado'): ?>
        <div style="width:58px;height:58px;border-radius:50%;background:var(--danger-bg);color:var(--danger);display:inline-flex;align-items:center;justify-content:center;font-size:1.7rem;margin-bottom:14px;">&times;</div>
        <h1 style="margin:0 0 6px;font-size:1.55rem;font-weight:800;">Pedido cancelado</h1>
        <p style="margin:0 0 20px;color:var(--muted);"><?= h($pedido['motivo_cancelacion'] ?? 'El pedido fue cancelado y el stock fue repuesto.') ?></p>
    <?php elseif ($estadoPago === 'rechazado'): ?>
        <div style="width:58px;height:58px;border-radius:50%;background:var(--danger-bg);color:var(--danger);display:inline-flex;align-items:center;justify-content:center;font-size:1.7rem;margin-bottom:14px;">&times;</div>
        <h1 style="margin:0 0 6px;font-size:1.55rem;font-weight:800;">El pago fue rechazado</h1>
        <p style="margin:0 0 20px;color:var(--muted);">No se realizó ningún cobro. Podés reintentar con el simulador o cancelar el pedido.</p>
    <?php else: ?>
        <div style="width:58px;height:58px;border-radius:50%;background:var(--warning-bg);color:var(--warning);display:inline-flex;align-items:center;justify-content:center;font-size:1.7rem;margin-bottom:14px;">&#128338;</div>
        <h1 style="margin:0 0 6px;font-size:1.55rem;font-weight:800;">Estamos verificando tu pago</h1>
        <p style="margin:0 0 20px;color:var(--muted);">Volviste del simulador y el sistema consulta el estado real confirmado en el servidor.</p>
    <?php endif; ?>

    <div style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:16px 20px;text-align:left;margin-bottom:22px;">
        <div class="resumen-linea"><span>Pedido</span><strong>#<?= h($pedido['numero']) ?></strong></div>
        <div class="resumen-linea"><span>Total</span><strong><?= money($pedido['total']) ?></strong></div>
        <div class="resumen-linea">
            <span>Estado</span>
            <span class="badge-estado estado-<?= h($estadoPed) ?>"><?= h(estado_pedido_label($estadoPed)) ?></span>
        </div>
    </div>

    <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
        <?php if ($estadoPago === 'aprobado'): ?>
            <a class="btn btn-primario" href="<?= BASE_URL ?>/cuenta/pedido_detalle.php?id=<?= $pedido['id'] ?>">Ver mi pedido</a>
            <a class="btn btn-secundario" href="<?= BASE_URL ?>/index.php">Seguir comprando</a>
        <?php elseif ($estadoPago === 'rechazado' && $estadoPed === 'pendiente_pago'): ?>
            <a class="btn btn-primario" href="<?= PASARELA_URL ?>/iniciar.php?<?= http_build_query(['pedido' => $pedido['numero'], 'monto' => $pedido['total'], 'return' => BASE_URL . '/pedido/retorno.php?numero=' . $pedido['numero']]) ?>">Reintentar pago</a>
            <form method="post" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cancelar_pedido">
                <button type="submit" class="btn btn-outline-peligro">Cancelar pedido</button>
            </form>
        <?php elseif ($verificando): ?>
            <a class="btn btn-primario" href="<?= BASE_URL ?>/pedido/retorno.php?numero=<?= h($pedido['numero']) ?>">Actualizar estado</a>
            <a class="btn btn-secundario" href="<?= BASE_URL ?>/cuenta/pedido_detalle.php?id=<?= $pedido['id'] ?>">Ver mi pedido</a>
        <?php else: ?>
            <a class="btn btn-primario" href="<?= BASE_URL ?>/cuenta/pedido_detalle.php?id=<?= $pedido['id'] ?>">Ver mi pedido</a>
            <a class="btn btn-secundario" href="<?= BASE_URL ?>/index.php">Ir al inicio</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($verificando): ?>
<script>setTimeout(() => location.reload(), 4000);</script>
<?php endif; ?>

<?php require __DIR__ . '/../footer.php'; ?>
