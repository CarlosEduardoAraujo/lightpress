<?php
declare(strict_types=1);

namespace LightPress\Plugin\GoogleIndexing;

use InvalidArgumentException;
use LightPress\Core\Database;
use LightPress\Core\ObjectCache;
use LightPress\Core\SafeHttpClient;
use LightPress\Core\Settings;
use RuntimeException;
use Throwable;

/**
 * Cliente OAuth 2.0 (Service Account JWT RS256) para a Google Indexing API v3.
 * Implementado 100% em PHP nativo com OpenSSL, zero dependências externas e defesa contra SSRF.
 */
final class GoogleAuthClient
{
    public const SETTINGS_KEY_SA_JSON = 'google_indexing_sa_json';
    public const SCOPE_INDEXING = 'https://www.googleapis.com/auth/indexing';
    public const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /** @var list<string> */
    public const ALLOWED_TOKEN_URIS = [
        'https://oauth2.googleapis.com/token',
        'https://accounts.google.com/o/oauth2/token',
    ];

    public const MAX_JSON_BYTES = 65536;
    public const CACHE_GROUP = 'google_indexing';
    public const TOKEN_EXPIRY_SAFETY_MARGIN = 120;

    /** @var array{fingerprint: string, token: string, expires_at: int}|null */
    private static ?array $memoryToken = null;

    /** @var (callable(string, string): array{ok: bool, status: int, body: string, error: string})|null */
    private static $httpTransport = null;

    /**
     * Injeta um transporte HTTP customizado para testes automatizados.
     *
     * @param (callable(string, string): array{ok: bool, status: int, body: string, error: string})|null $transport
     */
    public static function setHttpTransport(?callable $transport): void
    {
        self::$httpTransport = $transport;
    }

    /**
     * Limpa o cache em memória e em ObjectCache dos tokens OAuth2.
     */
    public static function clearTokenCache(): void
    {
        self::$memoryToken = null;
        ObjectCache::flushGroup(self::CACHE_GROUP);
    }

