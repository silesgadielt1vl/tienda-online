<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';

/** Registro de un cliente nuevo (RF-04). Devuelve ['ok'=>bool,'error'=>?string] */
function registrar_cliente(string $nombre, string $email, string $password, string $telefono): array
{
    $email = trim(strtolower($email));
    if (strlen($nombre) < 2) {
        return ['ok' => false, 'error' => 'Ingresá tu nombre.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El email no es válido.'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.'];
    }

    $stmt = db()->prepare('SELECT id FROM usuarios WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'Ya existe una cuenta con ese email.'];
    }

    $rolStmt = db()->prepare('SELECT id FROM roles WHERE nombre = "cliente"');
    $rolStmt->execute();
    $rolId = $rolStmt->fetchColumn();

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $ins = db()->prepare(
        'INSERT INTO usuarios (rol_id, nombre, email, password_hash, telefono, activo) VALUES (?, ?, ?, ?, ?, 1)'
    );
    $ins->execute([$rolId, $nombre, $email, $hash, $telefono]);

    return ['ok' => true, 'error' => null, 'usuario_id' => (int)db()->lastInsertId()];
}

/**
 * Login detallado (soporta bloqueo tras 5 intentos fallidos y validación de rol para backoffice).
 * Devuelve ['ok'=>bool, 'error'=>?string, 'user'=>?array]
 */
function intentar_login_detallado(string $email, string $password, bool $soloStaff = false): array
{
    $emailClean = trim(strtolower($email));
    $stmt = db()->prepare(
        'SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.email = ?'
    );
    $stmt->execute([$emailClean]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'error' => 'Credenciales inválidas.', 'user' => null];
    }

    if (!$user['activo']) {
        return ['ok' => false, 'error' => 'Usuario inactivo. Contactá al administrador.', 'user' => null];
    }

    if (!empty($user['bloqueado_hasta']) && strtotime($user['bloqueado_hasta']) > time()) {
        $mins = max(1, (int)ceil((strtotime($user['bloqueado_hasta']) - time()) / 60));
        return ['ok' => false, 'error' => "Cuenta bloqueada temporalmente por intentos fallidos. Reintentá en {$mins} min.", 'user' => null];
    }

    if (!password_verify($password, $user['password_hash'])) {
        $intentos = (int)$user['intentos_fallidos'] + 1;
        if ($intentos >= 5) {
            db()->prepare('UPDATE usuarios SET intentos_fallidos = ?, bloqueado_hasta = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?')
                ->execute([$intentos, $user['id']]);
            return ['ok' => false, 'error' => 'Demasiados intentos fallidos. Tu cuenta quedó bloqueada por 15 minutos.', 'user' => null];
        }
        db()->prepare('UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?')->execute([$intentos, $user['id']]);
        return ['ok' => false, 'error' => 'Credenciales inválidas.', 'user' => null];
    }

    if ($soloStaff && !in_array($user['rol'], ['administrador', 'operador'], true)) {
        return ['ok' => false, 'error' => 'Acceso exclusivo para personal autorizado.', 'user' => null];
    }

    db()->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_acceso = NOW() WHERE id = ?')
        ->execute([$user['id']]);

    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['usuario_id'] = (int)$user['id'];
    return ['ok' => true, 'error' => null, 'user' => $user];
}

/** Login compatible (devuelve true/false) */
function intentar_login(string $email, string $password): bool
{
    $res = intentar_login_detallado($email, $password, false);
    return $res['ok'];
}

function logout(): void
{
    unset($_SESSION['usuario_id']);
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
}

/** Inicia el flujo de "olvidé mi contraseña" (RF-04 / RF-14) */
function iniciar_recuperacion_password(string $email): void
{
    $email = trim(strtolower($email));
    $stmt = db()->prepare('SELECT id FROM usuarios WHERE email = ? AND activo = 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return;
    }

    $token = bin2hex(random_bytes(32));
    $expira = date('Y-m-d H:i:s', time() + 3600);
    $upd = db()->prepare('UPDATE usuarios SET reset_token = ?, reset_expira = ? WHERE id = ?');
    $upd->execute([$token, $expira, $user['id']]);

    mail_recuperacion_password($email, $token);
}

function validar_token_reset(string $token): ?int
{
    $stmt = db()->prepare('SELECT id FROM usuarios WHERE reset_token = ? AND reset_expira >= NOW()');
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    return $user ? (int)$user['id'] : null;
}

function restablecer_password(int $usuario_id, string $nueva_password): array
{
    if (strlen($nueva_password) < 6) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.'];
    }
    $hash = password_hash($nueva_password, PASSWORD_BCRYPT);
    $stmt = db()->prepare('UPDATE usuarios SET password_hash = ?, reset_token = NULL, reset_expira = NULL, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?');
    $stmt->execute([$hash, $usuario_id]);
    return ['ok' => true, 'error' => null];
}
