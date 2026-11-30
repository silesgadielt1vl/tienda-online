<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/auth.php';
require_permiso('usuarios.abm');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    $cid = (int)($_POST['id'] ?? 0);

    if ($accion === 'toggle_activo' && $cid > 0) {
        $upd = db()->prepare("UPDATE usuarios u JOIN roles r ON r.id = u.rol_id SET u.activo = 1 - u.activo WHERE u.id = ? AND r.nombre = 'cliente'");
        $upd->execute([$cid]);
        flash_set($upd->rowCount() > 0 ? 'success' : 'error', $upd->rowCount() > 0 ? 'Estado de acceso del cliente actualizado.' : 'Cliente no encontrado.');
    } elseif ($accion === 'restablecer_acceso' && $cid > 0) {
        $uStmt = db()->prepare("SELECT u.email FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.id = ? AND r.nombre = 'cliente' AND u.activo = 1");
        $uStmt->execute([$cid]);
        $email = $uStmt->fetchColumn();
        if ($email) {
            iniciar_recuperacion_password($email);
            flash_set('success', 'Se generó enlace de recuperación de acceso (ver Notificaciones).');
        } else {
            flash_set('error', 'El cliente está inactivo; reactivalo primero.');
        }
    }
    redirect('clientes.php?ver=' . $cid);
}

$titulo = 'Clientes';
$seccion_activa = 'clientes.php';
require __DIR__ . '/_layout_top.php';

$q = trim($_GET['q'] ?? '');
$est = trim($_GET['estado'] ?? '');

$where = ["r.nombre = 'cliente'"];
$params = [];
if ($q !== '') {
    $where[] = '(u.nombre LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($est === 'activo') $where[] = 'u.activo = 1';
elseif ($est === 'inactivo') $where[] = 'u.activo = 0';

$sql = "SELECT u.*,
               (SELECT COUNT(*) FROM pedidos p WHERE p.usuario_id = u.id) AS cant_pedidos,
               (SELECT COALESCE(SUM(p.total), 0) FROM pedidos p WHERE p.usuario_id = u.id AND p.estado IN ('pagado','preparado','entregado')) AS total_comprado
        FROM usuarios u JOIN roles r ON r.id = u.rol_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY u.created_at DESC LIMIT 200";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$clientes = $stmt->fetchAll();

$verId = (int)($_GET['ver'] ?? ($clientes[0]['id'] ?? 0));
$sel = null;
$histPedidos = [];
$cantReclamos = 0;
if ($verId > 0) {
    $s = db()->prepare("SELECT u.* FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.id = ? AND r.nombre = 'cliente'");
    $s->execute([$verId]);
    $sel = $s->fetch();
    if ($sel) {
        $ps = db()->prepare('SELECT id, numero, created_at, total, estado FROM pedidos WHERE usuario_id = ? ORDER BY created_at DESC LIMIT 10');
        $ps->execute([$verId]);
        $histPedidos = $ps->fetchAll();
        $rc = db()->prepare("SELECT COUNT(*) FROM reclamos WHERE usuario_id = ? AND estado IN ('abierto','en_proceso')");
        $rc->execute([$verId]);
        $cantReclamos = (int)$rc->fetchColumn();
    }
}
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Comercial &rsaquo; Clientes</div>
        <h1 class="page-title">Clientes</h1>
    </div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Buscar por nombre o correo" value="<?= h($q) ?>" style="max-width:340px;">
    <select name="estado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Estado: todos</option>
        <option value="activo" <?= $est === 'activo' ? 'selected' : '' ?>>Activo</option>
        <option value="inactivo" <?= $est === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
    </select>
    <button type="submit" class="btn btn-secundario">Buscar</button>
</form>

<div class="split-2col">
    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr><th>Cliente</th><th>Correo</th><th>Alta</th><th>Pedidos</th><th>Total comprado</th><th>Estado</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($clientes as $c): ?>
                <tr style="<?= $sel && $sel['id'] == $c['id'] ? 'background:var(--primary-light);' : '' ?>">
                    <td><strong><?= h($c['nombre']) ?></strong></td>
                    <td style="color:var(--muted);"><?= h($c['email']) ?></td>
                    <td style="color:var(--muted);"><?= date('d/m/Y', strtotime($c['created_at'])) ?></td>
                    <td><?= (int)$c['cant_pedidos'] ?></td>
                    <td><strong><?= money($c['total_comprado']) ?></strong></td>
                    <td><span class="pill <?= $c['activo'] ? 'pill-success' : 'pill-neutral' ?>"><?= $c['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                    <td style="text-align:right;">
                        <a href="?ver=<?= $c['id'] ?>&q=<?= urlencode($q) ?>&estado=<?= urlencode($est) ?>" class="icon-btn" title="Ver ficha"><?= ui_icon('eye') ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$clientes): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px;">Sin clientes encontrados.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($sel): ?>
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:4px;">
            <h3 class="card-title" style="margin:0;"><?= h($sel['nombre']) ?></h3>
            <span class="pill <?= $sel['activo'] ? 'pill-success' : 'pill-neutral' ?>"><?= $sel['activo'] ? 'Activo' : 'Inactivo' ?></span>
        </div>
        <div style="font-size:.82rem;color:var(--muted);margin-bottom:14px;">
            <?= h($sel['email']) ?><?= $sel['telefono'] ? ' &middot; ' . h($sel['telefono']) : '' ?><br>
            Cliente desde <?= date('d/m/Y', strtotime($sel['created_at'])) ?>
        </div>

        <div style="display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap;">
            <form method="post" style="flex:1;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="toggle_activo">
                <input type="hidden" name="id" value="<?= $sel['id'] ?>">
                <button type="submit" class="btn <?= $sel['activo'] ? 'btn-outline-peligro' : 'btn-exito' ?> btn-sm btn-block">
                    <?= $sel['activo'] ? 'Dar de baja' : 'Reactivar' ?>
                </button>
            </form>
            <form method="post" style="flex:1;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="restablecer_acceso">
                <input type="hidden" name="id" value="<?= $sel['id'] ?>">
                <button type="submit" class="btn btn-secundario btn-sm btn-block">Restablecer acceso</button>
            </form>
        </div>

        <div style="font-weight:700;font-size:.88rem;margin-bottom:8px;">Historial de pedidos</div>
        <?php if (!$histPedidos): ?>
            <p style="font-size:.82rem;color:var(--muted);margin:0 0 12px;">Sin pedidos registrados.</p>
        <?php else: foreach ($histPedidos as $hp): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);font-size:.84rem;">
                <div>
                    <a href="pedido_detalle.php?id=<?= $hp['id'] ?>" style="font-weight:700;color:var(--text);">#<?= h($hp['numero']) ?></a>
                    <div style="font-size:.74rem;color:var(--muted);"><?= date('d/m/Y', strtotime($hp['created_at'])) ?></div>
                </div>
                <div style="text-align:right;">
                    <strong><?= money($hp['total']) ?></strong><br>
                    <span class="badge-estado estado-<?= h($hp['estado']) ?>" style="font-size:.7rem;"><?= h(estado_pedido_label($hp['estado'])) ?></span>
                </div>
            </div>
        <?php endforeach; endif; ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;font-size:.86rem;">
            <span>Reclamos activos</span>
            <span class="pill <?= $cantReclamos > 0 ? 'pill-warning' : 'pill-neutral' ?>"><?= $cantReclamos ?> abierto<?= $cantReclamos === 1 ? '' : 's' ?></span>
        </div>
        <p style="font-size:.75rem;color:var(--muted);margin:10px 0 0;">Dar de baja bloquea el acceso; el historial se conserva intacto.</p>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
