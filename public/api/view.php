<?php
declare(strict_types=1);

use LightPress\Core\Database;
use LightPress\Core\Security;

/**
 * Micro-endpoint assíncrono para contabilização de visualizações (views)
 * Rota: POST /api/view/{id} ou /api/view.php?id={id} (para posts)
 *       POST /api/view/page/{id} ou /api/view.php?type=page&id={id} (para páginas institucionais)
 * 
 * Regras estritas:
 * 1. Não inicia sessão e não emite cookies (evita conflitos com cache do Nginx).
 * 2. Retorna sempre Cache-Control: no-store.
 * 3. Validação rigorosa de origem (Sec-Fetch-Site: same-origin, Origin / Referer).
 * 4. Deduplicação atômica transacional de 30 segundos por IP/item via HMAC.
 * 5. Incremento atômico exclusivo na tabela correspondente (`post_stats.views` ou `pages.views`).
 */

// Headers obrigatórios de entrega dinâmica
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

// Apenas método POST é autorizado
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Micro-bootstrap leve e autônomo para alta concorrência (PERF-03)
date_default_timezone_set('UTC');

require_once dirname(__DIR__, 2) . '/core/Database.php';
require_once dirname(__DIR__, 2) . '/core/Security.php';

// Se já houver $config e Database previamente inicializados (ex.: fallback do Router ou suíte de testes)
$alreadyBootstrapped = (isset($GLOBALS['config']) && is_array($GLOBALS['config']))
    || (isset($config) && is_array($config) && !empty($config));

if ($alreadyBootstrapped) {
    /** @var array<string, mixed> $config */
    $config = $GLOBALS['config'] ?? $config;
} else {
    $configFile = dirname(__DIR__, 2) . '/config.php';
    if (!file_exists($configFile)) {
        http_response_code(500);
        echo json_encode(['error' => 'Configuration file missing']);
        exit;
    }
    /** @var array<string, mixed> $config */
    $config = require $configFile;
    $GLOBALS['config'] = $config;

    // Configuração defensiva de exibição e log de erros (alinhada ao bootstrap.php)
    if (empty($config['app']['debug'])) {
        ini_set('display_errors', '0');
    }
    ini_set('log_errors', '1');
    $logDir = ($config['paths']['storage'] ?? (dirname(__DIR__, 2) . '/storage')) . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    if (!empty($config['app']['error_log']) && is_string($config['app']['error_log'])) {
        ini_set('error_log', $config['app']['error_log']);
    } else {
        ini_set('error_log', $logDir . '/error.log');
    }

    // Guarda fail-fast de hmac_secret em ambiente de produção (idêntica ao bootstrap.php)
    if (PHP_SAPI !== 'cli' && ($config['app']['env'] ?? '') === 'production') {
        $hmacSecret = (string)($config['security']['hmac_secret'] ?? '');
        if (empty($hmacSecret) || $hmacSecret === 'ALTERAR_PARA_UMA_CHAVE_ALEATORIA_DE_64_CHARS_EM_PRODUCAO' || strlen($hmacSecret) < 32) {
            http_response_code(500);
            error_log('[LightPress Security] Chave hmac_secret ausente, padrão ou menor que 32 caracteres em ambiente de produção.');
            echo json_encode(['error' => 'Server configuration error']);
            exit;
        }
    }

    // Inicializa a camada de banco de dados apenas no modo standalone
    Database::init($config['database'] ?? []);
}

