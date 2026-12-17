<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$lpPageUrl = $canonicalOrigin . '/lightpress/';
$githubRepoUrl = 'https://github.com/CarlosEduardoAraujo/lightpress';

$lpSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'SoftwareApplication',
            '@id' => $lpPageUrl . '#software',
            'name' => 'LightPress CMS',
            'applicationCategory' => 'WebApplication',
            'applicationSubCategory' => 'Content Management System (CMS)',
            'operatingSystem' => 'Linux, Nginx, PHP 8.4, PHP 8.5',
            'softwareVersion' => '1.0',
            'url' => $lpPageUrl,
            'downloadUrl' => $githubRepoUrl,
            'author' => ['@id' => $canonicalOrigin . '/#organization'],
            'publisher' => ['@id' => $canonicalOrigin . '/#organization'],
            'isAccessibleForFree' => true,
            'description' => 'CMS open source minimalista em PHP 8.4 e 8.5 puro para portais de notícias de grande porte e sites corporativos, com TTFB de 0.74ms em FastCGI Cache, PageSpeed 100/100, pipeline nativo WebP/AVIF, IA editorial e segurança OWASP.',
            'featureList' => [
                'PHP 8.4 e PHP 8.5 puro com zero dependências externas no runtime público',
                'Modelo relacional plano sem tabelas EAV (wp_postmeta) para 50.000+ artigos',
                'Integração nativa com Nginx FastCGI Cache, Redis Cache Pro e Cloudflare API v4',
                'Pipeline de mídia automático WebP e AVIF com re-encoding seguro anti-poliglota',
                'Editor visual em Vanilla JS (< 50 KiB) com higienizador Docs/Word/Excel',
                'SEO nativo para Google Discover, Google News XML Sitemap e Schema.org @graph',
                'Utilitário CLI transacional para migração segura do WordPress com redirects 301',
            ],
            'offers' => [
                '@type' => 'Offer',
                'price' => '0',
                'priceCurrency' => 'BRL',
                'description' => 'Código-fonte Open Source gratuito com opções de migração assistida, customização e implantação Enterprise pela SuaInternet.COM.',
            ],
        ],
        [
            '@type' => 'Service',
            '@id' => $lpPageUrl . '#service',
            'name' => 'Migração WordPress e Implantação Enterprise LightPress CMS',
            'serviceType' => 'Engenharia de Software, Migração de CMS e Infraestrutura Web de Alta Performance',
            'url' => $lpPageUrl,
            'provider' => ['@id' => $canonicalOrigin . '/#organization'],
            'areaServed' => 'BR',
            'description' => 'Migração completa de portais WordPress para o LightPress CMS, desenvolvimento de temas exclusivos, configuração Nginx FastCGI + Redis Cache Pro e suporte corporativo.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $lpPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'LightPress CMS', 'item' => $lpPageUrl],
            ],
        ],
        [
            '@type' => 'FAQPage',
            '@id' => $lpPageUrl . '#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'Minha empresa perde posicionamento no Google ao migrar do WordPress para o LightPress?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Não. O migrador oficial importa artigos, autores, categorias, imagens e metadados do Yoast/RankMath em lotes transacionais, gerando automaticamente o mapa de redirecionamentos HTTP 301 de todas as URLs legadas e entregando páginas com nota 100/100 nos Core Web Vitals.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'A equipe de redação ou marketing precisa saber programar para publicar conteúdo?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'De forma alguma. O LightPress traz um editor visual contínuo moderno (< 50 KiB) onde jornalistas e redatores colam textos direto do Google Docs, Word ou planilhas Excel com limpeza automática de formatação, auto-embed de vídeos do YouTube, biblioteca de mídias Drag & Drop e prévia do Google ao vivo.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'O LightPress atende apenas portais de notícias ou também sites institucionais de empresas?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Atende ambos nativamente. O gerenciador de temas opera em modo híbrido: temas editoriais (news) para portais com grande volume diário de matérias na capa, e temas corporativos (corporate) com landing pages de alta conversão na raiz e blog desacoplado em /blog/ — como o próprio portal da SuaInternet.COM.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'É possível integrar automações com n8n, Inteligência Artificial e pixels de anúncios?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Sim. O ecossistema inclui plugins oficiais sem bloatware como AI Copilot (Gemini, OpenAI e Ollama local para linkagem interna e visão computacional em fotos), API Publisher (ingestão REST de rascunhos vindos do n8n com Application Passwords), Webhook Sender, Google Indexing API e IndexNow.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Qual infraestrutura de servidor é necessária para rodar o LightPress em produção?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => 'Por ser escrito em PHP 8.4/8.5 puro sem frameworks pesados e entregar páginas direto pelo FastCGI Cache do Nginx em SSD/NVMe, um único servidor Linux enxuto com MariaDB/MySQL (ou até SQLite) sustenta dezenas de milhares de artigos e picos severos de tráfego com fração do custo de servidores exigidos pelo WordPress.',
                    ],
                ],
            ],
        ],
    ],
];

