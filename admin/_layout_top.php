<?php
require_once __DIR__ . '/_init.php';

$flashes = flash_get();

// Contadores para badges del sidebar (Wireframe Admin pág. 2)
$cntPedidosActivos = (int)db()->query("SELECT COUNT(*) FROM pedidos WHERE estado IN ('pendiente_pago','pagado')")->fetchColumn();
$cntPagosPendientes = (int)db()->query("SELECT COUNT(*) FROM pedidos WHERE estado = 'pendiente_pago' AND estado_pago = 'pendiente'")->fetchColumn();
$cntReclamosAbiertos = (int)db()->query("SELECT COUNT(*) FROM reclamos WHERE estado IN ('abierto','en_proceso')")->fetchColumn();
$cntNotiFallidas = (int)db()->query("SELECT COUNT(*) FROM notificaciones WHERE estado IN ('pendiente','fallido')")->fetchColumn();

$seccion_activa = $seccion_activa ?? 'index.php';
$inicialAdmin = strtoupper(mb_substr($usuarioAdmin['nombre'], 0, 1, 'UTF-8'));
$rolLabel = $usuarioAdmin['rol'] === 'administrador' ? 'Administrador' : 'Operador de pedidos';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($titulo ?? 'Backoffice') ?> - TuTienda Admin</title>
<script src="<?= BASE_URL ?>/assets/js/theme.js?v=20261129c"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=20261130">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin.css?v=20261130">
</head>
<body>
<div class="admin-wrap">
    <aside class="admin-sidebar">
        <div class="admin-brand">TuTienda <span>admin</span></div>

        <a href="index.php" class="admin-nav-link <?= $seccion_activa === 'index.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('home') ?> Inicio</span>
        </a>
        <?php if (tiene_permiso('pedidos.ver')): ?>
        <a href="pedidos.php" class="admin-nav-link <?= $seccion_activa === 'pedidos.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('orders') ?> Pedidos</span>
            <?php if ($cntPedidosActivos > 0): ?><span class="admin-nav-badge"><?= $cntPedidosActivos ?></span><?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('pedidos.ver')): ?>
        <a href="pagos.php" class="admin-nav-link <?= $seccion_activa === 'pagos.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('payments') ?> Pagos</span>
            <?php if ($cntPagosPendientes > 0): ?><span class="admin-nav-badge"><?= $cntPagosPendientes ?></span><?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('reclamos.gestionar')): ?>
        <a href="reclamos.php" class="admin-nav-link <?= $seccion_activa === 'reclamos.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('claims') ?> Reclamos</span>
            <?php if ($cntReclamosAbiertos > 0): ?><span class="admin-nav-badge"><?= $cntReclamosAbiertos ?></span><?php endif; ?>
        </a>
        <?php endif; ?>

        <?php if (tiene_permiso('catalogo.abm')): ?>
        <div class="admin-nav-group">Catálogo</div>
        <a href="productos.php" class="admin-nav-link <?= $seccion_activa === 'productos.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('catalog') ?> Maestro de artículos</span>
        </a>
        <a href="categorias.php" class="admin-nav-link <?= $seccion_activa === 'categorias.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('categories') ?> Categorías</span>
        </a>
        <a href="inventario.php" class="admin-nav-link <?= $seccion_activa === 'inventario.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('inventory') ?> Inventario</span>
        </a>
        <?php endif; ?>

        <?php if (tiene_permiso('promociones.abm') || tiene_permiso('reportes.ver') || tiene_permiso('usuarios.abm') || $esAdmin): ?>
        <div class="admin-nav-group">Comercial</div>
        <?php if (tiene_permiso('promociones.abm')): ?>
        <a href="cupones.php" class="admin-nav-link <?= $seccion_activa === 'cupones.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('coupons') ?> Cupones y descuentos</span>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('usuarios.abm') || $esAdmin): ?>
        <a href="clientes.php" class="admin-nav-link <?= $seccion_activa === 'clientes.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('clients') ?> Clientes</span>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('reportes.ver')): ?>
        <a href="reportes.php" class="admin-nav-link <?= $seccion_activa === 'reportes.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('reports') ?> Reportes</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (tiene_permiso('usuarios.abm') || tiene_permiso('config.abm') || $esAdmin): ?>
        <div class="admin-nav-group">Sistema</div>
        <?php if (tiene_permiso('usuarios.abm')): ?>
        <a href="usuarios.php" class="admin-nav-link <?= $seccion_activa === 'usuarios.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('lock') ?> Usuarios y roles</span>
        </a>
        <?php endif; ?>
        <?php if ($esAdmin): ?>
        <a href="notificaciones.php" class="admin-nav-link <?= $seccion_activa === 'notificaciones.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('mail') ?> Notificaciones</span>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('config.abm')): ?>
        <a href="configuracion.php" class="admin-nav-link <?= $seccion_activa === 'configuracion.php' ? 'activa' : '' ?>">
            <span class="admin-nav-left"><?= ui_icon('settings') ?> Configuración</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <div class="admin-sidebar-footer">
            <a href="<?= BASE_URL ?>/index.php" class="admin-nav-link">
                <span class="admin-nav-left"><?= ui_icon('store') ?> Ver tienda pública</span>
            </a>
            <a href="<?= BASE_URL ?>/logout.php" class="admin-nav-link" style="color:#FCA5A5;">
                <span class="admin-nav-left"><?= ui_icon('logout') ?> Cerrar sesión</span>
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <form class="admin-search" action="pedidos.php" method="get">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" name="q" placeholder="Buscar pedido o cliente..." value="<?= h($_GET['q'] ?? '') ?>">
            </form>
            <div class="admin-topbar-right">
                <?= render_theme_toggle() ?>
                <?php if ($esAdmin): ?>
                <a href="notificaciones.php" class="bell-btn" title="Cola de notificaciones">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <?php if ($cntNotiFallidas > 0): ?><span class="bell-badge"><?= $cntNotiFallidas ?></span><?php endif; ?>
                </a>
                <?php endif; ?>
                <div style="display:flex;align-items:center;gap:10px;">
                    <div class="avatar-circle" style="width:2.2rem;height:2.2rem;font-size:.86rem;"><?= h($inicialAdmin) ?></div>
                    <div style="line-height:1.2;">
                        <div style="font-weight:700;font-size:.86rem;"><?= h($usuarioAdmin['nombre']) ?></div>
                        <div style="font-size:.76rem;color:var(--muted);"><?= h($rolLabel) ?></div>
                    </div>
                </div>
            </div>
        </header>

        <div class="admin-content">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= h($f['tipo']) ?>"><?= h($f['mensaje']) ?></div>
            <?php endforeach; ?>
