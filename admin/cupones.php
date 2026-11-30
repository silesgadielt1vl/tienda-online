<?php
require_once __DIR__ . '/_init.php';
require_permiso('promociones.abm');

$tab = ($_GET['tab'] ?? 'cupones') === 'descuentos' ? 'descuentos' : 'cupones';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar_cupon') {
        $id = (int)($_POST['id'] ?? 0);
        $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
        $tipo = ($_POST['tipo'] ?? 'porcentaje') === 'monto' ? 'monto' : 'porcentaje';
        $valor = (float)($_POST['valor'] ?? 0);
        $tope = ($_POST['tope_descuento'] ?? '') !== '' ? max(0, (float)$_POST['tope_descuento']) : null;
        $desde = $_POST['fecha_inicio'] ?? date('Y-m-d');
        $hasta = $_POST['fecha_fin'] ?? date('Y-m-d', strtotime('+30 days'));
        $usosMax = max(1, (int)($_POST['usos_max'] ?? 1));
        $minimo = max(0, (float)($_POST['monto_minimo'] ?? 0));
        $unUso = isset($_POST['un_uso_por_usuario']) ? 1 : 0;

        if ($codigo === '' || $valor <= 0) {
            flash_set('error', 'Código y valor (> 0) son obligatorios.');
        } elseif ($tipo === 'porcentaje' && $valor > 100) {
            flash_set('error', 'Un cupón porcentual no puede superar el 100%.');
        } elseif ($desde > $hasta) {
            flash_set('error', 'La fecha "Vigente desde" no puede ser posterior a "Vigente hasta".');
        } else {
            try {
                if ($id > 0) {
                    db()->prepare(
                        'UPDATE cupones SET codigo=?, tipo=?, valor=?, tope_descuento=?, fecha_inicio=?, fecha_fin=?, usos_max=?, monto_minimo=?, un_uso_por_usuario=? WHERE id=?'
                    )->execute([$codigo, $tipo, $valor, $tope, $desde, $hasta, $usosMax, $minimo, $unUso, $id]);
                    flash_set('success', 'Cupón actualizado.');
                } else {
                    db()->prepare(
                        'INSERT INTO cupones (codigo, tipo, valor, tope_descuento, fecha_inicio, fecha_fin, usos_max, monto_minimo, un_uso_por_usuario, activo)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
                    )->execute([$codigo, $tipo, $valor, $tope, $desde, $hasta, $usosMax, $minimo, $unUso]);
                    flash_set('success', 'Cupón creado.');
                }
            } catch (\PDOException $e) {
                flash_set('error', 'Ya existe un cupón con el código "' . $codigo . '". Elegí otro.');
            }
        }
        redirect('cupones.php?tab=cupones');
    } elseif ($accion === 'toggle_cupon') {
        db()->prepare('UPDATE cupones SET activo = 1 - activo WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Estado del cupón actualizado.');
        redirect('cupones.php?tab=cupones');
    } elseif ($accion === 'guardar_descuento') {
        $nombre = trim($_POST['nombre'] ?? '');
        $tipo = ($_POST['tipo'] ?? 'porcentaje') === 'monto' ? 'monto' : 'porcentaje';
        $valor = (float)($_POST['valor'] ?? 0);
        $aplicaA = ($_POST['aplica_a'] ?? 'categoria') === 'producto' ? 'producto' : 'categoria';
        $tope = ($_POST['tope_descuento'] ?? '') !== '' ? max(0, (float)$_POST['tope_descuento']) : null;
        $desde = $_POST['fecha_inicio'] ?? date('Y-m-d');
        $hasta = $_POST['fecha_fin'] ?? date('Y-m-d', strtotime('+30 days'));
        if ($nombre === '' || $valor <= 0) {
            flash_set('error', 'Nombre y valor (> 0) son obligatorios.');
        } elseif ($tipo === 'porcentaje' && $valor > 100) {
            flash_set('error', 'Un descuento porcentual no puede superar el 100%.');
        } elseif ($desde > $hasta) {
            flash_set('error', 'La fecha "Desde" no puede ser posterior a "Hasta".');
        } else {
            db()->prepare(
                'INSERT INTO descuentos (nombre, tipo, valor, tope_descuento, aplica_a, producto_id, categoria_id, fecha_inicio, fecha_fin, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                $nombre,
                $tipo,
                $valor,
                $tope,
                $aplicaA,
                $aplicaA === 'producto' ? ((int)($_POST['producto_id'] ?? 0) ?: null) : null,
                $aplicaA === 'categoria' ? ((int)($_POST['categoria_id'] ?? 0) ?: null) : null,
                $desde,
                $hasta,
            ]);
            flash_set('success', 'Descuento automático creado.');
        }
        redirect('cupones.php?tab=descuentos');
    } elseif ($accion === 'toggle_descuento') {
        db()->prepare('UPDATE descuentos SET activo = 1 - activo WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Estado del descuento actualizado.');
        redirect('cupones.php?tab=descuentos');
    }
}

