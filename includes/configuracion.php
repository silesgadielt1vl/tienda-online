<?php
require_once __DIR__ . '/helpers.php';

/**
 * Configuración dinámica del sistema (zonas de envío por CP, parámetros generales,
 * motivos de cancelación y reclamo). Respalda las pantallas de Configuración y Checkout.
 */
function &_config_cache(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT clave, valor FROM configuracion')->fetchAll() as $row) {
                $cache[$row['clave']] = $row['valor'];
            }
        } catch (\Throwable $e) {
            // Si aún no existe la tabla, usar defaults
        }
    }
    return $cache;
}

function config_obtener(string $clave, string $default = ''): string
{
    $cache = &_config_cache();
    return $cache[$clave] ?? $default;
}

function config_guardar(string $clave, string $valor): void
{
    db()->prepare(
        'INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    )->execute([$clave, $valor]);
    $cache = &_config_cache();
    $cache[$clave] = $valor;
}

function zonas_envio_listar(bool $soloActivas = false): array
{
    $sql = 'SELECT * FROM zonas_envio';
    if ($soloActivas) {
        $sql .= ' WHERE activa = 1';
    }
    $sql .= ' ORDER BY cp_desde ASC';
    return db()->query($sql)->fetchAll();
}

/**
 * Simulador de envío por código postal (Observaciones del doc + Wireframes pág. 2, 3, 5).
 * Busca el rango [cp_desde, cp_hasta] activo en zonas_envio.
 */
function calcular_envio_detallado(string $cp): array
{
    $cpLimpio = preg_replace('/\D/', '', $cp);
    if ($cpLimpio === '' || strlen($cpLimpio) < 4) {
        return [
            'ok' => false,
            'error' => 'Ingresá un código postal válido (4 dígitos, ej: 1425).',
            'zona' => null,
            'opciones' => [],
        ];
    }
    $cpNum = (int)$cpLimpio;
    $stmt = db()->prepare(
        'SELECT * FROM zonas_envio WHERE activa = 1 AND ? BETWEEN cp_desde AND cp_hasta ORDER BY id ASC LIMIT 1'
    );
    $stmt->execute([$cpNum]);
    $zona = $stmt->fetch();

    if (!$zona) {
        return [
            'ok' => false,
            'error' => 'Todavía no realizamos envíos a este código postal (' . $cpLimpio . ').',
            'zona' => null,
            'opciones' => [],
        ];
    }

    return [
        'ok' => true,
        'error' => null,
        'zona' => $zona,
        'cp' => $cpLimpio,
        'opciones' => [
            'estandar' => [
                'codigo' => 'estandar',
                'nombre' => 'Envío estándar',
                'plazo'  => $zona['plazo_estandar'],
                'costo'  => (float)$zona['tarifa_estandar'],
            ],
            'express' => [
                'codigo' => 'express',
                'nombre' => 'Envío express',
                'plazo'  => $zona['plazo_express'],
                'costo'  => (float)$zona['tarifa_express'],
            ],
        ],
    ];
}

function motivos_cancelacion_listar(bool $soloActivos = true): array
{
    $sql = 'SELECT * FROM motivos_cancelacion' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY orden, id';
    return db()->query($sql)->fetchAll();
}

function motivos_reclamo_listar(bool $soloActivos = true): array
{
    $sql = 'SELECT * FROM motivos_reclamo' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY orden, id';
    return db()->query($sql)->fetchAll();
}
