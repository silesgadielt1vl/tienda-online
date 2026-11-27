<?php
require_once __DIR__ . '/includes/auth.php';
logout();
flash_set('info', 'Cerraste sesión.');
redirect(BASE_URL . '/index.php');
