<?php
declare(strict_types=1);

/**
 * LightPress / SpeedPress - Ponto Único de Entrada Público (Front Controller)
 */

// Fast-Path de Alta Performance para POST /api/view/{id} e POST /api/view/page/{id} (PERF-03)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($rawPath) && preg_match('~^/api/view/(?:(page)/)?([0-9]+)/?$~', $rawPath, $matches)) {
        if ($matches[1] === 'page') {
            $_GET['type'] = 'page';
        }
        $_GET['id'] = (int)$matches[2];
        require __DIR__ . '/api/view.php';
        exit;
    }
}

// Injeção de Cabeçalhos HTTP de Segurança Defensivos
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; script-src 'self' https://static.cloudflareinsights.com; connect-src 'self' https://cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com; object-src 'none'; base-uri 'self'; frame-ancestors 'self';");
}

// Inicialização do Core
$config = require dirname(__DIR__) . '/core/bootstrap.php';

use LightPress\Core\AgentDiscovery;
use LightPress\Core\Database;
use LightPress\Core\Hook;
use LightPress\Core\ImageProcessor;
use LightPress\Core\MarkdownExporter;
use LightPress\Core\ObjectCache;
use LightPress\Core\PostService;
use LightPress\Core\Router;
use LightPress\Core\Security;
use LightPress\Core\Settings;
use LightPress\Core\ThemeManager;
use LightPress\Core\WebSubService;

// Auto-promoção de matérias agendadas cujo horário já foi atingido
PostService::promoteScheduledPosts();

$basePath = $config['app']['base_path'] ?? (parse_url($config['app']['canonical_origin'] ?? '', PHP_URL_PATH) ?: '');
$router = new Router($basePath);
if (PHP_SAPI === 'cli' && !empty($GLOBALS['lightpress_testing'])) {
    $router->setTestingMode(true);
}

// Rota 1: Home Grid (Últimas notícias ou Home Institucional conforme o tema ativo)
$router->get('/', function () use ($config, $router): void {
    header('X-Accel-Expires: 300'); // TTL reduzido de 5m no FastCGI Cache para listagens dinâmicas (LP-09)
    $query = Security::getSafeString($_GET, 'q');
    if (!empty($query)) {
        $router->redirect('/busca/?q=' . urlencode($query), 302);
        return;
    }

    // Se o tema ativo for corporativo, renderiza a Home institucional empresarial
    if (ThemeManager::getActiveThemeType() === 'corporate') {
        $nowUtc = gmdate('Y-m-d H:i:s');
        
        // Página estática opcional vinculada à Home
        $staticPageId = (int)ThemeManager::option('home_static_page_id', 0);
        $staticPage = null;
        if ($staticPageId > 0) {
            $staticPage = ObjectCache::remember("theme_home_static_page:{$staticPageId}", 86400, function () use ($staticPageId): ?array {
                $pg = Database::fetchOne("SELECT * FROM pages WHERE id = ? AND status = 'published' LIMIT 1", [$staticPageId]);
                return $pg ?: null;
            }, 'pages');
        }

        // Posts recentes opcionais para a seção de notícias do tema corporativo
        $showRecent = ThemeManager::option('show_recent_posts', true);
        $recentPosts = [];
        if (!empty($showRecent)) {
            $recentPosts = ObjectCache::remember('corporate_home_recent_posts', 300, function () use ($nowUtc): array {
                return Database::fetchAll(
                    "SELECT p.id, p.slug, p.title, p.summary, p.category, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
                     FROM posts p
                     LEFT JOIN users u ON u.id = p.user_id
                     WHERE p.status = 'published' AND p.published_at <= ?
                     ORDER BY p.published_at DESC LIMIT 3",
                    [$nowUtc]
                );
            }, 'posts');

            $recentImages = array_filter(array_column($recentPosts, 'featured_image'));
            if (!empty($recentImages)) {
                ImageProcessor::preloadDescriptions($recentImages);
            }
        }

        $pageTitle = $config['app']['name'] . ' - ' . ThemeManager::option('hero_title', (!empty($config['app']['description']) ? $config['app']['description'] : 'Inovação & Excelência'));
        $seoContext = ['type' => 'home', 'page' => 1];
        require ThemeManager::getTemplateFile('home.php');
        return;
    }

    $nowUtc = gmdate('Y-m-d H:i:s');
    $perPage = 12;
    
    // Buscar até 4 artigos em destaque principal com cache seguro em memória (Redis/ObjectCache)
    $featuredPosts = ObjectCache::remember('home_featured_posts', 300, function () use ($nowUtc): array {
        $featured = Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, LENGTH(p.content_html) AS content_len, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.is_featured = 1 AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT 4",
            [$nowUtc]
        );

        // Se houver menos de 4 marcados com is_featured, completa com as matérias publicadas mais recentes
        $featuredIds = array_map('intval', array_column($featured, 'id'));
        if (count($featured) < 4) {
            $needed = 4 - count($featured);
            $excludeSql = !empty($featuredIds) ? "AND p.id NOT IN (" . implode(',', $featuredIds) . ")" : "";
            $extraPosts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, LENGTH(p.content_html) AS content_len, u.name AS author_name
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? {$excludeSql}
                 ORDER BY p.published_at DESC LIMIT {$needed}",
                [$nowUtc]
            );
            $featured = array_merge($featured, $extraPosts);
        }
        return $featured;
    }, 'posts');

    // Total de posts para cálculo de paginação
    $totalPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts');
    $totalPages = (int)ceil($totalPosts / $perPage);
    $currentPage = 1;

    // Buscar publicações para o feed principal da página 1 (sem MEDIUMTEXT content_html)
    $posts = ObjectCache::remember('home_feed_posts_p1', 300, function () use ($nowUtc, $perPage): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ?",
            [$nowUtc, $perPage]
        );
    }, 'posts');

    // Pré-carregamento em lote de metadados das imagens da home (Batch Loading O(1))
    $allImages = array_filter(array_merge(
        array_column($featuredPosts, 'featured_image'),
        array_column($posts, 'featured_image')
    ));
    if (!empty($allImages)) {
        ImageProcessor::preloadDescriptions($allImages);
    }

    $pageTitle = $config['app']['name'] . ' - ' . (!empty($config['app']['description']) ? $config['app']['description'] : 'Portal de Notícias');
    $seoContext = ['type' => 'home', 'page' => $currentPage];
    require ThemeManager::getTemplateFile('home.php');
});

// Rota 2: Home Paginada (/page/{page}/)
$router->get('/page/{page}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache (LP-09)
    $page = min(100000, max(2, (int)($params['page'] ?? 2)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');

    $totalPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts');
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));

    if ($page > $totalPages) {
        http_response_code(404);
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $offset = ($page - 1) * $perPage;
    $currentPage = $page;

    $fetchHomePage = static function () use ($nowUtc, $perPage, $offset): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
            [$nowUtc, (int)$perPage, (int)$offset]
        );
    };
    $posts = ($page <= 5)
        ? ObjectCache::remember("home_feed_posts_p{$page}", 300, $fetchHomePage, 'posts')
        : $fetchHomePage();

    $pageImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($pageImages)) {
        ImageProcessor::preloadDescriptions($pageImages);
    }

    $featuredPosts = []; // Apenas na primeira página há o mosaico de 4 destaques
    $pageTitle = "Página {$page} - " . $config['app']['name'];
    $seoContext = ['type' => 'home', 'page' => $currentPage];
    require ThemeManager::getTemplateFile('home.php');
});

// Rota Nova: Listagem de Artigos do Blog (/blog/)
$router->get('/blog/', function () use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache
    $nowUtc = gmdate('Y-m-d H:i:s');
    $perPage = 12;

    $totalPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts');
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));
    $currentPage = 1;

    $posts = ObjectCache::remember('blog_feed_posts_p1', 300, function () use ($nowUtc, $perPage): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ?",
            [$nowUtc, $perPage]
        );
    }, 'posts');

    $allImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($allImages)) {
        ImageProcessor::preloadDescriptions($allImages);
    }

    $pageTitle = 'Blog & Artigos - ' . $config['app']['name'];
    $seoContext = ['type' => 'blog', 'page' => $currentPage];
    require ThemeManager::getTemplateFile('blog.php');
});

// Rota Nova: Listagem Paginada do Blog (/blog/page/{page}/)
$router->get('/blog/page/{page}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache
    $page = min(100000, max(2, (int)($params['page'] ?? 2)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');

    $totalPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts');
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));

    if ($page > $totalPages) {
        http_response_code(404);
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $offset = ($page - 1) * $perPage;
    $currentPage = $page;

    $fetchBlogPage = static function () use ($nowUtc, $perPage, $offset): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
            [$nowUtc, (int)$perPage, (int)$offset]
        );
    };
    $posts = ($page <= 5)
        ? ObjectCache::remember("blog_feed_posts_p{$page}", 300, $fetchBlogPage, 'posts')
        : $fetchBlogPage();

    $pageImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($pageImages)) {
        ImageProcessor::preloadDescriptions($pageImages);
    }

    $pageTitle = "Blog & Artigos - Página {$page} - " . $config['app']['name'];
    $seoContext = ['type' => 'blog', 'page' => $currentPage];
    require ThemeManager::getTemplateFile('blog.php');
});

