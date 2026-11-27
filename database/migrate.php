<?php
/**
 * Migración idempotente de base de datos para alinear el esquema existente
 * con el DER y los wireframes sin perder datos existentes.
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tienda_online;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

function colExists(PDO $pdo, string $table, string $col): bool {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $stmt->execute([$col]);
    return (bool)$stmt->fetch();
}

function tableExists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
    $stmt->execute([$table]);
    return (bool)$stmt->fetch();
}

$alters = [
    ['usuarios', 'intentos_fallidos', "ALTER TABLE `usuarios` ADD COLUMN `intentos_fallidos` INT NOT NULL DEFAULT 0 AFTER `activo`"],
    ['usuarios', 'bloqueado_hasta', "ALTER TABLE `usuarios` ADD COLUMN `bloqueado_hasta` DATETIME NULL AFTER `intentos_fallidos`"],
    ['usuarios', 'ultimo_acceso', "ALTER TABLE `usuarios` ADD COLUMN `ultimo_acceso` DATETIME NULL AFTER `bloqueado_hasta`"],
    ['categorias', 'padre_id', "ALTER TABLE `categorias` ADD COLUMN `padre_id` INT NULL AFTER `id`"],
    ['productos', 'sku', "ALTER TABLE `productos` ADD COLUMN `sku` VARCHAR(40) NULL AFTER `categoria_id`"],
    ['productos', 'guia_talles', "ALTER TABLE `productos` ADD COLUMN `guia_talles` TEXT NULL AFTER `descripcion`"],
    ['productos', 'cuidados', "ALTER TABLE `productos` ADD COLUMN `cuidados` TEXT NULL AFTER `guia_talles`"],
    ['productos', 'stock_minimo', "ALTER TABLE `productos` ADD COLUMN `stock_minimo` INT NOT NULL DEFAULT 5 AFTER `precio`"],
    ['carrito_items', 'precio_visto', "ALTER TABLE `carrito_items` ADD COLUMN `precio_visto` DECIMAL(10,2) NULL AFTER `cantidad`"],
    ['cupones', 'tope_descuento', "ALTER TABLE `cupones` ADD COLUMN `tope_descuento` DECIMAL(10,2) NULL AFTER `valor`"],
    ['cupones', 'un_uso_por_usuario', "ALTER TABLE `cupones` ADD COLUMN `un_uso_por_usuario` TINYINT(1) NOT NULL DEFAULT 1 AFTER `monto_minimo`"],
    ['descuentos', 'tope_descuento', "ALTER TABLE `descuentos` ADD COLUMN `tope_descuento` DECIMAL(10,2) NULL AFTER `valor`"],
    ['pedidos', 'zona_envio_id', "ALTER TABLE `pedidos` ADD COLUMN `zona_envio_id` INT NULL AFTER `cupon_descuento`"],
    ['pedidos', 'tipo_envio', "ALTER TABLE `pedidos` ADD COLUMN `tipo_envio` VARCHAR(20) NOT NULL DEFAULT 'estandar' AFTER `zona_envio_id`"],
    ['pedidos', 'cancelacion_origen', "ALTER TABLE `pedidos` ADD COLUMN `cancelacion_origen` VARCHAR(30) NULL AFTER `motivo_cancelacion`"],
    ['pedido_items', 'sku_snap', "ALTER TABLE `pedido_items` ADD COLUMN `sku_snap` VARCHAR(60) NULL AFTER `nombre_producto`"],
    ['pedido_items', 'precio_lista', "ALTER TABLE `pedido_items` ADD COLUMN `precio_lista` DECIMAL(10,2) NULL AFTER `color`"],
    ['pedido_historial_estados', 'origen', "ALTER TABLE `pedido_historial_estados` ADD COLUMN `origen` VARCHAR(30) NOT NULL DEFAULT 'sistema' AFTER `usuario_id`"],
    ['pagos', 'manual', "ALTER TABLE `pagos` ADD COLUMN `manual` TINYINT(1) NOT NULL DEFAULT 0 AFTER `referencia_externa`"],
    ['reclamos', 'numero', "ALTER TABLE `reclamos` ADD COLUMN `numero` VARCHAR(30) NULL UNIQUE AFTER `id`"],
    ['reclamos', 'pedido_item_id', "ALTER TABLE `reclamos` ADD COLUMN `pedido_item_id` INT NULL AFTER `pedido_id`"],
    ['reclamos', 'motivo_id', "ALTER TABLE `reclamos` ADD COLUMN `motivo_id` INT NULL AFTER `usuario_id`"],
    ['reclamos', 'solucion_esperada', "ALTER TABLE `reclamos` ADD COLUMN `solucion_esperada` VARCHAR(60) NULL AFTER `motivo`"],
    ['reclamos', 'asignado_a', "ALTER TABLE `reclamos` ADD COLUMN `asignado_a` INT NULL AFTER `estado`"],
    ['reclamos', 'prioridad', "ALTER TABLE `reclamos` ADD COLUMN `prioridad` ENUM('baja','normal','alta') NOT NULL DEFAULT 'normal' AFTER `asignado_a`"],
    ['reclamos', 'resolucion', "ALTER TABLE `reclamos` ADD COLUMN `resolucion` VARCHAR(60) NULL AFTER `prioridad`"],
    ['notificaciones', 'tipo', "ALTER TABLE `notificaciones` ADD COLUMN `tipo` VARCHAR(40) NOT NULL DEFAULT 'general' AFTER `id`"],
    ['notificaciones', 'reclamo_id', "ALTER TABLE `notificaciones` ADD COLUMN `reclamo_id` INT NULL AFTER `pedido_id`"],
    ['notificaciones', 'ultimo_error', "ALTER TABLE `notificaciones` ADD COLUMN `ultimo_error` VARCHAR(255) NULL AFTER `intentos`"],
];

foreach ($alters as [$table, $col, $sql]) {
    if (tableExists($pdo, $table) && !colExists($pdo, $table, $col)) {
        $pdo->exec($sql);
        echo "Added $table.$col\n";
    }
}

$newTables = [
    "CREATE TABLE IF NOT EXISTS `permisos` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `codigo` VARCHAR(60) NOT NULL UNIQUE,
      `nombre` VARCHAR(120) NOT NULL,
      `orden` INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `rol_permisos` (
      `rol_id` INT NOT NULL,
      `permiso_id` INT NOT NULL,
      PRIMARY KEY (`rol_id`, `permiso_id`),
      CONSTRAINT `fk_rp_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_rp_permiso` FOREIGN KEY (`permiso_id`) REFERENCES `permisos`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `direcciones_usuario` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `usuario_id` INT NOT NULL,
      `alias` VARCHAR(60) NOT NULL DEFAULT 'Casa',
      `nombre_contacto` VARCHAR(150) NOT NULL,
      `telefono` VARCHAR(40) NOT NULL,
      `direccion` VARCHAR(255) NOT NULL,
      `cp` VARCHAR(15) NOT NULL,
      `localidad` VARCHAR(100) NOT NULL,
      `provincia` VARCHAR(100) NOT NULL,
      `predeterminada` TINYINT(1) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      CONSTRAINT `fk_dir_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `configuracion` (
      `clave` VARCHAR(60) PRIMARY KEY,
      `valor` VARCHAR(255) NOT NULL,
      `descripcion` VARCHAR(200) NULL
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `zonas_envio` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `nombre` VARCHAR(100) NOT NULL,
      `cp_desde` INT NOT NULL,
      `cp_hasta` INT NOT NULL,
      `tarifa_estandar` DECIMAL(10,2) NOT NULL,
      `tarifa_express` DECIMAL(10,2) NOT NULL,
      `plazo_estandar` VARCHAR(60) NOT NULL DEFAULT '3-5 días hábiles',
      `plazo_express` VARCHAR(60) NOT NULL DEFAULT '1-2 días hábiles',
      `activa` TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `motivos_cancelacion` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `nombre` VARCHAR(140) NOT NULL,
      `activo` TINYINT(1) NOT NULL DEFAULT 1,
      `orden` INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `motivos_reclamo` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `nombre` VARCHAR(140) NOT NULL,
      `activo` TINYINT(1) NOT NULL DEFAULT 1,
      `orden` INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `movimientos_stock` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `variante_id` INT NOT NULL,
      `tipo` ENUM('venta','cancelacion','ajuste') NOT NULL,
      `cantidad` INT NOT NULL,
      `pedido_id` INT NULL,
      `usuario_id` INT NULL,
      `nota` VARCHAR(200) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX `idx_ms_var` (`variante_id`),
      CONSTRAINT `fk_ms_var` FOREIGN KEY (`variante_id`) REFERENCES `variantes`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS `reclamo_mensajes` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `reclamo_id` INT NOT NULL,
      `autor_id` INT NOT NULL,
      `texto` TEXT NOT NULL,
      `interno` TINYINT(1) NOT NULL DEFAULT 0,
      `adjunto` VARCHAR(255) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      CONSTRAINT `fk_rm_rec` FOREIGN KEY (`reclamo_id`) REFERENCES `reclamos`(`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_rm_autor` FOREIGN KEY (`autor_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB",
];

foreach ($newTables as $sql) {
    $pdo->exec($sql);
}

// Poblar SKUs de productos si están vacíos
$skus = [1 => 'RM-0012', 2 => 'RM-0018', 3 => 'JN-0031', 4 => 'CD-0008', 5 => 'BZ-0045'];
$updSku = $pdo->prepare("UPDATE productos SET sku = ? WHERE id = ? AND (sku IS NULL OR sku = '')");
foreach ($skus as $pid => $sku) {
    $updSku->execute([$sku, $pid]);
}

// Seed de datos base nuevos (idempotente)
$pdo->exec("
INSERT INTO `permisos` (`id`, `codigo`, `nombre`, `orden`) VALUES
(1, 'pedidos.ver', 'Ver pedidos', 1),
(2, 'pedidos.estado', 'Cambiar estado de pedido', 2),
(3, 'pedidos.cancelar', 'Cancelar pedido', 3),
(4, 'pagos.manual', 'Marcar pago manual', 4),
(5, 'reclamos.gestionar', 'Gestionar reclamos', 5),
(6, 'catalogo.abm', 'ABM de artículos y stock', 6),
(7, 'promociones.abm', 'Cupones y descuentos', 7),
(8, 'reportes.ver', 'Ver reportes', 8),
(9, 'usuarios.abm', 'Gestionar usuarios y roles', 9),
(10, 'config.abm', 'Configuración (envíos, motivos)', 10)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `orden` = VALUES(`orden`);

INSERT IGNORE INTO `rol_permisos` (`rol_id`, `permiso_id`) SELECT 1, `id` FROM `permisos`;
INSERT IGNORE INTO `rol_permisos` (`rol_id`, `permiso_id`) VALUES (2, 1), (2, 2), (2, 5);

INSERT INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES
('minutos_reserva_stock', '30', 'Vencimiento de pedido pendiente de pago (min)'),
('stock_critico_umbral', '5', 'Umbral general de stock crítico (unidades)'),
('reclamos_plazo_respuesta', '48', 'Plazo estimado de respuesta a reclamos (hs hábiles)')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

INSERT IGNORE INTO `zonas_envio` (`id`, `nombre`, `cp_desde`, `cp_hasta`, `tarifa_estandar`, `tarifa_express`, `plazo_estandar`, `plazo_express`, `activa`) VALUES
(1, 'Zona 1 · CABA', 1000, 1499, 4500.00, 7800.00, '3-5 días hábiles', '1-2 días hábiles', 1),
(2, 'Zona 2 · GBA', 1500, 1999, 5800.00, 9200.00, '3-6 días hábiles', '1-3 días hábiles', 1),
(3, 'Zona 3 · Interior', 2000, 8999, 8200.00, 12500.00, '5-9 días hábiles', '2-4 días hábiles', 1),
(4, 'Zona 4 · Patagonia', 9000, 9998, 9800.00, 14900.00, '6-10 días hábiles', '3-5 días hábiles', 0);

INSERT IGNORE INTO `motivos_cancelacion` (`id`, `nombre`, `activo`, `orden`) VALUES
(1, 'Pago vencido / no realizado', 1, 1),
(2, 'A pedido del cliente', 1, 2),
(3, 'Sin stock al preparar (error de inventario)', 1, 3),
(4, 'Datos de entrega inválidos o CP sin cobertura', 1, 4),
(5, 'Sospecha de fraude', 1, 5),
(6, 'Otro (detallar)', 1, 6);

INSERT IGNORE INTO `motivos_reclamo` (`id`, `nombre`, `activo`, `orden`) VALUES
(1, 'Producto con defecto', 1, 1),
(2, 'Talle o color incorrecto', 1, 2),
(3, 'Producto distinto al pedido', 1, 3),
(4, 'No recibí mi pedido', 1, 4),
(5, 'Cobro incorrecto', 1, 5),
(6, 'Otro', 1, 6);
");

echo "Migration complete.\n";
