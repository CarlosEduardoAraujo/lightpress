<?php
declare(strict_types=1);

namespace LightPress\Plugin\GoogleIndexing;

use LightPress\Core\SafeHttpClient;
use LightPress\Core\Settings;

/**
 * Serviço central da Google Web Search Indexing API v3 para o LightPress.
 * Acumula notificações pós-commit em memória e envia de forma não-bloqueante no shutdown,
 * suportando envio unitário, envio em lote (/batch multipart/mixed) e consulta de metadados.
 */
final class GoogleIndexingService
{
    public const TYPE_UPDATED = 'URL_UPDATED';
    public const TYPE_DELETED = 'URL_DELETED';

    public const PUBLISH_ENDPOINT = 'https://indexing.googleapis.com/v3/urlNotifications:publish';
    public const BATCH_ENDPOINT = 'https://indexing.googleapis.com/batch';
    public const METADATA_ENDPOINT = 'https://indexing.googleapis.com/v3/urlNotifications/metadata';

    public const MAX_BATCH_SIZE = 100;
    public const DEFAULT_DAILY_LIMIT = 200;

    /** @var array<string, string> Mapa url => actionType (URL_UPDATED|URL_DELETED) */
    private static array $queuedItems = [];

    private static bool $shutdownRegistered = false;

    /**
     * @var (callable(string, string, array<string, string>, string): array{ok: bool, status: int, body: string, error: string, info?: array<string, mixed>})|null
     */
    private static $httpTransport = null;

    /**
     * Injeta um transporte HTTP mockável para testes unitários determinísticos.
     *
     * @param (callable(string, string, array<string, string>, string): array{ok: bool, status: int, body: string, error: string, info?: array<string, mixed>})|null $transport
     */
    public static function setHttpTransport(?callable $transport): void
    {
        self::$httpTransport = $transport;
    }

    public static function isEnabled(): bool
    {
        return Settings::get('google_indexing_enabled', '0') === '1';
    }

    public static function shouldNotifyPublish(): bool
    {
        return Settings::get('google_indexing_notify_publish', '1') === '1';
    }

    public static function shouldNotifyUpdate(): bool
    {
        return Settings::get('google_indexing_notify_update', '1') === '1';
    }

    public static function shouldNotifyDelete(): bool
    {
        return Settings::get('google_indexing_notify_delete', '1') === '1';
    }

    public static function getDailyLimit(): int
    {
        $raw = (int)Settings::get('google_indexing_daily_limit', (string)self::DEFAULT_DAILY_LIMIT);
        return max(1, min(10000, $raw > 0 ? $raw : self::DEFAULT_DAILY_LIMIT));
    }

    public static function isValidActionType(string $type): bool
    {
        return $type === self::TYPE_UPDATED || $type === self::TYPE_DELETED;
    }

    public static function resetQueue(): void
    {
        self::$queuedItems = [];
    }

    /**
     * Retorna os itens atualmente enfileirados em memória.
     *
     * @return list<array{url: string, type: string}>
     */
    public static function getQueuedItems(): array
    {
        $list = [];
        foreach (self::$queuedItems as $url => $type) {
            $list[] = ['url' => $url, 'type' => $type];
        }
        return $list;
    }

