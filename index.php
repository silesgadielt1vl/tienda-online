<?php
require_once __DIR__ . '/includes/catalogo.php';

$tallesSel = $_GET['talles'] ?? (!empty($_GET['talle']) ? [$_GET['talle']] : []);
if (is_string($tallesSel)) $tallesSel = $tallesSel !== '' ? [$tallesSel] : [];
$coloresSel = $_GET['colores'] ?? (!empty($_GET['color']) ? [$_GET['color']] : []);
if (is_string($coloresSel)) $coloresSel = $coloresSel !== '' ? [$coloresSel] : [];

$filtros = [
    'q'              => trim($_GET['q'] ?? ''),
    'categoria'      => trim($_GET['categoria'] ?? ''),
    'talles'         => $tallesSel,
    'colores'        => $coloresSel,
    'precio_min'     => $_GET['precio_min'] ?? '',
    'precio_max'     => $_GET['precio_max'] ?? '',
    'disponibilidad' => $_GET['disponibilidad'] ?? (!empty($_GET['solo_disponibles']) ? 'en_stock' : ''),
    'ofertas'        => $_GET['ofertas'] ?? '',
    'orden'          => $_GET['orden'] ?? '',
];
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$resultado = catalogo_buscar($filtros, $pagina, 12);
$categorias = categorias_listar_activas();
$opciones = talles_y_colores_disponibles();

$titulo = !empty($filtros['ofertas']) ? 'Ofertas' : 'Catálogo';
$navActiva = !empty($filtros['ofertas']) ? 'ofertas' : ($filtros['categoria'] ? 'categorias' : 'inicio');
require __DIR__ . '/header.php';

$baseParams = $_GET;
unset($baseParams['pagina']);
?>

<div class="breadcrumb">
    <a href="<?= BASE_URL ?>/index.php">Inicio</a>
    <span>&rsaquo;</span>
    <span><?= !empty($filtros['ofertas']) ? 'Ofertas' : 'Catálogo' ?></span>
    <?php if ($filtros['categoria']): ?>
        <span>&rsaquo;</span><span><?= h(ucfirst($filtros['categoria'])) ?></span>
    <?php endif; ?>
</div>

