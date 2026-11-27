<?php
require_once __DIR__ . '/includes/helpers.php';
$titulo = 'Contacto';
$navActiva = 'contacto';
require __DIR__ . '/header.php';
?>
<div style="max-width:720px;margin:0 auto;">
    <h1 style="margin:0 0 8px;font-size:1.7rem;font-weight:800;">Contacto y atención al cliente</h1>
    <p style="color:var(--muted);margin:0 0 22px;">¿Tenés dudas sobre talles, envíos o el estado de tu pedido? Acá tenés nuestros canales de atención.</p>

    <div class="form-row">
        <div class="card">
            <h3 class="card-title">Atención online</h3>
            <p style="color:var(--text-secondary);margin:0 0 10px;">Lunes a Viernes de 9 a 18 hs.<br>Correo: <strong>pedidos@tutienda.local</strong></p>
            <a href="<?= BASE_URL ?>/cuenta/pedidos.php" class="btn btn-outline-primary btn-sm">Seguir mis pedidos</a>
        </div>
        <div class="card">
            <h3 class="card-title">Cambios y reclamos</h3>
            <p style="color:var(--text-secondary);margin:0 0 10px;">Si ya recibiste o pagaste un pedido, podés gestionar cambios o reclamos desde tu cuenta.</p>
            <a href="<?= BASE_URL ?>/cuenta/reclamo.php" class="btn btn-primario btn-sm">Iniciar un reclamo</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
