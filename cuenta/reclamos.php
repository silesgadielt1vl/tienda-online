<?php
require_once __DIR__ . '/../includes/reclamos.php';

$usuario = require_login();

$stmt = db()->prepare(
    'SELECT r.*, p.numero AS pedido_numero, pi.nombre_producto AS item_nombre, pi.talle AS item_talle, pi.color AS item_color
     FROM reclamos r
     JOIN pedidos p ON p.id = r.pedido_id
     LEFT JOIN pedido_items pi ON pi.id = r.pedido_item_id
     WHERE r.usuario_id = ?
     ORDER BY r.created_at DESC'
);
$stmt->execute([$usuario['id']]);
$reclamos = $stmt->fetchAll();

$selId = (int)($_GET['id'] ?? ($reclamos[0]['id'] ?? 0));
$reclamoActivo = $selId ? reclamo_obtener($selId) : null;
if ($reclamoActivo && (int)$reclamoActivo['usuario_id'] !== (int)$usuario['id']) {
    $reclamoActivo = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reclamoActivo) {
    csrf_check();
    $texto = trim($_POST['mensaje'] ?? '');
    $adjunto = !empty($_FILES['adjunto']['tmp_name']) ? reclamo_subir_adjunto($_FILES['adjunto']) : null;
    $res = reclamo_agregar_mensaje((int)$reclamoActivo['id'], (int)$usuario['id'], $texto, false, $adjunto);
    if (!$res['ok']) {
        flash_set('error', $res['error']);
    }
    redirect(BASE_URL . '/cuenta/reclamos.php?id=' . $reclamoActivo['id']);
}

$mensajes = $reclamoActivo ? reclamo_mensajes((int)$reclamoActivo['id'], false) : [];

$titulo = 'Mis reclamos';
$cuentaSeccion = 'reclamos';
require __DIR__ . '/../header.php';
?>

