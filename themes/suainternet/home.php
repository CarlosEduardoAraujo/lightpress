<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\Seo;
use LightPress\Core\ThemeManager;

require __DIR__ . '/header.php';

$heroBadge = (string)ThemeManager::option('hero_badge', 'Engenharia Web • Performance, Segurança & IA');
$heroTitle = (string)ThemeManager::option('hero_title', 'Aceleramos sites lentos e blindamos operações digitais de alta performance');
$heroSubtitle = (string)ThemeManager::option('hero_subtitle', 'Especialistas em Core Web Vitals (Mobile 90+), segurança web com Cloudflare e Nginx, modernização de legado com IA e criação do LightPress CMS.');
$heroImage = BlockCompiler::sanitizeImageUrl((string)ThemeManager::option('hero_image', '/uploads/2026/02/pagina-home-fundo-direita-1024x576.jpg')) ?: '/uploads/2026/02/pagina-home-fundo-direita-1024x576.jpg';
$heroPrimaryText = (string)ThemeManager::option('hero_primary_cta_text', 'Solicitar Diagnóstico Gratuito');
$heroPrimaryLink = BlockCompiler::sanitizeUrl((string)ThemeManager::option('hero_primary_cta_link', '/otimizacao-core-web-vitals/#diagnostico')) ?: '/otimizacao-core-web-vitals/#diagnostico';
$heroSecondaryText = (string)ThemeManager::option('hero_secondary_cta_text', 'Ver Nossos Serviços');
$heroSecondaryLink = BlockCompiler::sanitizeUrl((string)ThemeManager::option('hero_secondary_cta_link', '/servicos/')) ?: '/servicos/';

$stat1Num = (string)ThemeManager::option('hero_stat_1_num', '100/100');
$stat1Label = (string)ThemeManager::option('hero_stat_1_label', 'PageSpeed (4 Pilares)');
$stat2Num = (string)ThemeManager::option('hero_stat_2_num', '0.74 ms');
$stat2Label = (string)ThemeManager::option('hero_stat_2_label', 'TTFB FastCGI Cache');
$stat3Num = (string)ThemeManager::option('hero_stat_3_num', '48.8k+');
$stat3Label = (string)ThemeManager::option('hero_stat_3_label', 'Artigos em Produção');

$homeCtaTitle = (string)ThemeManager::option('home_cta_title', 'Pronto para acelerar seu crescimento digital?');
$homeCtaSub = (string)ThemeManager::option('home_cta_subtitle', 'Junte-se a mais de 50 empresas que já transformaram seus negócios com a SuaInternet.COM.');
?>

