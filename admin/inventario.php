<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/inventario.php';
require_permiso('catalogo.abm');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'ajustar') {
    csrf_check();
    $varId = (int)($_POST['variante_id'] ?? 0);
    $nuevo = max(0, (int)($_POST['nuevo_stock'] ?? 0));
    $nota = trim($_POST['nota'] ?? 'Ajuste manual de stock');
    $res = inventario_ajustar_stock($varId, $nuevo, (int)$usuarioAdmin['id'], $nota);
    flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Stock actualizado y movimiento registrado.' : $res['error']);
    redirect('inventario.php');
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventario_variantes.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Artículo', 'Talle', 'Color', 'Stock', 'Mínimo'], ',', '"', '');
    $all = inventario_listar(['situacion' => 'todas'], 1, 5000);
    foreach ($all['items'] as $it) {
        fputcsv($out, [$it['sku'], $it['producto_nombre'], $it['talle'], $it['color'], $it['stock'], $it['stock_minimo']], ',', '"', '');
    }
    fclose($out);
    exit;
}

$titulo = 'Inventario por variante';
$seccion_activa = 'inventario.php';
require __DIR__ . '/_layout_top.php';

$filtros = [
    'q'            => trim($_GET['q'] ?? ''),
    'situacion'    => $_GET['situacion'] ?? 'critico_agotado',
    'categoria_id' => (int)($_GET['categoria_id'] ?? 0),
];
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$kpis = inventario_resumen_kpis();
$res = inventario_listar($filtros, $pagina, 25);
$movs = inventario_ultimos_movimientos(10);
$categorias = db()->query('SELECT * FROM categorias ORDER BY nombre')->fetchAll();
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Catálogo &rsaquo; Inventario</div>
        <h1 class="page-title">Inventario por variante</h1>
    </div>
    <a href="?export=csv" class="btn btn-secundario">Exportar</a>
</div>

