<?php
require_once __DIR__ . '/_init.php';
require_permiso('catalogo.abm');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear') {
        $sku = strtoupper(trim($_POST['sku'] ?? ''));
        $nombre = trim($_POST['nombre'] ?? '');
        $precio = (float)($_POST['precio'] ?? 0);
        $stockMin = max(0, (int)($_POST['stock_minimo'] ?? 5));
        $categoriaId = $_POST['categoria_id'] ?: null;
        $descripcion = trim($_POST['descripcion'] ?? '');
        if ($nombre === '' || $precio <= 0) {
            flash_set('error', 'Nombre y precio son obligatorios (precio > 0).');
        } else {
            $ins = db()->prepare('INSERT INTO productos (categoria_id, sku, nombre, descripcion, precio, stock_minimo, estado) VALUES (?, ?, ?, ?, ?, ?, "activo")');
            $ins->execute([$categoriaId, $sku ?: null, $nombre, $descripcion, $precio, $stockMin]);
            $nuevoId = (int)db()->lastInsertId();
            if ($sku === '') {
                $genSku = 'ART-' . str_pad((string)$nuevoId, 4, '0', STR_PAD_LEFT);
                db()->prepare('UPDATE productos SET sku = ? WHERE id = ?')->execute([$genSku, $nuevoId]);
            }
            flash_set('success', 'Artículo creado. Ahora cargá sus variantes e imágenes.');
            redirect('producto_editar.php?id=' . $nuevoId);
        }
    } elseif ($accion === 'toggle_estado') {
        $id = (int)$_POST['id'];
        db()->prepare("UPDATE productos SET estado = IF(estado='activo','inactivo','activo') WHERE id = ?")->execute([$id]);
        flash_set('success', 'Estado del artículo actualizado.');
    }
    redirect('productos.php');
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="maestro_articulos.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'SKU', 'Nombre', 'Categoría', 'Precio', 'Stock total', 'Estado'], ',', '"', '');
    $rows = db()->query("SELECT p.*, c.nombre AS cat, (SELECT COALESCE(SUM(stock),0) FROM variantes v WHERE v.producto_id = p.id) AS st FROM productos p LEFT JOIN categorias c ON c.id = p.categoria_id ORDER BY p.id DESC")->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [$r['id'], $r['sku'], $r['nombre'], $r['cat'], $r['precio'], $r['st'], $r['estado']], ',', '"', '');
    }
    fclose($out);
    exit;
}

$titulo = 'Maestro de artículos';
$seccion_activa = 'productos.php';
require __DIR__ . '/_layout_top.php';

