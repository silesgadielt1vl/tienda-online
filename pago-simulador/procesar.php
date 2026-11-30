<?php
require_once __DIR__ . '/config.php';

$pedido    = trim($_POST['pedido'] ?? '');
$monto     = trim($_POST['monto'] ?? '');
$return    = trim($_POST['return'] ?? '');
$resultado = trim($_POST['resultado'] ?? '');

if ($pedido === '' || $monto === '' || !in_array($resultado, ['aprobado', 'rechazado', 'pendiente'], true)) {
    http_response_code(400);
    die('Datos inválidos.');
}

$delaySeg       = (int)($_POST['delay_seg'] ?? 0);
$duplicar       = isset($_POST['opt_duplicar']);
$noNotificar    = isset($_POST['opt_no_notificar']);
$ordenInvertido = isset($_POST['opt_orden_invertido']);
$firmaInvalida  = isset($_POST['opt_firma_invalida']);

$stmt = db()->prepare(
    'INSERT INTO pago_simulador_estados (pedido_numero, monto, resultado) VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE monto = VALUES(monto), resultado = VALUES(resultado)'
);
$stmt->execute([$pedido, $monto, $resultado]);

$eventoId = 'evt-' . $pedido . '-' . bin2hex(random_bytes(6));
$firma = $firmaInvalida
    ? 'firma-invalida-de-prueba-' . bin2hex(random_bytes(8))
    : simulador_firmar($pedido, $resultado, $monto, $eventoId);

$delayMs = $delaySeg > 0 ? ($delaySeg * 1000) : 350;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PagoSim - Procesando</title>
<script src="<?= BASE_URL ?>/assets/js/theme.js?v=20261129c"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=20261129c">
</head>
<body>
<div style="background:#F59E0B;color:#fff;text-align:center;padding:8px;font-weight:700;font-size:.78rem;">ENTORNO DE PRUEBAS &middot; NO SE PROCESA DINERO REAL</div>
<main class="container" style="max-width:640px;">
    <h1 style="margin:0 0 12px;">Resultado simulado: <span class="pill <?= $resultado === 'aprobado' ? 'pill-success' : ($resultado === 'rechazado' ? 'pill-danger' : 'pill-warning') ?>"><?= h(strtoupper($resultado)) ?></span></h1>

    <div class="card" style="margin-bottom:16px;">
        <h3 class="card-title">1) Notificación servidor-a-servidor (Webhook HMAC)</h3>
        <p style="font-size:.86rem;color:var(--muted);margin-top:0;">Única vía autorizada para cambiar el estado real del pedido.</p>
        <div id="estado-webhook" class="alert alert-info">
            <?php if ($noNotificar): ?>
                No se enviará webhook (escenario de caída). El pedido quedará pendiente hasta conciliar o vencer.
            <?php else: ?>
                Enviando webhook<?= $delaySeg > 0 ? " (demora de {$delaySeg}s)" : '' ?><?= $duplicar ? ' (duplicado)' : '' ?><?= $firmaInvalida ? ' con firma INVÁLIDA' : '' ?>...
            <?php endif; ?>
        </div>
        <?php if (!$noNotificar): ?>
            <button type="button" class="btn btn-secundario btn-sm" onclick="enviarWebhook()">Reenviar manualmente (probar idempotencia)</button>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title">2) Redirección del navegador</h3>
        <p style="font-size:.86rem;color:var(--muted);margin-top:0;">La tienda nunca confía en la URL de retorno; vuelve a consultar su base de datos.</p>
        <p id="estado-redirect"><?= $ordenInvertido ? 'Redirigiendo de inmediato antes del webhook...' : 'Redirigiendo a la tienda...' ?></p>
        <a class="btn btn-primario" href="<?= h($return) ?>">Ir ahora a la tienda</a>
    </div>
</main>
<script>
const webhookUrl = '<?= BASE_URL ?>/pago/notificar.php';
const params = new URLSearchParams({
    pedido: <?= json_encode($pedido) ?>,
    monto: <?= json_encode($monto) ?>,
    resultado: <?= json_encode($resultado) ?>,
    evento_id: <?= json_encode($eventoId) ?>,
    firma: <?= json_encode($firma) ?>,
});

function enviarWebhook(delayServer = 0) {
    const p = new URLSearchParams(params);
    if (delayServer > 0) p.set('delay', String(delayServer));
    fetch('<?= BASE_URL ?>/pago-simulador/webhook_enviar.php?' + p.toString(), { method: 'POST', keepalive: true })
        .then(r => r.json()).then(d => {
            const el = document.getElementById('estado-webhook');
            el.className = 'alert ' + (d.ok ? 'alert-success' : 'alert-error');
            el.textContent = (d.ok ? '✓ ' : '✕ ') + d.mensaje;
        }).catch(() => {
            document.getElementById('estado-webhook').textContent = '✘ Error contactando al webhook.';
        });
}

const noNotificar = <?= $noNotificar ? 'true' : 'false' ?>;
const duplicar = <?= $duplicar ? 'true' : 'false' ?>;
const ordenInvertido = <?= $ordenInvertido ? 'true' : 'false' ?>;
const delayMs = <?= (int)$delayMs ?>;
const delaySeg = <?= (int)$delaySeg ?>;
const returnUrl = <?= json_encode($return) ?>;

if (ordenInvertido) {
    if (!noNotificar) {
        const espera = Math.max(2, delaySeg);
        enviarWebhook(espera);
        if (duplicar) enviarWebhook(espera + 1);
    }
    setTimeout(() => { window.location.href = returnUrl; }, 350);
} else if (!noNotificar) {
    setTimeout(() => {
        enviarWebhook(0);
        if (duplicar) setTimeout(() => enviarWebhook(0), 900);
        setTimeout(() => { window.location.href = returnUrl; }, duplicar ? 1500 : 600);
    }, delayMs);
}
</script>
</body>
</html>
