<?php
require_once __DIR__ . '/../includes/pedidos.php';

$usuario = require_login();

$estado = trim($_GET['estado'] ?? '');
$periodo = trim($_GET['periodo'] ?? '6m');
$q = trim($_GET['q'] ?? '');

$where = ['p.usuario_id = ?'];
$params = [$usuario['id']];
if ($estado !== '') {
    $where[] = 'p.estado = ?';
    $params[] = $estado;
}
if ($periodo === '30d') {
    $where[] = 'p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
} elseif ($periodo === '6m') {
    $where[] = 'p.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)';
}
if ($q !== '') {
    $where[] = 'p.numero LIKE ?';
    $params[] = '%' . ltrim($q, '#') . '%';
}

$sql = 'SELECT p.*,
               (SELECT COALESCE(SUM(pi.cantidad), 0) FROM pedido_items pi WHERE pi.pedido_id = p.id) AS total_items,
               (SELECT COUNT(*) FROM reclamos r WHERE r.pedido_id = p.id AND r.estado IN ("abierto","en_proceso")) AS reclamos_abiertos
        FROM pedidos p
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY p.created_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$pedidos = $stmt->fetchAll();

$titulo = 'Mis pedidos';
$cuentaSeccion = 'pedidos';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <h1 style="margin:0 0 18px;font-size:1.65rem;font-weight:800;">Mis pedidos</h1>

        <form method="get" style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;">
            <select name="estado" class="form-control" style="width:auto;min-width:170px;" onchange="this.form.submit()">
                <option value="">Todos los estados</option>
                <?php foreach (['pendiente_pago','pagado','preparado','entregado','cancelado'] as $e): ?>
                    <option value="<?= $e ?>" <?= $estado === $e ? 'selected' : '' ?>><?= h(estado_pedido_label($e)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="periodo" class="form-control" style="width:auto;min-width:160px;" onchange="this.form.submit()">
                <option value="6m" <?= $periodo === '6m' ? 'selected' : '' ?>>Últimos 6 meses</option>
                <option value="30d" <?= $periodo === '30d' ? 'selected' : '' ?>>Últimos 30 días</option>
                <option value="all" <?= $periodo === 'all' ? 'selected' : '' ?>>Todo el historial</option>
            </select>
            <input type="text" name="q" class="form-control" placeholder="Buscar por N° de pedido" value="<?= h($q) ?>" style="flex:1;min-width:180px;">
            <button type="submit" class="btn btn-secundario">Buscar</button>
        </form>

        <?php if (!$pedidos): ?>
            <div class="card" style="text-align:center;padding:42px 20px;">
                <p style="margin:0 0 8px;font-weight:700;font-size:1.05rem;">No encontramos pedidos</p>
                <p style="color:var(--muted);margin:0 0 18px;">Cuando realices una compra vas a poder seguir su estado acá.</p>
                <a class="btn btn-primario" href="<?= BASE_URL ?>/index.php">Explorar catálogo</a>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="tabla">
                <thead>
                    <tr>
                        <th>Pedido</th><th>Fecha</th><th>Artículos</th><th>Total</th><th>Estado del pedido</th><th>Pago</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pedidos as $p): ?>
                    <tr>
                        <td><strong>#<?= h($p['numero']) ?></strong></td>
                        <td><?= h(date('d/m/Y', strtotime($p['created_at']))) ?></td>
                        <td><?= (int)$p['total_items'] ?></td>
                        <td><strong><?= money($p['total']) ?></strong></td>
                        <td><span class="badge-estado estado-<?= h($p['estado']) ?>"><?= h(estado_pedido_label($p['estado'])) ?></span></td>
                        <td>
                            <span class="badge-estado estado-<?= h($p['estado_pago']) ?>"><?= h(estado_pago_label($p['estado_pago'])) ?></span>
                            <?php if ((int)$p['reclamos_abiertos'] > 0): ?>
                                <span class="pill pill-warning" style="margin-left:4px;">Reclamo abierto</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="<?= BASE_URL ?>/cuenta/pedido_detalle.php?id=<?= $p['id'] ?>" style="font-weight:600;">Ver detalle &rarr;</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
