<?php
require_once __DIR__ . '/../includes/reclamos.php';
require_once __DIR__ . '/../includes/configuracion.php';

$usuario = require_login();

// Listar pedidos propios ya pagados disponibles para reclamar
$pedStmt = db()->prepare(
    "SELECT id, numero, created_at, estado FROM pedidos
     WHERE usuario_id = ? AND (estado_pago = 'aprobado' OR estado IN ('pagado','preparado','entregado'))
     ORDER BY created_at DESC"
);
$pedStmt->execute([$usuario['id']]);
$pedidosPagados = $pedStmt->fetchAll();

$pedidoId = (int)($_GET['pedido_id'] ?? $_POST['pedido_id'] ?? ($pedidosPagados[0]['id'] ?? 0));
$pedido = $pedidoId ? pedido_obtener_por_id($pedidoId) : null;
if ($pedido && (int)$pedido['usuario_id'] !== (int)$usuario['id']) {
    http_response_code(403);
    die('No autorizado.');
}

$motivos = motivos_reclamo_listar(true);
$itemsPedido = $pedido ? pedido_obtener_items($pedidoId) : [];
$plazoResp = config_obtener('reclamos_plazo_respuesta', '48');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pedido) {
    csrf_check();
    $itemId = (int)($_POST['pedido_item_id'] ?? 0) ?: null;
    $motivoId = (int)($_POST['motivo_id'] ?? 0) ?: null;
    $descripcion = trim($_POST['descripcion'] ?? '');
    $solucion = trim($_POST['solucion_esperada'] ?? 'Cambio del producto');
    $adjunto = !empty($_FILES['foto']['tmp_name']) ? reclamo_subir_adjunto($_FILES['foto']) : null;

    $res = reclamo_crear((int)$usuario['id'], $pedidoId, $itemId, $motivoId, 'Otro', $descripcion, $solucion, $adjunto);
    if ($res['ok']) {
        flash_set('success', 'Reclamo #' . $res['reclamo']['numero'] . ' enviado. Podés seguir la conversación desde acá.');
        redirect(BASE_URL . '/cuenta/reclamos.php?id=' . $res['reclamo']['id']);
    }
    $error = $res['error'];
}

$titulo = 'Iniciar un reclamo';
$cuentaSeccion = 'reclamos';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <?php if (!$pedidosPagados): ?>
            <div class="card" style="text-align:center;padding:42px;">
                <h2>Sin pedidos elegibles para reclamo</h2>
                <p style="color:var(--muted);">Solo se pueden reclamar pedidos propios y ya pagados.</p>
                <a href="<?= BASE_URL ?>/cuenta/pedidos.php" class="btn btn-primario">Ver mis pedidos</a>
            </div>
        <?php else: ?>
        <div class="split-2col">
            <form method="post" enctype="multipart/form-data" class="card">
                <?= csrf_field() ?>
                <h1 style="margin:0 0 18px;font-size:1.5rem;font-weight:800;">Iniciar un reclamo</h1>

                <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Pedido</label>
                    <select name="pedido_id" class="form-control" onchange="location.href='reclamo.php?pedido_id=' + this.value">
                        <?php foreach ($pedidosPagados as $pp): ?>
                            <option value="<?= $pp['id'] ?>" <?= $pp['id'] == $pedidoId ? 'selected' : '' ?>>
                                #<?= h($pp['numero']) ?> &middot; <?= date('d/m/Y', strtotime($pp['created_at'])) ?> &middot; <?= h(estado_pedido_label($pp['estado'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($itemsPedido): ?>
                <div class="form-group">
                    <label class="form-label">Artículos afectados</label>
                    <?php foreach ($itemsPedido as $idx => $it): ?>
                    <label class="radio-card" style="padding:10px 14px;">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <input type="radio" name="pedido_item_id" value="<?= $it['id'] ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                            <img src="<?= BASE_URL ?>/uploads/productos/<?= h($it['imagen']) ?>" style="width:40px;height:40px;border-radius:6px;object-fit:cover;background:#F1F5F9;">
                            <div>
                                <div style="font-weight:700;font-size:.9rem;"><?= h($it['nombre_producto']) ?></div>
                                <div style="font-size:.78rem;color:var(--muted);">Talle <?= h($it['talle']) ?> &middot; <?= h($it['color']) ?> &middot; x<?= $it['cantidad'] ?></div>
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Motivo del reclamo</label>
                    <select name="motivo_id" class="form-control" required>
                        <?php foreach ($motivos as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= h($m['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Descripción</label>
                    <textarea name="descripcion" class="form-control" rows="4" maxlength="1000" required placeholder="Contanos qué pasó con el mayor detalle posible..."></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Foto (opcional)</label>
                    <input type="file" name="foto" accept="image/*" class="form-control">
                    <div style="font-size:.75rem;color:var(--muted);margin-top:4px;">JPG o PNG &middot; hasta 5 MB</div>
                </div>

                <div class="form-group">
                    <label class="form-label">¿Qué solución esperás?</label>
                    <div style="display:flex;gap:18px;flex-wrap:wrap;font-size:.9rem;">
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="solucion_esperada" value="Cambio del producto" checked> Cambio del producto</label>
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="solucion_esperada" value="Reintegro"> Reintegro</label>
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="solucion_esperada" value="Otra"> Otra</label>
                    </div>
                </div>

                <div style="display:flex;justify-content:space-between;margin-top:20px;">
                    <a href="<?= BASE_URL ?>/cuenta/reclamos.php" class="btn btn-secundario">Cancelar</a>
                    <button type="submit" class="btn btn-primario">Enviar reclamo</button>
                </div>
            </form>

            <div style="display:flex;flex-direction:column;gap:14px;">
                <div class="card">
                    <h3 class="card-title">¿Cómo funciona?</h3>
                    <ol style="padding-left:18px;margin:0;color:var(--text-secondary);line-height:1.8;">
                        <li>Enviás el reclamo desde un pedido tuyo.</li>
                        <li>Lo revisamos y te respondemos por acá y por correo.</li>
                        <li>Te informamos la resolución.</li>
                    </ol>
                </div>
                <div class="card">
                    <div style="font-size:.86rem;"><strong>Tiempo de respuesta estimado:</strong> hasta <?= h($plazoResp) ?> hs hábiles</div>
                </div>
                <div class="alert alert-warning" style="margin:0;font-size:.82rem;">
                    Solo se pueden reclamar pedidos propios y ya pagados (validado en el servidor).
                </div>
            </div>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
