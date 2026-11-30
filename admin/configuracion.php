<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/configuracion.php';
require_permiso('config.abm');

$tab = $_GET['tab'] ?? 'envios';
if (!in_array($tab, ['envios', 'pedidos', 'cancelacion', 'reclamos'], true)) $tab = 'envios';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar_parametros') {
        config_guardar('minutos_reserva_stock', (string)max(5, (int)$_POST['minutos_reserva_stock']));
        config_guardar('stock_critico_umbral', (string)max(1, (int)$_POST['stock_critico_umbral']));
        config_guardar('reclamos_plazo_respuesta', (string)max(1, (int)$_POST['reclamos_plazo_respuesta']));
        flash_set('success', 'Parámetros generales guardados.');
    } elseif ($accion === 'guardar_zona') {
        $zid = (int)($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $cpDesde = (int)$_POST['cp_desde'];
        $cpHasta = (int)$_POST['cp_hasta'];
        $estandar = max(0, (float)$_POST['tarifa_estandar']);
        $express = max(0, (float)$_POST['tarifa_express']);
        $plazoEst = trim($_POST['plazo_estandar'] ?? '3-5 días');
        $plazoExp = trim($_POST['plazo_express'] ?? '1-2 días');
        $activa = isset($_POST['activa']) ? 1 : 0;
        if ($nombre === '') {
            flash_set('error', 'Ingresá un nombre para la zona.');
        } elseif ($cpDesde > $cpHasta) {
            flash_set('error', 'El código postal "desde" no puede ser mayor que "hasta".');
        } else {
            if ($zid > 0) {
                db()->prepare('UPDATE zonas_envio SET nombre=?, cp_desde=?, cp_hasta=?, tarifa_estandar=?, tarifa_express=?, plazo_estandar=?, plazo_express=?, activa=? WHERE id=?')
                    ->execute([$nombre, $cpDesde, $cpHasta, $estandar, $express, $plazoEst, $plazoExp, $activa, $zid]);
                flash_set('success', 'Zona de envío actualizada.');
            } else {
                db()->prepare('INSERT INTO zonas_envio (nombre, cp_desde, cp_hasta, tarifa_estandar, tarifa_express, plazo_estandar, plazo_express, activa) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$nombre, $cpDesde, $cpHasta, $estandar, $express, $plazoEst, $plazoExp, $activa]);
                flash_set('success', 'Zona de envío creada.');
            }
        }
    } elseif ($accion === 'toggle_motivo_cancel') {
        db()->prepare('UPDATE motivos_cancelacion SET activo = 1 - activo WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Motivo de cancelación actualizado.');
    } elseif ($accion === 'agregar_motivo_cancel') {
        $nom = trim($_POST['nombre'] ?? '');
        if ($nom !== '') {
            db()->prepare('INSERT INTO motivos_cancelacion (nombre, activo, orden) VALUES (?, 1, 99)')->execute([$nom]);
            flash_set('success', 'Motivo de cancelación agregado.');
        }
    } elseif ($accion === 'toggle_motivo_reclamo') {
        db()->prepare('UPDATE motivos_reclamo SET activo = 1 - activo WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Tipo de reclamo actualizado.');
    } elseif ($accion === 'agregar_motivo_reclamo') {
        $nom = trim($_POST['nombre'] ?? '');
        if ($nom !== '') {
            db()->prepare('INSERT INTO motivos_reclamo (nombre, activo, orden) VALUES (?, 1, 99)')->execute([$nom]);
            flash_set('success', 'Tipo de reclamo agregado.');
        }
    }
    redirect('configuracion.php?tab=' . $tab);
}

$titulo = 'Configuración';
$seccion_activa = 'configuracion.php';
require __DIR__ . '/_layout_top.php';

$zonas = zonas_envio_listar(false);
$motivosCancel = motivos_cancelacion_listar(false);
$motivosReclamo = motivos_reclamo_listar(false);

$cpPrueba = trim($_GET['cp_test'] ?? '1425');
$resPrueba = $cpPrueba !== '' ? calcular_envio_detallado($cpPrueba) : null;
?>

<div class="page-head">
    <div>
        <div class="page-kicker">Sistema &rsaquo; Configuración</div>
        <h1 class="page-title">Configuración</h1>
    </div>
    <button type="button" class="btn btn-primario" onclick="nuevaZona()">+ Nueva zona</button>
</div>

<div class="admin-tabs">
    <a href="?tab=envios" class="admin-tab <?= $tab === 'envios' ? 'active' : '' ?>">Envíos por CP</a>
    <a href="?tab=pedidos" class="admin-tab <?= $tab === 'pedidos' ? 'active' : '' ?>">Pedidos y stock</a>
    <a href="?tab=cancelacion" class="admin-tab <?= $tab === 'cancelacion' ? 'active' : '' ?>">Motivos de cancelación</a>
    <a href="?tab=reclamos" class="admin-tab <?= $tab === 'reclamos' ? 'active' : '' ?>">Tipos de reclamo</a>
</div>

<div class="split-2col">
    <div style="display:flex;flex-direction:column;gap:18px;">
        <?php if ($tab === 'envios'): ?>
        <div class="table-wrap">
            <table class="tabla">
                <thead>
                    <tr><th>Zona</th><th>Rango de CP</th><th>Estándar</th><th>Express</th><th>Plazo</th><th>Estado</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($zonas as $z): ?>
                    <tr>
                        <td><strong><?= h($z['nombre']) ?></strong></td>
                        <td style="color:var(--muted);"><?= (int)$z['cp_desde'] ?> – <?= (int)$z['cp_hasta'] ?></td>
                        <td><?= $z['activa'] ? money($z['tarifa_estandar']) : '—' ?></td>
                        <td><?= $z['activa'] ? money($z['tarifa_express']) : '—' ?></td>
                        <td style="color:var(--muted);"><?= $z['activa'] ? h($z['plazo_estandar']) : '—' ?></td>
                        <td><span class="pill <?= $z['activa'] ? 'pill-success' : 'pill-neutral' ?>"><?= $z['activa'] ? 'Activa' : 'Inactiva' ?></span></td>
                        <td style="text-align:right;">
                            <button type="button" class="icon-btn" onclick='editarZona(<?= json_encode($z) ?>)' title="Editar"><?= ui_icon('edit') ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h3 class="card-title">Probar el simulador</h3>
            <form method="get" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="tab" value="envios">
                <input type="text" name="cp_test" class="form-control" style="width:140px;" value="<?= h($cpPrueba) ?>" placeholder="CP">
                <button type="submit" class="btn btn-outline-primary">Calcular</button>
                <?php if ($resPrueba && $resPrueba['ok']): ?>
                <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;padding:8px 14px;font-size:.86rem;">
                    <strong><?= h($resPrueba['zona']['nombre']) ?></strong><br>
                    Estándar <?= money($resPrueba['opciones']['estandar']['costo']) ?> &middot; Express <?= money($resPrueba['opciones']['express']['costo']) ?>
                </div>
                <?php elseif ($resPrueba): ?>
                    <span style="color:var(--danger);font-size:.86rem;"><?= h($resPrueba['error']) ?></span>
                <?php endif; ?>
            </form>
        </div>

        <?php elseif ($tab === 'pedidos'): ?>
        <div class="card">
            <h3 class="card-title">Reglas operativas de pedidos y stock</h3>
            <p style="font-size:.88rem;color:var(--text-secondary);margin:0 0 14px;">
                Los parámetros del panel derecho controlan automáticamente el comportamiento de la tienda y del inventario:
            </p>
            <ul style="margin:0;padding-left:18px;color:var(--text-secondary);line-height:1.8;font-size:.88rem;">
                <li><strong>Reserva de stock:</strong> los pedidos en <em>Pendiente de pago</em> vencen a los <strong><?= h(config_obtener('minutos_reserva_stock', (string)MINUTOS_RESERVA_STOCK)) ?> minutos</strong>, se cancelan automáticamente y reponen stock una sola vez.</li>
                <li><strong>Umbral de stock crítico:</strong> las variantes activas con stock igual o inferior a <strong><?= h(config_obtener('stock_critico_umbral', (string)STOCK_CRITICO_UMBRAL)) ?> unidades</strong> (o el mínimo del artículo) generan alerta en Resumen e Inventario.</li>
                <li><strong>Plazo de respuesta a reclamos:</strong> se informa al cliente un objetivo de <strong><?= h(config_obtener('reclamos_plazo_respuesta', '48')) ?> hs hábiles</strong>.</li>
            </ul>
            <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">
                <a href="cron/cancelar_pendientes.php" target="_blank" class="btn btn-secundario btn-sm">Ejecutar vencimiento ahora</a>
                <a href="cron/reconciliar_pagos.php" target="_blank" class="btn btn-secundario btn-sm">Conciliar pagos pendientes</a>
                <a href="cron/reintentar_notificaciones.php" target="_blank" class="btn btn-secundario btn-sm">Reintentar cola de mails</a>
            </div>
        </div>

        <?php elseif ($tab === 'cancelacion'): ?>
        <div class="card">
            <h3 class="card-title">Motivos de cancelación disponibles</h3>
            <form method="post" style="display:flex;gap:8px;margin-bottom:14px;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="agregar_motivo_cancel">
                <input type="text" name="nombre" class="form-control" placeholder="Agregar nuevo motivo..." required>
                <button type="submit" class="btn btn-primario">Agregar</button>
            </form>
            <?php foreach ($motivosCancel as $mc): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);">
                <span><?= h($mc['nombre']) ?></span>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="toggle_motivo_cancel">
                    <input type="hidden" name="id" value="<?= $mc['id'] ?>">
                    <button type="submit" class="btn btn-sm <?= $mc['activo'] ? 'btn-exito' : 'btn-secundario' ?>"><?= $mc['activo'] ? 'Activo' : 'Inactivo' ?></button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>

        <?php elseif ($tab === 'reclamos'): ?>
        <div class="card">
            <h3 class="card-title">Tipos / motivos de reclamo</h3>
            <form method="post" style="display:flex;gap:8px;margin-bottom:14px;">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="agregar_motivo_reclamo">
                <input type="text" name="nombre" class="form-control" placeholder="Agregar nuevo tipo de reclamo..." required>
                <button type="submit" class="btn btn-primario">Agregar</button>
            </form>
            <?php foreach ($motivosReclamo as $mr): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);">
                <span><?= h($mr['nombre']) ?></span>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="toggle_motivo_reclamo">
                    <input type="hidden" name="id" value="<?= $mr['id'] ?>">
                    <button type="submit" class="btn btn-sm <?= $mr['activo'] ? 'btn-exito' : 'btn-secundario' ?>"><?= $mr['activo'] ? 'Activo' : 'Inactivo' ?></button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="alert alert-warning" style="margin:0;font-size:.82rem;">
            No hay integración con correos reales: son tarifas simuladas por rango de CP. El costo elegido se guarda en el pedido.
        </div>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px;">
        <form method="post" class="card">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_parametros">
            <h3 class="card-title">Parámetros generales</h3>
            <div class="form-group">
                <label class="form-label">Vencimiento de pedido pendiente de pago (min)</label>
                <input type="number" min="5" name="minutos_reserva_stock" class="form-control" value="<?= h(config_obtener('minutos_reserva_stock', (string)MINUTOS_RESERVA_STOCK)) ?>">
                <div style="font-size:.75rem;color:var(--muted);margin-top:4px;">Pasado el plazo se cancela solo (pago vencido) y el stock vuelve.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Umbral general de stock crítico (unidades)</label>
                <input type="number" min="1" name="stock_critico_umbral" class="form-control" value="<?= h(config_obtener('stock_critico_umbral', (string)STOCK_CRITICO_UMBRAL)) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Plazo estimado de respuesta a reclamos (hs hábiles)</label>
                <input type="number" min="1" name="reclamos_plazo_respuesta" class="form-control" value="<?= h(config_obtener('reclamos_plazo_respuesta', '48')) ?>">
            </div>
            <button type="submit" class="btn btn-primario btn-block">Guardar parámetros</button>
        </form>

        <div class="card">
            <h3 class="card-title">Motivos de cancelación</h3>
            <?php foreach ($motivosCancel as $mc): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;font-size:.86rem;">
                <span><?= h($mc['nombre']) ?></span>
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="toggle_motivo_cancel">
                    <input type="hidden" name="id" value="<?= $mc['id'] ?>">
                    <button type="submit" style="background:none;border:none;cursor:pointer;padding:0;">
                        <span class="pill <?= $mc['activo'] ? 'pill-success' : 'pill-neutral' ?>"><?= $mc['activo'] ? 'ON' : 'OFF' ?></span>
                    </button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="modal-zona">
    <div class="modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="margin:0;font-size:1.15rem;" id="z-titulo">Nueva zona de envío</h2>
            <button type="button" class="icon-btn" onclick="document.getElementById('modal-zona').classList.remove('open')">&times;</button>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_zona">
            <input type="hidden" name="id" id="z-id" value="0">
            <div class="form-group">
                <label class="form-label">Nombre de la zona</label>
                <input type="text" name="nombre" id="z-nombre" class="form-control" required placeholder="Ej: Zona 1 · CABA">
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">CP desde</label><input type="number" name="cp_desde" id="z-desde" class="form-control" required></div>
                <div class="form-group"><label class="form-label">CP hasta</label><input type="number" name="cp_hasta" id="z-hasta" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Tarifa estándar ($)</label><input type="number" step="0.01" name="tarifa_estandar" id="z-est" class="form-control" required></div>
                <div class="form-group"><label class="form-label">Tarifa express ($)</label><input type="number" step="0.01" name="tarifa_express" id="z-exp" class="form-control" required></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Plazo estándar</label><input type="text" name="plazo_estandar" id="z-pest" class="form-control" value="3-5 días"></div>
                <div class="form-group"><label class="form-label">Plazo express</label><input type="text" name="plazo_express" id="z-pexp" class="form-control" value="1-2 días"></div>
            </div>
            <label style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <input type="checkbox" name="activa" id="z-activa" value="1" checked> Zona activa
            </label>
            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button type="button" class="btn btn-secundario" onclick="document.getElementById('modal-zona').classList.remove('open')">Cancelar</button>
                <button type="submit" class="btn btn-primario">Guardar zona</button>
            </div>
        </form>
    </div>
