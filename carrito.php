<?php
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/pricing.php';
require_once __DIR__ . '/includes/configuracion.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'actualizar_item') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $cant = (int)($_POST['cantidad'] ?? 1);
        carrito_actualizar_cantidad($itemId, $cant);
    } elseif ($accion === 'actualizar') {
        foreach ($_POST['cantidad'] ?? [] as $itemId => $cant) {
            carrito_actualizar_cantidad((int)$itemId, (int)$cant);
        }
        flash_set('success', 'Carrito actualizado.');
    } elseif ($accion === 'quitar') {
        carrito_quitar_item((int)$_POST['item_id']);
        flash_set('success', 'Producto quitado del carrito.');
    } elseif ($accion === 'aplicar_cupon') {
        $_SESSION['cupon_codigo'] = trim($_POST['codigo'] ?? '');
    } elseif ($accion === 'quitar_cupon') {
        unset($_SESSION['cupon_codigo']);
    } elseif ($accion === 'simular_envio') {
        $_SESSION['sim_cp'] = trim($_POST['cp'] ?? '');
    }
    redirect(BASE_URL . '/carrito.php');
}

$carritoId = carrito_obtener_o_crear_id();
$detalle = carrito_items_detalle($carritoId);
$fusionAviso = $_SESSION['fusion_carrito_aviso'] ?? null;
unset($_SESSION['fusion_carrito_aviso']);

$user = current_user();
$cuponInfo = null;
$cuponDescuento = 0;
if (!empty($_SESSION['cupon_codigo'])) {
    $cuponInfo = validar_cupon($_SESSION['cupon_codigo'], $detalle['subtotal'], $user ? (int)$user['id'] : null);
    if ($cuponInfo['ok']) {
        $cuponDescuento = $cuponInfo['descuento'];
    }
}

$simCp = $_SESSION['sim_cp'] ?? '';
$envioSim = $simCp !== '' ? calcular_envio_detallado($simCp) : null;
$costoEnvioEst = ($envioSim && $envioSim['ok']) ? $envioSim['opciones']['estandar']['costo'] : 0;

$total = max(0, $detalle['subtotal'] - $cuponDescuento + $costoEnvioEst);
$cantUnidades = array_sum(array_column($detalle['items'], 'cantidad'));

$titulo = 'Tu carrito';
require __DIR__ . '/header.php';
?>

<div style="display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px;flex-wrap:wrap;">
    <h1 style="margin:0;font-size:1.65rem;font-weight:800;">
        Tu carrito <span style="color:var(--muted);font-weight:500;">(<?= count($detalle['items']) ?>)</span>
    </h1>
    <a href="<?= BASE_URL ?>/index.php" style="font-weight:600;font-size:.9rem;">&larr; Seguir comprando</a>
</div>

<?php if ($fusionAviso): ?>
<div class="alert alert-info" style="flex-direction:column;gap:4px;">
    <strong>¡Hola! Unimos tu carrito de visitante con el que tenías guardado en tu cuenta.</strong>
    <?php foreach ($fusionAviso['ajustados'] as $aj): ?><div>&bull; Ajustamos <?= h($aj) ?></div><?php endforeach; ?>
    <?php foreach ($fusionAviso['sin_stock'] as $ss): ?><div>&bull; <?= h($ss) ?> ya no tiene stock y fue omitido.</div><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($detalle['problemas']): ?>
<div class="alert alert-warning" style="flex-direction:column;gap:4px;">
    <strong>Revisamos tu carrito y actualizamos los importes:</strong>
    <?php foreach ($detalle['problemas'] as $p): ?>
        <div>&bull; <?= h($p) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$detalle['items']): ?>
    <div class="card" style="text-align:center;padding:54px 20px;">
        <div style="font-size:2.4rem;margin-bottom:8px;">🛍️</div>
        <h2 style="margin:0 0 8px;">Tu carrito está vacío</h2>
        <p style="color:var(--muted);margin:0 0 20px;">Explorá el catálogo para elegir talles y colores disponibles.</p>
        <a class="btn btn-primario" href="<?= BASE_URL ?>/index.php">Ir al catálogo</a>
    </div>
