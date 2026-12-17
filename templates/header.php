<?php
declare(strict_types=1);
use LightPress\Core\Database;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\ObjectCache;
use LightPress\Core\Security;
use LightPress\Core\Seo;

// Categorias do menu (dinâmicas com cache, ordenadas por quantidade de notícias publicadas)
$menuCategories = ObjectCache::remember('portal_noticias_menu_categories_by_count', 1800, function (): array {
    try {
        $nowUtc = gmdate('Y-m-d H:i:s');
        $rows = Database::fetchAll(
            "SELECT c.slug, c.name, COUNT(p.id) AS total_posts
             FROM categories c
             LEFT JOIN posts p ON p.category = c.slug AND p.status = 'published' AND p.published_at <= ?
             WHERE c.is_active = 1
             GROUP BY c.id, c.slug, c.name
             ORDER BY total_posts DESC, c.name ASC",
            [$nowUtc]
        );
        if (!empty($rows)) {
            return $rows;
        }
    } catch (\Throwable) {
    }

    return [
        ['slug' => 'formula-1', 'name' => 'Fórmula 1'],
        ['slug' => 'formula-2', 'name' => 'Fórmula 2'],
        ['slug' => 'formula-e', 'name' => 'Fórmula E'],
        ['slug' => 'indycar', 'name' => 'IndyCar'],
        ['slug' => 'stockcar', 'name' => 'Stock Car'],
        ['slug' => 'nascar', 'name' => 'NASCAR'],
        ['slug' => 'endurance', 'name' => 'Le Mans / WEC'],
        ['slug' => 'motovelocidade', 'name' => 'Motovelocidade'],
    ];
}, 'categories');

$primaryMenuCategories = array_slice($menuCategories, 0, 7);
$moreMenuCategories = array_slice($menuCategories, 7);

// Tags em alta no dia atual (dinâmicas a partir do banco de dados com cache em RAM)
$trendingTags = ObjectCache::remember('header_trending_tags', 600, function (): array {
    $tags = [];
    try {
        // 1. Buscar tags das notícias publicadas nas últimas 24 horas
        $twentyFourHoursAgo = gmdate('Y-m-d H:i:s', time() - 86400);
        $recentTagsRaw = Database::fetchAll(
            "SELECT tags FROM posts 
             WHERE status = 'published' 
               AND published_at >= ? 
               AND tags IS NOT NULL AND tags != '' 
             LIMIT 50",
            [$twentyFourHoursAgo]
        );

        // Se hoje tiver poucas matérias com tags, busca das últimas 50 matérias publicadas
        if (count($recentTagsRaw) < 3) {
            $recentTagsRaw = Database::fetchAll(
                "SELECT tags FROM posts 
                 WHERE status = 'published' 
                   AND tags IS NOT NULL AND tags != '' 
                 ORDER BY published_at DESC LIMIT 50"
            );
        }

        $tagCounts = [];
        foreach ($recentTagsRaw as $row) {
            $parts = array_map('trim', explode(',', $row['tags']));
            foreach ($parts as $p) {
                if ($p === '' || mb_strlen($p) < 2) continue;
                $key = mb_strtolower($p);
                if (!isset($tagCounts[$key])) {
                    $tagCounts[$key] = ['name' => $p, 'count' => 0];
                }
                $tagCounts[$key]['count']++;
            }
        }

        // Ordenar pelas tags mais frequentes
        uasort($tagCounts, fn($a, $b) => $b['count'] <=> $a['count']);
        $topTags = array_slice($tagCounts, 0, 6);
        foreach ($topTags as $t) {
            $tags[] = $t['name'];
        }
    } catch (\Throwable) {
        // Fallback silencioso
    }

    return !empty($tags) ? $tags : ['Fórmula 1', 'Stock Car', 'NASCAR', 'IndyCar', 'Le Mans'];
}, 'posts');

