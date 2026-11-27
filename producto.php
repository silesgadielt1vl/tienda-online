<?php
require_once __DIR__ . '/includes/catalogo.php';
require_once __DIR__ . '/includes/cart.php';

$id = (int)($_GET['id'] ?? 0);
$producto = producto_obtener($id);
if (!$producto || $producto['estado'] !== 'activo') {
    http_response_code(404);
    $titulo = 'Producto no encontrado';
    require __DIR__ . '/header.php';
    echo '<div class="card" style="text-align:center;padding:48px;"><h2>Producto no encontrado</h2><p style="color:var(--muted);">El artículo que buscás no existe o fue discontinuado.</p><a class="btn btn-primario" href="' . BASE_URL . '/index.php">Volver al catálogo</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

$mensajeError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_carrito'])) {
    csrf_check();
    $varianteId = (int)($_POST['variante_id'] ?? 0);
    $cantidad = max(1, (int)($_POST['cantidad'] ?? 1));
    if (!$varianteId) {
        $mensajeError = 'Elegí color y talle antes de agregar al carrito.';
    } else {
        $res = carrito_agregar_item($varianteId, $cantidad);
        if ($res['ok']) {
            flash_set('success', 'Producto agregado al carrito.');
            redirect(BASE_URL . '/carrito.php');
        }
        $mensajeError = $res['error'];
    }
}

$variantes = producto_variantes($id);
$imagenes = producto_imagenes($id);
if (!$imagenes) {
    $imagenes = [['url' => 'placeholder.svg', 'color' => null]];
}
$talles = array_values(array_unique(array_column($variantes, 'talle')));
$colores = array_values(array_unique(array_column($variantes, 'color')));

$stockPorColor = [];
foreach ($colores as $c) {
    $stockPorColor[$c] = array_sum(array_map(fn($v) => $v['color'] === $c ? (int)$v['stock'] : 0, $variantes));
}

$colorInicial = $colores[0] ?? null;
foreach ($colores as $c) {
    if ($stockPorColor[$c] > 0) { $colorInicial = $c; break; }
}
$talleInicial = null;
foreach ($variantes as $v) {
    if ($v['color'] === $colorInicial && (int)$v['stock'] > 0) { $talleInicial = $v['talle']; break; }
}
if ($talleInicial === null && $talles) $talleInicial = $talles[0];

$tieneDesc = $producto['precio_con_descuento'] !== null && $producto['precio_con_descuento'] < $producto['precio'];
$pct = ($tieneDesc && $producto['precio'] > 0) ? round((1 - $producto['precio_con_descuento'] / $producto['precio']) * 100) : 0;

$titulo = $producto['nombre'];
$navActiva = 'categorias';
require __DIR__ . '/header.php';
?>

<div class="breadcrumb">
    <a href="<?= BASE_URL ?>/index.php">Inicio</a>
    <span>&rsaquo;</span>
    <?php if ($producto['categoria_nombre']): ?>
        <a href="<?= BASE_URL ?>/index.php?categoria=<?= h($producto['categoria_slug']) ?>"><?= h($producto['categoria_nombre']) ?></a>
        <span>&rsaquo;</span>
    <?php endif; ?>
    <span><?= h($producto['nombre']) ?></span>
</div>

<?php if ($mensajeError): ?><div class="alert alert-error"><?= h($mensajeError) ?></div><?php endif; ?>