// Rota 3: Listagem por Categoria (/categoria/{slug}/)
$router->get('/categoria/{slug}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache (LP-09)
    $categorySlug = $params['slug'] ?? '';
    $nowUtc = gmdate('Y-m-d H:i:s');
    $perPage = 12;

    $activeCategories = ObjectCache::remember('all_active_categories', 86400, function (): array {
        $rows = Database::fetchAll("SELECT * FROM categories WHERE is_active = 1");
        $map = [];
        foreach ($rows as $row) {
            $map[$row['slug']] = $row;
        }
        return $map;
    }, 'categories');

    $category = $activeCategories[$categorySlug] ?? null;

    if (!$category) {
        if (!headers_sent()) {
            http_response_code(404);
        }
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $totalPosts = (int)ObjectCache::remember("cat_total:{$categorySlug}", 300, function () use ($categorySlug, $nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= ?",
            [$categorySlug, $nowUtc]
        );
    }, 'posts');

    if ($totalPosts === 0) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 60');
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $totalPages = (int)ceil($totalPosts / $perPage);
    $currentPage = 1;

    $posts = ObjectCache::remember("cat_posts:{$categorySlug}:p1", 300, function () use ($categorySlug, $nowUtc, $perPage): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.category = ? AND p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ?",
            [$categorySlug, $nowUtc, (int)$perPage]
        );
    }, 'posts');

    $catImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($catImages)) {
        ImageProcessor::preloadDescriptions($catImages);
    }

    $pageTitle = $category['name'] . ' - ' . $config['app']['name'];
    $seoContext = ['type' => 'category', 'category' => $category, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('category.php');
});

// Rota 4: Listagem Paginada de Categoria (/categoria/{slug}/page/{page}/)
$router->get('/categoria/{slug}/page/{page}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache (LP-09)
    $categorySlug = $params['slug'] ?? '';
    $page = min(100000, max(2, (int)($params['page'] ?? 2)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');

    $activeCategories = ObjectCache::remember('all_active_categories', 86400, function (): array {
        $rows = Database::fetchAll("SELECT * FROM categories WHERE is_active = 1");
        $map = [];
        foreach ($rows as $row) {
            $map[$row['slug']] = $row;
        }
        return $map;
    }, 'categories');

    $category = $activeCategories[$categorySlug] ?? null;

    if (!$category) {
        if (!headers_sent()) {
            http_response_code(404);
        }
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $totalPosts = (int)ObjectCache::remember("cat_total:{$categorySlug}", 300, function () use ($categorySlug, $nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= ?",
            [$categorySlug, $nowUtc]
        );
    }, 'posts');
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));

    if ($page > $totalPages) {
        http_response_code(404);
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $offset = ($page - 1) * $perPage;
    $currentPage = $page;

    $fetchCatPage = static function () use ($categorySlug, $nowUtc, $perPage, $offset): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.category = ? AND p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
            [$categorySlug, $nowUtc, (int)$perPage, (int)$offset]
        );
    };
    $posts = ($page <= 5)
        ? ObjectCache::remember("cat_posts:{$categorySlug}:p{$page}", 300, $fetchCatPage, 'posts')
        : $fetchCatPage();

    $catImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($catImages)) {
        ImageProcessor::preloadDescriptions($catImages);
    }

    $featuredPosts = []; // Apenas na primeira página há o mosaico de destaques
    $pageTitle = $category['name'] . " - Página {$page} - " . $config['app']['name'];
    $seoContext = ['type' => 'category', 'category' => $category, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('category.php');
});

// Rota 5: Busca Pública de Notícias (/busca/)
$router->get('/busca/', function () use ($config): void {
    header('X-Accel-Expires: 60'); // TTL 1m FastCGI Cache para buscas (LP-09)
    $query = Security::getSafeString($_GET, 'q');
    $page = min(10000, max(1, (int)($_GET['page'] ?? 1)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');
    $safeQuery = Security::escapeLike($query);
    $searchTerm = "%{$safeQuery}%";

    $posts = [];
    $totalPosts = 0;

    if (strlen($query) >= 2) {
        $fetchSearchPage = static function () use ($config, $query, $page, $perPage, $nowUtc, $searchTerm): array {
            $driver = $config['database']['driver'] ?? 'mysql';
            $boolQuery = '';
            $totalPosts = 0;

            if ($driver === 'mysql') {
                try {
                    $words = array_filter(preg_split('/\s+/', $query) ?: []);
                    foreach ($words as $w) {
                        $cleanW = preg_replace('/[+\-><()~*\"@]+/', '', $w);
                        if (strlen($cleanW) >= 2) {
                            $boolQuery .= "+{$cleanW}* ";
                        }
                    }
                    $boolQuery = trim($boolQuery);

                    if (!empty($boolQuery)) {
                        $totalPosts = (int)Database::fetchValue(
                            "SELECT COUNT(*)
                             FROM posts p
                             WHERE p.status = 'published' AND p.published_at <= ?
                               AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)",
                            [$nowUtc, $boolQuery]
                        );
                    }
                } catch (\Throwable) {
                    $totalPosts = 0;
                }
            }

            $useLike = false;
            if ($totalPosts === 0) {
                $totalPosts = (int)Database::fetchValue(
                    "SELECT COUNT(*)
                     FROM posts p
                     WHERE p.status = 'published' AND p.published_at <= ? 
                       AND (p.title LIKE ? OR p.summary LIKE ? OR p.tags LIKE ?)",
                    [$nowUtc, $searchTerm, $searchTerm, $searchTerm]
                );
                $useLike = true;
            }

            $totalPages = (int)ceil($totalPosts / $perPage);
            if ($page > max(1, $totalPages)) {
                return ['total' => $totalPosts, 'posts' => [], 'out_of_range' => true];
            }

            $offset = ($page - 1) * $perPage;
            $posts = [];

            if ($totalPosts > 0) {
                if (!$useLike && !empty($boolQuery)) {
                    $posts = Database::fetchAll(
                        "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
                         FROM posts p
                         LEFT JOIN users u ON u.id = p.user_id
                         WHERE p.status = 'published' AND p.published_at <= ?
                           AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)
                         ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
                        [$nowUtc, $boolQuery, (int)$perPage, (int)$offset]
                    );
                } else {
                    $posts = Database::fetchAll(
                        "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
                         FROM posts p
                         LEFT JOIN users u ON u.id = p.user_id
                         WHERE p.status = 'published' AND p.published_at <= ? 
                           AND (p.title LIKE ? OR p.summary LIKE ? OR p.tags LIKE ?)
                         ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
                        [$nowUtc, $searchTerm, $searchTerm, $searchTerm, (int)$perPage, (int)$offset]
                    );
                }
            }

            return ['total' => $totalPosts, 'posts' => $posts, 'out_of_range' => false];
        };

        $searchCacheKey = 'web_search:' . md5(mb_strtolower($query) . ":{$page}:{$perPage}");
        $searchResult = ($page <= 5)
            ? ObjectCache::remember($searchCacheKey, 60, $fetchSearchPage, 'posts')
            : $fetchSearchPage();

        if (!empty($searchResult['out_of_range'])) {
            http_response_code(404);
            $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
            $seoContext = ['type' => '404'];
            require ThemeManager::getTemplateFile('404.php');
            return;
        }

        $totalPosts = (int)$searchResult['total'];
        $posts = $searchResult['posts'];
    } else {
        $totalPages = 0;
        if ($page > 1) {
            http_response_code(404);
            $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
            $seoContext = ['type' => '404'];
            require ThemeManager::getTemplateFile('404.php');
            return;
        }
    }

    $totalPages = (int)ceil($totalPosts / $perPage);
    $currentPage = $page;
    $pageTitle = $page > 1
        ? "Busca: {$query} - Página {$page} - " . $config['app']['name']
        : "Busca: {$query} - " . $config['app']['name'];

    $searchImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($searchImages)) {
        ImageProcessor::preloadDescriptions($searchImages);
    }

    $seoContext = ['type' => 'search', 'query' => $query, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('search.php');
});

// Rota 5-Paginada: Redirecionamento canônico de compatibilidade para /busca/page/{page}/
$router->get('/busca/page/{page}/', function (array $params) use ($router): void {
    $page = max(1, (int)($params['page'] ?? 1));
    $query = Security::getSafeString($_GET, 'q');
    $target = '/busca/?q=' . urlencode($query) . ($page > 1 ? '&page=' . $page : '');
    $router->redirect($target, 301);
    return;
});

