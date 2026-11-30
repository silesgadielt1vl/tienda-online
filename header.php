<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/pedidos.php';
require_once __DIR__ . '/includes/cart.php';

// Expiración perezosa de reservas de stock
pedidos_cancelar_vencidos();

$usuarioActual = current_user();
$flashes = flash_get();
$cartCount = carrito_contar_items();
$navActiva = $navActiva ?? '';
$modoCheckoutHeader = $modoCheckoutHeader ?? false;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($titulo) ? h($titulo) . ' - TuTienda' : 'TuTienda' ?></title>
<script src="<?= BASE_URL ?>/assets/js/theme.js?v=20261129c"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=20261130">
</head>
<body>
<?php if ($modoCheckoutHeader): ?>
<header class="checkout-header">
    <div class="container checkout-header-inner">
        <a class="logo" href="<?= BASE_URL ?>/index.php">TuTienda</a>
        <div style="display:flex;align-items:center;gap:14px;">
            <?= render_theme_toggle() ?>
            <div class="secure-badge">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Compra segura
            </div>
        </div>
    </div>
</header>
<?php else: ?>
<header class="site-header">
    <div class="container header-inner">
        <a class="logo" href="<?= BASE_URL ?>/index.php">TuTienda</a>
        <nav class="nav-links">
            <a href="<?= BASE_URL ?>/index.php" class="<?= $navActiva === 'inicio' ? 'active' : '' ?>">Inicio</a>
            <a href="<?= BASE_URL ?>/index.php?ofertas=1" class="<?= $navActiva === 'ofertas' ? 'active' : '' ?>">Ofertas</a>
            <a href="<?= BASE_URL ?>/contacto.php" class="<?= $navActiva === 'contacto' ? 'active' : '' ?>">Contacto</a>
        </nav>
        <form class="search-form" action="<?= BASE_URL ?>/index.php" method="get">
            <svg class="search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" name="q" placeholder="Buscar productos..." value="<?= h($_GET['q'] ?? '') ?>">
        </form>
        <div class="header-actions">
            <?= render_theme_toggle() ?>
            <?php if ($usuarioActual): ?>
                <?php if (es_staff()): ?>
                    <a href="<?= BASE_URL ?>/admin/index.php" class="pill pill-info" style="font-size:.78rem;">Backoffice</a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/cuenta/pedidos.php" class="header-user">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Hola, <?= h(explode(' ', $usuarioActual['nombre'])[0]) ?>
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/login.php" class="header-user">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Ingresar
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/carrito.php" class="cart-link" title="Mi carrito">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                <?php if ($cartCount > 0): ?>
                    <span class="cart-badge"><?= $cartCount ?></span>
                <?php endif; ?>
            </a>
        </div>
    </div>
</header>
<?php endif; ?>
<main class="container">
<?php foreach ($flashes as $f): ?>
    <div class="alert alert-<?= h($f['tipo']) ?>"><?= h($f['mensaje']) ?></div>
<?php endforeach; ?>
