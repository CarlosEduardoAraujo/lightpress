<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Hook;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\Seo;
use LightPress\Core\ThemeManager;

$config = isset($config) && is_array($config) ? $config : [];
$brandName = (string)ThemeManager::option('brand_name', $config['app']['name'] ?? 'SuaInternet.COM');
if (trim($brandName) === '') {
    $brandName = (string)($config['app']['name'] ?? 'SuaInternet.COM');
}
$brandLogo = BlockCompiler::sanitizeImageUrl((string)ThemeManager::option('brand_logo', ''));
$headerCtaText = (string)ThemeManager::option('header_cta_text', 'Agendar Consultoria');
$headerCtaLink = BlockCompiler::sanitizeUrl((string)ThemeManager::option('header_cta_link', '/contato/')) ?: '/contato/';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$links = [
    'Home' => ['url' => '/'],
    'LightPress' => [
        'url' => '/lightpress/',
        'badge' => 'CMS',
    ],
    'Jornadas' => [
        'url' => '/jornadas/',
        'badge' => 'Novo',
    ],
    'Serviços' => [
        'url' => '/servicos/',
        'submenu' => [
            'Otimização Core Web Vitals' => '/otimizacao-core-web-vitals/',
            'Sites para Advogados' => '/criacao-de-sites-para-advogados/',
            'Sites para Médicos' => '/criacao-de-sites-para-medicos/',
            'Modernização de Legado' => '/modernizacao-de-legado-com-ia/',
        ],
    ],
    'Ferramentas' => [
        'url' => '/ferramentas/',
        'submenu' => [
            'Conversor JPG para WebP' => [
                'url' => '/conversor-jpg-webp/',
                'badge' => 'Grátis',
            ],
            'Upscaler de Imagens IA' => [
                'url' => '/upscaler-imagem/',
                'badge' => 'IA',
            ],
            'Gerador de Senhas' => '/gerador-de-senhas-seguras/',
            'Melhorador de Prompts' => '/melhorador-de-prompts/',
        ],
    ],
    'Portfolio' => ['url' => '/portfolio/'],
    'Blog' => ['url' => '/blog/'],
    'Contato' => ['url' => '/contato/'],
];