// Rota 5b: Listagem por Tag (/tag/{tag}/)
$router->get('/tag/{tag}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache (LP-09)
    $tagRaw = (string)($params['tag'] ?? '');
    $nowUtc = gmdate('Y-m-d H:i:s');
    $perPage = 12;

    $tagClean = trim(str_replace('-', ' ', $tagRaw));
    if ($tagClean === '' || strlen($tagRaw) > 100 || !preg_match('/^[a-zA-Z0-9._-]+$/u', $tagRaw)) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 60');
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $tagCacheKey = "tag_page:{$tagRaw}:p1";
    $tagCacheData = ObjectCache::get($tagCacheKey, 'posts');
    if (!is_array($tagCacheData)) {
        $isSqlite = Database::getDriver() === 'sqlite';
        $useFulltext = false;
        $boolQuery = '';
        $tagCondition = '';
        $tagCriteria = [];

        if ($isSqlite) {
            $tagCondition = "((',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ? OR (',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ?)";
            $tagCriteria = ['%,' . Security::escapeLike($tagClean) . ',%', '%,' . Security::escapeLike($tagRaw) . ',%'];
            $totalPosts = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM posts p WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}",
                array_merge([$nowUtc], $tagCriteria)
            );
        } else {
            // No MySQL, extrai termos com >= 3 caracteres para pré-filtragem via índice FULLTEXT
            $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', $tagClean) ?: []);
            $fulltextWords = [];
            foreach ($words as $w) {
                if (mb_strlen($w) >= 3) {
                    $fulltextWords[] = "+{$w}*";
                }
            }

            $totalPosts = 0;
            if (!empty($fulltextWords)) {
                $boolQuery = implode(' ', $fulltextWords);
                try {
                    $totalPosts = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM posts p 
                         WHERE p.status = 'published' AND p.published_at <= ? 
                           AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)
                           AND (FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)",
                        [$nowUtc, $boolQuery, $tagClean, $tagRaw]
                    );
                    if ($totalPosts > 0) {
                        $useFulltext = true;
                    }
                } catch (\Throwable) {
                    $totalPosts = 0;
                }
            }

            // Fallback para FIND_IN_SET puro se FULLTEXT não foi usado, falhou ou retornou 0
            if (!$useFulltext) {
                $tagCondition = "(FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)";
                $tagCriteria = [$tagClean, $tagRaw];
                $totalPosts = (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts p WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}",
                    array_merge([$nowUtc], $tagCriteria)
                );
            }
        }

        if ($totalPosts === 0) {
            $posts = [];
        } elseif ($isSqlite) {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}
                 ORDER BY p.published_at DESC LIMIT ?",
                array_merge([$nowUtc], $tagCriteria, [(int)$perPage])
            );
        } elseif ($useFulltext) {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? 
                   AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)
                   AND (FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)
                 ORDER BY p.published_at DESC LIMIT ?",
                [$nowUtc, $boolQuery, $tagClean, $tagRaw, (int)$perPage]
            );
        } else {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}
                 ORDER BY p.published_at DESC LIMIT ?",
                array_merge([$nowUtc], $tagCriteria, [(int)$perPage])
            );
        }

        $tagCacheData = ['total' => $totalPosts, 'posts' => $posts];
        // Evita poluição de cache com tags inexistentes/vazias (AUD-SEC-03)
        if ($totalPosts > 0) {
            ObjectCache::set($tagCacheKey, $tagCacheData, 'posts', 300);
        }
    }

    $totalPosts = (int)$tagCacheData['total'];
    $posts = $tagCacheData['posts'];

    if ($totalPosts === 0 || empty($posts)) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 60');
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $totalPages = (int)ceil($totalPosts / $perPage);
    $currentPage = 1;

    $tagName = ucwords($tagClean);
    $pageTitle = "Tópico: #{$tagName} - " . $config['app']['name'];

    $tagImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($tagImages)) {
        ImageProcessor::preloadDescriptions($tagImages);
    }

    $seoContext = ['type' => 'tag', 'tag_slug' => $tagRaw, 'tag_name' => $tagName, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('tag.php');
});

// Rota 5c: Listagem Paginada de Tag (/tag/{tag}/page/{page}/)
$router->get('/tag/{tag}/page/{page}/', function (array $params) use ($config): void {
    header('X-Accel-Expires: 300'); // TTL 5m FastCGI Cache (LP-09)
    $tagRaw = $params['tag'] ?? '';
    $page = min(100000, max(2, (int)($params['page'] ?? 2)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');

    $tagClean = trim(str_replace('-', ' ', $tagRaw));
    if ($tagClean === '' || strlen($tagRaw) > 100 || !preg_match('/^[a-zA-Z0-9._-]+$/u', $tagRaw)) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 60');
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $fetchTagPage = static function () use ($tagRaw, $tagClean, $page, $perPage, $nowUtc): array {
        $isSqlite = Database::getDriver() === 'sqlite';
        $useFulltext = false;
        $boolQuery = '';
        $tagCondition = '';
        $tagCriteria = [];

        if ($isSqlite) {
            $tagCondition = "((',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ? OR (',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ?)";
            $tagCriteria = ['%,' . Security::escapeLike($tagClean) . ',%', '%,' . Security::escapeLike($tagRaw) . ',%'];
            $totalPosts = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM posts p WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}",
                array_merge([$nowUtc], $tagCriteria)
            );
        } else {
            // No MySQL, extrai termos com >= 3 caracteres para pré-filtragem via índice FULLTEXT
            $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', $tagClean) ?: []);
            $fulltextWords = [];
            foreach ($words as $w) {
                if (mb_strlen($w) >= 3) {
                    $fulltextWords[] = "+{$w}*";
                }
            }

            $totalPosts = 0;
            if (!empty($fulltextWords)) {
                $boolQuery = implode(' ', $fulltextWords);
                try {
                    $totalPosts = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM posts p 
                         WHERE p.status = 'published' AND p.published_at <= ? 
                           AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)
                           AND (FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)",
                        [$nowUtc, $boolQuery, $tagClean, $tagRaw]
                    );
                    if ($totalPosts > 0) {
                        $useFulltext = true;
                    }
                } catch (\Throwable) {
                    $totalPosts = 0;
                }
            }

            // Fallback para FIND_IN_SET puro se FULLTEXT não foi usado, falhou ou retornou 0
            if (!$useFulltext) {
                $tagCondition = "(FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)";
                $tagCriteria = [$tagClean, $tagRaw];
                $totalPosts = (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts p WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}",
                    array_merge([$nowUtc], $tagCriteria)
                );
            }
        }

        $totalPages = max(1, (int)ceil($totalPosts / $perPage));
        if ($page > $totalPages) {
            return ['total' => $totalPosts, 'posts' => []];
        }

        $offset = ($page - 1) * $perPage;
        if ($isSqlite) {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}
                 ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
                array_merge([$nowUtc], $tagCriteria, [(int)$perPage, (int)$offset])
            );
        } elseif ($useFulltext) {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? 
                   AND MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)
                   AND (FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)
                 ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
                [$nowUtc, $boolQuery, $tagClean, $tagRaw, (int)$perPage, (int)$offset]
            );
        } else {
            $posts = Database::fetchAll(
                "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name 
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}
                 ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
                array_merge([$nowUtc], $tagCriteria, [(int)$perPage, (int)$offset])
            );
        }

        return ['total' => $totalPosts, 'posts' => $posts];
    };

    $tagCacheKey = "tag_page:{$tagRaw}:p{$page}";
    $tagCacheData = ($page <= 5) ? ObjectCache::get($tagCacheKey, 'posts') : false;
    if (!is_array($tagCacheData)) {
        $tagCacheData = $fetchTagPage();
        if ($page <= 5 && (int)$tagCacheData['total'] > 0 && !empty($tagCacheData['posts'])) {
            ObjectCache::set($tagCacheKey, $tagCacheData, 'posts', 300);
        }
    }

    $totalPosts = (int)$tagCacheData['total'];
    $totalPages = max(1, (int)ceil($totalPosts / $perPage));

    if ($totalPosts === 0 || $page > $totalPages || empty($tagCacheData['posts'])) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 60');
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $currentPage = $page;
    $posts = $tagCacheData['posts'];

    $tagImages = array_filter(array_column($posts, 'featured_image'));
    if (!empty($tagImages)) {
        ImageProcessor::preloadDescriptions($tagImages);
    }

    $featuredPosts = []; // Apenas na primeira página há o mosaico de destaques
    $tagName = ucwords($tagClean);
    $pageTitle = "Tópico: #{$tagName} - Página {$page} - " . $config['app']['name'];
    $seoContext = ['type' => 'tag', 'tag_slug' => $tagRaw, 'tag_name' => $tagName, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('tag.php');
});

