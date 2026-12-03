<?php
declare(strict_types=1);

namespace LightPress\Plugin\IndexNow;

use LightPress\Core\CacheManager;
use LightPress\Core\SafeHttpClient;
use LightPress\Core\Settings;

/**
 * Serviço central do protocolo IndexNow para o LightPress.
 * Acumula URLs em lote pós-commit e envia via SafeHttpClient no shutdown.
 */
final class IndexNowService
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';
    public const MAX_BATCH_SIZE = 10000;

    /** @var array<string, bool> */
    private static array $queuedUrls = [];

    private static bool $shutdownRegistered = false;

    /** @var (callable(string, array<string, mixed>): array{ok: bool, status: int, body: string, error: string})|null */
    private static $httpTransport = null;

    private static ?string $statusFileOverride = null;

    public static function isValidKey(string $key): bool
    {
        return preg_match('/^[a-zA-Z0-9\-]{8,128}$/', $key) === 1;
    }

    public static function generateKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function isEnabled(): bool
    {
        return Settings::get('indexnow_enabled', '0') === '1';
    }

    public static function getKey(): string
    {
        return trim((string)Settings::get('indexnow_key', ''));
    }

    /**
     * @param (callable(string, array<string, mixed>): array{ok: bool, status: int, body: string, error: string})|null $transport
     */
    public static function setHttpTransport(?callable $transport): void
    {
        self::$httpTransport = $transport;
    }

    public static function setStatusFileOverride(?string $path): void
    {
        self::$statusFileOverride = $path;
    }

    public static function resetQueue(): void
    {
        self::$queuedUrls = [];
    }

    /**
     * @return list<string>
     */
    public static function getQueuedUrls(): array
    {
        return array_keys(self::$queuedUrls);
    }

    /**
     * @param array<string, mixed>|null $config
     */
    public static function resolveSiteOrigin(?array $config = null): string
    {
        $cfg = $config ?? ($GLOBALS['config'] ?? []);
        $origin = '';
        if (is_array($cfg) && isset($cfg['app']) && is_array($cfg['app'])) {
            $origin = (string)($cfg['app']['canonical_origin'] ?? $cfg['app']['url'] ?? '');
        }
        $origin = trim($origin);
        if ($origin !== '') {
            return rtrim($origin, '/');
        }

        if (!empty($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            return $scheme . '://' . $_SERVER['HTTP_HOST'];
        }

        return '';
    }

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

    public static function buildPostUrl(string $slug, string $origin): string
    {
        $cleanSlug = trim($slug, '/');
        if ($cleanSlug === '' || $origin === '') {
            return '';
        }
        return rtrim($origin, '/') . '/' . $cleanSlug . '/';
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $current
     */
    public static function enqueuePostPublished(array $data, ?array $current = null): void
    {
        if (!self::isEnabled() || ($data['status'] ?? 'published') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        if ($origin === '') {
            return;
        }

        $newSlug = trim((string)($data['slug'] ?? ''), '/');
        if ($newSlug !== '') {
            self::enqueueUrl(self::buildPostUrl($newSlug, $origin));
        }

        $wasPublished = is_array($current) && (($current['status'] ?? '') === 'published');
        $oldSlug = is_array($current) ? trim((string)($current['slug'] ?? ''), '/') : '';
        if ($wasPublished && $oldSlug !== '' && $oldSlug !== $newSlug) {
            self::enqueueUrl(self::buildPostUrl($oldSlug, $origin));
        }
    }

    /**
     * @param array<string, mixed> $current
     */
    public static function enqueuePostUnpublished(array $current): void
    {
        if (!self::isEnabled() || ($current['status'] ?? '') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        $slug = trim((string)($current['slug'] ?? ''), '/');
        if ($origin !== '' && $slug !== '') {
            self::enqueueUrl(self::buildPostUrl($slug, $origin));
        }
    }

    /**
     * @param array<string, mixed> $targetPost
     */
    public static function enqueuePostDeleted(array $targetPost): void
    {
        if (!self::isEnabled() || ($targetPost['status'] ?? '') !== 'published') {
            return;
        }

        $origin = self::resolveSiteOrigin();
        $slug = trim((string)($targetPost['slug'] ?? ''), '/');
        if ($origin !== '' && $slug !== '') {
            self::enqueueUrl(self::buildPostUrl($slug, $origin));
        }
    }

    public static function enqueueUrl(string $url): void
    {
        $url = trim($url);
        if ($url === '') {
            return;
        }

        self::$queuedUrls[$url] = true;

        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function([self::class, 'flushQueue']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function flushQueue(bool $forceInTest = false): array
    {
        if (empty(self::$queuedUrls)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'empty_queue'];
        }

        $urls = array_keys(self::$queuedUrls);
        self::$queuedUrls = [];

        if (!$forceInTest && !empty($GLOBALS['lightpress_testing'])) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'testing_mode'];
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (PHP_SAPI !== 'cli' && function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        return self::submitUrls($urls);
    }

    /**
     * @param list<string> $urls
     * @param array<string, mixed>|null $config
     * @return array{ok: bool, status: int, count: int, error: string, skipped?: bool, reason?: string}
     */
    public static function submitUrls(array $urls, ?array $config = null): array
    {
        $urls = array_values(array_unique(array_filter(array_map('trim', $urls), static fn(string $u): bool => $u !== '')));
        if (empty($urls)) {
            return ['ok' => false, 'status' => 0, 'count' => 0, 'error' => 'Nenhuma URL válida informada.'];
        }

        $key = self::getKey();
        if (!self::isValidKey($key)) {
            $res = ['ok' => false, 'status' => 0, 'count' => count($urls), 'error' => 'Chave IndexNow ausente ou inválida.'];
            self::writeStatus($res);
            return $res;
        }

        $origin = self::resolveSiteOrigin($config);
        $host = parse_url($origin, PHP_URL_HOST);
        if (!is_string($host) || !self::isPublicHost($origin)) {
            $res = [
                'ok' => true,
                'skipped' => true,
                'reason' => 'non_public_host',
                'status' => 0,
                'count' => count($urls),
                'error' => 'Envio ignorado: host local ou privado (' . ($origin !== '' ? $origin : 'indefinido') . ').',
            ];
            self::writeStatus($res);
            return $res;
        }

        $port = parse_url($origin, PHP_URL_PORT);
        $hostHeader = is_int($port) ? "{$host}:{$port}" : $host;
        $keyLocation = rtrim($origin, '/') . '/' . $key . '.txt';

        $lastResult = ['ok' => true, 'status' => 200, 'count' => count($urls), 'error' => ''];

        foreach (array_chunk($urls, self::MAX_BATCH_SIZE) as $batch) {
            $payload = [
                'host' => $hostHeader,
                'key' => $key,
                'keyLocation' => $keyLocation,
                'urlList' => $batch,
            ];

            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                $lastResult = ['ok' => false, 'status' => 0, 'count' => count($urls), 'error' => 'Falha ao serializar payload JSON.'];
                break;
            }

            if (self::$httpTransport !== null) {
                $response = (self::$httpTransport)(self::ENDPOINT, $payload);
            } else {
                $response = SafeHttpClient::request(
                    self::ENDPOINT,
                    [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => $json,
                        CURLOPT_TIMEOUT => 4,
                        CURLOPT_CONNECTTIMEOUT => 2,
                        CURLOPT_HTTPHEADER => [
                            'Content-Type: application/json; charset=utf-8',
                            'Accept: application/json',
                        ],
                    ],
                    SafeHttpClient::PROFILE_STRICT_PUBLIC
                );
            }

            $status = (int)($response['status'] ?? 0);
            $isOk = !empty($response['ok']) || ($status >= 200 && $status < 300);
            $lastResult = [
                'ok' => $isOk,
                'status' => $status,
                'count' => count($urls),
                'error' => (string)($response['error'] ?? ''),
            ];

            if (!$isOk) {
                error_log(sprintf('[IndexNow] Falha HTTP %d ao enviar %d URL(s): %s', $status, count($batch), $lastResult['error']));
                break;
            }
        }

        self::writeStatus($lastResult);
        return $lastResult;
    }

    /**
     * @param array<string, mixed>|null $config
     */
    public static function purgeKeyCache(string $key, ?string $oldKey = null, ?array $config = null): void
    {
        $urls = [];
        if (self::isValidKey($key)) {
            $urls[] = '/' . $key . '.txt';
        }
        if ($oldKey !== null && $oldKey !== $key && self::isValidKey($oldKey)) {
            $urls[] = '/' . $oldKey . '.txt';
        }
        if (empty($urls)) {
            return;
        }

        try {
            $cfg = $config ?? ($GLOBALS['config'] ?? []);
            if (is_array($cfg) && !empty($cfg)) {
                $cacheManager = new CacheManager($cfg);
                $cacheManager->purgeUrls($urls);
            }
        } catch (\Throwable $e) {
            error_log('[IndexNow] Falha ao purgar cache da chave: ' . $e->getMessage());
        }
    }

    public static function getStatusFilePath(): string
    {
        if (self::$statusFileOverride !== null) {
            return self::$statusFileOverride;
        }
        $storage = $GLOBALS['config']['paths']['storage'] ?? (dirname(__DIR__, 3) . '/storage');
        return rtrim((string)$storage, '/\\') . '/logs/indexnow-status.json';
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function readStatus(): ?array
    {
        $file = self::getStatusFilePath();
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function writeStatus(array $result): void
    {
        $file = self::getStatusFilePath();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $record = [
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'ok' => (bool)($result['ok'] ?? false),
            'skipped' => (bool)($result['skipped'] ?? false),
            'status' => (int)($result['status'] ?? 0),
            'count' => (int)($result['count'] ?? 0),
            'error' => (string)($result['error'] ?? ''),
        ];

        $json = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            @file_put_contents($file, $json, LOCK_EX);
        }
    }
}
