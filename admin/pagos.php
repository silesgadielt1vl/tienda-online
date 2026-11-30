<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/pagos.php';
require_permiso('pedidos.ver');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'conciliar_todos') {
        $res = pago_reconciliar_pendientes(50);
        flash_set('info', 'Conciliación ejecutada sobre ' . count($res) . ' pedido(s) pendiente(s).');
    } elseif ($accion === 'conciliar_uno') {
        $num = trim($_POST['pedido_numero'] ?? '');
        $res = pago_reconciliar_pendientes(1, $num);
        $msg = $res[$num] ?? 'Sin respuesta.';
        flash_set('info', '#' . $num . ': ' . (is_array($msg) ? $msg['mensaje'] : $msg));
    } elseif ($accion === 'pago_manual') {
        require_permiso('pagos.manual');
        $res = pago_marcar_manual((int)$_POST['pedido_id'], (int)$usuarioAdmin['id']);
        flash_set($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Pago marcado manualmente.' : $res['error']);
    }
    redirect('pagos.php');
}

$titulo = 'Pagos y conciliación';
$seccion_activa = 'pagos.php';
require __DIR__ . '/_layout_top.php';

$colgados = db()->query(
    "SELECT * FROM pedidos WHERE estado = 'pendiente_pago' AND estado_pago IN ('pendiente','rechazado') ORDER BY created_at ASC"
)->fetchAll();

$q = trim($_GET['q'] ?? '');
$resF = trim($_GET['resultado'] ?? '');
$firmaF = trim($_GET['firma'] ?? '');

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(pe.evento_externo_id LIKE ? OR p.numero LIKE ?)';
    $like = '%' . ltrim($q, '#') . '%';
    $params[] = $like; $params[] = $like;
}
if ($resF !== '') { $where[] = 'pe.tipo = ?'; $params[] = $resF; }
if ($firmaF !== '') { $where[] = 'pe.firma_valida = ?'; $params[] = (int)$firmaF; }

$evStmt = db()->prepare(
    "SELECT pe.*, p.numero AS pedido_numero, p.total AS pedido_total, p.estado AS pedido_estado
     FROM pago_eventos pe JOIN pedidos p ON p.id = pe.pedido_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY pe.id DESC LIMIT 100"
);
$evStmt->execute($params);
$eventos = $evStmt->fetchAll();
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Pagos</div>
        <h1 class="page-title">Pagos y eventos del simulador</h1>
    </div>
</div>

<div class="card" style="margin-bottom:20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:10px;">
        <div>
            <h3 class="card-title" style="margin:0;">Conciliación de pagos colgados</h3>
            <div style="font-size:.82rem;color:var(--muted);">Pedidos pendientes sin confirmación webhook</div>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="conciliar_todos">
            <button type="submit" class="btn btn-primario">&#8635; Conciliar todos</button>
        </form>
    </div>

    <div class="table-wrap" style="border:none;">
        <table class="tabla">
            <thead><tr><th>Pedido</th><th>Creado</th><th>Estado pago</th><th style="text-align:right;">Acción</th></tr></thead>
            <tbody>
            <?php if (!$colgados): ?>
                <tr><td colspan="4" style="color:var(--muted);text-align:center;">No hay pagos colgados para conciliar.</td></tr>
            <?php else: foreach ($colgados as $c): ?>
                <tr>
                    <td><a href="pedido_detalle.php?id=<?= $c['id'] ?>" style="font-weight:700;">#<?= h($c['numero']) ?></a></td>
                    <td style="color:var(--muted);"><?= date('d/m H:i', strtotime($c['created_at'])) ?></td>
                    <td><span class="pill pill-warning"><?= h(estado_pago_label($c['estado_pago'])) ?> (sin webhook)</span></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <form method="post" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="conciliar_uno">
                            <input type="hidden" name="pedido_numero" value="<?= h($c['numero']) ?>">
                            <button type="submit" class="btn btn-outline-primary btn-sm">Consultar estado al simulador</button>
                        </form>
                        <?php if (tiene_permiso('pagos.manual')): ?>
                        <form method="post" style="display:inline;margin-left:6px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="pago_manual">
                            <input type="hidden" name="pedido_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-secundario btn-sm">Marcar pago manual</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<form method="get" style="display:flex;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
    <input type="text" name="q" class="form-control" placeholder="Buscar por referencia o pedido" value="<?= h($q) ?>" style="flex:1;min-width:220px;">
    <select name="resultado" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Resultado: todos</option>
        <option value="aprobado" <?= $resF === 'aprobado' ? 'selected' : '' ?>>Aprobado</option>
        <option value="rechazado" <?= $resF === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
        <option value="pendiente" <?= $resF === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
    </select>
    <select name="firma" class="form-control" style="width:auto;" onchange="this.form.submit()">
        <option value="">Firma: todas</option>
        <option value="1" <?= $firmaF === '1' ? 'selected' : '' ?>>Válida</option>
        <option value="0" <?= $firmaF === '0' ? 'selected' : '' ?>>Inválida</option>
    </select>
    <button type="submit" class="btn btn-secundario">Filtrar</button>
</form>

<div class="table-wrap">
    <table class="tabla">
        <thead>
            <tr><th>Ref. evento</th><th>Pedido</th><th>Monto</th><th>Resultado</th><th>Firma HMAC</th><th>Hora</th><th>Situación</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($eventos as $ev): ?>
            <tr>
                <td style="font-family:ui-monospace,monospace;font-size:.8rem;"><?= h($ev['evento_externo_id']) ?></td>
                <td><a href="pedido_detalle.php?id=<?= $ev['pedido_id'] ?>" style="font-weight:700;">#<?= h($ev['pedido_numero']) ?></a></td>
                <td><strong><?= money($ev['pedido_total']) ?></strong></td>
                <td><?= h($ev['tipo']) ?></td>
                <td><span class="pill <?= $ev['firma_valida'] ? 'pill-success' : 'pill-danger' ?>"><?= $ev['firma_valida'] ? 'Válida' : 'Inválida' ?></span></td>
                <td style="color:var(--muted);"><?= date('d/m H:i:s', strtotime($ev['created_at'])) ?></td>
                <td><span class="badge-estado estado-<?= h($ev['pedido_estado']) ?>"><?= $ev['firma_valida'] ? h(estado_pedido_label($ev['pedido_estado'])) : 'Firma rechazada' ?></span></td>
                <td style="text-align:right;">
                    <a href="pedido_detalle.php?id=<?= $ev['pedido_id'] ?>" class="btn btn-secundario btn-sm">Consultar</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$eventos): ?>
            <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:26px;">Todavía no hay eventos de pago registrados.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="alert alert-warning" style="margin-top:16px;font-size:.82rem;">
    Si un pago se marca manualmente y luego llega la notificación, se registra como duplicada y no se procesa dos veces (caso borde 7).
</div>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
