<?php
declare(strict_types=1);

namespace LightPress\Core;

/**
 * Serviço nativo do protocolo W3C WebSub (PubSubHubbub) para o LightPress.
 * Acumula URLs de feeds pós-commit em memória e dispara ping assíncrono
 * no shutdown após fastcgi_finish_request().
 */
final class WebSubService
{
    public const DEFAULT_HUB_URL = 'https://pubsubhubbub.appspot.com/';

    /** @var array<string, bool> */
    private static array $queuedFeedUrls = [];

    private static bool $shutdownRegistered = false;

    /** @var (callable(string, string, array<int, string>): array{ok: bool, status: int, body: string, error: string})|null */
    private static $httpTransport = null;

    private static ?string $statusFileOverride = null;

    public static function isEnabled(): bool
    {
        return Settings::get('websub_enabled', '1') === '1';
    }

    public static function getHubUrl(): string
    {
        $configured = trim((string)Settings::get('websub_hub_url', self::DEFAULT_HUB_URL));
        if ($configured === '') {
            return self::DEFAULT_HUB_URL;
        }
        return self::isValidHubUrl($configured) ? $configured : self::DEFAULT_HUB_URL;
    }

    public static function isValidHubUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'https' && $scheme !== 'http') {
            return false;
        }
        return SafeHttpClient::isSafeUrl($url, SafeHttpClient::PROFILE_STRICT_PUBLIC);
    }

    /**
     * @param (callable(string, string, array<int, string>): array{ok: bool, status: int, body: string, error: string})|null $transport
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
        self::$queuedFeedUrls = [];
    }

    /**
     * @return list<string>
     */
    public static function getQueuedFeedUrls(): array
    {
        return array_keys(self::$queuedFeedUrls);
    }

    /**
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
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $current
     */
    public static function enqueuePostPublished(array $data, ?array $current = null, bool $isFirstPublish = true): void
    {
        if (!self::isEnabled() || ($data['status'] ?? 'published') !== 'published') {
            return;
        }

        $wasPublished = is_array($current) && (($current['status'] ?? '') === 'published');
        $effectiveFirstPublish = $isFirstPublish || !$wasPublished;
        $newSlug = trim((string)($data['slug'] ?? ''), '/');
        $oldSlug = is_array($current) ? trim((string)($current['slug'] ?? ''), '/') : '';
        $newCategory = trim((string)($data['category'] ?? ''), '/');
        $oldCategory = is_array($current) ? trim((string)($current['category'] ?? ''), '/') : '';

        $slugChanged = $wasPublished && $oldSlug !== '' && $newSlug !== '' && $oldSlug !== $newSlug;
        $categoryChanged = $wasPublished && $oldCategory !== '' && $newCategory !== '' && $oldCategory !== $newCategory;

        if (
            !$effectiveFirstPublish
            && !$slugChanged
            && !$categoryChanged
            && array_key_exists('is_significant_update', $data)
            && empty($data['is_significant_update'])
        ) {
            return;
        }

        $origin = self::resolveSiteOrigin();
        if ($origin === '') {
            return;
        }

        self::enqueueFeedUrl($origin . '/feed.xml');

        if ($newCategory !== '') {
            self::enqueueFeedUrl($origin . '/categoria/' . rawurlencode($newCategory) . '/feed.xml');
        }
        if ($categoryChanged) {
            self::enqueueFeedUrl($origin . '/categoria/' . rawurlencode($oldCategory) . '/feed.xml');
        }
    }

    public static function enqueueFeedUrl(string $feedUrl): void
    {
        $feedUrl = trim($feedUrl);
        if ($feedUrl === '') {
            return;
        }

        self::$queuedFeedUrls[$feedUrl] = true;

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
        if (empty(self::$queuedFeedUrls)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'empty_queue'];
        }

        $feedUrls = array_keys(self::$queuedFeedUrls);
        self::$queuedFeedUrls = [];

        if (!$forceInTest && !empty($GLOBALS['lightpress_testing'])) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'testing_mode'];
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (PHP_SAPI !== 'cli' && function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        return self::publishFeeds($feedUrls);
    }

    /**
     * Constrói o corpo application/x-www-form-urlencoded no padrão W3C WebSub (múltiplos hub.url).
     *
     * @param list<string> $feedUrls
     */
    public static function buildPublishBody(array $feedUrls): string
    {
        $parts = ['hub.mode=publish'];
        foreach ($feedUrls as $url) {
            $parts[] = 'hub.url=' . rawurlencode($url);
        }
        return implode('&', $parts);
    }

    /**
     * @param list<string> $feedUrls
     * @param array<string, mixed>|null $config
     * @return array{ok: bool, status: int, count: int, urls: list<string>, hub: string, error: string, skipped?: bool, reason?: string}
     */
    public static function publishFeeds(array $feedUrls, ?array $config = null): array
    {
        $feedUrls = array_values(array_unique(array_filter(array_map('trim', $feedUrls), static fn(string $u): bool => $u !== '')));
        $hubUrl = self::getHubUrl();

        if (empty($feedUrls)) {
            return [
                'ok' => false,
                'status' => 0,
                'count' => 0,
                'urls' => [],
                'hub' => $hubUrl,
                'error' => 'Nenhuma URL de feed informada.',
            ];
        }

        $origin = self::resolveSiteOrigin($config);
        if (!self::isPublicHost($origin)) {
            $res = [
                'ok' => true,
                'skipped' => true,
                'reason' => 'non_public_host',
                'status' => 0,
                'count' => count($feedUrls),
                'urls' => $feedUrls,
                'hub' => $hubUrl,
                'error' => 'Ping WebSub ignorado: host local ou privado (' . ($origin !== '' ? $origin : 'indefinido') . ').',
            ];
            self::writeStatus($res);
            return $res;
        }

        $body = self::buildPublishBody($feedUrls);
        $headers = [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: LightPress-WebSub/1.0',
        ];

        if (self::$httpTransport !== null) {
            $response = (self::$httpTransport)($hubUrl, $body, $headers);
        } else {
            $response = SafeHttpClient::request(
                $hubUrl,
                [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_TIMEOUT => 3,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_HTTPHEADER => $headers,
                ],
                SafeHttpClient::PROFILE_STRICT_PUBLIC
            );
        }

        $status = (int)($response['status'] ?? 0);
        $isOk = !empty($response['ok']) || ($status >= 200 && $status < 300);
        $res = [
            'ok' => $isOk,
            'status' => $status,
            'count' => count($feedUrls),
            'urls' => $feedUrls,
            'hub' => $hubUrl,
            'error' => $isOk ? '' : (string)($response['error'] ?? ''),
        ];

        if (!$isOk) {
            error_log(sprintf('[WebSub] Falha HTTP %d ao notificar %s: %s', $status, $hubUrl, $res['error']));
        }

        self::writeStatus($res);
        return $res;
    }

    public static function getStatusFilePath(): string
    {
        if (self::$statusFileOverride !== null) {
            return self::$statusFileOverride;
        }
        $storage = $GLOBALS['config']['paths']['storage'] ?? (dirname(__DIR__) . '/storage');
        return rtrim((string)$storage, '/\\') . '/logs/websub-status.json';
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
            'hub' => (string)($result['hub'] ?? self::DEFAULT_HUB_URL),
            'urls' => array_values((array)($result['urls'] ?? [])),
            'error' => (string)($result['error'] ?? ''),
        ];

        $json = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            @file_put_contents($file, $json, LOCK_EX);
        }
    }
}
