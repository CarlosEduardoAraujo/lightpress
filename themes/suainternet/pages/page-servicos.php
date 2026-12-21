<?php
declare(strict_types=1);

use LightPress\Core\Security;

$services = [
    [
        'icon' => 'bolt',
        'title' => 'Implantação & Migração LightPress CMS',
        'description' => 'Substitua instalações lentas do WordPress pelo nosso CMS open source em PHP 8.5 puro: TTFB de 0.74ms, PageSpeed 100/100, IA editorial e migração completa com redirects 301.',
        'tag' => 'CMS & Scale',
        'link' => '/lightpress/',
    ],
    [
        'icon' => 'speed',
        'title' => 'Otimização Core Web Vitals',
        'description' => 'Aceleração de carregamento, eliminação de gargalos no mobile, redução de custos em anúncios e garantia de nota verde no Google sem quebrar seu design.',
        'tag' => 'Performance',
        'link' => '/otimizacao-core-web-vitals/',
    ],
    [
        'icon' => 'code',
        'title' => 'Desenvolvimento Web',
        'description' => 'Criação de ecossistemas digitais modernos, interfaces responsivas e aplicações de alta performance focadas na experiência do usuário.',
        'tag' => 'Tech',
        'link' => '/portfolio/',
    ],
    [
        'icon' => 'psychology',
        'title' => 'Análise de IA',
        'description' => 'Transformamos dados brutos em insights estratégicos através de algoritmos avançados e implementação de modelos de machine learning sob medida.',
        'tag' => 'Intelligence',
        'link' => '/modernizacao-de-legado-com-ia/',
    ],
    [
        'icon' => 'lightbulb',
        'title' => 'Consultoria Estratégica',
        'description' => 'Orientação especializada para arquitetar sua jornada de transformação digital, otimizando processos e escolhendo as melhores tecnologias.',
        'tag' => 'Strategy',
        'link' => '/contato/',
    ],
    [
        'icon' => 'cloud_done',
        'title' => 'Infraestrutura em Nuvem',
        'description' => 'Arquitetura escalável e segura na nuvem (AWS/Azure/GCP) para garantir que sua aplicação esteja sempre disponível e performante.',
        'tag' => 'Ops',
        'link' => '/contato/',
    ],
    [
        'icon' => 'database',
        'title' => 'Big Data & BI',
        'description' => 'Visualização de dados complexos em dashboards intuitivos para tomada de decisão baseada em evidências em tempo real.',
        'tag' => 'Data',
        'link' => '/contato/',
    ],
    [
        'icon' => 'security',
        'title' => 'Cyber Security',
        'description' => 'Proteção proativa contra ameaças digitais e auditorias de segurança para manter os dados da sua empresa e clientes protegidos.',
        'tag' => 'Security',
        'link' => '/contato/',
    ],
];

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$servicosPageUrl = $canonicalOrigin . '/servicos/';
$offerCatalogItems = [];
foreach ($services as $svc) {
    $offerCatalogItems[] = [
        '@type' => 'Offer',
        'itemOffered' => [
            '@type' => 'Service',
            'name' => $svc['title'],
            'description' => $svc['description'],
            'url' => $canonicalOrigin . $svc['link'],
            'provider' => ['@id' => $canonicalOrigin . '/#organization'],
            'areaServed' => 'BR',
        ],
    ];
}
$siExtraGraphNodes = [
    [
        '@type' => 'Service',
        '@id' => $servicosPageUrl . '#service',
        'name' => 'Serviços de Engenharia Web, Core Web Vitals, Segurança e IA',
        'serviceType' => 'Otimização de Performance Web, Segurança Cibernética, IA e Desenvolvimento Web',
        'url' => $servicosPageUrl,
        'provider' => ['@id' => $canonicalOrigin . '/#organization'],
        'areaServed' => 'BR',
        'description' => 'Otimização de sites lentos (Core Web Vitals 90+ no Mobile), blindagem Cloudflare/Nginx, implantação do LightPress CMS e modernização de sistemas legados com IA.',
        'hasOfferCatalog' => [
            '@type' => 'OfferCatalog',
            'name' => 'Catálogo de Serviços SuaInternet.COM',
            'itemListElement' => $offerCatalogItems,
        ],
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $servicosPageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Serviços', 'item' => $servicosPageUrl],
        ],
    ],
];
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="flex flex-col gap-4 mb-16 max-w-3xl">
        <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">O que fazemos</span>
        <h1 class="text-4xl md:text-5xl font-black leading-tight tracking-tight">Nossos Serviços Especializados</h1>
        <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
        <p class="text-muted text-lg mt-4 leading-relaxed">
            Oferecemos expertise técnica e consultiva para impulsionar sua inovação digital através de tecnologias emergentes e metodologias ágeis.
        </p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php foreach ($services as $service): ?>
            <div class="glass-card flex flex-col gap-6 rounded-2xl p-8 transition-all duration-300 group">
                <div class="w-16 h-16 rounded-xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all duration-500 shadow-inner">
                    <span class="material-symbols-outlined text-[36px]"><?= Security::e($service['icon']) ?></span>
                </div>
                <div class="flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-primary/60 border border-primary/20 px-2 py-0.5 rounded"><?= Security::e($service['tag']) ?></span>
                    </div>
                    <h2 class="text-white text-2xl font-bold leading-tight group-hover:text-primary transition-colors"><?= Security::e($service['title']) ?></h2>
                    <p class="text-muted text-base font-normal leading-relaxed"><?= Security::e($service['description']) ?></p>
                </div>
                <div class="mt-auto pt-6 border-t border-white/5">
                    <a href="<?= Security::e($service['link']) ?>" class="flex items-center gap-2 text-primary font-bold text-sm hover:gap-3 transition-all">
                        Saiba mais <span class="material-symbols-outlined text-sm">arrow_forward</span>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