$titulo = 'Cupones y descuentos';
$seccion_activa = 'cupones.php';
require __DIR__ . '/_layout_top.php';

$cupones = db()->query('SELECT * FROM cupones ORDER BY id DESC')->fetchAll();
$descuentos = db()->query(
    'SELECT d.*, p.nombre AS producto_nombre, p.sku AS producto_sku, c.nombre AS categoria_nombre
     FROM descuentos d LEFT JOIN productos p ON p.id = d.producto_id LEFT JOIN categorias c ON c.id = d.categoria_id
     ORDER BY d.id DESC'
)->fetchAll();
$productos = db()->query('SELECT id, nombre, sku FROM productos WHERE estado = "activo" ORDER BY nombre')->fetchAll();
$categorias = db()->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();

$editCupon = null;
if (!empty($_GET['edit_cupon'])) {
    foreach ($cupones as $c) if ((int)$c['id'] === (int)$_GET['edit_cupon']) { $editCupon = $c; break; }
}
$hoy = date('Y-m-d');
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Comercial &rsaquo; Cupones y descuentos</div>
        <h1 class="page-title">Cupones y descuentos</h1>
    </div>
</div>

<div class="admin-tabs">
    <a href="?tab=cupones" class="admin-tab <?= $tab === 'cupones' ? 'active' : '' ?>">Cupones</a>
    <a href="?tab=descuentos" class="admin-tab <?= $tab === 'descuentos' ? 'active' : '' ?>">Descuentos automáticos</a>
</div>