$isNavItemActive = static function (string $name, string $url) use ($requestPath): bool {
    if ($name === 'Home') {
        return $requestPath === '/';
    }
    return str_starts_with($requestPath, rtrim($url, '/'));
};
?>
<!DOCTYPE html>
<html lang="pt-BR" class="dark" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Security::e($pageTitle ?? $brandName) ?></title>

    <?php $rssOrigin = rtrim((string)($config['app']['canonical_origin'] ?? ''), '/'); ?>
    <link rel="alternate" type="application/rss+xml" title="Feed RSS - <?= Security::e($brandName) ?>" href="<?= Security::e($rssOrigin) ?>/feed.xml">
    <?php
    $mdSlug = $post['slug'] ?? ($page['slug'] ?? '');
    $mdTitle = $post['title'] ?? ($page['title'] ?? '');
    if (!empty($mdSlug) && \LightPress\Core\Settings::get('markdown_articles_enabled', '1') === '1'):
    ?>
    <link rel="alternate" type="text/markdown" title="<?= Security::e((string)$mdTitle) ?> (Markdown)" href="/<?= Security::e((string)$mdSlug) ?>.md">
    <?php endif; ?>
    <?= \LightPress\Core\AgentDiscovery::renderHeadTags() ?>

    <?php $siteFavicon = $config['app']['favicon'] ?? ''; ?>
    <?php if (!empty($siteFavicon)): ?>
        <link rel="icon" href="<?= Security::e((string)$siteFavicon) ?>">
        <link rel="apple-touch-icon" href="<?= Security::e((string)$siteFavicon) ?>">
    <?php else: ?>
        <link rel="icon" href="/favicon.ico">
    <?php endif; ?>

    <?= Seo::renderMetaTags($post ?? null, $config, $seoContext ?? []) ?>
    <?php
    $siCanonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
    $siEnrichOrgNode = static function (array $node) use ($siCanonicalOrigin, $brandName): array {
        $defaultLogo = [
            '@type' => 'ImageObject',
            'url' => $siCanonicalOrigin . '/uploads/2026/03/2026-logo-favicon-300x300.png',
            'width' => 300,
            'height' => 300,
        ];

        $node['@type'] = 'Organization';
        $node['@id'] = $node['@id'] ?? ($siCanonicalOrigin . '/#organization');
        $node['name'] = (isset($node['name']) && trim((string)$node['name']) !== '') ? $node['name'] : $brandName;
        $node['url'] = (isset($node['url']) && trim((string)$node['url']) !== '') ? $node['url'] : ($siCanonicalOrigin . '/');
        unset($node['masthead']);

        if (empty($node['logo'])) {
            $node['logo'] = $defaultLogo;
        } elseif (is_string($node['logo'])) {
            $logoUrl = trim($node['logo']);
            $node['logo'] = $logoUrl !== '' ? [
                '@type' => 'ImageObject',
                'url' => $logoUrl,
                'width' => 300,
                'height' => 300,
            ] : $defaultLogo;
        } elseif (is_array($node['logo'])) {
            if (empty($node['logo']['url'])) {
                $node['logo'] = $defaultLogo;
            } else {
                $node['logo']['@type'] = $node['logo']['@type'] ?? 'ImageObject';
                if (empty($node['logo']['width']) && str_contains((string)$node['logo']['url'], '300x300')) {
                    $node['logo']['width'] = 300;
                    $node['logo']['height'] = 300;
                }
            }
        }

        $node['description'] = 'Agência de engenharia web especializada em otimização Core Web Vitals, segurança e blindagem de sites (Cloudflare/Nginx), modernização de sistemas legados com IA e desenvolvimento do LightPress CMS.';
        $node['areaServed'] = [
            '@type' => 'Country',
            'name' => 'Brasil',
        ];
        $node['knowsAbout'] = [
            'Core Web Vitals',
            'Otimização de Performance Web',
            'Segurança Web e Hardening',
            'Cloudflare WAF e Cache',
            'Nginx',
            'PHP 8.5',
            'LightPress CMS',
            'Inteligência Artificial Aplicada',
            'SEO Técnico',
        ];
        $node['contactPoint'] = [
            [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'email' => 'contato@suainternet.com',
                'url' => $siCanonicalOrigin . '/contato/',
                'availableLanguage' => ['Portuguese'],
            ],
        ];
        $node['founder'] = [
            '@type' => 'Person',
            'name' => 'Carlos Araújo',
            'url' => $siCanonicalOrigin . '/autor/suainternet/',
            'sameAs' => [
                'https://github.com/CarlosEduardoAraujo',
                'https://www.youtube.com/@carloseduardoaraujo',
                'https://x.com/AraujoCarlosEdu',
            ],
        ];
        $node['publishingPrinciples'] = $siCanonicalOrigin . '/sobre-e-editorial/#linha-editorial';
        $node['correctionsPolicy'] = $siCanonicalOrigin . '/sobre-e-editorial/#correcoes';

        $node['sameAs'] = [
            'https://github.com/CarlosEduardoAraujo',
            'https://www.instagram.com/suainternetcom/',
            'https://www.youtube.com/@carloseduardoaraujo',
            'https://x.com/AraujoCarlosEdu',
        ];

        return $node;
    };

    $siRawJsonLd = (string)Seo::renderJsonLd($post ?? null, $config, $seoContext ?? []);
    $siOrgMatched = false;
    $siCustomGraphMerged = false;
    $siWebPageReplacementNode = (isset($siWebPageReplacement) && is_array($siWebPageReplacement)) ? $siWebPageReplacement : null;
    $siExtraGraphNodesList = (isset($siExtraGraphNodes) && is_array($siExtraGraphNodes)) ? $siExtraGraphNodes : [];
    $siJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    if ($siRawJsonLd !== '') {
        $siProcessedJsonLd = preg_replace_callback(
            '~(<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>)\s*(.*?)\s*(</script>)~si',
            static function (array $m) use (
                $siEnrichOrgNode,
                $siJsonFlags,
                $siWebPageReplacementNode,
                $siExtraGraphNodesList,
                &$siOrgMatched,
                &$siCustomGraphMerged
            ): string {
                $decoded = json_decode($m[2], true);
                if (!is_array($decoded)) {
                    return $m[0];
                }

                $updated = false;
                if (isset($decoded['@graph']) && is_array($decoded['@graph'])) {
                    $webPageReplaced = false;
                    foreach ($decoded['@graph'] as $idx => $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $types = isset($item['@type']) ? (array)$item['@type'] : [];
                        $itemId = (string)($item['@id'] ?? '');
                        if (
                            in_array('Organization', $types, true)
                            || in_array('NewsMediaOrganization', $types, true)
                            || str_ends_with($itemId, '#organization')
                        ) {
                            $decoded['@graph'][$idx] = $siEnrichOrgNode($item);
                            $siOrgMatched = true;
                            $updated = true;
                        } elseif (
                            !$siCustomGraphMerged
                            && $siWebPageReplacementNode !== null
                            && (in_array('WebPage', $types, true) || str_ends_with($itemId, '#webpage'))
                        ) {
                            $decoded['@graph'][$idx] = $siWebPageReplacementNode;
                            $webPageReplaced = true;
                            $updated = true;
                        }
                    }
                    if (!$siOrgMatched) {
                        array_unshift($decoded['@graph'], $siEnrichOrgNode([]));
                        $siOrgMatched = true;
                        $updated = true;
                    }
                    if (!$siCustomGraphMerged) {
                        if ($siWebPageReplacementNode !== null && !$webPageReplaced) {
                            $decoded['@graph'][] = $siWebPageReplacementNode;
                            $updated = true;
                        }
                        foreach ($siExtraGraphNodesList as $extraNode) {
                            if (is_array($extraNode)) {
                                $decoded['@graph'][] = $extraNode;
                                $updated = true;
                            }
                        }
                        $siCustomGraphMerged = true;
                    }
                } else {
                    $rootTypes = isset($decoded['@type']) ? (array)$decoded['@type'] : [];
                    $rootId = (string)($decoded['@id'] ?? '');
                    if (
                        in_array('Organization', $rootTypes, true)
                        || in_array('NewsMediaOrganization', $rootTypes, true)
                        || str_ends_with($rootId, '#organization')
                    ) {
                        $decoded = $siEnrichOrgNode($decoded);
                        $siOrgMatched = true;
                        $updated = true;
                    }
                }

                if (!$updated) {
                    return $m[0];
                }

                $encoded = json_encode($decoded, $siJsonFlags);
                return $encoded !== false ? ($m[1] . $encoded . $m[3]) : $m[0];
            },
            $siRawJsonLd
        );
        echo is_string($siProcessedJsonLd) ? $siProcessedJsonLd : $siRawJsonLd;
    }

    if (!$siOrgMatched) {
        $siFallbackOrgJson = json_encode(
            ['@context' => 'https://schema.org'] + $siEnrichOrgNode([]),
            $siJsonFlags
        );
        if ($siFallbackOrgJson !== false) {
            echo "\n    <script type=\"application/ld+json\">" . $siFallbackOrgJson . "</script>";
        }
    }
    ?>

    <?php if (!empty($post['featured_image'])): ?>
        <?= ImageProcessor::renderHeroPreload((string)$post['featured_image'], !empty($post['featured_media_id']) ? (string)$post['featured_media_id'] : null) ?>
    <?php elseif (($seoContext['type'] ?? '') === 'home' && ($currentPage ?? 1) === 1):
        $homeHeroImg = BlockCompiler::sanitizeImageUrl((string)ThemeManager::option('hero_image', '/uploads/2026/02/pagina-home-fundo-direita-1024x576.jpg')) ?: '/uploads/2026/02/pagina-home-fundo-direita-1024x576.jpg';
    ?>
        <?= ImageProcessor::renderHeroPreload($homeHeroImg, null) ?>
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" media="print" data-async-style="1">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap">
    </noscript>
    <?php
    $customPageSlug = is_array($page ?? null) ? basename((string)($page['slug'] ?? '')) : '';
    $isCustomSuainternetPage = ($customPageSlug !== '' && is_file(__DIR__ . '/pages/page-' . $customPageSlug . '.php'));
    if ($isCustomSuainternetPage && empty($disableMaterialSymbols)):
    ?>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap" media="print" data-async-style="1">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap">
    </noscript>
    <?php endif; ?>

    <link rel="stylesheet" href="<?= Security::e(ThemeManager::asset('css/main.min.css')) ?>">
    <link rel="stylesheet" href="<?= Security::e(ThemeManager::asset('css/custom.css')) ?>">

    <?php if (!empty($extraHeadHtml)): ?>
        <?= $extraHeadHtml ?>
    <?php endif; ?>

    <script src="/assets/js/app.js" defer></script>
    <script src="<?= Security::e(ThemeManager::asset('js/suainternet.js')) ?>" defer></script>
    <?php Hook::doAction('frontend_head'); ?>
