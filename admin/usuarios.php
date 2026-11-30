<?php
require_once __DIR__ . '/_init.php';
require_permiso('usuarios.abm');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear_interno') {
        $nombre = trim($_POST['nombre'] ?? '');
        $email = trim(strtolower($_POST['email'] ?? ''));
        $rol = $_POST['rol'] ?? 'operador';
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6 || strlen($nombre) < 2) {
            flash_set('error', 'Completá nombre, email válido y contraseña de al menos 6 caracteres.');
        } elseif (!in_array($rol, ['administrador', 'operador'], true)) {
            flash_set('error', 'Rol inválido.');
        } else {
            $existe = db()->prepare('SELECT id FROM usuarios WHERE email = ?');
            $existe->execute([$email]);
            if ($existe->fetch()) {
                flash_set('error', 'Ya existe un usuario con ese correo.');
            } else {
                $rolStmt = db()->prepare('SELECT id FROM roles WHERE nombre = ?');
                $rolStmt->execute([$rol]);
                $rolId = $rolStmt->fetchColumn();
                $hash = password_hash($password, PASSWORD_BCRYPT);
                db()->prepare('INSERT INTO usuarios (rol_id, nombre, email, password_hash, activo) VALUES (?, ?, ?, ?, 1)')
                    ->execute([$rolId, $nombre, $email, $hash]);
                flash_set('success', 'Usuario interno creado.');
            }
        }
    } elseif ($accion === 'toggle_activo') {
        $id = (int)$_POST['id'];
        if ($id === (int)$usuarioAdmin['id']) {
            flash_set('error', 'No podés desactivar tu propia cuenta.');
        } else {
            $upd = db()->prepare("UPDATE usuarios u JOIN roles r ON r.id = u.rol_id SET u.activo = 1 - u.activo WHERE u.id = ? AND r.nombre IN ('administrador','operador')");
            $upd->execute([$id]);
            flash_set($upd->rowCount() > 0 ? 'success' : 'error', $upd->rowCount() > 0 ? 'Estado del usuario actualizado.' : 'Usuario interno no encontrado.');
        }
    } elseif ($accion === 'guardar_permisos') {
        $operadorRolId = (int)db()->query("SELECT id FROM roles WHERE nombre = 'operador'")->fetchColumn();
        if ($operadorRolId > 0) {
            db()->prepare('DELETE FROM rol_permisos WHERE rol_id = ?')->execute([$operadorRolId]);
            $ins = db()->prepare('INSERT IGNORE INTO rol_permisos (rol_id, permiso_id) VALUES (?, ?)');
            foreach ($_POST['perm_op'] ?? [] as $pid) {
                $ins->execute([$operadorRolId, (int)$pid]);
            }
            flash_set('success', 'Matriz de permisos de Operador de pedidos actualizada.');
        }
    }
    redirect('usuarios.php');
}

$titulo = 'Usuarios internos y roles';
$seccion_activa = 'usuarios.php';
require __DIR__ . '/_layout_top.php';

$internos = db()->query(
    "SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE r.nombre IN ('administrador','operador') ORDER BY r.id, u.nombre"
)->fetchAll();

$permisos = db()->query('SELECT * FROM permisos ORDER BY orden, id')->fetchAll();
$opRolId = (int)db()->query("SELECT id FROM roles WHERE nombre = 'operador'")->fetchColumn();
$opStmt = db()->prepare('SELECT permiso_id FROM rol_permisos WHERE rol_id = ?');
$opStmt->execute([$opRolId]);
$opPerms = array_flip($opStmt->fetchAll(PDO::FETCH_COLUMN));
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Sistema &rsaquo; Usuarios y roles</div>
        <h1 class="page-title">Usuarios internos y roles</h1>
    </div>
    <button type="button" class="btn btn-primario" onclick="document.getElementById('modal-usuario').classList.add('open')">+ Nuevo usuario</button>
</div>

<div class="card" style="padding:0;overflow:hidden;margin-bottom:22px;">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border);font-weight:700;">Usuarios internos</div>
    <table class="tabla">
        <thead>
            <tr><th>Usuario</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th style="text-align:right;">Acción</th></tr>
        </thead>
        <tbody>
        <?php foreach ($internos as $u): ?>
            <tr>
                <td><strong><?= h($u['nombre']) ?></strong></td>
                <td style="color:var(--muted);"><?= h($u['email']) ?></td>
                <td><span class="pill pill-info"><?= $u['rol'] === 'administrador' ? 'Administrador' : 'Operador de pedidos' ?></span></td>
                <td><span class="pill <?= $u['activo'] ? 'pill-success' : 'pill-neutral' ?>"><?= $u['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                <td style="color:var(--muted);"><?= $u['ultimo_acceso'] ? date('d/m H:i', strtotime($u['ultimo_acceso'])) : '—' ?></td>
                <td style="text-align:right;">
                    <?php if ((int)$u['id'] !== (int)$usuarioAdmin['id']): ?>
                    <form method="post" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="toggle_activo">
                        <input type="hidden" name="id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn btn-secundario btn-sm"><?= $u['activo'] ? 'Dar de baja' : 'Reactivar' ?></button>
                    </form>
                    <?php else: ?>
                        <span style="font-size:.78rem;color:var(--muted);">Sesión actual</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<form method="post" class="card" style="padding:0;overflow:hidden;">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar_permisos">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
        <div>
            <div style="font-weight:700;">Matriz de roles y permisos</div>
            <div style="font-size:.8rem;color:var(--muted);">Editable por el Administrador. Se valida en el servidor en cada acción.</div>
        </div>
        <button type="submit" class="btn btn-primario btn-sm">Guardar permisos</button>
    </div>
    <table class="tabla">
        <thead>
            <tr><th>Permiso</th><th style="text-align:center;">Administrador</th><th style="text-align:center;">Operador de pedidos</th></tr>
        </thead>
        <tbody>
        <?php foreach ($permisos as $p): ?>
            <tr>
                <td><?= h($p['nombre']) ?></td>
                <td style="text-align:center;"><input type="checkbox" checked disabled></td>
                <td style="text-align:center;">
                    <input type="checkbox" name="perm_op[]" value="<?= $p['id'] ?>" <?= isset($opPerms[$p['id']]) ? 'checked' : '' ?>>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</form>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    Los clientes se administran aparte (Comercial &rarr; <a href="clientes.php">Clientes</a>). Todos los permisos se validan en el servidor.
</div>

<div class="modal-backdrop" id="modal-usuario">
    <div class="modal-card" style="max-width:440px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="margin:0;font-size:1.2rem;">Nuevo usuario interno</h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-usuario').classList.remove('open')">&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="crear_interno">
            <div class="form-group">
                <label class="form-label">Nombre</label>
                <input type="text" name="nombre" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Correo corporativo</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Rol</label>
                <select name="rol" class="form-control">
                    <option value="operador">Operador de pedidos</option>
                    <option value="administrador">Administrador (acceso total)</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Contraseña</label>
                <input type="password" name="password" class="form-control" required minlength="6">
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px;">
                <button type="button" class="btn btn-secundario" onclick="document.getElementById('modal-usuario').classList.remove('open')">Cancelar</button>
                <button type="submit" class="btn btn-primario">Crear usuario</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