</div>

<script>
function nuevaZona() {
    document.getElementById('z-titulo').textContent = 'Nueva zona de envío';
    document.getElementById('z-id').value = 0;
    document.getElementById('z-nombre').value = '';
    document.getElementById('z-desde').value = '';
    document.getElementById('z-hasta').value = '';
    document.getElementById('z-est').value = '';
    document.getElementById('z-exp').value = '';
    document.getElementById('z-pest').value = '3-5 días';
    document.getElementById('z-pexp').value = '1-2 días';
    document.getElementById('z-activa').checked = true;
    document.getElementById('modal-zona').classList.add('open');
}
function editarZona(z) {
    document.getElementById('z-titulo').textContent = 'Editar zona';
    document.getElementById('z-id').value = z.id;
    document.getElementById('z-nombre').value = z.nombre;
    document.getElementById('z-desde').value = z.cp_desde;
    document.getElementById('z-hasta').value = z.cp_hasta;
    document.getElementById('z-est').value = z.tarifa_estandar;
    document.getElementById('z-exp').value = z.tarifa_express;
    document.getElementById('z-pest').value = z.plazo_estandar;
    document.getElementById('z-pexp').value = z.plazo_express;
    document.getElementById('z-activa').checked = Boolean(parseInt(z.activa, 10));
    document.getElementById('modal-zona').classList.add('open');
}
</script>

<?php require __DIR__ . '/_layout_bottom.php'; ?>
