<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/configuracion.php';

/**
 * Inventario por variante y registro de movimientos de stock (Wireframe Admin pág. 6).
 */
function movimiento_stock_registrar(
    PDO $pdo,
    int $variante_id,
    string $tipo,
    int $cantidad,
    ?int $pedido_id = null,
    ?int $usuario_id = null,
    ?string $nota = null
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO movimientos_stock (variante_id, tipo, cantidad, pedido_id, usuario_id, nota) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$variante_id, $tipo, $cantidad, $pedido_id, $usuario_id, $nota]);
}

function inventario_ajustar_stock(int $variante_id, int $nuevo_stock, int $usuario_id, string $nota = ''): array
{
    $nuevo_stock = max(0, $nuevo_stock);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, stock FROM variantes WHERE id = ? FOR UPDATE');
        $stmt->execute([$variante_id]);
        $v = $stmt->fetch();
        if (!$v) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Variante no encontrada.'];
        }
        $diff = $nuevo_stock - (int)$v['stock'];
        $pdo->prepare('UPDATE variantes SET stock = ? WHERE id = ?')->execute([$nuevo_stock, $variante_id]);
        if ($diff !== 0) {
            movimiento_stock_registrar($pdo, $variante_id, 'ajuste', $diff, null, $usuario_id, $nota ?: 'Ajuste manual de inventario');
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (\Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'Error al ajustar stock.'];
    }
}

function inventario_resumen_kpis(): array
{
    $umbralDefault = (int)config_obtener('stock_critico_umbral', (string)STOCK_CRITICO_UMBRAL);
    $activas = (int)db()->query(
        'SELECT COUNT(*) FROM variantes v JOIN productos p ON p.id = v.producto_id WHERE v.activo = 1 AND p.estado = "activo"'
    )->fetchColumn();
    $criticas = (int)db()->query(
        "SELECT COUNT(*) FROM variantes v JOIN productos p ON p.id = v.producto_id
         WHERE v.activo = 1 AND p.estado = 'activo' AND v.stock > 0 AND v.stock <= COALESCE(p.stock_minimo, $umbralDefault)"
    )->fetchColumn();
    $agotadas = (int)db()->query(
        'SELECT COUNT(*) FROM variantes v JOIN productos p ON p.id = v.producto_id
         WHERE v.activo = 1 AND p.estado = "activo" AND v.stock <= 0'
    )->fetchColumn();

    return ['activas' => $activas, 'critico' => $criticas, 'agotadas' => $agotadas];
}

function inventario_listar(array $filtros, int $pagina = 1, int $porPagina = 25): array
{
    $pagina = max(1, $pagina);
    $offset = ($pagina - 1) * $porPagina;
    $umbralDefault = (int)config_obtener('stock_critico_umbral', (string)STOCK_CRITICO_UMBRAL);

    $where = ['v.activo = 1', 'p.estado = "activo"'];
    $params = [];

    if (!empty($filtros['q'])) {
        $where[] = '(p.nombre LIKE ? OR v.sku LIKE ? OR p.sku LIKE ?)';
        $like = '%' . $filtros['q'] . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (!empty($filtros['categoria_id'])) {
        $where[] = 'p.categoria_id = ?';
        $params[] = (int)$filtros['categoria_id'];
    }
    $situacion = $filtros['situacion'] ?? 'critico_agotado';
    if ($situacion === 'critico_agotado') {
        $where[] = "v.stock <= COALESCE(p.stock_minimo, $umbralDefault)";
    } elseif ($situacion === 'agotado') {
        $where[] = 'v.stock <= 0';
    } elseif ($situacion === 'critico') {
        $where[] = "v.stock > 0 AND v.stock <= COALESCE(p.stock_minimo, $umbralDefault)";
    }

    $whereSql = implode(' AND ', $where);
    $countStmt = db()->prepare("SELECT COUNT(*) FROM variantes v JOIN productos p ON p.id = v.producto_id WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT v.*, p.nombre AS producto_nombre, p.sku AS producto_sku,
                   COALESCE(p.stock_minimo, $umbralDefault) AS stock_minimo,
                   c.nombre AS categoria_nombre
            FROM variantes v
            JOIN productos p ON p.id = v.producto_id
            LEFT JOIN categorias c ON c.id = p.categoria_id
            WHERE $whereSql
            ORDER BY v.stock ASC, p.nombre ASC, v.talle ASC
            LIMIT $porPagina OFFSET $offset";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return [
        'items'   => $stmt->fetchAll(),
        'total'   => $total,
        'pagina'  => $pagina,
        'paginas' => max(1, (int)ceil($total / $porPagina)),
    ];
}

function inventario_ultimos_movimientos(int $limite = 15): array
{
    $stmt = db()->query(
        "SELECT m.*, v.talle, v.color, v.sku, p.nombre AS producto_nombre,
                ped.numero AS pedido_numero, u.nombre AS usuario_nombre
         FROM movimientos_stock m
         JOIN variantes v ON v.id = m.variante_id
         JOIN productos p ON p.id = v.producto_id
         LEFT JOIN pedidos ped ON ped.id = m.pedido_id
         LEFT JOIN usuarios u ON u.id = m.usuario_id
         ORDER BY m.id DESC LIMIT " . (int)$limite
    );
    return $stmt->fetchAll();
}
