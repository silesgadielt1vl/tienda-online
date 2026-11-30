<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/pricing.php';
require_once __DIR__ . '/../includes/inventario.php';
require_permiso('catalogo.abm');

$productoId = (int)($_GET['id'] ?? $_POST['producto_id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM productos WHERE id = ?');
$stmt->execute([$productoId]);
$producto = $stmt->fetch();

if ($producto && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar_todo') {
        $sku = strtoupper(trim($_POST['sku'] ?? ''));
        $nombre = trim($_POST['nombre'] ?? '');
        $catId = $_POST['categoria_id'] ?: null;
        $precio = (float)($_POST['precio'] ?? 0);
        $stockMin = max(0, (int)($_POST['stock_minimo'] ?? 5));
        $desc = trim($_POST['descripcion'] ?? '');
        $guiaTalles = trim($_POST['guia_talles'] ?? '');
        $cuidados = trim($_POST['cuidados'] ?? '');
        $estado = isset($_POST['estado_activo']) ? 'activo' : 'inactivo';

        if ($nombre !== '' && $precio > 0) {
            db()->prepare('UPDATE productos SET sku=?, nombre=?, categoria_id=?, precio=?, stock_minimo=?, descripcion=?, guia_talles=?, cuidados=?, estado=? WHERE id=?')
                ->execute([$sku ?: null, $nombre, $catId, $precio, $stockMin, $desc, $guiaTalles ?: null, $cuidados ?: null, $estado, $productoId]);
        }

        // Guardar grilla de variantes: stock[color][talle] y color_activo[color]
        $pdo = db();
        foreach ($_POST['stock'] ?? [] as $color => $porTalle) {
            $color = trim($color);
            $colorActivo = isset($_POST['color_activo'][$color]) ? 1 : 0;
            foreach ($porTalle as $talle => $cantidad) {
                $talle = trim($talle);
                if ($color === '' || $talle === '') continue;
                $cantidad = max(0, (int)$cantidad);

                $ex = $pdo->prepare('SELECT id, stock FROM variantes WHERE producto_id = ? AND talle = ? AND color = ?');
                $ex->execute([$productoId, $talle, $color]);
                $var = $ex->fetch();

                if ($var) {
                    $diff = $cantidad - (int)$var['stock'];
                    $pdo->prepare('UPDATE variantes SET stock = ?, activo = ? WHERE id = ?')->execute([$cantidad, $colorActivo, $var['id']]);
                    if ($diff !== 0) {
                        movimiento_stock_registrar($pdo, (int)$var['id'], 'ajuste', $diff, null, $usuarioAdmin['id'], 'Edición de artículo');
                    }
                } else {
                    $baseSku = ($sku ?: ('P' . $productoId)) . '-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $talle), 0, 6)) . '-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $color), 0, 6)) . '-' . $productoId;
                    $skuVar = $baseSku;
                    $chkSku = $pdo->prepare('SELECT 1 FROM variantes WHERE sku = ?');
                    $suffix = 1;
                    while (true) {
                        $chkSku->execute([$skuVar]);
                        if (!$chkSku->fetchColumn()) break;
                        $skuVar = $baseSku . '-' . (++$suffix);
                    }
                    $pdo->prepare('INSERT INTO variantes (producto_id, talle, color, sku, stock, activo) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$productoId, $talle, $color, $skuVar, $cantidad, $colorActivo]);
                    $newVarId = (int)$pdo->lastInsertId();
                    if ($cantidad > 0) {
                        movimiento_stock_registrar($pdo, $newVarId, 'ajuste', $cantidad, null, $usuarioAdmin['id'], 'Alta de variante');
                    }
                }
            }
        }
        flash_set('success', 'Cambios del artículo y stock guardados.');
    } elseif ($accion === 'subir_imagen' && !empty($_FILES['imagen']['tmp_name'])) {
        $color = trim($_POST['color'] ?? '') ?: null;
        $ext = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true)) {
            flash_set('error', 'Formato de imagen no permitido.');
        } else {
            $nombreArchivo = 'prod' . $productoId . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
            if (move_uploaded_file($_FILES['imagen']['tmp_name'], __DIR__ . '/../uploads/productos/' . $nombreArchivo)) {
                db()->prepare('INSERT INTO imagenes (producto_id, color, url, orden) VALUES (?, ?, ?, 1)')->execute([$productoId, $color, $nombreArchivo]);
                flash_set('success', 'Imagen subida.');
            }
        }
    } elseif ($accion === 'borrar_imagen') {
        $imgId = (int)$_POST['imagen_id'];
        $img = db()->prepare('SELECT * FROM imagenes WHERE id = ? AND producto_id = ?');
        $img->execute([$imgId, $productoId]);
        $row = $img->fetch();
        if ($row) {
            if (!in_array($row['url'], ['placeholder.svg','remera-negra.svg','remera-blanca.svg','remera-gris.svg','jean-azul.svg','campera-negra.svg','campera-verde.svg','buzo-negro.svg','buzo-beige.svg'], true)) {
                @unlink(__DIR__ . '/../uploads/productos/' . $row['url']);
            }
            db()->prepare('DELETE FROM imagenes WHERE id = ?')->execute([$imgId]);
            flash_set('success', 'Imagen eliminada.');
        }
    }
    redirect('producto_editar.php?id=' . $productoId);
}

