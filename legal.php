<?php
require_once __DIR__ . '/includes/helpers.php';
$titulo = 'Información legal';
require __DIR__ . '/header.php';
?>
<div style="max-width:780px;margin:0 auto;display:flex;flex-direction:column;gap:20px;">
    <div class="card" id="terminos">
        <h1 style="margin:0 0 10px;font-size:1.4rem;">Términos y condiciones</h1>
        <p style="color:var(--text-secondary);margin:0;">
            TuTienda es una plataforma académica de venta de indumentaria en entorno local. Todas las compras utilizan una pasarela de pago simulada (PagoSim) y no procesan dinero real. La reserva de stock para pedidos pendientes de pago tiene una duración configurable (30 minutos por defecto), transcurridos los cuales el pedido se cancela automáticamente y las unidades regresan al inventario.
        </p>
    </div>
    <div class="card" id="privacidad">
        <h2 style="margin:0 0 10px;font-size:1.3rem;">Política de privacidad</h2>
        <p style="color:var(--text-secondary);margin:0;">
            Los datos de cuenta y entrega se utilizan únicamente para la gestión de pedidos, envíos simulados y notificaciones por correo dentro del sistema. Las contraseñas se almacenan cifradas mediante bcrypt y nunca en texto plano.
        </p>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