// Rota 5c: Página Pública de Autor E-E-A-T (/autor/{username}/ e /autor/{username}/page/{page}/)
$authorPageHandler = function (array $params) use ($config): void {
    header('X-Accel-Expires: 300');
    $username = trim((string)($params['username'] ?? ''));
    $page = min(100000, max(1, (int)($params['page'] ?? 1)));
    $perPage = 12;
    $nowUtc = gmdate('Y-m-d H:i:s');

    if ($username === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
        http_response_code(404);
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    // Dados cadastrais do autor em cache de grupo 'users'
    $author = ObjectCache::remember('author_profile:' . strtolower($username), 3600, static function () use ($username): ?array {
        $row = Database::fetchOne(
            "SELECT id, name, username, role, bio, avatar, job_title, social_x, social_linkedin, social_instagram, created_at
             FROM users
             WHERE username = ? AND is_active = 1
             LIMIT 1",
            [$username]
        );
        return $row ?: null;
    }, 'users');

    if (!$author) {
        if (!headers_sent()) {
            http_response_code(404);
        }
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $authorId = (int)$author['id'];
    $authorKey = strtolower((string)$author['username']);

    // Listagem e contagem em grupo 'posts' para invalidação automática O(1) quando artigos forem publicados/editados
    $totalPosts = (int)ObjectCache::remember("author_total:{$authorKey}", 300, static function () use ($authorId, $nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE user_id = ? AND status = 'published' AND published_at <= ?",
            [$authorId, $nowUtc]
        );
    }, 'posts');

    $totalPages = max(1, (int)ceil($totalPosts / $perPage));
    if ($page > $totalPages) {
        if (!headers_sent()) {
            http_response_code(404);
        }
        $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $offset = ($page - 1) * $perPage;
    $fetchAuthorPosts = static function () use ($authorId, $nowUtc, $perPage, $offset): array {
        return Database::fetchAll(
            "SELECT p.id, p.slug, p.title, p.summary, p.category, p.tags, p.featured_image, p.featured_media_id, p.published_at, u.name AS author_name
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.user_id = ? AND p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC LIMIT ? OFFSET ?",
            [$authorId, $nowUtc, $perPage, $offset]
        );
    };

    $posts = ($page <= 5)
        ? ObjectCache::remember("author_posts:{$authorKey}:p{$page}", 300, $fetchAuthorPosts, 'posts')
        : $fetchAuthorPosts();

    $authorImages = [];
    if (!empty($author['avatar'])) {
        $authorImages[] = (string)$author['avatar'];
    }
    foreach ($posts as $ap) {
        if (!empty($ap['featured_image'])) {
            $authorImages[] = [
                'url' => (string)$ap['featured_image'],
                'id' => (string)($ap['featured_media_id'] ?? ''),
            ];
        }
    }
    if (!empty($authorImages)) {
        ImageProcessor::preloadDescriptions($authorImages);
    }

    $currentPage = $page;
    $pageTitle = $author['name'] . ($page > 1 ? " - Página {$page}" : '') . ' - ' . $config['app']['name'];
    $seoContext = ['type' => 'author', 'author' => $author, 'page' => $currentPage];
    require ThemeManager::getTemplateFile('author.php');
};

$router->get('/autor/{username}/', $authorPageHandler);
$router->get('/autor/{username}/page/{page}/', $authorPageHandler);

// Helper para renderização padronizada de Feeds RSS 2.0 com suporte nativo ao Google News e WebSub
$renderRssFeed = function (
    string $title,
    string $channelLink,
    string $feedSelfUrl,
    string $description,
    array $posts
) use ($config): void {
    $websubEnabled = WebSubService::isEnabled();
    $websubHubUrl = $websubEnabled ? WebSubService::getHubUrl() : '';
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');
    $uploadDir = rtrim((string)($config['media']['upload_dir'] ?? (dirname(__DIR__) . '/public/uploads')), '/\\');
    $publicDir = __DIR__;

    // Calcula o timestamp mais recente (entre updated_at e published_at) para <lastBuildDate>, Last-Modified e ETag
    $lastBuildTs = 0;
    $etagSeedParts = [$feedSelfUrl, (string)count($posts)];
    foreach ($posts as $item) {
        $pubTs = !empty($item['published_at']) ? (int)strtotime((string)$item['published_at']) : 0;
        $updTs = !empty($item['updated_at']) ? (int)strtotime((string)$item['updated_at']) : 0;
        $itemTs = max($pubTs, $updTs);
        if ($itemTs > $lastBuildTs) {
            $lastBuildTs = $itemTs;
        }
        $etagSeedParts[] = ($item['slug'] ?? '') . ':' . $itemTs;
    }
    if ($lastBuildTs <= 0) {
        $lastBuildTs = time();
    }

    $lastModifiedHttp = gmdate('D, d M Y H:i:s', $lastBuildTs) . ' GMT';
    $etag = '"' . md5(implode('|', $etagSeedParts)) . '"';

    if (!headers_sent()) {
        header('X-Accel-Expires: 300'); // 5 minutos de cache FastCGI para Feed RSS (LP-09)
        header('Cache-Control: no-cache, must-revalidate, max-age=0');
        header('Last-Modified: ' . $lastModifiedHttp);
        header('ETag: ' . $etag);
        header('Content-Type: application/rss+xml; charset=utf-8');
        if ($websubEnabled && $websubHubUrl !== '') {
            header('Link: <' . $websubHubUrl . '>; rel="hub", <' . $feedSelfUrl . '>; rel="self"', false);
        }

        // Suporte a validação condicional (HTTP 304 Not Modified)
        $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        $ifModifiedSince = trim((string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        $etagMatched = ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag));
        $imsMatched = false;
        if ($ifModifiedSince !== '') {
            $imsTs = strtotime($ifModifiedSince);
            if ($imsTs !== false && $imsTs >= $lastBuildTs) {
                $imsMatched = true;
            }
        }
        if ($etagMatched || ($ifNoneMatch === '' && $imsMatched)) {
            http_response_code(304);
            return;
        }
    }

    $escapeCdata = static function (string $text): string {
        return str_replace(']]>', ']]]]><![CDATA[>', $text);
    };

    // Converte URLs relativas à raiz (href="/...", src="/...", srcset="/...") em URLs absolutas dentro do content:encoded
    $absolutizeContentUrls = static function (string $html) use ($canonicalOrigin): string {
        if ($html === '' || $canonicalOrigin === '') {
            return $html;
        }

        // href="/..." e src="/..." (preserva protocolo-relativo "//...")
        $html = preg_replace(
            '~\b(href|src)=(["\'])/(?!/)([^"\']*)\2~i',
            '$1=$2' . $canonicalOrigin . '/$3$2',
            $html
        ) ?? $html;

        // srcset="/a.webp 800w, /b.webp 1200w"
        $html = preg_replace_callback(
            '~\bsrcset=(["\'])([^"\']+)\1~i',
            static function (array $m) use ($canonicalOrigin): string {
                $quote = $m[1];
                $candidates = explode(',', $m[2]);
                $rebuilt = [];
                foreach ($candidates as $cand) {
                    $trimmed = trim($cand);
                    if ($trimmed === '') {
                        continue;
                    }
                    if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
                        $trimmed = $canonicalOrigin . $trimmed;
                    }
                    $rebuilt[] = $trimmed;
                }
                return 'srcset=' . $quote . implode(', ', $rebuilt) . $quote;
            },
            $html
        ) ?? $html;

        return $html;
    };

    // Resolve metadados reais (bytes, width, height) da imagem destacada local
    $mediaMetaCache = [];
    $resolveMediaMeta = static function (string $imgUrl) use ($canonicalOrigin, $uploadDir, $publicDir, &$mediaMetaCache): array {
        if (isset($mediaMetaCache[$imgUrl])) {
            return $mediaMetaCache[$imgUrl];
        }

        $meta = ['length' => 0, 'width' => 0, 'height' => 0];
        $path = parse_url($imgUrl, PHP_URL_PATH);
        $host = parse_url($imgUrl, PHP_URL_HOST);
        $originHost = parse_url($canonicalOrigin, PHP_URL_HOST);

        if (is_string($path) && $path !== '' && (!is_string($host) || $host === '' || strcasecmp($host, (string)$originHost) === 0)) {
            $localFile = null;
            if (str_starts_with($path, '/uploads/')) {
                $rel = substr($path, strlen('/uploads/'));
                $candidate = $uploadDir . '/' . ltrim($rel, '/\\');
                if (is_file($candidate)) {
                    $localFile = $candidate;
                }
            }
            if ($localFile === null) {
                $candidate = $publicDir . '/' . ltrim($path, '/\\');
                if (is_file($candidate)) {
                    $localFile = $candidate;
                }
            }

            if ($localFile !== null) {
                $size = @filesize($localFile);
                if (is_int($size) && $size > 0) {
                    $meta['length'] = $size;
                }
                $info = @getimagesize($localFile);
                if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                    $meta['width'] = (int)$info[0];
                    $meta['height'] = (int)$info[1];
                }
            }
        }

        $mediaMetaCache[$imgUrl] = $meta;
        return $meta;
    };

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<rss version="2.0" 
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:media="http://search.yahoo.com/mrss/"
     xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <title><?= Security::e($title) ?></title>
    <link><?= Security::e($channelLink) ?></link>
    <description><?= Security::e($description) ?></description>
    <language>pt-BR</language>
    <lastBuildDate><?= gmdate(DATE_RSS, $lastBuildTs) ?></lastBuildDate>
    <?php if (!empty($config['app']['favicon'])): ?>
    <image>
      <url><?= Security::e(str_starts_with($config['app']['favicon'], 'http') ? $config['app']['favicon'] : "{$canonicalOrigin}{$config['app']['favicon']}") ?></url>
      <title><?= Security::e($title) ?></title>
      <link><?= Security::e($channelLink) ?></link>
    </image>
    <?php endif; ?>
    <?php if ($websubEnabled && $websubHubUrl !== ''): ?>
    <atom:link href="<?= Security::e($websubHubUrl) ?>" rel="hub" />
    <?php endif; ?>
    <atom:link href="<?= Security::e($feedSelfUrl) ?>" rel="self" type="application/rss+xml" />
    <?php foreach ($posts as $item): 
        $itemUrl = "{$canonicalOrigin}/" . Security::e($item['slug']) . "/";
        $imgUrl = '';
        $mediaMeta = ['length' => 0, 'width' => 0, 'height' => 0];
        if (!empty($item['featured_image'])) {
            $rawImg = ImageProcessor::toWebpUrl($item['featured_image']);
            $imgUrl = str_starts_with($rawImg, 'http') ? $rawImg : "{$canonicalOrigin}{$rawImg}";
            $mediaMeta = $resolveMediaMeta($imgUrl);
        }
        $authorName = !empty($item['author_name']) ? $item['author_name'] : $config['app']['name'];
        $mediaDimAttrs = '';
        if ($mediaMeta['width'] > 0 && $mediaMeta['height'] > 0) {
            $mediaDimAttrs = ' width="' . $mediaMeta['width'] . '" height="' . $mediaMeta['height'] . '"';
        }
    ?>
      <item>
        <title><![CDATA[<?= $escapeCdata($item['title']) ?>]]></title>
        <link><?= $itemUrl ?></link>
        <guid isPermaLink="true"><?= $itemUrl ?></guid>
        <pubDate><?= date(DATE_RSS, strtotime($item['published_at'])) ?></pubDate>
        <dc:creator><![CDATA[<?= $escapeCdata($authorName) ?>]]></dc:creator>
        <?php if (!empty($item['category'])): ?>
        <category><![CDATA[<?= $escapeCdata($item['category']) ?>]]></category>
        <?php endif; ?>
        <description><![CDATA[<?= $escapeCdata($item['summary'] ?? '') ?>]]></description>
        <?php if (!empty($imgUrl)): ?>
        <enclosure url="<?= Security::e($imgUrl) ?>" length="<?= (int)$mediaMeta['length'] ?>" type="image/webp" />
        <media:content url="<?= Security::e($imgUrl) ?>" medium="image" type="image/webp"<?= $mediaDimAttrs ?>>
          <media:title><![CDATA[<?= $escapeCdata($item['title']) ?>]]></media:title>
        </media:content>
        <?php endif; ?>
        <?php if (!empty($item['content_html'])): ?>
        <content:encoded><![CDATA[<?= $escapeCdata($absolutizeContentUrls((string)$item['content_html'])) ?>]]></content:encoded>
        <?php endif; ?>
      </item>
    <?php endforeach; ?>
  </channel>
</rss>
    <?php
};

