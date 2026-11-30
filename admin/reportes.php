<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/reportes.php';
require_permiso('reportes.ver');

$periodo = $_GET['periodo'] ?? '6m';
$hasta = $_GET['hasta'] ?? date('Y-m-d');
$desde = $_GET['desde'] ?? match ($periodo) {
    '30d' => date('Y-m-d', strtotime('-30 days')),
    '90d' => date('Y-m-d', strtotime('-90 days')),
    default => date('Y-m-01', strtotime('-5 months')),
};

$ventasMes = reporte_ventas_por_mes(6);
$ventasDia = reporte_ventas_por_periodo($desde, $hasta);
$topProductos = reporte_productos_mas_vendidos($desde, $hasta, 6);
$ventasPorTalle = reporte_ventas_por_talle($desde, $hasta);
$stockCritico = reporte_stock_critico();
$cancelacionesMotivo = reporte_cancelaciones_por_motivo($desde, $hasta);
$reclamosMotivo = reporte_reclamos_por_motivo($desde, $hasta);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reportes_tutienda.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Sección', 'Concepto', 'Cantidad / Pedidos', 'Importe / Stock'], ',', '"', '');
    foreach ($ventasDia as $v) fputcsv($out, ['Ventas por día', $v['fecha'], $v['cantidad_pedidos'], $v['total_vendido']], ',', '"', '');
    foreach ($topProductos as $p) fputcsv($out, ['Más vendidos', $p['nombre_producto'], $p['unidades'], $p['total']], ',', '"', '');
    foreach ($ventasPorTalle as $t) fputcsv($out, ['Ventas por talle', $t['talle'], $t['unidades'], ''], ',', '"', '');
    foreach ($stockCritico as $s) fputcsv($out, ['Stock crítico', $s['producto'] . ' (' . $s['talle'] . ' ' . $s['color'] . ')', $s['stock'], ''], ',', '"', '');
    fclose($out);
    exit;
}

$titulo = 'Reportes';
$seccion_activa = 'reportes.php';
require __DIR__ . '/_layout_top.php';

$serieVentas = $periodo === '30d'
    ? array_map(fn($r) => ['label' => date('d/m', strtotime($r['fecha'])), 'total' => (float)$r['total_vendido']], $ventasDia)
    : array_map(fn($r) => ['label' => $r['mes_label'], 'total' => (float)$r['total']], $ventasMes);
$maxVentas = max(1, ...array_map(fn($x) => $x['total'], $serieVentas ?: [['total' => 1]]));
$maxTalle = max(1, ...array_map(fn($x) => (int)$x['unidades'], $ventasPorTalle ?: [['unidades' => 1]]));
$maxCancel = max(1, ...array_map(fn($x) => (int)$x['cantidad'], $cancelacionesMotivo ?: [['cantidad' => 1]]));
$maxRec = max(1, ...array_map(fn($x) => (int)$x['cantidad'], $reclamosMotivo ?: [['cantidad' => 1]]));
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Comercial &rsaquo; Reportes</div>
        <h1 class="page-title">Reportes</h1>
    </div>
    <form method="get" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <select name="periodo" class="form-control" style="width:auto;" onchange="this.form.submit()">
            <option value="6m" <?= $periodo === '6m' ? 'selected' : '' ?>>Período: Últimos 6 meses</option>
            <option value="30d" <?= $periodo === '30d' ? 'selected' : '' ?>>Período: Últimos 30 días</option>
            <option value="90d" <?= $periodo === '90d' ? 'selected' : '' ?>>Período: Últimos 90 días</option>
        </select>
        <span class="pill pill-neutral" style="padding:8px 12px;">Considera: Pagados + Preparados + Entregados</span>
        <a href="?periodo=<?= h($periodo) ?>&export=csv" class="btn btn-secundario">Exportar CSV</a>
    </form>
</div>

