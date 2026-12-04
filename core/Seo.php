<?php
declare(strict_types=1);

namespace LightPress\Core;

/**
 * Gerador de Metadados de SEO, Open Graph e Schema.org JSON-LD
 * 
 * Produz marcação estruturada para indexação no Google Notícias e redes sociais
 * sem carregar bibliotecas ou plugins de terceiros.
 */
class Seo
{
    /**
     * Gera o bloco de metadados Open Graph e Twitter Cards para o <head>.
     *
     * @param array{
     *   title: string,
     *   summary?: string,
     *   featured_image?: string,
     *   published_at?: string,
     *   updated_at?: string,
     *   author_name?: string,
     *   category?: string,
     *   slug?: string,
     *   seo_title?: string,
     *   seo_description?: string,
     *   focus_keyword?: string,
     *   discover_title?: string,
     *   tags?: string
     * }|null $post
     * @param array<string, mixed> $appConfig
     * @param array<string, mixed> $context Contexto opcional para páginas não-artigo (author, category, tag)
     * @return string
     */
    public static function renderMetaTags(?array $post, array $appConfig, array $context = []): string
    {
        $siteName = $appConfig['app']['name'] ?? 'SpeedPress';
        $canonicalOrigin = rtrim($appConfig['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

        if ($post !== null) {
            $title = !empty($post['discover_title']) ? (string)$post['discover_title'] : (string)$post['title'];
            $description = !empty($post['seo_description']) ? $post['seo_description'] : ($post['summary'] ?? '');
            $url = "{$canonicalOrigin}/" . Security::e($post['slug'] ?? '') . '/';
            $rawImage = !empty($post['featured_image']) ? (str_starts_with($post['featured_image'], 'http') ? $post['featured_image'] : "{$canonicalOrigin}{$post['featured_image']}") : '';
            // Forçar WebP para Open Graph e Twitter Cards (redes sociais como X/Twitter ainda não aceitam AVIF)
            $image = !empty($rawImage) ? ImageProcessor::toWebpUrl($rawImage) : '';
            $secureImageUrl = !empty($image) ? preg_replace('~^http://~i', 'https://', $image) : '';
            $avifImage = !empty($rawImage) 
                ? (ImageProcessor::hasAvifVariant($rawImage, $post['featured_media_id'] ?? null) ? ImageProcessor::toAvifUrl($rawImage) : ImageProcessor::toWebpUrl($rawImage)) 
                : '';
            $type = 'article';
            $keywords = !empty($post['focus_keyword']) ? trim((string)$post['focus_keyword']) : (!empty($post['tags']) ? trim((string)$post['tags']) : '');
            $imgDimensions = !empty($image) ? self::getImageDimensions($image) : null;
        } elseif (($context['type'] ?? '') === 'author' && !empty($context['author']) && is_array($context['author'])) {
            $author = $context['author'];
            $authorUsername = (string)($author['username'] ?? '');
            $authorName = (string)($author['name'] ?? $authorUsername);
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $title = $authorName . (!empty($author['job_title']) ? ' - ' . $author['job_title'] : '') . " | {$siteName}";
            $description = !empty($author['bio'])
                ? (string)$author['bio']
                : "Perfil editorial, biografia e artigos publicados por {$authorName} no {$siteName}.";
            $url = "{$canonicalOrigin}/autor/" . rawurlencode($authorUsername) . '/' . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $rawAvatar = !empty($author['avatar']) ? (string)$author['avatar'] : '';
            if ($rawAvatar !== '') {
                $webpAvatar = ImageProcessor::toWebpUrl($rawAvatar);
                $image = str_starts_with($webpAvatar, 'http') ? $webpAvatar : "{$canonicalOrigin}/" . ltrim($webpAvatar, '/');
            } else {
                $faviconRaw = $appConfig['app']['favicon'] ?? '';
                $webpFavicon = !empty($faviconRaw) ? ImageProcessor::toWebpUrl($faviconRaw) : '/favicon.webp';
                $image = str_starts_with($webpFavicon, 'http') ? $webpFavicon : "{$canonicalOrigin}{$webpFavicon}";
            }
            $type = 'profile';
            $secureImageUrl = !empty($image) ? preg_replace('~^http://~i', 'https://', $image) : '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
        } else {
            $title = $siteName . ' - ' . (!empty($appConfig['app']['description']) ? $appConfig['app']['description'] : 'Portal de Notícias');
            $description = !empty($appConfig['app']['description']) ? $appConfig['app']['description'] : 'Notícias, coberturas em tempo real e análises aprofundadas com máxima velocidade.';
            $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
            $url = "{$canonicalOrigin}" . (str_starts_with($requestUri, '/') ? $requestUri : "/{$requestUri}");

            // Para Home, Categorias, Tags e demais páginas não-artigo:
            // og:image e twitter:image devem ser o mesmo do favicon e SEMPRE .webp
            $faviconRaw = $appConfig['app']['favicon'] ?? '';
            if (!empty($faviconRaw)) {
                $webpFavicon = ImageProcessor::toWebpUrl($faviconRaw);
            } else {
                $webpFavicon = '/favicon.webp';
            }
            if (!str_ends_with(strtolower($webpFavicon), '.webp')) {
                $webpFavicon = preg_replace('~\.[a-z0-9]+$~i', '.webp', $webpFavicon) ?? $webpFavicon;
            }
            $image = str_starts_with($webpFavicon, 'http') ? $webpFavicon : "{$canonicalOrigin}{$webpFavicon}";
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
        }

        $html = [];

        // Metadados específicos de Notícias / Artigos
        if ($post !== null) {
            $html[] = "<meta name='robots' content='index, max-snippet:-1, max-image-preview:large, max-video-preview:-1, follow' />";
            $html[] = '<meta name="google" content="nositelinkssearchbox" >';
            if ($imgDimensions !== null) {
                $html[] = '<meta property="og:image:height" content="' . $imgDimensions['height'] . '" />';
                $html[] = '<meta property="og:image:width" content="' . $imgDimensions['width'] . '" />';
            }
            $html[] = '<link rel="canonical" href="' . Security::e($url) . '" />';
            if (!empty($description)) {
                $html[] = '<meta name="description" content="' . Security::e($description) . '">';
            }
            if (!empty($keywords)) {
                $html[] = '<meta name="keywords" content="' . Security::e($keywords) . '">';
            }
        } elseif (($context['type'] ?? '') === 'author') {
            $html[] = "<meta name='robots' content='index, max-snippet:-1, max-image-preview:large, follow' />";
            $html[] = '<link rel="canonical" href="' . Security::e($url) . '" />';
            if (!empty($description)) {
                $html[] = '<meta name="description" content="' . Security::e($description) . '">';
            }
        }

        // Open Graph
        $html[] = '<meta property="og:site_name" content="' . Security::e($siteName) . '">';
        $html[] = '<meta property="og:title" content="' . Security::e($title) . '">';
        $html[] = '<meta property="og:description" content="' . Security::e($description) . '">';
        $html[] = '<meta property="og:url" content="' . Security::e($url) . '">';
        $html[] = '<meta property="og:type" content="' . Security::e($type) . '">';
        if (!empty($image)) {
            $html[] = '<meta property="og:image" content="' . Security::e($image) . '">';
            if ($post !== null && !empty($secureImageUrl)) {
                $html[] = '<meta property="og:secure_url" content="' . Security::e($secureImageUrl) . '" />';
            }
        }

        // Twitter Cards
        $html[] = '<meta name="twitter:card" content="summary_large_image">';
        if ($post !== null) {
            $html[] = '<meta name="twitter:url" content="' . Security::e($url) . '" />';
        }
        $html[] = '<meta name="twitter:title" content="' . Security::e($title) . '">';
        $html[] = '<meta name="twitter:description" content="' . Security::e($description) . '">';
        if (!empty($image)) {
            $html[] = '<meta name="twitter:image" content="' . Security::e($image) . '">';
        }

        if ($post !== null && !empty($avifImage)) {
            $html[] = '<meta name="thumbnail" content="' . Security::e($avifImage) . '">';
        }

        // Metadados específicos de Artigo
        if ($post !== null && !empty($post['published_at'])) {
            $pubTs = strtotime((string)$post['published_at']);
            $modTs = strtotime((string)($post['updated_at'] ?? $post['published_at']));
            if ($pubTs !== false) {
                $html[] = '<meta property="article:published_time" content="' . date('c', $pubTs) . '">';
                if ($modTs !== false) {
                    $modTs = max($pubTs, $modTs);
                }
            }
            if ($modTs !== false) {
                $html[] = '<meta property="article:modified_time" content="' . date('c', $modTs) . '">';
            }
            if (!empty($post['author_name'])) {
                $html[] = '<meta property="article:author" content="' . Security::e($post['author_name']) . '">';
            }
            if (!empty($post['category'])) {
                $html[] = '<meta property="article:section" content="' . Security::e($post['category']) . '">';
            }
        }

        return implode("\n    ", $html);
    }

    /**
     * Obtém as dimensões de largura e altura da imagem.
     * Retorna array com ['width' => int, 'height' => int].
     *
     * @param string $imageUrl URL absoluta ou relativa da imagem
     * @return array{width: int, height: int}
     */
    public static function getImageDimensions(string $imageUrl): array
    {
        $default = ['width' => 1200, 'height' => 675];
        if (empty($imageUrl)) {
            return $default;
        }

        $parsedPath = parse_url($imageUrl, PHP_URL_PATH);
        if (empty($parsedPath)) {
            return $default;
        }

        $docRoot = (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : ($GLOBALS['config']['paths']['public'] ?? (dirname(__DIR__) . '/public'));
        $localPath = rtrim($docRoot, '/\\') . '/' . ltrim($parsedPath, '/\\');

        if (file_exists($localPath)) {
            $info = @getimagesize($localPath);
            if (!empty($info[0]) && !empty($info[1])) {
                return ['width' => (int)$info[0], 'height' => (int)$info[1]];
            }
        }

        // Se for variante WebP ou AVIF inexistente, busca variante equivalente com o mesmo prefixo
        $dir = dirname($localPath);
        if (is_dir($dir)) {
            $filename = pathinfo($localPath, PATHINFO_FILENAME);
            $baseWithoutSuffix = preg_replace('~-(thumb|1024|1920)$~', '', $filename);
            $matches = glob($dir . '/' . $baseWithoutSuffix . '*.*');
            if (!empty($matches)) {
                foreach ($matches as $match) {
                    $info = @getimagesize($match);
                    if (!empty($info[0]) && !empty($info[1])) {
                        return ['width' => (int)$info[0], 'height' => (int)$info[1]];
                    }
                }
            }
        }

        return $default;
    }

    /**
     * Gera o script JSON-LD unificado (@graph) com WebSite, Organization, BreadcrumbList,
     * NewsArticle, FAQPage (condicional), VideoObject (condicional) e ProfilePage (autor).
     *
     * @param array<string, mixed>|null $post
     * @param array<string, mixed> $appConfig
     * @param array<string, mixed> $context
     * @return string
     */
    public static function renderJsonLd(?array $post, array $appConfig, array $context = []): string
    {
        $siteName = $appConfig['app']['name'] ?? 'SpeedPress';
        $canonicalOrigin = rtrim($appConfig['app']['canonical_origin'] ?? 'http://localhost:8080', '/');
        $websiteId = "{$canonicalOrigin}/#website";
        $orgId = "{$canonicalOrigin}/#organization";

        $graph = [];

        // 1. WebSite Node
        $graph[] = [
            '@type' => 'WebSite',
            '@id' => $websiteId,
            'name' => $siteName,
            'description' => $appConfig['app']['description'] ?? '',
            'url' => "{$canonicalOrigin}/",
            'publisher' => ['@id' => $orgId],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => "{$canonicalOrigin}/busca/?q={search_term_string}",
                'query-input' => 'required name=search_term_string',
            ],
        ];

        // 2. Organization (Publisher) Node
        $orgNode = [
            '@type' => 'Organization',
            '@id' => $orgId,
            'name' => $siteName,
            'url' => "{$canonicalOrigin}/",
        ];
        if (!empty($appConfig['app']['favicon'])) {
            $fav = (string)$appConfig['app']['favicon'];
            $orgNode['logo'] = [
                '@type' => 'ImageObject',
                'url' => str_starts_with($fav, 'http') ? $fav : "{$canonicalOrigin}{$fav}",
            ];
        }
        $graph[] = $orgNode;

        if ($post !== null) {
            $postSlug = (string)($post['slug'] ?? '');
            $postUrl = "{$canonicalOrigin}/{$postSlug}/";
            $tsPub = (!empty($post['published_at']) && ($ts = strtotime((string)$post['published_at'])) !== false) ? $ts : time();
            $tsMod = (!empty($post['updated_at']) && ($ts = strtotime((string)$post['updated_at'])) !== false) ? $ts : $tsPub;
            $tsMod = max($tsPub, $tsMod);
            $publishedIso = date('c', $tsPub);
            $modifiedIso = date('c', $tsMod);

            $categorySlug = trim((string)($post['category'] ?? 'geral'));
            $categoryLabel = self::resolveCategoryName($categorySlug);

            // 3. BreadcrumbList para Artigo
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$postUrl}#breadcrumb",
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => "{$canonicalOrigin}/",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $categoryLabel,
                        'item' => "{$canonicalOrigin}/categoria/" . rawurlencode($categorySlug) . '/',
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 3,
                        'name' => (string)$post['title'],
                        'item' => $postUrl,
                    ],
                ],
            ];