if (empty($trendingTags)) {
    $trendingTags = ['Fórmula 1', 'Stock Car', 'NASCAR', 'IndyCar', 'Le Mans'];
}
?>
<!DOCTYPE html>
<html lang="pt-BR" class="dark" data-theme="dark">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title><?= Security::e($pageTitle ?? ($config['app']['name'] ?? 'SpeedRacing') . ' - Automobilismo e Velocidade') ?></title>
    <link rel="alternate" type="application/rss+xml" title="Feed RSS - <?= Security::e($config['app']['name'] ?? 'SpeedRacing') ?>" href="/feed.xml">
    <?php if (!empty($category['slug'])): ?>
    <link rel="alternate" type="application/rss+xml" title="Feed RSS - <?= Security::e($category['name']) ?> - <?= Security::e($config['app']['name'] ?? 'SpeedRacing') ?>" href="/categoria/<?= Security::e($category['slug']) ?>/feed.xml">
    <?php endif; ?>
    <?php
    $mdSlug = $post['slug'] ?? ($page['slug'] ?? '');
    $mdTitle = $post['title'] ?? ($page['title'] ?? '');
    if (!empty($mdSlug) && \LightPress\Core\Settings::get('markdown_articles_enabled', '1') === '1'):
    ?>
    <link rel="alternate" type="text/markdown" title="<?= Security::e((string)$mdTitle) ?> (Markdown)" href="/<?= Security::e((string)$mdSlug) ?>.md">
    <?php endif; ?>
    <?= \LightPress\Core\AgentDiscovery::renderHeadTags() ?>

    <!-- Favicon do Site Dinâmico -->
    <?php 
    $siteFavicon = $config['app']['favicon'] ?? '';
    if (!empty($siteFavicon)): 
    ?>
        <link rel="icon" href="<?= Security::e($siteFavicon) ?>">
        <link rel="apple-touch-icon" href="<?= Security::e($siteFavicon) ?>">
    <?php else: ?>
        <link rel="icon" href="/favicon.ico">
    <?php endif; ?>

    <!-- Open Graph & Twitter Cards -->
    <?= Seo::renderMetaTags($post ?? null, $config, $seoContext ?? []) ?>

    <!-- Schema.org JSON-LD para Google Notícias -->
    <?= Seo::renderJsonLd($post ?? null, $config, $seoContext ?? []) ?>

    <?php if (!empty($extraHeadHtml)): ?>
        <?= $extraHeadHtml ?>
    <?php endif; ?>

    <!-- Pré-carregamento Prioritário da Imagem LCP (Elimina atraso de descoberta) -->
    <?php if (!empty($post['featured_image'])): 
        $heroPreloadImg = $post['featured_image'];
        $hasHeroAvif = ImageProcessor::hasAvifVariant($heroPreloadImg, $post['featured_media_id'] ?? null);
        $heroPreloadUrl = $hasHeroAvif ? ImageProcessor::toAvifUrl($heroPreloadImg) : ImageProcessor::toWebpUrl($heroPreloadImg);
        $heroPreloadType = $hasHeroAvif ? 'image/avif' : 'image/webp';
    ?>
        <link rel="preload" as="image" href="<?= Security::e($heroPreloadUrl) ?>" type="<?= $heroPreloadType ?>" fetchpriority="high">
    <?php elseif (!empty($featuredPosts[0]['featured_image']) && ($currentPage ?? 1) === 1): 
        $heroPreloadImg = $featuredPosts[0]['featured_image'];
        $hasHeroAvif = ImageProcessor::hasAvifVariant($heroPreloadImg, $featuredPosts[0]['featured_media_id'] ?? null);
        $heroPreloadUrl = $hasHeroAvif ? ImageProcessor::toAvifUrl($heroPreloadImg) : ImageProcessor::toWebpUrl($heroPreloadImg);
        $heroPreloadType = $hasHeroAvif ? 'image/avif' : 'image/webp';
    ?>
        <link rel="preload" as="image" href="<?= Security::e($heroPreloadUrl) ?>" type="<?= $heroPreloadType ?>" fetchpriority="high">
    <?php endif; ?>

    <!-- Script Anti-Flash de Tema (deferido para eliminar bloqueio de renderização) -->
    <script src="/assets/js/theme-init.js" defer></script>

    <!-- Tipografia do Design System SpeedRacing (Kinetic Apex Editorial) - Carregamento Não-Bloqueante -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Work+Sans:wght@400;500;600;700&display=swap">
    <link id="gf-async" rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Work+Sans:wght@400;500;600;700&display=swap" media="print">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Work+Sans:wght@400;500;600;700&display=swap">
    </noscript>

    <!-- CSS do Portal: Estático Compilado para Máxima Performance (100/100 PageSpeed) com Fallback Seguro -->
    <?php 
    $compiledCssPath = dirname(__DIR__) . '/public/assets/style.css';
    if (file_exists($compiledCssPath)): 
    ?>
        <link rel="stylesheet" href="/assets/style.css?v=<?= filemtime($compiledCssPath) ?>">
    <?php else: ?>
        <script src="https://cdn.tailwindcss.com"></script>
        <script id="tailwind-config">
            tailwind.config = {
                darkMode: "class",
                theme: {
                    extend: {
                        colors: {
                            "surface-bright": "#f6faff",
                            "surface-container": "#e6eff8",
                            "surface-container-high": "#e0e9f2",
                            "surface-container-highest": "#dbe4ed",
                            "surface-container-low": "#ecf5fe",
                            "surface-container-lowest": "#ffffff",
                            "carbon-black": "#111418",
                            "carbon-surface": "#1A1E24",
                            "racing-red": "#E10600",
                            "primary": "#b30400",
                            "primary-container": "#e10600",
                            "tertiary": "#af101a",
                            "tertiary-container": "#d32f2f",
                            "secondary": "#5c5e63",
                            "secondary-container": "#dedfe5",
                            "secondary-fixed": "#e1e2e8",
                            "secondary-fixed-dim": "#c5c6cc",
                            "track-asphalt": "#272727",
                            "pure-white": "#FFFFFF",
                            "canvas-cream": "#F9FAFB",
                            "subtle-border": "#E5E7EB",
                            "flag-green": "#00A859",
                            "whatsapp-green": "#007A3D",
                            "flag-yellow": "#FFB800",
                            "surface": "#f6faff",
                            "on-surface": "#141d23",
                            "on-surface-variant": "#5e3f3a",
                            "on-primary": "#ffffff",
                            "on-tertiary": "#ffffff",
                        },
                        borderRadius: {
                            DEFAULT: "0.125rem",
                            lg: "0.25rem",
                            xl: "0.5rem",
                            full: "0.75rem",
                        },
                        spacing: {
                            "gutter-mobile": "0.75rem",
                            "space-xs": "0.25rem",
                            "space-sm": "0.5rem",
                            "space-md": "1rem",
                            "space-lg": "1.5rem",
                            "space-xl": "2.5rem",
                            "margin-mobile": "1rem",
                            "margin": "2rem",
                            "gutter": "1.5rem",
                        },
                        fontFamily: {
                            "display-hero": ["Space Grotesk", "sans-serif"],
                            "headline-lg": ["Space Grotesk", "sans-serif"],
                            "headline-md": ["Space Grotesk", "sans-serif"],
                            "headline-sm": ["Space Grotesk", "sans-serif"],
                            "label-category": ["Space Grotesk", "sans-serif"],
                            "data-telemetry": ["Space Grotesk", "sans-serif"],
                            "body-lg": ["Work Sans", "sans-serif"],
                            "body-md": ["Work Sans", "sans-serif"],
                            "body-sm": ["Work Sans", "sans-serif"],
                            "label-meta": ["Work Sans", "sans-serif"],
                        },
                        fontSize: {
                            "display-hero": ["48px", { lineHeight: "54px", letterSpacing: "-0.03em", fontWeight: "700" }],
                            "display-hero-mobile": ["32px", { lineHeight: "38px", letterSpacing: "-0.02em", fontWeight: "700" }],
                            "headline-lg": ["32px", { lineHeight: "38px", letterSpacing: "-0.02em", fontWeight: "700" }],
                            "headline-lg-mobile": ["24px", { lineHeight: "30px", letterSpacing: "-0.01em", fontWeight: "700" }],
                            "headline-md": ["22px", { lineHeight: "28px", letterSpacing: "-0.01em", fontWeight: "600" }],
                            "headline-sm": ["18px", { lineHeight: "24px", fontWeight: "600" }],
                            "body-lg": ["18px", { lineHeight: "28px", fontWeight: "400" }],
                            "body-md": ["15px", { lineHeight: "22px", fontWeight: "400" }],
                            "body-sm": ["13px", { lineHeight: "18px", fontWeight: "400" }],
                            "label-category": ["11px", { lineHeight: "14px", letterSpacing: "0.08em", fontWeight: "700" }],
                            "label-meta": ["12px", { lineHeight: "16px", fontWeight: "500" }],
                            "data-telemetry": ["13px", { lineHeight: "16px", letterSpacing: "0.02em", fontWeight: "600" }],
                        }
                    }
                }
            };
        </script>
        <style>
            @layer base {
                html, body { margin: 0; padding: 0; }
            }
            html {
                scrollbar-color: #94a3b8 transparent;
                scrollbar-width: thin;
            }
            html.dark {
                scrollbar-color: #3b4252 #111418;
            }
            ::-webkit-scrollbar {
                width: 10px;
                height: 10px;
            }
            ::-webkit-scrollbar-track {
                background: transparent;
            }
            ::-webkit-scrollbar-thumb {
                background: #cbd5e1;
                border-radius: 6px;
                border: 2px solid transparent;
                background-clip: content-box;
            }
            html.dark ::-webkit-scrollbar-thumb {
                background: #333a48;
                border: 2px solid transparent;
                background-clip: content-box;
            }
            ::-webkit-scrollbar-thumb:hover {
                background: #E10600;
                border: 2px solid transparent;
                background-clip: content-box;
            }
        </style>
    <?php endif; ?>
    <?php \LightPress\Core\Hook::doAction('frontend_head'); ?>