$titulo = 'Editar artículo';
$seccion_activa = 'productos.php';
require __DIR__ . '/_layout_top.php';

if (!$producto) {
    echo '<div class="card">Artículo no encontrado. <a href="productos.php">Volver al maestro</a></div>';
    require __DIR__ . '/_layout_bottom.php';
    exit;
}

$categorias = db()->query('SELECT * FROM categorias ORDER BY nombre')->fetchAll();
$variantes = db()->prepare('SELECT * FROM variantes WHERE producto_id = ? ORDER BY color, FIELD(talle,"XS","S","M","L","XL","XXL","36","38","40","42","44","Único"), talle');
$variantes->execute([$productoId]);
$variantes = $variantes->fetchAll();

$colores = array_values(array_unique(array_column($variantes, 'color')));
$talles = array_values(array_unique(array_column($variantes, 'talle')));

if (!empty($_GET['nuevo_color'])) {
    $nc = trim($_GET['nuevo_color']);
    if ($nc !== '' && !in_array($nc, $colores, true)) $colores[] = $nc;
}
if (!empty($_GET['nuevo_talle'])) {
    $nt = trim($_GET['nuevo_talle']);
    if ($nt !== '' && !in_array($nt, $talles, true)) $talles[] = $nt;
}
if (!$colores) $colores = ['Negro'];
if (!$talles) $talles = ['S', 'M', 'L', 'XL'];

$mapaStock = [];
$mapaColorActivo = [];
foreach ($variantes as $v) {
    $mapaStock[$v['color']][$v['talle']] = (int)$v['stock'];
    if ($v['activo']) $mapaColorActivo[$v['color']] = true;
}

$imagenes = db()->prepare('SELECT * FROM imagenes WHERE producto_id = ? ORDER BY orden, id');
$imagenes->execute([$productoId]);
$imagenes = $imagenes->fetchAll();
$imgPorColor = [];
foreach ($imagenes as $im) {
    $imgPorColor[$im['color'] ?: 'General'][] = $im;
}

$descVigente = descuento_vigente_para_producto($productoId, $producto['categoria_id'] ? (int)$producto['categoria_id'] : null, (float)$producto['precio']);
$stockMin = (int)($producto['stock_minimo'] ?? 5);
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Catálogo &rsaquo; Maestro de artículos &rsaquo; <?= h($producto['sku'] ?: ('ART-' . $producto['id'])) ?></div>
        <h1 class="page-title">Editar artículo &middot; <?= h($producto['nombre']) ?></h1>
    </div>
</div>

