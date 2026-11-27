<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
$pid = (int)($_GET['producto_id'] ?? 0);
redirect(BASE_URL . '/admin/' . ($pid ? 'producto_editar.php?id=' . $pid : 'productos.php'));