<div class="relative">
    <div class="absolute top-0 left-0 w-full h-screen overflow-hidden -z-10 pointer-events-none">
        <div class="absolute top-[-10%] right-[-5%] w-[40%] h-[40%] bg-primary/20 blur-[120px] rounded-full"></div>
        <div class="absolute bottom-[20%] left-[-5%] w-[30%] h-[30%] bg-primary/10 blur-[100px] rounded-full"></div>
    </div>

    <section class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        <div class="hero-grid grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <div class="flex flex-col gap-8">
                <?php if ($heroBadge !== ''): ?>
                    <div class="inline-flex items-center gap-2 rounded-full bg-primary/10 border border-primary/30 px-4 py-1.5 w-fit">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                        </span>
                        <span class="text-xs font-bold uppercase tracking-wider text-primary"><?= Security::e($heroBadge) ?></span>
                    </div>
                <?php endif; ?>

                <div class="space-y-6">
                    <h1 class="text-5xl md:text-6xl xl:text-7xl font-black leading-[1.1] tracking-tight">
                        <?= Security::e($heroTitle) ?>
                    </h1>
                    <p class="max-w-[540px] text-lg text-muted leading-relaxed">
                        <?= Security::e($heroSubtitle) ?>
                    </p>
                </div>

                <div class="flex flex-wrap gap-4 pt-4">
                    <?php if ($heroPrimaryText !== ''): ?>
                        <a href="<?= Security::e($heroPrimaryLink) ?>" class="flex items-center gap-2 bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl text-base font-bold transition-all shadow-lg shadow-red-600/30">
                            <?= Security::e($heroPrimaryText) ?>
                            <?= Icon::svg('arrow_forward', 'w-5 h-5', 20) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($heroSecondaryText !== ''): ?>
                        <a href="<?= Security::e($heroSecondaryLink) ?>" class="flex items-center gap-2 border border-red-500/50 text-white hover:bg-red-600/10 px-8 py-4 rounded-xl text-base font-bold transition-all">
                            <?= Security::e($heroSecondaryText) ?>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="flex items-center gap-8 pt-10 border-t border-white/5">
                    <div>
                        <p class="text-3xl font-bold"><?= Security::e($stat1Num) ?></p>
                        <p class="text-sm text-muted uppercase tracking-wider"><?= Security::e($stat1Label) ?></p>
                    </div>
                    <div class="w-px h-10 bg-white/10"></div>
                    <div>
                        <p class="text-3xl font-bold"><?= Security::e($stat2Num) ?></p>
                        <p class="text-sm text-muted uppercase tracking-wider"><?= Security::e($stat2Label) ?></p>
                    </div>
                    <div class="w-px h-10 bg-white/10"></div>
                    <div>
                        <p class="text-3xl font-bold"><?= Security::e($stat3Num) ?></p>
                        <p class="text-sm text-muted uppercase tracking-wider"><?= Security::e($stat3Label) ?></p>
                    </div>
                </div>
            </div>

            <div class="relative">
                <div class="hero-card-box relative z-10 w-full aspect-square rounded-3xl overflow-hidden shadow-2xl bg-gradient-to-br from-primary/10 to-red-900/20 backdrop-blur-sm border border-white/10 flex items-center justify-center">
                    <div class="relative h-full w-full flex items-center justify-center">
                        <?= ImageProcessor::renderPicture(
                            $heroImage,
                            'SuaInternet - Soluções em Alta Performance e IA',
                            [
                                'width' => 1024,
                                'height' => 576,
                                'fetchpriority' => 'high',
                                'loading' => 'eager',
                                'decoding' => 'async',
                                'class' => 'absolute inset-0 w-full h-full object-cover opacity-20',
                                'picture_class' => 'absolute inset-0 w-full h-full block',
                            ]
                        ) ?>
                        <div class="relative z-20 flex flex-col items-center">
                            <div class="p-8 rounded-full bg-background/80 border border-primary/40 shadow-[0_0_50px_rgba(255,0,0,0.2)]">
                                <?= Icon::svg('neurology', 'w-20 h-20 text-primary animate-pulse', 80) ?>
                            </div>
                        </div>

                        <div class="absolute bottom-8 right-8 bg-black/60 backdrop-blur-xl border border-white/10 p-5 rounded-2xl hidden md:block">
                            <div class="flex items-center gap-4">
                                <div class="h-12 w-12 rounded-full bg-primary/20 flex items-center justify-center text-primary">
                                    <?= Icon::svg('taunt', 'w-6 h-6', 24) ?>
                                </div>
                                <div>
                                    <p class="text-[10px] font-medium text-muted uppercase tracking-widest">Otimização</p>
                                    <p class="text-xl font-bold">+42% de Otimização</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="absolute -top-10 -right-10 w-40 h-40 bg-primary/20 rounded-full blur-[60px] -z-10"></div>
                    <div class="absolute -bottom-10 -left-10 w-40 h-40 bg-red-800/20 rounded-full blur-[60px] -z-10"></div>
                </div>
            </div>
        </div>
    </section>

    <section class="max-w-7xl mx-auto px-6 py-12 lg:py-20">
        <div class="glass-card rounded-[2.5rem] p-8 sm:p-12 lg:p-16 border border-white/10 relative overflow-hidden group hover:border-emerald-500/30 transition-all duration-500 shadow-2xl">
            <div class="absolute -top-24 -right-24 w-80 h-80 bg-emerald-500/10 rounded-full blur-[100px] pointer-events-none group-hover:bg-emerald-500/20 transition-all duration-700"></div>
            <div class="absolute -bottom-24 -left-24 w-80 h-80 bg-primary/10 rounded-full blur-[100px] pointer-events-none"></div>

            <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-7 flex flex-col gap-6">
                    <div class="inline-flex items-center gap-2 rounded-full bg-emerald-500/10 border border-emerald-500/30 px-4 py-1.5 w-fit">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                        </span>
                        <span class="text-xs font-bold uppercase tracking-wider text-emerald-400">Serviço em Destaque • Core Web Vitals</span>
                    </div>

                    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight text-white">
                        Seu site rápido no celular e <span class="bg-gradient-to-r from-emerald-400 to-green-500 bg-clip-text text-transparent">aprovado pelo Google</span>.
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed max-w-xl">
                        Ganhe posições no SEO e pare de perder clientes em anúncios por páginas lentas. Eliminamos gargalos de carregamento, reduzimos o custo do tráfego pago e garantimos nota verde nos Core Web Vitals sem alterar seu design.
                    </p>

                    <div class="flex flex-wrap items-center gap-4 pt-2">
                        <a href="/otimizacao-core-web-vitals/" class="flex items-center gap-2.5 bg-emerald-700 hover:bg-emerald-800 text-white px-8 py-4 rounded-xl text-base font-bold transition-all shadow-lg shadow-emerald-600/30 transform hover:scale-[1.02]">
                            <span>Conhecer Otimização Core Web Vitals</span>
                            <?= Icon::svg('arrow_forward', 'w-5 h-5', 20) ?>
                        </a>
                        <a href="/otimizacao-core-web-vitals/#diagnostico" class="text-sm font-semibold text-slate-300 hover:text-white px-4 py-2 transition-colors flex items-center gap-1.5">
                            <?= Icon::svg('speed', 'w-4 h-4 text-emerald-400', 16) ?>
                            Solicitar Diagnóstico Rápido
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="bg-black/60 rounded-3xl p-6 sm:p-8 border border-white/10 backdrop-blur-xl relative shadow-2xl">
                        <div class="flex items-center justify-between pb-4 border-b border-white/10">
                            <div class="flex items-center gap-2">
                                <span class="w-3 h-3 rounded-full bg-red-500"></span>
                                <span class="w-3 h-3 rounded-full bg-yellow-500"></span>
                                <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
                                <span class="text-xs font-mono text-muted ml-1">Google PageSpeed Insights</span>
                            </div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400 bg-emerald-500/10 px-2 py-0.5 rounded border border-emerald-500/20">Mobile 90+</span>
                        </div>

                        <div class="py-6 flex items-center justify-around gap-4 text-center">
                            <div class="flex flex-col items-center">
                                <div class="w-20 h-20 rounded-full border-4 border-emerald-500 flex flex-col items-center justify-center bg-emerald-500/10 shadow-[0_0_20px_rgba(16,185,129,0.2)]">
                                    <span class="text-2xl font-black text-emerald-400">98</span>
                                    <span class="text-[8px] font-bold text-muted uppercase">Score</span>
                                </div>
                                <span class="text-xs font-bold text-white mt-2">Aprovado</span>
                            </div>

                            <div class="space-y-2 text-left">
                                <div class="flex items-center gap-2 text-xs">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                    <span class="text-muted">LCP:</span>
                                    <strong class="text-emerald-400 font-mono">0.9s</strong>
                                </div>
                                <div class="flex items-center gap-2 text-xs">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                    <span class="text-muted">INP:</span>
                                    <strong class="text-emerald-400 font-mono">38ms</strong>
                                </div>
                                <div class="flex items-center gap-2 text-xs">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                    <span class="text-muted">CLS:</span>
                                    <strong class="text-emerald-400 font-mono">0.00</strong>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-white/5 text-center">
                            <p class="text-xs text-muted">
                                <strong class="text-white">Design 100% preservado</strong> e rastreamento de anúncios mantido intacto.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="max-w-7xl mx-auto px-6 py-12 lg:py-20" aria-labelledby="home-lightpress-heading">
        <div class="glass-card rounded-[2.5rem] p-8 sm:p-12 lg:p-16 border border-white/10 relative overflow-hidden group hover:border-primary/40 transition-all duration-500 shadow-2xl">
            <div class="absolute -top-24 -left-24 w-80 h-80 bg-primary/15 rounded-full blur-[100px] pointer-events-none"></div>
            <div class="absolute -bottom-24 -right-24 w-80 h-80 bg-emerald-500/10 rounded-full blur-[100px] pointer-events-none"></div>

            <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-7 flex flex-col gap-6">
                    <div class="inline-flex items-center gap-2 rounded-full bg-primary/10 border border-primary/30 px-4 py-1.5 w-fit">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                        </span>
                        <span class="text-xs font-bold uppercase tracking-wider text-primary">Tecnologia Própria • Open Source + Enterprise</span>
                    </div>

                    <h2 id="home-lightpress-heading" class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight text-white">
                        Conheça o <span class="text-primary">LightPress CMS</span>: velocidade extrema além do WordPress.
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed max-w-xl">
                        Criamos um CMS minimalista em PHP 8.5 puro para portais com mais de 50.000 artigos e sites corporativos que exigem resposta sub-milissegundo, conversão nativa WebP/AVIF, IA editorial e segurança máxima — sem depender de dezenas de plugins lentos.
                    </p>

                    <div class="flex flex-wrap items-center gap-4 pt-2">
                        <a href="/lightpress/" class="flex items-center gap-2.5 bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl text-base font-bold transition-all shadow-lg shadow-red-600/30 transform hover:scale-[1.02]">
                            <span>Explorar o LightPress CMS</span>
                            <?= Icon::svg('arrow_forward', 'w-5 h-5', 20) ?>
                        </a>
                        <a href="/lightpress/#implantacao" class="text-sm font-semibold text-slate-300 hover:text-white px-4 py-2 transition-colors flex items-center gap-1.5">
                            <?= Icon::svg('bolt', 'w-4 h-4 text-primary', 16) ?>
                            Migrar meu Portal WordPress
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="bg-black/60 rounded-3xl p-6 sm:p-8 border border-white/10 backdrop-blur-xl relative shadow-2xl space-y-4">
                        <div class="flex items-center justify-between pb-4 border-b border-white/10">
                            <div class="flex items-center gap-2">
                                <span class="w-3 h-3 rounded-full bg-red-500"></span>
                                <span class="w-3 h-3 rounded-full bg-yellow-500"></span>
                                <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
                                <span class="text-xs font-mono text-muted ml-1">LightPress Engine v1.0</span>
                            </div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-primary bg-primary/10 px-2 py-0.5 rounded border border-primary/20">PHP 8.5</span>
                        </div>

                        <div class="grid grid-cols-2 gap-3 text-center">
                            <div class="p-4 rounded-2xl bg-white/5 border border-white/5">
                                <span class="text-2xl font-black text-emerald-400 block font-mono">0.74 ms</span>
                                <span class="text-[10px] text-muted uppercase font-bold tracking-wider">TTFB Cache HIT</span>
                            </div>
                            <div class="p-4 rounded-2xl bg-white/5 border border-white/5">
                                <span class="text-2xl font-black text-white block font-mono">100/100</span>
                                <span class="text-[10px] text-muted uppercase font-bold tracking-wider">4 Pilares Google</span>
                            </div>
                            <div class="p-4 rounded-2xl bg-white/5 border border-white/5">
                                <span class="text-2xl font-black text-white block font-mono">48.8k+</span>
                                <span class="text-[10px] text-muted uppercase font-bold tracking-wider">Artigos no Ar</span>
                            </div>
                            <div class="p-4 rounded-2xl bg-white/5 border border-white/5">
                                <span class="text-2xl font-black text-primary block font-mono">0 EAV</span>
                                <span class="text-[10px] text-muted uppercase font-bold tracking-wider">Zero wp_postmeta</span>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-white/5 text-center">
                            <p class="text-xs text-muted">
                                <strong class="text-white">Migrador WordPress nativo</strong> com redirecionamentos 301 automáticos.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="max-w-7xl mx-auto px-6 py-12 lg:py-20" aria-labelledby="home-proof-heading">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10">
            <div class="space-y-2">
                <span class="text-xs font-bold uppercase tracking-widest text-emerald-400">Engenharia Comprovada</span>
                <h2 id="home-proof-heading" class="text-3xl md:text-4xl font-black tracking-tight text-white">
                    Resultados Verificáveis em Produção
                </h2>
                <p class="text-muted text-base max-w-2xl">
                    Sem promessas genéricas: telemetria real de projetos que rodam em produção sob alta demanda.
                </p>
            </div>
            <a href="/portfolio/" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl border border-white/15 bg-white/5 hover:bg-primary hover:border-primary text-white text-sm font-bold transition-all shrink-0 w-fit">
                <span>Ver todos os casos</span>
                <?= Icon::svg('arrow_forward', 'w-4 h-4', 16) ?>
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col gap-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-primary bg-primary/10 border border-primary/20 px-2.5 py-1 rounded">Portal Editorial • Migração</span>
                    <span class="text-xs font-mono font-bold text-emerald-400">0.74 ms TTFB</span>
                </div>
                <h3 class="text-xl font-bold text-white">SpeedRacing &amp; LightPress CMS</h3>
                <p class="text-muted text-sm leading-relaxed">
                    Migração integral de 48.800+ artigos do WordPress para PHP 8.5 + Nginx FastCGI Cache, alcançando nota 100/100 nos 4 pilares do PageSpeed Insights.
                </p>
                <a href="/lightpress/" class="mt-auto text-sm font-semibold text-primary hover:underline inline-flex items-center gap-1.5">
                    <span>Explorar arquitetura LightPress</span>
                    <?= Icon::svg('arrow_forward', 'w-3.5 h-3.5', 14) ?>
                </a>
            </div>

            <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col gap-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-2.5 py-1 rounded">Core Web Vitals • CrUX</span>
                    <span class="text-xs font-mono font-bold text-emerald-400">100 / 100 / 100 / 100</span>
                </div>
                <h3 class="text-xl font-bold text-white">SuaInternet.COM (Mobile &amp; Desktop)</h3>
                <p class="text-muted text-sm leading-relaxed">
                    Avaliação CrUX aprovada na origem com LCP de 0,9s no Mobile, TBT 0 ms, CLS 0,001 e blindagem de cabeçalhos CSP/HSTS em produção.
                </p>
                <a href="/otimizacao-core-web-vitals/" class="mt-auto text-sm font-semibold text-emerald-400 hover:underline inline-flex items-center gap-1.5">
                    <span>Otimizar meu site</span>
                    <?= Icon::svg('arrow_forward', 'w-3.5 h-3.5', 14) ?>
                </a>
            </div>

            <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col gap-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-primary bg-primary/10 border border-primary/20 px-2.5 py-1 rounded">WebRTC &amp; IA Client-Side</span>
                    <span class="text-xs font-mono font-bold text-emerald-400">60 FPS • 0% CPU</span>
                </div>
                <h3 class="text-xl font-bold text-white">Sua Tech Lab — Chat E2EE</h3>
                <p class="text-muted text-sm leading-relaxed">
                    Plataforma self-hosted de voz e streaming a 60 FPS com cancelamento neural de ruído (RNNoise WASM no navegador) e criptografia ponta a ponta.
                </p>
                <a href="/sua-tech-lab-chat/" class="mt-auto text-sm font-semibold text-primary hover:underline inline-flex items-center gap-1.5">
                    <span>Ver estudo de caso</span>
                    <?= Icon::svg('arrow_forward', 'w-3.5 h-3.5', 14) ?>
                </a>
            </div>
        </div>
    </section>

    <?php if (!empty($recentPosts) && is_array($recentPosts)):
        $homeRecentPosts = array_slice($recentPosts, 0, 3);
        ImageProcessor::preloadDescriptions(array_filter(array_column($homeRecentPosts, 'featured_image')));
    ?>
    <section class="max-w-7xl mx-auto px-6 py-12 lg:py-20" aria-labelledby="home-blog-heading">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10">
            <div class="space-y-2">
                <span class="text-xs font-bold uppercase tracking-widest text-primary">Últimas do Blog</span>
                <h2 id="home-blog-heading" class="text-3xl md:text-4xl font-black tracking-tight text-white">
                    Insights Técnicos &amp; Artigos
                </h2>
                <p class="text-muted text-base max-w-2xl">
                    Análises práticas sobre Core Web Vitals, SEO técnico, arquitetura web e Inteligência Artificial aplicada.
                </p>
            </div>
            <a href="/blog/" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl border border-white/15 bg-white/5 hover:bg-primary hover:border-primary text-white text-sm font-bold transition-all shrink-0 w-fit">
                <span>Ver todos os artigos</span>
                <?= Icon::svg('arrow_forward', 'w-4 h-4', 16) ?>
            </a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <?php foreach ($homeRecentPosts as $rp):
                $rpSlug = (string)($rp['slug'] ?? '');
                $rpCatSlug = trim((string)($rp['category'] ?? 'geral'));
                $rpCatLabel = Seo::resolveCategoryName($rpCatSlug);
                $rpPubTs = !empty($rp['published_at']) ? (strtotime((string)$rp['published_at']) ?: time()) : time();
            ?>
                <article class="glass-card rounded-2xl overflow-hidden border border-white/10 hover:border-primary/40 transition-all flex flex-col group">
                    <a href="/<?= Security::e($rpSlug) ?>/" class="block aspect-video w-full overflow-hidden bg-surface">
                        <?php if (!empty($rp['featured_image'])):
                            $rpImg = ImageProcessor::getResponsiveCardData((string)$rp['featured_image'], (string)($rp['title'] ?? ''), !empty($rp['featured_media_id']) ? (string)$rp['featured_media_id'] : null);
                        ?>
                            <img src="<?= Security::e($rpImg['src']) ?>"<?= !empty($rpImg['srcset']) ? ' srcset="' . Security::e($rpImg['srcset']) . '" sizes="(max-width: 767px) 92vw, (max-width: 1279px) 31vw, 390px"' : '' ?> alt="<?= Security::e($rpImg['alt']) ?>" title="<?= Security::e($rpImg['title']) ?>" width="387" height="218" loading="lazy" decoding="async" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                        <?php else: ?>
                            <div class="w-full h-full bg-gradient-to-br from-primary/15 to-black flex items-center justify-center">
                                <?= Icon::svg('article', 'w-10 h-10 text-primary/40', 40) ?>
                            </div>
                        <?php endif; ?>
                    </a>
                    <div class="p-6 flex flex-col gap-3 flex-grow">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <a href="/categoria/<?= Security::e(rawurlencode($rpCatSlug)) ?>/" class="text-primary font-bold uppercase tracking-wider hover:underline">
                                <?= Security::e($rpCatLabel) ?>
                            </a>
                            <time datetime="<?= date('c', $rpPubTs) ?>" class="text-white/60">
                                <?= date('d/m/Y', $rpPubTs) ?>
                            </time>
                        </div>
                        <h3 class="text-xl font-bold leading-snug text-white group-hover:text-primary transition-colors line-clamp-2">
                            <a href="/<?= Security::e($rpSlug) ?>/"><?= Security::e((string)($rp['title'] ?? '')) ?></a>
                        </h3>
                        <?php if (!empty($rp['summary'])): ?>
                            <p class="text-muted text-sm line-clamp-2 leading-relaxed">
                                <?= Security::e(mb_strimwidth((string)$rp['summary'], 0, 120, '...')) ?>
                            </p>
                        <?php endif; ?>
                        <div class="mt-auto pt-3 border-t border-white/5 text-xs text-white/60 flex items-center justify-between">
                            <span>Por <?= Security::e((string)($rp['author_name'] ?? 'Equipe')) ?></span>
                            <a href="/<?= Security::e($rpSlug) ?>/" aria-label="Ler artigo: <?= Security::e((string)($rp['title'] ?? '')) ?>" class="text-white font-semibold group-hover:text-primary transition-colors">Ler artigo<span class="sr-only">: <?= Security::e((string)($rp['title'] ?? '')) ?></span> &rarr;</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="max-w-7xl mx-auto px-6 py-20">
        <div class="bg-red-600 rounded-[3rem] p-12 md:p-20 relative overflow-hidden text-center">
            <div class="absolute top-0 right-0 w-80 h-80 bg-white/10 rounded-full -mr-32 -mt-32 blur-[80px]"></div>
            <div class="absolute bottom-0 left-0 w-80 h-80 bg-black/20 rounded-full -ml-32 -mb-32 blur-[80px]"></div>

            <div class="relative z-10 max-w-2xl mx-auto flex flex-col gap-6">
                <h2 class="text-4xl md:text-5xl font-black leading-tight text-white"><?= Security::e($homeCtaTitle) ?></h2>
                <p class="text-white text-lg font-medium"><?= Security::e($homeCtaSub) ?></p>
                <div class="flex flex-col sm:flex-row gap-4 justify-center mt-4">
                    <a href="/contato/" class="bg-black text-white px-8 py-4 rounded-xl font-bold hover:bg-neutral-900 transition-all transform hover:scale-105 shadow-xl">
                        Iniciar um Projeto
                    </a>
                    <a href="/portfolio/" class="bg-transparent border-2 border-white text-white px-8 py-4 rounded-xl font-bold hover:bg-white/10 transition-all">
                        Ver Portfolio
                    </a>
                </div>
            </div>
        </div>
    </section>
</div>

<?php require __DIR__ . '/footer.php'; ?>
