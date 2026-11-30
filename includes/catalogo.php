<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/pricing.php';

/**
 * Catálogo público (RF-01). Todo el filtrado/orden/paginación se hace en SQL.
 */
function catalogo_buscar(array $filtros, int $pagina = 1, int $porPagina = 12): array
{
    $pagina = max(1, $pagina);
    $porPagina = max(1, min(60, $porPagina));
    $offset = ($pagina - 1) * $porPagina;

    $where = ['p.estado = "activo"'];
    $params = [];

    if (!empty($filtros['q'])) {
        $where[] = '(p.nombre LIKE ? OR p.descripcion LIKE ? OR p.sku LIKE ?)';
        $like = '%' . $filtros['q'] . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if (!empty($filtros['categoria'])) {
        // Incluye subcategorías si seleccionó una categoría padre
        $where[] = '(c.slug = ? OR c.padre_id IN (SELECT cp.id FROM categorias cp WHERE cp.slug = ?))';
        $params[] = $filtros['categoria'];
        $params[] = $filtros['categoria'];
    }

    if (!empty($filtros['precio_min'])) {
        $where[] = 'p.precio >= ?';
        $params[] = (float)$filtros['precio_min'];
    }
    if (!empty($filtros['precio_max'])) {
        $where[] = 'p.precio <= ?';
        $params[] = (float)$filtros['precio_max'];
    }

    // Soporte para selección múltiple o única de talles
    $talles = $filtros['talles'] ?? ($filtros['talle'] ?? []);
    if (is_string($talles)) {
        $talles = $talles !== '' ? [$talles] : [];
    }
    $talles = array_values(array_filter(array_map('trim', (array)$talles)));
    if ($talles) {
        $ph = implode(',', array_fill(0, count($talles), '?'));
        $where[] = "EXISTS (SELECT 1 FROM variantes v2 WHERE v2.producto_id = p.id AND v2.talle IN ($ph) AND v2.activo = 1)";
        foreach ($talles as $t) $params[] = $t;
    }

    // Soporte para selección múltiple o única de colores
    $colores = $filtros['colores'] ?? ($filtros['color'] ?? []);
    if (is_string($colores)) {
        $colores = $colores !== '' ? [$colores] : [];
    }
    $colores = array_values(array_filter(array_map('trim', (array)$colores)));
    if ($colores) {
        $ph = implode(',', array_fill(0, count($colores), '?'));
        $where[] = "EXISTS (SELECT 1 FROM variantes v3 WHERE v3.producto_id = p.id AND v3.color IN ($ph) AND v3.activo = 1)";
        foreach ($colores as $c) $params[] = $c;
    }

    // Disponibilidad: en_stock, agotado, ambos (default muestra todos: los agotados siguen visibles RF-02)
    $disp = $filtros['disponibilidad'] ?? '';
    if (!empty($filtros['solo_disponibles']) || $disp === 'en_stock') {
        $where[] = 'EXISTS (SELECT 1 FROM variantes v4 WHERE v4.producto_id = p.id AND v4.activo = 1 AND v4.stock > 0)';
    } elseif ($disp === 'agotado') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM variantes v4 WHERE v4.producto_id = p.id AND v4.activo = 1 AND v4.stock > 0)';
    }

    if (!empty($filtros['ofertas'])) {
        $where[] = "EXISTS (
            SELECT 1 FROM descuentos d
            WHERE d.activo = 1 AND CURDATE() BETWEEN d.fecha_inicio AND d.fecha_fin
              AND ((d.aplica_a = 'producto' AND d.producto_id = p.id)
                OR (d.aplica_a = 'categoria' AND d.categoria_id = p.categoria_id))
        )";
    }

    $orden = match ($filtros['orden'] ?? '') {
        'precio_asc'  => 'p.precio ASC',
        'precio_desc' => 'p.precio DESC',
        'nombre'      => 'p.nombre ASC',
        default       => '(SELECT COALESCE(SUM(v.stock),0) > 0 FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) DESC, p.created_at DESC',
    };

    $whereSql = implode(' AND ', $where);

    $countStmt = db()->prepare(
        "SELECT COUNT(*) FROM productos p LEFT JOIN categorias c ON c.id = p.categoria_id WHERE $whereSql"
    );
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT p.id, p.sku, p.nombre, p.precio, p.categoria_id, p.created_at,
                   c.nombre AS categoria_nombre, cp.nombre AS categoria_padre_nombre,
                   (SELECT COALESCE(SUM(v.stock),0) FROM variantes v WHERE v.producto_id = p.id AND v.activo = 1) AS stock_total,
                   (SELECT i.url FROM imagenes i WHERE i.producto_id = p.id ORDER BY (i.color IS NOT NULL), i.orden LIMIT 1) AS imagen
            FROM productos p
            LEFT JOIN categorias c ON c.id = p.categoria_id
            LEFT JOIN categorias cp ON cp.id = c.padre_id
            WHERE $whereSql
            ORDER BY $orden
            LIMIT $porPagina OFFSET $offset";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $productos = $stmt->fetchAll();

    foreach ($productos as &$prod) {
        $desc = descuento_vigente_para_producto((int)$prod['id'], $prod['categoria_id'] !== null ? (int)$prod['categoria_id'] : null, (float)$prod['precio']);
        $prod['descuento'] = $desc;
        if ($desc) {
            $rebaja = $desc['tipo'] === 'porcentaje'
                ? $prod['precio'] * ((float)$desc['valor'] / 100)
                : (float)$desc['valor'];
            if (!empty($desc['tope_descuento']) && (float)$desc['tope_descuento'] > 0) {
                $rebaja = min($rebaja, (float)$desc['tope_descuento']);
            }
            $prod['precio_con_descuento'] = round(max(0, $prod['precio'] - $rebaja), 2);
        } else {
            $prod['precio_con_descuento'] = null;
        }
    }

    return [
        'productos'   => $productos,
        'total'       => $total,
        'pagina'      => $pagina,
        'por_pagina'  => $porPagina,
        'paginas'     => max(1, (int)ceil($total / $porPagina)),
    ];
}

