<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

if (es_staff()) {
    redirect(BASE_URL . '/admin/index.php');
}

$error = null;
$next = $_GET['next'] ?? ($_POST['next'] ?? (BASE_URL . '/admin/index.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $res = intentar_login_detallado($email, $password, true);
    if ($res['ok']) {
        $destino = (str_starts_with($next, BASE_URL . '/admin') || str_starts_with($next, '/tienda-online/admin'))
            ? $next : (BASE_URL . '/admin/index.php');
        redirect($destino);
    }
    $error = $res['error'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Backoffice - TuTienda</title>
<script src="<?= BASE_URL ?>/assets/js/theme.js?v=20261129c"></script>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=20261129c">
</head>
<body style="background:var(--bg);display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;">
<div style="width:100%;max-width:430px;">
    <form method="post" class="card" style="padding:32px;box-shadow:var(--shadow-md);">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= h($next) ?>">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
            <div>
                <strong style="font-size:1.35rem;color:var(--primary);font-weight:800;">TuTienda</strong>
                <span style="color:var(--muted);font-size:.9rem;margin-left:4px;">backoffice</span>
            </div>
            <?= render_theme_toggle() ?>
        </div>
        <p style="margin:0 0 22px;color:var(--muted);font-size:.86rem;">Acceso solo para personal autorizado.</p>

        <div class="form-group">
            <label class="form-label">Correo corporativo</label>
            <input type="email" name="email" class="form-control" required placeholder="usuario@tutienda.local" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Contraseña</label>
            <input type="password" name="password" class="form-control" required placeholder="••••••••">
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin:10px 0 18px;font-size:.84rem;">
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                <input type="checkbox" name="mantener" value="1" checked> Mantener sesión
            </label>
            <a href="<?= BASE_URL ?>/recuperar.php">¿Olvidaste tu contraseña?</a>
        </div>

        <button type="submit" class="btn btn-primario btn-lg btn-block">Ingresar</button>

        <?php if ($error): ?>
            <div class="alert alert-error" style="margin:14px 0 0;font-size:.84rem;"><?= h($error) ?></div>
        <?php endif; ?>

        <div class="alert alert-warning" style="margin:16px 0 0;font-size:.78rem;">
            Login separado del de clientes. Cada acción vuelve a validar el rol en el servidor.
        </div>
    </form>
    <p style="text-align:center;font-size:.78rem;color:var(--muted);margin-top:12px;">
        Admin: <code>admin@tutienda.local</code> &middot; Operador: <code>operador@tutienda.local</code> (clave <code>123456</code>) &middot;
        <a href="<?= BASE_URL ?>/index.php">Ir a la tienda</a>
    </p>
</div>
</body>
</html>
