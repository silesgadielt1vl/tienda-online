-- Datos iniciales de ejemplo para TuTienda
USE `tienda_online`;

INSERT INTO `roles` (`id`, `nombre`, `descripcion`) VALUES
(1, 'administrador', 'Acceso total al backoffice'),
(2, 'operador', 'Puede gestionar pedidos y reclamos'),
(3, 'cliente', 'Usuario de la tienda pública')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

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

-- Administrador tiene todos los permisos
INSERT IGNORE INTO `rol_permisos` (`rol_id`, `permiso_id`)
SELECT 1, `id` FROM `permisos`;

-- Operador: ver pedidos, cambiar estado, gestionar reclamos
INSERT IGNORE INTO `rol_permisos` (`rol_id`, `permiso_id`) VALUES
(2, 1), (2, 2), (2, 5);

-- Contraseña para los 3 usuarios de prueba: 123456
INSERT INTO `usuarios` (`id`, `rol_id`, `nombre`, `email`, `password_hash`, `telefono`, `activo`) VALUES
(1, 1, 'Admin TuTienda', 'admin@tutienda.local', '$2y$10$.KYgi0ORub1WHILb/z/mYeXVgi3YRaKSpHwtnz87Ctq1/b5QqSYiy', '1122334455', 1),
(2, 2, 'Operador Pedidos', 'operador@tutienda.local', '$2y$10$.KYgi0ORub1WHILb/z/mYeXVgi3YRaKSpHwtnz87Ctq1/b5QqSYiy', '1122334466', 1),
(3, 3, 'Cliente de Prueba', 'cliente@tutienda.local', '$2y$10$.KYgi0ORub1WHILb/z/mYeXVgi3YRaKSpHwtnz87Ctq1/b5QqSYiy', '1133344455', 1)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `configuracion` (`clave`, `valor`, `descripcion`) VALUES
('minutos_reserva_stock', '30', 'Vencimiento de pedido pendiente de pago (min)'),
('stock_critico_umbral', '5', 'Umbral general de stock crítico (unidades)'),
('reclamos_plazo_respuesta', '48', 'Plazo estimado de respuesta a reclamos (hs hábiles)')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

INSERT INTO `zonas_envio` (`id`, `nombre`, `cp_desde`, `cp_hasta`, `tarifa_estandar`, `tarifa_express`, `plazo_estandar`, `plazo_express`, `activa`) VALUES
(1, 'Zona 1 · CABA', 1000, 1499, 4500.00, 7800.00, '3-5 días hábiles', '1-2 días hábiles', 1),
(2, 'Zona 2 · GBA', 1500, 1999, 5800.00, 9200.00, '3-6 días hábiles', '1-3 días hábiles', 1),
(3, 'Zona 3 · Interior', 2000, 8999, 8200.00, 12500.00, '5-9 días hábiles', '2-4 días hábiles', 1),
(4, 'Zona 4 · Patagonia', 9000, 9998, 9800.00, 14900.00, '6-10 días hábiles', '3-5 días hábiles', 0)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `motivos_cancelacion` (`id`, `nombre`, `activo`, `orden`) VALUES
(1, 'Pago vencido / no realizado', 1, 1),
(2, 'A pedido del cliente', 1, 2),
(3, 'Sin stock al preparar (error de inventario)', 1, 3),
(4, 'Datos de entrega inválidos o CP sin cobertura', 1, 4),
(5, 'Sospecha de fraude', 1, 5),
(6, 'Otro (detallar)', 1, 6)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `motivos_reclamo` (`id`, `nombre`, `activo`, `orden`) VALUES
(1, 'Producto con defecto', 1, 1),
(2, 'Talle o color incorrecto', 1, 2),
(3, 'Producto distinto al pedido', 1, 3),
(4, 'No recibí mi pedido', 1, 4),
(5, 'Cobro incorrecto', 1, 5),
(6, 'Otro', 1, 6)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `categorias` (`id`, `padre_id`, `nombre`, `slug`, `activo`) VALUES
(1, NULL, 'Remeras', 'remeras', 1),
(2, NULL, 'Pantalones', 'pantalones', 1),
(3, NULL, 'Camperas', 'camperas', 1),
(4, NULL, 'Buzos', 'buzos', 1)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `productos` (`id`, `categoria_id`, `sku`, `nombre`, `descripcion`, `precio`, `stock_minimo`, `estado`) VALUES
(1, 1, 'RM-0012', 'Remera Río', 'Remera de algodón 100%, corte clásico.', 15000.00, 5, 'activo'),
(2, 1, 'RM-0018', 'Remera Estampada Urbana', 'Remera con estampa frontal, tela premium.', 17500.00, 5, 'activo'),
(3, 2, 'JN-0031', 'Jean Clásico', 'Jean azul tiro medio, corte recto.', 32000.00, 5, 'activo'),
(4, 3, 'CD-0008', 'Campera Rompeviento', 'Campera liviana, ideal para entretiempo.', 45000.00, 5, 'activo'),
(5, 4, 'BZ-0045', 'Buzo Canguro', 'Buzo de algodón frisado con capucha y bolsillo frontal.', 28000.00, 5, 'activo')
ON DUPLICATE KEY UPDATE `sku` = VALUES(`sku`);

