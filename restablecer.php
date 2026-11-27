<?php
require_once __DIR__ . '/includes/auth.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$usuarioId = $token ? validar_token_reset($token) : null;

$error = null;
$ok = false;

if (!$usuarioId) {
    $error = 'Enlace vencido o ya utilizado. Pedí uno nuevo.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $p1 = $_POST['password'] ?? '';
    $p2 = $_POST['password2'] ?? '';
    if ($p1 !== $p2) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $res = restablecer_password($usuarioId, $p1);
        if ($res['ok']) $ok = true;
        else $error = $res['error'];
    }
}

$titulo = 'Nueva contraseña';
require __DIR__ . '/header.php';
?>
<div style="max-width:460px;margin:28px auto;">
    <div class="formulario" style="max-width:100%;">
        <h1 style="margin:0 0 6px;font-size:1.4rem;font-weight:800;">Nueva contraseña</h1>
        <p style="margin:0 0 18px;color:var(--muted);font-size:.86rem;">Enlace válido por 60 minutos y de un solo uso.</p>

        <?php if ($ok): ?>
            <div class="alert alert-success">Contraseña actualizada correctamente.</div>
            <a href="<?= BASE_URL ?>/login.php" class="btn btn-primario btn-block">Ir a iniciar sesión</a>
        <?php elseif ($usuarioId): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= h($token) ?>">
                <div class="form-group">
                    <label class="form-label">Nueva contraseña</label>
                    <input type="password" name="password" id="pw1" required minlength="6" oninput="checkPw()">
                    <div id="pw-strength" style="font-size:.76rem;color:var(--muted);margin-top:4px;"></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Repetir contraseña</label>
                    <input type="password" name="password2" required minlength="6">
                </div>
                <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
                <button class="btn btn-primario btn-lg btn-block" type="submit">Guardar contraseña</button>
            </form>
        <?php else: ?>
            <div class="alert alert-error"><?= h($error) ?></div>
            <a href="<?= BASE_URL ?>/recuperar.php" class="btn btn-secundario btn-block">Solicitar nuevo enlace</a>
        <?php endif; ?>
    </div>
</div>
<script>
function checkPw() {
    const v = document.getElementById('pw1').value;
    const el = document.getElementById('pw-strength');
    if (!v) { el.textContent = ''; return; }
    if (v.length >= 8 && /[A-Z]/.test(v) && /\d/.test(v)) {
        el.innerHTML = '<span style="color:var(--success);font-weight:600;">Seguridad: buena</span>';
    } else if (v.length >= 6) {
        el.innerHTML = '<span style="color:var(--warning);font-weight:600;">Seguridad: media</span>';
    } else {
        el.innerHTML = '<span style="color:var(--danger);font-weight:600;">Muy corta (mínimo 6)</span>';
    }
}
</script>
<?php require __DIR__ . '/footer.php'; ?>
