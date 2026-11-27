<?php
/**
 * Configuración general del sistema.
 * Ajustá estos valores según tu entorno de XAMPP.
 */

// --- Base de datos ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'tienda_online');
define('DB_USER', 'root');
define('DB_PASS', '');        // En XAMPP por defecto el usuario root no tiene contraseña
define('DB_CHARSET', 'utf8mb4');

// --- URL base del sitio (sin barra final) ---
// Si la carpeta del proyecto dentro de htdocs se llama distinto, cambiá esto.
define('BASE_URL', 'http://localhost/tienda-online');

// --- Secreto compartido entre la tienda y el simulador de pagos (HMAC) ---
// Es el "secreto" que ambos lados conocen para firmar/verificar las notificaciones.
define('PASARELA_HMAC_SECRET', 'secreto-compartido-tienda-pasarela-2026');

// --- URL del módulo simulador de pagos ---
define('PASARELA_URL', BASE_URL . '/pago-simulador');

// --- Reglas de negocio configurables ---
define('MINUTOS_RESERVA_STOCK', 30);     // Minutos antes de cancelar un pedido pendiente de pago
define('STOCK_CRITICO_UMBRAL', 5);       // Debajo de este número se considera stock crítico

// --- Correo (ver includes/mailer.php) ---
// En XAMPP, por defecto PHP no tiene un servidor SMTP configurado, así que los
// mails se guardan siempre en la tabla `notificaciones` y además se intenta
// enviar con mail() nativo (que en Windows/XAMPP normalmente no envía nada salvo
// que configures sendmail.ini). Podés revisar el contenido de los mails en el
// panel admin -> Notificaciones, aunque no llegue un correo real.
define('MAIL_FROM', 'no-responder@tutienda.local');
define('MAIL_FROM_NAME', 'TuTienda');

// --- Sesiones ---
ini_set('session.cookie_httponly', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Errores (desactivar display_errors en producción) ---
error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('America/Argentina/Buenos_Aires');