</head>
<body class="bg-[#0a0a0a] text-white antialiased">
<?php if (!empty($isPreview)): ?>
    <div class="preview-banner" style="background: #f59e0b; color: #78350f; padding: 0.75rem 1.5rem; position: sticky; top: 0; z-index: 9999; display: flex; justify-content: space-between; align-items: center; font-family: system-ui, sans-serif; font-size: 0.9rem; font-weight: 600; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">
        <div>
            ⚠️ MODO DE PRÉVIA PRIVADA (Status: <strong><?= strtoupper(Security::e((string)($post['status'] ?? 'DRAFT'))) ?></strong><?= !empty($post['revision_id']) ? ' &bull; Revisão #' . (int)$post['revision_id'] : '' ?>)
            &bull; Este conteúdo não é público nem cacheável.
        </div>
        <div>
            <a href="/admin/editor.php?id=<?= (int)($post['id'] ?? 0) ?>" style="background: #78350f; color: white; padding: 0.4rem 0.8rem; border-radius: 6px; text-decoration: none; font-size: 0.85rem; margin-left: 0.5rem;">&larr; Voltar ao Editor</a>
        </div>
    </div>
<?php endif; ?>

    <header id="main-header" class="sticky top-0 z-50 w-full transition-all duration-300 border-b bg-transparent border-transparent py-5">
        <div class="max-w-7xl mx-auto px-6 flex items-center justify-between">
            <a href="/" class="flex items-center gap-3 group">
                <?php if ($brandLogo !== ''): ?>
                    <img src="<?= Security::e($brandLogo) ?>" alt="<?= Security::e($brandName) ?>" class="h-10 w-auto object-contain">
                <?php else: ?>
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary text-white transition-transform group-hover:scale-110">
                        <svg viewBox="0 0 24 24" fill="none" class="w-6 h-6" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" fill="currentColor"/></svg>
                    </div>
                <?php endif; ?>
                <span class="text-xl font-bold tracking-tight"><span class="text-primary"><?= Security::e($brandName) ?></span></span>
            </a>

            <nav class="hidden md:flex items-center gap-6" aria-label="Navegação Principal">
                <?php foreach ($links as $name => $data):
                    $url = $data['url'];
                    $hasBadge = !empty($data['badge']);
                    $isActive = $isNavItemActive($name, $url);
                    $activeClass = $isActive ? 'text-primary font-bold' : 'text-slate-300';
                ?>
                    <div class="relative group py-2">
                        <a href="<?= Security::e($url) ?>" class="text-sm font-medium transition-colors hover:text-primary flex items-center gap-1.5 <?= $activeClass ?>">
                            <span><?= Security::e($name) ?></span>
                            <?php if ($hasBadge): ?>
                                <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-red-600 text-white leading-none">
                                    <?= Security::e($data['badge']) ?>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($data['submenu'])): ?>
                                <?= Icon::svg('chevron_down', 'w-3.5 h-3.5 transition-transform group-hover:rotate-180', 14) ?>
                            <?php endif; ?>
                        </a>

                        <?php if (isset($data['submenu'])): ?>
                            <div class="absolute top-full left-0 pt-2 w-64 opacity-0 translate-y-2 pointer-events-none group-hover:opacity-100 group-hover:translate-y-0 group-hover:pointer-events-auto group-focus-within:opacity-100 group-focus-within:translate-y-0 group-focus-within:pointer-events-auto transition-all duration-300 z-[60]">
                                <div class="glass-card rounded-xl border border-white/10 p-2 shadow-2xl flex flex-col gap-1">
                                    <?php foreach ($data['submenu'] as $subName => $subItem):
                                        $subUrl = is_array($subItem) ? $subItem['url'] : $subItem;
                                        $subBadge = is_array($subItem) ? $subItem['badge'] : null;
                                    ?>
                                        <a href="<?= Security::e($subUrl) ?>" class="text-sm text-slate-300 hover:text-primary hover:bg-white/5 px-4 py-2.5 rounded-lg transition-all flex items-center justify-between group/sub">
                                            <span class="flex items-center gap-2">
                                                <span><?= Security::e($subName) ?></span>
                                                <?php if ($subBadge): ?>
                                                    <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-700 text-white leading-none">
                                                        <?= Security::e($subBadge) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </span>
                                            <?= Icon::svg('arrow_forward', 'w-3.5 h-3.5 opacity-0 group-hover/sub:opacity-100 transition-opacity', 14) ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </nav>

            <div class="flex items-center gap-4">
                <?php if ($headerCtaText !== ''): ?>
                    <a href="<?= Security::e($headerCtaLink) ?>" class="hidden md:block bg-red-600 hover:bg-red-700 text-white px-6 py-2.5 rounded-lg text-sm font-bold transition-all transform hover:scale-[1.05] shadow-lg shadow-red-600/20">
                        <?= Security::e($headerCtaText) ?>
                    </a>
                <?php endif; ?>
                <button type="button" id="mobile-menu-toggle" class="md:hidden flex items-center justify-center text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white rounded-lg p-1" aria-label="Abrir menu" aria-expanded="false" aria-controls="mobile-menu">
                    <?= Icon::svg('menu', 'w-7 h-7', 28) ?>
                </button>
            </div>
        </div>
    </header>

    <div id="mobile-menu-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[90] hidden md:hidden transition-opacity opacity-0 duration-300"></div>
    <div id="mobile-menu" class="fixed top-0 right-0 h-screen h-[100dvh] w-[85%] max-w-sm bg-surface backdrop-blur-xl border-l border-border z-[100] transform translate-x-full invisible pointer-events-none transition-all duration-300 md:hidden flex flex-col py-6 px-6 shadow-2xl">
        <div class="flex justify-between items-center mb-10">
            <span class="text-xl font-bold tracking-tight"><span class="text-primary">Menu</span></span>
            <button type="button" id="mobile-menu-close" class="text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white flex items-center justify-center p-2 rounded-lg bg-white/5 hover:bg-white/10 transition-colors" aria-label="Fechar menu">
                <?= Icon::svg('x', 'w-6 h-6', 24) ?>
            </button>
        </div>
        <nav class="flex flex-col gap-4 flex-grow overflow-y-auto" aria-label="Menu Mobile">
            <?php foreach ($links as $name => $data):
                $url = $data['url'];
                $hasSubmenu = isset($data['submenu']);
                $isActive = $isNavItemActive($name, $url);
                $activeClass = $isActive ? 'text-primary font-bold border-l-2 border-primary pl-3' : 'text-slate-300 font-medium pl-3 border-l-2 border-transparent';
            ?>
                <div class="flex flex-col gap-2">
                    <a href="<?= Security::e($url) ?>" class="text-xl transition-all hover:text-primary hover:pl-4 flex items-center gap-2 <?= $activeClass ?>">
                        <span><?= Security::e($name) ?></span>
                        <?php if (!empty($data['badge'])): ?>
                            <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded-md bg-red-600 text-white">
                                <?= Security::e($data['badge']) ?>
                            </span>
                        <?php endif; ?>
                    </a>
                    <?php if ($hasSubmenu): ?>
                        <div class="flex flex-col gap-3 pl-6 mt-1 border-l border-white/10">
                            <?php foreach ($data['submenu'] as $subName => $subItem):
                                $subUrl = is_array($subItem) ? $subItem['url'] : $subItem;
                                $subBadge = is_array($subItem) ? $subItem['badge'] : null;
                            ?>
                                <a href="<?= Security::e($subUrl) ?>" class="text-lg text-slate-400 hover:text-primary transition-colors flex items-center justify-between">
                                    <span><?= Security::e($subName) ?></span>
                                    <?php if ($subBadge): ?>
                                        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded-md bg-emerald-700 text-white leading-none">
                                            <?= Security::e($subBadge) ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <?php if ($headerCtaText !== ''): ?>
            <div class="mt-8 pt-6 border-t border-border">
                <a href="<?= Security::e($headerCtaLink) ?>" class="flex justify-center bg-red-600 hover:bg-red-700 text-white px-6 py-4 rounded-lg text-base font-bold transition-all transform shadow-lg shadow-red-600/20 w-full text-center">
                    <?= Security::e($headerCtaText) ?>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <main class="flex-grow flex flex-col min-h-screen"<?= ($isCustomSuainternetPage && empty($isPreview) && !empty($page['id']) && empty($post['id'])) ? ' data-view-endpoint="/api/view/page/' . (int)$page['id'] . '"' : '' ?>>
