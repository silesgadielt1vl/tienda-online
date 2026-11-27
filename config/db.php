<?php
require_once __DIR__ . '/config.php';

/**
 * Devuelve una conexión PDO única (singleton) a MariaDB/MySQL.
 * Usa siempre consultas parametrizadas (ver includes/*) para evitar inyección SQL.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die(
                'No se pudo conectar a la base de datos. Verificá que XAMPP (MySQL) '
                . 'esté iniciado y que la base "tienda_online" exista (importá database/schema.sql). '
                . 'Detalle técnico: ' . htmlspecialchars($e->getMessage())
            );
        }
    }
    return $pdo;
}