    /**
     * Resolve a origem canônica do site (incluindo base_path se configurado).
     *
     * @param array<string, mixed>|null $config
     */
    public static function resolveSiteOrigin(?array $config = null): string
    {
        $cfg = $config ?? ($GLOBALS['config'] ?? []);
        $origin = '';
        $basePath = '';

        if (is_array($cfg) && isset($cfg['app']) && is_array($cfg['app'])) {
            $origin = trim((string)($cfg['app']['canonical_origin'] ?? $cfg['app']['url'] ?? ''));
            $basePath = trim((string)($cfg['app']['base_path'] ?? ''));
        }

        if ($origin === '' && !empty($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $origin = $scheme . '://' . $_SERVER['HTTP_HOST'];
        }

        if ($origin === '') {
            return '';
        }

        $origin = rtrim($origin, '/');
        $cleanBase = trim($basePath, '/');
        if ($cleanBase !== '' && !str_ends_with($origin, '/' . $cleanBase)) {
            $origin .= '/' . $cleanBase;
        }

        return $origin;
    }

    /**
     * Verifica se a origem pertence a um host público válido (bloqueia localhost, .local e RFC1918).
     */
    public static function isPublicHost(string $origin): bool
    {
        $host = parse_url($origin, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return false;
        }

        $lower = strtolower(trim($host, '[]'));
        if ($lower === 'localhost' || $lower === '127.0.0.1' || $lower === '::1') {
            return false;
        }

        foreach (['.local', '.test', '.internal', '.localhost'] as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                return false;
            }
        }

        if (filter_var($lower, FILTER_VALIDATE_IP)) {
            return filter_var($lower, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($lower, '.');
    }

    /**
     * Valida se a URL informada pertence ao mesmo host (e base_path, se houver) configurado no site.
     *
     * @param array<string, mixed>|null $config
     */
    public static function isUrlAllowedForSite(string $url, ?array $config = null): bool
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $targetScheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($targetScheme !== 'http' && $targetScheme !== 'https') {
            return false;
        }

        $origin = self::resolveSiteOrigin($config);
        if ($origin === '') {
            return false;
        }

        $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
        $targetHost = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($originHost === '' || $targetHost !== $originHost) {
            return false;
        }

        $originPath = trim((string)parse_url($origin, PHP_URL_PATH), '/');
        if ($originPath !== '') {
            $targetPath = trim((string)parse_url($url, PHP_URL_PATH), '/');
            if ($targetPath !== $originPath && !str_starts_with($targetPath, $originPath . '/')) {
                return false;
            }
        }

        return true;
    }

    public static function buildPostUrl(string $slug, string $origin): string
    {
        $cleanSlug = trim($slug, '/');
        if ($cleanSlug === '' || $origin === '') {
            return '';
        }
        return rtrim($origin, '/') . '/' . $cleanSlug . '/';
    }

    /**
     * Enfileira notificações ao publicar ou atualizar uma matéria.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $current
     */
    public static function enqueuePostPublished(array $data, ?array $current = null, bool $isFirstPublish = true): void
    {
        if (!self::isEnabled() || ($data['status'] ?? 'published') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        if ($origin === '') {
            return;
        }

        $wasPublished = is_array($current) && (($current['status'] ?? '') === 'published');
        $effectiveFirstPublish = $isFirstPublish || !$wasPublished;

        $newSlug = trim((string)($data['slug'] ?? ''), '/');
        $oldSlug = is_array($current) ? trim((string)($current['slug'] ?? ''), '/') : '';
        $slugChanged = $wasPublished && $oldSlug !== '' && $newSlug !== '' && $oldSlug !== $newSlug;

        $shouldNotifyCurrent = $effectiveFirstPublish
            ? self::shouldNotifyPublish()
            : (self::shouldNotifyUpdate() || $slugChanged);

        if ($shouldNotifyCurrent && $newSlug !== '') {
            self::enqueueUrl(self::buildPostUrl($newSlug, $origin), self::TYPE_UPDATED);
        }

        if ($slugChanged && self::shouldNotifyDelete()) {
            self::enqueueUrl(self::buildPostUrl($oldSlug, $origin), self::TYPE_DELETED);
        }
    }

    /**
     * Enfileira remoção (URL_DELETED) quando uma matéria publicada é despublicada.
     *
     * @param array<string, mixed> $current
     */
    public static function enqueuePostUnpublished(array $current): void
    {
        if (!self::isEnabled() || !self::shouldNotifyDelete() || ($current['status'] ?? '') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        $slug = trim((string)($current['slug'] ?? ''), '/');
        if ($origin !== '' && $slug !== '') {
            self::enqueueUrl(self::buildPostUrl($slug, $origin), self::TYPE_DELETED);
        }
    }

    /**
     * Enfileira remoção (URL_DELETED) quando uma matéria publicada é excluída.
     *
     * @param array<string, mixed> $targetPost
     */
    public static function enqueuePostDeleted(array $targetPost): void
    {
        if (!self::isEnabled() || !self::shouldNotifyDelete() || ($targetPost['status'] ?? '') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        $slug = trim((string)($targetPost['slug'] ?? ''), '/');
        if ($origin !== '' && $slug !== '') {
            self::enqueueUrl(self::buildPostUrl($slug, $origin), self::TYPE_DELETED);
        }
    }

    public static function enqueueUrl(string $url, string $type = self::TYPE_UPDATED): void
    {
        $url = trim($url);
        if ($url === '' || !self::isValidActionType($type)) {
            return;
        }

        self::$queuedItems[$url] = $type;

        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function([self::class, 'flushQueue']);
        }
    }

    /**
     * Despacha a fila acumulada em memória no shutdown sem bloquear a resposta HTTP.
     *
     * @return array<string, mixed>
     */
    public static function flushQueue(bool $forceInTest = false): array
    {
        if (empty(self::$queuedItems)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'empty_queue'];
        }

        $items = self::getQueuedItems();
        self::$queuedItems = [];

        if (!$forceInTest && !empty($GLOBALS['lightpress_testing'])) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'testing_mode'];
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (PHP_SAPI !== 'cli' && function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        return self::submitItems($items, 'auto');
    }

    /**
     * Envia uma ou mais notificações para a Google Indexing API v3.
     * Utiliza endpoint unitário para 1 item e endpoint /batch (multipart/mixed) para 2+ itens.
     *
     * @param list<array{url: string, type: string}> $items
     * @param string $source 'auto' ou 'manual'
     * @param array<string, mixed>|null $config
     * @return array{
     *   ok: bool,
     *   skipped: bool,
     *   reason: string,
     *   status: int,
     *   sent: int,
     *   succeeded: int,
     *   failed: int,
     *   skipped_quota: int,
     *   error: string,
     *   results: list<array{url: string, type: string, status: int, ok: bool, notify_time: ?string, error: string}>
     * }
     */
    public static function submitItems(array $items, string $source = 'auto', ?array $config = null): array
    {
        $normalizedMap = [];
        foreach ($items as $item) {
            $url = trim($item['url']);
            $type = trim($item['type']);
            if ($url !== '' && self::isValidActionType($type)) {
                $normalizedMap[$url] = $type;
            }
        }

        if (empty($normalizedMap)) {
            return [
                'ok' => false,
                'skipped' => false,
                'reason' => 'empty_items',
                'status' => 0,
                'sent' => 0,
                'succeeded' => 0,
                'failed' => 0,
                'skipped_quota' => 0,
                'error' => 'Nenhuma URL válida informada.',
                'results' => [],
            ];
        }

        $normalized = [];
        foreach ($normalizedMap as $url => $type) {
            $normalized[] = ['url' => $url, 'type' => $type];
        }

        $origin = self::resolveSiteOrigin($config);
        if (!self::isPublicHost($origin)) {
            return [
                'ok' => true,
                'skipped' => true,
                'reason' => 'non_public_host',
                'status' => 0,
                'sent' => 0,
                'succeeded' => 0,
                'failed' => 0,
                'skipped_quota' => 0,
                'error' => 'Envio ignorado: host local ou privado (' . ($origin !== '' ? $origin : 'indefinido') . ').',
                'results' => [],
            ];
        }

        if (!GoogleAuthClient::hasValidCredentials()) {
            return [
                'ok' => false,
                'skipped' => false,
                'reason' => 'missing_credentials',
                'status' => 0,
                'sent' => 0,
                'succeeded' => 0,
                'failed' => count($normalized),
                'skipped_quota' => 0,
                'error' => 'Credenciais da Google Service Account não configuradas ou inválidas.',
                'results' => [],
            ];
        }

        $dailyLimit = self::getDailyLimit();
        $consumedToday = GoogleIndexingRepository::countConsumedToday();
        $remaining = max(0, $dailyLimit - $consumedToday);

        if ($remaining <= 0) {
            $msg = sprintf(
                'Limite diário local atingido (%d/%d notificações hoje em UTC).',
                $consumedToday,
                $dailyLimit
            );
            error_log('[GoogleIndexing] ' . $msg);
            return [
                'ok' => false,
                'skipped' => true,
                'reason' => 'daily_limit_reached',
                'status' => 429,
                'sent' => 0,
                'succeeded' => 0,
                'failed' => 0,
                'skipped_quota' => count($normalized),
                'error' => $msg,
                'results' => [],
            ];
        }

        $skippedByQuota = 0;
        if (count($normalized) > $remaining) {
            $skippedByQuota = count($normalized) - $remaining;
            $normalized = array_slice($normalized, 0, $remaining);
        }

        $auth = GoogleAuthClient::getAccessToken(false);
        if (!$auth['ok']) {
            $authError = 'Falha OAuth2: ' . $auth['error'];
            error_log('[GoogleIndexing] ' . $authError);

            $logEntries = [];
            $results = [];
            foreach ($normalized as $it) {
                $results[] = [
                    'url' => $it['url'],
                    'type' => $it['type'],
                    'status' => $auth['status'],
                    'ok' => false,
                    'notify_time' => null,
                    'error' => $authError,
                ];
                $logEntries[] = [
                    'url' => $it['url'],
                    'action_type' => $it['type'],
                    'source' => $source,
                    'http_status' => $auth['status'],
                    'is_success' => false,
                    'error_message' => $authError,
                    'notify_time' => null,
                ];
            }
            GoogleIndexingRepository::recordEntries($logEntries);

            return [
                'ok' => false,
                'skipped' => false,
                'reason' => 'oauth_error',
                'status' => $auth['status'],
                'sent' => count($normalized),
                'succeeded' => 0,
                'failed' => count($normalized),
                'skipped_quota' => $skippedByQuota,
                'error' => $authError,
                'results' => $results,
            ];
        }

        $accessToken = $auth['token'];
        $allResults = [];
        $quotaHit = false;
        $tokenRetried = false;

        if (count($normalized) === 1) {
            $item = $normalized[0];
            $singleRes = self::sendSingleRequest($item['url'], $item['type'], $accessToken);
            if ($singleRes['status'] === 401) {
                $reAuth = GoogleAuthClient::getAccessToken(true);
                if ($reAuth['ok']) {
                    $accessToken = $reAuth['token'];
                    $singleRes = self::sendSingleRequest($item['url'], $item['type'], $accessToken);
                }
            }
            $allResults[] = $singleRes;
            if ($singleRes['status'] === 429) {
                $quotaHit = true;
            }
        } else {
            foreach (array_chunk($normalized, self::MAX_BATCH_SIZE) as $chunk) {
                if ($quotaHit) {
                    $skippedByQuota += count($chunk);
                    continue;
                }

                $batchResults = self::sendBatchRequest($chunk, $accessToken);
                $hasTop401 = !empty($batchResults) && $batchResults[0]['status'] === 401 && count(array_unique(array_column($batchResults, 'status'))) === 1;
                if ($hasTop401 && !$tokenRetried) {
                    $tokenRetried = true;
                    $reAuth = GoogleAuthClient::getAccessToken(true);
                    if ($reAuth['ok']) {
                        $accessToken = $reAuth['token'];
                        $batchResults = self::sendBatchRequest($chunk, $accessToken);
                    }
                }

                foreach ($batchResults as $res) {
                    $allResults[] = $res;
                    if ($res['status'] === 429) {
                        $quotaHit = true;
                    }
                }
            }
        }

        $succeeded = 0;
        $failed = 0;
        $lastStatus = 0;
        $firstError = '';
        $logEntries = [];

        foreach ($allResults as $r) {
            $lastStatus = $r['status'];
            if ($r['ok']) {
                $succeeded++;
            } else {
                $failed++;
                if ($firstError === '' && $r['error'] !== '') {
                    $firstError = $r['error'];
                }
            }

            $logEntries[] = [
                'url' => $r['url'],
                'action_type' => $r['type'],
                'source' => $source,
                'http_status' => $r['status'],
                'is_success' => $r['ok'],
                'error_message' => $r['ok'] ? null : $r['error'],
                'notify_time' => $r['notify_time'],
            ];
        }

        GoogleIndexingRepository::recordEntries($logEntries);

        if ($failed > 0) {
            error_log(sprintf(
                '[GoogleIndexing] %d sucesso(s), %d falha(s) no envio (%s). Último erro: %s',
                $succeeded,
                $failed,
                $source,
                $firstError
            ));
        }

        return [
            'ok' => $failed === 0 && $succeeded > 0,
            'skipped' => false,
            'reason' => $quotaHit ? 'quota_exceeded' : ($failed === 0 ? 'ok' : 'partial_or_failed'),
            'status' => $lastStatus,
            'sent' => count($allResults),
            'succeeded' => $succeeded,
            'failed' => $failed,
            'skipped_quota' => $skippedByQuota,
            'error' => $firstError,
            'results' => $allResults,
        ];
    }

    /**
     * Consulta os últimos metadados de notificação registrados pelo Google para uma URL.
     *
     * @param array<string, mixed>|null $config
     * @return array{
     *   ok: bool,
     *   status: int,
     *   url: string,
     *   latest_update: ?array{url: string, type: string, notifyTime: string},
     *   latest_remove: ?array{url: string, type: string, notifyTime: string},
     *   error: string
     * }
     */
    public static function getUrlMetadata(string $url, ?array $config = null): array
    {
        $url = trim($url);
        if (!self::isUrlAllowedForSite($url, $config)) {
            return [
                'ok' => false,
                'status' => 0,
                'url' => $url,
                'latest_update' => null,
                'latest_remove' => null,
                'error' => 'A URL informada deve ser válida e pertencer ao domínio configurado no site.',
            ];
        }

        $auth = GoogleAuthClient::getAccessToken(false);
        if (!$auth['ok']) {
            return [
                'ok' => false,
                'status' => $auth['status'],
                'url' => $url,
                'latest_update' => null,
                'latest_remove' => null,
                'error' => 'Falha OAuth2: ' . $auth['error'],
            ];
        }

        $endpoint = self::METADATA_ENDPOINT . '?url=' . rawurlencode($url);
        $response = self::performHttpRequest('GET', $endpoint, [
            'Authorization' => 'Bearer ' . $auth['token'],
            'Accept' => 'application/json',
        ], '');

        if ($response['status'] === 401) {
            $reAuth = GoogleAuthClient::getAccessToken(true);
            if ($reAuth['ok']) {
                $response = self::performHttpRequest('GET', $endpoint, [
                    'Authorization' => 'Bearer ' . $reAuth['token'],
                    'Accept' => 'application/json',
                ], '');
            }
        }

        $status = $response['status'];
        $decoded = json_decode($response['body'], true);

        if ($status >= 200 && $status < 300 && is_array($decoded)) {
            return [
                'ok' => true,
                'status' => $status,
                'url' => (string)($decoded['url'] ?? $url),
                'latest_update' => self::extractNotificationItem($decoded['latestUpdate'] ?? null),
                'latest_remove' => self::extractNotificationItem($decoded['latestRemove'] ?? null),
                'error' => '',
            ];
        }

        $err = self::extractApiError($decoded, $status, $response['error']);
        if ($status === 404) {
            $err = 'Nenhuma notificação anterior encontrada no Google Indexing API para esta URL (HTTP 404).';
        }

        return [
            'ok' => false,
            'status' => $status,
            'url' => $url,
            'latest_update' => null,
            'latest_remove' => null,
            'error' => $err,
        ];
    }

    /**
     * Envia uma única URL para /v3/urlNotifications:publish.
     *
     * @return array{url: string, type: string, status: int, ok: bool, notify_time: ?string, error: string}
     */
    private static function sendSingleRequest(string $url, string $type, string $accessToken): array
    {
        $json = json_encode(['url' => $url, 'type' => $type], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return [
                'url' => $url,
                'type' => $type,
                'status' => 0,
                'ok' => false,
                'notify_time' => null,
                'error' => 'Falha ao serializar payload JSON.',
            ];
        }

        $response = self::performHttpRequest('POST', self::PUBLISH_ENDPOINT, [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => 'application/json; charset=utf-8',
            'Accept' => 'application/json',
        ], $json);

        $status = $response['status'];
        $decoded = json_decode($response['body'], true);
        $isOk = $status >= 200 && $status < 300;

        $notifyTime = null;
        if ($isOk && is_array($decoded)) {
            $meta = $decoded['urlNotificationMetadata'] ?? $decoded;
            if (is_array($meta)) {
                $slot = ($type === self::TYPE_DELETED)
                    ? ($meta['latestRemove'] ?? $meta['latestUpdate'] ?? null)
                    : ($meta['latestUpdate'] ?? $meta['latestRemove'] ?? null);
                if (is_array($slot) && !empty($slot['notifyTime']) && is_string($slot['notifyTime'])) {
                    $notifyTime = $slot['notifyTime'];
                }
            }
        }

        return [
            'url' => $url,
            'type' => $type,
            'status' => $status,
            'ok' => $isOk,
            'notify_time' => $notifyTime,
            'error' => $isOk ? '' : self::extractApiError($decoded, $status, $response['error']),
        ];
    }

    /**
     * Envia até 100 URLs em uma única requisição multipart/mixed para /batch.
     *
     * @param list<array{url: string, type: string}> $batchItems
     * @return list<array{url: string, type: string, status: int, ok: bool, notify_time: ?string, error: string}>
     */
    private static function sendBatchRequest(array $batchItems, string $accessToken): array
    {
        $boundary = 'lp_google_batch_' . bin2hex(random_bytes(12));
        $bodyParts = [];

        foreach ($batchItems as $index => $item) {
            $itemJson = json_encode([
                'url' => $item['url'],
                'type' => $item['type'],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($itemJson === false) {
                $itemJson = '{}';
            }

            $bodyParts[] = "--{$boundary}\r\n"
                . "Content-Type: application/http\r\n"
                . "Content-Transfer-Encoding: binary\r\n"
                . "Content-ID: <item-{$index}>\r\n"
                . "\r\n"
                . "POST /v3/urlNotifications:publish HTTP/1.1\r\n"
                . "Content-Type: application/json\r\n"
                . "Accept: application/json\r\n"
                . "\r\n"
                . $itemJson . "\r\n";
        }

        $multipartBody = implode('', $bodyParts) . "--{$boundary}--\r\n";

        $response = self::performHttpRequest('POST', self::BATCH_ENDPOINT, [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => "multipart/mixed; boundary={$boundary}",
            'Accept' => 'multipart/mixed',
        ], $multipartBody);

        $topStatus = $response['status'];
        if ($topStatus < 200 || $topStatus >= 300) {
            $decodedTop = json_decode($response['body'], true);
            $topErr = self::extractApiError($decodedTop, $topStatus, $response['error']);
            $failedResults = [];
            foreach ($batchItems as $item) {
                $failedResults[] = [
                    'url' => $item['url'],
                    'type' => $item['type'],
                    'status' => $topStatus,
                    'ok' => false,
                    'notify_time' => null,
                    'error' => $topErr,
                ];
            }
            return $failedResults;
        }

        $contentType = is_string($response['info']['content_type'] ?? null)
            ? (string)$response['info']['content_type']
            : null;

        return self::parseBatchResponse($response['body'], $contentType, $batchItems);
    }

    /**
     * Faz o parsing da resposta multipart/mixed retornada pelo endpoint /batch do Google.
     *
     * @param list<array{url: string, type: string}> $batchItems
     * @return list<array{url: string, type: string, status: int, ok: bool, notify_time: ?string, error: string}>
     */
    public static function parseBatchResponse(string $responseBody, ?string $contentType, array $batchItems): array
    {
        $boundary = null;
        if ($contentType !== null && preg_match('/boundary="?([^";\s]+)"?/i', $contentType, $m) === 1) {
            $boundary = $m[1];
        }

        if ($boundary === null && preg_match('/^--([^\r\n]+)/m', ltrim($responseBody), $m) === 1) {
            $boundary = trim($m[1]);
        }

        $mapped = [];
        if ($boundary !== null && $boundary !== '') {
            $rawParts = explode('--' . $boundary, $responseBody);
            $seqIndex = 0;

            foreach ($rawParts as $part) {
                $trimmed = trim($part);
                if ($trimmed === '' || $trimmed === '--') {
                    continue;
                }

                $outerSplit = preg_split("/\r?\n\r?\n/", ltrim($part), 2);
                if (!is_array($outerSplit) || count($outerSplit) < 2) {
                    continue;
                }

                $outerHeaders = $outerSplit[0];
                $innerHttp = ltrim($outerSplit[1]);

                $itemIndex = $seqIndex;
                if (preg_match('/Content-ID:\s*<?(?:response-)?item-(\d+)>?/i', $outerHeaders, $cidMatch) === 1) {
                    $itemIndex = (int)$cidMatch[1];
                }
                $seqIndex++;

                if (!isset($batchItems[$itemIndex])) {
                    continue;
                }

                $item = $batchItems[$itemIndex];
                $innerSplit = preg_split("/\r?\n\r?\n/", $innerHttp, 2);
                $innerHeaders = is_array($innerSplit) ? ($innerSplit[0] ?? '') : $innerHttp;
                $innerBody = (is_array($innerSplit) && isset($innerSplit[1])) ? trim($innerSplit[1]) : '';

                $partStatus = 0;
                if (preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})/i', trim($innerHeaders), $statusMatch) === 1) {
                    $partStatus = (int)$statusMatch[1];
                }

                $decoded = json_decode($innerBody, true);
                $isOk = $partStatus >= 200 && $partStatus < 300;
                $notifyTime = null;

                if ($isOk && is_array($decoded)) {
                    $meta = $decoded['urlNotificationMetadata'] ?? $decoded;
                    if (is_array($meta)) {
                        $slot = ($item['type'] === self::TYPE_DELETED)
                            ? ($meta['latestRemove'] ?? $meta['latestUpdate'] ?? null)
                            : ($meta['latestUpdate'] ?? $meta['latestRemove'] ?? null);
                        if (is_array($slot) && !empty($slot['notifyTime']) && is_string($slot['notifyTime'])) {
                            $notifyTime = $slot['notifyTime'];
                        }
                    }
                }

                $mapped[$itemIndex] = [
                    'url' => $item['url'],
                    'type' => $item['type'],
                    'status' => $partStatus,
                    'ok' => $isOk,
                    'notify_time' => $notifyTime,
                    'error' => $isOk ? '' : self::extractApiError($decoded, $partStatus, ''),
                ];
            }
        }

        $ordered = [];
        foreach ($batchItems as $idx => $item) {
            if (isset($mapped[$idx])) {
                $ordered[] = $mapped[$idx];
            } else {
                $ordered[] = [
                    'url' => $item['url'],
                    'type' => $item['type'],
                    'status' => 0,
                    'ok' => false,
                    'notify_time' => null,
                    'error' => 'Resposta do item não encontrada no lote multipart retornado pelo Google.',
                ];
            }
        }

        return $ordered;
    }

    /**
     * Executa requisição HTTP via transporte mockado ou SafeHttpClient::PROFILE_STRICT_PUBLIC.
     *
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string, error: string, info: array<string, mixed>}
     */
    private static function performHttpRequest(string $method, string $url, array $headers, string $body): array
    {
        if (self::$httpTransport !== null) {
            $res = (self::$httpTransport)($method, $url, $headers, $body);
            return [
                'ok' => $res['ok'],
                'status' => $res['status'],
                'body' => $res['body'],
                'error' => $res['error'],
                'info' => is_array($res['info'] ?? null) ? $res['info'] : [],
            ];
        }

        $headerLines = [];
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }

        $curlOpts = [
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => $headerLines,
        ];

        if ($method === 'POST') {
            $curlOpts[CURLOPT_POST] = true;
            $curlOpts[CURLOPT_POSTFIELDS] = $body;
        } else {
            $curlOpts[CURLOPT_HTTPGET] = true;
        }

        return SafeHttpClient::request($url, $curlOpts, SafeHttpClient::PROFILE_STRICT_PUBLIC);
    }

    /**
     * @param mixed $slot
     * @return array{url: string, type: string, notifyTime: string}|null
     */
    private static function extractNotificationItem(mixed $slot): ?array
    {
        if (!is_array($slot)) {
            return null;
        }

        $notifyTime = trim((string)($slot['notifyTime'] ?? ''));
        $type = trim((string)($slot['type'] ?? ''));
        $url = trim((string)($slot['url'] ?? ''));

        if ($notifyTime === '' && $type === '') {
            return null;
        }

        return [
            'url' => $url,
            'type' => $type,
            'notifyTime' => $notifyTime,
        ];
    }

    /**
     * Formata diagnósticos acionáveis para erros da Google Indexing API.
     *
     * @param mixed $decoded
     */
    private static function extractApiError(mixed $decoded, int $status, string $transportError): string
    {
        $apiMsg = '';
        if (is_array($decoded)) {
            if (isset($decoded['error']) && is_array($decoded['error'])) {
                $apiMsg = trim((string)($decoded['error']['message'] ?? ''));
            } elseif (isset($decoded['error_description']) && is_string($decoded['error_description'])) {
                $apiMsg = trim($decoded['error_description']);
            }
        }

        if ($apiMsg === '') {
            $apiMsg = trim($transportError);
        }

        if ($status === 403) {
            $hint = 'Verifique se o e-mail da Service Account foi adicionado como Proprietário (Owner) no Google Search Console e se a Web Search Indexing API está ativada no Google Cloud.';
            return $apiMsg !== '' ? "{$apiMsg} — {$hint}" : $hint;
        }

        if ($status === 429) {
            return $apiMsg !== ''
                ? "Cota diária/taxa atingida (HTTP 429): {$apiMsg}"
                : 'Cota diária ou limite de taxa da Google Indexing API atingido (HTTP 429).';
        }

        if ($status === 401) {
            return $apiMsg !== ''
                ? "Falha de autenticação OAuth2 (HTTP 401): {$apiMsg}"
                : 'Falha de autenticação OAuth2 com o Google (HTTP 401). Verifique as credenciais da Service Account.';
        }

        if ($apiMsg !== '') {
            return $apiMsg;
        }

        return $status > 0
            ? "Erro HTTP {$status} retornado pela Google Indexing API."
            : 'Falha de comunicação com a Google Indexing API.';
    }
}