<form method="post" id="form-producto">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="guardar_todo">
    <input type="hidden" name="producto_id" value="<?= $productoId ?>">

    <div class="grid-2-1">
        <div class="card">
            <h3 class="card-title">Datos generales</h3>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Código (SKU)</label>
                    <input type="text" name="sku" class="form-control" value="<?= h($producto['sku'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Nombre</label>
                    <input type="text" name="nombre" class="form-control" required value="<?= h($producto['nombre']) ?>">
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1.2fr 1fr 1fr;gap:12px;">
                <div class="form-group">
                    <label class="form-label">Categoría</label>
                    <select name="categoria_id" class="form-control">
                        <option value="">(sin categoría)</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $c['id'] == $producto['categoria_id'] ? 'selected' : '' ?>><?= h($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Precio base ($)</label>
                    <input type="number" step="0.01" name="precio" class="form-control" required value="<?= h($producto['precio']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Stock mínimo (alerta)</label>
                    <input type="number" name="stock_minimo" class="form-control" value="<?= $stockMin ?>" min="0">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Descripción</label>
                <textarea name="descripcion" class="form-control" rows="3"><?= h($producto['descripcion'] ?? '') ?></textarea>
            </div>
            <div class="form-row">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Guía de talles (opcional)</label>
                    <textarea name="guia_talles" class="form-control" rows="2" placeholder="Medidas aproximadas por talle..."><?= h($producto['guia_talles'] ?? '') ?></textarea>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Cuidados de la prenda (opcional)</label>
                    <textarea name="cuidados" class="form-control" rows="2" placeholder="Instrucciones de lavado..."><?= h($producto['cuidados'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <div class="card">
            <h3 class="card-title">Estado del artículo</h3>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                    <span class="toggle-sw">
                        <input type="checkbox" name="estado_activo" value="1" <?= $producto['estado'] === 'activo' ? 'checked' : '' ?>>
                        <span class="toggle-sl"></span>
                    </span>
                    <strong><?= $producto['estado'] === 'activo' ? 'Activo' : 'Inactivo' ?></strong>
                </label>
                <span class="pill <?= $producto['estado'] === 'activo' ? 'pill-success' : 'pill-neutral' ?>">
                    <?= $producto['estado'] === 'activo' ? 'Activo' : 'Inactivo' ?>
                </span>
            </div>
            <p style="font-size:.82rem;color:var(--muted);margin:0 0 18px;">
                Al pasar a Inactivo se oculta del catálogo y del carrito. Los pedidos históricos conservan nombre, talle, color y precio.
            </p>
            <div style="border-top:1px solid var(--border);padding-top:14px;">
                <div style="font-weight:700;font-size:.86rem;margin-bottom:6px;">Descuento vigente</div>
                <?php if ($descVigente): ?>
                    <span class="pill pill-danger">
                        -<?= $descVigente['tipo'] === 'porcentaje' ? ((int)$descVigente['valor'] . '%') : money($descVigente['valor']) ?>
                    </span>
                    <span style="font-size:.8rem;color:var(--muted);margin-left:6px;">Hasta <?= date('d/m/Y', strtotime($descVigente['fecha_fin'])) ?></span>
                <?php else: ?>
                    <span style="font-size:.82rem;color:var(--muted);">Sin descuento automático activo</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 class="card-title" style="margin:0;">Grilla de variantes (talle &times; color)</h3>
                <div style="font-size:.8rem;color:var(--muted);">0 = agotado (queda visible, no comprable). Desactivar una variante = color/talle discontinuado.</div>
            </div>
            <div style="display:flex;gap:8px;">
                <button type="button" class="btn btn-secundario btn-sm" onclick="agregarDim('nuevo_color', 'Nombre del nuevo color (ej: Azul)')">+ Color</button>
                <button type="button" class="btn btn-secundario btn-sm" onclick="agregarDim('nuevo_talle', 'Nombre del nuevo talle (ej: XXL)')">+ Talle</button>
            </div>
        </div>

        <div style="overflow-x:auto;">
            <table class="grilla-variantes">
                <thead>
                    <tr>
                        <th>Color \ Talle</th>
                        <?php foreach ($talles as $t): ?><th><?= h($t) ?></th><?php endforeach; ?>
                        <th>Total</th>
                        <th>Activa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($colores as $c):
                        $rowTotal = 0;
                        $estaActiva = isset($mapaColorActivo[$c]) || !isset($mapaStock[$c]);
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px;font-weight:600;">
                                <span style="width:14px;height:14px;border-radius:50%;background:<?= h(color_hex($c)) ?>;border:1px solid rgba(0,0,0,.15);display:inline-block;"></span>
                                <?= h($c) ?>
                            </div>
                        </td>
                        <?php foreach ($talles as $t):
                            $val = $mapaStock[$c][$t] ?? 0;
                            $rowTotal += $val;
                            $cls = $val <= 0 ? 'stock-zero' : ($val <= $stockMin ? 'stock-low' : '');
                        ?>
                        <td>
                            <input type="number" min="0" class="<?= $cls ?>" name="stock[<?= h($c) ?>][<?= h($t) ?>]" value="<?= $val ?>">
                        </td>
                        <?php endforeach; ?>
                        <td><strong><?= $rowTotal ?></strong></td>
                        <td>
                            <label class="toggle-sw">
                                <input type="checkbox" name="color_activo[<?= h($c) ?>]" value="1" <?= $estaActiva ? 'checked' : '' ?>>
                                <span class="toggle-sl"></span>
                            </label>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>

<div class="card" style="margin-bottom:20px;">
    <h3 class="card-title" style="margin-bottom:4px;">Imágenes por color</h3>
    <p style="font-size:.82rem;color:var(--muted);margin:0 0 16px;">Cada color tiene su galería: el cliente que elige un color ve su imagen asociada.</p>

    <?php
    $gruposImg = $colores;
    if (!empty($imgPorColor['General'])) {
        array_unshift($gruposImg, 'General');
    }
    foreach ($gruposImg as $c): $imgsCol = $imgPorColor[$c] ?? []; $esGeneral = ($c === 'General'); ?>
    <div style="display:flex;align-items:center;gap:18px;padding:12px 0;border-bottom:1px solid var(--border);flex-wrap:wrap;">
        <div style="width:120px;display:flex;align-items:center;gap:8px;font-weight:600;">
            <?php if (!$esGeneral): ?>
                <span style="width:14px;height:14px;border-radius:50%;background:<?= h(color_hex($c)) ?>;border:1px solid rgba(0,0,0,.15);"></span>
            <?php endif; ?>
            <?= h($c) ?>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <?php foreach ($imgsCol as $im): ?>
            <div style="position:relative;">
                <img src="<?= BASE_URL ?>/uploads/productos/<?= h($im['url']) ?>" style="width:58px;height:58px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">
                <form method="post" style="position:absolute;top:-6px;right:-6px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="borrar_imagen">
                    <input type="hidden" name="producto_id" value="<?= $productoId ?>">
                    <input type="hidden" name="imagen_id" value="<?= $im['id'] ?>">
                    <button type="submit" title="Eliminar imagen" style="width:20px;height:20px;border-radius:50%;border:none;background:#EF4444;color:#fff;font-size:.78rem;cursor:pointer;line-height:1;">&times;</button>
                </form>
            </div>
            <?php endforeach; ?>

            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="subir_imagen">
                <input type="hidden" name="producto_id" value="<?= $productoId ?>">
                <input type="hidden" name="color" value="<?= $esGeneral ? '' : h($c) ?>">
                <label style="width:58px;height:58px;border:1px dashed #CBD5E1;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;color:var(--muted);font-size:1.3rem;" title="Subir imagen para <?= h($c) ?>">
                    +<input type="file" name="imagen" accept="image/*" style="display:none;" onchange="this.form.submit()">
                </label>
            </form>

            <?php if (!$imgsCol && !$esGeneral): ?>
                <span class="pill pill-warning" style="font-size:.75rem;">Sin imágenes: se muestra la principal</span>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;">
    <a href="productos.php" class="btn btn-secundario">&larr; Volver al maestro</a>
    <div style="display:flex;gap:10px;">
        <a href="producto_editar.php?id=<?= $productoId ?>" class="btn btn-secundario">Cancelar</a>
        <button type="submit" form="form-producto" class="btn btn-primario">Guardar cambios</button>
    </div>
</div>

<script>
function agregarDim(param, msg) {
    const val = prompt(msg);
    if (!val || !val.trim()) return;
    const url = new URL(window.location.href);
    url.searchParams.set(param, val.trim());
    window.location.href = url.toString();
}
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
