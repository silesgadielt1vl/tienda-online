<?php
require_once __DIR__ . '/includes/auth.php';

$enviado = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    iniciar_recuperacion_password(trim($_POST['email'] ?? ''));
    $enviado = true;
}

$titulo = 'Recuperar contraseña';
require __DIR__ . '/header.php';
?>
<div style="max-width:460px;margin:28px auto;">
    <form method="post" class="formulario" style="max-width:100%;">
        <?= csrf_field() ?>
        <h1 style="margin:0 0 6px;font-size:1.4rem;font-weight:800;">Recuperar contraseña</h1>
        <p style="margin:0 0 18px;color:var(--muted);font-size:.88rem;">Ingresá el correo de tu cuenta y te enviamos un enlace para crear una nueva contraseña.</p>
        <div class="form-group">
            <label class="form-label">Correo electrónico</label>
            <input type="email" name="email" required placeholder="tu@email.com">
        </div>
        <button class="btn btn-primario btn-lg btn-block" type="submit">Enviar enlace</button>

        <?php if ($enviado): ?>
        <div class="alert alert-success" style="margin-top:16px;">
            &#10003; Si el correo existe, te enviamos las instrucciones. Revisá tu bandeja de entrada (o Admin &rarr; Notificaciones en pruebas locales).
        </div>
        <?php endif; ?>

        <p style="text-align:center;margin:16px 0 0;font-size:.88rem;">
            <a href="<?= BASE_URL ?>/login.php">&larr; Volver a iniciar sesión</a>
        </p>
    </form>
</div>
<?php require __DIR__ . '/footer.php'; ?>
