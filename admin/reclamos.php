<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/reclamos.php';
require_permiso('reclamos.gestionar');

$titulo = 'Gestión de reclamos';
$seccion_activa = 'reclamos.php';
require __DIR__ . '/_layout_top.php';

$q = trim($_GET['q'] ?? '');
$est = trim($_GET['estado'] ?? '');
$mot = trim($_GET['motivo'] ?? '');
$asig = trim($_GET['asignado'] ?? '');

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(r.numero LIKE ? OR p.numero LIKE ? OR u.nombre LIKE ?)';
    $like = '%' . ltrim($q, '#') . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($est !== '') { $where[] = 'r.estado = ?'; $params[] = $est; }
if ($mot !== '') { $where[] = 'r.motivo = ?'; $params[] = $mot; }
if ($asig === 'sin') { $where[] = 'r.asignado_a IS NULL'; }
elseif ((int)$asig > 0) { $where[] = 'r.asignado_a = ?'; $params[] = (int)$asig; }

$sql = 'SELECT r.*, p.numero AS pedido_numero, u.nombre AS cliente_nombre, ua.nombre AS asignado_nombre
        FROM reclamos r
        JOIN pedidos p ON p.id = r.pedido_id
        JOIN usuarios u ON u.id = r.usuario_id
        LEFT JOIN usuarios ua ON ua.id = r.asignado_a
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY FIELD(r.estado,"abierto","en_proceso","resuelto","rechazado"), r.created_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$reclamos = $stmt->fetchAll();

$abiertosCnt = (int)db()->query("SELECT COUNT(*) FROM reclamos WHERE estado='abierto'")->fetchColumn();
$enAnalisisCnt = (int)db()->query("SELECT COUNT(*) FROM reclamos WHERE estado='en_proceso'")->fetchColumn();
$resueltosMesCnt = (int)db()->query("SELECT COUNT(*) FROM reclamos WHERE estado='resuelto' AND updated_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")->fetchColumn();

$staff = db()->query("SELECT u.id, u.nombre FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE r.nombre IN ('administrador','operador') AND u.activo = 1 ORDER BY u.nombre")->fetchAll();
$motivosUnicos = db()->query("SELECT DISTINCT motivo FROM reclamos ORDER BY motivo")->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Reclamos</div>
        <h1 class="page-title">Gestión de reclamos</h1>
    </div>
</div>

<div class="grid-kpi-4">
    <div class="kpi-card"><div class="kpi-label">Abiertos</div><div class="kpi-value"><?= $abiertosCnt ?></div></div>
    <div class="kpi-card"><div class="kpi-label">En análisis</div><div class="kpi-value"><?= $enAnalisisCnt ?></div></div>
    <div class="kpi-card"><div class="kpi-label">Resueltos (mes)</div><div class="kpi-value"><?= $resueltosMesCnt ?></div></div>
    <div class="kpi-card"><div class="kpi-label">Plazo objetivo</div><div class="kpi-value"><?= h(config_obtener('reclamos_plazo_respuesta', '48')) ?> h</div></div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Buscar reclamo, pedido o cliente" value="<?= h($q) ?>" style="flex:1;min-width:220px;">
    <select name="estado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Estado: todos</option>
        <option value="abierto" <?= $est === 'abierto' ? 'selected' : '' ?>>Abierto</option>
        <option value="en_proceso" <?= $est === 'en_proceso' ? 'selected' : '' ?>>En análisis</option>
        <option value="resuelto" <?= $est === 'resuelto' ? 'selected' : '' ?>>Resuelto</option>
        <option value="rechazado" <?= $est === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
    </select>
    <select name="motivo" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Motivo: todos</option>
        <?php foreach ($motivosUnicos as $m): ?>
            <option value="<?= h($m) ?>" <?= $mot === $m ? 'selected' : '' ?>><?= h($m) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="asignado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Asignado: todos</option>
        <option value="sin" <?= $asig === 'sin' ? 'selected' : '' ?>>Sin asignar</option>
        <?php foreach ($staff as $s): ?>
            <option value="<?= $s['id'] ?>" <?= $asig == $s['id'] ? 'selected' : '' ?>><?= h($s['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secundario">Filtrar</button>
</form>

<div class="table-wrap">
    <table class="tabla">
        <thead>
            <tr><th>Reclamo</th><th>Fecha</th><th>Motivo</th><th>Pedido</th><th>Cliente</th><th>Estado</th><th>Asignado a</th><th>Antigüedad</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($reclamos as $r):
            $num = $r['numero'] ?: generar_numero_reclamo((int)$r['id']);
            $dias = (int)floor((time() - strtotime($r['created_at'])) / 86400);
        ?>
            <tr>
                <td><strong>#<?= h($num) ?></strong></td>
                <td style="color:var(--muted);"><?= date('d/m', strtotime($r['created_at'])) ?></td>
                <td><?= h($r['motivo']) ?></td>
                <td><a href="pedido_detalle.php?id=<?= $r['pedido_id'] ?>">#<?= h($r['pedido_numero']) ?></a></td>
                <td><?= h($r['cliente_nombre']) ?></td>
                <td><span class="badge-estado estado-<?= h($r['estado']) ?>"><?= h(estado_reclamo_label($r['estado'])) ?></span></td>
                <td style="color:var(--muted);"><?= h($r['asignado_nombre'] ?? 'Sin asignar') ?></td>
                <td style="color:var(--muted);"><?= in_array($r['estado'], ['resuelto','rechazado'], true) ? '—' : ($dias . ' d') ?></td>
                <td style="text-align:right;"><a href="reclamo_detalle.php?id=<?= $r['id'] ?>" class="icon-btn" title="Gestionar reclamo"><?= ui_icon('eye') ?></a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$reclamos): ?>
            <tr><td colspan="9" style="text-align:center;color:var(--muted);padding:26px;">No hay reclamos registrados.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
