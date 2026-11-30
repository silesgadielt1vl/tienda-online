<?php
/**
 * Bootstrap del backoffice (sin emitir HTML).
 * Debe incluirse al inicio de cada pantalla de admin antes de validar permisos,
 * procesar formularios POST, exportar CSV o emitir redirecciones.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/pedidos.php';

if (!isset($usuarioAdmin)) {
    $usuarioAdmin = require_role(['administrador', 'operador']);
    pedidos_cancelar_vencidos();
}
$esAdmin = ($usuarioAdmin['rol'] === 'administrador');
