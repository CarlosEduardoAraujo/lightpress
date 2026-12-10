<?php
declare(strict_types=1);

namespace LightPress\Core;

/**
 * Utilitários de Segurança Defensiva (Security by Design)
 * 
 * Centraliza proteções contra OWASP Top 10: XSS, CSRF, validação de origem,
 * hash seguro de senhas com Argon2id, hardening de sessão e HMAC de privacidade.
 */
class Security
{
    /**
     * Hash Argon2id pré-computado e estático para mitigação de timing side-channels no login.
     * Mesmos parâmetros de custo de hashPassword() (m=65536, t=4, p=1).
     */
    public const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$YzAwbndIVFBvM2lzYnREeA$e7jd5wF6lCaWO2ZLQT3PbHe20QzoScofWPzmhT7ancI';

    /**
     * Obtém com segurança uma string de um array de entrada ($_GET, $_POST, etc.),
     * prevenindo fatal TypeError em modo declare(strict_types=1) caso o cliente envie um array.
     * Aplica trim() por padrão.
     *
     * @param array<string, mixed> $source Array de entrada
     * @param string $key Chave desejada
     * @param string $default Valor padrão caso ausente ou inválido
     */
    public static function getSafeString(array $source, string $key, string $default = ''): string
    {
        $val = $source[$key] ?? $default;
        return is_string($val) ? trim($val) : $default;
    }