INSERT INTO `variantes` (`id`, `producto_id`, `talle`, `color`, `sku`, `stock`, `activo`) VALUES
(1, 1, 'S', 'Negro', 'REM-RIO-S-NEG', 12, 1),
(2, 1, 'M', 'Negro', 'REM-RIO-M-NEG', 3, 1),
(3, 1, 'L', 'Negro', 'REM-RIO-L-NEG', 0, 1),
(4, 1, 'XL', 'Negro', 'REM-RIO-XL-NEG', 0, 1),
(5, 1, 'S', 'Blanco', 'REM-RIO-S-BLA', 8, 1),
(6, 1, 'M', 'Blanco', 'REM-RIO-M-BLA', 8, 1),
(7, 1, 'L', 'Blanco', 'REM-RIO-L-BLA', 4, 1),
(8, 2, 'S', 'Gris', 'REM-URB-S-GRI', 10, 1),
(9, 2, 'M', 'Gris', 'REM-URB-M-GRI', 10, 1),
(10, 2, 'L', 'Gris', 'REM-URB-L-GRI', 2, 1),
(11, 3, '38', 'Azul', 'JEA-CLA-38-AZU', 5, 1),
(12, 3, '40', 'Azul', 'JEA-CLA-40-AZU', 7, 1),
(13, 3, '42', 'Azul', 'JEA-CLA-42-AZU', 0, 1),
(14, 4, 'M', 'Negro', 'CAM-ROM-M-NEG', 4, 1),
(15, 4, 'L', 'Negro', 'CAM-ROM-L-NEG', 6, 1),
(16, 4, 'M', 'Verde', 'CAM-ROM-M-VER', 2, 1),
(17, 5, 'S', 'Negro', 'BUZ-CAN-S-NEG', 6, 1),
(18, 5, 'M', 'Negro', 'BUZ-CAN-M-NEG', 9, 1),
(19, 5, 'L', 'Negro', 'BUZ-CAN-L-NEG', 1, 1),
(20, 5, 'M', 'Beige', 'BUZ-CAN-M-BEI', 5, 1),
(21, 5, 'L', 'Beige', 'BUZ-CAN-L-BEI', 5, 1),
(22, 5, 'XL', 'Beige', 'BUZ-CAN-XL-BEI', 0, 1)
ON DUPLICATE KEY UPDATE `stock` = VALUES(`stock`);

INSERT INTO `cupones` (`id`, `codigo`, `tipo`, `valor`, `tope_descuento`, `fecha_inicio`, `fecha_fin`, `usos_max`, `monto_minimo`, `un_uso_por_usuario`, `activo`) VALUES
(1, 'BIENVENIDO10', 'porcentaje', 10.00, 15000.00, '2026-01-01', '2026-12-31', 50, 10000.00, 1, 1),
(2, 'ENVIOGRATIS', 'monto', 3000.00, NULL, '2026-01-01', '2026-12-31', 100, 0.00, 1, 1)
ON DUPLICATE KEY UPDATE `tope_descuento` = VALUES(`tope_descuento`);

INSERT INTO `descuentos` (`id`, `nombre`, `tipo`, `valor`, `aplica_a`, `producto_id`, `categoria_id`, `fecha_inicio`, `fecha_fin`, `activo`) VALUES
(1, 'Temporada Remeras -15%', 'porcentaje', 15.00, 'categoria', NULL, 1, '2026-01-01', '2026-12-31', 1)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
