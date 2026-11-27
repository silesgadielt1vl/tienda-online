-- Schema completo para TuTienda (MariaDB / MySQL)
-- Alineado con Documentacion Tienda Online (DER, Plan y Wireframes)

CREATE DATABASE IF NOT EXISTS `tienda_online`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `tienda_online`;

-- 1. Roles y permisos
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(40) NOT NULL UNIQUE,
  `descripcion` VARCHAR(150) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `permisos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `codigo` VARCHAR(60) NOT NULL UNIQUE,
  `nombre` VARCHAR(120) NOT NULL,
  `orden` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `rol_permisos` (
  `rol_id` INT NOT NULL,
  `permiso_id` INT NOT NULL,
  PRIMARY KEY (`rol_id`, `permiso_id`),
  CONSTRAINT `fk_rp_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permiso` FOREIGN KEY (`permiso_id`) REFERENCES `permisos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2. Usuarios y direcciones
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `rol_id` INT NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `telefono` VARCHAR(40) NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `intentos_fallidos` INT NOT NULL DEFAULT 0,
  `bloqueado_hasta` DATETIME NULL,
  `ultimo_acceso` DATETIME NULL,
  `reset_token` VARCHAR(100) NULL,
  `reset_expira` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_usuarios_rol` FOREIGN KEY (`rol_id`) REFERENCES `roles`(`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `direcciones_usuario` (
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
) ENGINE=InnoDB;

-- 3. Categorías, productos, variantes e imágenes
CREATE TABLE IF NOT EXISTS `categorias` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `padre_id` INT NULL,
  `nombre` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL UNIQUE,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT `fk_cat_padre` FOREIGN KEY (`padre_id`) REFERENCES `categorias`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `productos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `categoria_id` INT NULL,
  `sku` VARCHAR(40) NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `descripcion` TEXT NULL,
  `guia_talles` TEXT NULL,
  `cuidados` TEXT NULL,
  `precio` DECIMAL(10,2) NOT NULL,
  `stock_minimo` INT NOT NULL DEFAULT 5,
  `estado` ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_prod_estado` (`estado`),
  INDEX `idx_prod_nombre` (`nombre`),
  INDEX `idx_prod_sku` (`sku`),
  CONSTRAINT `fk_prod_cat` FOREIGN KEY (`categoria_id`) REFERENCES `categorias`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `variantes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `producto_id` INT NOT NULL,
  `talle` VARCHAR(20) NOT NULL,
  `color` VARCHAR(40) NOT NULL,
  `sku` VARCHAR(60) NOT NULL UNIQUE,
  `stock` INT NOT NULL DEFAULT 0,
  `precio_override` DECIMAL(10,2) NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_var_prod` (`producto_id`, `activo`),
  INDEX `idx_var_talle_color` (`talle`, `color`),
  CONSTRAINT `fk_var_prod` FOREIGN KEY (`producto_id`) REFERENCES `productos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `imagenes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `producto_id` INT NOT NULL,
  `color` VARCHAR(40) NULL,
  `url` VARCHAR(255) NOT NULL,
  `orden` INT NOT NULL DEFAULT 0,
  INDEX `idx_img_prod` (`producto_id`),
  CONSTRAINT `fk_img_prod` FOREIGN KEY (`producto_id`) REFERENCES `productos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Carrito persistente
CREATE TABLE IF NOT EXISTS `carritos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id` INT NULL,
  `session_token` VARCHAR(64) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_car_usuario` (`usuario_id`),
  INDEX `idx_car_token` (`session_token`),
  CONSTRAINT `fk_car_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `carrito_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `carrito_id` INT NOT NULL,
  `variante_id` INT NOT NULL,
  `cantidad` INT NOT NULL DEFAULT 1,
  `precio_visto` DECIMAL(10,2) NULL,
  CONSTRAINT `fk_ci_car` FOREIGN KEY (`carrito_id`) REFERENCES `carritos`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ci_var` FOREIGN KEY (`variante_id`) REFERENCES `variantes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Configuración, zonas de envío y catálogos operativos
