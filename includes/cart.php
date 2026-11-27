<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pricing.php';

const CARRITO_COOKIE = 'tutienda_carrito_token';

/** Token de carrito anónimo, persistente por cookie (90 días) (RF-03) */
function carrito_token_anonimo(): string
{
    if (!empty($_COOKIE[CARRITO_COOKIE])) {
        return $_COOKIE[CARRITO_COOKIE];
    }
    $token = bin2hex(random_bytes(24));
    setcookie(CARRITO_COOKIE, $token, time() + 60 * 60 * 24 * 90, '/');
    $_COOKIE[CARRITO_COOKIE] = $token;
    return $token;
}

/** Devuelve el id de carrito vigente para el visitante/usuario actual, creándolo si no existe */
function carrito_obtener_o_crear_id(): int
{
    $user = current_user();

    if ($user) {
        $stmt = db()->prepare('SELECT id FROM carritos WHERE usuario_id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $ins = db()->prepare('INSERT INTO carritos (usuario_id) VALUES (?)');
        $ins->execute([$user['id']]);
        return (int)db()->lastInsertId();
    }

    $token = carrito_token_anonimo();
    $stmt = db()->prepare('SELECT id FROM carritos WHERE session_token = ? AND usuario_id IS NULL LIMIT 1');
    $stmt->execute([$token]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }
    $ins = db()->prepare('INSERT INTO carritos (session_token) VALUES (?)');
    $ins->execute([$token]);
    return (int)db()->lastInsertId();
}

/** Cuenta unidades totales en el carrito actual (para el badge del header) */
function carrito_contar_items(): int
{
    try {
        $user = current_user();
        if ($user) {
            $stmt = db()->prepare('SELECT id FROM carritos WHERE usuario_id = ? LIMIT 1');
            $stmt->execute([$user['id']]);
        } elseif (!empty($_COOKIE[CARRITO_COOKIE])) {
            $stmt = db()->prepare('SELECT id FROM carritos WHERE session_token = ? AND usuario_id IS NULL LIMIT 1');
            $stmt->execute([$_COOKIE[CARRITO_COOKIE]]);
        } else {
            return 0;
        }
        $cid = $stmt->fetchColumn();
        if (!$cid) return 0;
        $c = db()->prepare('SELECT COALESCE(SUM(cantidad), 0) FROM carrito_items WHERE carrito_id = ?');
        $c->execute([$cid]);
        return (int)$c->fetchColumn();
    } catch (\Throwable $e) {
        return 0;
    }
}

function carrito_agregar_item(int $variante_id, int $cantidad): array
{
    $cantidad = max(1, $cantidad);

    $v = db()->prepare(
        'SELECT v.*, p.id AS producto_id, p.precio AS producto_precio, p.categoria_id, p.estado AS producto_estado
         FROM variantes v JOIN productos p ON p.id = v.producto_id WHERE v.id = ?'
    );
    $v->execute([$variante_id]);
    $variante = $v->fetch();
    if (!$variante || !$variante['activo'] || $variante['producto_estado'] !== 'activo') {
        return ['ok' => false, 'error' => 'Esa combinación de talle/color no está disponible.'];
    }

    $precioVisto = precio_efectivo_variante($variante, [
        'id' => $variante['producto_id'],
        'precio' => $variante['producto_precio'],
        'categoria_id' => $variante['categoria_id'],
    ]);

    $carritoId = carrito_obtener_o_crear_id();

    $existe = db()->prepare('SELECT id, cantidad FROM carrito_items WHERE carrito_id = ? AND variante_id = ?');
    $existe->execute([$carritoId, $variante_id]);
    $item = $existe->fetch();

    $cantidadFinal = $cantidad + ($item ? (int)$item['cantidad'] : 0);
    if ($cantidadFinal > (int)$variante['stock']) {
        $cantidadFinal = (int)$variante['stock'];
    }
    if ($cantidadFinal <= 0) {
        return ['ok' => false, 'error' => 'No hay stock disponible para esa combinación.'];
    }

    if ($item) {
        $upd = db()->prepare('UPDATE carrito_items SET cantidad = ?, precio_visto = ? WHERE id = ?');
        $upd->execute([$cantidadFinal, $precioVisto, $item['id']]);
    } else {
        $ins = db()->prepare('INSERT INTO carrito_items (carrito_id, variante_id, cantidad, precio_visto) VALUES (?, ?, ?, ?)');
        $ins->execute([$carritoId, $variante_id, $cantidadFinal, $precioVisto]);
    }

    return ['ok' => true, 'error' => null];
}

function carrito_actualizar_cantidad(int $item_id, int $cantidad): void
{
    $carritoId = carrito_obtener_o_crear_id();
    if ($cantidad <= 0) {
        $del = db()->prepare('DELETE FROM carrito_items WHERE id = ? AND carrito_id = ?');
        $del->execute([$item_id, $carritoId]);
        return;
    }
    $stmt = db()->prepare(
        'SELECT v.stock FROM carrito_items ci JOIN variantes v ON v.id = ci.variante_id
         WHERE ci.id = ? AND ci.carrito_id = ?'
    );
    $stmt->execute([$item_id, $carritoId]);
    $stock = $stmt->fetchColumn();
    if ($stock === false) {
        return;
    }
    $cantidad = min($cantidad, (int)$stock);
    if ($cantidad <= 0) {
        return;
    }
    $upd = db()->prepare('UPDATE carrito_items SET cantidad = ? WHERE id = ? AND carrito_id = ?');
    $upd->execute([$cantidad, $item_id, $carritoId]);
}

function carrito_quitar_item(int $item_id): void
{
    $carritoId = carrito_obtener_o_crear_id();
    $del = db()->prepare('DELETE FROM carrito_items WHERE id = ? AND carrito_id = ?');
    $del->execute([$item_id, $carritoId]);
}

function carrito_vaciar(int $carrito_id): void
{
    $del = db()->prepare('DELETE FROM carrito_items WHERE carrito_id = ?');
    $del->execute([$carrito_id]);
}

/** Ítems de un carrito, con nombre/precio efectivo recalculado SIEMPRE contra la BD actual */
function carrito_items_detalle(int $carrito_id): array
{
    $stmt = db()->prepare('SELECT id AS item_id, variante_id, cantidad, precio_visto FROM carrito_items WHERE carrito_id = ?');
    $stmt->execute([$carrito_id]);
    $items = $stmt->fetchAll();
    if (!$items) {
        return ['items' => [], 'subtotal_lista' => 0, 'descuento_auto_total' => 0, 'subtotal' => 0, 'problemas' => []];
    }
    $calc = calcular_items_detallados(array_map(fn($i) => [
        'variante_id'  => $i['variante_id'],
        'cantidad'     => $i['cantidad'],
        'precio_visto' => $i['precio_visto'],
    ], $items));

    foreach ($calc['items'] as &$d) {
        foreach ($items as $i) {
            if ((int)$i['variante_id'] === $d['variante_id']) {
                $d['item_id'] = (int)$i['item_id'];
                break;
            }
        }
    }
    return $calc;
}

/**
 * Fusiona el carrito anónimo (por cookie) dentro del carrito del usuario que
 * acaba de iniciar sesión, sumando cantidades y re-validando stock (RF-03).
 * Guarda un resumen detallado en $_SESSION['fusion_carrito_aviso'] (Wireframe pág. 4).
 */
function carrito_fusionar_anonimo_en_usuario(int $usuario_id): array
{
    $resumen = ['fusionados' => 0, 'ajustados' => [], 'sin_stock' => []];
    if (empty($_COOKIE[CARRITO_COOKIE])) {
        return $resumen;
    }
    $token = $_COOKIE[CARRITO_COOKIE];

    $anon = db()->prepare('SELECT id FROM carritos WHERE session_token = ? AND usuario_id IS NULL');
    $anon->execute([$token]);
    $carritoAnonId = $anon->fetchColumn();
    if (!$carritoAnonId) {
        return $resumen;
    }

    $userCart = db()->prepare('SELECT id FROM carritos WHERE usuario_id = ?');
    $userCart->execute([$usuario_id]);
    $carritoUserId = $userCart->fetchColumn();
    if (!$carritoUserId) {
        $ins = db()->prepare('INSERT INTO carritos (usuario_id) VALUES (?)');
        $ins->execute([$usuario_id]);
        $carritoUserId = db()->lastInsertId();
    }

    $itemsAnon = db()->prepare('SELECT variante_id, cantidad, precio_visto FROM carrito_items WHERE carrito_id = ?');
    $itemsAnon->execute([$carritoAnonId]);

    foreach ($itemsAnon->fetchAll() as $it) {
        $stockStmt = db()->prepare(
            'SELECT v.stock, v.activo, v.talle, v.color, p.nombre AS producto_nombre, p.estado AS producto_estado
             FROM variantes v JOIN productos p ON p.id = v.producto_id WHERE v.id = ?'
        );
        $stockStmt->execute([$it['variante_id']]);
        $v = $stockStmt->fetch();
        if (!$v || !$v['activo'] || $v['producto_estado'] !== 'activo' || (int)$v['stock'] <= 0) {
            if ($v) {
                $resumen['sin_stock'][] = $v['producto_nombre'] . ' (' . $v['talle'] . ', ' . $v['color'] . ')';
            }
            continue;
        }

        $existe = db()->prepare('SELECT id, cantidad FROM carrito_items WHERE carrito_id = ? AND variante_id = ?');
        $existe->execute([$carritoUserId, $it['variante_id']]);
        $existente = $existe->fetch();

        $deseada = (int)$it['cantidad'] + ($existente ? (int)$existente['cantidad'] : 0);
        $cantidadFinal = min($deseada, (int)$v['stock']);
        if ($cantidadFinal < $deseada) {
            $resumen['ajustados'][] = $v['producto_nombre'] . ' (' . $v['talle'] . ', ' . $v['color'] . ') ajustado a ' . $cantidadFinal . ' u.';
        }

        if ($existente) {
            $u = db()->prepare('UPDATE carrito_items SET cantidad = ? WHERE id = ?');
            $u->execute([$cantidadFinal, $existente['id']]);
        } else {
            $i = db()->prepare('INSERT INTO carrito_items (carrito_id, variante_id, cantidad, precio_visto) VALUES (?, ?, ?, ?)');
            $i->execute([$carritoUserId, $it['variante_id'], $cantidadFinal, $it['precio_visto']]);
        }
        $resumen['fusionados']++;
    }

    db()->prepare('DELETE FROM carritos WHERE id = ?')->execute([$carritoAnonId]);

    setcookie(CARRITO_COOKIE, '', time() - 3600, '/');
    unset($_COOKIE[CARRITO_COOKIE]);

    if ($resumen['fusionados'] > 0 || $resumen['ajustados'] || $resumen['sin_stock']) {
        $_SESSION['fusion_carrito_aviso'] = $resumen;
    }
    return $resumen;
}
