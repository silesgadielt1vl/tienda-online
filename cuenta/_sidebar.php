<?php
// Sidebar compartido de Mi Cuenta (Wireframe Usuario págs. 9-12)
$inicial = strtoupper(mb_substr($usuario['nombre'], 0, 1, 'UTF-8'));
$cuentaSeccion = $cuentaSeccion ?? 'pedidos';
?>
<aside class="card account-sidebar">
    <div class="account-user-head">
        <div class="avatar-circle"><?= h($inicial) ?></div>
        <div style="min-width:0;">
            <div style="font-weight:700;font-size:.94rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                <?= h($usuario['nombre']) ?></div>
            <div style="font-size:.78rem;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                <?= h($usuario['email']) ?></div>
        </div>
    </div>
    <nav class="account-nav">
        <a href="<?= BASE_URL ?>/cuenta/pedidos.php" class="<?= $cuentaSeccion === 'pedidos' ? 'active' : '' ?>">
            <?= ui_icon('orders') ?> Mis pedidos
        </a>
        <a href="<?= BASE_URL ?>/cuenta/reclamos.php" class="<?= $cuentaSeccion === 'reclamos' ? 'active' : '' ?>">
            <?= ui_icon('claims') ?> Mis reclamos
        </a>
        <a href="<?= BASE_URL ?>/cuenta/datos.php" class="<?= $cuentaSeccion === 'datos' ? 'active' : '' ?>">
            <?= ui_icon('user') ?> Mis datos
        </a>
        <a href="<?= BASE_URL ?>/cuenta/direcciones.php"
            class="<?= $cuentaSeccion === 'direcciones' ? 'active' : '' ?>">
            <?= ui_icon('pin') ?> Direcciones
        </a>
        <a href="<?= BASE_URL ?>/logout.php" style="color:var(--danger);">
            <?= ui_icon('logout') ?> Cerrar sesión
        </a>
    </nav>
</aside>