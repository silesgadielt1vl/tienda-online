<?php
require_once __DIR__ . '/_init.php';
require_permiso('catalogo.abm');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'guardar') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $padreId = ($_POST['padre_id'] ?? '') !== '' ? (int)$_POST['padre_id'] : null;
        $activo = isset($_POST['activo']) ? 1 : 0;
        if ($nombre !== '') {
            $slug = slugify($nombre);
            if ($id > 0) {
                if ($padreId === $id) $padreId = null;
                db()->prepare('UPDATE categorias SET nombre = ?, padre_id = ?, activo = ? WHERE id = ?')
                    ->execute([$nombre, $padreId, $activo, $id]);
                flash_set('success', 'Categoría actualizada.');
            } else {
                db()->prepare('INSERT INTO categorias (padre_id, nombre, slug, activo) VALUES (?, ?, ?, ?)')
                    ->execute([$padreId, $nombre, $slug . '-' . substr(md5($nombre . microtime()), 0, 4), $activo]);
                flash_set('success', 'Categoría creada.');
            }
        }
    } elseif ($accion === 'toggle') {
        db()->prepare('UPDATE categorias SET activo = 1 - activo WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Estado de categoría actualizado.');
    }
    redirect('categorias.php');
}

$titulo = 'Categorías';
$seccion_activa = 'categorias.php';
require __DIR__ . '/_layout_top.php';

$categorias = db()->query(
    'SELECT c.*, cp.nombre AS padre_nombre,
            (SELECT COUNT(*) FROM productos p WHERE p.categoria_id = c.id) AS articulos_count
     FROM categorias c
     LEFT JOIN categorias cp ON cp.id = c.padre_id
     ORDER BY COALESCE(cp.nombre, c.nombre), c.padre_id IS NOT NULL, c.nombre'
)->fetchAll();

$editCat = null;
if (!empty($_GET['edit'])) {
    foreach ($categorias as $c) {
        if ((int)$c['id'] === (int)$_GET['edit']) { $editCat = $c; break; }
    }
}
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Catálogo &rsaquo; Categorías</div>
        <h1 class="page-title">Categorías</h1>
    </div>
</div>

<div class="split-2col">
    <div class="table-wrap">
        <table class="tabla">
            <thead>
                <tr><th>Categoría</th><th>Depende de</th><th>Artículos</th><th>Estado</th><th style="text-align:right;">Acciones</th></tr>
            </thead>
            <tbody>
            <?php foreach ($categorias as $c): ?>
                <tr>
                    <td>
                        <?php if ($c['padre_id']): ?>
                            <span style="color:var(--muted);margin-left:10px;">&#8627;</span> <?= h($c['nombre']) ?>
                        <?php else: ?>
                            <strong><?= h($c['nombre']) ?></strong>
                        <?php endif; ?>
                    </td>
                    <td style="color:var(--muted);"><?= h($c['padre_nombre'] ?? '—') ?></td>
                    <td><?= (int)$c['articulos_count'] ?></td>
                    <td><span class="pill <?= $c['activo'] ? 'pill-success' : 'pill-neutral' ?>"><?= $c['activo'] ? 'Activa' : 'Inactiva' ?></span></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <a href="?edit=<?= $c['id'] ?>" class="icon-btn" title="Editar"><?= ui_icon('edit') ?></a>
                        <form method="post" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="toggle">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <button type="submit" class="icon-btn" title="<?= $c['activo'] ? 'Inactivar' : 'Activar' ?>"><?= ui_icon('power') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= $editCat ? (int)$editCat['id'] : 0 ?>">
        <h3 class="card-title"><?= $editCat ? 'Editar categoría' : 'Nueva categoría' ?></h3>
        <div class="form-group">
            <label class="form-label">Nombre</label>
            <input type="text" name="nombre" class="form-control" required placeholder="Ej. Camperas" value="<?= h($editCat['nombre'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Categoría padre</label>
            <select name="padre_id" class="form-control">
                <option value="">— Ninguna —</option>
                <?php foreach ($categorias as $c): if ($c['padre_id'] || ($editCat && $c['id'] == $editCat['id'])) continue; ?>
                    <option value="<?= $c['id'] ?>" <?= ($editCat && $editCat['padre_id'] == $c['id']) ? 'selected' : '' ?>><?= h($c['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label style="display:flex;align-items:center;gap:10px;margin:12px 0 16px;cursor:pointer;">
            <span class="toggle-sw">
                <input type="checkbox" name="activo" value="1" <?= (!$editCat || $editCat['activo']) ? 'checked' : '' ?>>
                <span class="toggle-sl"></span>
            </span>
            <strong>Activa</strong>
        </label>
        <button type="submit" class="btn btn-primario btn-block">Guardar</button>
        <?php if ($editCat): ?>
            <a href="categorias.php" class="btn btn-secundario btn-block" style="margin-top:8px;">Cancelar edición</a>
        <?php endif; ?>
        <p style="font-size:.78rem;color:var(--muted);margin:12px 0 0;">Una categoría con artículos solo puede inactivarse, no eliminarse.</p>
    </form>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
