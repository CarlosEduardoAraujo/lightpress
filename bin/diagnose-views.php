<?php
declare(strict_types=1);

/**
 * LightPress — Diagnóstico Somente-Leitura do Contador de Visualizações (/api/view)
 * Uso: php bin/diagnose-views.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Execução permitida apenas via CLI.\n");
}

$config = require dirname(__DIR__) . '/core/bootstrap.php';

use LightPress\Core\Database;

$nowUtc = gmdate('Y-m-d H:i:s');
$driver = Database::getDriver();

$canonicalOrigin = (string)($config['app']['canonical_origin'] ?? '');
$env = (string)($config['app']['env'] ?? '');
$trustCf = !empty($config['security']['trust_cloudflare_headers']);
$trustedProxies = $config['security']['trusted_proxies'] ?? ['127.0.0.1', '::1'];
$throttleSeconds = (int)($config['security']['rate_limit']['view_throttle_seconds'] ?? 30);
$hmacSecret = (string)($config['security']['hmac_secret'] ?? '');
$hmacOk = $hmacSecret !== ''
    && $hmacSecret !== 'ALTERAR_PARA_UMA_CHAVE_ALEATORIA_DE_64_CHARS_EM_PRODUCAO'
    && strlen($hmacSecret) >= 32;

echo "========================================================\n";
echo "   LightPress — Diagnóstico do Contador de Views\n";
echo "========================================================\n";
echo "Driver DB:               {$driver}\n";
echo "Ambiente:                {$env}\n";
echo "canonical_origin:        {$canonicalOrigin}\n";
echo "trust_cloudflare_headers:" . ($trustCf ? ' true' : ' false') . "\n";
echo "trusted_proxies:         " . implode(', ', array_map('strval', (array)$trustedProxies)) . "\n";
echo "view_throttle_seconds:   {$throttleSeconds}s\n";
echo "hmac_secret válido:      " . ($hmacOk ? 'sim (' . strlen($hmacSecret) . ' chars)' : 'NAO (padrão ou < 32 chars)') . "\n\n";

$totalPublished = (int)Database::fetchValue(
    "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at IS NOT NULL AND published_at <= ?",
    [$nowUtc]
);

$missingStats = (int)Database::fetchValue(
    "SELECT COUNT(*)
     FROM posts p
     LEFT JOIN post_stats s ON s.post_id = p.id
     WHERE p.status = 'published' AND p.published_at IS NOT NULL AND p.published_at <= ? AND s.post_id IS NULL",
    [$nowUtc]
);

$zeroViews = (int)Database::fetchValue(
    "SELECT COUNT(*)
     FROM posts p
     LEFT JOIN post_stats s ON s.post_id = p.id
     WHERE p.status = 'published' AND p.published_at IS NOT NULL AND p.published_at <= ? AND COALESCE(s.views, 0) = 0",
    [$nowUtc]
);

echo "[1] Integridade de posts e post_stats\n";
echo "  - Posts publicados (<= UTC agora): {$totalPublished}\n";
echo "  - Publicados sem linha em post_stats: {$missingStats}\n";
echo "  - Publicados com 0 views: {$zeroViews}\n\n";

if ($zeroViews > 0) {
    $zeroExamples = Database::fetchAll(
        "SELECT p.id, p.slug, p.published_at
         FROM posts p
         LEFT JOIN post_stats s ON s.post_id = p.id
         WHERE p.status = 'published' AND p.published_at IS NOT NULL AND p.published_at <= ? AND COALESCE(s.views, 0) = 0
         ORDER BY p.published_at DESC
         LIMIT 10",
        [$nowUtc]
    );
    echo "  Últimos posts publicados com 0 views:\n";
    foreach ($zeroExamples as $row) {
        echo sprintf("    #%d | %s | %s\n", (int)$row['id'], (string)$row['published_at'], (string)$row['slug']);
    }
    echo "\n";
}

$dedupeTotal = (int)Database::fetchValue("SELECT COUNT(*) FROM view_dedupe");
$dedupeDistinctIps = (int)Database::fetchValue("SELECT COUNT(DISTINCT ip_hash) FROM view_dedupe");
$dedupeActive = (int)Database::fetchValue("SELECT COUNT(*) FROM view_dedupe WHERE expires_at > ?", [$nowUtc]);
$dedupeExpired = $dedupeTotal - $dedupeActive;

echo "[2] Estatísticas de view_dedupe\n";
echo "  - Registros totais:   {$dedupeTotal}\n";
echo "  - IPs distintos:      {$dedupeDistinctIps}\n";
echo "  - Janelas ativas:     {$dedupeActive}\n";
echo "  - Janelas expiradas:  {$dedupeExpired}\n\n";

$topDedupePosts = Database::fetchAll(
    "SELECT d.post_id, COUNT(*) AS dedupe_ips, MAX(d.expires_at) AS last_expires_at,
            p.slug, COALESCE(s.views, 0) AS views
     FROM view_dedupe d
     LEFT JOIN posts p ON p.id = d.post_id
     LEFT JOIN post_stats s ON s.post_id = d.post_id
     WHERE d.post_id > 0
     GROUP BY d.post_id, p.slug, s.views
     ORDER BY last_expires_at DESC
     LIMIT 10"
);

if (!empty($topDedupePosts)) {
    echo "  Últimos posts com entradas em view_dedupe:\n";
    foreach ($topDedupePosts as $row) {
        echo sprintf(
            "    #%d | views=%d | dedupe_ips=%d | ult=%s | %s\n",
            (int)$row['post_id'],
            (int)$row['views'],
            (int)$row['dedupe_ips'],
            (string)$row['last_expires_at'],
            (string)($row['slug'] ?? '(removido)')
        );
    }
}

echo "\n========================================================\n";