<div class="account-layout">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <section>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;flex-wrap:wrap;gap:12px;">
            <h1 style="margin:0;font-size:1.65rem;font-weight:800;">Mis reclamos</h1>
            <a href="<?= BASE_URL ?>/cuenta/reclamo.php" class="btn btn-primario btn-sm">+ Nuevo reclamo</a>
        </div>

        <?php if (!$reclamos): ?>
            <div class="card" style="text-align:center;padding:42px;">
                <p style="font-weight:700;margin:0 0 6px;">No tenés reclamos abiertos</p>
                <p style="color:var(--muted);margin:0 0 18px;">Si tuviste algún inconveniente con un pedido pagado, podés iniciar un reclamo.</p>
                <a href="<?= BASE_URL ?>/cuenta/reclamo.php" class="btn btn-outline-primary">Iniciar un reclamo</a>
            </div>
        <?php else: ?>
        <div class="reclamos-split">
            <div style="display:flex;flex-direction:column;gap:10px;">
                <?php foreach ($reclamos as $r):
                    $num = $r['numero'] ?: generar_numero_reclamo((int)$r['id']);
                    $active = $reclamoActivo && (int)$reclamoActivo['id'] === (int)$r['id'];
                ?>
                <a href="?id=<?= $r['id'] ?>" class="card" style="padding:14px 16px;text-decoration:none;border-color:<?= $active ? 'var(--primary)' : 'var(--border)' ?>;background:<?= $active ? 'var(--primary-light)' : 'var(--surface)' ?>;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                        <strong style="color:var(--text);">#<?= h($num) ?></strong>
                        <span class="badge-estado estado-<?= h($r['estado']) ?>"><?= h(estado_reclamo_label($r['estado'])) ?></span>
                    </div>
                    <div style="font-size:.86rem;color:var(--text);font-weight:600;"><?= h($r['motivo']) ?></div>
                    <div style="font-size:.76rem;color:var(--muted);margin-top:3px;">
                        Pedido #<?= h($r['pedido_numero']) ?> &middot; <?= date('d/m/Y', strtotime($r['created_at'])) ?>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>

            <?php if ($reclamoActivo):
                $numAct = $reclamoActivo['numero'] ?: generar_numero_reclamo((int)$reclamoActivo['id']);
                $pasoRec = match ($reclamoActivo['estado']) {
                    'abierto' => 1, 'en_proceso' => 2, default => 3,
                };
            ?>
            <div class="card">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;">
                    <div>
                        <h2 style="margin:0;font-size:1.25rem;font-weight:800;">Reclamo #<?= h($numAct) ?></h2>
                        <div style="font-size:.82rem;color:var(--muted);margin-top:2px;">
                            Pedido #<?= h($reclamoActivo['pedido_numero']) ?>
                            <?= $reclamoActivo['item_nombre'] ? ' · ' . h($reclamoActivo['item_nombre']) . ' (' . h($reclamoActivo['item_talle']) . ' ' . h($reclamoActivo['item_color']) . ')' : '' ?>
                            &middot; <?= h($reclamoActivo['motivo']) ?>
                        </div>
                    </div>
                    <span class="badge-estado estado-<?= h($reclamoActivo['estado']) ?>"><?= h(estado_reclamo_label($reclamoActivo['estado'])) ?></span>
                </div>

                <div class="stepper" style="margin:12px auto 20px;">
                    <div class="step-item <?= $pasoRec > 1 ? 'done' : 'active' ?>"><div class="step-circle"><?= $pasoRec > 1 ? '&#10003;' : '1' ?></div><div class="step-label">Abierto</div></div>
                    <div class="step-line <?= $pasoRec > 1 ? 'done' : '' ?>"></div>
                    <div class="step-item <?= $pasoRec > 2 ? 'done' : ($pasoRec === 2 ? 'active' : '') ?>"><div class="step-circle"><?= $pasoRec > 2 ? '&#10003;' : '2' ?></div><div class="step-label">En análisis</div></div>
                    <div class="step-line <?= $pasoRec > 2 ? 'done' : '' ?>"></div>
                    <div class="step-item <?= $pasoRec === 3 ? 'active' : '' ?>"><div class="step-circle">3</div><div class="step-label"><?= $reclamoActivo['estado'] === 'rechazado' ? 'Rechazado' : 'Resuelto' ?></div></div>
                </div>

                <div class="chat-thread">
                    <?php foreach ($mensajes as $m): $esMio = ((int)$m['autor_id'] === (int)$usuario['id']); ?>
                    <div class="chat-bubble <?= $esMio ? 'mine' : 'theirs' ?>">
                        <div><?= nl2br(h($m['texto'])) ?></div>
                        <?php if ($m['adjunto']): ?>
                            <div style="margin-top:8px;">
                                <a href="<?= BASE_URL ?>/uploads/reclamos/<?= h($m['adjunto']) ?>" target="_blank">
                                    <img src="<?= BASE_URL ?>/uploads/reclamos/<?= h($m['adjunto']) ?>" style="max-width:140px;border-radius:8px;border:1px solid rgba(255,255,255,.3);">
                                </a>
                            </div>
                        <?php endif; ?>
                        <div class="chat-meta"><?= $esMio ? 'Vos' : 'Atención al cliente' ?> &middot; <?= date('d/m H:i', strtotime($m['created_at'])) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if (in_array($reclamoActivo['estado'], ['abierto', 'en_proceso'], true)): ?>
                <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;margin-top:16px;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="text" name="mensaje" class="form-control" placeholder="Escribí tu mensaje..." style="flex:1;">
                    <label class="btn btn-secundario btn-sm" title="Adjuntar foto" style="margin:0;">
                        <?= ui_icon('upload') ?><input type="file" name="adjunto" accept="image/*" style="display:none;">
                    </label>
                    <button type="submit" class="btn btn-primario">Enviar</button>
                </form>
                <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:10px 14px;font-size:.82rem;color:var(--muted);margin-top:12px;">
                    <strong>Resolución:</strong> se informará acá y por correo cuando el reclamo se cierre.
                </div>
                <?php else: ?>
                <div class="alert <?= $reclamoActivo['estado'] === 'resuelto' ? 'alert-success' : 'alert-error' ?>" style="margin-top:16px;">
                    <strong>Resolución (<?= h($reclamoActivo['resolucion'] ?: estado_reclamo_label($reclamoActivo['estado'])) ?>):</strong>
                    <?= h($reclamoActivo['respuesta_admin'] ?: 'El reclamo fue cerrado.') ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../footer.php'; ?>
