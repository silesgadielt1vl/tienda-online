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
       . '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/style.css"></head>'
       . '<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;">'
       . '<div class="card" style="max-width:460px;text-align:center;padding:36px;">'
       . '<div style="font-size:2.4rem;margin-bottom:8px;">🔒</div>'
       . '<h1 style="margin:0 0 8px;">Acceso restringido (403)</h1>'
       . '<p style="color:#64748b;margin-bottom:20px;">' . h($mensaje) . '</p>'
       . '<a class="btn btn-primario" href="' . BASE_URL . '/admin/index.php">Volver al inicio</a>'
       . '</div></body></html>';
    exit;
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
    $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text) ?: $text;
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
