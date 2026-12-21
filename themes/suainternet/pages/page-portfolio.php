<?php
declare(strict_types=1);

use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$cases = [
    [
        'title' => 'LightPress CMS (Motor Open Source de Ultra Performance para Portais & Empresas)',
        'category' => 'PHP 8.5, Engenharia de Sistemas & SEO',
        'image' => '',
        'theme_asset' => 'img/lightpress-case.svg',
        'description' => 'Arquitetura e desenvolvimento de um CMS open source minimalista em PHP 8.4/8.5 puro concebido para superar os gargalos de CPU e banco de dados (wp_postmeta) do WordPress em acervos de 50.000+ publicações. Entrega TTFB local de 0,74 ms via Nginx FastCGI Cache, 100/100 nos 4 pilares do PageSpeed Insights, pipeline nativo WebP/AVIF, Redis Cache Pro (0,57 ms RTT) e 7 plugins oficiais sem bloatware.',
        'link' => '/lightpress/',
        'external' => false,
        'stats' => [
            ['label' => 'TTFB Cache HIT', 'value' => '0.74 ms'],
            ['label' => 'Artigos em Prod', 'value' => '48.800+'],
        ],
    ],
    [
        'title' => 'Sua Tech Lab - Chat (Plataforma Self-Hosted de Voz, Streaming 60 FPS & Chat E2EE)',
        'category' => 'WebRTC, IA & Tempo Real',
        'image' => '/uploads/2026/10/sua-tech-lab-chat3.webp',
        'description' => 'Desenvolvimento de uma plataforma completa e autônoma de comunicação em tempo real inspirada no Discord, otimizada para automobilismo virtual e comunidades de alta performance. O sistema conta com streaming de tela a 60 FPS com mixagem Web Audio nativa, cancelamento de ruído neural por IA (RNNoise WASM no cliente com 0% de CPU no servidor), mensagens diretas com criptografia de ponta a ponta (E2EE Zero-Knowledge) e persistência atômica no SQLite em modo WAL sob Raspberry Pi 4.',
        'link' => '/sua-tech-lab-chat/',
        'external' => false,
        'stats' => [
            ['label' => 'Taxa de Vídeo', 'value' => '60 FPS'],
            ['label' => 'CPU Servidor (IA)', 'value' => '0% (WASM)'],
        ],
    ],
    [
        'title' => 'Otimização de Site de Notícias',
        'category' => 'IA & Desenvolvimento Web',
        'image' => '/uploads/2026/02/site-speedracing.png',
        'description' => 'Desenvolvimento e otimização de um site de notícias com foco em velocidade e experiência do usuário. Otimizamos o site para que ele carregue em menos de 1 segundo e ofereça uma experiência fluida para os usuários, aplicando as melhores práticas de SEO e performance.',
        'link' => 'https://speedracing.com.br',
        'external' => true,
        'stats' => [
            ['label' => 'Conversão', 'value' => '+40%'],
            ['label' => 'Usuários', 'value' => '10.000'],
        ],
    ],
    [
        'title' => 'Criação de Discord',
        'category' => 'IA & Desenvolvimento Web',
        'image' => '/uploads/2026/02/site-imagem-portfolio-discord-fte.png',
        'description' => 'Criação de um servidor Discord para uma comunidade de jogos, com foco em engajamento, automação e interação entre os usuários por meio de arquitetura organizada de cargos, salas e permissões.',
        'link' => 'https://discord.gg/W66NHZ36T8',
        'external' => true,
        'stats' => [
            ['label' => 'Produtividade', 'value' => '+25%'],
            ['label' => 'Colaboradores', 'value' => '+50'],
        ],
    ],
    [
        'title' => 'Ecossistema Web3 & Automobilismo Virtual',
        'category' => 'IA & Desenvolvimento Web',
        'image' => '/uploads/2026/03/logo-fullthrottle-coin.jpg',
        'description' => 'Desenvolvimento de infraestrutura tecnológica para a Full Throttle eSports (FTE), unindo automobilismo virtual à tokenização na rede Polygon (FTC), e-commerce para sim racing e monetização de transmissões ao vivo.',
        'link' => '/nossa-jornada-full-throttle-esports/',
        'external' => false,
        'stats' => [
            ['label' => 'Transparência', 'value' => '100%'],
            ['label' => 'Tokens (Supply)', 'value' => '1.000.000'],
        ],
    ],
    [
        'title' => 'Bot de Monitoramento & Notificações Multiplataforma',
        'category' => 'Automação & IA',
        'image' => '/uploads/2026/10/bot-de-monitoramento.webp',
        'description' => 'Sistema autônomo desenvolvido em Python para monitorar em tempo real transmissões ao vivo, novos vídeos e Shorts no YouTube e lives na Twitch, despachando notificações para grupos no WhatsApp Web e Discord.',
        'link' => '/bot-monitoramento/',
        'external' => false,
        'stats' => [
            ['label' => 'Detecção', 'value' => '< 60s'],
            ['label' => 'Plataformas', 'value' => '4+ Canais'],
        ],
    ],
];

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$portfolioPageUrl = $canonicalOrigin . '/portfolio/';
$portfolioListItems = [];
foreach ($cases as $idx => $caseItem) {
    $caseUrl = str_starts_with($caseItem['link'], 'http')
        ? $caseItem['link']
        : ($canonicalOrigin . $caseItem['link']);
    $portfolioListItems[] = [
        '@type' => 'ListItem',
        'position' => $idx + 1,
        'item' => [
            '@type' => 'CreativeWork',
            'name' => $caseItem['title'],
            'description' => $caseItem['description'],
            'url' => $caseUrl,
            'creator' => ['@id' => $canonicalOrigin . '/#organization'],
        ],
    ];
}
$siWebPageReplacement = [
    '@type' => 'CollectionPage',
    '@id' => $portfolioPageUrl . '#webpage',
    'url' => $portfolioPageUrl,
    'name' => 'Portfólio e Casos de Sucesso — SuaInternet.COM',
    'description' => 'Casos reais em alta performance web, LightPress CMS, WebRTC, IA, automação e otimização Core Web Vitals.',
    'inLanguage' => 'pt-BR',
    'isPartOf' => ['@id' => $canonicalOrigin . '/#website'],
    'mainEntity' => ['@id' => $portfolioPageUrl . '#itemlist'],
];
$siExtraGraphNodes = [
    [
        '@type' => 'ItemList',
        '@id' => $portfolioPageUrl . '#itemlist',
        'name' => 'Projetos e Casos de Sucesso SuaInternet.COM',
        'itemListElement' => $portfolioListItems,
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $portfolioPageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Portfólio', 'item' => $portfolioPageUrl],
        ],
    ],
];
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="flex flex-col gap-4 max-w-3xl mb-16">
        <span class="text-primary font-bold tracking-[0.2em] uppercase text-xs">Nosso Portfólio</span>
        <h1 class="text-5xl lg:text-6xl font-black leading-tight tracking-tighter">
            Casos de Sucesso e Portfólio
        </h1>
        <p class="text-muted text-xl font-normal leading-relaxed">
            Transformando negócios globais através de tecnologia de ponta, design centrado no usuário e inovação digital contínua.
        </p>
    </div>

    <div class="grid grid-cols-1 gap-12">
        <?php foreach ($cases as $index => $item):
            $rowClass = ($index % 2 === 1) ? 'lg:flex-row-reverse' : 'lg:flex-row';
        ?>
            <div class="flex flex-col <?= $rowClass ?> items-stretch gap-10 glass-card rounded-3xl overflow-hidden p-8 transition-all duration-500 group">
                <div class="w-full lg:w-3/5 relative aspect-video rounded-2xl overflow-hidden shadow-2xl">
                    <div class="absolute inset-0 bg-gradient-to-tr from-primary/30 to-transparent z-10 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                    <?php if (!empty($item['theme_asset'])): ?>
                        <img src="<?= Security::e(ThemeManager::asset((string)$item['theme_asset'])) ?>"
                             alt="<?= Security::e((string)$item['title']) ?>"
                             width="960"
                             height="540"
                             loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                             <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
                             class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
                    <?php else: ?>
                        <?= ImageProcessor::renderPicture(
                            (string)$item['image'],
                            (string)$item['title'],
                            [
                                'class' => 'w-full h-full object-cover transition-transform duration-700 group-hover:scale-105',
                                'loading' => $index === 0 ? 'eager' : 'lazy',
                                'fetchpriority' => $index === 0 ? 'high' : null,
                                'width' => 960,
                                'height' => 540,
                                'picture_class' => 'block w-full h-full',
                            ]
                        ) ?>
                    <?php endif; ?>
                </div>

                <div class="flex w-full lg:w-2/5 flex-col justify-center gap-6">
                    <div class="space-y-4">
                        <span class="bg-primary/20 text-primary text-[10px] font-bold uppercase tracking-widest px-3 py-1 rounded-full">
                            <?= Security::e($item['category']) ?>
                        </span>
                        <h2 class="text-white text-3xl font-bold leading-tight group-hover:text-primary transition-colors">
                            <?= Security::e($item['title']) ?>
                        </h2>
                        <p class="text-muted text-base leading-relaxed">
                            <?= Security::e($item['description']) ?>
                        </p>
                    </div>

                    <div class="bg-white/5 rounded-2xl p-6 flex items-center justify-around border border-white/5 backdrop-blur-md">
                        <?php foreach ($item['stats'] as $sIdx => $stat): ?>
                            <div class="text-center">
                                <p class="text-primary text-3xl font-black tracking-tighter"><?= Security::e($stat['value']) ?></p>
                                <p class="text-muted text-[10px] font-bold uppercase tracking-widest"><?= Security::e($stat['label']) ?></p>
                            </div>
                            <?php if ($sIdx === 0): ?>
                                <div class="h-10 w-px bg-white/10"></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                    <div class="flex items-center justify-between mt-4">
                        <a href="<?= Security::e($item['link']) ?>"
                           <?= !empty($item['external']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                           aria-label="Ver Case Study: <?= Security::e($item['title']) ?>"
                           class="flex items-center gap-2 text-primary font-bold hover:gap-4 transition-all">
                            <span>Ver Case Study<span class="sr-only">: <?= Security::e($item['title']) ?></span></span>
                            <span class="material-symbols-outlined">arrow_forward</span>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
