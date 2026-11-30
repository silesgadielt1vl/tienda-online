<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/mailer.php';
require_role(['administrador']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['accion'] ?? '') === 'reintentar_todas') {
        $resultados = notificaciones_reintentar_pendientes(100);
        flash_set('success', 'Se reintentaron ' . count($resultados) . ' notificación(es).');
    } elseif (($_POST['accion'] ?? '') === 'reintentar_una') {
        notificacion_intentar_envio((int)$_POST['id']);
        flash_set('success', 'Reintento ejecutado.');
    }
    redirect('notificaciones.php');
}

$titulo = 'Cola de notificaciones';
$seccion_activa = 'notificaciones.php';
require __DIR__ . '/_layout_top.php';

$est = trim($_GET['estado'] ?? '');
$tipo = trim($_GET['tipo'] ?? '');
$q = trim($_GET['q'] ?? '');

$where = ['1=1'];
$params = [];
if ($est !== '') { $where[] = 'n.estado = ?'; $params[] = $est; }
if ($tipo !== '') { $where[] = 'n.tipo = ?'; $params[] = $tipo; }
if ($q !== '') {
    $where[] = '(n.para_email LIKE ? OR n.asunto LIKE ? OR p.numero LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}

$sql = "SELECT n.*, p.numero AS pedido_numero, r.numero AS reclamo_numero
        FROM notificaciones n
        LEFT JOIN pedidos p ON p.id = n.pedido_id
        LEFT JOIN reclamos r ON r.id = n.reclamo_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY n.id DESC LIMIT 120";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$notificaciones = $stmt->fetchAll();

$enviadosHoy = (int)db()->query("SELECT COUNT(*) FROM notificaciones WHERE estado='enviado' AND DATE(enviado_at) = CURDATE()")->fetchColumn();
$enCola = (int)db()->query("SELECT COUNT(*) FROM notificaciones WHERE estado='pendiente'")->fetchColumn();
$fallidos = (int)db()->query("SELECT COUNT(*) FROM notificaciones WHERE estado='fallido'")->fetchColumn();
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Sistema &rsaquo; Notificaciones</div>
        <h1 class="page-title">Cola de notificaciones por correo</h1>
    </div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="reintentar_todas">
        <button class="btn btn-primario" type="submit">&#8635; Reintentar fallidos</button>
    </form>
</div>

<div class="grid-kpi-3">
    <div class="kpi-card"><div class="kpi-label">Enviados hoy</div><div class="kpi-value"><?= $enviadosHoy ?></div></div>
    <div class="kpi-card"><div class="kpi-label">En cola</div><div class="kpi-value"><?= $enCola ?></div></div>
    <div class="kpi-card"><div class="kpi-label">Fallidos</div><div class="kpi-value" style="color:var(--danger);"><?= $fallidos ?></div></div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
    <select name="estado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Estado: todos</option>
        <option value="enviado" <?= $est === 'enviado' ? 'selected' : '' ?>>Enviado</option>
        <option value="pendiente" <?= $est === 'pendiente' ? 'selected' : '' ?>>En cola</option>
        <option value="fallido" <?= $est === 'fallido' ? 'selected' : '' ?>>Fallido</option>
    </select>
    <select name="tipo" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Tipo: todos</option>
        <option value="confirmacion" <?= $tipo === 'confirmacion' ? 'selected' : '' ?>>Confirmación de pedido</option>
        <option value="estado" <?= $tipo === 'estado' ? 'selected' : '' ?>>Cambio de estado</option>
        <option value="reclamo" <?= $tipo === 'reclamo' ? 'selected' : '' ?>>Reclamo</option>
        <option value="recuperacion" <?= $tipo === 'recuperacion' ? 'selected' : '' ?>>Recuperación</option>
    </select>
    <input type="text" name="q" class="form-control" placeholder="Buscar destinatario o referencia" value="<?= h($q) ?>" style="flex:1;min-width:220px;">
    <button type="submit" class="btn btn-secundario">Buscar</button>
</form>

<div class="table-wrap">
    <table class="tabla">
        <thead>
            <tr><th>Fecha</th><th>Asunto / Tipo</th><th>Destinatario</th><th>Referencia</th><th>Estado</th><th>Intentos</th><th style="text-align:right;">Acción</th></tr>
        </thead>
        <tbody>
        <?php foreach ($notificaciones as $n):
            $ref = $n['pedido_numero'] ? ('#' . $n['pedido_numero']) : ($n['reclamo_numero'] ? ('#' . $n['reclamo_numero']) : '—');
            $cls = $n['estado'] === 'enviado' ? 'pill-success' : ($n['estado'] === 'fallido' ? 'pill-danger' : 'pill-warning');
            $lbl = $n['estado'] === 'enviado' ? 'Enviado' : ($n['estado'] === 'fallido' ? 'Fallido' : 'En cola');
        ?>
            <tr>
                <td style="color:var(--muted);"><?= date('d/m H:i', strtotime($n['created_at'])) ?></td>
                <td>
                    <strong><?= h($n['asunto']) ?></strong>
                    <?php if (!empty($n['ultimo_error']) && $n['estado'] !== 'enviado'): ?>
                        <div style="font-size:.76rem;color:var(--danger);margin-top:2px;"><?= h($n['ultimo_error']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= h($n['para_email']) ?></td>
                <td><?= h($ref) ?></td>
                <td><span class="pill <?= $cls ?>"><?= $lbl ?></span></td>
                <td><?= (int)$n['intentos'] ?></td>
                <td style="text-align:right;white-space:nowrap;">
                    <button type="button" class="icon-btn" title="Ver contenido del correo" onclick="verMail(<?= $n['id'] ?>)"><?= ui_icon('eye') ?></button>
                    <?php if ($n['estado'] !== 'enviado'): ?>
                    <form method="post" style="display:inline;margin-left:4px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="reintentar_una">
                        <input type="hidden" name="id" value="<?= $n['id'] ?>">
                        <button type="submit" class="btn btn-outline-primary btn-sm">Reintentar</button>
                    </form>
                    <?php endif; ?>
                    <template id="mail-tpl-<?= $n['id'] ?>"><?= $n['cuerpo'] ?></template>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$notificaciones): ?>
            <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:26px;">Todavía no hay notificaciones generadas.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    El envío está desacoplado del pedido: si el servidor de correo local (XAMPP) no tiene SMTP configurado, el pedido no se pierde y el contenido completo queda visible acá.
</div>

<div class="modal-backdrop" id="modal-mail">
    <div class="modal-card" style="max-width:640px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h2 style="margin:0;font-size:1.15rem;">Vista previa del correo</h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-mail').classList.remove('open')">&times;</button>
        </div>
        <div id="mail-preview-body" style="border:1px solid var(--border);border-radius:10px;overflow:hidden;"></div>
    </div>
</div>

<script>
function verMail(id) {
    document.getElementById('mail-preview-body').innerHTML = document.getElementById('mail-tpl-' + id).innerHTML;
    document.getElementById('modal-mail').classList.add('open');
}
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
