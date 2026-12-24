<?php
declare(strict_types=1);

namespace LightPress\Core;

/**
 * Gerador do Manifesto Agentic Resource Discovery (ARD v0.91+)
 *
 * Publica o catálogo estruturado /.well-known/ard.json em JSON-LD para que
 * agentes de IA, navegadores e registros federados descubram os recursos
 * legíveis e endpoints públicos do site.
 */
final class AgentDiscovery
{
    public const ARD_CONTEXT_URL = 'https://agenticresourcediscovery.org/context/v1';

    /**
     * Gera o payload estruturado do manifesto ARD para o domínio configurado.
     *
     * @param array<string, mixed> $config
     * @return array{
     *   '@context': string,
     *   entries: list<array{
     *     identifier: string,
     *     displayName: string,
     *     type: string,
     *     url: string,
     *     capabilities: list<string>,
     *     description: string,
     *     representativeQueries: list<string>
     *   }>
     * }
     */
    public static function generateArdManifest(array $config): array
    {
        $origin = rtrim((string)($config['app']['canonical_origin'] ?? 'http://localhost:8080'), '/');
        if ($origin === '') {
            $origin = 'http://localhost:8080';
        }

        $parsedHost = parse_url($origin, PHP_URL_HOST);
        $rawHost = is_string($parsedHost) && $parsedHost !== '' ? strtolower($parsedHost) : 'localhost';
        $host = preg_replace('/[^a-z0-9.-]/', '-', $rawHost);
        if (!is_string($host)) {
            $host = 'localhost';
        }

        $siteTitle = trim((string)Settings::get('site_title', (string)($config['app']['name'] ?? 'LightPress')));
        if ($siteTitle === '') {
            $siteTitle = 'LightPress';
        }

        $entries = [
            [
                'identifier' => "urn:air:{$host}:api:search",
                'displayName' => "{$siteTitle} - Busca de Conteúdo",
                'type' => 'application/json',
                'url' => "{$origin}/api/search.php",
                'capabilities' => ['SearchArticles', 'KeywordLookup'],
                'description' => 'Endpoint JSON público para pesquisa de artigos e conteúdos publicados por palavra-chave (GET ?q={termo}&limit={1..10}).',
                'representativeQueries' => [
                    'buscar artigos publicados por palavra-chave',
                    'pesquisar notícias recentes no site',
                    'encontrar publicações sobre um tema específico',
                ],
            ],
        ];

        if (Settings::get('llms_txt_enabled', '1') === '1') {
            $entries[] = [
                'identifier' => "urn:air:{$host}:guide:llms-txt",
                'displayName' => "{$siteTitle} - Guia de Conteúdo (llms.txt)",
                'type' => 'text/markdown',
                'url' => "{$origin}/llms.txt",
                'capabilities' => ['ContentIndex', 'MarkdownDiscovery'],
                'description' => 'Índice estruturado no padrão llmstxt.org listando categorias, páginas institucionais e artigos recentes em Markdown.',
                'representativeQueries' => [
                    'quais conteúdos e artigos existem neste site',
                    'listar categorias e páginas principais para leitura por IA',
                ],
            ];
            if (Settings::get('llms_full_txt_enabled', '1') === '1') {
                $entries[] = [
                    'identifier' => "urn:air:{$host}:guide:llms-full-txt",
                    'displayName' => "{$siteTitle} - Contexto Completo (llms-full.txt)",
                    'type' => 'text/markdown',
                    'url' => "{$origin}/llms-full.txt",
                    'capabilities' => ['FullContentCorpus', 'MarkdownDiscovery'],
                    'description' => 'Documento Markdown consolidado contendo páginas institucionais, serviços e artigos recentes completos para ingestão RAG/LLM.',
                    'representativeQueries' => [
                        'obter contexto completo do site em Markdown',
                        'ler páginas institucionais e artigos recentes em um único arquivo',
                    ],
                ];
            }
        }

        $entries[] = [
            'identifier' => "urn:air:{$host}:feed:rss",
            'displayName' => "{$siteTitle} - Feed RSS",
            'type' => 'application/rss+xml',
            'url' => "{$origin}/feed.xml",
            'capabilities' => ['SyndicationFeed', 'RecentPosts'],
            'description' => 'Feed RSS 2.0 atualizado com as publicações mais recentes e suporte a descoberta WebSub.',
            'representativeQueries' => [
                'últimas notícias e artigos publicados no site',
                'acompanhar atualizações via feed RSS',
            ],
        ];

        $entries[] = [
            'identifier' => "urn:air:{$host}:sitemap:xml",
            'displayName' => "{$siteTitle} - Sitemap XML",
            'type' => 'application/xml',
            'url' => "{$origin}/sitemap.xml",
            'capabilities' => ['UrlDiscovery', 'SiteIndex'],
            'description' => 'Índice XML completo de páginas, categorias, tags e artigos publicados.',
            'representativeQueries' => [
                'listar todas as URLs indexáveis do site',
                'mapa do site em formato XML',
            ],
        ];

        return [
            '@context' => self::ARD_CONTEXT_URL,
            'entries' => $entries,
        ];
    }

    /**
     * Serializa o manifesto ARD em JSON seguro para resposta HTTP.
     *
     * @param array<string, mixed> $config
     */
    public static function generateArdJson(array $config): string
    {
        $manifest = self::generateArdManifest($config);
        $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        return $json !== false ? $json . "\n" : "{\"@context\":\"" . self::ARD_CONTEXT_URL . "\",\"entries\":[]}\n";
    }

    /**
     * Indica se o manifesto ARD está habilitado nas configurações.
     */
    public static function isArdEnabled(): bool
    {
        return Settings::get('ard_manifest_enabled', '1') === '1';
    }

    /**
     * Indica se a integração WebMCP no front-end está habilitada nas configurações.
     */
    public static function isWebMcpEnabled(): bool
    {
        return Settings::get('webmcp_enabled', '1') === '1';
    }

    /**
     * Renderiza as tags <head> de descoberta agêntica (rel="ard" e script WebMCP).
     */
    public static function renderHeadTags(): string
    {
        $tags = [];

        if (self::isArdEnabled()) {
            $tags[] = '<link rel="ard" href="/.well-known/ard.json">';
        }

        if (self::isWebMcpEnabled()) {
            $webmcpPath = dirname(__DIR__) . '/public/assets/js/webmcp.js';
            $version = is_file($webmcpPath) ? (string)(@filemtime($webmcpPath) ?: '1') : '1';
            $tags[] = '<script src="/assets/js/webmcp.js?v=' . $version . '" defer></script>';
        }

        return implode("\n    ", $tags);
    }
}