<div class="catalog-layout" id="catalogo">
    <aside class="catalog-sidebar">
        <form method="get" action="<?= BASE_URL ?>/index.php" id="form-filtros">
            <?php if ($filtros['q'] !== ''): ?><input type="hidden" name="q" value="<?= h($filtros['q']) ?>"><?php endif; ?>
            <?php if ($filtros['categoria'] !== ''): ?><input type="hidden" name="categoria" value="<?= h($filtros['categoria']) ?>"><?php endif; ?>
            <?php if (!empty($filtros['ofertas'])): ?><input type="hidden" name="ofertas" value="1"><?php endif; ?>
            <?php if ($filtros['orden'] !== ''): ?><input type="hidden" name="orden" value="<?= h($filtros['orden']) ?>"><?php endif; ?>

            <div class="filter-section">
                <h3 class="filter-title">Categorías</h3>
                <ul class="cat-list">
                    <li>
                        <?php $pAll = $baseParams; unset($pAll['categoria']); ?>
                        <a href="<?= BASE_URL ?>/index.php?<?= http_build_query($pAll) ?>" class="<?= $filtros['categoria'] === '' ? 'active' : '' ?>">
                            <span>Todas</span><span>&rsaquo;</span>
                        </a>
                    </li>
                    <?php foreach ($categorias as $c):
                        $pCat = $baseParams; $pCat['categoria'] = $c['slug'];
                    ?>
                    <li>
                        <a href="<?= BASE_URL ?>/index.php?<?= http_build_query($pCat) ?>"
                           class="<?= $c['padre_id'] ? 'cat-child ' : '' ?><?= $filtros['categoria'] === $c['slug'] ? 'active' : '' ?>">
                            <span><?= h($c['nombre']) ?></span><span>&rsaquo;</span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="filter-section">
                <h3 class="filter-title">Talles</h3>
                <div class="size-chips">
                    <?php foreach ($opciones['talles'] as $t): $sel = in_array($t, $tallesSel, true); ?>
                    <label class="size-chip <?= $sel ? 'selected' : '' ?>">
                        <input type="checkbox" name="talles[]" value="<?= h($t) ?>" <?= $sel ? 'checked' : '' ?> onchange="this.form.submit()">
                        <?= h($t) ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="filter-section">
                <h3 class="filter-title">Colores</h3>
                <div class="color-dots">
                    <?php foreach ($opciones['colores'] as $col): $sel = in_array($col, $coloresSel, true); ?>
                    <label class="color-dot <?= $sel ? 'selected' : '' ?>" title="<?= h($col) ?>"
                           style="background-color: <?= h(color_hex($col)) ?>;">
                        <input type="checkbox" name="colores[]" value="<?= h($col) ?>" <?= $sel ? 'checked' : '' ?> onchange="this.form.submit()">
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="filter-section">
                <h3 class="filter-title">Precio</h3>
                <div class="form-row">
                    <input type="number" class="form-control" name="precio_min" placeholder="Mín" value="<?= h($filtros['precio_min']) ?>" min="0">
                    <input type="number" class="form-control" name="precio_max" placeholder="Máx" value="<?= h($filtros['precio_max']) ?>" min="0">
                </div>
                <button type="submit" class="btn btn-secundario btn-sm btn-block" style="margin-top:8px;">Aplicar precio</button>
            </div>

            <div class="filter-section">
                <h3 class="filter-title">Disponibilidad</h3>
                <label style="display:flex;align-items:center;gap:8px;font-size:.86rem;margin-bottom:6px;cursor:pointer;">
                    <input type="radio" name="disponibilidad" value="" <?= $filtros['disponibilidad'] === '' ? 'checked' : '' ?> onchange="this.form.submit()">
                    Todos (incluye agotados)
                </label>
                <label style="display:flex;align-items:center;gap:8px;font-size:.86rem;margin-bottom:6px;cursor:pointer;">
                    <input type="radio" name="disponibilidad" value="en_stock" <?= $filtros['disponibilidad'] === 'en_stock' ? 'checked' : '' ?> onchange="this.form.submit()">
                    Solo en stock
                </label>
                <label style="display:flex;align-items:center;gap:8px;font-size:.86rem;cursor:pointer;">
                    <input type="radio" name="disponibilidad" value="agotado" <?= $filtros['disponibilidad'] === 'agotado' ? 'checked' : '' ?> onchange="this.form.submit()">
                    Agotado (visible, no comprable)
                </label>
            </div>
        </form>
    </aside>

    <section>
        <div class="catalog-topbar">
            <h1 class="catalog-heading">
                <?= !empty($filtros['ofertas']) ? 'Ofertas' : 'Productos' ?>
                <span>(<?= $resultado['total'] ?>)</span>
            </h1>
            <form method="get" action="<?= BASE_URL ?>/index.php">
                <?php foreach ($baseParams as $k => $v): if ($k === 'orden') continue;
                    if (is_array($v)) { foreach ($v as $vv) echo '<input type="hidden" name="' . h($k) . '[]" value="' . h($vv) . '">'; }
                    else { echo '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">'; }
                endforeach; ?>
                <select name="orden" class="form-control" style="width:auto;min-width:185px;" onchange="this.form.submit()">
                    <option value="">Más relevantes</option>
                    <option value="precio_asc" <?= $filtros['orden'] === 'precio_asc' ? 'selected' : '' ?>>Precio: menor a mayor</option>
                    <option value="precio_desc" <?= $filtros['orden'] === 'precio_desc' ? 'selected' : '' ?>>Precio: mayor a menor</option>
                    <option value="nombre" <?= $filtros['orden'] === 'nombre' ? 'selected' : '' ?>>Nombre A-Z</option>
                </select>
            </form>
        </div>

        <?php
        $hayFiltros = $filtros['q'] !== '' || $filtros['categoria'] !== '' || $tallesSel || $coloresSel || $filtros['precio_min'] !== '' || $filtros['precio_max'] !== '' || $filtros['disponibilidad'] !== '' || !empty($filtros['ofertas']);
        if ($hayFiltros):
        ?>
        <div class="active-filters">
            <?php if ($filtros['q'] !== ''): ?>
                <span class="filter-chip">Búsqueda: "<?= h($filtros['q']) ?>"</span>
            <?php endif; ?>
            <?php if ($filtros['categoria'] !== ''): ?>
                <span class="filter-chip">Categoría: <?= h($filtros['categoria']) ?></span>
            <?php endif; ?>
            <?php foreach ($tallesSel as $t):
                $p = $baseParams; $p['talles'] = array_values(array_diff($tallesSel, [$t]));
            ?>
                <a class="filter-chip" href="<?= BASE_URL ?>/index.php?<?= http_build_query($p) ?>">Talle: <?= h($t) ?> &times;</a>
            <?php endforeach; ?>
            <?php foreach ($coloresSel as $c):
                $p = $baseParams; $p['colores'] = array_values(array_diff($coloresSel, [$c]));
            ?>
                <a class="filter-chip" href="<?= BASE_URL ?>/index.php?<?= http_build_query($p) ?>">Color: <?= h($c) ?> &times;</a>
            <?php endforeach; ?>
            <?php if ($filtros['precio_min'] !== '' || $filtros['precio_max'] !== ''): ?>
                <span class="filter-chip">Precio: <?= $filtros['precio_min'] ? money($filtros['precio_min']) : '$0' ?> – <?= $filtros['precio_max'] ? money($filtros['precio_max']) : '∞' ?></span>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/index.php" style="font-size:.82rem;font-weight:600;margin-left:4px;">Limpiar filtros</a>
        </div>
        <?php endif; ?>

        <?php if (!$resultado['productos']): ?>
            <div class="card" style="text-align:center;padding:48px 20px;">
                <p style="font-size:1.05rem;font-weight:600;margin:0 0 8px;">No se encontraron productos con esos filtros</p>
                <p style="color:var(--muted);margin:0 0 18px;">Probá quitando alguno de los filtros seleccionados.</p>
                <a href="<?= BASE_URL ?>/index.php" class="btn btn-primario">Ver todo el catálogo</a>
            </div>
        <?php else: ?>
        <div class="grid-productos">
            <?php foreach ($resultado['productos'] as $p):
                $sinStock = ((int)$p['stock_total'] <= 0);
                $tieneDesc = $p['precio_con_descuento'] !== null && $p['precio_con_descuento'] < $p['precio'];
                $pct = ($tieneDesc && $p['precio'] > 0) ? round((1 - $p['precio_con_descuento'] / $p['precio']) * 100) : 0;
                $esNuevo = !$tieneDesc && !$sinStock && strtotime($p['created_at']) >= strtotime('-14 days');
            ?>
            <article class="card-producto">
                <a href="<?= BASE_URL ?>/producto.php?id=<?= $p['id'] ?>" class="card-img-wrap">
                    <?php if ($tieneDesc && $pct > 0): ?>
                        <span class="card-badge-top card-badge-offer">-<?= $pct ?>%</span>
                    <?php elseif ($esNuevo): ?>
                        <span class="card-badge-top card-badge-new">Nuevo</span>
                    <?php endif; ?>
                    <?php if ($sinStock): ?>
                        <div class="banner-sin-stock">Sin stock</div>
                    <?php endif; ?>
                    <img src="<?= BASE_URL ?>/uploads/productos/<?= h($p['imagen'] ?: 'placeholder.svg') ?>" alt="<?= h($p['nombre']) ?>">
                </a>
                <div class="info">
                    <div class="card-cat"><?= h(($p['categoria_padre_nombre'] ? $p['categoria_padre_nombre'] . ' · ' : '') . ($p['categoria_nombre'] ?? 'Indumentaria')) ?></div>
                    <h3 class="card-title"><a href="<?= BASE_URL ?>/producto.php?id=<?= $p['id'] ?>"><?= h($p['nombre']) ?></a></h3>
                    <div class="card-price-row">
                        <?php if ($tieneDesc): ?>
                            <span class="precio-actual"><?= money($p['precio_con_descuento']) ?></span>
                            <span class="precio-anterior"><?= money($p['precio']) ?></span>
                        <?php else: ?>
                            <span class="precio-actual"><?= money($p['precio']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($sinStock): ?>
                        <a href="<?= BASE_URL ?>/producto.php?id=<?= $p['id'] ?>" class="btn btn-secundario btn-block" style="background:#CBD5E1;border-color:#CBD5E1;color:#fff;">Sin stock</a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>/producto.php?id=<?= $p['id'] ?>" class="btn btn-primario btn-block">Ver opciones</a>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($resultado['paginas'] > 1): ?>
        <div class="paginacion">
            <?php if ($resultado['pagina'] > 1):
                $qs = $baseParams; $qs['pagina'] = $resultado['pagina'] - 1; ?>
                <a href="<?= BASE_URL ?>/index.php?<?= h(http_build_query($qs)) ?>">&lsaquo;</a>
            <?php endif; ?>
            <?php for ($i = 1; $i <= $resultado['paginas']; $i++):
                $qs = $baseParams; $qs['pagina'] = $i; ?>
                <?php if ($i === $resultado['pagina']): ?>
                    <span class="activa"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>/index.php?<?= h(http_build_query($qs)) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($resultado['pagina'] < $resultado['paginas']):
                $qs = $baseParams; $qs['pagina'] = $resultado['pagina'] + 1; ?>
                <a href="<?= BASE_URL ?>/index.php?<?= h(http_build_query($qs)) ?>">&rsaquo;</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/footer.php'; ?>