$q = trim($_GET['q'] ?? '');
$catF = (int)($_GET['categoria_id'] ?? 0);
$estF = trim($_GET['estado'] ?? '');
$stockF = trim($_GET['stock'] ?? '');

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(p.nombre LIKE ? OR p.sku LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($catF > 0) { $where[] = 'p.categoria_id = ?'; $params[] = $catF; }
if (in_array($estF, ['activo', 'inactivo'], true)) { $where[] = 'p.estado = ?'; $params[] = $estF; }

$having = '';
if ($stockF === 'agotado') $having = 'HAVING stock_total <= 0';
elseif ($stockF === 'con_stock') $having = 'HAVING stock_total > 0';

$sql = "SELECT p.*, c.nombre AS categoria_nombre,
               (SELECT COALESCE(SUM(v.stock),0) FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) AS stock_total,
               (SELECT COUNT(DISTINCT v.talle) FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) AS cnt_talles,
               (SELECT COUNT(DISTINCT v.color) FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) AS cnt_colores,
               (SELECT COUNT(*) FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) AS cnt_var,
               COALESCE((SELECT i.url FROM imagenes i WHERE i.producto_id = p.id ORDER BY i.orden LIMIT 1), 'placeholder.svg') AS imagen
        FROM productos p LEFT JOIN categorias c ON c.id = p.categoria_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY p.id $having ORDER BY p.id DESC LIMIT 200";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$productos = $stmt->fetchAll();

$categorias = db()->query('SELECT * FROM categorias ORDER BY nombre')->fetchAll();
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Catálogo &rsaquo; Maestro de artículos</div>
        <h1 class="page-title">Maestro de artículos</h1>
    </div>
    <div style="display:flex;gap:10px;">
        <a href="?export=csv" class="btn btn-secundario">Exportar CSV</a>
        <button type="button" class="btn btn-primario" onclick="document.getElementById('modal-nuevo-art').classList.add('open')">+ Nuevo artículo</button>
    </div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Buscar por SKU o nombre" value="<?= h($q) ?>" style="flex:1;min-width:220px;">
    <select name="categoria_id" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Todas las categorías</option>
        <?php foreach ($categorias as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $catF == $c['id'] ? 'selected' : '' ?>><?= h($c['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="estado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Estado: Todos</option>
        <option value="activo" <?= $estF === 'activo' ? 'selected' : '' ?>>Activo</option>
        <option value="inactivo" <?= $estF === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
    </select>
    <select name="stock" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Stock: Todos</option>
        <option value="con_stock" <?= $stockF === 'con_stock' ? 'selected' : '' ?>>Con stock</option>
        <option value="agotado" <?= $stockF === 'agotado' ? 'selected' : '' ?>>Agotado</option>
    </select>
    <button class="btn btn-secundario" type="submit">Buscar</button>
</form>

<div class="table-wrap">
    <table class="tabla">
        <thead>
            <tr><th>SKU</th><th>Artículo</th><th>Categoría</th><th>Variantes</th><th>Stock</th><th>Precio</th><th>Estado</th><th style="text-align:right;">Acciones</th></tr>
        </thead>
        <tbody>
        <?php foreach ($productos as $p): ?>
            <tr>
                <td style="color:var(--muted);font-family:ui-monospace,monospace;font-size:.82rem;"><?= h($p['sku'] ?: ('ART-' . $p['id'])) ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <img src="<?= BASE_URL ?>/uploads/productos/<?= h($p['imagen']) ?>" style="width:36px;height:36px;border-radius:6px;object-fit:cover;background:#F1F5F9;">
                        <strong><?= h($p['nombre']) ?></strong>
                    </div>
                </td>
                <td><?= h($p['categoria_nombre'] ?? '-') ?></td>
                <td style="color:var(--muted);"><?= (int)$p['cnt_colores'] ?> &times; <?= (int)$p['cnt_talles'] ?> = <?= (int)$p['cnt_var'] ?></td>
                <td>
                    <?php if ((int)$p['stock_total'] <= 0): ?>
                        <span class="pill pill-danger">Agotado</span>
                    <?php else: ?>
                        <strong><?= (int)$p['stock_total'] ?></strong>
                    <?php endif; ?>
                </td>
                <td><strong><?= money($p['precio']) ?></strong></td>
                <td><span class="pill <?= $p['estado'] === 'activo' ? 'pill-success' : 'pill-neutral' ?>"><?= $p['estado'] === 'activo' ? 'Activo' : 'Inactivo' ?></span></td>
                <td style="text-align:right;white-space:nowrap;">
                    <a href="producto_editar.php?id=<?= $p['id'] ?>" class="icon-btn" title="Editar artículo y grilla"><?= ui_icon('edit') ?></a>
                    <a href="<?= BASE_URL ?>/producto.php?id=<?= $p['id'] ?>" target="_blank" class="icon-btn" title="Ver en tienda"><?= ui_icon('eye') ?></a>
                    <form method="post" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="toggle_estado">
                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                        <button type="submit" class="btn btn-secundario btn-sm" style="padding:4px 8px;font-size:.75rem;">
                            <?= $p['estado'] === 'activo' ? 'Inactivar' : 'Activar' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    Maestro de artículos: <strong>Activo</strong> = se vende. <strong>Inactivo</strong> = ya no se comercializa (sale del catálogo y del carrito, pero se conserva en históricos y reportes).
</div>

<div class="modal-backdrop" id="modal-nuevo-art">
    <div class="modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="margin:0;font-size:1.2rem;">Nuevo artículo</h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-nuevo-art').classList.remove('open')">&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="crear">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Código (SKU)</label>
                    <input type="text" name="sku" class="form-control" placeholder="Ej: BZ-0046">
                </div>
                <div class="form-group">
                    <label class="form-label">Categoría</label>
                    <select name="categoria_id" class="form-control">
                        <option value="">(sin categoría)</option>
                        <?php foreach ($categorias as $c): ?><option value="<?= $c['id'] ?>"><?= h($c['nombre']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Nombre *</label>
                <input type="text" name="nombre" class="form-control" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Precio base ($) *</label>
                    <input type="number" step="0.01" name="precio" class="form-control" required min="1">
                </div>
                <div class="form-group">
                    <label class="form-label">Stock mínimo (alerta)</label>
                    <input type="number" name="stock_minimo" class="form-control" value="5" min="0">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Descripción</label>
                <textarea name="descripcion" class="form-control" rows="3"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
                <button type="button" class="btn btn-secundario" onclick="document.getElementById('modal-nuevo-art').classList.remove('open')">Cancelar</button>
                <button type="submit" class="btn btn-primario">Crear y cargar variantes</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