$lpJson = json_encode($lpSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($lpJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $lpJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="relative min-h-screen overflow-hidden text-white">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-25 -z-10 pointer-events-none"></div>
    <div class="absolute -top-32 -right-32 w-[500px] h-[500px] bg-primary/15 rounded-full blur-[140px] -z-10 pointer-events-none"></div>
    <div class="absolute top-1/3 -left-32 w-[400px] h-[400px] bg-emerald-500/10 rounded-full blur-[130px] -z-10 pointer-events-none"></div>
    <div class="absolute bottom-1/4 right-0 w-[450px] h-[450px] bg-primary/10 rounded-full blur-[150px] -z-10 pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-6 py-16 lg:py-24">

        <!-- ===================================================== -->
        <!-- SEÇÃO 1: HERO & COMPARADOR DE TELEMETRIA EM TEMPO REAL -->
        <!-- ===================================================== -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-center mb-28 lg:mb-36">
            <div class="lg:col-span-7 flex flex-col gap-6 text-left">
                <div class="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full bg-primary/10 border border-primary/30 text-primary text-xs font-bold uppercase tracking-widest w-fit">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-primary"></span>
                    </span>
                    CMS Open Source • PHP 8.5 Puro • Zero Bloatware
                </div>

                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black leading-[1.1] tracking-tight">
                    O CMS ultra-veloz para empresas e portais que <span class="bg-gradient-to-r from-emerald-400 via-primary to-red-400 bg-clip-text text-transparent">superaram o WordPress</span>.
                </h1>

                <p class="text-muted text-lg sm:text-xl leading-relaxed max-w-2xl">
                    Projetado do zero para acervos de <strong class="text-white font-semibold">50.000+ publicações</strong> e sites corporativos de missão crítica. Elimine lentidão, excesso de plugins vulneráveis e sobrecarga de CPU com <strong class="text-white font-semibold">TTFB de 0,74 ms</strong>, SEO Google Discover nativo e nota máxima 100/100 no PageSpeed.
                </p>

                <div class="flex flex-wrap gap-3 pt-1 text-xs font-semibold text-slate-300">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                        <span class="material-symbols-outlined text-emerald-400 text-sm">bolt</span> Nginx FastCGI + Redis C-Driver
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                        <span class="material-symbols-outlined text-primary text-sm">shield_locked</span> Hardening OWASP &amp; PHPStan Nível 8
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/5 border border-white/10">
                        <span class="material-symbols-outlined text-amber-400 text-sm">auto_awesome</span> IA Editorial &amp; WebP/AVIF Nativo
                    </span>
                </div>

                <div class="flex flex-wrap gap-4 pt-3">
                    <a href="#implantacao"
                       class="flex items-center gap-2.5 bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl text-base font-bold transition-all transform hover:scale-[1.02] shadow-xl shadow-red-600/30">
                        <span class="material-symbols-outlined text-xl">rocket_launch</span>
                        Solicitar Migração ou Demonstração
                    </a>
                    <a href="<?= Security::e($githubRepoUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="flex items-center gap-2 border border-white/15 hover:border-emerald-400/50 hover:bg-white/5 text-slate-300 hover:text-white px-7 py-4 rounded-xl text-base font-semibold transition-all">
                        <span class="material-symbols-outlined text-lg">terminal</span>
                        Código Open Source (GitHub)
                    </a>
                </div>

                <!-- Métricas Reais Homologadas em Produção -->
                <div class="grid grid-cols-3 gap-4 pt-6 border-t border-white/10 max-w-xl">
                    <div>
                        <p class="text-2xl sm:text-3xl font-black text-emerald-400">0,74 ms</p>
                        <p class="text-xs text-muted font-medium mt-0.5">TTFB FastCGI Cache HIT</p>
                    </div>
                    <div>
                        <p class="text-2xl sm:text-3xl font-black text-white">100/100</p>
                        <p class="text-xs text-muted font-medium mt-0.5">Nos 4 Pilares PageSpeed</p>
                    </div>
                    <div>
                        <p class="text-2xl sm:text-3xl font-black text-white">48.800+</p>
                        <p class="text-xs text-muted font-medium mt-0.5">Artigos Reais em Produção</p>
                    </div>
                </div>
            </div>

            <!-- Coluna Direita: Painel Interativo LightPress vs CMS Legado -->
            <div class="lg:col-span-5 relative">
                <div class="glass-card rounded-3xl p-6 sm:p-8 border border-white/15 shadow-2xl relative overflow-hidden backdrop-blur-xl">
                    <div id="lp-bench-glow" class="absolute -top-20 -right-20 w-52 h-52 bg-emerald-500/20 rounded-full blur-[80px] transition-all duration-500"></div>

                    <div class="flex items-center justify-between pb-5 border-b border-white/10">
                        <div class="flex items-center gap-2.5">
                            <span class="flex h-3 w-3 rounded-full bg-red-500"></span>
                            <span class="flex h-3 w-3 rounded-full bg-yellow-500"></span>
                            <span class="flex h-3 w-3 rounded-full bg-emerald-500"></span>
                            <span class="text-xs text-muted font-mono ml-1">lightpress-benchmark • prod</span>
                        </div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400 px-2 py-0.5 rounded bg-emerald-500/10 border border-emerald-500/20">PHP 8.5 FPM</span>
                    </div>

                    <!-- Alternador LightPress vs CMS Legado -->
                    <div class="mt-5 p-1 bg-black/50 border border-white/10 rounded-xl flex items-center gap-1">
                        <button type="button" id="btn-lp-engine"
                                class="flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-white bg-emerald-700 shadow-md flex items-center justify-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">bolt</span>
                            LightPress CMS
                        </button>
                        <button type="button" id="btn-legacy-cms"
                                class="flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">warning</span>
                            CMS Legado + Plugins
                        </button>
                    </div>

                    <!-- Anel de Pontuação Lighthouse -->
                    <div class="py-8 flex flex-col items-center justify-center text-center">
                        <div class="relative w-36 h-36 flex items-center justify-center">
                            <svg class="w-full h-full -rotate-90" viewBox="0 0 100 100" aria-hidden="true">
                                <circle cx="50" cy="50" r="42" stroke="currentColor" stroke-width="8" class="text-white/10" fill="transparent"/>
                                <circle id="lp-score-ring" cx="50" cy="50" r="42" stroke="currentColor" stroke-width="8"
                                        stroke-dasharray="264" stroke-dashoffset="0" stroke-linecap="round"
                                        class="text-emerald-500 transition-all duration-700 ease-out" fill="transparent"/>
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span id="lp-score-val" class="text-5xl font-black tracking-tighter text-emerald-400 transition-colors duration-500">100</span>
                                <span class="text-[10px] uppercase font-bold text-muted tracking-widest mt-0.5">Lighthouse</span>
                            </div>
                        </div>

                        <div id="lp-bench-badge" class="mt-4 px-3.5 py-1 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500">
                            <span id="lp-bench-icon" class="material-symbols-outlined text-sm">verified</span>
                            <span id="lp-bench-status">Zero Dependências • FastCGI Cache HIT</span>
                        </div>
                    </div>

                    <!-- Grade de Telemetria Técnica -->
                    <div class="grid grid-cols-2 gap-3 pt-4 border-t border-white/10">
                        <div class="bg-black/40 p-3.5 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">TTFB Resposta</span>
                                <span id="lp-dot-ttfb" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="lp-val-ttfb" class="text-lg font-black text-emerald-400 font-mono transition-colors duration-500">0.74 ms</span>
                            <span id="lp-sub-ttfb" class="text-[10px] text-muted mt-0.5">Entrega estática SSD</span>
                        </div>

                        <div class="bg-black/40 p-3.5 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">Queries SQL (Hit)</span>
                                <span id="lp-dot-sql" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="lp-val-sql" class="text-lg font-black text-emerald-400 font-mono transition-colors duration-500">0 queries</span>
                            <span id="lp-sub-sql" class="text-[10px] text-muted mt-0.5">Sem tabelas EAV postmeta</span>
                        </div>

                        <div class="bg-black/40 p-3.5 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">Orçamento JS</span>
                                <span id="lp-dot-js" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="lp-val-js" class="text-lg font-black text-emerald-400 font-mono transition-colors duration-500">&lt; 15 KiB</span>
                            <span id="lp-sub-js" class="text-[10px] text-muted mt-0.5">Vanilla JS sem React/jQuery</span>
                        </div>

                        <div class="bg-black/40 p-3.5 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">RAM / Worker</span>
                                <span id="lp-dot-ram" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="lp-val-ram" class="text-lg font-black text-emerald-400 font-mono transition-colors duration-500">~4 MiB</span>
                            <span id="lp-sub-ram" class="text-[10px] text-muted mt-0.5">OPcache nativo PHP 8.5</span>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-t border-white/5 flex items-center justify-between text-[11px] text-slate-400 font-mono">
                        <span>LCP: <strong id="lp-val-lcp" class="text-emerald-400">0.7s</strong></span>
                        <span>TBT: <strong id="lp-val-tbt" class="text-emerald-400">0ms</strong></span>
                        <span>CLS: <strong id="lp-val-cls" class="text-emerald-400">0.00</strong></span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 2: POR QUE MIGRAR + SIMULADOR DE ESCALA          -->
        <!-- ===================================================== -->
        <section id="por-que-lightpress" class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    O Problema que Resolvemos
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Por que portais em crescimento e empresas <span class="text-primary">travam no modelo tradicional</span>
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Plataformas criadas há duas décadas acumulam dezenas de plugins para tarefas básicas. Quando o acervo ultrapassa milhares de páginas ou ocorre um pico de audiência, o custo operacional explode.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <!-- Dor 1 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-red-600/10 border border-red-500/20 flex items-center justify-center text-red-500 group-hover:bg-red-600 group-hover:text-white transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">database</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-red-400 px-2 py-0.5 rounded bg-red-500/10 border border-red-500/20">Fim do EAV (postmeta)</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-red-400 transition-colors">Modelo de Dados Plano e Direto</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        No WordPress, cada matéria espalha dezenas de linhas em <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">wp_postmeta</code>, gerando JOINs caríssimos. O LightPress centraliza os dados editoriais em registros planos indexados e isola contadores de leitura em <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">post_stats</code>, mantendo velocidade constante com 500 ou 100.000 artigos.
                    </p>
                </div>

                <!-- Dor 2 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400 group-hover:bg-amber-500 group-hover:text-black transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">extension_off</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400 px-2 py-0.5 rounded bg-amber-500/10 border border-amber-500/20">Zero Colcha de Retalhos</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-amber-400 transition-colors">Tudo Essencial já é Nativo</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        Esqueça pagar e atualizar 25 plugins diferentes que entram em conflito. SEO avançado, Sitemaps XML/News, conversão WebP/AVIF, cache em disco, redirecionamentos 301, controle de revisões e proteção contra força bruta já nascem integrados e auditados no núcleo.
                    </p>
                </div>

                <!-- Dor 3 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">savings</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400 px-2 py-0.5 rounded bg-emerald-500/10 border border-emerald-500/20">Até 80% Menos Infra</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-emerald-400 transition-colors">Picos Virais sem Derrubar o Servidor</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        Visitantes anônimos recebem HTML pré-compilado diretamente do Nginx em SSD/NVMe sem sequer acordar o PHP. Mesmo a contabilização de visualizações utiliza um micro-endpoint Fast-Path sem sessão que não invalida o cache editorial.
                    </p>
                </div>
            </div>

            <!-- Simulador Interativo de Escala & Economia -->
            <div class="mt-14 glass-card rounded-3xl p-6 sm:p-10 border border-white/10 bg-black/40">
                <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-8 pb-6 border-b border-white/10">
                    <div>
                        <span class="text-xs font-bold text-emerald-400 uppercase tracking-widest">Simulador de Escala Editorial &amp; Corporativa</span>
                        <h3 class="text-2xl font-black text-white mt-1">Compare o impacto no banco de dados e na infraestrutura</h3>
                        <p class="text-muted text-sm mt-1">Ajuste o tamanho do acervo de páginas/matérias da sua operação para simular o comportamento técnico.</p>
                    </div>
                    <div class="text-right">
                        <span class="text-xs text-muted block">Linhas evitadas em tabela EAV (postmeta):</span>
                        <span id="lp-sim-eav-saved" class="text-3xl sm:text-4xl font-black text-emerald-400 font-mono">~1.250.000 linhas</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-center">
                    <div>
                        <div class="flex justify-between text-sm font-bold mb-2">
                            <span class="text-slate-300">Volume do Acervo (Artigos / Páginas):</span>
                            <span id="lp-sim-posts-label" class="text-primary font-mono">50.000 publicações</span>
                        </div>
                        <input type="range" id="lp-sim-posts-range" min="5000" max="200000" step="5000" value="50000"
                               aria-label="Volume do acervo de publicações"
                               class="w-full h-2 bg-white/10 rounded-lg appearance-none cursor-pointer accent-red-600 focus:outline-none">
                        <div class="flex justify-between text-[11px] text-muted mt-2 font-mono">
                            <span>5.000</span>
                            <span>50.000 (SpeedRacing)</span>
                            <span>200.000+</span>
                        </div>
                    </div>

                    <div class="bg-black/60 rounded-2xl p-5 border border-white/10 text-xs text-slate-300 space-y-2.5">
                        <p class="flex items-center justify-between">
                            <span>Partições automáticas no Sitemap XML:</span>
                            <strong id="lp-sim-sitemaps" class="text-white font-mono text-sm">10 arquivos (zero timeout)</strong>
                        </p>
                        <p class="flex items-center justify-between">
                            <span>Tempo de resposta em Cache HIT (Nginx SSD):</span>
                            <strong id="lp-sim-ttfb" class="text-emerald-400 font-mono text-sm">~0.74 ms constante (O(1))</strong>
                        </p>
                        <p class="flex items-center justify-between">
                            <span>Redução estimada de CPU/RAM frente a CMS legado:</span>
                            <strong id="lp-sim-cpu" class="text-emerald-400 font-mono text-sm">Até 82% menos recursos</strong>
                        </p>
                        <p class="text-[11px] text-muted pt-1 border-t border-white/5">
                            *Cálculo baseado na média de 25 registros de metadados por post em instalações tradicionais com plugins de SEO, campos customizados e mídias.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 3: OS PILARES DE ENGENHARIA DO LIGHTPRESS        -->
        <!-- ===================================================== -->
        <section id="arquitetura" class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Arquitetura de Ponta a Ponta
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Engenharia limpa construída sobre <span class="text-primary">6 pilares inegociáveis</span>
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Cada componente do LightPress foi desenhado para entregar velocidade máxima ao leitor final, fluidez para quem escreve e tranquilidade absoluta para a equipe de infraestrutura.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <!-- Pilar 1 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">memory</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-emerald-400">01 • Core Enxuto</span>
                        <h3 class="text-2xl font-black text-white mt-1">PHP 8.4 / 8.5 Puro &amp; Tipagem Estrita</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        100% dos arquivos com <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">declare(strict_types=1)</code>, auditados em <strong class="text-white">PHPStan Nível 8</strong> e validados em matriz CI dual (PHP 8.4 e 8.5) com zero pacotes Composer pesados na renderização pública e compatibilidade dual MariaDB/MySQL e SQLite.
                    </p>
                </div>

                <!-- Pilar 2 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-primary/40 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">edit_note</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-primary">02 • Experiência Editorial</span>
                        <h3 class="text-2xl font-black text-white mt-1">Editor Visual Fluido (&lt; 50 KiB JS)</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        Canvas visual contínuo sem o peso do React/Redux. Possui higienizador inteligente de <strong class="text-white">Ctrl+V</strong> para Google Docs, Word e tabelas do Excel/Sheets, auto-embed de YouTube <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">nocookie</code>, histórico de revisões com lock otimista (HTTP 409) e fluxo <em class="text-slate-300">Autor → Editor → Admin</em>.
                    </p>
                </div>

                <!-- Pilar 3 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-amber-500/30 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center text-amber-400 group-hover:bg-amber-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">perm_media</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-amber-400">03 • Mídia Next-Gen</span>
                        <h3 class="text-2xl font-black text-white mt-1">Pipeline Automático WebP &amp; AVIF</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        Uploads passam por validação real de magic bytes e <strong class="text-white">re-encoding pixel a pixel</strong> (eliminando metadados maliciosos), gerando variantes responsivas e recortes para Google Discover (<code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">16:9</code>, <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">4:3</code>, <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">1:1</code>) com redução de até 98% no tamanho.
                    </p>
                </div>

                <!-- Pilar 4 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-cyan-500/30 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-cyan-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400 group-hover:bg-cyan-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">cloud_sync</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-cyan-400">04 • Cache Multicamada</span>
                        <h3 class="text-2xl font-black text-white mt-1">FastCGI SSD + Purga Cloudflare</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        Chaves FastCGI normalizadas (unificando acessos com <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">utm_*</code> e <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">fbclid</code>) e invalidação seletiva via Cloudflare API v4 pós-commit: apenas as URLs HTML impactadas são renovadas em milissegundos, mantendo assets estáticos intactos na borda.
                    </p>
                </div>

                <!-- Pilar 5 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">travel_explore</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-emerald-400">05 • Aquisição Orgânica</span>
                        <h3 class="text-2xl font-black text-white mt-1">SEO Técnico, Discover &amp; AI-Ready</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        Geração nativa de <strong class="text-white">Schema.org @graph</strong> (<code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">NewsArticle</code>, <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">FAQPage</code>, <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">VideoObject</code>, <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">ProfilePage</code> E-E-A-T), Google News Sitemap (48h), títulos duplos (Search vs Discover), RSS por editoria e versão Markdown (<code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">/{slug}.md</code>) para agentes de IA.
                    </p>
                </div>

                <!-- Pilar 6 -->
                <div class="glass-card rounded-3xl p-8 border border-white/10 hover:border-primary/40 transition-all flex flex-col gap-5 group">
                    <div class="w-14 h-14 rounded-2xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">security</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-primary">06 • Defesa em Profundidade</span>
                        <h3 class="text-2xl font-black text-white mt-1">Security by Design (OWASP)</h3>
                    </div>
                    <p class="text-muted text-sm leading-relaxed">
                        Senhas com hash <strong class="text-white">Argon2id</strong> em tempo constante, sessões revogáveis instantaneamente, CSP estrita sem <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">unsafe-inline</code> no portal público, sanitização DOMDocument, cliente Anti-SSRF com DNS Pinning e segredos cifrados com Libsodium / AES-256-GCM.
                    </p>
                </div>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 4: ECOSSISTEMA DE PLUGINS & TEMAS HÍBRIDOS       -->
        <!-- ===================================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
                <div class="lg:col-span-5 flex flex-col gap-6">
                    <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                        <span class="w-8 h-px bg-primary"></span>
                        Extensibilidade Sem Lentidão
                    </span>
                    <h2 class="text-3xl sm:text-4xl font-black leading-tight tracking-tight">
                        7 Módulos Oficiais &amp; Motor Híbrido <span class="text-primary">News + Corporate</span>
                    </h2>
                    <div class="h-1.5 w-20 bg-primary rounded-full"></div>
                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        Diferente de ecossistemas onde plugins degradam cada página visitada, os módulos do LightPress residem isolados fora da raiz pública (<code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">/plugins/</code>), usam tabelas relacionais dedicadas e executam tarefas externas após o commit — mantendo <strong class="text-white">impacto zero no carregamento público</strong>.
                    </p>

                    <!-- Card Motor Híbrido de Temas -->
                    <div class="glass-card rounded-2xl p-6 border border-white/10 bg-black/40 space-y-4 mt-2">
                        <div class="flex items-center gap-3">
                            <span class="w-10 h-10 rounded-xl bg-primary/15 border border-primary/30 flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined">palette</span>
                            </span>
                            <div>
                                <h3 class="text-lg font-bold text-white">Um CMS, Dois Mundos Nativos</h3>
                                <p class="text-xs text-muted">Alternância declarativa via <code class="text-white">theme.json</code> e customizador visual</p>
                            </div>
                        </div>
                        <div class="space-y-2.5 text-xs sm:text-sm text-slate-300">
                            <div class="p-3 rounded-xl bg-white/5 border border-white/5">
                                <strong class="text-white block">Modo Editorial (News / Portais):</strong>
                                <span class="text-muted">Capa dinâmica de alta densidade, mosaico de destaques, feeds segmentados por categoria, páginas de autor E-E-A-T e ranking de mais lidas.</span>
                            </div>
                            <div class="p-3 rounded-xl bg-white/5 border border-white/5">
                                <strong class="text-white block">Modo Institucional (Corporate / B2B):</strong>
                                <span class="text-muted">Landing pages de alta conversão e ferramentas WebGPU/WASM na raiz (<code class="text-white">/</code>), com blog corporativo isolado em <code class="text-white">/blog/</code> — exatamente como este site da SuaInternet.COM.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lista dos 7 Plugins Oficiais -->
                <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-primary/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-primary text-2xl">auto_awesome</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-primary/15 text-primary">Gemini • OpenAI • Ollama</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">AI Copilot Editorial</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Sugestão de links internos em 1 clique com grounding FULLTEXT (zero URLs inventadas) e visão computacional que gera <code class="text-white">alt_text</code>, legendas e tags visuais automáticas no acervo de fotos.
                        </p>
                    </div>

                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-emerald-500/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-emerald-400 text-2xl">bolt</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400">0.57 ms RTT</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">Redis Cache Pro</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Cache persistente em RAM via PhpRedis nativo com invalidação atômica O(1), Circuit Breaker automático, proteção Dogpile Lock, compressão <code class="text-white">zstd</code> e painel de telemetria 24h.
                        </p>
                    </div>

                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-amber-500/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-amber-400 text-2xl">api</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-amber-500/10 text-amber-400">n8n &amp; Automação</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">API Publisher REST</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Recebe pautas automatizadas de fluxos n8n e agentes de IA estritamente como rascunhos seguros para revisão humana, com Senhas de Aplicação (<code class="text-white">lp_app_...</code>) e chave de idempotência.
                        </p>
                    </div>

                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-cyan-500/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-cyan-400 text-2xl">manage_search</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-cyan-500/10 text-cyan-400">OAuth2 RS256</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">Google Indexing API v3</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Notificação instantânea pós-commit em lote (<code class="text-white">/batch</code>) para o Google Search com assinatura JWT nativa em PHP puro, controle de cota diária e credenciais cifradas em repouso.
                        </p>
                    </div>

                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-emerald-500/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-emerald-400 text-2xl">bolt</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-400">Bing • Yandex</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">IndexNow Nativo</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Indexação imediata em buscadores parceiros com chave dinâmica <code class="text-white">/{key}.txt</code> servida sem arquivos físicos e disparo assíncrono após liberar a resposta ao editor.
                        </p>
                    </div>

                    <div class="glass-card p-6 rounded-2xl border border-white/10 hover:border-primary/30 transition-all flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="material-symbols-outlined text-primary text-2xl">webhook</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-primary/15 text-primary">Multicanal &amp; Leads</span>
                        </div>
                        <h3 class="text-lg font-bold text-white">Webhooks + Contatos CRM</h3>
                        <p class="text-muted text-xs sm:text-sm leading-relaxed">
                            Disparo automático de novas publicações para Discord, Slack, Zapier ou n8n local, além de captura nativa de leads e newsletter com proteção anti-spam e exportação CSV segura.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 5: MIGRAÇÃO DO WORDPRESS & MODELOS DE ADOÇÃO     -->
        <!-- ===================================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-emerald-400 font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-emerald-400"></span>
                    Transição Segura e Sem Downtime
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Saia do WordPress preservando <span class="text-emerald-400">100% do seu SEO e histórico</span>
                </h2>
                <div class="h-1.5 w-24 bg-emerald-500 rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    O LightPress conta com um motor CLI dedicado de migração (<code class="text-sm bg-white/10 px-2 py-0.5 rounded text-white">bin/migrate-wp.php</code>) que importa dezenas de milhares de matérias em lotes auditáveis, sem tocar nem apagar seu servidor atual durante a homologação.
                </p>
            </div>

            <!-- 4 Etapas de Migração -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-20">
                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">01</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">science</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Auditoria &amp; Dry-Run</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Leitura somente-leitura da base WordPress em ambiente de staging com simulação completa (<code class="text-xs text-white">--dry-run</code>) e relatório de compatibilidade antes da virada.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        Zero risco ao site no ar
                    </div>
                </div>

                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">02</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">sync_alt</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Gutenberg, Clássico &amp; SEO</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Conversão estruturada de blocos Gutenberg e HTML clássico para o compilador semântico, preservando datas originais, autores e metadados do Yoast SEO e RankMath.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        Checkpoints retomáveis
                    </div>
                </div>

                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">03</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">photo_library</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Otimização do Acervo</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Conversão e catalogação em lote de todo o diretório <code class="text-xs text-white">wp-content/uploads</code> para WebP e AVIF com atualização automática das referências nas matérias.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        30.000+ fotos catalogadas
                    </div>
                </div>

                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between group hover:border-emerald-500/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-emerald-400 font-mono">04</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all">
                                <span class="material-symbols-outlined text-xl">alt_route</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Mapa 301 &amp; Virada DNS</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Mapeamento de todos os permalinks antigos na tabela <code class="text-xs text-white">redirects</code> com respostas 301 imediatas, garantindo zero links quebrados e ganho imediato de Core Web Vitals.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-emerald-400">
                        Autoridade Google blindada
                    </div>
                </div>
            </div>

            <!-- Modelos Híbridos de Adoção (Open Source + Enterprise SuaInternet.COM) -->
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">Liberdade Técnica + Suporte Especializado</span>
                <h3 class="text-3xl sm:text-4xl font-black text-white mt-2">
                    Como levar o <span class="text-primary">LightPress</span> para a sua empresa
                </h3>
                <p class="text-muted text-base sm:text-lg mt-3">
                    Zero aprisionamento tecnológico (<em>vendor lock-in</em>): código aberto auditável com a engenharia da SuaInternet.COM pronta para implantar, migrar e escalar sua operação.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-stretch">
                <!-- Modelo 1: Open Source -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border border-white/10 flex flex-col justify-between hover:border-white/20 transition-all">
                    <div>
                        <div class="flex justify-between items-center mb-6">
                            <span class="text-xs font-bold uppercase tracking-widest text-muted">Equipes Internas</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-white/10 text-slate-300 font-bold">Open Source</span>
                        </div>
                        <h4 class="text-2xl font-black text-white mb-2">Self-Hosted Community</h4>
                        <p class="text-muted text-sm mb-6">Ideal para desenvolvedores e times DevOps que desejam auditar, testar e hospedar por conta própria.</p>

                        <ul class="space-y-3 text-sm text-slate-300 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-emerald-400 text-base">check</span> Código completo em PHP 8.4 / 8.5 puro
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-emerald-400 text-base">check</span> Temas oficiais Portal de Notícias e Empresa
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-emerald-400 text-base">check</span> 7 plugins oficiais e utilitários CLI inclusos
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-emerald-400 text-base">check</span> Suíte com 11 baterias de testes automatizados
                            </li>
                        </ul>
                    </div>

                    <a href="<?= Security::e($githubRepoUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="w-full py-4 rounded-2xl bg-white/10 hover:bg-white/20 text-white font-bold text-center transition-all flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-lg">code</span>
                        Acessar Repositório GitHub
                    </a>
                </div>

                <!-- Modelo 2: Migração & Implantação Chave na Mão (Destaque) -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border-2 border-primary bg-primary/[0.04] flex flex-col justify-between relative shadow-2xl shadow-primary/20">
                    <div class="absolute -top-4 left-1/2 -translate-x-1/2 bg-primary text-white text-xs font-black uppercase px-4 py-1.5 rounded-full tracking-wider shadow-lg whitespace-nowrap">
                        Mais Procurado por Empresas
                    </div>

                    <div>
                        <div class="flex justify-between items-center mb-6 mt-2">
                            <span class="text-xs font-bold uppercase tracking-widest text-primary">Chave na Mão</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-primary/20 text-primary font-bold">SuaInternet.COM</span>
                        </div>
                        <h4 class="text-2xl font-black text-white mb-2">Migração &amp; Implantação Pro</h4>
                        <p class="text-muted text-sm mb-6">Nossa engenharia assume toda a migração ou construção do seu portal/site com identidade visual exclusiva.</p>

                        <ul class="space-y-3 text-sm text-slate-200 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5 font-semibold text-white">
                                <span class="material-symbols-outlined text-primary text-base">verified</span> Migração completa do WordPress sem perda de SEO
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Desenvolvimento de tema exclusivo da sua marca
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Tuning Nginx FastCGI + PHP 8.5 + Redis + Cloudflare
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Configuração de Google News, Discover &amp; Indexing API
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Treinamento da equipe editorial e laudo PageSpeed
                            </li>
                        </ul>
                    </div>

                    <a href="#implantacao"
                       class="w-full py-4 rounded-2xl bg-primary hover:bg-red-700 text-white font-black text-center transition-all transform hover:scale-[1.02] shadow-xl shadow-primary/30 block">
                        Solicitar Proposta de Implantação
                    </a>
                </div>

                <!-- Modelo 3: Enterprise & Evolução Contínua -->
                <div class="glass-card p-8 sm:p-10 rounded-3xl border border-white/10 flex flex-col justify-between hover:border-white/20 transition-all">
                    <div>
                        <div class="flex justify-between items-center mb-6">
                            <span class="text-xs font-bold uppercase tracking-widest text-muted">Operações Críticas</span>
                            <span class="text-xs px-2.5 py-1 rounded-full bg-white/10 text-slate-300 font-bold">B2B Enterprise</span>
                        </div>
                        <h4 class="text-2xl font-black text-white mb-2">Customização &amp; Operação</h4>
                        <p class="text-muted text-sm mb-6">Para grupos de mídia e empresas que demandam integrações sob medida, IA dedicada e SLA contínuo.</p>

                        <ul class="space-y-3 text-sm text-slate-300 border-t border-white/10 pt-6 mb-8">
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Criação de plugins e integrações ERP/CRM sob medida
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Esteiras automatizadas de pauta com n8n + IA curada
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Monitoramento proativo de infraestrutura e segurança
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="material-symbols-outlined text-primary text-base">check</span> Suporte prioritário direto com os arquitetos do CMS
                            </li>
                        </ul>
                    </div>

                    <a href="#implantacao"
                       class="w-full py-4 rounded-2xl bg-white text-black hover:bg-primary hover:text-white font-bold text-center transition-all block">
                        Falar com Especialista Enterprise
                    </a>
                </div>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 6: PROVA REAL EM PRODUÇÃO & FAQ                 -->
        <!-- ===================================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <!-- Banner de Prova em Produção -->
            <div class="glass-card rounded-3xl p-8 sm:p-12 border border-emerald-500/30 bg-emerald-500/5 mb-24 relative overflow-hidden">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                    <div class="lg:col-span-8 space-y-3">
                        <span class="text-xs font-bold uppercase tracking-widest text-emerald-400 inline-flex items-center gap-2">
                            <span class="material-symbols-outlined text-base">verified</span>
                            Comprovado em Escala Real de Produção
                        </span>
                        <h3 class="text-2xl sm:text-3xl font-black text-white">
                            Homologado em produção com mais de 48.800 artigos publicados
                        </h3>
                        <p class="text-muted text-sm sm:text-base leading-relaxed">
                            O LightPress não é um protótipo acadêmico: ele alimenta diariamente tanto o portal de automobilismo <strong class="text-white">SpeedRacing.com.br</strong> (48.842 matérias ativas, FCP de 0,4s, LCP de 0,7s e 0ms de TBT) quanto o próprio ecossistema corporativo e ferramentas da <strong class="text-white">SuaInternet.COM</strong> que você está navegando agora.
                        </p>
                    </div>
                    <div class="lg:col-span-4 grid grid-cols-2 gap-3">
                        <div class="p-4 rounded-2xl bg-black/50 border border-white/10 text-center">
                            <span class="text-2xl font-black text-emerald-400 block font-mono">100/100</span>
                            <span class="text-[10px] uppercase tracking-wider text-muted font-bold">Perf • A11y • SEO</span>
                        </div>
                        <div class="p-4 rounded-2xl bg-black/50 border border-white/10 text-center">
                            <span class="text-2xl font-black text-white block font-mono">0.57 ms</span>
                            <span class="text-[10px] uppercase tracking-wider text-muted font-bold">Redis RTT Médio</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Perguntas Frequentes -->
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Dúvidas Frequentes
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Perguntas de Decisores e CTOs
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
            </div>

            <div class="space-y-4 max-w-4xl">
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer" open>
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Minha empresa perde posicionamento no Google ao migrar do WordPress para o LightPress?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Não — a tendência é ganhar posições. Nosso pipeline de migração importa todo o acervo, preserva títulos e meta descriptions do Yoast/RankMath, mantém slugs canônicos e gera automaticamente redirecionamentos <strong class="text-white">HTTP 301</strong> para qualquer URL legada, somando isso a métricas verdes imediatas nos Core Web Vitals.
                    </div>
                </details>

                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>A equipe de redação ou marketing precisa saber programar para publicar conteúdo?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        De forma alguma. O painel administrativo foi desenhado para produtividade jornalística: basta escrever ou colar textos direto do <strong class="text-white">Google Docs, Microsoft Word ou tabelas do Excel</strong>, arrastar fotos para conversão automática, colar links do YouTube para embed instantâneo e visualizar a prévia exata do Google antes de publicar.
                    </div>
                </details>

                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>O LightPress atende apenas portais de notícias ou também sites institucionais de empresas?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Atende ambos nativamente. O sistema possui roteamento híbrido para temas <strong class="text-white">editoriais</strong> (foco em alto volume diário de notícias na capa) e temas <strong class="text-white">corporativos</strong> (landing pages comerciais, páginas de serviços/ferramentas e blog separado em <code class="text-white">/blog/</code>).
                    </div>
                </details>

                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>É possível integrar automações com n8n, Inteligência Artificial e pixels de anúncios?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Sim. Além dos plugins nativos <strong class="text-white">AI Copilot</strong> (Gemini, OpenAI e Ollama) e <strong class="text-white">API Publisher</strong> (ingestão segura de rascunhos via REST API para fluxos n8n), podemos integrar Google Tag Manager, Analytics, Meta Pixel e webhooks corporativos sem comprometer a nota de performance.
                    </div>
                </details>

                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Qual infraestrutura de servidor é necessária para rodar o LightPress em produção?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Um servidor VPS ou dedicado Linux enxuto com <strong class="text-white">Nginx, PHP 8.4 ou 8.5 FPM e MariaDB/MySQL</strong> (ou mesmo SQLite para projetos compactos) já entrega desempenho extraordinário, reduzindo drasticamente faturas mensais de nuvem superdimensionadas.
                    </div>
                </details>
            </div>
        </section>

        <!-- ===================================================== -->
        <!-- SEÇÃO 7: FORMULÁRIO DE CONVERSÃO B2B (#implantacao)   -->
        <!-- ===================================================== -->
        <section id="implantacao" class="py-20 lg:py-28 border-t border-white/10">
            <div class="glass-card rounded-[3rem] p-8 sm:p-14 lg:p-16 border border-white/15 bg-gradient-to-br from-neutral-950 via-[#111111] to-black shadow-2xl relative overflow-hidden">
                <div class="absolute -top-32 -left-32 w-80 h-80 bg-red-600/15 rounded-full blur-[100px] pointer-events-none"></div>
                <div class="absolute -bottom-32 -right-32 w-80 h-80 bg-emerald-500/15 rounded-full blur-[100px] pointer-events-none"></div>

                <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                    <div class="lg:col-span-6 flex flex-col gap-6">
                        <span class="text-emerald-400 font-bold uppercase tracking-widest text-xs inline-flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            Avaliação Técnica &amp; Comercial Gratuita
                        </span>

                        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight text-white">
                            Pronto para acelerar sua operação com o <span class="text-primary">LightPress CMS</span>?
                        </h2>

                        <p class="text-muted text-base sm:text-lg leading-relaxed">
                            Conte-nos sobre o seu portal atual ou novo projeto corporativo. Os próprios engenheiros criadores do LightPress analisarão seu cenário e apresentarão o plano ideal de migração ou implantação.
                        </p>

                        <div class="space-y-3 pt-2">
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Análise de viabilidade e inventário para migração WordPress</span>
                            </div>
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Arquitetura de tema exclusivo, SEO Google Discover e IA editorial</span>
                            </div>
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Código 100% transparente sem mensalidades abusivas por pageview</span>
                            </div>
                        </div>
                    </div>

                    <div class="lg:col-span-6">
                        <div data-contact-wrap class="bg-black/60 rounded-3xl p-6 sm:p-10 border border-white/10 backdrop-blur-xl shadow-xl">
                            <div class="hidden" aria-hidden="true">
                                <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                            </div>
                            <form data-contact-form data-servico="LightPress CMS - Implantação / Migração" data-form-load-time="<?= time() ?>" method="POST" action="/api/leads/contact" toolname="request_lightpress_migration_quote" tooldescription="Solicitar diagnóstico ou orçamento para implantação ou migração de portal para o LightPress CMS." class="space-y-5">
                                <div class="js-contact-feedback si-form-feedback" role="status"></div>

                                <div>
                                    <label for="lp-empresa-projeto" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        URL do Site / Portal Atual ou Empresa <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">language</span>
                                        <input type="text" id="lp-empresa-projeto" name="empresa_ou_projeto" required toolparamdescription="URL do portal atual ou nome da empresa."
                                               placeholder="Ex: https://seuportal.com.br ou Nome da Empresa"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="lp-nome" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        Seu Nome Completo <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">person</span>
                                        <input type="text" id="lp-nome" name="nome" required toolparamdescription="Nome completo da pessoa solicitante."
                                               placeholder="Ex: Carlos Silva"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="lp-contato" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        WhatsApp ou E-mail Corporativo <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">contact_phone</span>
                                        <input type="text" id="lp-contato" name="contato" required toolparamdescription="WhatsApp ou endereço de e-mail corporativo para retorno."
                                               placeholder="(11) 99999-9999 ou voce@suaempresa.com.br"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="lp-objetivo" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        Qual o seu cenário principal? <span class="text-muted text-[10px]">(Opcional)</span>
                                    </label>
                                    <select id="lp-objetivo" name="objetivo" toolparamdescription="Cenário principal do projeto ou migração."
                                            class="w-full bg-[#161616] border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:outline-none focus:border-primary transition-all">
                                        <option value="Migrar portal ou blog WordPress para o LightPress">Migrar portal ou blog WordPress para o LightPress</option>
                                        <option value="Criar novo portal de notícias de alta performance">Criar novo portal de notícias de alta performance</option>
                                        <option value="Novo site institucional corporativo com LightPress">Novo site institucional corporativo com LightPress</option>
                                        <option value="Customização Enterprise, plugins IA/n8n ou suporte dedicado">Customização Enterprise, plugins IA/n8n ou suporte dedicado</option>
                                    </select>
                                </div>

                                <button type="submit"
                                        class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-4 rounded-xl text-base transition-all transform hover:scale-[1.02] shadow-xl shadow-red-600/30 flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined">rocket_launch</span>
                                    Solicitar Diagnóstico &amp; Proposta LightPress
                                </button>

                                <p class="text-[11px] text-muted text-center leading-normal">
                                    Seus dados são confidenciais e protegidos pela LGPD. Retorno direto pela equipe de engenharia SuaInternet.COM.
                                </p>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </div>
</div>

<script src="<?= Security::e(ThemeManager::asset('js/tools-lightpress.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/footer.php'; ?>