// Rota 6: RSS Feed Geral (/feed.xml canônico; /feed e /feed/ redirecionam com 301)
$generalFeedHandler = function () use ($config, $renderRssFeed): void {
    $nowUtc = gmdate('Y-m-d H:i:s');
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

    $posts = ObjectCache::remember('feed_rss_general_posts', 300, function () use ($nowUtc): array {
        return Database::fetchAll(
            "SELECT p.slug, p.title, p.summary, p.content_html, p.featured_image, p.category, p.published_at, p.updated_at, u.name AS author_name 
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ? 
             ORDER BY p.published_at DESC LIMIT 50",
            [$nowUtc]
        );
    }, 'posts');

    $desc = !empty($config['app']['description']) ? $config['app']['description'] : 'Feed de notícias do ' . $config['app']['name'];
    $renderRssFeed($config['app']['name'], "{$canonicalOrigin}/", "{$canonicalOrigin}/feed.xml", $desc, $posts);
};

$router->get('/feed.xml', $generalFeedHandler);
$router->get('/feed', static function () use ($router): void {
    $router->redirect('/feed.xml', 301);
});
$router->get('/feed/', static function () use ($router): void {
    $router->redirect('/feed.xml', 301);
});

// Rota 6b: RSS Feed Específico por Categoria (/categoria/{slug}/feed.xml canônico; /feed e /feed/ redirecionam com 301)
$categoryFeedHandler = function (array $params) use ($config, $renderRssFeed): void {
    $slug = Security::getSafeString($params, 'slug');
    if ($slug === '') {
        http_response_code(404);
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $activeCategories = ObjectCache::remember('all_active_categories', 86400, function (): array {
        $rows = Database::fetchAll("SELECT * FROM categories WHERE is_active = 1");
        $map = [];
        foreach ($rows as $row) {
            $map[$row['slug']] = $row;
        }
        return $map;
    }, 'categories');

    $category = $activeCategories[$slug] ?? null;

    if (!$category) {
        if (!headers_sent()) {
            http_response_code(404);
        }
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    $nowUtc = gmdate('Y-m-d H:i:s');
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

    $posts = ObjectCache::remember('feed_rss_cat_' . md5($slug), 300, function () use ($slug, $nowUtc): array {
        return Database::fetchAll(
            "SELECT p.slug, p.title, p.summary, p.content_html, p.featured_image, p.category, p.published_at, p.updated_at, u.name AS author_name 
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.category = ? AND p.status = 'published' AND p.published_at <= ? 
             ORDER BY p.published_at DESC LIMIT 50",
            [$slug, $nowUtc]
        );
    }, 'posts');

    $title = "{$category['name']} - {$config['app']['name']}";
    $channelLink = "{$canonicalOrigin}/categoria/{$category['slug']}/";
    $feedSelfUrl = "{$canonicalOrigin}/categoria/{$category['slug']}/feed.xml";
    $desc = "Últimas notícias de {$category['name']} no " . $config['app']['name'];

    $renderRssFeed($title, $channelLink, $feedSelfUrl, $desc, $posts);
};

$router->get('/categoria/{slug}/feed.xml', $categoryFeedHandler);
$router->get('/categoria/{slug}/feed', static function (array $params) use ($router): void {
    $router->redirect('/categoria/' . ($params['slug'] ?? '') . '/feed.xml', 301);
});
$router->get('/categoria/{slug}/feed/', static function (array $params) use ($router): void {
    $router->redirect('/categoria/' . ($params['slug'] ?? '') . '/feed.xml', 301);
});

// Rota 6c: Google News XML Sitemap (/sitemap-news.xml - Janela estrita de 48 horas)
$router->get('/sitemap-news.xml', function () use ($config): void {
    $nowUtc = gmdate('Y-m-d H:i:s');
    $twoDaysAgoUtc = gmdate('Y-m-d H:i:s', time() - 172800); // 48 horas obrigatórias pelo Googlebot-News
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

    $posts = ObjectCache::remember('sitemap_news_posts', 300, function () use ($nowUtc, $twoDaysAgoUtc): array {
        return Database::fetchAll(
            "SELECT slug, title, featured_image, published_at, updated_at 
             FROM posts 
             WHERE status = 'published' 
               AND published_at <= ? 
               AND published_at >= ? 
             ORDER BY published_at DESC LIMIT 1000",
            [$nowUtc, $twoDaysAgoUtc]
        );
    }, 'posts');

    $lastBuildTs = 0;
    $etagSeedParts = [$canonicalOrigin . '/sitemap-news.xml', (string)count($posts)];
    foreach ($posts as $p) {
        $pubTs = !empty($p['published_at']) ? (int)strtotime((string)$p['published_at']) : 0;
        $updTs = !empty($p['updated_at']) ? (int)strtotime((string)$p['updated_at']) : 0;
        $itemTs = max($pubTs, $updTs);
        if ($itemTs > $lastBuildTs) {
            $lastBuildTs = $itemTs;
        }
        $etagSeedParts[] = ($p['slug'] ?? '') . ':' . $itemTs;
    }
    if ($lastBuildTs <= 0) {
        $lastBuildTs = time();
    }

    $lastModifiedHttp = gmdate('D, d M Y H:i:s', $lastBuildTs) . ' GMT';
    $etag = '"' . md5(implode('|', $etagSeedParts)) . '"';

    if (!headers_sent()) {
        header('X-Accel-Expires: 300'); // 5 minutos de cache FastCGI
        header('Cache-Control: no-cache, must-revalidate, max-age=0');
        header('Last-Modified: ' . $lastModifiedHttp);
        header('ETag: ' . $etag);
        header('Content-Type: application/xml; charset=utf-8');

        $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        $ifModifiedSince = trim((string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        $etagMatched = ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag));
        $imsMatched = false;
        if ($ifModifiedSince !== '') {
            $imsTs = strtotime($ifModifiedSince);
            if ($imsTs !== false && $imsTs >= $lastBuildTs) {
                $imsMatched = true;
            }
        }
        if ($etagMatched || ($ifNoneMatch === '' && $imsMatched)) {
            http_response_code(304);
            return;
        }
    }

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <?php foreach ($posts as $p): 
      $postUrl = "{$canonicalOrigin}/" . Security::e($p['slug']) . "/";
      $imgUrl = '';
      if (!empty($p['featured_image'])) {
          $rawImg = ImageProcessor::toWebpUrl($p['featured_image']);
          $imgUrl = str_starts_with($rawImg, 'http') ? $rawImg : "{$canonicalOrigin}{$rawImg}";
      }
  ?>
  <url>
    <loc><?= $postUrl ?></loc>
    <news:news>
      <news:publication>
        <news:name><?= Security::e($config['app']['name']) ?></news:name>
        <news:language>pt</news:language>
      </news:publication>
      <news:publication_date><?= date('c', strtotime($p['published_at'])) ?></news:publication_date>
      <news:title><?= Security::e($p['title']) ?></news:title>
    </news:news>
    <?php if (!empty($imgUrl)): ?>
    <image:image>
      <image:loc><?= Security::e($imgUrl) ?></image:loc>
    </image:image>
    <?php endif; ?>
  </url>
  <?php endforeach; ?>
</urlset>
    <?php
});

// Rota 6d: Sitemap XML Principal (Sitemap Index com inclusão prioritária do News Sitemap)
$router->get('/sitemap.xml', function () use ($config): void {
    if (!headers_sent()) {
        header('X-Accel-Expires: 3600'); // 1 hora de cache FastCGI para Sitemap XML (purgado ao publicar)
        header('Cache-Control: public, max-age=300, s-maxage=3600');
        header('Content-Type: application/xml; charset=utf-8');
    }
    $nowUtc = gmdate('Y-m-d H:i:s');
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');
    $sitemapMaxAgeMonths = max(0, min(120, (int)Settings::get('sitemap_max_age_months', '0')));

    $sitemapIndexData = ObjectCache::remember("sitemap_index_stats:m{$sitemapMaxAgeMonths}", 300, function () use ($nowUtc, $sitemapMaxAgeMonths): array {
        if ($sitemapMaxAgeMonths > 0) {
            $cutoffUtc = gmdate('Y-m-d H:i:s', (int)strtotime("-{$sitemapMaxAgeMonths} months"));
            $countRow = Database::fetchOne(
                "SELECT COUNT(*) AS total, MAX(updated_at) AS latest_mod 
                 FROM posts 
                 WHERE status = 'published' AND published_at <= ? AND (published_at >= ? OR updated_at >= ?)",
                [$nowUtc, $cutoffUtc, $cutoffUtc]
            );
        } else {
            $countRow = Database::fetchOne(
                "SELECT COUNT(*) AS total, MAX(updated_at) AS latest_mod 
                 FROM posts 
                 WHERE status = 'published' AND published_at <= ?",
                [$nowUtc]
            );
        }
        return [
            'total' => (int)($countRow['total'] ?? 0),
            'latest_mod' => $countRow['latest_mod'] ?? gmdate('Y-m-d H:i:s'),
        ];
    }, 'posts');

    $totalPosts = (int)($sitemapIndexData['total'] ?? 0);
    $hasBlogPosts = $totalPosts > 0 || (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts') > 0;
    $isCorporateWithoutBlog = (ThemeManager::getActiveThemeType() === 'corporate' && !$hasBlogPosts);
    $latestMod = $sitemapIndexData['latest_mod'] ?? gmdate('Y-m-d H:i:s');
    $latestIso = date('c', strtotime($latestMod));

    $postsPerPage = 5000;
    $totalPages = (int)ceil($totalPosts / $postsPerPage);
    if ($totalPages < 1) {
        $totalPages = 1;
    }

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <?php if (!$isCorporateWithoutBlog): ?>
  <sitemap>
    <loc><?= Security::e($canonicalOrigin) ?>/sitemap-news.xml</loc>
    <lastmod><?= $latestIso ?></lastmod>
  </sitemap>
  <?php endif; ?>
  <sitemap>
    <loc><?= Security::e($canonicalOrigin) ?>/sitemap-main.xml</loc>
    <lastmod><?= $latestIso ?></lastmod>
  </sitemap>
  <?php if (!$isCorporateWithoutBlog): ?>
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
  <sitemap>
    <loc><?= Security::e($canonicalOrigin) ?>/sitemap-posts-<?= $i ?>.xml</loc>
    <lastmod><?= $latestIso ?></lastmod>
  </sitemap>
  <?php endfor; ?>
  <?php endif; ?>
</sitemapindex>
    <?php
});

// Sub-sitemap: Páginas Principais (Home, Categorias e Páginas Institucionais)
$router->get('/sitemap-main.xml', function () use ($config): void {
    if (!headers_sent()) {
        header('X-Accel-Expires: 3600');
        header('Cache-Control: public, max-age=300, s-maxage=3600');
        header('Content-Type: application/xml; charset=utf-8');
    }
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

    $categories = ObjectCache::remember('sitemap_main_categories', 300, function (): array {
        $nowUtc = gmdate('Y-m-d H:i:s');
        return Database::fetchAll(
            "SELECT c.slug
             FROM categories c
             WHERE c.is_active = 1
               AND EXISTS (
                   SELECT 1 FROM posts p
                   WHERE p.category = c.slug AND p.status = 'published' AND p.published_at <= ?
               )
             ORDER BY c.name ASC",
            [$nowUtc]
        );
    }, 'categories');

    $pages = ObjectCache::remember('sitemap_main_pages', 300, function (): array {
        return Database::fetchAll("SELECT slug, updated_at FROM pages WHERE status = 'published' ORDER BY id ASC");
    }, 'pages');

    $authors = ObjectCache::remember('sitemap_main_authors', 300, function (): array {
        $nowUtc = gmdate('Y-m-d H:i:s');
        return Database::fetchAll(
            "SELECT DISTINCT u.username
             FROM users u
             JOIN posts p ON p.user_id = u.id
             WHERE u.is_active = 1 AND p.status = 'published' AND p.published_at <= ?
             ORDER BY u.username ASC",
            [$nowUtc]
        );
    }, 'posts');

    $hasPublishedPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function (): int {
        $nowUtc = gmdate('Y-m-d H:i:s');
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
            [$nowUtc]
        );
    }, 'posts') > 0;

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc><?= Security::e($canonicalOrigin) ?>/</loc>
    <changefreq>hourly</changefreq>
    <priority>1.0</priority>
  </url>
  <?php if (ThemeManager::getActiveThemeType() === 'corporate' && $hasPublishedPosts): ?>
  <url>
    <loc><?= Security::e($canonicalOrigin) ?>/blog/</loc>
    <changefreq>daily</changefreq>
    <priority>0.8</priority>
  </url>
  <?php endif; ?>
  <?php foreach ($categories as $cat): ?>
    <url>
      <loc><?= Security::e($canonicalOrigin) ?>/categoria/<?= Security::e($cat['slug']) ?>/</loc>
      <changefreq>daily</changefreq>
      <priority>0.8</priority>
    </url>
  <?php endforeach; ?>
  <?php foreach ($pages as $p): ?>
    <url>
      <loc><?= Security::e($canonicalOrigin) ?>/<?= Security::e($p['slug']) ?>/</loc>
      <lastmod><?= date('c', strtotime($p['updated_at'])) ?></lastmod>
      <changefreq>monthly</changefreq>
      <priority>0.5</priority>
    </url>
  <?php endforeach; ?>
  <?php foreach ($authors as $au): ?>
    <url>
      <loc><?= Security::e($canonicalOrigin) ?>/autor/<?= Security::e((string)$au['username']) ?>/</loc>
      <changefreq>weekly</changefreq>
      <priority>0.6</priority>
    </url>
  <?php endforeach; ?>
</urlset>
    <?php
});

// Sub-sitemap: Partições de Artigos (/sitemap-posts-{part}.xml)
$router->get('/sitemap-posts-{part}.xml', function (array $params) use ($config): void {
    if (!headers_sent()) {
        header('X-Accel-Expires: 3600');
        header('Cache-Control: public, max-age=300, s-maxage=3600');
        header('Content-Type: application/xml; charset=utf-8');
    }
    $nowUtc = gmdate('Y-m-d H:i:s');
    $canonicalOrigin = rtrim($config['app']['canonical_origin'] ?? 'http://localhost:8080', '/');

    $part = min(10000, max(1, (int)($params['part'] ?? 1)));
    $limit = 5000;
    $sitemapMaxAgeMonths = max(0, min(120, (int)Settings::get('sitemap_max_age_months', '0')));

    if ($sitemapMaxAgeMonths > 0) {
        $cutoffUtc = gmdate('Y-m-d H:i:s', (int)strtotime("-{$sitemapMaxAgeMonths} months"));
        $totalPosts = (int)ObjectCache::remember("sitemap_posts_total:m{$sitemapMaxAgeMonths}", 300, function () use ($nowUtc, $cutoffUtc): int {
            return (int)Database::fetchValue(
                "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ? AND (published_at >= ? OR updated_at >= ?)",
                [$nowUtc, $cutoffUtc, $cutoffUtc]
            );
        }, 'posts');
    } else {
        $cutoffUtc = null;
        $totalPosts = (int)ObjectCache::remember('home_total_posts_count', 300, function () use ($nowUtc): int {
            return (int)Database::fetchValue(
                "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
                [$nowUtc]
            );
        }, 'posts');
    }
    $totalParts = max(1, (int)ceil($totalPosts / $limit));

    if ($part > $totalParts) {
        http_response_code(404);
        return;
    }

    $offset = ($part - 1) * $limit;

    $posts = ObjectCache::remember("sitemap_posts_part_{$part}:m{$sitemapMaxAgeMonths}", 300, function () use ($nowUtc, $cutoffUtc, $limit, $offset): array {
        if ($cutoffUtc !== null) {
            return Database::fetchAll(
                "SELECT slug, updated_at 
                 FROM posts 
                 WHERE status = 'published' AND published_at <= ? AND (published_at >= ? OR updated_at >= ?)
                 ORDER BY published_at DESC, id DESC 
                 LIMIT ? OFFSET ?",
                [$nowUtc, $cutoffUtc, $cutoffUtc, $limit, $offset]
            );
        }
        return Database::fetchAll(
            "SELECT slug, updated_at 
             FROM posts 
             WHERE status = 'published' AND published_at <= ? 
             ORDER BY published_at DESC, id DESC 
             LIMIT ? OFFSET ?",
            [$nowUtc, $limit, $offset]
        );
    }, 'posts');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <?php foreach ($posts as $p): ?>
    <url>
      <loc><?= Security::e($canonicalOrigin) ?>/<?= Security::e($p['slug']) ?>/</loc>
      <lastmod><?= date('c', strtotime($p['updated_at'])) ?></lastmod>
      <changefreq>monthly</changefreq>
      <priority>0.7</priority>
    </url>
  <?php endforeach; ?>
</urlset>
    <?php
});

// Rota 7: Contador de Visualizações de Páginas Institucionais (POST /api/view/page/{id} com ou sem barra final)
$pageViewHandler = function (array $params): void {
    $_GET['type'] = 'page';
    $_GET['id'] = (int)($params['id'] ?? 0);
    require __DIR__ . '/api/view.php';
};
$router->post('/api/view/page/{id}', $pageViewHandler);
$router->post('/api/view/page/{id}/', $pageViewHandler);

// Rota 7b: Contador de Visualizações de Notícias e Artigos (POST /api/view/{id} com ou sem barra final)
$viewHandler = function (array $params): void {
    $_GET['id'] = (int)($params['id'] ?? 0);
    require __DIR__ . '/api/view.php';
};
$router->post('/api/view/{id}', $viewHandler);
$router->post('/api/view/{id}/', $viewHandler);

// Rota 8: Redirecionamento conveniente para o painel administrativo
$router->get('/admin', function () use ($router): void {
    $router->redirect('/admin/login.php', 302);
    return;
});
$router->get('/admin/', function () use ($router): void {
    $router->redirect('/admin/login.php', 302);
    return;
});

// Registro de rotas adicionais disponibilizadas por plugins ativos
Hook::doAction('register_routes', $router);

// Rota Web Agêntica 1: /llms.txt (Especificação llmstxt.org)
$router->get('/llms.txt', function () use ($config): void {
    if (Settings::get('llms_txt_enabled', '1') !== '1') {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo "404 - Recurso não habilitado.";
        return;
    }

    if (!headers_sent()) {
        header('X-Accel-Expires: 300');
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }

    echo ObjectCache::remember('llms_txt_content', 300, function () use ($config): string {
        return MarkdownExporter::generateLlmsTxt($config);
    }, 'posts');
});

// Rota Web Agêntica 1a: /llms-full.txt (Contexto consolidado Markdown para RAG/LLMs)
$router->get('/llms-full.txt', function () use ($config): void {
    if (Settings::get('llms_txt_enabled', '1') !== '1' || Settings::get('llms_full_txt_enabled', '1') !== '1') {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo "404 - Recurso não habilitado.";
        return;
    }

    if (!headers_sent()) {
        header('X-Accel-Expires: 600');
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }

    echo ObjectCache::remember('llms_full_txt_content', 600, function () use ($config): string {
        return MarkdownExporter::generateLlmsFullTxt($config);
    }, 'posts');
});

// Rota Web Agêntica 1b: /.well-known/ard.json (Especificação Agentic Resource Discovery)
$router->get('/.well-known/ard.json', function () use ($config): void {
    if (!AgentDiscovery::isArdEnabled()) {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode(['ok' => false, 'error' => 'ARD manifest disabled'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (!headers_sent()) {
        header('X-Accel-Expires: 3600');
        header('Cache-Control: public, max-age=300, s-maxage=3600');
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('X-Content-Type-Options: nosniff');
    }

    echo ObjectCache::remember('ard_manifest_json', 300, function () use ($config): string {
        return AgentDiscovery::generateArdJson($config);
    }, 'posts');
});

// Rota Web Agêntica 2: Versão Markdown limpa de Artigos e Páginas (/{slug}.md)
$router->get('/{slug}.md', function (array $params) use ($config): void {
    if (Settings::get('markdown_articles_enabled', '1') !== '1') {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo "404 - Recurso não habilitado.";
        return;
    }

    $slug = (string)($params['slug'] ?? '');
    $reserved = ['admin', 'api', 'uploads', 'assets', 'storage', 'busca', 'feed', 'sitemap', 'page', 'categoria', 'tag', 'noticia', 'blog', 'llms', 'autor'];

    if ($slug === '' || !preg_match('/^[a-z0-9-]+$/', $slug) || in_array($slug, $reserved, true)) {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo "404 - Conteúdo não encontrado.";
        return;
    }

    $nowUtc = gmdate('Y-m-d H:i:s');
    $canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'http://localhost:8080'), '/');

    // Reaproveita post_slug:{$slug} sem gravar cache negativo (AUD-SEC-03) e sem inflar com content_json
    $post = ObjectCache::get("post_slug:{$slug}", 'post_items');
    if ($post === false || !is_array($post)) {
        $p = Database::fetchOne(
            "SELECT p.*, u.name as author_name, u.username as author_username, u.avatar as author_avatar, u.bio as author_bio,
                    u.job_title as author_job_title, u.social_x as author_social_x, u.social_linkedin as author_social_linkedin, u.social_instagram as author_social_instagram
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.slug = ? AND p.status = 'published' AND p.published_at <= ?
             LIMIT 1",
            [$slug, $nowUtc]
        );

        if ($p) {
            $lastTime = 0;
            if (!empty($p['updated_at'])) {
                $lastTime = (int)strtotime((string)$p['updated_at']);
            }
            if ($lastTime <= 0 && !empty($p['published_at'])) {
                $lastTime = (int)strtotime((string)$p['published_at']);
            }
            if ($lastTime <= 0) {
                $lastTime = time();
            }

            $postTtl = (time() - $lastTime <= 86400) ? 86400 : 864000;
            ObjectCache::set("post_slug:{$slug}", $p, 'post_items', $postTtl);
            $post = $p;
        } else {
            $post = null;
        }
    }

    if (is_array($post)) {
        $lastActionTime = 0;
        if (!empty($post['updated_at'])) {
            $lastActionTime = (int)strtotime((string)$post['updated_at']);
        }
        if ($lastActionTime <= 0 && !empty($post['published_at'])) {
            $lastActionTime = (int)strtotime((string)$post['published_at']);
        }
        if ($lastActionTime <= 0) {
            $lastActionTime = time();
        }
        $cacheTtl = (time() - $lastActionTime <= 86400) ? 86400 : 864000;

        if (!headers_sent()) {
            header("X-Accel-Expires: {$cacheTtl}");
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, follow');
            header("Link: <{$canonicalOrigin}/{$slug}/>; rel=\"canonical\"");
        }

        echo MarkdownExporter::postToMarkdown($post, $canonicalOrigin);
        return;
    }

    // Fallback para Páginas Institucionais publicadas via mapa compacto all_published_page_slugs (AUD-SEC-03)
    $publishedSlugs = ObjectCache::remember('all_published_page_slugs', 86400, function (): array {
        $rows = Database::fetchAll("SELECT id, slug FROM pages WHERE status = 'published'");
        $map = [];
        foreach ($rows as $row) {
            $map[$row['slug']] = (int)$row['id'];
        }
        return $map;
    }, 'pages');

    $page = null;
    if (isset($publishedSlugs[$slug])) {
        $pageId = (int)$publishedSlugs[$slug];
        $page = ObjectCache::remember("page_id:{$pageId}", 86400, function () use ($pageId): ?array {
            return Database::fetchOne(
                "SELECT * FROM pages WHERE id = ? AND status = 'published' LIMIT 1",
                [$pageId]
            ) ?: null;
        }, 'pages');
    }

    if (is_array($page)) {
        if (!headers_sent()) {
            header('X-Accel-Expires: 3600');
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, follow');
            header("Link: <{$canonicalOrigin}/{$slug}/>; rel=\"canonical\"");
        }

        echo MarkdownExporter::pageToMarkdown($page, $canonicalOrigin);
        return;
    }

    if (!headers_sent()) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }
    echo "404 - Conteúdo não encontrado.";
});

// Rota 6: Artigo Individual na Raiz (/{slug}/)
$router->get('/{slug}/', function (array $params) use ($config, $router): void {
    $slug = $params['slug'] ?? '';
    $nowUtc = gmdate('Y-m-d H:i:s');

    // Palavras reservadas que não devem ser tratadas como slug de notícia
    $reserved = ['admin', 'api', 'uploads', 'assets', 'storage', 'busca', 'feed', 'sitemap', 'page', 'categoria', 'tag', 'noticia', 'blog', 'autor'];
    if (in_array(strtolower($slug), $reserved, true)) {
        http_response_code(404);
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    // Consulta atômica do artigo com cache em memória RAM (Redis/ObjectCache)
    $post = ObjectCache::get("post_slug:{$slug}", 'post_items');
    if ($post === false || !is_array($post)) {
        $p = Database::fetchOne(
            "SELECT p.*, u.name as author_name, u.username as author_username, u.avatar as author_avatar, u.bio as author_bio,
                    u.job_title as author_job_title, u.social_x as author_social_x, u.social_linkedin as author_social_linkedin, u.social_instagram as author_social_instagram
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.slug = ? AND p.status = 'published' AND p.published_at <= ?
             LIMIT 1",
            [$slug, $nowUtc]
        );

        if ($p) {
            // TTL Estratificado Inteligente no Redis:
            // Até 1 dia da publicação ou da última atualização: 1 dia (86.400s)
            // Mais de 1 dia da publicação/atualização: 10 dias (864.000s)
            $lastTime = 0;
            if (!empty($p['updated_at'])) {
                $lastTime = (int)strtotime((string)$p['updated_at']);
            }
            if ($lastTime <= 0 && !empty($p['published_at'])) {
                $lastTime = (int)strtotime((string)$p['published_at']);
            }
            if ($lastTime <= 0) {
                $lastTime = time();
            }

            $postTtl = (time() - $lastTime <= 86400) ? 86400 : 864000;
            ObjectCache::set("post_slug:{$slug}", $p, 'post_items', $postTtl);
            $post = $p;
        } else {
            $post = null;
        }
    }

    if (!$post) {
        // Tentar encontrar uma Página Institucional ativa via mapa compacto de slugs publicados
        // Evita poluição de RAM no Redis com cache negativo para 404 (AUD-SEC-03)
        $publishedSlugs = ObjectCache::remember('all_published_page_slugs', 86400, function (): array {
            $rows = Database::fetchAll("SELECT id, slug FROM pages WHERE status = 'published'");
            $map = [];
            foreach ($rows as $row) {
                $map[$row['slug']] = (int)$row['id'];
            }
            return $map;
        }, 'pages');

        if (isset($publishedSlugs[$slug])) {
            $pageId = $publishedSlugs[$slug];
            $page = ObjectCache::remember("page_id:{$pageId}", 86400, function () use ($pageId): ?array {
                return Database::fetchOne(
                    "SELECT * FROM pages WHERE id = ? AND status = 'published' LIMIT 1",
                    [$pageId]
                ) ?: null;
            }, 'pages');
        } else {
            $page = null;
        }

        if ($page) {
            $canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? ''), '/');
            if (!headers_sent()) {
                header('X-Accel-Expires: 3600'); // 60 minutos de cache para página institucional
                if (Settings::get('markdown_articles_enabled', '1') === '1' && $canonicalOrigin !== '') {
                    header('Link: <' . $canonicalOrigin . '/' . $slug . '.md>; rel="alternate"; type="text/markdown"', false);
                }
            }
            $pageTitle = (!empty($page['seo_title']) ? $page['seo_title'] : $page['title']) . ' - ' . $config['app']['name'];
            $seoContext = ['type' => 'page', 'page' => $page];
            require ThemeManager::getTemplateFile('page.php');
            return;
        }

        // Verifica tabela de redirecionamentos para slugs de 1 segmento antes de devolver 404
        try {
            $slugWithSlash = '/' . $slug . '/';
            $slugWithoutSlash = '/' . $slug;
            $redirect = Database::fetchOne(
                "SELECT target_path, status_code FROM redirects WHERE path_hash IN (?, ?) LIMIT 1",
                [hash('sha256', $slugWithSlash), hash('sha256', $slugWithoutSlash)]
            );
            if ($redirect) {
                $target = (string)($redirect['target_path'] ?? '');
                $code = (int)($redirect['status_code'] ?? 301);
                if ($router->isValidRedirectTarget($target)) {
                    $router->redirect($target, $code);
                    return;
                }
            }
        } catch (\Throwable) {
            // Prossegue para 404 em caso de indisponibilidade pontual
        }

        http_response_code(404);
        $seoContext = ['type' => '404'];
        require ThemeManager::getTemplateFile('404.php');
        return;
    }

    // Buscar até 7 notícias relacionadas da mesma categoria (3 para Continue Lendo + 4 distintas na sidebar; cache de 30m)
    $relatedPosts = ObjectCache::remember("related:{$post['category']}:{$post['id']}", 1800, function () use ($post, $nowUtc): array {
        return Database::fetchAll(
            "SELECT id, slug, title, summary, category, featured_image, featured_media_id, published_at 
             FROM posts 
             WHERE category = ? AND status = 'published' AND id != ? AND published_at <= ?
             ORDER BY published_at DESC LIMIT 7",
            [$post['category'], (int)$post['id'], $nowUtc]
        );
    }, 'posts');

    // Calcular tempo estimado de leitura (média de 200 palavras/minuto)
    $cleanText = strip_tags($post['content_html']);
    $wordCount = str_word_count($cleanText);
    $readingTime = max(1, (int)ceil($wordCount / 200));

    // Pré-carregamento em lote (AUD-PERF-04): imagem principal e imagens das matérias relacionadas com media_id
    $postImages = [];
    if (!empty($post['featured_image'])) {
        $postImages[] = [
            'url' => (string)$post['featured_image'],
            'id' => (string)($post['featured_media_id'] ?? ''),
        ];
    }
    foreach ($relatedPosts as $rel) {
        if (!empty($rel['featured_image'])) {
            $postImages[] = [
                'url' => (string)$rel['featured_image'],
                'id' => (string)($rel['featured_media_id'] ?? ''),
            ];
        }
    }
    if (!empty($postImages)) {
        ImageProcessor::preloadDescriptions($postImages);
    }

    // TTL Estratificado Inteligente para o FastCGI Cache do Nginx:
    // Se a matéria foi publicada ou atualizada nas últimas 24h: 1 dia (86.400s)
    // Se tem mais de 24h sem nenhuma modificação: 10 dias (864.000s)
    $lastActionTime = 0;
    if (!empty($post['updated_at'])) {
        $lastActionTime = (int)strtotime((string)$post['updated_at']);
    }
    if ($lastActionTime <= 0 && !empty($post['published_at'])) {
        $lastActionTime = (int)strtotime((string)$post['published_at']);
    }
    if ($lastActionTime <= 0) {
        $lastActionTime = time();
    }

    $cacheTtl = (time() - $lastActionTime <= 86400) ? 86400 : 864000;
    $canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? ''), '/');
    if (!headers_sent()) {
        header("X-Accel-Expires: {$cacheTtl}");
        if (Settings::get('markdown_articles_enabled', '1') === '1' && $canonicalOrigin !== '') {
            header('Link: <' . $canonicalOrigin . '/' . $slug . '.md>; rel="alternate"; type="text/markdown"', false);
        }
    }
    $pageTitle = (!empty($post['seo_title']) ? $post['seo_title'] : $post['title']) . ' - ' . $config['app']['name'];
    require ThemeManager::getTemplateFile('post.php');
});

