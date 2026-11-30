<?php
require_once __DIR__ . '/_init.php';
require_permiso('pedidos.ver');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'marcar_preparado_masivo') {
    csrf_check();
    require_permiso('pedidos.estado');
    $ids = $_POST['ids'] ?? [];
    $okCount = 0;
    foreach ($ids as $pid) {
        $res = pedido_cambiar_estado((int)$pid, 'preparado', (int)$usuarioAdmin['id'], 'Marcado como preparado en lote', 'admin');
        if ($res['ok']) $okCount++;
    }
    flash_set($okCount > 0 ? 'success' : 'info', $okCount > 0 ? "Se pasaron {$okCount} pedido(s) a Preparado." : 'Ninguno de los pedidos seleccionados estaba en estado Pagado.');
    redirect('pedidos.php');
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pedidos.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Pedido', 'Fecha', 'Cliente', 'Email', 'Total', 'Estado', 'Pago', 'CP'], ',', '"', '');
    foreach (db()->query('SELECT * FROM pedidos ORDER BY created_at DESC LIMIT 1000')->fetchAll() as $p) {
        fputcsv($out, [$p['numero'], $p['created_at'], $p['nombre_contacto'], $p['email_contacto'], $p['total'], $p['estado'], $p['estado_pago'], $p['cp']], ',', '"', '');
    }
    fclose($out);
    exit;
}

$titulo = 'Pedidos';
$seccion_activa = 'pedidos.php';
require __DIR__ . '/_layout_top.php';

$estado = trim($_GET['estado'] ?? '');
$q = trim($_GET['q'] ?? '');
$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');
$pagoF = trim($_GET['pago'] ?? '');

$where = ['1=1'];
$params = [];
if ($estado !== '') { $where[] = 'p.estado = ?'; $params[] = $estado; }
if ($pagoF !== '')  { $where[] = 'p.estado_pago = ?'; $params[] = $pagoF; }
if ($q !== '') {
    $where[] = '(p.numero LIKE ? OR p.nombre_contacto LIKE ? OR p.email_contacto LIKE ?)';
    $like = '%' . ltrim($q, '#') . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($desde !== '') { $where[] = 'p.created_at >= ?'; $params[] = $desde; }
if ($hasta !== '') { $where[] = 'p.created_at <= DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $hasta; }

$sql = "SELECT p.*, (SELECT COALESCE(SUM(pi.cantidad), 0) FROM pedido_items pi WHERE pi.pedido_id = p.id) AS total_items
        FROM pedidos p WHERE " . implode(' AND ', $where) . " ORDER BY p.created_at DESC LIMIT 300";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$pedidos = $stmt->fetchAll();

// Contadores para las pestañas rápidas
$countsRaw = db()->query("SELECT estado, COUNT(*) AS c FROM pedidos GROUP BY estado")->fetchAll();
$counts = [];
$totalTodos = 0;
foreach ($countsRaw as $r) { $counts[$r['estado']] = (int)$r['c']; $totalTodos += (int)$r['c']; }
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Pedidos</div>
        <h1 class="page-title">Pedidos</h1>
    </div>
    <a href="?export=csv" class="btn btn-secundario">Exportar</a>
</div>

<div class="status-pills">
    <a href="pedidos.php" class="status-pill-link <?= $estado === '' ? 'active' : '' ?>">Todos <?= $totalTodos ?></a>
    <?php foreach (['pendiente_pago','pagado','preparado','entregado','cancelado'] as $e): ?>
        <a href="pedidos.php?estado=<?= $e ?>" class="status-pill-link <?= $estado === $e ? 'active' : '' ?>">
            <?= h(estado_pedido_label($e)) ?> <?= $counts[$e] ?? 0 ?>
        </a>
    <?php endforeach; ?>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <?php if ($estado !== ''): ?><input type="hidden" name="estado" value="<?= h($estado) ?>"><?php endif; ?>
    <input type="text" name="q" class="form-control" placeholder="N° de pedido o cliente" value="<?= h($q) ?>" style="flex:1;min-width:200px;">
    <input type="date" name="desde" class="form-control" style="width:auto;" value="<?= h($desde) ?>">
    <input type="date" name="hasta" class="form-control" style="width:auto;" value="<?= h($hasta) ?>">
    <select name="pago" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Pago: todos</option>
        <option value="pendiente" <?= $pagoF === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
        <option value="aprobado" <?= $pagoF === 'aprobado' ? 'selected' : '' ?>>Aprobado</option>
        <option value="rechazado" <?= $pagoF === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
    </select>
    <button type="submit" class="btn btn-secundario">Filtrar</button>
</form>

<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="marcar_preparado_masivo">
    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr>
                    <th style="width:36px;"></th>
                    <th>Pedido</th><th>Fecha</th><th>Cliente</th><th>Ítems</th><th>Total</th><th>Estado pedido</th><th>Pago</th><th>CP</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pedidos as $p): ?>
                <tr>
                    <td><input type="checkbox" name="ids[]" value="<?= $p['id'] ?>"></td>
                    <td><strong>#<?= h($p['numero']) ?></strong></td>
                    <td style="color:var(--muted);"><?= h(date('d/m H:i', strtotime($p['created_at']))) ?></td>
                    <td><?= h($p['nombre_contacto']) ?></td>
                    <td><?= (int)$p['total_items'] ?></td>
                    <td><strong><?= money($p['total']) ?></strong></td>
                    <td><span class="badge-estado estado-<?= h($p['estado']) ?>"><?= h(estado_pedido_label($p['estado'])) ?></span></td>
                    <td><span class="badge-estado estado-<?= h($p['estado_pago']) ?>"><?= h(estado_pago_label($p['estado_pago'])) ?></span></td>
                    <td style="color:var(--muted);"><?= h($p['cp']) ?></td>
                    <td style="text-align:right;">
                        <a href="pedido_detalle.php?id=<?= $p['id'] ?>" class="icon-btn" title="Ver detalle del pedido"><?= ui_icon('eye') ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$pedidos): ?>
                <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:26px;">No hay pedidos con esos filtros.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pedidos && tiene_permiso('pedidos.estado')): ?>
    <div style="display:flex;align-items:center;gap:12px;margin-top:14px;">
        <button type="submit" class="btn btn-outline-primary btn-sm">Marcar como preparado</button>
        <span style="font-size:.8rem;color:var(--muted);">Acciones masivas según permisos del rol</span>
    </div>
    <?php endif; ?>
</form>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