<?php else: ?>

<div class="split-2col">
    <div class="card" style="padding:8px 20px;">
        <?php foreach ($detalle['items'] as $it): ?>
        <div class="cart-item-card">
            <div class="cart-thumb">
                <?php if ($it['sin_stock']): ?><div class="banner-sin-stock">Sin stock</div><?php endif; ?>
                <img src="<?= BASE_URL ?>/uploads/productos/<?= h($it['imagen']) ?>" alt="<?= h($it['nombre_producto']) ?>">
            </div>

            <div>
                <a href="<?= BASE_URL ?>/producto.php?id=<?= $it['producto_id'] ?>" style="font-weight:700;color:var(--text);font-size:.98rem;">
                    <?= h($it['nombre_producto']) ?>
                </a>
                <div style="font-size:.82rem;color:var(--muted);margin-top:2px;">
                    Talle <?= h($it['talle']) ?> &middot; <?= h($it['color']) ?>
                </div>
                <?php if ($it['sin_stock']): ?>
                    <div style="color:var(--danger);font-size:.82rem;font-weight:600;margin-top:4px;">
                        Sin stock: lo sacamos del total
                    </div>
                <?php else: ?>
                    <?php if ($it['descuento_info']): ?>
                        <div style="color:var(--success);font-size:.8rem;font-weight:600;margin-top:4px;">
                            Descuento automático <?= $it['descuento_info']['tipo'] === 'porcentaje' ? ('-' . (int)$it['descuento_info']['valor'] . '%') : ('-' . money($it['descuento_info']['valor'])) ?> aplicado
                        </div>
                    <?php endif; ?>
                    <?php if ($it['precio_anterior'] !== null): ?>
                        <div style="color:var(--warning);font-size:.8rem;font-weight:600;margin-top:4px;">
                            El precio cambió de <?= money($it['precio_anterior']) ?> a <?= money($it['precio_unitario']) ?> desde que lo agregaste
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div>
                <?php if ($it['sin_stock']): ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="quitar">
                        <input type="hidden" name="item_id" value="<?= $it['item_id'] ?>">
                        <button type="submit" class="btn btn-outline-peligro btn-sm">Quitar</button>
                    </form>
                <?php else: ?>
                    <form method="post" class="qty-stepper qty-stepper-sm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="actualizar_item">
                        <input type="hidden" name="item_id" value="<?= $it['item_id'] ?>">
                        <button type="submit" name="cantidad" value="<?= max(0, $it['cantidad'] - 1) ?>">&minus;</button>
                        <input type="number" value="<?= $it['cantidad'] ?>" readonly>
                        <button type="submit" name="cantidad" value="<?= min($it['stock_disponible'], $it['cantidad'] + 1) ?>" <?= $it['cantidad'] >= $it['stock_disponible'] ? 'disabled' : '' ?>>+</button>
                    </form>
                <?php endif; ?>
            </div>

            <div style="display:flex;align-items:center;gap:14px;justify-content:flex-end;">
                <div style="text-align:right;">
                    <div style="font-weight:800;font-size:1rem;"><?= money($it['sin_stock'] ? $it['precio_unitario'] : $it['subtotal']) ?></div>
                    <?php if (!$it['sin_stock'] && $it['subtotal_lista'] > $it['subtotal']): ?>
                        <div class="precio-anterior" style="font-size:.78rem;"><?= money($it['subtotal_lista']) ?></div>
                    <?php endif; ?>
                </div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="quitar">
                    <input type="hidden" name="item_id" value="<?= $it['item_id'] ?>">
                    <button type="submit" title="Quitar producto" style="background:none;border:none;color:var(--muted);cursor:pointer;padding:4px;">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                    </button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px;">
        <div class="card">
            <h3 class="card-title" style="margin-bottom:10px;">¿Tenés un cupón?</h3>
            <form method="post" style="display:flex;gap:8px;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="aplicar_cupon">
                <input type="text" name="codigo" class="form-control" placeholder="Ingresá tu código" value="<?= h($_SESSION['cupon_codigo'] ?? '') ?>">
                <button type="submit" class="btn btn-outline-primary">Aplicar</button>
            </form>
            <?php if ($cuponInfo && $cuponInfo['ok']): ?>
                <div class="alert alert-success" style="margin:10px 0 6px;padding:8px 12px;justify-content:space-between;align-items:center;">
                    <span>&#10003; <strong><?= h($cuponInfo['cupon']['codigo']) ?></strong> &middot;
                        <?= $cuponInfo['cupon']['tipo'] === 'porcentaje' ? ((int)$cuponInfo['cupon']['valor'] . '% de descuento') : (money($cuponInfo['cupon']['valor']) . ' off') ?>
                    </span>
                    <form method="post" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="quitar_cupon">
                        <button type="submit" style="background:none;border:none;color:var(--success-text);font-weight:700;cursor:pointer;">Quitar</button>
                    </form>
                </div>
            <?php elseif ($cuponInfo && !$cuponInfo['ok']): ?>
                <div class="alert alert-error" style="margin:10px 0 6px;padding:8px 12px;font-size:.82rem;"><?= h($cuponInfo['error']) ?></div>
            <?php endif; ?>
            <p style="font-size:.78rem;color:var(--muted);margin:8px 0 0;">Un solo cupón por pedido. Se aplica después de los descuentos automáticos.</p>
        </div>

        <div class="card">
            <h3 class="card-title">Resumen</h3>
            <div class="resumen-linea">
                <span>Subtotal (<?= $cantUnidades ?> producto<?= $cantUnidades === 1 ? '' : 's' ?>)</span>
                <span><?= money($detalle['subtotal_lista']) ?></span>
            </div>
            <?php if ($detalle['descuento_auto_total'] > 0): ?>
            <div class="resumen-linea">
                <span>Descuentos automáticos</span>
                <span style="color:var(--success);font-weight:600;">-<?= money($detalle['descuento_auto_total']) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($cuponDescuento > 0): ?>
            <div class="resumen-linea">
                <span>Cupón <?= h($cuponInfo['cupon']['codigo']) ?></span>
                <span style="color:var(--success);font-weight:600;">-<?= money($cuponDescuento) ?></span>
            </div>
            <?php endif; ?>

            <div style="margin:10px 0;padding:10px 0;border-top:1px dashed var(--border);border-bottom:1px dashed var(--border);">
                <div class="resumen-linea" style="padding:0 0 8px;">
                    <span>Envío</span>
                    <span style="font-size:.8rem;color:var(--muted);">Se calcula por CP</span>
                </div>
                <form method="post" style="display:flex;gap:8px;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="simular_envio">
                    <input type="text" name="cp" class="form-control" placeholder="CP" value="<?= h($simCp) ?>" style="width:90px;">
                    <button type="submit" class="btn btn-secundario btn-sm">Calcular envío</button>
                    <span style="font-size:.75rem;color:var(--muted);">Simulador</span>
                </form>
                <?php if ($envioSim && $envioSim['ok']): ?>
                    <div class="resumen-linea" style="padding-top:8px;padding-bottom:0;">
                        <span>Envío estándar (CP <?= h($envioSim['cp']) ?>)</span>
                        <strong><?= money($costoEnvioEst) ?></strong>
                    </div>
                <?php elseif ($envioSim && !$envioSim['ok']): ?>
                    <div style="color:var(--danger);font-size:.8rem;margin-top:6px;"><?= h($envioSim['error']) ?></div>
                <?php endif; ?>
            </div>

            <div class="resumen-total">
                <span>Total</span>
                <span><?= money($total) ?></span>
            </div>

            <a class="btn btn-primario btn-lg btn-block" style="margin-top:16px;" href="<?= BASE_URL ?>/checkout.php">
                Finalizar compra
            </a>
            <?php if (!$user): ?>
            <p style="font-size:.78rem;color:var(--muted);text-align:center;margin:10px 0 0;">
                Si no iniciaste sesión te pedimos ingresar. Tu carrito se conserva y se fusiona.
            </p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
