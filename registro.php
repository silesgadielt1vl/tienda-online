<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect(BASE_URL . '/index.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $nombreCompleto = trim($nombre . ' ' . $apellido);
    $p1 = $_POST['password'] ?? '';
    $p2 = $_POST['password2'] ?? $p1;

    if ($p1 !== $p2) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (empty($_POST['acepto'])) {
        $error = 'Debés aceptar los términos y la política de privacidad.';
    } else {
        $res = registrar_cliente($nombreCompleto, trim($_POST['email'] ?? ''), $p1, trim($_POST['telefono'] ?? ''));
        if ($res['ok']) {
            flash_set('success', 'Cuenta creada. Ya podés iniciar sesión.');
            redirect(BASE_URL . '/login.php');
        }
        $error = $res['error'];
    }
}

$titulo = 'Crear cuenta';
require __DIR__ . '/header.php';
?>
<div style="max-width:480px;margin:20px auto;">
    <form method="post" class="formulario" style="max-width:100%;">
        <?= csrf_field() ?>
        <h1 style="margin:0 0 18px;font-size:1.45rem;font-weight:800;">Crear cuenta</h1>
        <?php if ($error): ?><div class="alert alert-error" style="margin-top:0;"><?= h($error) ?></div><?php endif; ?>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Nombre</label>
                <input type="text" name="nombre" required placeholder="Juan" value="<?= h($_POST['nombre'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Apellido</label>
                <input type="text" name="apellido" required placeholder="Pérez" value="<?= h($_POST['apellido'] ?? '') ?>">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Correo electrónico</label>
            <input type="email" name="email" required placeholder="tu@email.com" value="<?= h($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Teléfono</label>
            <input type="text" name="telefono" placeholder="11 1234 5678" value="<?= h($_POST['telefono'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Contraseña</label>
            <input type="password" name="password" required minlength="6" placeholder="Mínimo 6 caracteres">
            <div style="font-size:.76rem;color:var(--muted);margin-top:4px;">Se guarda con hash seguro (bcrypt).</div>
        </div>
        <div class="form-group">
            <label class="form-label">Repetir contraseña</label>
            <input type="password" name="password2" required minlength="6" placeholder="Repetí tu contraseña">
        </div>
        <label style="display:flex;align-items:center;gap:8px;font-size:.84rem;margin:12px 0 18px;cursor:pointer;">
            <input type="checkbox" name="acepto" value="1" checked required>
            Acepto los <a href="<?= BASE_URL ?>/legal.php#terminos">términos</a> y la <a href="<?= BASE_URL ?>/legal.php#privacidad">política de privacidad</a>
        </label>
        <button class="btn btn-primario btn-lg btn-block" type="submit">Crear cuenta</button>
        <p style="text-align:center;margin:16px 0 0;font-size:.88rem;color:var(--muted);">
            ¿Ya tenés cuenta? <a href="<?= BASE_URL ?>/login.php" style="font-weight:600;">Iniciá sesión</a>
        </p>
    </form>
</div>
<?php require __DIR__ . '/footer.php'; ?>