<?php if ($tab === 'cupones'): ?>
<div class="split-2col">
    <div style="display:flex;flex-direction:column;gap:18px;">
        <div class="table-wrap">
            <table class="tabla">
                <thead>
                    <tr><th>Código</th><th>Tipo y valor</th><th>Compra mín.</th><th>Vence</th><th>Usos</th><th>Estado</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($cupones as $c):
                    if (!$c['activo']) { $estLbl = 'Inactivo'; $estCls = 'pill-neutral'; }
                    elseif ((int)$c['usos_actuales'] >= (int)$c['usos_max']) { $estLbl = 'Agotado'; $estCls = 'pill-warning'; }
                    elseif ($hoy > $c['fecha_fin']) { $estLbl = 'Vencido'; $estCls = 'pill-danger'; }
                    else { $estLbl = 'Vigente'; $estCls = 'pill-success'; }
                ?>
                    <tr>
                        <td><strong><?= h($c['codigo']) ?></strong></td>
                        <td><?= $c['tipo'] === 'porcentaje' ? ('% &middot; ' . (int)$c['valor'] . '%') : ('$ &middot; ' . money($c['valor'])) ?></td>
                        <td><?= (float)$c['monto_minimo'] > 0 ? money($c['monto_minimo']) : '—' ?></td>
                        <td style="color:var(--muted);"><?= date('d/m/Y', strtotime($c['fecha_fin'])) ?></td>
                        <td><?= (int)$c['usos_actuales'] ?>/<?= (int)$c['usos_max'] ?></td>
                        <td><span class="pill <?= $estCls ?>"><?= $estLbl ?></span></td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="?tab=cupones&edit_cupon=<?= $c['id'] ?>" class="icon-btn" title="Editar"><?= ui_icon('edit') ?></a>
                            <form method="post" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="toggle_cupon">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <button type="submit" class="icon-btn" title="<?= $c['activo'] ? 'Desactivar' : 'Activar' ?>"><?= ui_icon('power') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <h3 class="card-title" style="margin:0;">Descuentos automáticos (vista previa)</h3>
                <a href="?tab=descuentos" style="font-size:.82rem;font-weight:600;">Ir a pestaña &rarr;</a>
            </div>
            <table class="tabla">
                <thead><tr><th>Nombre</th><th>Alcance</th><th>Tipo y valor</th><th>Período</th><th>Estado</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($descuentos, 0, 4) as $d):
                    if (!$d['activo']) { $dEst = 'Inactivo'; $dCls = 'pill-neutral'; }
                    elseif ($hoy > $d['fecha_fin']) { $dEst = 'Vencido'; $dCls = 'pill-danger'; }
                    elseif ($hoy < $d['fecha_inicio']) { $dEst = 'Programado'; $dCls = 'pill-info'; }
                    else { $dEst = 'Vigente'; $dCls = 'pill-success'; }
                ?>
                    <tr>
                        <td><strong><?= h($d['nombre']) ?></strong></td>
                        <td><?= $d['aplica_a'] === 'producto' ? ('Artículo: ' . h($d['producto_sku'] ?: $d['producto_nombre'])) : ('Categoría: ' . h($d['categoria_nombre'])) ?></td>
                        <td><?= $d['tipo'] === 'porcentaje' ? ('% &middot; ' . (int)$d['valor'] . '%') : ('$ &middot; ' . money($d['valor'])) ?></td>
                        <td style="color:var(--muted);"><?= date('d/m', strtotime($d['fecha_inicio'])) ?>–<?= date('d/m', strtotime($d['fecha_fin'])) ?></td>
                        <td><span class="pill <?= $dCls ?>"><?= $dEst ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="guardar_cupon">
        <input type="hidden" name="id" value="<?= $editCupon ? (int)$editCupon['id'] : 0 ?>">
        <h3 class="card-title"><?= $editCupon ? ('Editar cupón ' . h($editCupon['codigo'])) : 'Nuevo cupón' ?></h3>

        <div class="form-group">
            <label class="form-label">Código</label>
            <input type="text" name="codigo" class="form-control" required placeholder="EJ: VERANO10" value="<?= h($editCupon['codigo'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label class="form-label">Tipo de descuento</label>
            <div class="form-row">
                <label class="radio-card" style="margin:0;padding:10px;">
                    <span><input type="radio" name="tipo" value="porcentaje" <?= (!$editCupon || $editCupon['tipo'] === 'porcentaje') ? 'checked' : '' ?>> Porcentaje (%)</span>
                </label>
                <label class="radio-card" style="margin:0;padding:10px;">
                    <span><input type="radio" name="tipo" value="monto" <?= ($editCupon && $editCupon['tipo'] === 'monto') ? 'checked' : '' ?>> Monto fijo ($)</span>
                </label>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Valor</label>
                <input type="number" step="0.01" name="valor" class="form-control" required value="<?= h($editCupon['valor'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Tope descuento ($)</label>
                <input type="number" step="0.01" name="tope_descuento" class="form-control" placeholder="Opcional" value="<?= h($editCupon['tope_descuento'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Vigente desde</label>
                <input type="date" name="fecha_inicio" class="form-control" required value="<?= h($editCupon['fecha_inicio'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Vigente hasta</label>
                <input type="date" name="fecha_fin" class="form-control" required value="<?= h($editCupon['fecha_fin'] ?? date('Y-m-d', strtotime('+30 days'))) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Tope de usos</label>
                <input type="number" name="usos_max" class="form-control" min="1" required value="<?= h($editCupon['usos_max'] ?? 100) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Compra mínima ($)</label>
                <input type="number" step="0.01" name="monto_minimo" class="form-control" value="<?= h($editCupon['monto_minimo'] ?? 0) ?>">
            </div>
        </div>

        <label style="display:flex;align-items:center;gap:10px;margin:8px 0 14px;cursor:pointer;">
            <span class="toggle-sw">
                <input type="checkbox" name="un_uso_por_usuario" value="1" <?= (!$editCupon || !empty($editCupon['un_uso_por_usuario'])) ? 'checked' : '' ?>>
                <span class="toggle-sl"></span>
            </span>
            <span style="font-size:.86rem;font-weight:600;">Un solo uso por cliente</span>
        </label>

        <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:12px;font-size:.78rem;color:var(--muted);margin-bottom:14px;">
            <strong>Regla de combinación:</strong> un cupón por pedido, aplicado sobre el subtotal ya descontado por promociones automáticas.
        </div>

        <div style="display:flex;gap:10px;">
            <?php if ($editCupon): ?>
                <a href="cupones.php" class="btn btn-secundario" style="flex:1;">Cancelar</a>
            <?php endif; ?>
            <button type="submit" class="btn btn-primario" style="flex:1;">Guardar cupón</button>
        </div>
    </form>