    /**
     * Indica se a credencial está definida via constante em config.local.php.
     */
    public static function isCredentialsFromConfig(): bool
    {
        if (defined('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON')) {
            $val = constant('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON');
            if (is_string($val) && trim($val) !== '') {
                return true;
            }
        }

        if (defined('GOOGLE_INDEXING_KEY_FILE')) {
            $path = constant('GOOGLE_INDEXING_KEY_FILE');
            if (is_string($path) && trim($path) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Obtém o JSON bruto da credencial priorizando constantes de configuração sobre Settings.
     */
    public static function getRawCredentialsJson(): string
    {
        if (defined('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON')) {
            $val = constant('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON');
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }

        if (defined('GOOGLE_INDEXING_KEY_FILE')) {
            $path = constant('GOOGLE_INDEXING_KEY_FILE');
            if (is_string($path) && trim($path) !== '' && is_file($path) && is_readable($path)) {
                $size = @filesize($path);
                if (is_int($size) && $size > 0 && $size <= self::MAX_JSON_BYTES) {
                    $content = @file_get_contents($path);
                    if (is_string($content) && trim($content) !== '') {
                        return trim($content);
                    }
                }
            }
        }

        return trim((string)Settings::get(self::SETTINGS_KEY_SA_JSON, ''));
    }

    /**
     * Valida estritamente e normaliza o JSON de uma Google Service Account.
     *
     * @return array{
     *   type: string,
     *   project_id: string,
     *   private_key_id: string,
     *   private_key: string,
     *   client_email: string,
     *   token_uri: string
     * }
     * @throws InvalidArgumentException
     */
    public static function validateAndNormalizeCredentials(string $rawJson): array
    {
        $rawJson = trim($rawJson);
        if ($rawJson === '') {
            throw new InvalidArgumentException('O conteúdo JSON da Service Account está vazio.');
        }

        if (strlen($rawJson) > self::MAX_JSON_BYTES) {
            throw new InvalidArgumentException('O arquivo JSON excede o tamanho máximo permitido (64 KB).');
        }

        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('JSON inválido. Verifique se o conteúdo foi colado ou enviado corretamente.');
        }

        $type = trim((string)($decoded['type'] ?? ''));
        if ($type !== 'service_account') {
            throw new InvalidArgumentException('Tipo de credencial inválido. O campo "type" deve ser "service_account".');
        }

        $clientEmail = trim((string)($decoded['client_email'] ?? ''));
        if ($clientEmail === '' || filter_var($clientEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Campo "client_email" ausente ou inválido no JSON da Service Account.');
        }

        $privateKey = trim((string)($decoded['private_key'] ?? ''));
        if ($privateKey === '') {
            throw new InvalidArgumentException('Campo "private_key" ausente no JSON da Service Account.');
        }

        if (!function_exists('openssl_pkey_get_private') || !function_exists('openssl_sign')) {
            throw new InvalidArgumentException('A extensão OpenSSL do PHP é obrigatória para assinar tokens JWT RS256.');
        }

        $keyResource = @openssl_pkey_get_private($privateKey);
        if ($keyResource === false) {
            throw new InvalidArgumentException('A chave privada ("private_key") não é uma chave PEM válida.');
        }

        $keyDetails = @openssl_pkey_get_details($keyResource);
        if (!is_array($keyDetails) || ($keyDetails['type'] ?? -1) !== OPENSSL_KEYTYPE_RSA) {
            throw new InvalidArgumentException('A chave privada da Service Account deve ser uma chave RSA válida.');
        }

        $tokenUri = trim((string)($decoded['token_uri'] ?? self::DEFAULT_TOKEN_URI));
        if ($tokenUri === '') {
            $tokenUri = self::DEFAULT_TOKEN_URI;
        }
        if (!in_array($tokenUri, self::ALLOWED_TOKEN_URIS, true)) {
            throw new InvalidArgumentException('Campo "token_uri" não autorizado. Apenas endpoints oficiais do Google OAuth2 são permitidos.');
        }

        $projectId = trim((string)($decoded['project_id'] ?? ''));
        $privateKeyId = trim((string)($decoded['private_key_id'] ?? ''));

        return [
            'type' => 'service_account',
            'project_id' => $projectId,
            'private_key_id' => $privateKeyId,
            'private_key' => $privateKey,
            'client_email' => $clientEmail,
            'token_uri' => $tokenUri,
        ];
    }

    /**
     * Retorna as credenciais validadas ou null se ausentes/inválidas.
     *
     * @return array{
     *   type: string,
     *   project_id: string,
     *   private_key_id: string,
     *   private_key: string,
     *   client_email: string,
     *   token_uri: string
     * }|null
     */
    public static function getCredentials(): ?array
    {
        $raw = self::getRawCredentialsJson();
        if ($raw === '') {
            return null;
        }

        try {
            return self::validateAndNormalizeCredentials($raw);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Indica se existe uma credencial válida pronta para autenticação.
     */
    public static function hasValidCredentials(): bool
    {
        return self::getCredentials() !== null;
    }

    /**
     * Valida, persiste (cifrada em repouso via Settings::SENSITIVE_KEYS) e limpa o cache de token.
     *
     * @return array{
     *   client_email: string,
     *   project_id: string,
     *   private_key_id_masked: string,
     *   token_uri: string,
     *   source: string,
     *   encrypted: bool
     * }
     */
    public static function saveCredentials(string $rawJson): array
    {
        if (self::isCredentialsFromConfig()) {
            throw new RuntimeException('As credenciais estão travadas via constante em config.local.php.');
        }

        $normalized = self::validateAndNormalizeCredentials($rawJson);
        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            throw new RuntimeException('Falha ao serializar credenciais normalizadas.');
        }

        Settings::set(self::SETTINGS_KEY_SA_JSON, $encoded);
        self::clearTokenCache();

        $meta = self::getPublicMetadata();
        if ($meta === null) {
            throw new RuntimeException('Credenciais salvas, mas não puderam ser verificadas.');
        }

        return $meta;
    }

    /**
     * Remove as credenciais persistidas no banco e limpa o cache de token.
     */
    public static function clearCredentials(): void
    {
        if (!self::isCredentialsFromConfig()) {
            Settings::set(self::SETTINGS_KEY_SA_JSON, '');
        }
        self::clearTokenCache();
    }

    /**
     * Verifica se o valor atualmente persistido na tabela settings está fisicamente cifrado.
     */
    public static function isStoredEncrypted(): bool
    {
        try {
            $raw = Database::fetchValue(
                "SELECT `value` FROM `settings` WHERE `key` = ? LIMIT 1",
                [self::SETTINGS_KEY_SA_JSON]
            );
            return is_string($raw) && str_starts_with($raw, 'enc:');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Retorna apenas metadados públicos seguros da credencial (jamais expõe private_key).
     *
     * @return array{
     *   client_email: string,
     *   project_id: string,
     *   private_key_id_masked: string,
     *   token_uri: string,
     *   source: string,
     *   encrypted: bool
     * }|null
     */
    public static function getPublicMetadata(): ?array
    {
        $creds = self::getCredentials();
        if ($creds === null) {
            return null;
        }

        $keyId = $creds['private_key_id'];
        $maskedKeyId = '';
        if ($keyId !== '') {
            $len = strlen($keyId);
            $maskedKeyId = $len <= 10
                ? str_repeat('•', $len)
                : substr($keyId, 0, 6) . '••••' . substr($keyId, -4);
        }

        $fromConfig = self::isCredentialsFromConfig();

        return [
            'client_email' => $creds['client_email'],
            'project_id' => $creds['project_id'],
            'private_key_id_masked' => $maskedKeyId,
            'token_uri' => $creds['token_uri'],
            'source' => $fromConfig ? 'config' : 'settings',
            'encrypted' => $fromConfig ? false : self::isStoredEncrypted(),
        ];
    }

    /**
     * Codificação Base64URL conforme RFC 7515 (sem padding '=').
     */
    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Gera e assina um JWT RS256 para o fluxo OAuth 2.0 JWT Bearer Grant do Google.
     *
     * @param array{
     *   type: string,
     *   project_id: string,
     *   private_key_id: string,
     *   private_key: string,
     *   client_email: string,
     *   token_uri: string
     * } $credentials
     */
    public static function createSignedJwt(array $credentials, ?int $now = null): string
    {
        $issuedAt = $now ?? time();
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];
        if ($credentials['private_key_id'] !== '') {
            $header['kid'] = $credentials['private_key_id'];
        }

        $claims = [
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE_INDEXING,
            'aud' => $credentials['token_uri'],
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ];

        $headerJson = json_encode($header, JSON_UNESCAPED_SLASHES);
        $claimsJson = json_encode($claims, JSON_UNESCAPED_SLASHES);
        if ($headerJson === false || $claimsJson === false) {
            throw new RuntimeException('Falha ao codificar cabeçalho/claims do JWT.');
        }

        $signingInput = self::base64UrlEncode($headerJson) . '.' . self::base64UrlEncode($claimsJson);

        $keyResource = @openssl_pkey_get_private($credentials['private_key']);
        if ($keyResource === false) {
            throw new RuntimeException('Falha ao carregar chave privada RSA para assinatura JWT.');
        }

        $signature = '';
        $signed = @openssl_sign($signingInput, $signature, $keyResource, OPENSSL_ALGO_SHA256);
        if (!$signed || $signature === '') {
            throw new RuntimeException('Falha ao assinar JWT RS256 com OpenSSL.');
        }

        return $signingInput . '.' . self::base64UrlEncode($signature);
    }

    /**
     * Obtém um access_token OAuth 2.0 válido (utilizando cache em memória/ObjectCache).
     *
     * @return array{ok: bool, token: string, expires_in: int, status: int, error: string}
     */
    public static function getAccessToken(bool $forceRefresh = false): array
    {
        $credentials = self::getCredentials();
        if ($credentials === null) {
            return [
                'ok' => false,
                'token' => '',
                'expires_in' => 0,
                'status' => 0,
                'error' => 'Credenciais da Service Account ausentes ou inválidas.',
            ];
        }

        $fingerprint = hash(
            'sha256',
            $credentials['client_email'] . '|' . $credentials['private_key_id'] . '|' . $credentials['private_key']
        );
        $cacheKey = 'oauth_token_' . substr($fingerprint, 0, 24);
        $now = time();

        if (!$forceRefresh) {
            if (
                self::$memoryToken !== null
                && self::$memoryToken['fingerprint'] === $fingerprint
                && self::$memoryToken['expires_at'] > ($now + 30)
            ) {
                return [
                    'ok' => true,
                    'token' => self::$memoryToken['token'],
                    'expires_in' => max(1, self::$memoryToken['expires_at'] - $now),
                    'status' => 200,
                    'error' => '',
                ];
            }

            $cachedRaw = ObjectCache::get($cacheKey, self::CACHE_GROUP);
            if (is_string($cachedRaw) && $cachedRaw !== '') {
                $decrypted = Settings::decryptValue($cachedRaw);
                $decodedCache = json_decode($decrypted, true);
                if (
                    is_array($decodedCache)
                    && !empty($decodedCache['token'])
                    && is_string($decodedCache['token'])
                    && (int)($decodedCache['expires_at'] ?? 0) > ($now + 30)
                ) {
                    $expiresAt = (int)$decodedCache['expires_at'];
                    self::$memoryToken = [
                        'fingerprint' => $fingerprint,
                        'token' => $decodedCache['token'],
                        'expires_at' => $expiresAt,
                    ];
                    return [
                        'ok' => true,
                        'token' => $decodedCache['token'],
                        'expires_in' => max(1, $expiresAt - $now),
                        'status' => 200,
                        'error' => '',
                    ];
                }
            }
        }

        try {
            $jwt = self::createSignedJwt($credentials, $now);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'token' => '',
                'expires_in' => 0,
                'status' => 0,
                'error' => $e->getMessage(),
            ];
        }

        $postBody = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ], '', '&', PHP_QUERY_RFC3986);

        if (self::$httpTransport !== null) {
            $response = (self::$httpTransport)($credentials['token_uri'], $postBody);
        } else {
            $response = SafeHttpClient::request(
                $credentials['token_uri'],
                [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $postBody,
                    CURLOPT_TIMEOUT => 8,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/x-www-form-urlencoded',
                        'Accept: application/json',
                    ],
                ],
                SafeHttpClient::PROFILE_STRICT_PUBLIC
            );
        }

        $status = (int)$response['status'];
        $body = $response['body'];
        $decoded = json_decode($body, true);

        if ($status < 200 || $status >= 300 || !is_array($decoded) || empty($decoded['access_token']) || !is_string($decoded['access_token'])) {
            $apiErr = '';
            if (is_array($decoded)) {
                $errDesc = trim((string)($decoded['error_description'] ?? ''));
                $errCode = trim((string)($decoded['error'] ?? ''));
                $apiErr = $errDesc !== '' ? $errDesc : $errCode;
            }
            if ($apiErr === '') {
                $apiErr = trim($response['error']);
            }
            if ($apiErr === '') {
                $apiErr = 'Falha ao obter token OAuth2 do Google.';
            }
            return [
                'ok' => false,
                'token' => '',
                'expires_in' => 0,
                'status' => $status,
                'error' => $apiErr,
            ];
        }

        $token = $decoded['access_token'];
        $expiresIn = max(60, (int)($decoded['expires_in'] ?? 3600));
        $ttl = max(60, $expiresIn - self::TOKEN_EXPIRY_SAFETY_MARGIN);
        $expiresAt = $now + $ttl;

        self::$memoryToken = [
            'fingerprint' => $fingerprint,
            'token' => $token,
            'expires_at' => $expiresAt,
        ];

        $cachePayload = json_encode([
            'token' => $token,
            'expires_at' => $expiresAt,
        ], JSON_UNESCAPED_SLASHES);

        if ($cachePayload !== false) {
            try {
                $toStore = Settings::getEncryptionKey() !== null
                    ? Settings::encryptValue($cachePayload)
                    : $cachePayload;
                ObjectCache::set($cacheKey, $toStore, self::CACHE_GROUP, $ttl);
            } catch (Throwable) {
                // Fallback seguro para cache apenas em memória
            }
        }

        return [
            'ok' => true,
            'token' => $token,
            'expires_in' => $expiresIn,
            'status' => $status,
            'error' => '',
        ];
    }

    /**
     * Testa a autenticação OAuth2 real com o Google sem consumir cota diária de URLs.
     *
     * @return array{ok: bool, status: int, expires_in: int, error: string}
     */
    public static function testConnection(): array
    {
        $res = self::getAccessToken(true);
        return [
            'ok' => $res['ok'],
            'status' => $res['status'],
            'expires_in' => $res['expires_in'],
            'error' => $res['error'],
        ];
    }
}
