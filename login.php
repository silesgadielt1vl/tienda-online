<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';

if (current_user()) {
    redirect(BASE_URL . '/index.php');
}

$error = null;
$next = $_GET['next'] ?? ($_POST['next'] ?? (BASE_URL . '/index.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $res = intentar_login_detallado($email, $password, false);
    if ($res['ok']) {
        $fusion = carrito_fusionar_anonimo_en_usuario((int)$_SESSION['usuario_id']);
        flash_set('success', '¡Hola, ' . explode(' ', $res['user']['nombre'])[0] . '! Iniciaste sesión correctamente.');
        if ($fusion['fusionados'] > 0 && str_contains($next, 'carrito.php') === false && str_contains($next, 'checkout.php') === false) {
            flash_set('info', 'Unimos tu carrito de visitante (' . $fusion['fusionados'] . ' ítem(s)) con tu cuenta.');
        }
        $destino = (str_starts_with($next, BASE_URL) || str_starts_with($next, '/')) ? $next : BASE_URL . '/index.php';
        redirect($destino);
    }
    $error = $res['error'];
}

$titulo = 'Ingresar';
require __DIR__ . '/header.php';
?>
<div style="max-width:440px;margin:24px auto;">
    <form method="post" class="formulario" style="max-width:100%;">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <h1 style="margin:0 0 6px;font-size:1.45rem;font-weight:800;">Iniciar sesión</h1>
        <p style="margin:0 0 18px;color:var(--muted);font-size:.88rem;">Ingresá a tu cuenta para seguir tus pedidos o finalizar la compra.</p>

        <?php if ($error): ?><div class="alert alert-error" style="margin-top:0;"><?= h($error) ?></div><?php endif; ?>

        <div class="form-group">
            <label class="form-label">Correo electrónico</label>
            <input type="email" name="email" required placeholder="tu@email.com" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                <label class="form-label" style="margin:0;">Contraseña</label>
                <a href="<?= BASE_URL ?>/recuperar.php" style="font-size:.82rem;">¿Olvidaste tu contraseña?</a>
            </div>
            <input type="password" name="password" required placeholder="••••••••">
        </div>

        <button class="btn btn-primario btn-lg btn-block" type="submit" style="margin-top:8px;">Ingresar</button>
        <p style="text-align:center;margin:16px 0 0;font-size:.88rem;color:var(--muted);">
            ¿No tenés cuenta? <a href="<?= BASE_URL ?>/registro.php" style="font-weight:600;">Creá tu cuenta</a>
        </p>
    </form>
    <div class="card" style="margin-top:14px;padding:12px 16px;font-size:.8rem;color:var(--muted);background:var(--surface-alt);">
        <strong>Cuentas de prueba</strong> (clave <code>123456</code>):<br>
        Cliente: <code>cliente@tutienda.local</code> &middot; Admin: <code>admin@tutienda.local</code>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