</div>

<?php else: ?>
<div class="split-2col">
    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr><th>Nombre</th><th>Alcance</th><th>Tipo y valor</th><th>Vigencia</th><th>Estado</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($descuentos as $d):
                if (!$d['activo']) { $dEst = 'Inactivo'; $dCls = 'pill-neutral'; }
                elseif ($hoy > $d['fecha_fin']) { $dEst = 'Vencido'; $dCls = 'pill-danger'; }
                elseif ($hoy < $d['fecha_inicio']) { $dEst = 'Programado'; $dCls = 'pill-info'; }
                else { $dEst = 'Vigente'; $dCls = 'pill-success'; }
            ?>
                <tr>
                    <td><strong><?= h($d['nombre']) ?></strong></td>
                    <td><?= $d['aplica_a'] === 'producto' ? ('Artículo: ' . h($d['producto_nombre'])) : ('Categoría: ' . h($d['categoria_nombre'])) ?></td>
                    <td><?= $d['tipo'] === 'porcentaje' ? ((int)$d['valor'] . '%') : money($d['valor']) ?><?= !empty($d['tope_descuento']) ? (' <span style="color:var(--muted);font-size:.78rem;">(tope ' . money($d['tope_descuento']) . ')</span>') : '' ?></td>
                    <td style="color:var(--muted);"><?= date('d/m/Y', strtotime($d['fecha_inicio'])) ?> a <?= date('d/m/Y', strtotime($d['fecha_fin'])) ?></td>
                    <td><span class="pill <?= $dCls ?>"><?= $dEst ?></span></td>
                    <td style="text-align:right;">
                        <form method="post" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="toggle_descuento">
                            <input type="hidden" name="id" value="<?= $d['id'] ?>">
                            <button type="submit" class="btn btn-secundario btn-sm"><?= $d['activo'] ? 'Desactivar' : 'Activar' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="guardar_descuento">
        <h3 class="card-title">Nuevo descuento automático</h3>
        <div class="form-group">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control" required placeholder="Ej. Liquidación buzos">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Tipo</label>
                <select name="tipo" class="form-control">
                    <option value="porcentaje">Porcentaje (%)</option>
                    <option value="monto">Monto fijo ($)</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Valor</label>
                <input type="number" step="0.01" name="valor" class="form-control" required>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Tope de descuento ($) <span style="font-weight:400;color:var(--muted);">(opcional, para %)</span></label>
            <input type="number" step="0.01" min="0" name="tope_descuento" class="form-control" placeholder="Opcional">
        </div>
        <div class="form-group">
            <label class="form-label">Aplica a</label>
            <select name="aplica_a" class="form-control" onchange="document.getElementById('d-prod').style.display=this.value==='producto'?'block':'none';document.getElementById('d-cat').style.display=this.value==='categoria'?'block':'none';">
                <option value="categoria">Categoría</option>
                <option value="producto">Artículo específico</option>
            </select>
        </div>
        <div class="form-group" id="d-cat">
            <label class="form-label">Categoría</label>
            <select name="categoria_id" class="form-control">
                <?php foreach ($categorias as $c): ?><option value="<?= $c['id'] ?>"><?= h($c['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" id="d-prod" style="display:none;">
            <label class="form-label">Artículo</label>
            <select name="producto_id" class="form-control">
                <?php foreach ($productos as $p): ?><option value="<?= $p['id'] ?>"><?= h($p['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Desde</label>
                <input type="date" name="fecha_inicio" class="form-control" required value="<?= date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Hasta</label>
                <input type="date" name="fecha_fin" class="form-control" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primario btn-block">Guardar descuento</button>
    </form>
</div>
<?php endif; ?>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    Cada cupón o descuento define si rebaja por % (porcentaje) o $ (monto fijo). Si coinciden dos descuentos automáticos, gana el de mayor rebaja; el cupón se aplica después.
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