</head>
<body class="bg-surface dark:bg-carbon-black font-body-md text-on-surface dark:text-pure-white antialiased transition-colors duration-200">
<?php if (!empty($isPreview)): ?>
    <div class="preview-banner" style="background: #f59e0b; color: #78350f; padding: 0.75rem 1.5rem; position: sticky; top: 0; z-index: 9999; display: flex; justify-content: space-between; align-items: center; font-family: system-ui, sans-serif; font-size: 0.9rem; font-weight: 600; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">
        <div>
            ⚠️ MODO DE PRÉVIA PRIVADA (Status: <strong><?= strtoupper(Security::e($post['status'] ?? 'DRAFT')) ?></strong><?= !empty($post['revision_id']) ? ' &bull; Revisão #' . (int)$post['revision_id'] : '' ?>)
            &bull; Este conteúdo não é público nem cacheável.
        </div>
        <div>
            <a href="/admin/editor.php?id=<?= (int)$post['id'] ?>" style="background: #78350f; color: white; padding: 0.4rem 0.8rem; border-radius: 6px; text-decoration: none; font-size: 0.85rem; margin-left: 0.5rem;">&larr; Voltar ao Editor</a>
        </div>
    </div>
<?php endif; ?>
    <header class="fixed top-0 left-0 right-0 z-50 bg-pure-white/95 dark:bg-carbon-black/95 backdrop-blur-md shadow-[0_1px_8px_rgba(0,0,0,0.06)] dark:shadow-[0_1px_8px_rgba(0,0,0,0.5)] border-b border-subtle-border dark:border-[#222]">
        <!-- 1. Top Strip -->
        <div class="w-full bg-carbon-black text-on-tertiary">
            <div class="max-w-[1900px] mx-auto px-margin-mobile md:px-margin flex items-center justify-between min-h-[38px] text-label-meta font-label-meta py-0.5">
                <div class="flex items-center gap-space-md">
                    <span class="text-secondary-fixed-dim">Credibilidade no automobilismo desde 2002</span>
                </div>
                <div class="flex items-center gap-space-sm">
                    <a class="text-surface-container-lowest hover:text-primary-fixed-dim transition-colors flex items-center justify-center min-w-[44px] min-h-[36px] px-2 py-1 gap-1.5" href="https://whatsapp.com/channel/0029VbDiks83GJP7Lbzm2d3c" target="_blank" rel="noopener noreferrer"  aria-label="Receba notícias e atualizações do SpeedRacing pelo WhatsApp">
                        <?= Icon::svg('chat', 'text-surface-container-lowest', 16) ?><span class="hidden lg:inline">Canal WhatsApp</span>
                    </a>
                    <a class="text-surface-container-lowest hover:text-primary-fixed-dim transition-colors flex items-center justify-center min-w-[44px] min-h-[36px] px-2 py-1 gap-1.5" href="https://www.instagram.com/speedracing.com.br/" target="_blank" rel="noopener noreferrer" aria-label="Siga o SpeedRacing no Instagram">
                        <?= Icon::svg('share', 'text-surface-container-lowest', 16) ?><span class="hidden lg:inline">Social</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- 2. Main Navigation Bar -->
        <div class="h-20 max-w-[1900px] mx-auto px-margin-mobile md:px-margin flex items-center justify-between gap-space-md">
            <div class="flex items-center gap-space-lg">
                <a class="flex items-center gap-space-sm shrink-0" href="/">
                    <div class="flex flex-col">
                        <span class="font-headline-sm text-headline-sm uppercase tracking-tighter text-carbon-black dark:text-pure-white leading-none">SPEED<span class="text-racing-red-text dark:text-racing-red-text-dark">RACING</span></span>
                        <span class="font-label-category text-[9px] tracking-widest text-secondary dark:text-secondary-fixed uppercase">Desde 2002</span>
                    </div>
                </a>

                <?php
                $currentNavPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
                $isHomeNav = ($currentNavPath === '/');
                $isEquipeNav = ($currentNavPath === '/nossa-equipe/' || $currentNavPath === '/nossa-equipe');
                $navActiveCls = 'text-racing-red-text dark:text-racing-red-text-dark font-semibold';
                $navInactiveCls = 'text-on-surface-variant dark:text-secondary-fixed hover:text-racing-red-text dark:hover:text-racing-red-text-dark';
                ?>
                <nav aria-label="Categorias principais" class="hidden xl:flex items-center gap-space-sm 2xl:gap-space-md font-body-sm text-body-sm min-w-0">
                    <a<?= $isHomeNav ? ' aria-current="page"' : '' ?> class="transition-colors whitespace-nowrap <?= $isHomeNav ? $navActiveCls : $navInactiveCls ?>" href="/">Home</a>
                    <?php foreach ($primaryMenuCategories as $cat): ?>
                        <?php $isCatNav = str_starts_with($currentNavPath, '/categoria/' . (string)$cat['slug'] . '/'); ?>
                        <a<?= $isCatNav ? ' aria-current="page"' : '' ?> class="transition-colors whitespace-nowrap <?= $isCatNav ? $navActiveCls : $navInactiveCls ?>" href="/categoria/<?= Security::e($cat['slug']) ?>/" aria-label="Categoria <?= Security::e($cat['name']) ?>"><?= Security::e($cat['name']) ?></a>
                    <?php endforeach; ?>
                    <?php if (!empty($moreMenuCategories)): ?>
                        <div class="relative shrink-0" id="moreCategoriesWrapper">
                            <button type="button"
                                    id="btnMoreCategories"
                                    aria-expanded="false"
                                    aria-controls="moreCategoriesMenu"
                                    class="inline-flex items-center gap-1 whitespace-nowrap transition-colors <?= $navInactiveCls ?> cursor-pointer py-1">
                                <span>Mais</span>
                                <?= Icon::svg('chevron_down', 'w-3.5 h-3.5', 14) ?>
                            </button>
                            <div id="moreCategoriesMenu"
                                 hidden
                                 class="absolute left-0 top-full mt-2 w-60 max-h-[70vh] overflow-y-auto rounded-xl bg-pure-white dark:bg-carbon-surface border border-subtle-border dark:border-[#2a303c] shadow-lg p-2 z-50">
                                <?php foreach ($moreMenuCategories as $cat): ?>
                                    <?php $isCatNav = str_starts_with($currentNavPath, '/categoria/' . (string)$cat['slug'] . '/'); ?>
                                    <a<?= $isCatNav ? ' aria-current="page"' : '' ?> class="block px-3 py-2 rounded-lg text-body-sm transition-colors hover:bg-surface-container dark:hover:bg-[#252b36] <?= $isCatNav ? $navActiveCls : $navInactiveCls ?>" href="/categoria/<?= Security::e($cat['slug']) ?>/" aria-label="Categoria <?= Security::e($cat['name']) ?>"><?= Security::e($cat['name']) ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <a<?= $isEquipeNav ? ' aria-current="page"' : '' ?> class="transition-colors whitespace-nowrap <?= $isEquipeNav ? $navActiveCls : $navInactiveCls ?>" href="/nossa-equipe/">Nossa Equipe</a>
                </nav>
            </div>

            <div class="flex items-center gap-space-sm shrink-0">
                <!-- Busca Integrada -->
                <form action="/busca/" method="GET" class="relative flex items-center" toolname="search_articles" tooldescription="Pesquisar notícias e artigos publicados no portal por palavra-chave." toolautosubmit>
                    <input type="text" name="q" required aria-label="Buscar no portal" toolparamdescription="Palavra-chave ou termo para buscar nas matérias do portal." placeholder="Buscar no portal..." value="<?= Security::e(Security::getSafeString($_GET, 'q')) ?>" class="hidden md:block w-48 focus:w-60 transition-all duration-200 text-body-sm py-1.5 pl-3 pr-10 rounded-lg bg-surface-container dark:bg-carbon-surface text-carbon-black dark:text-pure-white placeholder:text-secondary dark:placeholder:text-secondary-fixed-dim focus:outline-none focus:ring-1 focus:ring-racing-red border border-subtle-border dark:border-[#2a303c]">
                    <button type="submit" aria-label="Buscar no portal" class="w-9 h-9 rounded-lg bg-surface-container dark:bg-carbon-surface flex items-center justify-center text-on-surface dark:text-pure-white hover:bg-surface-container-high dark:hover:bg-[#252b35] transition-colors md:absolute md:right-0">
                        <?= Icon::svg('search', 'w-4 h-4', 18) ?>
                    </button>
                </form>

                <!-- Botão de Alternância de Tema Claro / Escuro -->
                <button type="button" id="btnThemeToggle" aria-label="Alternar modo claro/escuro" class="w-9 h-9 rounded-lg bg-surface-container dark:bg-carbon-surface dark:text-pure-white flex items-center justify-center text-on-surface hover:bg-surface-container-high dark:hover:bg-[#252b35] transition-colors border border-subtle-border dark:border-[#2a303c]" title="Alternar Modo Claro/Escuro">
                    <span id="themeIcon"><?= Icon::svg('light_mode', 'w-4 h-4', 18) ?></span>
                </button>
                
                <div class="hidden sm:flex items-center px-space-sm py-1 bg-surface-container dark:bg-carbon-surface rounded-lg text-label-category font-label-category text-carbon-black dark:text-pure-white uppercase tracking-wider gap-1.5 border border-subtle-border dark:border-[#2a303c]">
                    <?= Icon::svg('language', 'text-racing-red-text dark:text-racing-red-text-dark', 14) ?>
                    <span>BR</span>
                </div>

                <button type="button"
                        id="btnMobileMenu"
                        aria-expanded="false"
                        aria-controls="mobileNavDrawer"
                        aria-label="Abrir menu de categorias"
                        class="xl:hidden w-9 h-9 rounded-lg bg-surface-container dark:bg-carbon-surface flex items-center justify-center text-carbon-black dark:text-pure-white hover:bg-surface-container-high dark:hover:bg-[#252b35] transition-colors border border-subtle-border dark:border-[#2a303c] cursor-pointer">
                    <span data-menu-icon="open" class="inline-flex items-center"><?= Icon::svg('menu', 'w-5 h-5', 20) ?></span>
                    <span data-menu-icon="close" class="hidden items-center"><?= Icon::svg('close', 'w-5 h-5', 20) ?></span>
                </button>
            </div>
        </div>

        <!-- 2b. Mobile & Tablet Drawer (< 1280px) -->
        <div id="mobileNavDrawer" hidden class="xl:hidden border-t border-subtle-border dark:border-[#222] bg-pure-white dark:bg-carbon-black max-h-[75vh] overflow-y-auto">
            <div class="max-w-[1900px] mx-auto px-margin-mobile md:px-margin py-space-md flex flex-col gap-space-md">
                <div role="search" data-mobile-search class="flex md:hidden items-center gap-2">
                    <input type="search" name="q" aria-label="Buscar no portal" placeholder="Buscar no portal..." value="<?= Security::e(Security::getSafeString($_GET, 'q')) ?>" class="flex-1 text-body-sm py-2 px-3 rounded-lg bg-surface-container dark:bg-carbon-surface text-carbon-black dark:text-pure-white placeholder:text-secondary dark:placeholder:text-secondary-fixed-dim focus:outline-none focus:ring-1 focus:ring-racing-red border border-subtle-border dark:border-[#2a303c]">
                    <button type="button" data-mobile-search-btn aria-label="Buscar no portal" class="w-10 h-10 rounded-lg bg-racing-red text-pure-white flex items-center justify-center shrink-0">
                        <?= Icon::svg('search', 'w-4 h-4', 18) ?>
                    </button>
                </div>

                <div class="flex items-center gap-space-md pb-2 border-b border-subtle-border/60 dark:border-[#222] font-body-sm text-body-sm">
                    <a<?= $isHomeNav ? ' aria-current="page"' : '' ?> class="font-semibold <?= $isHomeNav ? $navActiveCls : $navInactiveCls ?>" href="/">Home</a>
                    <a<?= $isEquipeNav ? ' aria-current="page"' : '' ?> class="font-semibold <?= $isEquipeNav ? $navActiveCls : $navInactiveCls ?>" href="/nossa-equipe/">Nossa Equipe</a>
                </div>

                <div>
                    <span class="block font-label-category text-[11px] uppercase tracking-wider text-secondary dark:text-secondary-fixed-dim mb-2">Categorias</span>
                    <nav aria-label="Categorias no menu móvel" class="grid grid-cols-2 sm:grid-cols-3 gap-x-space-md gap-y-1 font-body-sm text-body-sm">
                        <?php foreach ($menuCategories as $cat): ?>
                            <?php $isCatNav = str_starts_with($currentNavPath, '/categoria/' . (string)$cat['slug'] . '/'); ?>
                            <a<?= $isCatNav ? ' aria-current="page"' : '' ?> class="py-1.5 truncate transition-colors <?= $isCatNav ? $navActiveCls : $navInactiveCls ?>" href="/categoria/<?= Security::e($cat['slug']) ?>/" aria-label="Categoria <?= Security::e($cat['name']) ?>"><?= Security::e($cat['name']) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            </div>
        </div>

        <!-- 3. Em Alta Ticker Strip -->
        <div class="bg-surface-container-low dark:bg-[#0d121c] border-t border-subtle-border/60 dark:border-[#1e2533]">
            <div class="max-w-[1900px] mx-auto px-margin-mobile md:px-margin h-11 flex items-center gap-space-sm overflow-x-auto">
                <span class="font-label-category text-label-category uppercase tracking-wider text-racing-red-text dark:text-racing-red-text-dark shrink-0 flex items-center gap-1.5">
                    <?= Icon::svg('trending_up', 'text-racing-red-text dark:text-racing-red-text-dark', 14) ?>Em Alta:
                </span>
                <div class="flex items-center gap-space-xs font-label-meta text-label-meta">
                    <?php foreach ($trendingTags as $tTag): ?>
                        <a class="px-space-sm py-1 rounded-full bg-pure-white dark:bg-carbon-surface hover:bg-surface-container-high dark:hover:bg-[#242b38] text-carbon-black dark:text-pure-white whitespace-nowrap transition-colors shadow-xs border border-subtle-border/60 dark:border-[#2a303c]" href="/tag/<?= urlencode(Security::slugify($tTag)) ?>/" aria-label="Tópico em alta: <?= Security::e($tTag) ?>">#<?= Security::e($tTag) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </header>

    <main class="w-full pt-40 bg-surface dark:bg-carbon-black min-h-[calc(100vh-280px)] transition-colors duration-200">
        <div class="max-w-[1900px] w-full mx-auto px-margin-mobile md:px-margin space-y-space-xl pb-space-xl">

    <!-- Aplicação JavaScript do Portal (Desacoplado para conformidade estrita com CSP) -->
    <script src="/assets/js/app.js" defer></script>