<div class="producto-detalle">
    <div class="gallery-layout">
        <div class="gallery-thumbs">
            <?php foreach ($imagenes as $idx => $img): ?>
            <button type="button" class="gallery-thumb <?= $idx === 0 ? 'active' : '' ?>"
                    onclick="seleccionarImagen('<?= h($img['url']) ?>', this)">
                <img src="<?= BASE_URL ?>/uploads/productos/<?= h($img['url']) ?>" alt="">
            </button>
            <?php endforeach; ?>
        </div>
        <div class="gallery-main">
            <div class="banner-sin-stock" id="banner-sin-stock" style="display:none;">Sin stock</div>
            <img id="imagen-principal" src="<?= BASE_URL ?>/uploads/productos/<?= h($imagenes[0]['url']) ?>" alt="<?= h($producto['nombre']) ?>">
        </div>
    </div>

    <div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
            <span style="font-size:.84rem;color:var(--muted);">
                <?= h(($producto['categoria_padre_nombre'] ? $producto['categoria_padre_nombre'] . ' › ' : '') . ($producto['categoria_nombre'] ?? 'Catálogo')) ?>
            </span>
            <span class="pill pill-success">Activo</span>
        </div>

        <h1 style="margin:6px 0 6px;font-size:1.75rem;font-weight:800;letter-spacing:-.02em;"><?= h($producto['nombre']) ?></h1>
        <p style="margin:0 0 14px;color:var(--muted);font-size:.84rem;">
            SKU <span id="sku-actual"><?= h($producto['sku'] ?: ('ART-' . $producto['id'])) ?></span>
        </p>

        <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;">
            <?php if ($tieneDesc): ?>
                <span style="font-size:1.85rem;font-weight:800;"><?= money($producto['precio_con_descuento']) ?></span>
                <span class="precio-anterior" style="font-size:1.1rem;"><?= money($producto['precio']) ?></span>
                <?php if ($pct > 0): ?><span class="pill pill-danger">-<?= $pct ?>%</span><?php endif; ?>
            <?php else: ?>
                <span style="font-size:1.85rem;font-weight:800;"><?= money($producto['precio']) ?></span>
            <?php endif; ?>
        </div>

        <form method="post" id="form-agregar">
            <?= csrf_field() ?>
            <input type="hidden" name="variante_id" id="variante_id" value="">

            <div style="margin-bottom:16px;">
                <div style="font-size:.88rem;margin-bottom:8px;">
                    <strong>Color:</strong> <span id="label-color" style="color:var(--text-secondary);"></span>
                </div>
                <div class="color-dots" id="selector-color">
                    <?php foreach ($colores as $c): $agotadoTotal = ($stockPorColor[$c] ?? 0) <= 0; ?>
                        <button type="button"
                                class="color-dot <?= $agotadoTotal ? 'agotado' : '' ?>"
                                data-color="<?= h($c) ?>"
                                title="<?= h($c) . ($agotadoTotal ? ' (sin stock en ningún talle)' : '') ?>"
                                style="background-color:<?= h(color_hex($c)) ?>;width:30px;height:30px;"></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="margin-bottom:16px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <span style="font-size:.88rem;"><strong>Talle:</strong> <span id="label-talle" style="color:var(--text-secondary);"></span></span>
                    <a href="#tabs-producto" onclick="abrirTab('talles')" style="font-size:.82rem;">Guía de talles</a>
                </div>
                <div class="size-chips" id="selector-talle">
                    <?php foreach ($talles as $t): ?>
                        <button type="button" class="size-chip" data-talle="<?= h($t) ?>" style="min-width:46px;height:38px;"><?= h($t) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div id="aviso-stock"></div>

            <div style="display:flex;gap:12px;align-items:center;margin-top:16px;">
                <div class="qty-stepper">
                    <button type="button" onclick="cambiarCant(-1)">&minus;</button>
                    <input type="number" name="cantidad" id="cantidad" value="1" min="1" readonly>
                    <button type="button" onclick="cambiarCant(1)">+</button>
                </div>
                <button type="submit" name="agregar_carrito" class="btn btn-primario btn-lg" id="btn-agregar" style="flex:1;" disabled>
                    Agregar al carrito
                </button>
            </div>
        </form>

        <div class="shipping-box">
            <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:.9rem;margin-bottom:10px;">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                Calculá tu envío
            </div>
            <div style="display:flex;gap:8px;">
                <input type="text" id="cp-sim" class="form-control" placeholder="Tu código postal (ej: 1425)" value="1425" maxlength="8">
                <button type="button" class="btn btn-outline-primary" onclick="calcularEnvio()">Calcular</button>
            </div>
            <div id="envio-resultado" style="margin-top:10px;font-size:.85rem;"></div>
        </div>

        <div id="tabs-producto">
            <div class="tabs-nav">
                <button type="button" class="tab-btn active" data-tab="desc" onclick="abrirTab('desc')">Descripción</button>
                <button type="button" class="tab-btn" data-tab="talles" onclick="abrirTab('talles')">Talles y medidas</button>
                <button type="button" class="tab-btn" data-tab="cuidados" onclick="abrirTab('cuidados')">Cuidados</button>
            </div>
            <div class="tab-panel active" id="tab-desc">
                <?= nl2br(h($producto['descripcion'] ?: 'Prenda de indumentaria de calidad seleccionada.')) ?>
            </div>
            <div class="tab-panel" id="tab-talles">
                <?= nl2br(h($producto['guia_talles'] ?: "Medidas aproximadas por talle:\nS: Pecho 92-96 cm · Largo 68 cm\nM: Pecho 98-102 cm · Largo 70 cm\nL: Pecho 104-108 cm · Largo 72 cm\nXL: Pecho 110-114 cm · Largo 74 cm")) ?>
            </div>
            <div class="tab-panel" id="tab-cuidados">
                <?= nl2br(h($producto['cuidados'] ?: 'Lavar con agua fría del revés. No usar blanqueador. Secar a la sombra y planchar a temperatura baja.')) ?>
            </div>
        </div>
    </div>
</div>

<script>
const variantes = <?= json_encode($variantes, JSON_UNESCAPED_UNICODE) ?>;
const imagenesPorColor = <?= json_encode(array_column(array_filter($imagenes, fn($i) => $i['color']), 'url', 'color'), JSON_UNESCAPED_UNICODE) ?>;
const baseUploads = '<?= BASE_URL ?>/uploads/productos/';
const skuBase = <?= json_encode($producto['sku'] ?: ('ART-' . $producto['id'])) ?>;

