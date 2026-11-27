<?php
require_once __DIR__ . '/../includes/helpers.php';

$usuario = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'agregar') {
        $alias = trim($_POST['alias'] ?? 'Casa');
        $nombre = trim($_POST['nombre_contacto'] ?? $usuario['nombre']);
        $tel = trim($_POST['telefono'] ?? ($usuario['telefono'] ?? ''));
        $dir = trim($_POST['direccion'] ?? '');
        $cp = trim($_POST['cp'] ?? '');
        $loc = trim($_POST['localidad'] ?? '');
        $prov = trim($_POST['provincia'] ?? '');
        $pred = isset($_POST['predeterminada']) ? 1 : 0;
        if ($dir && $cp && $loc) {
            if ($pred) {
                db()->prepare('UPDATE direcciones_usuario SET predeterminada = 0 WHERE usuario_id = ?')->execute([$usuario['id']]);
            }
            db()->prepare(
                'INSERT INTO direcciones_usuario (usuario_id, alias, nombre_contacto, telefono, direccion, cp, localidad, provincia, predeterminada)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$usuario['id'], $alias, $nombre, $tel, $dir, $cp, $loc, $prov, $pred]);
            flash_set('success', 'Dirección guardada.');
        }
    } elseif ($accion === 'eliminar') {
        db()->prepare('DELETE FROM direcciones_usuario WHERE id = ? AND usuario_id = ?')->execute([(int)$_POST['id'], $usuario['id']]);
        flash_set('success', 'Dirección eliminada.');
    }
    redirect(BASE_URL . '/cuenta/direcciones.php');
}

$stmt = db()->prepare('SELECT * FROM direcciones_usuario WHERE usuario_id = ? ORDER BY predeterminada DESC, id DESC');
$stmt->execute([$usuario['id']]);
$direcciones = $stmt->fetchAll();

$titulo = 'Mis direcciones';
$cuentaSeccion = 'direcciones';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <h1 style="margin:0 0 18px;font-size:1.65rem;font-weight:800;">Mis direcciones</h1>
        <div class="split-2col">
            <div style="display:flex;flex-direction:column;gap:12px;">
                <?php if (!$direcciones): ?>
                    <div class="card" style="text-align:center;padding:36px;color:var(--muted);">
                        Todavía no guardaste direcciones de entrega.
                    </div>
                <?php else: foreach ($direcciones as $d): ?>
                    <div class="card" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
                                <strong><?= h($d['alias']) ?></strong>
                                <?php if ($d['predeterminada']): ?><span class="pill pill-info">Predeterminada</span><?php endif; ?>
                            </div>
                            <div style="font-size:.9rem;"><?= h($d['direccion']) ?></div>
                            <div style="font-size:.82rem;color:var(--muted);"><?= h($d['localidad']) ?>, <?= h($d['provincia']) ?> (CP <?= h($d['cp']) ?>) &middot; <?= h($d['telefono']) ?></div>
                        </div>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id" value="<?= $d['id'] ?>">
                            <button type="submit" class="btn btn-secundario btn-sm">Eliminar</button>
                        </form>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <form method="post" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="agregar">
                <h3 class="card-title">Nueva dirección</h3>
                <div class="form-group">
                    <label class="form-label">Alias</label>
                    <input type="text" name="alias" class="form-control" placeholder="Casa / Trabajo" value="Casa">
                </div>
                <div class="form-group">
                    <label class="form-label">Quién recibe</label>
                    <input type="text" name="nombre_contacto" class="form-control" value="<?= h($usuario['nombre']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Teléfono</label>
                    <input type="text" name="telefono" class="form-control" value="<?= h($usuario['telefono'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Dirección</label>
                    <input type="text" name="direccion" class="form-control" required placeholder="Av. Corrientes 1234">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Código postal</label>
                        <input type="text" name="cp" class="form-control" required placeholder="1425">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Localidad</label>
                        <input type="text" name="localidad" class="form-control" required placeholder="CABA">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Provincia</label>
                    <input type="text" name="provincia" class="form-control" required value="Buenos Aires">
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-size:.86rem;margin-bottom:14px;">
                    <input type="checkbox" name="predeterminada" value="1" checked> Usar como dirección predeterminada
                </label>
                <button type="submit" class="btn btn-primario btn-block">Guardar dirección</button>
            </form>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
