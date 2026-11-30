<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/reportes.php';
require_once __DIR__ . '/../includes/pagos.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'conciliar_uno') {
    csrf_check();
    require_permiso('pedidos.ver');
    $num = trim($_POST['pedido_numero'] ?? '');
    if ($num !== '') {
        $res = pago_reconciliar_pendientes(1, $num);
        $msg = $res[$num] ?? 'Consultado';
        flash_set('info', 'Conciliación #' . $num . ': ' . (is_array($msg) ? $msg['mensaje'] : $msg));
    }
    redirect('index.php');
}

$titulo = 'Resumen';
$seccion_activa = 'index.php';
require __DIR__ . '/_layout_top.php';

$hoy = date('Y-m-d');
$inicioMes = date('Y-m-01');
$hace30 = date('Y-m-d', strtotime('-30 days'));
$vistaGrafico = ($_GET['rango'] ?? '6m') === '30d' ? '30d' : '6m';

$ventasMes = reporte_ventas_por_periodo($inicioMes, $hoy);
$totalMes = array_sum(array_column($ventasMes, 'total_vendido'));
$pedidosPagadosMes = array_sum(array_column($ventasMes, 'cantidad_pedidos'));

$pendientesCount = (int)db()->query("SELECT COUNT(*) FROM pedidos WHERE estado='pendiente_pago'")->fetchColumn();
$porVencer = (int)db()->query("SELECT COUNT(*) FROM pedidos WHERE estado='pendiente_pago' AND reserva_expira IS NOT NULL AND reserva_expira <= DATE_ADD(NOW(), INTERVAL 15 MINUTE)")->fetchColumn();
$clientesNuevos = (int)db()->query("SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE r.nombre = 'cliente' AND u.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();

$chartData = $vistaGrafico === '30d'
    ? array_map(fn($r) => ['label' => date('d/m', strtotime($r['fecha'])), 'total' => (float)$r['total_vendido']], reporte_ventas_por_periodo($hace30, $hoy))
    : array_map(fn($r) => ['label' => $r['mes_label'], 'total' => (float)$r['total']], reporte_ventas_por_mes(6));
$maxChart = max(1, ...array_map(fn($c) => $c['total'], $chartData ?: [['total' => 1]]));

$resumenEstados = reporte_resumen_estados();
$stockCritico = reporte_stock_critico();
$reclamosAbiertos = db()->query(
    "SELECT r.*, p.numero AS pedido_numero FROM reclamos r JOIN pedidos p ON p.id = r.pedido_id WHERE r.estado IN ('abierto','en_proceso') ORDER BY r.id DESC LIMIT 4"
)->fetchAll();
$pagosConciliar = db()->query(
    "SELECT id, numero, total, created_at FROM pedidos WHERE estado = 'pendiente_pago' AND estado_pago IN ('pendiente','rechazado') ORDER BY created_at ASC LIMIT 4"
)->fetchAll();
$masVendidos = reporte_productos_mas_vendidos($hace30, $hoy, 4);
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Inicio</div>
        <h1 class="page-title">Resumen</h1>
    </div>
</div>

<div class="grid-kpi-4">
    <div class="kpi-card">
        <div class="kpi-label">Ventas del mes</div>
        <div class="kpi-value"><?= money($totalMes) ?></div>
        <div class="kpi-sub">Pedidos pagados, preparados y entregados</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Pedidos pagados</div>
        <div class="kpi-value"><?= $pedidosPagadosMes ?></div>
        <div class="kpi-sub">En el mes actual</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Pendientes de pago</div>
        <div class="kpi-value"><?= $pendientesCount ?></div>
        <div class="kpi-sub"><?= $porVencer ?> por vencer pronto</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Clientes nuevos</div>
        <div class="kpi-value"><?= $clientesNuevos ?></div>
        <div class="kpi-sub">Últimos 30 días</div>
    </div>
</div>

<div class="grid-2-1">
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <h3 class="card-title" style="margin:0;">Ventas por <?= $vistaGrafico === '30d' ? 'día' : 'mes' ?></h3>
            <div style="display:flex;gap:6px;">
                <a href="?rango=6m" class="status-pill-link <?= $vistaGrafico === '6m' ? 'active' : '' ?>" style="padding:4px 12px;">6 meses</a>
                <a href="?rango=30d" class="status-pill-link <?= $vistaGrafico === '30d' ? 'active' : '' ?>" style="padding:4px 12px;">30 días</a>
            </div>
        </div>
        <?php if (!$chartData): ?>
            <div style="padding:48px 0;text-align:center;color:var(--muted);">Todavía no hay ventas confirmadas en este período.</div>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($chartData as $c): $pct = max(6, round(($c['total'] / $maxChart) * 100)); ?>
                <div class="bar-col">
                    <div class="bar-val"><?= $c['total'] > 0 ? money($c['total']) : '' ?></div>
                    <div class="bar-fill" style="height:<?= $pct ?>%;"></div>
                    <div class="bar-label"><?= h($c['label']) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="card-title">Pedidos por estado</h3>
        <div style="display:flex;flex-direction:column;gap:12px;">
            <?php foreach (['pendiente_pago','pagado','preparado','entregado','cancelado'] as $est): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <span class="badge-estado estado-<?= $est ?>"><?= h(estado_pedido_label($est)) ?></span>
                <strong><?= $resumenEstados[$est] ?? 0 ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid-4-cards">
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
            <strong style="font-size:.94rem;display:inline-flex;align-items:center;gap:7px;"><span style="color:var(--warning);display:inline-flex;"><?= ui_icon('alert', 17) ?></span> Stock crítico</strong>
            <a href="inventario.php" style="font-size:.8rem;font-weight:600;white-space:nowrap;">Ver inventario</a>
        </div>
        <?php if (!$stockCritico): ?>
            <p style="color:var(--muted);font-size:.84rem;margin:0;">Sin alertas de stock.</p>
        <?php else: foreach (array_slice($stockCritico, 0, 3) as $s): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border);">
                <div>
                    <div style="font-weight:600;font-size:.85rem;"><?= h($s['producto']) ?></div>
                    <div style="font-size:.75rem;color:var(--muted);"><?= h($s['talle']) ?> &middot; <?= h($s['color']) ?></div>
                </div>
                <span class="pill <?= $s['stock'] <= 0 ? 'pill-danger' : 'pill-warning' ?>"><?= (int)$s['stock'] ?> u.</span>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
            <strong style="font-size:.94rem;display:inline-flex;align-items:center;gap:7px;"><span style="color:var(--primary);display:inline-flex;"><?= ui_icon('claims', 17) ?></span> Reclamos abiertos</strong>
            <a href="reclamos.php" style="font-size:.8rem;font-weight:600;white-space:nowrap;">Ver todos</a>
        </div>
        <?php if (!$reclamosAbiertos): ?>
            <p style="color:var(--muted);font-size:.84rem;margin:0;">No hay reclamos abiertos.</p>
        <?php else: foreach ($reclamosAbiertos as $r):
            $num = $r['numero'] ?: generar_numero_reclamo((int)$r['id']);
        ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border);">
                <div>
                    <a href="reclamo_detalle.php?id=<?= $r['id'] ?>" style="font-weight:700;font-size:.85rem;color:var(--text);">#<?= h($num) ?></a>
                    <div style="font-size:.75rem;color:var(--muted);"><?= h($r['motivo']) ?></div>
                </div>
                <span class="badge-estado estado-<?= h($r['estado']) ?>"><?= h(estado_reclamo_label($r['estado'])) ?></span>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;">
            <strong style="font-size:.94rem;display:inline-flex;align-items:center;gap:7px;"><span style="color:var(--primary);display:inline-flex;"><?= ui_icon('payments', 17) ?></span> Pagos a conciliar</strong>
            <a href="pagos.php" style="font-size:.8rem;font-weight:600;white-space:nowrap;">Ir a Pagos</a>
        </div>
        <?php if (!$pagosConciliar): ?>
            <p style="color:var(--muted);font-size:.84rem;margin:0;">Todos los pagos están al día.</p>
        <?php else: foreach ($pagosConciliar as $pc): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border);gap:8px;">
                <a href="pedido_detalle.php?id=<?= $pc['id'] ?>" style="font-weight:700;font-size:.84rem;color:var(--text);">#<?= h($pc['numero']) ?></a>
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="conciliar_uno">
                    <input type="hidden" name="pedido_numero" value="<?= h($pc['numero']) ?>">
                    <button type="submit" class="btn btn-outline-primary btn-sm" style="padding:4px 8px;font-size:.75rem;">Consultar estado</button>
                </form>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <strong style="font-size:.94rem;">Más vendidos del mes</strong>
            <a href="reportes.php" style="font-size:.8rem;font-weight:600;">Reportes</a>
        </div>
        <?php if (!$masVendidos): ?>
            <p style="color:var(--muted);font-size:.84rem;margin:0;">Sin ventas en los últimos 30 días.</p>
        <?php else: foreach ($masVendidos as $mv): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border);">
                <div style="display:flex;align-items:center;gap:8px;min-width:0;">
                    <img src="<?= BASE_URL ?>/uploads/productos/<?= h($mv['imagen']) ?>" style="width:28px;height:28px;border-radius:6px;object-fit:cover;">
                    <span style="font-size:.84rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= h($mv['nombre_producto']) ?></span>
                </div>
                <strong style="font-size:.82rem;"><?= (int)$mv['unidades'] ?> u.</strong>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
