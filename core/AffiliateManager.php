<?php
declare(strict_types=1);

namespace LightPress\Core;

use Throwable;

/**
 * Gerenciador Central da Seção de Afiliados (Publicidade).
 *
 * Centraliza leitura, normalização, validação de segurança (URLs e textos),
 * persistência na tabela `settings` e invalidação de cache em memória/Nginx.
 */
final class AffiliateManager
{
    public const SETTINGS_KEY = 'portal_affiliates_config';
    public const MAX_ITEMS = 30;

    /**
     * @var array{
     *   enabled: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }|null
     */
    private static ?array $cachedConfig = null;

    /**
     * Retorna a configuração padrão defensiva da seção de Afiliados.
     *
     * @return array{
     *   enabled: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }
     */
    public static function getDefaultConfig(): array
    {
        return [
            'enabled'       => true,
            'section_label' => 'Publicidade',
            'section_badge' => 'Afiliados',
            'section_title' => 'Ofertas & Recomendados',
            'default_cta'   => 'Ver Oferta',
            'items'         => [],
        ];
    }

    /**
     * Carrega a configuração completa e sanitizada da seção de Afiliados.
     *
     * @return array{
     *   enabled: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }
     */
    public static function getConfig(): array
    {
        if (self::$cachedConfig !== null) {
            return self::$cachedConfig;
        }

        $rawJson = (string)Settings::get(self::SETTINGS_KEY, '');
        if (trim($rawJson) === '') {
            self::$cachedConfig = self::getDefaultConfig();
            return self::$cachedConfig;
        }

        try {
            $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                self::$cachedConfig = self::getDefaultConfig();
                return self::$cachedConfig;
            }
            self::$cachedConfig = self::normalizeConfig($decoded);
            return self::$cachedConfig;
        } catch (Throwable) {
            self::$cachedConfig = self::getDefaultConfig();
            return self::$cachedConfig;
        }
    }

    /**
     * Retorna os dados prontos para renderização no frontend do tema, filtrando apenas
     * itens ativos que possuam URL externa (http/https) e imagem válidas.
     *
     * @return array{
     *   should_render: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }
     */
    public static function getActiveFrontendData(): array
    {
        $cfg = self::getConfig();
        $activeItems = [];

        if ($cfg['enabled']) {
            foreach ($cfg['items'] as $item) {
                if (!$item['is_active'] || $item['url'] === '' || $item['image'] === '') {
                    continue;
                }
                $activeItems[] = $item;
            }
        }

        return [
            'should_render' => $cfg['enabled'] && !empty($activeItems),
            'section_label' => $cfg['section_label'],
            'section_badge' => $cfg['section_badge'],
            'section_title' => $cfg['section_title'],
            'default_cta'   => $cfg['default_cta'],
            'items'         => $activeItems,
        ];
    }

    /**
     * Valida, higieniza e persiste a configuração de Afiliados no banco, invalidando caches.
     *
     * @param array<string, mixed> $rawConfig
     * @return array{
     *   enabled: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }
     */
    public static function saveConfig(array $rawConfig): array
    {
        $normalized = self::normalizeConfig($rawConfig);
        $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        Settings::set(self::SETTINGS_KEY, $json);
        self::$cachedConfig = $normalized;

        ObjectCache::flushGroup('settings');
        ObjectCache::flushGroup('posts');
        ObjectCache::flushGroup('post_items');
        ObjectCache::flushGroup('pages');

        try {
            $cacheManager = new CacheManager();
            $cacheManager->clearLocalCacheFolder();
            $cacheManager->purgeUrls(['/', '/blog/']);
        } catch (Throwable) {
            // Silencioso em ambiente CLI/desenvolvimento
        }

        return $normalized;
    }

    /**
     * Normaliza e sanitiza uma estrutura bruta de configuração de Afiliados.
     *
     * @param array<string, mixed> $raw
     * @return array{
     *   enabled: bool,
     *   section_label: string,
     *   section_badge: string,
     *   section_title: string,
     *   default_cta: string,
     *   items: list<array{id: string, url: string, image: string, media_id: string, title: string, cta_text: string, is_active: bool}>
     * }
     */
    public static function normalizeConfig(array $raw): array
    {
        $defaults = self::getDefaultConfig();

        $enabledRaw = $raw['enabled'] ?? $defaults['enabled'];
        $enabled = is_bool($enabledRaw)
            ? $enabledRaw
            : in_array((string)$enabledRaw, ['1', 'true', 'yes', 'on'], true);

        $sectionLabel = self::cleanShortText((string)($raw['section_label'] ?? $defaults['section_label']), 32);
        if ($sectionLabel === '') {
            $sectionLabel = $defaults['section_label'];
        }

        $sectionBadge = self::cleanShortText((string)($raw['section_badge'] ?? $defaults['section_badge']), 32);
        if ($sectionBadge === '') {
            $sectionBadge = $defaults['section_badge'];
        }

        // section_title é opcional (se o cliente deixar vazio, não exibe subtítulo extra)
        $sectionTitle = array_key_exists('section_title', $raw)
            ? self::cleanShortText((string)$raw['section_title'], 80)
            : $defaults['section_title'];

        $defaultCta = self::cleanShortText((string)($raw['default_cta'] ?? $defaults['default_cta']), 40);
        if ($defaultCta === '') {
            $defaultCta = $defaults['default_cta'];
        }

        $cleanItems = [];
        $rawItems = is_array($raw['items'] ?? null) ? $raw['items'] : [];

        foreach ($rawItems as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (count($cleanItems) >= self::MAX_ITEMS) {
                break;
            }

            $cleanUrl = self::sanitizeAffiliateLink((string)($entry['url'] ?? ''));
            $cleanImg = self::sanitizeRawImageUrl((string)($entry['image'] ?? ''));

            // Descarta linhas completamente em branco (sem link e sem imagem)
            if ($cleanUrl === '' && $cleanImg === '') {
                continue;
            }

            $rawId = trim((string)($entry['id'] ?? ''));
            $id = (preg_match('/^[a-zA-Z0-9_\-]{4,36}$/', $rawId) === 1)
                ? $rawId
                : ('aff_' . bin2hex(random_bytes(6)));

            $rawMediaId = trim((string)($entry['media_id'] ?? ''));
            $mediaId = (preg_match('/^[a-fA-F0-9]{16,64}$/', $rawMediaId) === 1) ? strtolower($rawMediaId) : '';

            $title = self::cleanShortText((string)($entry['title'] ?? ''), 140);
            $ctaText = self::cleanShortText((string)($entry['cta_text'] ?? ''), 40);

            $activeRaw = $entry['is_active'] ?? true;
            $isActive = is_bool($activeRaw)
                ? $activeRaw
                : in_array((string)$activeRaw, ['1', 'true', 'yes', 'on'], true);

            $cleanItems[] = [
                'id'        => $id,
                'url'       => $cleanUrl,
                'image'     => $cleanImg,
                'media_id'  => $mediaId,
                'title'     => $title,
                'cta_text'  => $ctaText,
                'is_active' => $isActive,
            ];
        }

        return [
            'enabled'       => $enabled,
            'section_label' => $sectionLabel,
            'section_badge' => $sectionBadge,
            'section_title' => $sectionTitle,
            'default_cta'   => $defaultCta,
            'items'         => $cleanItems,
        ];
    }

    /**
     * Valida estritamente links de afiliados (permite http://, https:// ou caminho interno seguro /...).
     * Retorna a URL crua validada (sem duplo escape HTML; o escape ocorre na camada de template com Security::e()).
     */
    public static function sanitizeAffiliateLink(string $url): string
    {
        $sanitized = BlockCompiler::sanitizeUrl($url);
        if ($sanitized === '') {
            return '';
        }
        $raw = htmlspecialchars_decode($sanitized, ENT_QUOTES | ENT_SUBSTITUTE);
        $lower = strtolower($raw);

        // Para links de afiliados, rejeitamos mailto:, tel: e âncoras # puras
        if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://') || str_starts_with($raw, '/')) {
            return $raw;
        }

        return '';
    }

    /**
     * Sanitiza URL de imagem removendo escape prévio para armazenamento limpo em JSON.
     */
    public static function sanitizeRawImageUrl(string $url): string
    {
        $sanitized = BlockCompiler::sanitizeImageUrl($url);
        if ($sanitized === '') {
            return '';
        }
        return htmlspecialchars_decode($sanitized, ENT_QUOTES | ENT_SUBSTITUTE);
    }

    /**
     * Limpa cache estático em memória (usado em testes automatizados).
     */
    public static function reset(): void
    {
        self::$cachedConfig = null;
    }

    private static function cleanShortText(string $text, int $maxLen): string
    {
        $decoded = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', trim($decoded)) ?? '';
        if ($collapsed === '') {
            return '';
        }
        return mb_substr($collapsed, 0, $maxLen);
    }
}
