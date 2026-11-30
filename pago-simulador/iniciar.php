<?php
require_once __DIR__ . '/config.php';

$pedido = trim($_GET['pedido'] ?? '');
$monto  = trim($_GET['monto'] ?? '');
$return = trim($_GET['return'] ?? '');

if ($pedido === '' || $monto === '' || $return === '') {
    http_response_code(400);
    die('Faltan parámetros (pedido, monto, return).');
}

// Últimos eventos registrados para este pedido en la tienda (sólo lectura informativa del log)
$evStmt = db()->prepare(
    'SELECT pe.created_at, pe.tipo, pe.firma_valida, pe.procesado, pe.evento_externo_id
     FROM pago_eventos pe JOIN pedidos p ON p.id = pe.pedido_id
     WHERE p.numero = ? ORDER BY pe.id DESC LIMIT 8'
);
$evStmt->execute([$pedido]);
$eventos = $evStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PagoSim - Pasarela simulada</title>
<script src="<?= BASE_URL ?>/assets/js/theme.js?v=20261129c"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=20261130">
<style>
.pagosim-banner { background:#F59E0B; color:#fff; text-align:center; padding:8px 14px; font-weight:700; font-size:.78rem; letter-spacing:.05em; }
.switch-row { display:flex; align-items:center; justify-content:space-between; padding:9px 0; font-size:.88rem; }
.switch { position:relative; display:inline-block; width:40px; height:22px; }
.switch input { opacity:0; width:0; height:0; }
.slider { position:absolute; cursor:pointer; inset:0; background:#CBD5E1; transition:.2s; border-radius:22px; }
.slider:before { position:absolute; content:""; height:16px; width:16px; left:3px; bottom:3px; background:#fff; transition:.2s; border-radius:50%; }
input:checked + .slider { background:#10B981; }
input:checked + .slider:before { transform:translateX(18px); }
.log-console { background:#181E2E; color:#E2E8F0; border-radius:12px; padding:18px; font-family:ui-monospace,Consolas,monospace; font-size:.8rem; }
.log-line { display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px solid rgba(255,255,255,.08); }
.log-line:last-child { border-bottom:none; }
</style>
</head>
<body>
<div class="pagosim-banner">ENTORNO DE PRUEBAS &middot; NO SE PROCESA DINERO REAL</div>
<header class="checkout-header">
    <div class="container checkout-header-inner">
        <div><strong style="font-size:1.15rem;">PagoSim</strong> <span style="color:var(--muted);font-size:.88rem;">pasarela simulada</span></div>
        <div style="display:flex;align-items:center;gap:14px;">
            <?= render_theme_toggle() ?>
            <a href="<?= h($return) ?>" style="font-size:.88rem;color:var(--muted);">Volver a la tienda</a>
        </div>
    </div>
</header>

<main class="container" style="max-width:1040px;">
    <form method="post" action="procesar.php" class="pagosim-grid">
        <input type="hidden" name="pedido" value="<?= h($pedido) ?>">
        <input type="hidden" name="monto" value="<?= h($monto) ?>">
        <input type="hidden" name="return" value="<?= h($return) ?>">

        <div class="card" style="padding:26px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px;">
                <div>
                    <div style="font-size:.78rem;color:var(--muted);">Comercio</div>
                    <strong style="font-size:1.05rem;">TuTienda</strong>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:.78rem;color:var(--muted);">Pedido</div>
                    <strong style="font-size:1.05rem;">#<?= h($pedido) ?></strong>
                </div>
            </div>

            <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:10px;padding:18px;text-align:center;margin-bottom:22px;">
                <div style="font-size:.82rem;color:var(--muted);margin-bottom:4px;">Monto a pagar</div>
                <div style="font-size:2rem;font-weight:800;color:var(--text);"><?= money($monto) ?></div>
                <div style="font-size:.76rem;color:var(--muted);margin-top:4px;">Referencia simulada PS-<?= substr(md5($pedido), 0, 5) ?></div>
            </div>

            <div style="font-weight:700;font-size:.9rem;margin-bottom:12px;">Elegí el resultado del pago</div>
            <div style="display:flex;flex-direction:column;gap:10px;">
                <button type="submit" name="resultado" value="aprobado" class="btn btn-exito btn-lg btn-block">&#10003; Aprobar pago</button>
                <button type="submit" name="resultado" value="rechazado" class="btn btn-peligro btn-lg btn-block">&times; Rechazar pago</button>
                <button type="submit" name="resultado" value="pendiente" class="btn btn-amber btn-lg btn-block">&#128338; Dejar pendiente</button>
            </div>
            <p style="font-size:.76rem;color:var(--muted);text-align:center;margin:14px 0 0;">
                Luego te redirigimos a la tienda y se avisa el resultado al servidor (dos canales independientes).
            </p>
        </div>

        <div style="display:flex;flex-direction:column;gap:16px;">
            <div class="card">
                <h3 class="card-title">Escenarios de prueba</h3>
                <div class="switch-row">
                    <span>Demorar la notificación</span>
                    <select name="delay_seg" class="form-control" style="width:auto;padding:5px 10px;">
                        <option value="0">Inmediata (0s)</option>
                        <option value="5">5 segundos</option>
                        <option value="8">8 segundos</option>
                    </select>
                </div>
                <div class="switch-row">
                    <span>Enviar la notificación duplicada</span>
                    <label class="switch"><input type="checkbox" name="opt_duplicar"><span class="slider"></span></label>
                </div>
                <div class="switch-row">
                    <span>No enviar la notificación</span>
                    <label class="switch"><input type="checkbox" name="opt_no_notificar"><span class="slider"></span></label>
                </div>
                <div class="switch-row">
                    <span>Enviar después de la redirección (orden invertido)</span>
                    <label class="switch"><input type="checkbox" name="opt_orden_invertido"><span class="slider"></span></label>
                </div>
                <div class="switch-row">
                    <span>Firmar con secreto inválido</span>
                    <label class="switch"><input type="checkbox" name="opt_firma_invalida"><span class="slider"></span></label>
                </div>
            </div>

            <div class="log-console">
                <div style="font-weight:700;margin-bottom:10px;color:#fff;font-family:Inter,sans-serif;font-size:.9rem;">Registro de eventos</div>
                <?php if (!$eventos): ?>
                    <div style="color:#94A3B8;">Todavía no hay notificaciones registradas para #<?= h($pedido) ?>.</div>
                <?php else: foreach ($eventos as $ev): ?>
                    <div class="log-line">
                        <span><?= date('H:i:s', strtotime($ev['created_at'])) ?> POST /pago/notificar (<?= h($ev['tipo']) ?>)</span>
                        <span style="color:<?= $ev['firma_valida'] ? '#34D399' : '#F87171' ?>;">
                            <?= $ev['firma_valida'] ? ($ev['procesado'] ? '200 OK · válida' : 'pendiente') : '401 firma inválida' ?>
                        </span>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="card" style="padding:16px 20px;">
                <div style="font-weight:700;font-size:.88rem;margin-bottom:6px;">Contrato del simulador</div>
                <div style="font-family:ui-monospace,Consolas,monospace;font-size:.78rem;color:var(--muted);line-height:1.7;">
                    Redirección &rarr; URL de retorno (no confirma nada)<br>
                    Webhook &rarr; POST /pago/notificar.php + firma HMAC-SHA256<br>
                    Consulta &rarr; GET /pago-simulador/consultar.php para conciliar
                </div>
            </div>
        </div>
    </form>
</main>
</body>
</html>