function categorias_listar_activas(): array
{
    $stmt = db()->query('SELECT c.*, cp.nombre AS padre_nombre FROM categorias c LEFT JOIN categorias cp ON cp.id = c.padre_id WHERE c.activo = 1 ORDER BY COALESCE(cp.nombre, c.nombre), c.padre_id IS NOT NULL, c.nombre');
    return $stmt->fetchAll();
}

function talles_y_colores_disponibles(): array
{
    $talles = db()->query('SELECT DISTINCT talle FROM variantes WHERE activo = 1 ORDER BY FIELD(talle,"XS","S","M","L","XL","XXL","36","38","40","42","44","Único"), talle')->fetchAll(PDO::FETCH_COLUMN);
    $colores = db()->query('SELECT DISTINCT color FROM variantes WHERE activo = 1 ORDER BY color')->fetchAll(PDO::FETCH_COLUMN);
    return ['talles' => $talles, 'colores' => $colores];
}

function producto_obtener(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT p.*, c.nombre AS categoria_nombre, c.slug AS categoria_slug, cp.nombre AS categoria_padre_nombre
         FROM productos p
         LEFT JOIN categorias c ON c.id = p.categoria_id
         LEFT JOIN categorias cp ON cp.id = c.padre_id
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) {
        return null;
    }
    $desc = descuento_vigente_para_producto($id, $p['categoria_id'] !== null ? (int)$p['categoria_id'] : null, (float)$p['precio']);
    $p['descuento'] = $desc;
    if ($desc) {
        $rebaja = $desc['tipo'] === 'porcentaje'
            ? $p['precio'] * ((float)$desc['valor'] / 100)
            : (float)$desc['valor'];
        if (!empty($desc['tope_descuento']) && (float)$desc['tope_descuento'] > 0) {
            $rebaja = min($rebaja, (float)$desc['tope_descuento']);
        }
        $p['precio_con_descuento'] = round(max(0, $p['precio'] - $rebaja), 2);
    } else {
        $p['precio_con_descuento'] = null;
    }
    return $p;
}

/** Variantes de un producto, TODAS (incluso sin stock: deben mostrarse como "Sin stock", no ocultarse) */
function producto_variantes(int $producto_id): array
{
    $stmt = db()->prepare('SELECT * FROM variantes WHERE producto_id = ? AND activo = 1 ORDER BY FIELD(talle,"XS","S","M","L","XL","XXL","36","38","40","42","44","Único"), talle, color');
    $stmt->execute([$producto_id]);
    return $stmt->fetchAll();
}

function producto_imagenes(int $producto_id): array
{
    $stmt = db()->prepare('SELECT * FROM imagenes WHERE producto_id = ? ORDER BY orden, id');
    $stmt->execute([$producto_id]);
    return $stmt->fetchAll();
}