    /**
     * Obtém com segurança uma senha de um array de entrada ($_POST),
     * prevenindo TypeError caso o cliente envie um array, mas SEM aplicar trim()
     * para preservar senhas legítimas que possuam espaços no início ou fim.
     *
     * @param array<string, mixed> $source Array de entrada
     * @param string $key Chave do campo de senha
     */
    public static function getSafePassword(array $source, string $key): string
    {
        $val = $source[$key] ?? '';
        return is_string($val) ? $val : '';
    }
    /**
     * Escape seguro contra XSS para saídas contextuais em templates HTML.
     * Por padrão, $doubleEncode = false previne multi-escape em URLs e saídas já tratadas.
     * Passe $doubleEncode = true para contextos como <textarea> contendo código HTML fonte.
     */
    public static function e(?string $value, bool $doubleEncode = false): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', $doubleEncode);
    }

    /**
     * Escapa caracteres curinga SQL (LIKE injection: %, _ e \) para consultas seguras.
     */
    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /**
     * Gera ou recupera o token CSRF da sessão ativa.
     */
    public static function generateCsrfToken(): string
    {
        self::ensureSession();

        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }

    /**
     * Valida um token CSRF usando comparação em tempo constante para evitar timing attacks.
     * Aceita tipo mixed para prevenir TypeError quando parâmetros em formato de array são recebidos.
     */
    public static function verifyCsrfToken(mixed $token): bool
    {
        self::ensureSession();

        if (!is_string($token) || $token === '' || empty($_SESSION['_csrf_token'])) {
            return false;
        }

        return hash_equals($_SESSION['_csrf_token'], $token);
    }

    /**
     * Alias para verifyCsrfToken para compatibilidade de nomenclatura.
     */
    public static function validateCsrfToken(mixed $token): bool
    {
        return self::verifyCsrfToken($token);
    }

    /**
     * Alias para generateCsrfToken para compatibilidade de nomenclatura.
     */
    public static function getCsrfToken(): string
    {
        return self::generateCsrfToken();
    }

    /**
     * Inicia a sessão com parâmetros rigorosos de hardening (cookies HttpOnly, Secure, SameSite=Strict).
     */
    public static function startSecureSession(array $appConfig = []): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $cfg = !empty($appConfig) ? $appConfig : ($GLOBALS['config'] ?? []);

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        // Se o tráfego passar por proxy confiável com TLS-offloading (ex: Cloudflare Tunnel, Nginx local, Traefik)
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        $trustedProxies = $cfg['security']['trusted_proxies'] ?? ['127.0.0.1', '::1'];
        if (!$isHttps && in_array($remoteAddr, $trustedProxies, true)) {
            if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
                $proto = strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
                if ($proto === 'https') {
                    $isHttps = true;
                }
            }
        }

        // Se o ambiente for produção e canonical_origin for HTTPS, força cookie_secure = true diretamente
        if (!$isHttps && ($cfg['app']['env'] ?? '') === 'production') {
            $canonical = (string)($cfg['app']['canonical_origin'] ?? '');
            if (str_starts_with($canonical, 'https://')) {
                $isHttps = true;
            }
        }

        $baseSessionName = (string)($cfg['security']['session_name'] ?? 'LIGHTPRESSSESSID');
        $sessionName = self::resolveSessionName($baseSessionName, $isHttps);
        $lifetime = $cfg['security']['session_lifetime'] ?? 86400;

        session_name($sessionName);

        session_start([
            'cookie_lifetime' => $lifetime,
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_secure' => $isHttps, // Obrigatório HTTPS em produção
            'cookie_httponly' => true,   // Inacessível via JavaScript
            'cookie_samesite' => 'Strict', // Máxima mitigação CSRF
            'use_strict_mode' => true,   // Rejeita sessões não inicializadas pelo servidor
            'use_only_cookies' => true,
        ]);
    }

    /**
     * Resolve o nome do cookie de sessão aplicando o prefixo __Host- em HTTPS.
     */
    public static function resolveSessionName(string $baseName, bool $isHttps): string
    {
        $trimmed = trim($baseName) !== '' ? trim($baseName) : 'LIGHTPRESSSESSID';
        if ($isHttps && !str_starts_with($trimmed, '__Host-')) {
            return '__Host-' . $trimmed;
        }
        return $trimmed;
    }

    /**
     * Regenera o ID de sessão para mitigar Session Fixation.
     */
    public static function regenerateSession(): void
    {
        self::ensureSession();
        session_regenerate_id(true);
    }

    /**
     * Encerra com segurança a sessão ativa, limpando dados na memória,
     * invalidando o cookie no navegador e destruindo a sessão no servidor.
     */
    public static function destroySession(): void
    {
        self::ensureSession();
        $_SESSION = [];
        self::clearSessionCookie();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Expira o cookie de sessão preservando path, domain, Secure, HttpOnly e SameSite.
     */
    private static function clearSessionCookie(): void
    {
        if (!ini_get('session.use_cookies')) {
            return;
        }

        $params = session_get_cookie_params();
        $sameSite = ucfirst(strtolower(trim($params['samesite'])));
        if (!in_array($sameSite, ['Strict', 'Lax', 'None'], true)) {
            $sameSite = 'Strict';
        }

        setcookie(session_name() ?: 'LIGHTPRESSSESSID', '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $sameSite,
        ]);
    }

    /**
     * Retorna os dados do usuário autenticado na sessão atual, ou null se não logado.
     */
    public static function getCurrentUser(): ?array
    {
        self::ensureSession();
        return (isset($_SESSION['user']) && is_array($_SESSION['user'])) ? $_SESSION['user'] : null;
    }

    /**
     * Garante que a sessão está ativa.
     */
    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::startSecureSession();
        }
    }

    /**
     * Gera hash de senha utilizando nativamente o algoritmo Argon2id.
     */
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536, // 64 MiB
            'time_cost' => 4,       // 4 iterações
            'threads' => 1,
        ]);
    }

    /**
     * Valida uma senha em texto puro contra seu hash Argon2id.
     */
    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Verifica se o hash de senha necessita de atualização de custo.
     */
    public static function passwordNeedsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    /**
     * Gera hash HMAC-SHA-256 do IP do visitante para deduplicação com preservação de privacidade.
     * Trata IPv4 e IPv6 de forma consistente sem cortes de sub-redes.
     */
    public static function hashIp(string $ip, string $secret): string
    {
        $ip = trim($ip);

        // Se for IPv4 com porta (ex: "192.168.1.1:8080"), remove a porta
        if (preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}:\d+$/', $ip)) {
            $ip = explode(':', $ip)[0];
        }

        // Normalização canônica via inet_pton
        $packed = @inet_pton($ip);
        $ntop = ($packed !== false) ? @inet_ntop($packed) : false;
        $normalizedIp = is_string($ntop) ? $ntop : $ip;

        return hash_hmac('sha256', $normalizedIp, $secret);
    }

    /**
     * Obtém o IP do cliente com proteção estrita contra spoofing de cabeçalhos.
     * Só avalia cabeçalhos HTTP_X_FORWARDED_FOR, HTTP_X_REAL_IP ou HTTP_CF_CONNECTING_IP
     * se a conexão física ($_SERVER['REMOTE_ADDR']) partir de um proxy reverso confiável.
     *
     * @param string[]|null $trustedProxies Lista de IPs de proxies confiáveis
     * @param bool|null $trustCloudflareHeaders Define se deve confiar no cabeçalho CF-Connecting-IP (SEC-06)
     */
    public static function getClientIp(?array $trustedProxies = null, ?bool $trustCloudflareHeaders = null): string
    {
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $trusted = $trustedProxies 
            ?? ($GLOBALS['config']['security']['trusted_proxies'] ?? ['127.0.0.1', '::1']);

        // Se a requisição não partiu de um proxy confiável, utiliza estritamente o endereço de conexão
        if (!in_array($remoteAddr, $trusted, true)) {
            return filter_var($remoteAddr, FILTER_VALIDATE_IP) ?: '127.0.0.1';
        }

        // 1. Cabeçalho X-Real-IP configurado pelo Nginx (precedência quando aponta para IP do cliente)
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $realIp = trim($_SERVER['HTTP_X_REAL_IP']);
            if (filter_var($realIp, FILTER_VALIDATE_IP)) {
                if (!in_array($realIp, $trusted, true)) {
                    return $realIp;
                }
            }
        }

        // 2. Cabeçalho Cloudflare (suporte controlado explicitamente por flag de segurança - SEC-06)
        $trustCf = $trustCloudflareHeaders ?? (bool)($GLOBALS['config']['security']['trust_cloudflare_headers'] ?? false);
        if ($trustCf && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $cfIp = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
                return $cfIp;
            }
        }

        // 3. Fallback para X-Real-IP mesmo se estiver em faixa local
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $realIp = trim($_SERVER['HTTP_X_REAL_IP']);
            if (filter_var($realIp, FILTER_VALIDATE_IP)) {
                return $realIp;
            }
        }

        // 3. Cabeçalho X-Forwarded-For (lido da direita para a esquerda - rightmost untrusted IP)
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = array_reverse(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($ips as $candidate) {
                $candidate = trim($candidate);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    if (!in_array($candidate, $trusted, true)) {
                        return $candidate;
                    }
                }
            }
            foreach ($ips as $candidate) {
                $candidate = trim($candidate);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return filter_var($remoteAddr, FILTER_VALIDATE_IP) ?: '127.0.0.1';
    }

    /**
     * Verifica se o IP está bloqueado por excesso de tentativas de login (Rate-Limiting).
     *
     * @return int|null Retorna os segundos restantes de bloqueio ou null se liberado.
     */
    public static function checkLoginRateLimit(string $ip, int $maxAttempts = 5, int $lockoutSeconds = 900, string $scope = 'login'): ?int
    {
        $ipHash = hash('sha256', $ip);
        $safeScope = preg_replace('/[^a-z0-9_-]/i', '', $scope) ?: 'login';
        $file = dirname(__DIR__) . '/storage/logs/ratelimit_' . $safeScope . '_' . substr($ipHash, 0, 16) . '.json';

        if (!file_exists($file)) {
            return null;
        }

        $fp = @fopen($file, 'rb');
        if (!$fp) {
            return null;
        }

        $raw = '';
        try {
            if (flock($fp, LOCK_SH)) {
                $raw = (string)stream_get_contents($fp);
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }

        if ($raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            // Em caso de inconsistência temporária durante concorrência, não deleta o arquivo
            return null;
        }

        $now = time();
        $attempts = (int)($data['attempts'] ?? 0);
        $firstAttempt = (int)($data['first_attempt'] ?? $now);
        $lockoutUntil = (int)($data['lockout_until'] ?? 0);

        if ($lockoutUntil > $now) {
            return $lockoutUntil - $now;
        }

        if (($now - $firstAttempt) > $lockoutSeconds) {
            @unlink($file);
            return null;
        }

        if ($attempts >= $maxAttempts) {
            return max(1, $lockoutSeconds - ($now - $firstAttempt));
        }

        return null;
    }

    /**
     * Registra uma tentativa falha de login para o IP.
     */
    public static function recordLoginFailure(string $ip, int $maxAttempts = 5, int $lockoutSeconds = 900, string $scope = 'login'): void
    {
        $ipHash = hash('sha256', $ip);
        $safeScope = preg_replace('/[^a-z0-9_-]/i', '', $scope) ?: 'login';
        $dir = dirname(__DIR__) . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/ratelimit_' . $safeScope . '_' . substr($ipHash, 0, 16) . '.json';

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return;
        }

        try {
            flock($fp, LOCK_EX);
            rewind($fp);
            $raw = (string)stream_get_contents($fp);
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $data = ['attempts' => 0, 'first_attempt' => time(), 'lockout_until' => 0];
            }

            $now = time();
            if (($now - ((int)($data['first_attempt'] ?? $now))) > $lockoutSeconds) {
                $data['attempts'] = 0;
                $data['first_attempt'] = $now;
                $data['lockout_until'] = 0;
            }

            $data['attempts'] = ((int)($data['attempts'] ?? 0)) + 1;
            $data['last_attempt'] = $now;

            if ($data['attempts'] >= $maxAttempts) {
                $data['lockout_until'] = $now + $lockoutSeconds;
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}');
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }
    }

    /**
     * Limpa o histórico de tentativas falhas de login após sucesso.
     */
    public static function clearLoginFailures(string $ip, string $scope = 'login'): void
    {
        $ipHash = hash('sha256', $ip);
        $safeScope = preg_replace('/[^a-z0-9_-]/i', '', $scope) ?: 'login';
        $file = dirname(__DIR__) . '/storage/logs/ratelimit_' . $safeScope . '_' . substr($ipHash, 0, 16) . '.json';
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * Valida de forma rigorosa e centralizada a autenticação para todas as páginas e APIs do painel.
     * Verifica:
     * 1. Presença de $_SESSION['user_id']
     * 2. Existência do usuário no banco
     * 3. Conta ativa (is_active == 1)
     * 4. Validade da versão de sessão (session_version coincide com o registro no banco)
     * 5. Restrição opcional por papéis ($requiredRoles)
     * 6. Restrição opcional por ação RBAC ($requiredAction via Authorization::can)
     * 7. Imposição de troca de senha pendente ($allowDuringPasswordReset)
     *
     * @param string|null $requiredAction
     * @param string[]|null $requiredRoles
     * @param array|null $config
     * @param bool $allowDuringPasswordReset Se true, autoriza acesso temporário exclusivo à tela de troca de senha
     * @return array<string, mixed>
     */
    public static function requireAuth(
        ?string $requiredAction = null,
        ?array $requiredRoles = null,
        ?array $config = null,
        bool $allowDuringPasswordReset = false
    ): array {
        if (!headers_sent()) {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::startSecureSession($config ?? []);
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $sessionVersion = (int)($_SESSION['session_version'] ?? 0);

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
               || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

        if ($userId <= 0) {
            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Não autenticado.']);
                exit;
            }
            header('Location: /admin/login.php');
            exit;
        }

        // Validação defensiva de prazos no servidor (SEC-05)
        $appConfig = $config ?? ($GLOBALS['config'] ?? []);
        $maxLifetime = (int)($appConfig['security']['session_lifetime'] ?? 86400);
        $idleTimeout = (int)($appConfig['security']['session_idle_timeout'] ?? 7200);

        $now = time();
        $authCreatedAt = (int)($_SESSION['auth_created_at'] ?? 0);
        $lastActivityAt = (int)($_SESSION['last_activity_at'] ?? 0);

        $isExpired = false;
        $expireMsg = '';

        if ($authCreatedAt > 0 && ($now - $authCreatedAt > $maxLifetime)) {
            $isExpired = true;
            $expireMsg = 'Sessão expirada por limite de tempo máximo. Faça login novamente.';
        } elseif ($lastActivityAt > 0 && ($now - $lastActivityAt > $idleTimeout)) {
            $isExpired = true;
            $expireMsg = 'Sessão expirada por inatividade. Faça login novamente.';
        }

        if ($isExpired) {
            $_SESSION = [];
            self::clearSessionCookie();
            @session_destroy();

            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => $expireMsg]);
                exit;
            }
            header('Location: /admin/login.php?expired=1');
            exit;
        }

        $user = Database::fetchOne(
            "SELECT id, name, username, email, role, bio, password_hash, is_active, password_reset_required, session_version 
             FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );

        if (!$user || empty($user['is_active']) || (int)$user['session_version'] !== $sessionVersion) {
            $_SESSION = [];
            self::clearSessionCookie();
            @session_destroy();

            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Sessão revogada ou conta inativa. Faça login novamente.']);
                exit;
            }
            header('Location: /admin/login.php?revoked=1');
            exit;
        }

        // Imposição defensiva de troca de senha pendente
        if ((int)($user['password_reset_required'] ?? 0) === 1 && !$allowDuringPasswordReset) {
            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => false,
                    'error' => 'Redefinição de senha obrigatória.',
                    'redirect' => '/admin/profile.php?force_reset=1'
                ]);
                exit;
            }
            header('Location: /admin/profile.php?force_reset=1');
            exit;
        }

        // Atualizar marcadores temporais na sessão ativa
        if ($authCreatedAt === 0) {
            $_SESSION['auth_created_at'] = $now;
        }
        $_SESSION['last_activity_at'] = $now;

        if ($requiredRoles !== null && !in_array($user['role'], $requiredRoles, true)) {
            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Acesso negado para o seu perfil.']);
                exit;
            }
            http_response_code(403);
            die("Acesso negado: seu perfil ({$user['role']}) não tem permissão para acessar esta área.");
        }

        if ($requiredAction !== null && !Authorization::can($user, $requiredAction)) {
            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Acesso negado para esta operação.']);
                exit;
            }
            http_response_code(403);
            die("Acesso negado: você não possui permissão para executar esta ação.");
        }

        return $user;
    }

    /**
     * Validação rigorosa de origem para o endpoint público `/api/view/{id}`
     * Conforme seção 8.3 do README: verifica Fetch Metadata (Sec-Fetch-Site: same-origin)
     * e cabeçalhos Origin / Referer contra a origem canônica configurada.
     */
    public static function validatePublicOrigin(string $canonicalOrigin): bool
    {
        // 1. Fetch Metadata (Browsers Modernos)
        $secFetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        $isFetchSameOrigin = false;
        if ($secFetchSite !== null) {
            $normalizedSecFetch = strtolower(trim((string)$secFetchSite));
            // Apenas requisições 'same-origin' são autorizadas para o POST do contador
            if ($normalizedSecFetch !== 'same-origin') {
                return false;
            }
            $isFetchSameOrigin = true;
        }

        // 2. Validação do cabeçalho Origin
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if ($origin !== null && trim((string)$origin) !== '') {
            if ($origin === 'null') {
                return false;
            }
            // Comparação exata e estrita com a origem canônica
            return rtrim(strtolower($origin), '/') === rtrim(strtolower($canonicalOrigin), '/');
        }

        // 3. Fallback para cabeçalho Referer
        $referer = $_SERVER['HTTP_REFERER'] ?? null;
        if ($referer !== null && trim((string)$referer) !== '') {
            $refererParts = parse_url($referer);
            $canonicalParts = parse_url($canonicalOrigin);

            $refererOrigin = ($refererParts['scheme'] ?? '') . '://' . ($refererParts['host'] ?? '');
            if (!empty($refererParts['port'])) {
                $refererOrigin .= ':' . $refererParts['port'];
            }

            $expectedOrigin = ($canonicalParts['scheme'] ?? '') . '://' . ($canonicalParts['host'] ?? '');
            if (!empty($canonicalParts['port'])) {
                $expectedOrigin .= ':' . $canonicalParts['port'];
            }

            return strtolower($refererOrigin) === strtolower($expectedOrigin);
        }

        // 4. Alguns navegadores/WebViews com Fetch Metadata omitem Origin/Referer no sendBeacon,
        // mas Sec-Fetch-Site: same-origin é cabeçalho protegido garantido pelo navegador.
        if ($isFetchSameOrigin) {
            return true;
        }

        // Sem qualquer evidência válida de origem -> Rejeitar (403)
        return false;
    }

    /**
     * Gera slugs URL-friendly limpos e canônicos.
     */
    public static function slugify(string $text): string
    {
        // Translitera caracteres acentuados comuns (português e latinos) antes do iconv para compatibilidade cross-platform
        $text = str_replace(
            ['á','à','â','ã','ä','é','è','ê','ë','í','ì','î','ï','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ',
             'Á','À','Â','Ã','Ä','É','È','Ê','Ë','Í','Ì','Î','Ï','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ'],
            ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n',
             'a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','c','n'],
            $text
        );
        $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
        // Substitui caracteres não alfanuméricos por hífen
        $text = preg_replace('~[^\pL\d]+~u', '-', $text) ?? '';
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text) ?? '';
        $text = strtolower($text);

        return empty($text) ? 'item-' . bin2hex(random_bytes(4)) : $text;
    }
}
