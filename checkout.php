<?php
require_once __DIR__ . '/includes/pedidos.php';
require_once __DIR__ . '/includes/configuracion.php';

$usuario = require_login(BASE_URL . '/checkout.php');

$carritoId = carrito_obtener_o_crear_id();
$detalle = carrito_items_detalle($carritoId);

$itemsComprables = array_values(array_filter($detalle['items'], fn($i) => !$i['sin_stock']));
$itemsAgotados = array_values(array_filter($detalle['items'], fn($i) => $i['sin_stock']));
if (!$itemsComprables) {
    flash_set('info', 'Tu carrito no tiene artículos con stock disponible.');
    redirect(BASE_URL . '/carrito.php');
}
if ($itemsAgotados) {
    flash_set('warning', 'Tenés artículos agotados en tu carrito. Quitalos desde el carrito antes de confirmar tu compra.');
    redirect(BASE_URL . '/carrito.php');
}

$cuponCodigo = $_SESSION['cupon_codigo'] ?? null;
$cuponInfo = $cuponCodigo ? validar_cupon($cuponCodigo, $detalle['subtotal'], (int)$usuario['id']) : null;
$cuponDescuento = ($cuponInfo && $cuponInfo['ok']) ? $cuponInfo['descuento'] : 0;

// Dirección predeterminada del usuario si existe
$dirStmt = db()->prepare('SELECT * FROM direcciones_usuario WHERE usuario_id = ? ORDER BY predeterminada DESC, id DESC LIMIT 1');
$dirStmt->execute([$usuario['id']]);
$dirGuardada = $dirStmt->fetch();

if (!isset($_SESSION['checkout_data'])) {
    $_SESSION['checkout_data'] = [
        'nombre_contacto'   => $dirGuardada['nombre_contacto'] ?? $usuario['nombre'],
        'email_contacto'    => $usuario['email'],
        'telefono_contacto' => $dirGuardada['telefono'] ?? ($usuario['telefono'] ?? ''),
        'direccion_entrega' => $dirGuardada['direccion'] ?? '',
        'cp'                => $dirGuardada['cp'] ?? (!empty($_SESSION['sim_cp']) ? $_SESSION['sim_cp'] : '1425'),
        'localidad'         => $dirGuardada['localidad'] ?? 'CABA',
        'provincia'         => $dirGuardada['provincia'] ?? 'Buenos Aires',
        'tipo_envio'        => 'estandar',
    ];
}

