<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../plugins/google-indexing/google-indexing.php';

use LightPress\Core\Database;
use LightPress\Core\Hook;
use LightPress\Core\PluginManager;
use LightPress\Core\Settings;
use LightPress\Plugin\GoogleIndexing\GoogleAuthClient;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingRepository;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingService;

$GLOBALS['lightpress_testing'] = true;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $message): void
{
    global $passed, $failed;
    if (!$cond) {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$message}\n");
        exit(1);
    }
    $passed++;
    echo "  [PASS] {$message}\n";
}

/**
 * Gera um par de chaves RSA efêmero compatível com Windows e Linux.
 *
 * @return array{private: string, public: string}
 */
function generateTestRsaKeyPair(): array
{
    $cfg = [
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ];

    $tempConf = null;
    $res = @openssl_pkey_new($cfg);
    if ($res === false) {
        $tempConf = sys_get_temp_dir() . '/lp_openssl_test_' . getmypid() . '.cnf';
        file_put_contents($tempConf, "[req]\ndistinguished_name = req_dn\n[req_dn]\n");
        $cfg['config'] = $tempConf;
        $res = @openssl_pkey_new($cfg);
    }

    if ($res === false) {
        if ($tempConf !== null) {
            @unlink($tempConf);
        }
        fwrite(STDERR, "  [FAIL] Não foi possível gerar par de chaves RSA via OpenSSL.\n");
        exit(1);
    }

    $privatePem = '';
    $exportOk = @openssl_pkey_export($res, $privatePem, null, $tempConf !== null ? ['config' => $tempConf] : null);
    $details = @openssl_pkey_get_details($res);

    if ($tempConf !== null) {
        @unlink($tempConf);
    }

    if (!$exportOk || $privatePem === '' || !is_array($details) || empty($details['key'])) {
        fwrite(STDERR, "  [FAIL] Falha ao exportar par de chaves RSA de teste.\n");
        exit(1);
    }

    return [
        'private' => $privatePem,
        'public' => (string)$details['key'],
    ];
}

function base64UrlDecode(string $input): string
{
    $remainder = strlen($input) % 4;
    if ($remainder > 0) {
        $input .= str_repeat('=', 4 - $remainder);
    }
    $decoded = base64_decode(strtr($input, '-_', '+/'), true);
    return is_string($decoded) ? $decoded : '';
}

echo "========================================================\n";
echo "   Testes Unitários: Google Indexing API Plugin\n";
echo "========================================================\n\n";

$prevSettings = [
    'google_indexing_enabled' => Settings::get('google_indexing_enabled', ''),
    'google_indexing_notify_publish' => Settings::get('google_indexing_notify_publish', ''),
    'google_indexing_notify_update' => Settings::get('google_indexing_notify_update', ''),
    'google_indexing_notify_delete' => Settings::get('google_indexing_notify_delete', ''),
    'google_indexing_daily_limit' => Settings::get('google_indexing_daily_limit', ''),
    GoogleAuthClient::SETTINGS_KEY_SA_JSON => Settings::get(GoogleAuthClient::SETTINGS_KEY_SA_JSON, ''),
];
$prevOrigin = $GLOBALS['config']['app']['canonical_origin'] ?? null;
$prevBasePath = $GLOBALS['config']['app']['base_path'] ?? null;
$prevEncKey = $GLOBALS['config']['security']['encryption_key'] ?? null;

GoogleIndexingRepository::ensureTableSchema(true);
$backupLogs = GoogleIndexingRepository::getRecentLogs(200);

