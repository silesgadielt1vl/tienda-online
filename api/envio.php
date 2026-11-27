<?php
require_once __DIR__ . '/../includes/configuracion.php';

header('Content-Type: application/json; charset=utf-8');
$cp = trim($_GET['cp'] ?? '');
echo json_encode(calcular_envio_detallado($cp), JSON_UNESCAPED_UNICODE);