// Configurar manipulador 404
$router->setNotFound(function () use ($config): void {
    if (!headers_sent()) {
        http_response_code(404);
    }
    $pageTitle = "Página Não Encontrada - " . $config['app']['name'];
    $seoContext = ['type' => '404'];
    $template404 = ThemeManager::getTemplateFile('404.php');
    if (file_exists($template404)) {
        require $template404;
    } else {
        echo "404 - Página não encontrada.";
    }
});

// Despachar requisição com captura e log defensivo de exceções
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';

try {
    $router->dispatch($requestMethod, $requestUri);
} catch (\Throwable $e) {
    error_log("[LightPress HTTP 500] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    if (!empty($config['app']['debug'])) {
        echo "<!DOCTYPE html><html lang='pt-BR'><head><title>Erro 500 - Debug</title><meta charset='utf-8'></head><body style='font-family: monospace; padding: 2rem; background: #fff1f2; color: #9f1239;'>";
        echo "<h1>Erro 500: " . htmlspecialchars($e->getMessage()) . "</h1>";
        echo "<p><strong>Arquivo:</strong> " . htmlspecialchars($e->getFile()) . " (Linha " . $e->getLine() . ")</p>";
        echo "<h3>Stack Trace:</h3><pre style='background: white; padding: 1.5rem; border: 1px solid #fecdd3; border-radius: 8px; overflow-x: auto;'>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
        echo "</body></html>";
    } else {
        $template500 = ThemeManager::getTemplateFile('500.php');
        if (file_exists($template500)) {
            require $template500;
        } else {
            echo "500 - Erro interno do servidor. Os detalhes foram registrados nos logs.";
        }
    }
}