$paso = (int)($_GET['paso'] ?? $_POST['paso'] ?? 1);
$paso = max(1, min(3, $paso));
$error = null;
$errorConfirmacion = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar_datos') {
        $_SESSION['checkout_data']['nombre_contacto']   = trim($_POST['nombre_contacto'] ?? '');
        $_SESSION['checkout_data']['email_contacto']    = trim($_POST['email_contacto'] ?? '');
        $_SESSION['checkout_data']['telefono_contacto'] = trim($_POST['telefono_contacto'] ?? '');
        $_SESSION['checkout_data']['direccion_entrega'] = trim($_POST['direccion_entrega'] ?? '');
        $_SESSION['checkout_data']['localidad']         = trim($_POST['localidad'] ?? '');
        $_SESSION['checkout_data']['provincia']         = trim($_POST['provincia'] ?? '');
        if (!$_SESSION['checkout_data']['nombre_contacto'] || !$_SESSION['checkout_data']['direccion_entrega'] || !$_SESSION['checkout_data']['localidad']) {
            $error = 'Completá todos los campos obligatorios de contacto y entrega.';
            $paso = 1;
        } elseif (!filter_var($_SESSION['checkout_data']['email_contacto'], FILTER_VALIDATE_EMAIL)) {
            $error = 'El correo de contacto no es válido.';
            $paso = 1;
        } else {
            redirect(BASE_URL . '/checkout.php?paso=2');
        }
    } elseif ($accion === 'calcular_cp') {
        $_SESSION['checkout_data']['cp'] = trim($_POST['cp'] ?? '');
        $paso = 2;
    } elseif ($accion === 'guardar_envio') {
        $_SESSION['checkout_data']['cp'] = trim($_POST['cp'] ?? '');
        $_SESSION['checkout_data']['tipo_envio'] = ($_POST['tipo_envio'] ?? 'estandar') === 'express' ? 'express' : 'estandar';
        $envTest = calcular_envio_detallado($_SESSION['checkout_data']['cp']);
        if (!$envTest['ok']) {
            $error = $envTest['error'];
            $paso = 2;
        } else {
            redirect(BASE_URL . '/checkout.php?paso=3');
        }
    } elseif ($accion === 'confirmar_pedido') {
        $paso = 3;
        $cd = $_SESSION['checkout_data'];
        if (empty($cd['nombre_contacto']) || empty($cd['direccion_entrega']) || empty($cd['localidad']) || !filter_var($cd['email_contacto'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $error = 'Completá primero tus datos de contacto y entrega antes de confirmar el pedido.';
            $paso = 1;
        } elseif (empty($_POST['acepto_terminos'])) {
            $error = 'Confirmá que los datos son correctos y aceptá los términos.';
        } else {
            $res = pedido_crear($usuario, $cd, ($cuponCodigo && $cuponInfo && $cuponInfo['ok']) ? $cuponCodigo : null, $cd['tipo_envio']);
            if ($res['ok']) {
                unset($_SESSION['cupon_codigo'], $_SESSION['checkout_data']);
                $pedido = $res['pedido'];
                $returnUrl = BASE_URL . '/pedido/retorno.php?numero=' . urlencode($pedido['numero']);
                $urlPago = PASARELA_URL . '/iniciar.php?' . http_build_query([
                    'pedido' => $pedido['numero'],
                    'monto'  => $pedido['total'],
                    'return' => $returnUrl,
                ]);
                redirect($urlPago);
            }
            $errorConfirmacion = $res['error'];
        }
    }
}

$cd = $_SESSION['checkout_data'];
$envioInfo = calcular_envio_detallado($cd['cp']);
$costoEnvio = ($envioInfo['ok']) ? ($cd['tipo_envio'] === 'express' ? $envioInfo['opciones']['express']['costo'] : $envioInfo['opciones']['estandar']['costo']) : 0;
$totalFinal = max(0, $detalle['subtotal'] - $cuponDescuento + $costoEnvio);
$minutosReserva = (int)config_obtener('minutos_reserva_stock', (string)MINUTOS_RESERVA_STOCK);

$titulo = 'Checkout';
$modoCheckoutHeader = true;
$ocultarFooter = true;
require __DIR__ . '/header.php';
?>

<div class="stepper">
    <div class="step-item <?= $paso > 1 ? 'done' : 'active' ?>">
        <div class="step-circle"><?= $paso > 1 ? '&#10003;' : '1' ?></div>
        <div class="step-label">Datos</div>
    </div>
    <div class="step-line <?= $paso > 1 ? 'done' : '' ?>"></div>
    <div class="step-item <?= $paso > 2 ? 'done' : ($paso === 2 ? 'active' : '') ?>">
        <div class="step-circle"><?= $paso > 2 ? '&#10003;' : '2' ?></div>
        <div class="step-label">Envío</div>
    </div>
    <div class="step-line <?= $paso > 2 ? 'done' : '' ?>"></div>
    <div class="step-item <?= $paso === 3 ? 'active' : '' ?>">
        <div class="step-circle">3</div>
        <div class="step-label">Pago</div>
    </div>
    <div class="step-line"></div>
    <div class="step-item">
        <div class="step-circle">4</div>
        <div class="step-label">Confirmación</div>
    </div>
</div>

<?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

<div class="split-2col">
    <div>
        <?php if ($paso === 1): ?>
        <form method="post" class="card">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_datos">
            <h2 class="card-title">Datos de contacto y entrega</h2>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Nombre y apellido *</label>
                    <input type="text" name="nombre_contacto" class="form-control" required value="<?= h($cd['nombre_contacto']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Teléfono *</label>
                    <input type="text" name="telefono_contacto" class="form-control" required value="<?= h($cd['telefono_contacto']) ?>">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Correo electrónico *</label>
                <input type="email" name="email_contacto" class="form-control" required value="<?= h($cd['email_contacto']) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Dirección de entrega *</label>
                <input type="text" name="direccion_entrega" class="form-control" required placeholder="Av. Siempre Viva 123" value="<?= h($cd['direccion_entrega']) ?>">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Localidad *</label>
                    <input type="text" name="localidad" class="form-control" required value="<?= h($cd['localidad']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Provincia *</label>
                    <input type="text" name="provincia" class="form-control" required value="<?= h($cd['provincia']) ?>">
                </div>
            </div>
            <div style="display:flex;justify-content:space-between;margin-top:12px;">
                <a href="<?= BASE_URL ?>/carrito.php" class="btn btn-secundario">&larr; Volver al carrito</a>
                <button type="submit" class="btn btn-primario">Continuar al envío &rarr;</button>
            </div>
        </form>

        <?php elseif ($paso === 2): ?>
        <div class="card">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                <h2 class="card-title" style="margin:0;">Envío</h2>
            </div>

            <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:12px 14px;display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;font-size:.88rem;">
                <div><strong>Entrega en:</strong> <?= h($cd['direccion_entrega']) ?>, <?= h($cd['localidad']) ?></div>
                <a href="<?= BASE_URL ?>/checkout.php?paso=1" style="font-weight:600;">Editar</a>
            </div>

            <form method="post" style="margin-bottom:18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="calcular_cp">
                <label class="form-label">Código postal de entrega</label>
                <div style="display:flex;gap:10px;max-width:340px;">
                    <input type="text" name="cp" class="form-control" value="<?= h($cd['cp']) ?>" placeholder="1425" required>
                    <button type="submit" class="btn btn-outline-primary" style="white-space:nowrap;">Calcular envío</button>
                </div>
            </form>

            <?php if (!$envioInfo['ok']): ?>
                <div class="alert alert-error"><?= h($envioInfo['error']) ?></div>
                <div style="display:flex;justify-content:space-between;margin-top:18px;">
                    <a href="<?= BASE_URL ?>/checkout.php?paso=1" class="btn btn-secundario">&larr; Volver</a>
                    <button type="button" class="btn btn-primario" disabled>Continuar al pago</button>
                </div>
            <?php else: ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="guardar_envio">
                    <input type="hidden" name="cp" value="<?= h($cd['cp']) ?>">
                    <div style="font-size:.86rem;color:var(--muted);margin-bottom:10px;">
                        Opciones disponibles para el CP <?= h($envioInfo['cp']) ?> (<?= h($envioInfo['zona']['nombre']) ?>)
                    </div>
                    <?php foreach ($envioInfo['opciones'] as $cod => $op): ?>
                    <label class="radio-card">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <input type="radio" name="tipo_envio" value="<?= h($cod) ?>" <?= $cd['tipo_envio'] === $cod ? 'checked' : '' ?>>
                            <div>
                                <div style="font-weight:700;"><?= h($op['nombre']) ?></div>
                                <div style="font-size:.82rem;color:var(--muted);"><?= h($op['plazo']) ?></div>
                            </div>
                        </div>
                        <strong style="font-size:1rem;"><?= money($op['costo']) ?></strong>
                    </label>
                    <?php endforeach; ?>
                    <div style="display:flex;justify-content:space-between;margin-top:20px;">
                        <a href="<?= BASE_URL ?>/checkout.php?paso=1" class="btn btn-secundario">&larr; Volver</a>
                        <button type="submit" class="btn btn-primario">Continuar al pago</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div class="card">
            <h2 class="card-title">Revisión y pago</h2>

            <div class="checkout-review-grid">
                <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:12px;font-size:.82rem;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;"><strong>Contacto</strong><a href="?paso=1">Editar</a></div>
                    <div><?= h($cd['nombre_contacto']) ?></div>
                    <div style="color:var(--muted);"><?= h($cd['email_contacto']) ?></div>
                    <div style="color:var(--muted);"><?= h($cd['telefono_contacto']) ?></div>
                </div>
                <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:12px;font-size:.82rem;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;"><strong>Entrega</strong><a href="?paso=1">Editar</a></div>
                    <div><?= h($cd['direccion_entrega']) ?></div>
                    <div style="color:var(--muted);"><?= h($cd['localidad']) ?> &middot; CP <?= h($cd['cp']) ?></div>
                </div>
                <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:12px;font-size:.82rem;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;"><strong>Envío</strong><a href="?paso=2">Editar</a></div>
                    <div><?= $cd['tipo_envio'] === 'express' ? 'Express' : 'Estándar' ?></div>
                    <div style="font-weight:700;margin-top:2px;"><?= money($costoEnvio) ?></div>
                </div>
            </div>

            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="confirmar_pedido">
                <div style="font-weight:700;font-size:.88rem;margin-bottom:8px;">Medio de pago</div>
                <label class="radio-card selected" style="margin-bottom:14px;">
                    <div style="display:flex;align-items:center;gap:12px;">
                        <input type="radio" checked readonly>
                        <div>
                            <div style="font-weight:700;">Pasarela de pago simulada</div>
                            <div style="font-size:.82rem;color:var(--muted);">Te redirigimos al simulador para aprobar, rechazar o dejar pendiente. No se procesa dinero real.</div>
                        </div>
                    </div>
                    <span class="pill pill-warning">Entorno de prueba</span>
                </label>

                <label style="display:flex;align-items:center;gap:8px;font-size:.88rem;margin-bottom:14px;cursor:pointer;">
                    <input type="checkbox" name="acepto_terminos" value="1" checked required>
                    Confirmo que los datos son correctos y acepto los términos
                </label>

                <div class="alert alert-warning" style="font-size:.84rem;">
                    Al confirmar se genera el pedido en estado <strong>Pendiente de pago</strong> y se descuenta el stock. Tenés <strong><?= $minutosReserva ?> min</strong> para pagar o el pedido se cancela automáticamente y el stock vuelve.
                </div>

                <div style="display:flex;justify-content:space-between;margin-top:18px;">
                    <a href="<?= BASE_URL ?>/checkout.php?paso=2" class="btn btn-secundario">&larr; Volver</a>
                    <button type="submit" class="btn btn-primario btn-lg">Confirmar y pagar <?= money($totalFinal) ?></button>
                </div>
            </form>
        </div>

        <?php if ($errorConfirmacion): ?>
        <div class="card" style="margin-top:16px;border-color:var(--danger);background:var(--danger-bg);">
            <div style="color:var(--danger-text);font-weight:700;margin-bottom:8px;">&#9888; Validación del servidor al confirmar</div>
            <p style="margin:0 0 14px;color:var(--danger-text);"><?= h($errorConfirmacion) ?></p>
            <div style="display:flex;gap:10px;">
                <a href="<?= BASE_URL ?>/carrito.php" class="btn btn-secundario">Volver al carrito</a>
                <a href="<?= BASE_URL ?>/checkout.php?paso=3" class="btn btn-primario">Aceptar cambios y continuar</a>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <aside class="card">
        <h3 class="card-title">Tu pedido</h3>
        <?php foreach ($itemsComprables as $it): ?>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--border);">
            <div style="display:flex;align-items:center;gap:10px;">
                <img src="<?= BASE_URL ?>/uploads/productos/<?= h($it['imagen']) ?>" style="width:44px;height:44px;border-radius:6px;object-fit:cover;background:#F1F5F9;">
                <div>
                    <div style="font-weight:600;font-size:.88rem;"><?= h($it['nombre_producto']) ?></div>
                    <div style="font-size:.76rem;color:var(--muted);"><?= h($it['talle']) ?> &middot; <?= h($it['color']) ?> &middot; x<?= $it['cantidad'] ?></div>
                </div>
            </div>
            <strong style="font-size:.9rem;"><?= money($it['subtotal']) ?></strong>
        </div>
        <?php endforeach; ?>

        <div style="margin-top:12px;">
            <div class="resumen-linea"><span>Subtotal</span><span><?= money($detalle['subtotal_lista']) ?></span></div>
            <?php if ($detalle['descuento_auto_total'] > 0): ?>
                <div class="resumen-linea"><span>Descuentos automáticos</span><span style="color:var(--success);">-<?= money($detalle['descuento_auto_total']) ?></span></div>
            <?php endif; ?>
            <?php if ($cuponDescuento > 0): ?>
                <div class="resumen-linea"><span>Cupón <?= h($cuponCodigo) ?></span><span style="color:var(--success);">-<?= money($cuponDescuento) ?></span></div>
            <?php endif; ?>
            <div class="resumen-linea">
                <span>Envío <?= $cd['tipo_envio'] === 'express' ? 'express' : 'estándar' ?> <?= $envioInfo['ok'] ? '(CP ' . h($envioInfo['cp']) . ')' : '' ?></span>
                <span><?= $envioInfo['ok'] ? money($costoEnvio) : 'A calcular' ?></span>
            </div>
            <div class="resumen-total"><span>Total</span><span><?= money($totalFinal) ?></span></div>
            <p style="font-size:.75rem;color:var(--muted);margin:8px 0 0;">El total lo vuelve a calcular el servidor al confirmar.</p>
        </div>
    </aside>
</div>

<?php require __DIR__ . '/footer.php'; ?>
