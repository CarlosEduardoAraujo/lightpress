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
        $contextType = (string)($context['type'] ?? '');

        // Páginas não indexáveis (busca interna e erro 404): apenas noindex, sem canonical
        if ($post === null && in_array($contextType, ['search', '404'], true)) {
            return '<meta name="robots" content="noindex, follow">';
        }

        $faviconRaw = (string)($appConfig['app']['favicon'] ?? '');
        $webpFavicon = !empty($faviconRaw) ? ImageProcessor::toWebpUrl($faviconRaw) : '/favicon.webp';
        if (!str_ends_with(strtolower($webpFavicon), '.webp')) {
            $webpFavicon = preg_replace('~\.[a-z0-9]+$~i', '.webp', $webpFavicon) ?? $webpFavicon;
        }
        $defaultFaviconImage = str_starts_with($webpFavicon, 'http')
            ? $webpFavicon
            : "{$canonicalOrigin}" . (str_starts_with($webpFavicon, '/') ? $webpFavicon : "/{$webpFavicon}");

        $emitCanonicalAndRobots = false;
        $robotsContent = 'index, max-snippet:-1, max-image-preview:large, max-video-preview:-1, follow';
        $imageAlt = '';
        $pageNum = max(1, (int)($context['page'] ?? 1));

        if ($post !== null) {
            $title = !empty($post['discover_title']) ? (string)$post['discover_title'] : (string)$post['title'];
            $description = !empty($post['seo_description']) ? (string)$post['seo_description'] : (string)($post['summary'] ?? '');
            $url = "{$canonicalOrigin}/" . rawurlencode((string)($post['slug'] ?? '')) . '/';
            $rawImage = !empty($post['featured_image']) ? (str_starts_with((string)$post['featured_image'], 'http') ? (string)$post['featured_image'] : "{$canonicalOrigin}/" . ltrim((string)$post['featured_image'], '/')) : '';
            // Forçar WebP para Open Graph e Twitter Cards (redes sociais como X/Twitter ainda não aceitam AVIF)
            $image = !empty($rawImage) ? ImageProcessor::toWebpUrl($rawImage) : '';
            $secureImageUrl = !empty($image) ? (preg_replace('~^http://~i', 'https://', $image) ?? '') : '';
            $avifImage = !empty($rawImage)
                ? (ImageProcessor::hasAvifVariant($rawImage, $post['featured_media_id'] ?? null) ? ImageProcessor::toAvifUrl($rawImage) : ImageProcessor::toWebpUrl($rawImage))
                : '';
            $type = 'article';
            $keywords = !empty($post['focus_keyword']) ? trim((string)$post['focus_keyword']) : (!empty($post['tags']) ? trim((string)$post['tags']) : '');
            $imgDimensions = !empty($image) ? self::getImageDimensions($image) : null;
            $imageAlt = $title;
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'author' && !empty($context['author']) && is_array($context['author'])) {
            $author = $context['author'];
            $authorUsername = (string)($author['username'] ?? '');
            $authorName = (string)($author['name'] ?? $authorUsername);
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $title = $authorName . (!empty($author['job_title']) ? ' - ' . $author['job_title'] : '') . ($pageNum > 1 ? " - Página {$pageNum}" : '') . " | {$siteName}";
            $description = !empty($author['bio'])
                ? (string)$author['bio']
                : "Perfil editorial, biografia e artigos publicados por {$authorName} no {$siteName}.";
            $url = "{$canonicalOrigin}/autor/" . rawurlencode($authorUsername) . '/' . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $rawAvatar = !empty($author['avatar']) ? (string)$author['avatar'] : '';
            if ($rawAvatar !== '') {
                $webpAvatar = ImageProcessor::toWebpUrl($rawAvatar);
                $image = str_starts_with($webpAvatar, 'http') ? $webpAvatar : "{$canonicalOrigin}/" . ltrim($webpAvatar, '/');
            } else {
                $image = $defaultFaviconImage;
            }
            $type = 'profile';
            $secureImageUrl = preg_replace('~^http://~i', 'https://', $image) ?? '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = $authorName;
            $robotsContent = 'index, max-snippet:-1, max-image-preview:large, follow';
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'page' && !empty($context['page']) && is_array($context['page'])) {
            $pg = $context['page'];
            $pgSlug = trim((string)($pg['slug'] ?? ''), '/');
            $pgSeoTitle = trim((string)($pg['seo_title'] ?? ''));
            $pgDiscoverTitle = trim((string)($pg['discover_title'] ?? ''));
            $pgTitle = trim((string)($pg['title'] ?? $siteName));
            $title = $pgDiscoverTitle !== '' ? $pgDiscoverTitle : ($pgSeoTitle !== '' ? $pgSeoTitle : $pgTitle);
            $description = !empty($pg['seo_description'])
                ? (string)$pg['seo_description']
                : (string)($appConfig['app']['description'] ?? '');
            $url = $pgSlug !== '' ? "{$canonicalOrigin}/" . rawurlencode($pgSlug) . '/' : "{$canonicalOrigin}/";
            $rawImage = !empty($pg['featured_image'])
                ? (str_starts_with((string)$pg['featured_image'], 'http') ? (string)$pg['featured_image'] : "{$canonicalOrigin}/" . ltrim((string)$pg['featured_image'], '/'))
                : '';
            if ($rawImage !== '') {
                $image = ImageProcessor::toWebpUrl($rawImage);
                $secureImageUrl = preg_replace('~^http://~i', 'https://', $image) ?? '';
                $avifImage = ImageProcessor::hasAvifVariant($rawImage, null) ? ImageProcessor::toAvifUrl($rawImage) : $image;
                $imgDimensions = self::getImageDimensions($image);
            } else {
                $image = $defaultFaviconImage;
                $secureImageUrl = '';
                $avifImage = '';
                $imgDimensions = null;
            }
            $type = 'website';
            $keywords = !empty($pg['focus_keyword']) ? trim((string)$pg['focus_keyword']) : '';
            $imageAlt = $title;
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'category' && !empty($context['category']) && is_array($context['category'])) {
            $cat = $context['category'];
            $catSlug = (string)($cat['slug'] ?? '');
            $catName = (string)($cat['name'] ?? $catSlug);
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $title = $catName . ($pageNum > 1 ? " - Página {$pageNum}" : '') . " | {$siteName}";
            $description = !empty($cat['description'])
                ? (string)$cat['description']
                : "Notícias, análises e publicações sobre {$catName} no {$siteName}.";
            $url = "{$canonicalOrigin}/categoria/" . rawurlencode($catSlug) . '/' . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $image = $defaultFaviconImage;
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = $catName;
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'tag' && !empty($context['tag_slug'])) {
            $tagSlug = (string)$context['tag_slug'];
            $tagName = (string)($context['tag_name'] ?? $tagSlug);
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $title = "#{$tagName}" . ($pageNum > 1 ? " - Página {$pageNum}" : '') . " | {$siteName}";
            $description = "Artigos, novidades e análises completas sobre #{$tagName} no {$siteName}.";
            $url = "{$canonicalOrigin}/tag/" . rawurlencode($tagSlug) . '/' . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $image = $defaultFaviconImage;
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = "#{$tagName}";
            $robotsContent = 'noindex, follow';
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'blog') {
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $title = 'Blog & Artigos' . ($pageNum > 1 ? " - Página {$pageNum}" : '') . " | {$siteName}";
            $description = !empty($appConfig['app']['description'])
                ? (string)$appConfig['app']['description']
                : "Artigos técnicos, guias e novidades do {$siteName}.";
            $url = "{$canonicalOrigin}/blog/" . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $image = $defaultFaviconImage;
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = $title;
            $emitCanonicalAndRobots = true;
        } elseif ($contextType === 'home') {
            $pageNum = max(1, (int)($context['page'] ?? 1));
            $siteDesc = !empty($appConfig['app']['description']) ? (string)$appConfig['app']['description'] : 'Portal de Notícias';
            $title = $siteName . ' - ' . $siteDesc . ($pageNum > 1 ? " - Página {$pageNum}" : '');
            $description = !empty($appConfig['app']['description'])
                ? (string)$appConfig['app']['description']
                : 'Notícias, coberturas em tempo real e análises aprofundadas com máxima velocidade.';
            $url = "{$canonicalOrigin}/" . ($pageNum > 1 ? "page/{$pageNum}/" : '');
            $image = $defaultFaviconImage;
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = $siteName;
            $emitCanonicalAndRobots = true;
        } else {
            $title = $siteName . ' - ' . (!empty($appConfig['app']['description']) ? (string)$appConfig['app']['description'] : 'Portal de Notícias');
            $description = !empty($appConfig['app']['description']) ? (string)$appConfig['app']['description'] : 'Notícias, coberturas em tempo real e análises aprofundadas com máxima velocidade.';
            $requestPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
            $url = "{$canonicalOrigin}" . (str_starts_with($requestPath, '/') ? $requestPath : "/{$requestPath}");
            $image = $defaultFaviconImage;
            $type = 'website';
            $secureImageUrl = '';
            $avifImage = '';
            $keywords = '';
            $imgDimensions = null;
            $imageAlt = $siteName;
        }

        $html = [];

        if ($emitCanonicalAndRobots) {
            if ($post === null && $pageNum >= 2) {
                $robotsContent = 'noindex, follow';
            }
            $html[] = "<meta name='robots' content='{$robotsContent}' />";
            if ($imgDimensions !== null) {
                $html[] = '<meta property="og:image:height" content="' . $imgDimensions['height'] . '" />';
                $html[] = '<meta property="og:image:width" content="' . $imgDimensions['width'] . '" />';
            }
            $html[] = '<link rel="canonical" href="' . Security::e($url) . '" />';
            if (!empty($description)) {
                $html[] = '<meta name="description" content="' . Security::e($description) . '">';
            }
        }

        // Open Graph
        $html[] = '<meta property="og:locale" content="pt_BR">';
        $html[] = '<meta property="og:site_name" content="' . Security::e($siteName) . '">';
        $html[] = '<meta property="og:title" content="' . Security::e($title) . '">';
        $html[] = '<meta property="og:description" content="' . Security::e($description) . '">';
        $html[] = '<meta property="og:url" content="' . Security::e($url) . '">';
        $html[] = '<meta property="og:type" content="' . Security::e($type) . '">';
        if (!empty($image)) {
            $html[] = '<meta property="og:image" content="' . Security::e($image) . '">';
            if (!empty($imageAlt)) {
                $html[] = '<meta property="og:image:alt" content="' . Security::e($imageAlt) . '">';
            }
            if (!empty($secureImageUrl) && ($post !== null || $contextType === 'page')) {
                $html[] = '<meta property="og:image:secure_url" content="' . Security::e($secureImageUrl) . '" />';
            }
        }

        // Twitter Cards
        $html[] = '<meta name="twitter:card" content="summary_large_image">';
        if ($post !== null || $contextType === 'page') {
            $html[] = '<meta name="twitter:url" content="' . Security::e($url) . '" />';
        }
        $html[] = '<meta name="twitter:title" content="' . Security::e($title) . '">';
        $html[] = '<meta name="twitter:description" content="' . Security::e($description) . '">';
        if (!empty($image)) {
            $html[] = '<meta name="twitter:image" content="' . Security::e($image) . '">';
        }

        if (!empty($avifImage) && ($post !== null || $contextType === 'page')) {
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
                $html[] = '<meta property="article:section" content="' . Security::e(self::resolveCategoryName((string)$post['category'])) . '">';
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

        $isCorporateTheme = false;
        try {
            $isCorporateTheme = (ThemeManager::getActiveThemeType() === 'corporate');
        } catch (\Throwable) {
            $isCorporateTheme = false;
        }

        // 1. WebSite Node
        $graph[] = [
            '@type' => 'WebSite',
            '@id' => $websiteId,
            'name' => $siteName,
            'description' => $appConfig['app']['description'] ?? '',
            'url' => "{$canonicalOrigin}/",
            'inLanguage' => 'pt-BR',
            'publisher' => ['@id' => $orgId],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => "{$canonicalOrigin}/busca/?q={search_term_string}",
                'query-input' => 'required name=search_term_string',
            ],
        ];

        // 2. Organization / NewsMediaOrganization (Publisher) Node
        $orgNode = [
            '@type' => $isCorporateTheme ? 'Organization' : 'NewsMediaOrganization',
            '@id' => $orgId,
            'name' => $siteName,
            'url' => "{$canonicalOrigin}/",
        ];
        if (!empty($appConfig['app']['description'])) {
            $orgNode['description'] = (string)$appConfig['app']['description'];
        }
        if (!$isCorporateTheme) {
            $foundingDate = trim((string)($appConfig['app']['founding_date'] ?? '2002'));
            if ($foundingDate !== '') {
                $orgNode['foundingDate'] = $foundingDate;
            }
        }
        if (!empty($appConfig['app']['favicon'])) {
            $fav = (string)$appConfig['app']['favicon'];
            $logoUrl = str_starts_with($fav, 'http') ? $fav : "{$canonicalOrigin}{$fav}";
            $logoDims = self::getImageDimensions($logoUrl);
            $orgNode['logo'] = [
                '@type' => 'ImageObject',
                'url' => $logoUrl,
                'width' => $logoDims['width'],
                'height' => $logoDims['height'],
            ];
        }
        $orgSameAs = self::collectOrgSameAs($appConfig);
        if (!empty($orgSameAs)) {
            $orgNode['sameAs'] = $orgSameAs;
        }
        if (!$isCorporateTheme) {
            $editorialPages = self::resolveEditorialPages();
            if (!empty($editorialPages['nossa-equipe'])) {
                $orgNode['masthead'] = "{$canonicalOrigin}/nossa-equipe/";
            }
            if (!empty($editorialPages['codigo-de-etica'])) {
                $orgNode['publishingPrinciples'] = "{$canonicalOrigin}/codigo-de-etica/";
                $orgNode['correctionsPolicy'] = "{$canonicalOrigin}/codigo-de-etica/";
            }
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

            $categorySlug = trim((string)($post['category'] ?? PostService::getDefaultCategory()));
            $categoryLabel = self::resolveCategoryName($categorySlug);

            // 3. BreadcrumbList para Artigo (4 níveis em temas corporate; 3 níveis em temas news)
            $breadcrumbItems = [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => "{$canonicalOrigin}/",
                ],
            ];
            $nextPos = 2;
            if ($isCorporateTheme) {
                $breadcrumbItems[] = [
                    '@type' => 'ListItem',
                    'position' => $nextPos++,
                    'name' => 'Blog',
                    'item' => "{$canonicalOrigin}/blog/",
                ];
            }
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => $nextPos++,
                'name' => $categoryLabel,
                'item' => "{$canonicalOrigin}/categoria/" . rawurlencode($categorySlug) . '/',
            ];
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => $nextPos,
                'name' => (string)$post['title'],
                'item' => $postUrl,
            ];
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$postUrl}#breadcrumb",
                'itemListElement' => $breadcrumbItems,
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

            // 5. Article Node (TechArticle em temas corporate; NewsArticle em temas news)
            $description = !empty($post['seo_description']) ? (string)$post['seo_description'] : (string)($post['summary'] ?? '');
            $article = [
                '@type' => $isCorporateTheme ? 'TechArticle' : 'NewsArticle',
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
                'inLanguage' => 'pt-BR',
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

            // Tags -> mentions (sem url apontando para /tag/ noindex) e keywords
            if (!empty($post['tags'])) {
                $mentions = [];
                $keywordsList = [];
                foreach (explode(',', (string)$post['tags']) as $rawTag) {
                    $tagName = trim($rawTag);
                    if ($tagName === '') {
                        continue;
                    }
                    $keywordsList[] = $tagName;
                    $mentions[] = [
                        '@type' => 'Thing',
                        'name' => $tagName,
                    ];
                }
                if (!empty($keywordsList)) {
                    $article['keywords'] = array_values(array_unique($keywordsList));
                }
                if (!empty($mentions)) {
                    $article['mentions'] = $mentions;
                }
            }

            // Fontes primárias citadas no corpo do artigo -> citation (E-E-A-T) + wordCount
            $contentHtml = (string)($post['content_html'] ?? '');
            $plainText = trim(preg_replace('/\s+/u', ' ', strip_tags($contentHtml)) ?? '');
            if ($plainText !== '') {
                $wordCount = count(preg_split('/\s+/u', $plainText, -1, PREG_SPLIT_NO_EMPTY) ?: []);
                if ($wordCount > 0) {
                    $article['wordCount'] = $wordCount;
                }
            }
            $citations = self::extractCitationsFromHtml($contentHtml, $canonicalOrigin);
            if (!empty($citations)) {
                $article['citation'] = $citations;
            }

            // AEO / Assistentes de voz: SpeakableSpecification apontando para H1 e bloco Em Resumo
            $article['speakable'] = [
                '@type' => 'SpeakableSpecification',
                'cssSelector' => ['h1', '.lp-key-takeaways'],
            ];

            $graph[] = $article;

            // 6. FAQPage Node (somente se houver blocos <details> visíveis no HTML)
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
            $catPageNode = [
                '@type' => 'CollectionPage',
                '@id' => "{$catUrl}#webpage",
                'url' => $catUrl,
                'name' => "{$catName} | {$siteName}",
                'inLanguage' => 'pt-BR',
                'isPartOf' => ['@id' => $websiteId],
                'about' => [
                    '@type' => 'Thing',
                    'name' => $catName,
                ],
            ];
            if (!empty($cat['description'])) {
                $catPageNode['description'] = (string)$cat['description'];
            }
            $graph[] = $catPageNode;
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
        } elseif (($context['type'] ?? '') === 'blog') {
            $blogUrl = "{$canonicalOrigin}/blog/";
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => "{$blogUrl}#breadcrumb",
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$canonicalOrigin}/"],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $blogUrl],
                ],
            ];
        } elseif (($context['type'] ?? '') === 'page' && !empty($context['page']) && is_array($context['page'])) {
            $pg = $context['page'];
            $pgSlug = trim((string)($pg['slug'] ?? ''), '/');
            $pgTitle = (string)($pg['title'] ?? $siteName);
            $pgUrl = $pgSlug !== '' ? "{$canonicalOrigin}/" . rawurlencode($pgSlug) . '/' : "{$canonicalOrigin}/";
            $graph[] = [
                '@type' => 'WebPage',
                '@id' => "{$pgUrl}#webpage",
                'url' => $pgUrl,
                'name' => !empty($pg['seo_title']) ? (string)$pg['seo_title'] : $pgTitle,
                'isPartOf' => ['@id' => $websiteId],
            ];
            if (empty($context['custom_breadcrumb'])) {
                $graph[] = [
                    '@type' => 'BreadcrumbList',
                    '@id' => "{$pgUrl}#breadcrumb",
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => "{$canonicalOrigin}/"],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $pgTitle, 'item' => $pgUrl],
                    ],
                ];
            }

            // FAQPage e VideoObject automáticos também em páginas institucionais / serviços (AEO)
            $pgContentHtml = (string)($pg['content_html'] ?? '');
            $pgFaqs = BlockCompiler::extractFaqsFromHtml($pgContentHtml);
            if (!empty($pgFaqs)) {
                $pgMainEntity = [];
                foreach ($pgFaqs as $faq) {
                    $pgMainEntity[] = [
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
                    '@id' => "{$pgUrl}#faq",
                    'mainEntity' => $pgMainEntity,
                ];
            }

            $pgVideoIds = BlockCompiler::extractYouTubeIds($pgContentHtml);
            if (!empty($pgVideoIds)) {
                $pgDesc = !empty($pg['seo_description']) ? trim((string)$pg['seo_description']) : $pgTitle;
                $pgPubIso = !empty($pg['updated_at']) && ($pts = strtotime((string)$pg['updated_at'])) !== false
                    ? date('c', $pts)
                    : date('c');
                foreach ($pgVideoIds as $ytId) {
                    $graph[] = [
                        '@type' => 'VideoObject',
                        '@id' => "{$pgUrl}#video-{$ytId}",
                        'name' => $pgTitle,
                        'description' => $pgDesc,
                        'thumbnailUrl' => [
                            "https://i.ytimg.com/vi/{$ytId}/maxresdefault.jpg",
                            "https://i.ytimg.com/vi/{$ytId}/hqdefault.jpg",
                        ],
                        'uploadDate' => $pgPubIso,
                        'embedUrl' => "https://www.youtube-nocookie.com/embed/{$ytId}",
                    ];
                }
            }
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
    public static function resolveCategoryName(string $slug): string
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

    /**
     * Coleta URLs sociais oficiais do portal a partir das opções do tema ativo e da configuração.
     *
     * @param array<string, mixed> $appConfig
     * @return list<string>
     */
    private static function collectOrgSameAs(array $appConfig): array
    {
        $candidates = [];
        if (!empty($appConfig['app']['same_as']) && is_array($appConfig['app']['same_as'])) {
            $candidates = $appConfig['app']['same_as'];
        }

        $optionKeys = [
            'instagram_url',
            'social_instagram_url',
            'youtube_url',
            'social_youtube_url',
            'x_url',
            'social_x_url',
            'twitter_url',
            'facebook_url',
            'linkedin_url',
            'social_linkedin_url',
            'whatsapp_url',
        ];
        try {
            foreach ($optionKeys as $key) {
                $val = trim((string)ThemeManager::option($key, ''));
                if ($val !== '') {
                    $candidates[] = $val;
                }
            }
        } catch (\Throwable) {
            // Fallback seguro caso ThemeManager não esteja inicializado em contexto isolado
        }

        $urls = [];
        foreach ($candidates as $raw) {
            $safe = BlockCompiler::sanitizeUrl(trim((string)$raw));
            if ($safe !== '' && (str_starts_with(strtolower($safe), 'https://') || str_starts_with(strtolower($safe), 'http://'))) {
                $urls[] = $safe;
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * Verifica páginas institucionais publicadas usadas em NewsMediaOrganization (masthead e publishingPrinciples).
     *
     * @return array<string, bool>
     */
    private static function resolveEditorialPages(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $cached = [];
        try {
            $rows = ObjectCache::remember('seo_org_editorial_pages', 86400, static function (): array {
                return Database::fetchAll(
                    "SELECT slug FROM pages WHERE slug IN ('nossa-equipe', 'codigo-de-etica') AND status = 'published'"
                );
            }, 'pages');
            foreach ($rows as $row) {
                if (!empty($row['slug'])) {
                    $cached[(string)$row['slug']] = true;
                }
            }
        } catch (\Throwable) {
            $cached = [];
        }
        return $cached;
    }

    /**
     * Extrai URLs externas de fontes citadas no corpo HTML do artigo para o campo `citation` do NewsArticle JSON-LD.
     * Ignora links internos do próprio domínio, redes sociais genéricas de compartilhamento e URLs inválidas.
     *
     * @return list<string>
     */
    public static function extractCitationsFromHtml(string $html, string $canonicalOrigin): array
    {
        if (trim($html) === '' || stripos($html, 'href=') === false) {
            return [];
        }

        $originHost = strtolower((string)(parse_url($canonicalOrigin, PHP_URL_HOST) ?: ''));
        $originHostNoWww = preg_replace('/^www\./i', '', $originHost) ?? $originHost;

        $excludedHosts = [
            'wa.me',
            'api.whatsapp.com',
            't.me',
            'twitter.com',
            'x.com',
            'facebook.com',
            'www.facebook.com',
            'instagram.com',
            'www.instagram.com',
            'linkedin.com',
            'www.linkedin.com',
            'youtube.com',
            'www.youtube.com',
            'youtu.be',
        ];

        $citations = [];
        if (preg_match_all('~<a\b[^>]*\bhref=(["\'])(https?://[^"\']+)\1~i', $html, $matches)) {
            foreach ($matches[2] as $rawHref) {
                $safeUrl = BlockCompiler::sanitizeUrl(html_entity_decode($rawHref, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($safeUrl === '') {
                    continue;
                }
                $decodedUrl = html_entity_decode($safeUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $host = strtolower((string)(parse_url($decodedUrl, PHP_URL_HOST) ?: ''));
                if ($host === '') {
                    continue;
                }
                $hostNoWww = preg_replace('/^www\./i', '', $host) ?? $host;
                if ($originHostNoWww !== '' && $hostNoWww === $originHostNoWww) {
                    continue;
                }
                if (in_array($host, $excludedHosts, true) || in_array($hostNoWww, $excludedHosts, true)) {
                    continue;
                }
                if (!in_array($decodedUrl, $citations, true)) {
                    $citations[] = $decodedUrl;
                }
                if (count($citations) >= 15) {
                    break;
                }
            }
        }

        return $citations;
    }

    /**
     * Renderiza um Sumário (Table of Contents) acessível e colapsável a partir dos cabeçalhos h2/h3.
     * Retorna string vazia quando o conteúdo possui menos de $minItems seções.
     */
    public static function renderTocHtml(string $html, int $minItems = 3, string $label = 'Neste artigo'): string
    {
        $items = BlockCompiler::extractTocFromHtml($html, $minItems);
        if (empty($items)) {
            return '';
        }

        $hasNumberedHeadings = false;
        foreach ($items as $item) {
            if ($item['level'] === 2 && preg_match('/^\d+[\.\)]\s+/', $item['text']) === 1) {
                $hasNumberedHeadings = true;
                break;
            }
        }
        $listClass = $hasNumberedHeadings ? 'lp-toc-list lp-toc-list-plain' : 'lp-toc-list';

        $out = '<nav class="lp-toc" aria-label="Sumário do conteúdo">'
            . '<details class="lp-toc-details" open>'
            . '<summary class="lp-toc-summary">' . Security::e($label) . '</summary>'
            . '<ol class="' . $listClass . '">';

        foreach ($items as $item) {
            $cls = $item['level'] === 3 ? ' class="lp-toc-sub"' : '';
            $out .= '<li' . $cls . '><a href="#' . Security::e($item['id']) . '">' . Security::e($item['text']) . '</a></li>';
        }

        $out .= '</ol></details></nav>';
        return $out;
    }
}