try {
    // 1. Descoberta do plugin via PluginManager
    $available = PluginManager::getAvailablePlugins();
    assertTrue(isset($available['google-indexing']), 'PluginManager descobre o plugin google-indexing.');
    assertTrue(!empty($available['google-indexing']['admin_settings']), 'Manifesto declara admin_settings = true.');

    // 2. Validação rigorosa do JSON da Service Account
    $keyPair = generateTestRsaKeyPair();
    $validSaPayload = json_encode([
        'type' => 'service_account',
        'project_id' => 'lightpress-seo-test',
        'private_key_id' => 'abcdef1234567890fedcba',
        'private_key' => $keyPair['private'],
        'client_email' => 'indexer@lightpress-seo-test.iam.gserviceaccount.com',
        'token_uri' => 'https://oauth2.googleapis.com/token',
        'extra_ignored_field' => 'should-be-stripped',
    ], JSON_UNESCAPED_SLASHES);
    assertTrue(is_string($validSaPayload), 'Monta payload JSON válido de Service Account de teste.');

    $normalized = GoogleAuthClient::validateAndNormalizeCredentials((string)$validSaPayload);
    assertTrue($normalized['client_email'] === 'indexer@lightpress-seo-test.iam.gserviceaccount.com', 'Normaliza client_email corretamente.');
    assertTrue(!isset($normalized['extra_ignored_field']), 'Descarta campos extras não necessários.');

    // Casos inválidos (SSRF token_uri, tipo errado, PEM inválido, tamanho > 64KB)
    $invalidCases = [
        'JSON vazio' => '',
        'JSON corrompido' => '{invalido',
        'type incorreto' => json_encode(['type' => 'authorized_user', 'client_email' => 'a@b.com', 'private_key' => $keyPair['private']]),
        'email inválido' => json_encode(['type' => 'service_account', 'client_email' => 'nao-e-email', 'private_key' => $keyPair['private']]),
        'PEM corrompido' => json_encode(['type' => 'service_account', 'client_email' => 'a@b.iam.gserviceaccount.com', 'private_key' => '-----BEGIN PRIVATE KEY-----\ninvalido']),
        'token_uri SSRF' => json_encode(['type' => 'service_account', 'client_email' => 'a@b.iam.gserviceaccount.com', 'private_key' => $keyPair['private'], 'token_uri' => 'http://169.254.169.254/latest/meta-data']),
        'payload > 64KB' => str_repeat(' ', GoogleAuthClient::MAX_JSON_BYTES + 10),
    ];

    foreach ($invalidCases as $label => $badJson) {
        $threw = false;
        try {
            GoogleAuthClient::validateAndNormalizeCredentials((string)$badJson);
        } catch (\InvalidArgumentException) {
            $threw = true;
        }
        assertTrue($threw, "Rejeita credencial inválida: {$label}.");
    }

    // 3. Cifragem em repouso e isolamento da private_key nos metadados públicos
    Settings::init('chave-secreta-de-teste-google-indexing-2026-32bytes');
    $savedMeta = GoogleAuthClient::saveCredentials((string)$validSaPayload);
    $rawDbVal = (string)Database::fetchValue(
        "SELECT `value` FROM `settings` WHERE `key` = ? LIMIT 1",
        [GoogleAuthClient::SETTINGS_KEY_SA_JSON]
    );
    assertTrue(str_starts_with($rawDbVal, 'enc:'), 'Credencial Service Account gravada cifrada em repouso (enc:...) no banco.');
    assertTrue($savedMeta['encrypted'] === true, 'Metadados públicos confirmam cifragem em repouso ativa.');
    assertTrue(!array_key_exists('private_key', $savedMeta), 'Metadados públicos nunca expõem private_key.');
    assertTrue($savedMeta['private_key_id_masked'] === 'abcdef••••dcba', 'private_key_id é mascarado nos metadados públicos.');

    // 4. Assinatura JWT RS256 real + verificação criptográfica + cache OAuth2
    $jwt = GoogleAuthClient::createSignedJwt($normalized, 1700000000);
    $jwtParts = explode('.', $jwt);
    assertTrue(count($jwtParts) === 3, 'JWT RS256 possui 3 segmentos (header.payload.signature).');

    $jwtHeader = json_decode(base64UrlDecode($jwtParts[0]), true);
    $jwtClaims = json_decode(base64UrlDecode($jwtParts[1]), true);
    $jwtSig = base64UrlDecode($jwtParts[2]);
    assertTrue(is_array($jwtHeader) && ($jwtHeader['alg'] ?? '') === 'RS256' && ($jwtHeader['kid'] ?? '') === 'abcdef1234567890fedcba', 'Header JWT inclui alg=RS256 e kid.');
    assertTrue(
        is_array($jwtClaims)
        && ($jwtClaims['iss'] ?? '') === 'indexer@lightpress-seo-test.iam.gserviceaccount.com'
        && ($jwtClaims['scope'] ?? '') === GoogleAuthClient::SCOPE_INDEXING
        && ($jwtClaims['aud'] ?? '') === GoogleAuthClient::DEFAULT_TOKEN_URI
        && ($jwtClaims['exp'] ?? 0) === 1700003600,
        'Claims JWT contêm iss, scope, aud, iat e exp corretos.'
    );
    $verifySig = openssl_verify($jwtParts[0] . '.' . $jwtParts[1], $jwtSig, $keyPair['public'], OPENSSL_ALGO_SHA256);
    assertTrue($verifySig === 1, 'Assinatura criptográfica RS256 validada com sucesso pela chave pública RSA.');

    $oauthCalls = 0;
    GoogleAuthClient::clearTokenCache();
    GoogleAuthClient::setHttpTransport(static function (string $uri, string $postBody) use (&$oauthCalls): array {
        $oauthCalls++;
        parse_str($postBody, $params);
        $hasGrant = ($params['grant_type'] ?? '') === 'urn:ietf:params:oauth:grant-type:jwt-bearer';
        $hasAssertion = !empty($params['assertion']) && count(explode('.', (string)$params['assertion'])) === 3;
        if ($uri !== GoogleAuthClient::DEFAULT_TOKEN_URI || !$hasGrant || !$hasAssertion) {
            return ['ok' => false, 'status' => 400, 'body' => '{"error":"invalid_request"}', 'error' => 'Bad request'];
        }
        return [
            'ok' => true,
            'status' => 200,
            'body' => '{"access_token":"ya29.mock_token_' . $oauthCalls . '","expires_in":3600,"token_type":"Bearer"}',
            'error' => '',
        ];
    });

    $tok1 = GoogleAuthClient::getAccessToken(false);
    $tok2 = GoogleAuthClient::getAccessToken(false);
    assertTrue($tok1['ok'] && $tok1['token'] === 'ya29.mock_token_1', 'Troca JWT por access_token OAuth2 com sucesso.');
    assertTrue($tok2['ok'] && $tok2['token'] === 'ya29.mock_token_1' && $oauthCalls === 1, 'Reutiliza access_token em cache sem nova requisição HTTP.');

    // 5. Filtro de host público e domínio permitido
    assertTrue(!GoogleIndexingService::isPublicHost('http://localhost:8080'), 'Bloqueia host localhost.');
    assertTrue(!GoogleIndexingService::isPublicHost('http://127.0.0.1'), 'Bloqueia loopback 127.0.0.1.');
    assertTrue(!GoogleIndexingService::isPublicHost('https://portal.local'), 'Bloqueia sufixo .local.');
    assertTrue(!GoogleIndexingService::isPublicHost('http://192.168.1.50'), 'Bloqueia IP privado RFC1918.');
    assertTrue(GoogleIndexingService::isPublicHost('https://www.speedracing.com.br'), 'Aceita domínio público válido.');

    $GLOBALS['config']['app']['canonical_origin'] = 'https://www.speedracing.com.br';
    $GLOBALS['config']['app']['base_path'] = '';
    assertTrue(GoogleIndexingService::isUrlAllowedForSite('https://www.speedracing.com.br/f1-gp-brasil/'), 'Aceita URL do mesmo domínio.');
    assertTrue(!GoogleIndexingService::isUrlAllowedForSite('https://outrosite.com/f1-gp-brasil/'), 'Rejeita URL de outro domínio.');

    // 6. Hooks de ciclo de vida (post_published, update toggle, slug rename, post_unpublished, post_deleted)
    Settings::setMany([
        'google_indexing_enabled' => '1',
        'google_indexing_notify_publish' => '1',
        'google_indexing_notify_update' => '0',
        'google_indexing_notify_delete' => '1',
        'google_indexing_daily_limit' => '200',
    ]);
    GoogleIndexingService::resetQueue();

    // Scheduled ignorado
    Hook::doAction('post_published', 201, ['slug' => 'post-agendado', 'status' => 'scheduled'], ['status' => 'draft'], false);
    assertTrue(GoogleIndexingService::getQueuedItems() === [], 'Ignora post agendado (scheduled) no hook post_published.');

    // Edição de post já publicado com notify_update=0 sem alterar slug deve ser ignorada
    Hook::doAction('post_published', 202, ['slug' => 'ja-publicado', 'status' => 'published'], ['slug' => 'ja-publicado', 'status' => 'published'], false);
    assertTrue(GoogleIndexingService::getQueuedItems() === [], 'Respeita toggle notify_update=0 em edições sem mudança de slug.');

    // Primeira publicação deve enfileirar URL_UPDATED
    Hook::doAction('post_published', 203, ['slug' => 'nova-materia', 'status' => 'published'], ['slug' => 'nova-materia', 'status' => 'draft'], true);

    // Renomeação de slug de post já publicado deve enfileirar novo (URL_UPDATED) e antigo (URL_DELETED)
    Hook::doAction('post_published', 204, ['slug' => 'novo-slug', 'status' => 'published'], ['slug' => 'antigo-slug', 'status' => 'published'], false);

    // Despublicação de draft ignorada; de publicado enfileira URL_DELETED
    Hook::doAction('post_unpublished', 205, ['slug' => 'rascunho', 'status' => 'draft'], ['status' => 'draft']);
    Hook::doAction('post_unpublished', 206, ['slug' => 'despublicado', 'status' => 'published'], ['status' => 'draft']);

    // Exclusão de draft ignorada; de publicado enfileira URL_DELETED
    Hook::doAction('post_deleted', 207, ['slug' => 'rascunho-del', 'status' => 'draft']);
    Hook::doAction('post_deleted', 208, ['slug' => 'excluido-pub', 'status' => 'published']);

    $expectedQueue = [
        ['url' => 'https://www.speedracing.com.br/nova-materia/', 'type' => 'URL_UPDATED'],
        ['url' => 'https://www.speedracing.com.br/novo-slug/', 'type' => 'URL_UPDATED'],
        ['url' => 'https://www.speedracing.com.br/antigo-slug/', 'type' => 'URL_DELETED'],
        ['url' => 'https://www.speedracing.com.br/despublicado/', 'type' => 'URL_DELETED'],
        ['url' => 'https://www.speedracing.com.br/excluido-pub/', 'type' => 'URL_DELETED'],
    ];
    assertTrue(GoogleIndexingService::getQueuedItems() === $expectedQueue, 'Enfileira URL_UPDATED e URL_DELETED corretos para todos os hooks de ciclo de vida.');

    // 7. Envio em lote (/batch multipart/mixed) via flushQueue + parsing de respostas mistas e fora de ordem
    GoogleIndexingRepository::clearLogs();
    $capturedBatchCalls = [];
    GoogleIndexingService::setHttpTransport(static function (string $method, string $url, array $headers, string $body) use (&$capturedBatchCalls): array {
        $capturedBatchCalls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        $respBoundary = 'batch_resp_xyz123';
        // Retorna respostas em ordem alterada (item-1 antes de item-0) e com 200, 403 e 429
        $respBody = "--{$respBoundary}\r\n"
            . "Content-Type: application/http\r\n"
            . "Content-ID: <response-item-1>\r\n\r\n"
            . "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n"
            . '{"urlNotificationMetadata":{"url":"https://www.speedracing.com.br/novo-slug/","latestUpdate":{"type":"URL_UPDATED","notifyTime":"2026-12-08T04:00:01Z"}}}' . "\r\n"
            . "--{$respBoundary}\r\n"
            . "Content-Type: application/http\r\n"
            . "Content-ID: <response-item-0>\r\n\r\n"
            . "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n"
            . '{"urlNotificationMetadata":{"url":"https://www.speedracing.com.br/nova-materia/","latestUpdate":{"type":"URL_UPDATED","notifyTime":"2026-12-08T04:00:00Z"}}}' . "\r\n"
            . "--{$respBoundary}\r\n"
            . "Content-Type: application/http\r\n"
            . "Content-ID: <response-item-2>\r\n\r\n"
            . "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n"
            . '{"urlNotificationMetadata":{"url":"https://www.speedracing.com.br/antigo-slug/","latestRemove":{"type":"URL_DELETED","notifyTime":"2026-12-08T04:00:02Z"}}}' . "\r\n"
            . "--{$respBoundary}\r\n"
            . "Content-Type: application/http\r\n"
            . "Content-ID: <response-item-3>\r\n\r\n"
            . "HTTP/1.1 403 Forbidden\r\nContent-Type: application/json\r\n\r\n"
            . '{"error":{"code":403,"message":"Permission denied. Failed to verify the URL ownership."}}' . "\r\n"
            . "--{$respBoundary}\r\n"
            . "Content-Type: application/http\r\n"
            . "Content-ID: <response-item-4>\r\n\r\n"
            . "HTTP/1.1 429 Too Many Requests\r\nContent-Type: application/json\r\n\r\n"
            . '{"error":{"code":429,"message":"Quota exceeded for quota metric Publish requests."}}' . "\r\n"
            . "--{$respBoundary}--\r\n";

        return [
            'ok' => true,
            'status' => 200,
            'body' => $respBody,
            'error' => '',
            'info' => ['content_type' => "multipart/mixed; boundary={$respBoundary}"],
        ];
    });

    $batchRes = GoogleIndexingService::flushQueue(true);
    assertTrue(count($capturedBatchCalls) === 1 && $capturedBatchCalls[0]['url'] === GoogleIndexingService::BATCH_ENDPOINT, 'Usa endpoint oficial /batch multipart/mixed quando há 2+ itens.');
    assertTrue(str_starts_with($capturedBatchCalls[0]['headers']['Content-Type'] ?? '', 'multipart/mixed; boundary='), 'Envia cabeçalho Content-Type multipart/mixed com boundary.');
    assertTrue($batchRes['sent'] === 5 && $batchRes['succeeded'] === 3 && $batchRes['failed'] === 2, 'Parser multipart contabiliza corretamente 3 sucessos e 2 falhas.');
    assertTrue($batchRes['results'][0]['notify_time'] === '2026-12-08T04:00:00Z', 'Mapeia corretamente Content-ID fora de ordem para o item-0.');
    assertTrue($batchRes['results'][2]['notify_time'] === '2026-12-08T04:00:02Z', 'Extrai latestRemove.notifyTime para URL_DELETED.');
    assertTrue(str_contains($batchRes['results'][3]['error'], 'Search Console'), 'Enriquece erro HTTP 403 com instrução de Proprietário no Search Console.');
    assertTrue($batchRes['reason'] === 'quota_exceeded', 'Detecta HTTP 429 no lote e sinaliza quota_exceeded.');

    $statsAfterBatch = GoogleIndexingRepository::getTodayStats();
    assertTrue(
        $statsAfterBatch['total'] === 5
        && $statsAfterBatch['consumed'] === 4
        && $statsAfterBatch['success'] === 3
        && $statsAfterBatch['failed'] === 2
        && $statsAfterBatch['quota_exceeded'] === true,
        'Repositório grava logs e calcula estatísticas diárias corretamente (4 consumidas, excluindo 429).'
    );

    // 8. Envio unitário + retry automático em HTTP 401
    $singleAttempt = 0;
    GoogleIndexingService::setHttpTransport(static function (string $method, string $url, array $headers, string $body) use (&$singleAttempt): array {
        $singleAttempt++;
        if ($singleAttempt === 1) {
            return ['ok' => false, 'status' => 401, 'body' => '{"error":{"message":"Invalid Credentials"}}', 'error' => ''];
        }
        return [
            'ok' => true,
            'status' => 200,
            'body' => '{"urlNotificationMetadata":{"url":"https://www.speedracing.com.br/unitario/","latestUpdate":{"type":"URL_UPDATED","notifyTime":"2026-12-08T04:10:00Z"}}}',
            'error' => '',
        ];
    });

    $singleRes = GoogleIndexingService::submitItems([
        ['url' => 'https://www.speedracing.com.br/unitario/', 'type' => GoogleIndexingService::TYPE_UPDATED],
    ], 'manual');
    assertTrue($singleRes['ok'] && $singleAttempt === 2 && $oauthCalls === 2, 'Envio unitário realiza refresh automático de token OAuth2 em HTTP 401 e conclui com sucesso.');

    // 9. Limite diário local (guardrail)
    Settings::set('google_indexing_daily_limit', '5');
    // Já temos 4 (batch) + 1 (unitario) = 5 consumidos hoje
    $quotaBlocked = GoogleIndexingService::submitItems([
        ['url' => 'https://www.speedracing.com.br/alem-da-cota/', 'type' => GoogleIndexingService::TYPE_UPDATED],
    ], 'manual');
    assertTrue($quotaBlocked['skipped'] === true && $quotaBlocked['reason'] === 'daily_limit_reached', 'Bloqueia envio quando o limite diário local é atingido.');

    // 10. Consulta de metadados (GET /v3/urlNotifications/metadata)
    GoogleIndexingService::setHttpTransport(static function (string $method, string $url, array $headers, string $body): array {
        assertTrue($method === 'GET' && str_starts_with($url, GoogleIndexingService::METADATA_ENDPOINT . '?url='), 'Consulta metadados via GET no endpoint oficial.');
        return [
            'ok' => true,
            'status' => 200,
            'body' => '{"url":"https://www.speedracing.com.br/unitario/","latestUpdate":{"url":"https://www.speedracing.com.br/unitario/","type":"URL_UPDATED","notifyTime":"2026-12-08T04:10:00Z"}}',
            'error' => '',
        ];
    });
    $metaRes = GoogleIndexingService::getUrlMetadata('https://www.speedracing.com.br/unitario/');
    assertTrue($metaRes['ok'] && ($metaRes['latest_update']['notifyTime'] ?? '') === '2026-12-08T04:10:00Z', 'Consulta de metadados retorna latestUpdate corretamente.');

    // 11. Poda por limite máximo de registros e retenção
    GoogleIndexingRepository::pruneLogs(30, 3);
    $afterPrune = GoogleIndexingRepository::getRecentLogs(50);
    assertTrue(count($afterPrune) === 3, 'Poda de histórico mantém estritamente o limite máximo configurado.');

    echo "\n========================================================\n";
    echo "Total de Testes: " . ($passed + $failed) . " | Aprovados: {$passed} | Falhas: {$failed}\n";
    echo ">>> TODOS OS TESTES DO GOOGLE INDEXING API PASSARAM! <<<\n";
} finally {
    GoogleAuthClient::setHttpTransport(null);
    GoogleAuthClient::clearTokenCache();
    GoogleIndexingService::setHttpTransport(null);
    GoogleIndexingService::resetQueue();

    // Restaurar logs originais (se existiam)
    GoogleIndexingRepository::clearLogs();
    if (!empty($backupLogs)) {
        $restored = [];
        foreach (array_reverse($backupLogs) as $row) {
            $restored[] = [
                'url' => (string)($row['url'] ?? ''),
                'action_type' => (string)($row['action_type'] ?? 'URL_UPDATED'),
                'source' => (string)($row['source'] ?? 'auto'),
                'http_status' => (int)($row['http_status'] ?? 0),
                'is_success' => !empty($row['is_success']),
                'error_message' => isset($row['error_message']) ? (string)$row['error_message'] : null,
                'notify_time' => isset($row['notify_time']) ? (string)$row['notify_time'] : null,
                'created_at' => isset($row['created_at']) ? (string)$row['created_at'] : null,
            ];
        }
        GoogleIndexingRepository::recordEntries($restored, false);
    }

    if ($prevOrigin === null) {
        unset($GLOBALS['config']['app']['canonical_origin']);
    } else {
        $GLOBALS['config']['app']['canonical_origin'] = $prevOrigin;
    }

    if ($prevBasePath === null) {
        unset($GLOBALS['config']['app']['base_path']);
    } else {
        $GLOBALS['config']['app']['base_path'] = $prevBasePath;
    }

    Settings::init(is_string($prevEncKey) ? $prevEncKey : null);
    foreach ($prevSettings as $k => $v) {
        Settings::set($k, $v);
    }
}
