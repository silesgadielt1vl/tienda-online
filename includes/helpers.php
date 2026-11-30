<?php
require_once __DIR__ . '/../config/db.php';

/** Escapar salida HTML de forma breve */
function h($str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/** Formatear dinero en pesos argentinos */
function money($n): string
{
    return '$ ' . number_format((float)$n, 0, ',', '.');
}

/** Formatear dinero con decimales cuando se requiera precisión */
function money_exact($n): string
{
    $val = (float)$n;
    if (abs($val - round($val)) < 0.01) {
        return '$ ' . number_format($val, 0, ',', '.');
    }
    return '$ ' . number_format($val, 2, ',', '.');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Mensajes flash (para mostrar un aviso tras un redirect) */
function flash_set(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function flash_get(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** --- CSRF --- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(400);
        die('Token de seguridad inválido. Volvé atrás e intentá de nuevo.');
    }
}

/** --- Autenticación / sesión --- */
function current_user(): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }
    static $cache = null;
    if ($cache !== null && (int)$cache['id'] === (int)$_SESSION['usuario_id']) {
        return $cache;
    }
    $stmt = db()->prepare(
        'SELECT u.id, u.rol_id, u.nombre, u.email, u.telefono, u.activo, u.created_at, r.nombre AS rol
         FROM usuarios u JOIN roles r ON r.id = u.rol_id
         WHERE u.id = ? AND u.activo = 1'
    );
    $stmt->execute([$_SESSION['usuario_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['usuario_id']);
        $cache = null;
        return null;
    }
    $cache = $user;
    return $user;
}

function require_login(string $redirect_to = ''): array
{
    $user = current_user();
    if (!$user) {
        $next = $redirect_to ?: ($_SERVER['REQUEST_URI'] ?? '');
        redirect(BASE_URL . '/login.php?next=' . urlencode($next));
    }
    return $user;
}

/** Exige que el usuario tenga uno de los roles indicados (backoffice) */
function require_role(array $roles_permitidos): array
{
    $user = current_user();
    if (!$user) {
        redirect(BASE_URL . '/admin/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? BASE_URL . '/admin/index.php'));
    }
    if (!in_array($user['rol'], $roles_permitidos, true)) {
        http_response_code(403);
        render_403('No tenés permisos para acceder a esta sección del backoffice.');
    }
    return $user;
}

/** Verifica si el usuario actual posee un permiso específico según la matriz rol_permisos */
function tiene_permiso(string $codigo): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if ($user['rol'] === 'administrador') {
        return true;
    }
    static $permCache = [];
    $rolId = (int)$user['rol_id'];
    if (!isset($permCache[$rolId])) {
        $stmt = db()->prepare(
            'SELECT p.codigo FROM rol_permisos rp JOIN permisos p ON p.id = rp.permiso_id WHERE rp.rol_id = ?'
        );
        $stmt->execute([$rolId]);
        $permCache[$rolId] = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return isset($permCache[$rolId][$codigo]);
}

function require_permiso(string $codigo): array
{
    $user = require_role(['administrador', 'operador']);
    if (!tiene_permiso($codigo)) {
        http_response_code(403);
        render_403('Tu rol no tiene habilitado el permiso requerido (' . $codigo . ').');
    }
    return $user;
}

function render_403(string $mensaje): void
{
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Acceso denegado (403) - TuTienda</title>'
       . '<script src="' . BASE_URL . '/assets/js/theme.js?v=20261129c"></script>'
       . '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/style.css?v=20261129c"></head>'
       . '<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;">'
       . '<div class="card" style="max-width:460px;text-align:center;padding:36px;">'
       . '<div style="margin-bottom:12px;color:var(--primary);display:inline-flex;">' . ui_icon('lock', 36) . '</div>'
       . '<h1 style="margin:0 0 8px;">Acceso restringido (403)</h1>'
       . '<p style="color:var(--muted);margin-bottom:20px;">' . h($mensaje) . '</p>'
       . '<a class="btn btn-primario" href="' . BASE_URL . '/admin/index.php">Volver al inicio</a>'
       . '</div></body></html>';
    exit;
}

/** Botón compacto en el header para alternar entre modo claro y modo oscuro */
function render_theme_toggle(): string
{
    return '<button type="button" class="theme-toggle-btn" title="Cambiar a modo oscuro" aria-label="Cambiar modo claro u oscuro" aria-pressed="false">'
         . '<svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
         . '<svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/>'
         . '<line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>'
         . '<line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/>'
         . '<line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>'
         . '</button>';
}

/** Iconos SVG vectoriales nítidos con dimensiones explícitas */
function ui_icon(string $name, int $size = 18): string
{
    $paths = [
        'home'       => '<path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/>',
        'orders'     => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3.3 8.2L12 13l8.7-4.8"/><path d="M12 22V13"/>',
        'payments'   => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
        'claims'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'catalog'    => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'categories' => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
        'inventory'  => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'coupons'    => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.5"/>',
        'clients'    => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'reports'    => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'lock'       => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'mail'       => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.08a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.08a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'store'      => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'edit'       => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'eye'        => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'power'      => '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/>',
        'trash'      => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'user'       => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'pin'        => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'upload'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'alert'      => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    ];
    $inner = $paths[$name] ?? '<circle cx="12" cy="12" r="9"/>';
    return '<svg class="ui-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}

function es_admin(): bool
{
    $u = current_user();
    return $u && $u['rol'] === 'administrador';
}

function es_staff(): bool
{
    $u = current_user();
    return $u && in_array($u['rol'], ['administrador', 'operador'], true);
}

/** Genera un número de pedido público único, ej: TT-000123 */
function generar_numero_pedido(int $pedido_id): string
{
    return 'TT-' . str_pad((string)$pedido_id, 6, '0', STR_PAD_LEFT);
}

/** Genera un número de reclamo único, ej: RC-0007 */
function generar_numero_reclamo(int $reclamo_id): string
{
    return 'RC-' . str_pad((string)$reclamo_id, 4, '0', STR_PAD_LEFT);
}

/** Slug simple para categorías */
function slugify(string $text): string
{
    $text = strtr($text, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
    ]);
    $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    if ($conv !== false) {
        $text = str_replace(["'", '"', '`', '^', '~'], '', $conv);
    }
    $text = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $text));
    return trim($text, '-');
}

/** Mapea nombres de color a código hexadecimal para swatches */
function color_hex(string $color): string
{
    $map = [
        'negro'    => '#111827',
        'blanco'   => '#FFFFFF',
        'gris'     => '#94A3B8',
        'azul'     => '#2563EB',
        'celeste'  => '#60A5FA',
        'rojo'     => '#DC2626',
        'verde'    => '#16A34A',
        'naranja'  => '#EA580C',
        'amarillo' => '#EAB308',
        'beige'    => '#D6C9B8',
        'rosa'     => '#EC4899',
        'violeta'  => '#7C3AED',
        'marron'   => '#78350F',
        'marrón'   => '#78350F',
    ];
    $k = mb_strtolower(trim($color), 'UTF-8');
    return $map[$k] ?? '#64748B';
}

function estado_pedido_label(string $estado): string
{
    return match ($estado) {
        'pendiente_pago' => 'Pendiente de pago',
        'pagado'         => 'Pagado',
        'preparado'      => 'Preparado',
        'entregado'      => 'Entregado',
        'cancelado'      => 'Cancelado',
        default          => ucfirst($estado),
    };
}

function estado_pago_label(string $estado): string
{
    return match ($estado) {
        'pendiente' => 'Pendiente',
        'aprobado'  => 'Aprobado',
        'rechazado' => 'Rechazado',
        default     => ucfirst($estado),
    };
}

function estado_reclamo_label(string $estado): string
{
    return match ($estado) {
        'abierto'    => 'Abierto',
        'en_proceso' => 'En análisis',
        'resuelto'   => 'Resuelto',
        'rechazado'  => 'Rechazado',
        default      => ucfirst($estado),
    };
}