CREATE TABLE IF NOT EXISTS `configuracion` (
  `clave` VARCHAR(60) PRIMARY KEY,
  `valor` VARCHAR(255) NOT NULL,
  `descripcion` VARCHAR(200) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `zonas_envio` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(100) NOT NULL,
  `cp_desde` INT NOT NULL,
  `cp_hasta` INT NOT NULL,
  `tarifa_estandar` DECIMAL(10,2) NOT NULL,
  `tarifa_express` DECIMAL(10,2) NOT NULL,
  `plazo_estandar` VARCHAR(60) NOT NULL DEFAULT '3-5 días hábiles',
  `plazo_express` VARCHAR(60) NOT NULL DEFAULT '1-2 días hábiles',
  `activa` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `motivos_cancelacion` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(140) NOT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `orden` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `motivos_reclamo` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(140) NOT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `orden` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- 6. Promociones: cupones y descuentos automáticos
CREATE TABLE IF NOT EXISTS `cupones` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `codigo` VARCHAR(40) NOT NULL UNIQUE,
  `tipo` ENUM('porcentaje','monto') NOT NULL,
  `valor` DECIMAL(10,2) NOT NULL,
  `tope_descuento` DECIMAL(10,2) NULL,
  `fecha_inicio` DATE NOT NULL,
  `fecha_fin` DATE NOT NULL,
  `usos_max` INT NOT NULL DEFAULT 1,
  `usos_actuales` INT NOT NULL DEFAULT 0,
  `monto_minimo` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `un_uso_por_usuario` TINYINT(1) NOT NULL DEFAULT 1,
  `activo` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `descuentos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(120) NOT NULL,
  `tipo` ENUM('porcentaje','monto') NOT NULL,
  `valor` DECIMAL(10,2) NOT NULL,
  `tope_descuento` DECIMAL(10,2) NULL,
  `aplica_a` ENUM('producto','categoria') NOT NULL,
  `producto_id` INT NULL,
  `categoria_id` INT NULL,
  `fecha_inicio` DATE NOT NULL,
  `fecha_fin` DATE NOT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  INDEX `idx_desc_fechas` (`fecha_inicio`, `fecha_fin`),
  CONSTRAINT `fk_desc_prod` FOREIGN KEY (`producto_id`) REFERENCES `productos`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_desc_cat` FOREIGN KEY (`categoria_id`) REFERENCES `categorias`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Pedidos, ítems, historial y movimientos de stock
CREATE TABLE IF NOT EXISTS `pedidos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero` VARCHAR(30) NOT NULL UNIQUE,
  `usuario_id` INT NULL,
  `estado` ENUM('pendiente_pago','pagado','preparado','entregado','cancelado') NOT NULL DEFAULT 'pendiente_pago',
  `estado_pago` ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `subtotal` DECIMAL(10,2) NOT NULL,
  `descuento_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cupon_id` INT NULL,
  `cupon_codigo` VARCHAR(40) NULL,
  `cupon_descuento` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `zona_envio_id` INT NULL,
  `tipo_envio` VARCHAR(20) NOT NULL DEFAULT 'estandar',
  `costo_envio` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL,
  `nombre_contacto` VARCHAR(150) NOT NULL,
  `email_contacto` VARCHAR(150) NOT NULL,
  `telefono_contacto` VARCHAR(40) NOT NULL,
  `direccion_entrega` VARCHAR(255) NOT NULL,
  `cp` VARCHAR(15) NOT NULL,
  `localidad` VARCHAR(100) NOT NULL,
  `provincia` VARCHAR(100) NOT NULL,
  `motivo_cancelacion` VARCHAR(255) NULL,
  `cancelacion_origen` VARCHAR(30) NULL,
  `reserva_expira` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_ped_estado` (`estado`),
  INDEX `idx_ped_created` (`created_at`),
  CONSTRAINT `fk_ped_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ped_cupon` FOREIGN KEY (`cupon_id`) REFERENCES `cupones`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `cupon_usos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cupon_id` INT NOT NULL,
  `pedido_id` INT NOT NULL,
  `usuario_id` INT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cu_cupon` FOREIGN KEY (`cupon_id`) REFERENCES `cupones`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pedido_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `producto_id` INT NULL,
  `variante_id` INT NULL,
  `nombre_producto` VARCHAR(160) NOT NULL,
  `sku_snap` VARCHAR(60) NULL,
  `talle` VARCHAR(20) NOT NULL,
  `color` VARCHAR(40) NOT NULL,
  `precio_lista` DECIMAL(10,2) NULL,
  `precio_unitario` DECIMAL(10,2) NOT NULL,
  `cantidad` INT NOT NULL,
  `subtotal` DECIMAL(10,2) NOT NULL,
  CONSTRAINT `fk_pi_ped` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pi_prod` FOREIGN KEY (`producto_id`) REFERENCES `productos`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pi_var` FOREIGN KEY (`variante_id`) REFERENCES `variantes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pedido_historial_estados` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `estado` VARCHAR(30) NOT NULL,
  `usuario_id` INT NULL,
  `origen` VARCHAR(30) NOT NULL DEFAULT 'sistema',
  `comentario` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ph_ped` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `movimientos_stock` (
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
) ENGINE=InnoDB;

-- 8. Pagos y simulador
CREATE TABLE IF NOT EXISTS `pagos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `monto` DECIMAL(10,2) NOT NULL,
  `estado` ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `referencia_externa` VARCHAR(100) NULL,
  `manual` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pago_ped` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pago_eventos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `evento_externo_id` VARCHAR(100) NOT NULL UNIQUE,
  `tipo` VARCHAR(30) NOT NULL,
  `payload_json` TEXT NOT NULL,
  `firma_valida` TINYINT(1) NOT NULL,
  `procesado` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pe_ped` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pago_simulador_estados` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `pedido_numero` VARCHAR(30) NOT NULL UNIQUE,
  `monto` DECIMAL(10,2) NOT NULL,
  `resultado` ENUM('aprobado','rechazado','pendiente') NOT NULL DEFAULT 'pendiente',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 9. Reclamos y conversación
CREATE TABLE IF NOT EXISTS `reclamos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `numero` VARCHAR(30) NULL UNIQUE,
  `pedido_id` INT NOT NULL,
  `pedido_item_id` INT NULL,
  `usuario_id` INT NOT NULL,
  `motivo_id` INT NULL,
  `motivo` VARCHAR(500) NOT NULL,
  `solucion_esperada` VARCHAR(60) NULL,
  `estado` ENUM('abierto','en_proceso','resuelto','rechazado') NOT NULL DEFAULT 'abierto',
  `asignado_a` INT NULL,
  `prioridad` ENUM('baja','normal','alta') NOT NULL DEFAULT 'normal',
  `resolucion` VARCHAR(60) NULL,
  `respuesta_admin` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_rec_ped` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_user` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `reclamo_mensajes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reclamo_id` INT NOT NULL,
  `autor_id` INT NOT NULL,
  `texto` TEXT NOT NULL,
  `interno` TINYINT(1) NOT NULL DEFAULT 0,
  `adjunto` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_rm_rec` FOREIGN KEY (`reclamo_id`) REFERENCES `reclamos`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rm_autor` FOREIGN KEY (`autor_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. Cola desacoplada de notificaciones por mail
CREATE TABLE IF NOT EXISTS `notificaciones` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `tipo` VARCHAR(40) NOT NULL DEFAULT 'general',
  `pedido_id` INT NULL,
  `reclamo_id` INT NULL,
  `usuario_id` INT NULL,
  `para_email` VARCHAR(150) NOT NULL,
  `asunto` VARCHAR(200) NOT NULL,
  `cuerpo` TEXT NOT NULL,
  `estado` ENUM('pendiente','enviado','fallido') NOT NULL DEFAULT 'pendiente',
  `intentos` INT NOT NULL DEFAULT 0,
  `ultimo_error` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `enviado_at` DATETIME NULL,
  INDEX `idx_noti_estado` (`estado`)
) ENGINE=InnoDB;