let colorSel = <?= json_encode($colorInicial) ?>;
let talleSel = <?= json_encode($talleInicial) ?>;

function seleccionarImagen(url, btn) {
    document.getElementById('imagen-principal').src = baseUploads + url;
    document.querySelectorAll('.gallery-thumb').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
}

function cambiarCant(delta) {
    const inp = document.getElementById('cantidad');
    const max = parseInt(inp.max || '99', 10);
    let val = parseInt(inp.value || '1', 10) + delta;
    if (val < 1) val = 1;
    if (max > 0 && val > max) val = max;
    inp.value = val;
}

function abrirTab(name) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.toggle('active', p.id === 'tab-' + name));
}

function actualizar() {
    document.getElementById('label-color').textContent = colorSel || 'Elegí un color';
    document.getElementById('label-talle').textContent = talleSel || 'Elegí un talle';

    document.querySelectorAll('#selector-color .color-dot').forEach(el => el.classList.toggle('selected', el.dataset.color === colorSel));
    document.querySelectorAll('#selector-talle .size-chip').forEach(el => {
        el.classList.toggle('selected', el.dataset.talle === talleSel);
        const v = variantes.find(x => x.color === colorSel && x.talle === el.dataset.talle);
        el.classList.toggle('agotado', Boolean(colorSel && (!v || parseInt(v.stock, 10) <= 0)));
    });

    if (colorSel && imagenesPorColor[colorSel]) {
        document.getElementById('imagen-principal').src = baseUploads + imagenesPorColor[colorSel];
    }

    const variante = variantes.find(v => v.color === colorSel && v.talle === talleSel);
    const aviso = document.getElementById('aviso-stock');
    const boton = document.getElementById('btn-agregar');
    const inputId = document.getElementById('variante_id');
    const banner = document.getElementById('banner-sin-stock');
    const skuEl = document.getElementById('sku-actual');
    const cantEl = document.getElementById('cantidad');

    if (variante && variante.sku) skuEl.textContent = variante.sku;
    else skuEl.textContent = skuBase;

    const totalProdStock = variantes.reduce((acc, v) => acc + parseInt(v.stock, 10), 0);

    if (colorSel && talleSel && variante && parseInt(variante.stock, 10) > 0) {
        inputId.value = variante.id;
        boton.disabled = false;
        banner.style.display = 'none';
        cantEl.max = variante.stock;
        if (parseInt(cantEl.value, 10) > parseInt(variante.stock, 10)) cantEl.value = variante.stock;
        aviso.innerHTML = parseInt(variante.stock, 10) <= 5
            ? '<div class="alert alert-warning" style="margin:0;">¡Últimas ' + variante.stock + ' unidades disponibles!</div>'
            : '';
    } else {
        inputId.value = '';
        boton.disabled = true;
        if ((colorSel && talleSel) || totalProdStock <= 0) {
            banner.style.display = 'block';
            aviso.innerHTML = '<div class="alert alert-error" style="margin:0;">Combinación sin stock: ' + (colorSel || '-') + ' / ' + (talleSel || '-') + '. Elegí otro talle o color.</div>';
        } else {
            banner.style.display = 'none';
            aviso.innerHTML = '';
        }
    }
}

document.querySelectorAll('#selector-color .color-dot').forEach(el => {
    el.addEventListener('click', () => { colorSel = el.dataset.color; actualizar(); });
});
document.querySelectorAll('#selector-talle .size-chip').forEach(el => {
    el.addEventListener('click', () => { talleSel = el.dataset.talle; actualizar(); });
});

function calcularEnvio() {
    const cp = document.getElementById('cp-sim').value.trim();
    const box = document.getElementById('envio-resultado');
    if (!cp) { box.innerHTML = '<span style="color:var(--danger);">Ingresá un código postal.</span>'; return; }
    fetch('<?= BASE_URL ?>/api/envio.php?cp=' + encodeURIComponent(cp))
        .then(r => r.json())
        .then(d => {
            if (!d.ok) {
                box.innerHTML = '<div class="alert alert-error" style="margin:0;padding:8px 12px;">' + d.error + '</div>';
            } else {
                const est = d.opciones.estandar;
                box.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;">'
                    + '<div><strong>' + est.nombre + ' a ' + d.zona.nombre + ' (CP ' + d.cp + ')</strong><br>'
                    + '<span style="color:var(--muted);font-size:.78rem;">Llega en ' + est.plazo + ' · Simulador de envíos</span></div>'
                    + '<strong style="font-size:.98rem;">$ ' + Number(est.costo).toLocaleString('es-AR') + '</strong></div>';
            }
        });
}

actualizar();
calcularEnvio();
</script>

<?php require __DIR__ . '/footer.php'; ?>