<div class="grid-kpi-3">
    <div class="kpi-card">
        <div class="kpi-label">Variantes activas</div>
        <div class="kpi-value"><?= $kpis['activas'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Stock crítico</div>
        <div class="kpi-value" style="color:var(--warning);"><?= $kpis['critico'] ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Agotadas</div>
        <div class="kpi-value" style="color:var(--danger);"><?= $kpis['agotadas'] ?></div>
    </div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Buscar artículo o SKU" value="<?= h($filtros['q']) ?>" style="flex:1;min-width:220px;">
    <select name="situacion" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="critico_agotado" <?= $filtros['situacion'] === 'critico_agotado' ? 'selected' : '' ?>>Situación: Crítico y agotado</option>
        <option value="agotado" <?= $filtros['situacion'] === 'agotado' ? 'selected' : '' ?>>Solo agotadas (0)</option>
        <option value="critico" <?= $filtros['situacion'] === 'critico' ? 'selected' : '' ?>>Solo stock crítico</option>
        <option value="todas" <?= $filtros['situacion'] === 'todas' ? 'selected' : '' ?>>Todas las variantes</option>
    </select>
    <select name="categoria_id" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Categoría: todas</option>
        <?php foreach ($categorias as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $filtros['categoria_id'] == $c['id'] ? 'selected' : '' ?>><?= h($c['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secundario">Filtrar</button>
</form>

<div class="table-wrap" style="margin-bottom:20px;">
    <table class="tabla">
        <thead>
            <tr><th>SKU</th><th>Artículo</th><th>Talle</th><th>Color</th><th>Stock</th><th>Mínimo</th><th>Situación</th><th style="text-align:right;">Acción</th></tr>
        </thead>
        <tbody>
        <?php foreach ($res['items'] as $it):
            $sit = $it['stock'] <= 0 ? 'Agotado' : ($it['stock'] <= $it['stock_minimo'] ? 'Crítico' : 'Normal');
            $cls = $it['stock'] <= 0 ? 'pill-danger' : ($it['stock'] <= $it['stock_minimo'] ? 'pill-warning' : 'pill-success');
        ?>
            <tr>
                <td style="font-family:ui-monospace,monospace;font-size:.82rem;color:var(--muted);"><?= h($it['sku']) ?></td>
                <td><a href="producto_editar.php?id=<?= $it['producto_id'] ?>" style="font-weight:700;color:var(--text);"><?= h($it['producto_nombre']) ?></a></td>
                <td><?= h($it['talle']) ?></td>
                <td><?= h($it['color']) ?></td>
                <td><strong><?= (int)$it['stock'] ?></strong></td>
                <td style="color:var(--muted);"><?= (int)$it['stock_minimo'] ?></td>
                <td><span class="pill <?= $cls ?>"><?= $sit ?></span></td>
                <td style="text-align:right;">
                    <button type="button" class="btn btn-outline-primary btn-sm"
                            onclick="abrirAjuste(<?= $it['id'] ?>, '<?= h(addslashes($it['producto_nombre'] . ' · ' . $it['talle'] . ' ' . $it['color'])) ?>', <?= (int)$it['stock'] ?>)">
                        Ajustar
                    </button>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$res['items']): ?>
            <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:24px;">No hay variantes en esa situación.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h3 class="card-title">Últimos movimientos de stock</h3>
    <?php if (!$movs): ?>
        <p style="color:var(--muted);margin:0;">Todavía no se registraron movimientos de inventario.</p>
    <?php else: foreach ($movs as $m): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--border);">
            <div>
                <div style="font-weight:600;font-size:.9rem;">
                    <?= ucfirst($m['tipo']) ?>
                    <?= $m['pedido_numero'] ? ' &middot; #' . h($m['pedido_numero']) : '' ?>
                    <?= $m['nota'] ? ' &middot; ' . h($m['nota']) : '' ?>
                </div>
                <div style="font-size:.78rem;color:var(--muted);">
                    <?= h($m['producto_nombre']) ?> (<?= h($m['talle']) ?> &middot; <?= h($m['color']) ?>) &middot;
                    <?= date('d/m H:i', strtotime($m['created_at'])) ?>
                    <?= $m['usuario_nombre'] ? ' &middot; ' . h($m['usuario_nombre']) : '' ?>
                </div>
            </div>
            <strong style="color:<?= $m['cantidad'] >= 0 ? 'var(--success)' : 'var(--danger)' ?>;font-size:1rem;">
                <?= $m['cantidad'] >= 0 ? ('+' . $m['cantidad']) : $m['cantidad'] ?>
            </strong>
        </div>
    <?php endforeach; endif; ?>
</div>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    Toda reposición por cancelación se registra una sola vez (idempotente). El stock nunca queda en negativo.
</div>

<div class="modal-backdrop" id="modal-ajuste">
    <div class="modal-card" style="max-width:420px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h2 style="margin:0;font-size:1.15rem;">Ajustar stock</h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-ajuste').classList.remove('open')">&times;</button>
        </div>
        <p id="aj-label" style="color:var(--muted);font-size:.88rem;margin:0 0 14px;"></p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="ajustar">
            <input type="hidden" name="variante_id" id="aj-var-id">
            <div class="form-group">
                <label class="form-label">Nuevo stock físico</label>
                <input type="number" min="0" name="nuevo_stock" id="aj-stock" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Motivo / nota</label>
                <input type="text" name="nota" class="form-control" value="Ajuste manual · reposición" required>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px;">
                <button type="button" class="btn btn-secundario" onclick="document.getElementById('modal-ajuste').classList.remove('open')">Cancelar</button>
                <button type="submit" class="btn btn-primario">Guardar ajuste</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirAjuste(id, label, stock) {
    document.getElementById('aj-var-id').value = id;
    document.getElementById('aj-label').textContent = label;
    document.getElementById('aj-stock').value = stock;
    document.getElementById('modal-ajuste').classList.add('open');
}
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