            // 4. Autor E-E-A-T
            $authorName = !empty($post['author_name']) ? (string)$post['author_name'] : 'Redação';
            $authorUsername = trim((string)($post['author_username'] ?? ''));
            $authorNode = [
                '@type' => 'Person',
                'name' => $authorName,
            ];
            if ($authorUsername !== '') {
                $authorUrl = "{$canonicalOrigin}/autor/" . rawurlencode($authorUsername) . '/';
                $authorNode['@id'] = "{$authorUrl}#person";
                $authorNode['url'] = $authorUrl;
            }
            if (!empty($post['author_job_title'])) {
                $authorNode['jobTitle'] = (string)$post['author_job_title'];
            }
            $authorSameAs = self::collectSocialUrls($post, 'author_social_');
            if (!empty($authorSameAs)) {
                $authorNode['sameAs'] = $authorSameAs;
            }

            // 5. NewsArticle Node
            $description = !empty($post['seo_description']) ? (string)$post['seo_description'] : (string)($post['summary'] ?? '');
            $article = [
                '@type' => 'NewsArticle',
                '@id' => "{$postUrl}#article",
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $postUrl,
                ],
                'isPartOf' => ['@id' => $websiteId],
                'headline' => (string)$post['title'],
                'description' => $description,
                'datePublished' => $publishedIso,
                'dateModified' => $modifiedIso,
                'isAccessibleForFree' => true,
                'articleSection' => $categoryLabel,
                'author' => $authorNode,
                'publisher' => ['@id' => $orgId],
                'about' => [
                    '@type' => 'Thing',
                    'name' => $categoryLabel,
                    'sameAs' => "{$canonicalOrigin}/categoria/" . rawurlencode($categorySlug) . '/',
                ],
            ];

            if (!empty($post['discover_title']) && (string)$post['discover_title'] !== (string)$post['title']) {
                $article['alternativeHeadline'] = (string)$post['discover_title'];
            }

            if (!empty($post['featured_image'])) {
                $schemaImages = ImageProcessor::getSchemaImageUrls(
                    (string)$post['featured_image'],
                    !empty($post['featured_media_id']) ? (string)$post['featured_media_id'] : null,
                    $canonicalOrigin
                );
                if (!empty($schemaImages)) {
                    $article['image'] = $schemaImages;
                }
            }

            // Tags -> mentions
            if (!empty($post['tags'])) {
                $mentions = [];
                foreach (explode(',', (string)$post['tags']) as $rawTag) {
                    $tagName = trim($rawTag);
                    if ($tagName === '') {
                        continue;
                    }
                    $tagSlug = Security::slugify($tagName);
                    if ($tagSlug === '') {
                        continue;
                    }
                    $mentions[] = [
                        '@type' => 'Thing',
                        'name' => $tagName,
                        'url' => "{$canonicalOrigin}/tag/" . rawurlencode($tagSlug) . '/',
                    ];
                }
                if (!empty($mentions)) {
                    $article['mentions'] = $mentions;
                }
            }

            $graph[] = $article;

            // 6. FAQPage Node (somente se houver blocos <details> visíveis no HTML)
            $contentHtml = (string)($post['content_html'] ?? '');
            $faqs = BlockCompiler::extractFaqsFromHtml($contentHtml);
            if (!empty($faqs)) {
                $mainEntity = [];
                foreach ($faqs as $faq) {
                    $mainEntity[] = [
                        '@type' => 'Question',
                        'name' => $faq['question'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $faq['answer'],
                        ],
                    ];
                }
                $graph[] = [
                    '@type' => 'FAQPage',
                    '@id' => "{$postUrl}#faq",
                    'mainEntity' => $mainEntity,
                ];
            }

            // 7. VideoObject Nodes (automático para embeds YouTube)
            $videoIds = BlockCompiler::extractYouTubeIds($contentHtml, $post['content_json'] ?? null);
            foreach ($videoIds as $ytId) {
                $videoDesc = trim($description) !== '' ? $description : (string)$post['title'];
                $graph[] = [
                    '@type' => 'VideoObject',
                    '@id' => "{$postUrl}#video-{$ytId}",
                    'name' => (string)$post['title'],
                    'description' => $videoDesc,
                    'thumbnailUrl' => [
                        "https://i.ytimg.com/vi/{$ytId}/maxresdefault.jpg",
                        "https://i.ytimg.com/vi/{$ytId}/hqdefault.jpg",
                    ],
                    'uploadDate' => $publishedIso,
                    'embedUrl' => "https://www.youtube-nocookie.com/embed/{$ytId}",
                ];
            }
        } elseif (($context['type'] ?? '') === 'author' && !empty($context['author']) && is_array($context['author'])) {
            $author = $context['author'];
            $authorUsername = (string)($author['username'] ?? '');
            $authorName = (string)($author['name'] ?? $authorUsername);
            $authorUrl = "{$canonicalOrigin}/autor/" . rawurlencode($authorUsername) . '/';
            $personId = "{$authorUrl}#person";

            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$authorUrl}#breadcrumb",
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => "{$canonicalOrigin}/",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $authorName,
                        'item' => $authorUrl,
                    ],
                ],
            ];

            $personNode = [
                '@type' => 'Person',
                '@id' => $personId,
                'name' => $authorName,
                'url' => $authorUrl,
            ];
            if (!empty($author['bio'])) {
                $personNode['description'] = (string)$author['bio'];
            }
            if (!empty($author['job_title'])) {
                $personNode['jobTitle'] = (string)$author['job_title'];
            }
            if (!empty($author['avatar'])) {
                $av = ImageProcessor::toWebpUrl((string)$author['avatar']);
                $personNode['image'] = str_starts_with($av, 'http') ? $av : "{$canonicalOrigin}/" . ltrim($av, '/');
            }
            $sameAs = self::collectSocialUrls($author, 'social_');
            if (!empty($sameAs)) {
                $personNode['sameAs'] = $sameAs;
            }

            $graph[] = [
                '@type' => 'ProfilePage',
                '@id' => "{$authorUrl}#profilepage",
                'url' => $authorUrl,
                'isPartOf' => ['@id' => $websiteId],
                'mainEntity' => ['@id' => $personId],
            ];
            $graph[] = $personNode;
        } elseif (($context['type'] ?? '') === 'category' && !empty($context['category'])) {
            $cat = $context['category'];
            $catSlug = (string)($cat['slug'] ?? '');
            $catName = (string)($cat['name'] ?? $catSlug);
            $catUrl = "{$canonicalOrigin}/categoria/" . rawurlencode($catSlug) . '/';
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$catUrl}#breadcrumb",
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$canonicalOrigin}/"],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $catName, 'item' => $catUrl],
                ],
            ];
        } elseif (($context['type'] ?? '') === 'tag' && !empty($context['tag_slug'])) {
            $tagSlug = (string)$context['tag_slug'];
            $tagName = (string)($context['tag_name'] ?? $tagSlug);
            $tagUrl = "{$canonicalOrigin}/tag/" . rawurlencode($tagSlug) . '/';
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$tagUrl}#breadcrumb",
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$canonicalOrigin}/"],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => "#{$tagName}", 'item' => $tagUrl],
                ],
            ];
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];

        $json = json_encode(
            $schema,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        );

        if ($json === false) {
            return '';
        }

        return '<script type="application/ld+json">' . "\n"
            . $json
            . "\n" . '</script>';
    }

    /**
     * Coleta URLs sociais válidas (http/https) de um array de usuário ou post.
     *
     * @param array<string, mixed> $source
     * @return list<string>
     */
    public static function collectSocialUrls(array $source, string $prefix = 'social_'): array
    {
        $urls = [];
        foreach (['x', 'linkedin', 'instagram'] as $network) {
            $raw = trim((string)($source[$prefix . $network] ?? ''));
            if ($raw === '') {
                continue;
            }
            $safe = BlockCompiler::sanitizeUrl($raw);
            if ($safe !== '' && (str_starts_with(strtolower($safe), 'https://') || str_starts_with(strtolower($safe), 'http://'))) {
                $urls[] = $safe;
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * Resolve o nome legível de uma categoria a partir do slug (com cache em memória e fallback).
     */
    private static function resolveCategoryName(string $slug): string
    {
        static $catMap = null;
        if ($catMap === null) {
            $catMap = [];
            try {
                $rows = ObjectCache::remember('all_active_categories', 86400, static function (): array {
                    $r = Database::fetchAll("SELECT slug, name FROM categories WHERE is_active = 1");
                    $m = [];
                    foreach ($r as $row) {
                        $m[$row['slug']] = $row;
                    }
                    return $m;
                }, 'categories');
                foreach ($rows as $s => $row) {
                    $catMap[$s] = (string)($row['name'] ?? $s);
                }
            } catch (\Throwable) {
                $catMap = [];
            }
        }

        if (!empty($catMap[$slug])) {
            return $catMap[$slug];
        }
        return ucwords(str_replace('-', ' ', $slug));
    }
}