// 1. Validação de Origem (Prevenção contra requisições cross-site)
$canonicalOrigin = $config['app']['canonical_origin'] ?? 'http://localhost:8080';
if (!Security::validatePublicOrigin($canonicalOrigin)) {
    if (PHP_SAPI !== 'cli') {
        $secFetch = substr((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'none'), 0, 32);
        $hasOrigin = isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '' ? '1' : '0';
        $hasReferer = isset($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER'] !== '' ? '1' : '0';
        $reqUri = substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 120);
        error_log(sprintf(
            '[ViewCounter 403] uri=%s sec_fetch=%s has_origin=%s has_referer=%s',
            $reqUri,
            $secFetch,
            $hasOrigin,
            $hasReferer
        ));
    }
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

// 2. Extração e validação do Tipo e ID
$type = ($_GET['type'] ?? '') === 'page' ? 'page' : 'post';
$targetId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($targetId <= 0 && isset($_SERVER['REQUEST_URI'])) {
    if (preg_match('~/api/view/(?:(page|post)/)?([0-9]+)~', $_SERVER['REQUEST_URI'], $matches)) {
        if (!empty($matches[1]) && $matches[1] === 'page') {
            $type = 'page';
        }
        $targetId = (int)$matches[2];
    }
}

if ($targetId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid Target ID']);
    exit;
}

$nowUtc = gmdate('Y-m-d H:i:s');
$throttleSeconds = (int)($config['security']['rate_limit']['view_throttle_seconds'] ?? 30);
$expiresAt = gmdate('Y-m-d H:i:s', time() + $throttleSeconds);

$ip = Security::getClientIp($config['security']['trusted_proxies'] ?? null);
$secret = (string)($config['security']['hmac_secret'] ?? '');
if (empty($secret)) {
    http_response_code(500);
    echo json_encode(['error' => 'Server configuration error']);
    exit;
}
$ipHash = Security::hashIp($ip, $secret);

try {
    $recorded = Database::transaction(function (\PDO $pdo) use ($type, $targetId, $ipHash, $expiresAt, $nowUtc): bool {
        // IDs negativos no view_dedupe são reservados para páginas institucionais para evitar colisões com IDs de posts
        $dedupeId = ($type === 'page') ? -$targetId : $targetId;

        if ($type === 'page') {
            $page = Database::fetchOne(
                "SELECT id FROM pages WHERE id = ? AND status = 'published' LIMIT 1",
                [$targetId]
            );
            if (!$page) {
                return false;
            }
        } else {
            // Verificar se o artigo existe e está plenamente publicado
            $post = Database::fetchOne(
                "SELECT id FROM posts 
                 WHERE id = ? AND status = 'published' AND published_at IS NOT NULL AND published_at <= ?
                 LIMIT 1",
                [$targetId, $nowUtc]
            );

            if (!$post) {
                return false;
            }
        }

        // Verificar janela de deduplicação ativa com lock pessimista no MySQL (evita race condition sob concorrência)
        $forUpdate = Database::getDriver() === 'mysql' ? ' FOR UPDATE' : '';
        $dedupe = Database::fetchOne(
            "SELECT expires_at FROM view_dedupe WHERE post_id = ? AND ip_hash = ?{$forUpdate}",
            [$dedupeId, $ipHash]
        );

        if ($dedupe && $dedupe['expires_at'] > $nowUtc) {
            // Já visualizado recentemente dentro da janela -> Não incrementa
            if (PHP_SAPI !== 'cli') {
                error_log(sprintf(
                    '[ViewCounter Dedupe] type=%s id=%d hash=%s',
                    $type,
                    $targetId,
                    substr($ipHash, 0, 8)
                ));
            }
            return true;
        }

        // Renovar ou inserir registro de deduplicação (portável MySQL / SQLite)
        if (Database::getDriver() === 'sqlite') {
            Database::query(
                "INSERT INTO view_dedupe (post_id, ip_hash, expires_at)
                 VALUES (?, ?, ?)
                 ON CONFLICT(post_id, ip_hash) DO UPDATE SET expires_at = excluded.expires_at",
                [$dedupeId, $ipHash, $expiresAt]
            );
        } else {
            Database::query(
                "INSERT INTO view_dedupe (post_id, ip_hash, expires_at)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE expires_at = VALUES(expires_at)",
                [$dedupeId, $ipHash, $expiresAt]
            );
        }

        // Incremento atômico direto na tabela correta (UPSERT em post_stats evita falha silenciosa se linha não existir)
        if ($type === 'page') {
            Database::query(
                "UPDATE pages SET views = views + 1 WHERE id = ?",
                [$targetId]
            );
        } else {
            if (Database::getDriver() === 'sqlite') {
                Database::query(
                    "INSERT INTO post_stats (post_id, views) VALUES (?, 1)
                     ON CONFLICT(post_id) DO UPDATE SET views = views + 1",
                    [$targetId]
                );
            } else {
                Database::query(
                    "INSERT INTO post_stats (post_id, views) VALUES (?, 1)
                     ON DUPLICATE KEY UPDATE views = views + 1",
                    [$targetId]
                );
            }
        }

        return true;
    });

    if (!$recorded) {
        if (PHP_SAPI !== 'cli') {
            error_log(sprintf('[ViewCounter 404] type=%s id=%d', $type, $targetId));
        }
        http_response_code(404);
        echo json_encode(['error' => 'Target not found or not published']);
        exit;
    }

    // 204 No Content é a resposta mais eficiente para beacons e fetches em segundo plano
    http_response_code(204);
    exit;

} catch (\Throwable $e) {
    error_log("[ViewCounter Error] " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
    exit;
}