<div class="grid-2">
    <div class="card">
        <h3 class="card-title" style="margin-bottom:2px;">Ventas por período</h3>
        <div style="font-size:.8rem;color:var(--muted);margin-bottom:10px;">Importe de pedidos pagados</div>
        <?php if (!$serieVentas): ?>
            <p style="color:var(--muted);padding:40px 0;text-align:center;">Sin ventas en este período.</p>
        <?php else: ?>
        <div class="bar-chart">
            <?php foreach ($serieVentas as $s): $hPct = max(8, round(($s['total'] / $maxVentas) * 100)); ?>
            <div class="bar-col">
                <div class="bar-val"><?= $s['total'] > 0 ? money($s['total']) : '' ?></div>
                <div class="bar-fill" style="height:<?= $hPct ?>%;"></div>
                <div class="bar-label"><?= h($s['label']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title" style="margin-bottom:2px;">Ventas por talle</h3>
        <div style="font-size:.8rem;color:var(--muted);margin-bottom:10px;">Para decidir qué curva de talles reponer</div>
        <?php if (!$ventasPorTalle): ?>
            <p style="color:var(--muted);padding:40px 0;text-align:center;">Todavía no hay unidades vendidas.</p>
        <?php else: ?>
        <div class="bar-chart">
            <?php foreach ($ventasPorTalle as $t): $hPct = max(8, round(((int)$t['unidades'] / $maxTalle) * 100)); ?>
            <div class="bar-col">
                <div class="bar-val"><?= (int)$t['unidades'] ?></div>
                <div class="bar-fill amber" style="height:<?= $hPct ?>%;"></div>
                <div class="bar-label"><?= h($t['talle']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h3 class="card-title">Productos más vendidos</h3>
        <table class="tabla">
            <thead><tr><th>Artículo</th><th>Unid.</th><th style="text-align:right;">Importe</th></tr></thead>
            <tbody>
            <?php if (!$topProductos): ?>
                <tr><td colspan="3" style="color:var(--muted);text-align:center;">Sin ventas registradas.</td></tr>
            <?php else: foreach ($topProductos as $p): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <img src="<?= BASE_URL ?>/uploads/productos/<?= h($p['imagen']) ?>" style="width:30px;height:30px;border-radius:6px;object-fit:cover;">
                            <strong><?= h($p['nombre_producto']) ?></strong>
                        </div>
                    </td>
                    <td><?= (int)$p['unidades'] ?></td>
                    <td style="text-align:right;"><strong><?= money($p['total']) ?></strong></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h3 class="card-title">Stock crítico</h3>
        <table class="tabla">
            <thead><tr><th>Artículo</th><th>Variante</th><th style="text-align:right;">Stock</th></tr></thead>
            <tbody>
            <?php if (!$stockCritico): ?>
                <tr><td colspan="3" style="color:var(--muted);text-align:center;">Sin variantes en stock crítico.</td></tr>
            <?php else: foreach (array_slice($stockCritico, 0, 6) as $s): ?>
                <tr>
                    <td><strong><?= h($s['producto']) ?></strong></td>
                    <td style="color:var(--muted);"><?= h($s['talle']) ?> &middot; <?= h($s['color']) ?></td>
                    <td style="text-align:right;"><span class="pill <?= $s['stock'] <= 0 ? 'pill-danger' : 'pill-warning' ?>"><?= (int)$s['stock'] ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h3 class="card-title">Cancelaciones por motivo</h3>
        <?php if (!$cancelacionesMotivo): ?>
            <p style="color:var(--muted);margin:0;">Sin cancelaciones en el período.</p>
        <?php else: ?>
        <div class="hbar-list">
            <?php foreach ($cancelacionesMotivo as $cm): $w = max(8, round(((int)$cm['cantidad'] / $maxCancel) * 100)); ?>
            <div class="hbar-row">
                <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= h($cm['motivo']) ?>"><?= h($cm['motivo']) ?></span>
                <div class="hbar-track"><div class="hbar-fill danger" style="width:<?= $w ?>%;"></div></div>
                <strong style="text-align:right;"><?= (int)$cm['cantidad'] ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title">Reclamos por motivo</h3>
        <?php if (!$reclamosMotivo): ?>
            <p style="color:var(--muted);margin:0;">Sin reclamos en el período.</p>
        <?php else: ?>
        <div class="hbar-list">
            <?php foreach ($reclamosMotivo as $rm): $w = max(8, round(((int)$rm['cantidad'] / $maxRec) * 100)); ?>
            <div class="hbar-row">
                <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= h($rm['motivo']) ?>"><?= h($rm['motivo']) ?></span>
                <div class="hbar-track"><div class="hbar-fill" style="width:<?= $w ?>%;"></div></div>
                <strong style="text-align:right;"><?= (int)$rm['cantidad'] ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="alert alert-warning" style="font-size:.82rem;">
    Criterio de ventas: se contabilizan pedidos pagados, preparados y entregados. Pendientes de pago, rechazados y cancelados no suman (las cancelaciones se informan aparte).
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
