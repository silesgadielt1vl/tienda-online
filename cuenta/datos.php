<?php
require_once __DIR__ . '/../includes/auth.php';

$usuario = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'actualizar_perfil') {
        $nombre = trim($_POST['nombre'] ?? '');
        $tel = trim($_POST['telefono'] ?? '');
        if (strlen($nombre) < 2) {
            flash_set('error', 'Ingresá tu nombre.');
        } else {
            db()->prepare('UPDATE usuarios SET nombre = ?, telefono = ? WHERE id = ?')->execute([$nombre, $tel, $usuario['id']]);
            flash_set('success', 'Datos actualizados.');
        }
    } elseif ($accion === 'cambiar_password') {
        $actual = $_POST['password_actual'] ?? '';
        $nueva = $_POST['password_nueva'] ?? '';
        $rep = $_POST['password_repetir'] ?? '';
        $hashActual = db()->query('SELECT password_hash FROM usuarios WHERE id = ' . (int)$usuario['id'])->fetchColumn();
        if (!password_verify($actual, $hashActual)) {
            flash_set('error', 'La contraseña actual no es correcta.');
        } elseif ($nueva !== $rep) {
            flash_set('error', 'Las contraseñas nuevas no coinciden.');
        } else {
            $res = restablecer_password((int)$usuario['id'], $nueva);
            flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Contraseña actualizada.' : $res['error']);
        }
    }
    redirect(BASE_URL . '/cuenta/datos.php');
}

$titulo = 'Mis datos';
$cuentaSeccion = 'datos';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <h1 style="margin:0 0 18px;font-size:1.65rem;font-weight:800;">Mis datos</h1>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;">
            <form method="post" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_perfil">
                <h3 class="card-title">Datos personales</h3>
                <div class="form-group">
                    <label class="form-label">Nombre completo</label>
                    <input type="text" name="nombre" class="form-control" required value="<?= h($usuario['nombre']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Correo electrónico</label>
                    <input type="email" class="form-control" value="<?= h($usuario['email']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label class="form-label">Teléfono</label>
                    <input type="text" name="telefono" class="form-control" value="<?= h($usuario['telefono'] ?? '') ?>">
                </div>
                <button type="submit" class="btn btn-primario">Guardar cambios</button>
            </form>

            <form method="post" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="cambiar_password">
                <h3 class="card-title">Cambiar contraseña</h3>
                <div class="form-group">
                    <label class="form-label">Contraseña actual</label>
                    <input type="password" name="password_actual" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Nueva contraseña</label>
                    <input type="password" name="password_nueva" class="form-control" required minlength="6">
                </div>
                <div class="form-group">
                    <label class="form-label">Repetir nueva contraseña</label>
                    <input type="password" name="password_repetir" class="form-control" required minlength="6">
                </div>
                <button type="submit" class="btn btn-outline-primary">Actualizar contraseña</button>
            </form>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
