<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$cwvPageUrl = $canonicalOrigin . '/otimizacao-core-web-vitals/';
$cwvSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Service',
            '@id' => $cwvPageUrl . '#service',
            'name' => 'Otimização Core Web Vitals',
            'serviceType' => 'Otimização de Performance Web e Core Web Vitals',
            'url' => $cwvPageUrl,
            'provider' => ['@id' => $canonicalOrigin . '/#organization'],
            'areaServed' => 'BR',
            'description' => 'Auditoria técnica e otimização de LCP, INP e CLS para aprovação nos Core Web Vitals do Google sem alterar o design.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $cwvPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Serviços', 'item' => $canonicalOrigin . '/servicos/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Otimização Core Web Vitals', 'item' => $cwvPageUrl],
            ],
        ],
        [
            '@type' => 'FAQPage',
            '@id' => $cwvPageUrl . '#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'Quanto tempo leva para otimizar um site?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'O processo de auditoria, intervenção técnica e validação dos Core Web Vitals geralmente leva entre 3 a 7 dias úteis, dependendo do porte da aplicação e da complexidade da infraestrutura.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Quais plataformas vocês atendem?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Atendemos WordPress, WooCommerce, plataformas headless, landing pages estáticas em HTML/CSS/JS, Shopify, Laravel e aplicações customizadas em PHP ou Node.js.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'A pontuação de velocidade pode cair depois de algum tempo?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'O código e a arquitetura de cache entregues são definitivos. No entanto, se novas imagens muito pesadas forem inseridas sem tratamento ou se novos scripts não otimizados forem instalados, a nota pode oscilar. Por isso, entregamos um guia de boas práticas e oferecemos acompanhamento contínuo.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Vocês garantem nota 100 no Google PageSpeed Insights?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => "Trabalhamos com transparência e foco comercial real: nossa meta é a aprovação integral nas métricas de campo do Core Web Vitals (LCP, INP e CLS) e notas verdes 90+ em Mobile. Não buscamos 'truques de vaidade' que apenas enganam ferramentas sintéticas sem gerar velocidade perceptível para o usuário final."],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Minhas tags do Google Tag Manager, Pixel do Meta ou TikTok serão afetadas?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Absolutamente não. Reorganizamos a fila de prioridades de execução (Tag Sequencing) para que os scripts disparem com precisão sem travar a thread principal de renderização. Suas conversões continuam 100% monitoradas.'],
                ],
            ],
        ],
    ],
];
$cwvJson = json_encode($cwvSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($cwvJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $cwvJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="relative min-h-screen overflow-hidden text-white">
    <!-- Ambient Background Gradients -->
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-25 -z-10 pointer-events-none"></div>
    <div class="absolute -top-32 -right-32 w-[500px] h-[500px] bg-primary/15 rounded-full blur-[140px] -z-10 pointer-events-none"></div>
    <div class="absolute top-1/3 -left-32 w-[400px] h-[400px] bg-emerald-500/10 rounded-full blur-[130px] -z-10 pointer-events-none"></div>
    <div class="absolute bottom-1/4 right-0 w-[450px] h-[450px] bg-primary/10 rounded-full blur-[150px] -z-10 pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-6 py-16 lg:py-24">

        <!-- ========================================== -->
        <!-- SEÇÃO 1: HERO SECTION & PSI MOCKUP         -->
        <!-- ========================================== -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-center mb-28 lg:mb-36">
            
            <!-- Coluna Esquerda: Copy & CTAs -->
            <div class="lg:col-span-7 flex flex-col gap-6 text-left">
                <div class="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-bold uppercase tracking-widest w-fit">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                    </span>
                    Performance Web & Core Web Vitals
                </div>

                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black leading-[1.1] tracking-tight">
                    Seu site rápido, aprovado no Google e pronto para converter <span class="bg-gradient-to-r from-emerald-400 via-primary to-red-400 bg-clip-text text-transparent">até 2x mais</span>.
                </h1>

                <p class="text-muted text-lg sm:text-xl leading-relaxed max-w-2xl">
                    Eliminamos gargalos de carregamento, reduzimos o custo dos seus anúncios e garantimos nota verde nos Core Web Vitals — <strong class="text-white font-semibold">sem alterar seu design</strong> e <strong class="text-white font-semibold">sem desativar seus pixels de rastreamento</strong>.
                </p>

                <div class="flex flex-wrap gap-4 pt-2">
                    <a href="#diagnostico" 
                       class="flex items-center gap-2.5 bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl text-base font-bold transition-all transform hover:scale-[1.02] shadow-xl shadow-red-600/30">
                        <span class="material-symbols-outlined text-xl">speed</span>
                        Solicitar Diagnóstico Gratuito
                    </a>
                    <a href="#impacto-financeiro" 
                       class="flex items-center gap-2 border border-white/15 hover:border-emerald-400/50 hover:bg-white/5 text-slate-300 hover:text-white px-7 py-4 rounded-xl text-base font-semibold transition-all">
                        Entenda o Impacto no Faturamento
                        <span class="material-symbols-outlined text-sm">arrow_downward</span>
                    </a>
                </div>

                <!-- Credenciais Rápidas -->
                <div class="grid grid-cols-3 gap-4 pt-6 border-t border-white/10 max-w-xl">
                    <div>
                        <p class="text-2xl font-black text-white">90+</p>
                        <p class="text-xs text-muted font-medium mt-0.5">Média Mobile PSI</p>
                    </div>
                    <div>
                        <p class="text-2xl font-black text-emerald-400">&lt; 1.2s</p>
                        <p class="text-xs text-muted font-medium mt-0.5">LCP Otimizado</p>
                    </div>
                    <div>
                        <p class="text-2xl font-black text-white">100%</p>
                        <p class="text-xs text-muted font-medium mt-0.5">Design & Pixels Blindados</p>
                    </div>
                </div>
            </div>

            <!-- Coluna Direita: Mockup Interativo PSI -->
            <div class="lg:col-span-5 relative">
                <div class="glass-card rounded-3xl p-6 sm:p-8 border border-white/15 shadow-2xl relative overflow-hidden backdrop-blur-xl">
                    
                    <!-- Glow decorativo de fundo -->
                    <div id="psi-glow" class="absolute -top-20 -right-20 w-52 h-52 bg-emerald-500/20 rounded-full blur-[80px] transition-all duration-500"></div>

                    <!-- Header do Mockup PSI -->
                    <div class="flex items-center justify-between pb-5 border-b border-white/10">
                        <div class="flex items-center gap-2.5">
                            <span class="flex h-3 w-3 rounded-full bg-red-500"></span>
                            <span class="flex h-3 w-3 rounded-full bg-yellow-500"></span>
                            <span class="flex h-3 w-3 rounded-full bg-emerald-500"></span>
                            <span class="text-xs text-muted font-mono ml-1">PageSpeed Insights • Mobile</span>
                        </div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 px-2 py-0.5 rounded bg-white/5">Simulador Real</span>
                    </div>

                    <!-- Switcher Antes / Depois -->
                    <div class="mt-5 p-1 bg-black/50 border border-white/10 rounded-xl flex items-center gap-1">
                        <button type="button" id="btn-show-after" 
                                data-psi-mode="after"
                                class="flex-1 py-2 text-xs font-bold rounded-lg transition-all text-white bg-emerald-700 shadow-md flex items-center justify-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">verified</span>
                            Otimizado (SuaInternet)
                        </button>
                        <button type="button" id="btn-show-before" 
                                data-psi-mode="before"
                                class="flex-1 py-2 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">warning</span>
                            Antes da Otimização
                        </button>
                    </div>

                    <!-- Score Dial Circular -->
                    <div class="py-8 flex flex-col items-center justify-center text-center">
                        <div class="relative w-36 h-36 flex items-center justify-center">
                            <!-- Anel SVG de pontuação -->
                            <svg class="w-full h-full -rotate-90" viewBox="0 0 100 100">
                                <circle cx="50" cy="50" r="42" stroke="currentColor" stroke-width="8" class="text-white/10" fill="transparent"/>
                                <circle id="psi-circle" cx="50" cy="50" r="42" stroke="currentColor" stroke-width="8" 
                                        stroke-dasharray="264" stroke-dashoffset="15" stroke-linecap="round" 
                                        class="text-emerald-500 transition-all duration-700 ease-out" fill="transparent"/>
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span id="psi-score-number" class="text-5xl font-black tracking-tighter text-emerald-400 transition-colors duration-500">98</span>
                                <span class="text-[10px] uppercase font-bold text-muted tracking-widest mt-0.5">Pontuação</span>
                            </div>
                        </div>

                        <!-- Status Badge -->
                        <div id="psi-status-badge" class="mt-4 px-3.5 py-1 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500">
                            <span class="material-symbols-outlined text-sm">check_circle</span>
                            <span id="psi-status-text">Aprovado no Core Web Vitals</span>
                        </div>
                    </div>

                    <!-- Métricas Detalhadas (LCP, INP, CLS) -->
                    <div class="grid grid-cols-3 gap-3 pt-4 border-t border-white/10">
                        <!-- LCP -->
                        <div class="bg-black/30 p-3 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">LCP</span>
                                <span id="lcp-dot" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="lcp-val" class="text-lg font-black text-emerald-400 transition-colors duration-500">0.9 s</span>
                            <span class="text-[9px] text-muted leading-tight mt-0.5">Carregamento</span>
                        </div>
                        <!-- INP -->
                        <div class="bg-black/30 p-3 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">INP</span>
                                <span id="inp-dot" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="inp-val" class="text-lg font-black text-emerald-400 transition-colors duration-500">38 ms</span>
                            <span class="text-[9px] text-muted leading-tight mt-0.5">Interatividade</span>
                        </div>
                        <!-- CLS -->
                        <div class="bg-black/30 p-3 rounded-xl border border-white/5 flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[11px] font-bold text-muted">CLS</span>
                                <span id="cls-dot" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            </div>
                            <span id="cls-val" class="text-lg font-black text-emerald-400 transition-colors duration-500">0.00</span>
                            <span class="text-[9px] text-muted leading-tight mt-0.5">Estabilidade</span>
                        </div>
                    </div>

                    <!-- Micro Telemetria Adicional -->
                    <div class="mt-3 flex items-center justify-between text-[11px] text-slate-400 px-1 font-mono">
                        <span>FCP: <strong id="fcp-val" class="text-emerald-400 font-bold">0.6s</strong></span>
                        <span>TTFB: <strong id="ttfb-val" class="text-emerald-400 font-bold">120ms</strong></span>
                        <span>Brotli: <strong class="text-white font-bold">Ativo</strong></span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 2: O CUSTO INVISÍVEL DA LENTIDÃO     -->
        <!-- ========================================== -->
        <section id="impacto-financeiro" class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Diagnóstico do Problema
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    A cada segundo de espera, seu tráfego vai embora <span class="text-primary">antes de conhecer sua oferta</span>
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Lentidão não é um detalhe estético — é um vazamento contínuo no caixa da sua empresa. Quando uma página demora para responder, quem paga a conta é o seu ROI.
                </p>
            </div>

            <!-- 3 Cards de Impacto Financeiro -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <!-- Card 1 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-red-600/10 border border-red-500/20 flex items-center justify-center text-red-500 group-hover:bg-red-600 group-hover:text-white transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">trending_down</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-red-400 px-2 py-0.5 rounded bg-red-500/10 border border-red-500/20">Até 53% Desperdiçado</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-red-400 transition-colors">Desperdício de Tráfego Pago</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        Se a sua página de destino demora mais de 3 segundos para abrir no celular, mais da metade dos cliques nos seus anúncios no Google Ads e Meta Ads são perdidos antes mesmo do conteúdo carregar. Você paga pelo clique, mas o usuário nunca chega.
                    </p>
                </div>

                <!-- Card 2 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400 group-hover:bg-amber-500 group-hover:text-black transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">search_off</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400 px-2 py-0.5 rounded bg-amber-500/10 border border-amber-500/20">Algoritmo Google 2026</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-amber-400 transition-colors">Penalização no Google (SEO)</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        Os algoritmos de busca do Google priorizam sites ágeis e estáveis. Páginas reprovadas no Core Web Vitals perdem posições no ranking orgânico para concorrentes que investiram em infraestrutura, elevando o custo de aquisição da sua marca.
                    </p>
                </div>

                <!-- Card 3 -->
                <div class="glass-card rounded-2xl p-8 border border-white/10 flex flex-col gap-5 hover:border-primary/40 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-xl bg-primary/10 border border-primary/20 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all shadow-inner">
                        <span class="material-symbols-outlined text-3xl">shopping_cart_checkout</span>
                    </div>
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-primary px-2 py-0.5 rounded bg-primary/10 border border-primary/20">Fricção no Checkout</span>
                        <h3 class="text-xl font-bold text-white mt-3 group-hover:text-primary transition-colors">Queda de Conversão & Abandono</h3>
                    </div>
                    <p class="text-muted text-sm sm:text-base leading-relaxed">
                        Páginas com saltos de layout repentinos (CLS) e botões que travam durante o toque (INP) causam frustração instantânea. O cliente perde a confiança na segurança da loja ou formulário, gerando abandono massivo no carrinho.
                    </p>
                </div>
            </div>

            <!-- Calculadora Interativa de Vazamento de Investimento -->
            <div class="mt-14 glass-card rounded-3xl p-6 sm:p-10 border border-white/10 bg-black/40">
                <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 mb-8 pb-6 border-b border-white/10">
                    <div>
                        <span class="text-xs font-bold text-emerald-400 uppercase tracking-widest">Simulador Rápido de Impacto</span>
                        <h3 class="text-2xl font-black text-white mt-1">Quanto sua empresa pode estar perdendo em tráfego?</h3>
                        <p class="text-muted text-sm mt-1">Arraste para estimar a perda mensal provocada por lentidão acima de 3.5 segundos.</p>
                    </div>
                    <div class="text-right">
                        <span class="text-xs text-muted block">Estimativa de vazamento mensal:</span>
                        <span id="calc-leak-display" class="text-3xl sm:text-4xl font-black text-red-500">R$ 2.650 / mês</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-center">
                    <div>
                        <div class="flex justify-between text-sm font-bold mb-2">
                            <span class="text-slate-300">Seu investimento mensal em Tráfego Pago:</span>
                            <span id="calc-adspend-display" class="text-emerald-400 font-mono">R$ 5.000 / mês</span>
                        </div>
                        <input type="range" id="calc-adspend-range" min="1000" max="50000" step="1000" value="5000"
                               
                               class="w-full h-2 bg-white/10 rounded-lg appearance-none cursor-pointer accent-red-600 focus:outline-none">
                        <div class="flex justify-between text-[11px] text-muted mt-2">
                            <span>R$ 1.000</span>
                            <span>R$ 25.000</span>
                            <span>R$ 50.000+</span>
                        </div>
                    </div>

                    <div class="bg-black/60 rounded-2xl p-5 border border-white/10 text-xs text-slate-300 space-y-2">
                        <p class="flex items-center justify-between">
                            <span>Visitantes perdidos antes de renderizar:</span>
                            <strong id="calc-visitors-leak" class="text-red-400 font-mono text-sm">~1.250 cliques perdidos</strong>
                        </p>
                        <p class="flex items-center justify-between">
                            <span>Potencial de economia anual recuperada:</span>
                            <strong id="calc-annual-leak" class="text-emerald-400 font-mono text-sm">R$ 31.800 / ano</strong>
                        </p>
                        <p class="text-[11px] text-muted pt-1 border-t border-white/5">
                            *Baseado em benchmarks de mercado do Google/SOASTA: latência média de 4s em 3G/4G com taxa de abandono de até 53%.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 3: O QUE ESTÁ INCLUÍDO (ESCOPO)      -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Nosso Escopo Técnico
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Intervenção técnica profunda, <span class="text-primary">segura e definitiva</span>
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Não instalamos plugins genéricos que mascaram números. Realizamos refatoração precisa em 4 pilares fundamentais de engenharia web.
                </p>
            </div>

            <!-- Grid de 4 Pilares -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                
                <!-- Pilar 1 -->
                <div class="glass-card rounded-3xl p-8 sm:p-10 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-6 relative group overflow-hidden">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">speed</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-emerald-400">Pilar 01</span>
                        <h3 class="text-2xl font-black text-white mt-1">Core Web Vitals sob Controle</h3>
                    </div>
                    <ul class="space-y-3.5 text-sm sm:text-base text-muted">
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-emerald-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">LCP (Largest Contentful Paint):</strong> Identificação e pré-carregamento imediato do maior elemento visual com <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">fetchpriority="high"</code> e compressão extrema.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-emerald-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">INP (Interaction to Next Paint):</strong> Decomposição de tarefas longas da thread principal (<em class="text-slate-300">Long Tasks</em>) para que botões e menus reajam em menos de 50ms ao clique.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-emerald-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">CLS (Cumulative Layout Shift):</strong> Reserva explícita de dimensões para imagens, banners e anúncios dinâmicos, erradicando saltos visuais na tela.</span>
                        </li>
                    </ul>
                </div>

                <!-- Pilar 2 -->
                <div class="glass-card rounded-3xl p-8 sm:p-10 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-6 relative group overflow-hidden">
                    <div class="w-16 h-16 rounded-2xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">image</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-primary">Pilar 02</span>
                        <h3 class="text-2xl font-black text-white mt-1">Otimização Avançada de Assets</h3>
                    </div>
                    <ul class="space-y-3.5 text-sm sm:text-base text-muted">
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-primary text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Formatos Modernos (WebP / AVIF):</strong> Conversão automatizada com redução de até 80% do peso dos arquivos mantendo fidelidade visual perfeita.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-primary text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Fontes Críticas & Subsetting:</strong> Pré-carregamento com <code class="text-xs bg-white/10 px-1.5 py-0.5 rounded text-white">font-display: swap</code>, eliminando o flash de texto invisível (FOIT).</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-primary text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Limpeza de CSS e JS Órfãos:</strong> Eliminação de bibliotecas não utilizadas (<em class="text-slate-300">Tree-shaking</em>) e inlining inteligente do CSS crítico da primeira dobra.</span>
                        </li>
                    </ul>
                </div>

                <!-- Pilar 3 -->
                <div class="glass-card rounded-3xl p-8 sm:p-10 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-6 relative group overflow-hidden">
                    <div class="w-16 h-16 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex items-center justify-center text-amber-400 group-hover:bg-amber-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">hub</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-amber-400">Pilar 03</span>
                        <h3 class="text-2xl font-black text-white mt-1">Gestão de Scripts de Terceiros</h3>
                    </div>
                    <ul class="space-y-3.5 text-sm sm:text-base text-muted">
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-amber-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Rastreamento Desacoplado:</strong> Google Tag Manager, Meta Pixel, TikTok e Pinterest configurados para carregar sem travar a renderização inicial.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-amber-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Controle de Ferramentas de Analytics:</strong> Heatmaps (Clarity, Hotjar) e CRMs (RD Station, HubSpot) postergados cirurgicamente até a primeira interação do usuário.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-amber-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Zero Perda de Dados:</strong> Todos os eventos de conversão, disparos de compra e leads continuam sendo computados com integridade.</span>
                        </li>
                    </ul>
                </div>

                <!-- Pilar 4 -->
                <div class="glass-card rounded-3xl p-8 sm:p-10 border border-white/10 hover:border-emerald-500/40 transition-all flex flex-col gap-6 relative group overflow-hidden">
                    <div class="w-16 h-16 rounded-2xl bg-cyan-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400 group-hover:bg-cyan-500 group-hover:text-black transition-all">
                        <span class="material-symbols-outlined text-3xl">cloud_sync</span>
                    </div>
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-cyan-400">Pilar 04</span>
                        <h3 class="text-2xl font-black text-white mt-1">TTFB & Cache de Borda (CDN)</h3>
                    </div>
                    <ul class="space-y-3.5 text-sm sm:text-base text-muted">
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-cyan-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Compressão Moderna Brotli & Gzip:</strong> Tráfego de rede compactado no nível mais eficiente suportado pelos navegadores atuais.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-cyan-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Edge Caching Estratégico:</strong> Entrega estática ultra-veloz a partir de nós de CDN próximos ao visitante (ex: Cloudflare Edge).</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-cyan-400 text-lg flex-shrink-0 mt-0.5">check_circle</span>
                            <span><strong class="text-white">Tempo de Resposta do Servidor:</strong> Redução drástica de TTFB (&lt; 200ms) eliminando queries redundantes e ajustando PHP / MySQL.</span>
                        </li>
                    </ul>
                </div>

            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 4: O MEDO DO CLIENTE ELIMINADO       -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="max-w-4xl mx-auto text-center mb-16">
                <span class="text-emerald-400 font-bold tracking-[0.2em] text-xs uppercase">Blindagem & Segurança</span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black text-white mt-3">
                    Por que não fazemos "gambiarras" que <span class="text-red-500">quebram o seu site</span>
                </h2>
                <div class="h-1.5 w-24 bg-red-600 rounded-full mx-auto mt-4"></div>
                <p class="text-muted text-lg mt-4 max-w-2xl mx-auto">
                    Muitos profissionais apenas ativam opções agressivas de plugins automáticos que desconfiguram o layout ou impedem o disparo de conversões do Meta Ads. Nossa abordagem é de engenharia, com 4 garantias sólidas:
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- Garantia 1 -->
                <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col items-center text-center group hover:border-emerald-500/40 transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
                        <span class="material-symbols-outlined text-3xl">brush</span>
                    </div>
                    <h3 class="text-lg font-bold text-white mb-2">Design 100% Intacto</h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Nenhum banner, botão ou elemento da sua identidade visual é desativado ou sacrificado para forçar nota artificial.
                    </p>
                </div>

                <!-- Garantia 2 -->
                <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col items-center text-center group hover:border-emerald-500/40 transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
                        <span class="material-symbols-outlined text-3xl">shield_locked</span>
                    </div>
                    <h3 class="text-lg font-bold text-white mb-2">Rastreamento Blindado</h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Suas campanhas de marketing continuam medindo conversões e compras com precisão milimétrica no GTM e pixels.
                    </p>
                </div>

                <!-- Garantia 3 -->
                <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col items-center text-center group hover:border-emerald-500/40 transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
                        <span class="material-symbols-outlined text-3xl">developer_mode_tv</span>
                    </div>
                    <h3 class="text-lg font-bold text-white mb-2">Ambiente Seguro (Staging)</h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Todas as melhorias são validadas em ambiente espelho antes de subirem para a produção. Zero tempo de inatividade.
                    </p>
                </div>

                <!-- Garantia 4 -->
                <div class="glass-card rounded-2xl p-6 border border-white/10 flex flex-col items-center text-center group hover:border-emerald-500/40 transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mb-4 group-hover:scale-110 transition-transform">
                        <span class="material-symbols-outlined text-3xl">fact_check</span>
                    </div>
                    <h3 class="text-lg font-bold text-white mb-2">Relatório Auditável</h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Você recebe o laudo oficial comparando métricas do Google antes e depois da entrega, com transparência total.
                    </p>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 5: COMO FUNCIONA O PROCESSO (4 ETAPAS)-->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Metodologia Ágil
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    De ponta a ponta em <span class="text-primary">4 etapas objetivas</span>
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Fluxo claro, sem burocracia e com validação contínua para você saber exatamente o que está acontecendo no seu site.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 relative">
                
                <!-- Etapa 1 -->
                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between relative group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">01</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">troubleshoot</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Auditoria & Diagnóstico</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Mapeamento completo do Waterfall de rede, tamanho de DOM, consumo de memória da thread principal e gargalos de LCP/INP/CLS.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        Prazo estimado: Dia 1
                    </div>
                </div>

                <!-- Etapa 2 -->
                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between relative group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">02</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">assignment</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Plano de Intervenção</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Definição das metas técnicas e plano de ação estruturado, garantindo alinhamento de expectativas antes de mexer em qualquer linha de código.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        Prazo estimado: Dia 2
                    </div>
                </div>

                <!-- Etapa 3 -->
                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between relative group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-primary font-mono">03</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-xl">terminal</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Execução & Otimização</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Aplicação das melhorias no ambiente espelho: compressão de assets, governança de tags, inlining de CSS crítico e regras de cache na borda.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-slate-400">
                        Prazo estimado: Dias 3 a 5
                    </div>
                </div>

                <!-- Etapa 4 -->
                <div class="glass-card rounded-2xl p-7 border border-white/10 flex flex-col justify-between relative group hover:border-primary/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-3xl font-black text-emerald-400 font-mono">04</span>
                            <span class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-black transition-all">
                                <span class="material-symbols-outlined text-xl">verified_user</span>
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white mb-2">Validação & Entrega</h3>
                        <p class="text-muted text-sm leading-relaxed">
                            Subida segura para produção, revalidação nos servidores do Google e entrega do laudo auditável com as métricas aprovadas.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-white/5 text-[11px] font-mono text-emerald-400">
                        Aprovação nos Core Web Vitals
                    </div>
                </div>

            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 6: PERGUNTAS FREQUENTES (FAQ)        -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="flex flex-col gap-4 mb-16 max-w-3xl">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Tire Suas Dúvidas
                </span>
                <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight tracking-tight">
                    Perguntas Frequentes
                </h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
                <p class="text-muted text-lg mt-4 leading-relaxed">
                    Respostas transparentes tanto para diretores de negócios quanto para lideranças técnicas.
                </p>
            </div>

            <div class="space-y-4 max-w-4xl">
                
                <!-- FAQ 1 -->
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer" open>
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Quanto tempo leva para otimizar um site?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Normalmente entre <strong class="text-white">3 a 7 dias úteis</strong>, a depender do porte do projeto e da plataforma utilizada. Todo o trabalho inicial é feito em ambiente de testes seguro para garantir que a sua operação e suas vendas continuem rodando normalmente sem nenhuma interrupção.
                    </div>
                </details>

                <!-- FAQ 2 -->
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Quais plataformas e linguagens vocês atendem?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Atendemos <strong class="text-white">WordPress, WooCommerce</strong>, plataformas headless, landing pages estáticas e dinâmicas (HTML5/Tailwind/React/Vue), Shopify, Laravel e aplicações customizadas em PHP ou Node.js.
                    </div>
                </details>

                <!-- FAQ 3 -->
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>A pontuação pode cair depois de algum tempo?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        A base técnica, compressão e infraestrutura entregues são permanentes. O que pode impactar a pontuação futura é a inclusão de novos plugins muito pesados ou o upload de imagens sem tratamento adequado pela equipe do cliente. Por isso, entregamos um guia de boas práticas para a sua equipe e disponibilizamos opção de suporte contínuo para monitoramento.
                    </div>
                </details>

                <!-- FAQ 4 -->
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Vocês garantem nota 100 no PageSpeed?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Nosso compromisso é com a <strong class="text-white">velocidade real e o retorno financeiro</strong>: nota verde 90+ em Mobile e aprovação rigorosa nos três Core Web Vitals (LCP, INP e CLS). Não fazemos "truques de vaidade" para forçar nota 100 que quebram funcionalidades ou desativam ferramentas essenciais para o seu faturamento.
                    </div>
                </details>

                <!-- FAQ 5 -->
                <details class="glass-card rounded-2xl border border-white/10 p-6 group transition-all duration-300 [&_summary::-webkit-details-marker]:hidden cursor-pointer">
                    <summary class="flex items-center justify-between font-bold text-lg sm:text-xl text-white group-hover:text-primary transition-colors list-none">
                        <span>Meu tráfego pago ou pixels de conversão serão afetados?</span>
                        <span class="material-symbols-outlined text-primary transition-transform duration-300 group-open:rotate-180">expand_more</span>
                    </summary>
                    <div class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/5">
                        Não. Pelo contrário: com o carregamento otimizado, os disparos passam a ser mais confiáveis, já que muito menos usuários fecham a página antes do pixel ser acionado. Todos os eventos do Google Tag Manager, Meta Pixel, TikTok e Google Analytics permanecem ativos e intactos.
                    </div>
                </details>

            </div>
        </section>

        <!-- ========================================== -->
        <!-- SEÇÃO 7: CHAMADA FINAL (RODAPÉ DE CONVERSÃO)-->
        <!-- ========================================== -->
        <section id="diagnostico" class="py-20 lg:py-28 border-t border-white/10">
            <div class="glass-card rounded-[3rem] p-8 sm:p-14 lg:p-16 border border-white/15 bg-gradient-to-br from-neutral-950 via-[#111111] to-black shadow-2xl relative overflow-hidden">
                
                <!-- Efeito Glow -->
                <div class="absolute -top-32 -left-32 w-80 h-80 bg-red-600/15 rounded-full blur-[100px] pointer-events-none"></div>
                <div class="absolute -bottom-32 -right-32 w-80 h-80 bg-emerald-500/15 rounded-full blur-[100px] pointer-events-none"></div>

                <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                    
                    <!-- Coluna Texto -->
                    <div class="lg:col-span-6 flex flex-col gap-6">
                        <span class="text-emerald-400 font-bold uppercase tracking-widest text-xs inline-flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            Diagnóstico Preliminar Sem Custo
                        </span>
                        
                        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black leading-tight text-white">
                            Descubra agora quanto o seu site está perdendo em <span class="text-primary">velocidade e conversão</span>.
                        </h2>
                        
                        <p class="text-muted text-base sm:text-lg leading-relaxed">
                            Envie a URL do seu site. Nossa equipe de engenharia fará um raio-x dos principais gargalos de carregamento e retornará com um diagnóstico objetivo do que pode ser acelerado.
                        </p>

                        <div class="space-y-3 pt-2">
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Auditoria técnica preliminar do Google PageSpeed & CrUX</span>
                            </div>
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Identificação do maior elemento lento (LCP) e bloqueios de thread</span>
                            </div>
                            <div class="flex items-center gap-3 text-sm text-slate-300">
                                <span class="material-symbols-outlined text-emerald-400 text-lg">check_circle</span>
                                <span>Retorno objetivo direto em seu e-mail ou WhatsApp</span>
                            </div>
                        </div>
                    </div>

                    <!-- Coluna Formulário -->
                    <div class="lg:col-span-6">
                        <div data-contact-wrap class="bg-black/60 rounded-3xl p-6 sm:p-10 border border-white/10 backdrop-blur-xl shadow-xl">
                            <div class="hidden" aria-hidden="true">
                                <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                            </div>
                            <form data-contact-form data-servico="Otimização Core Web Vitals" data-form-load-time="<?= time() ?>" method="POST" action="/api/leads/contact" toolname="request_cwv_speed_audit" tooldescription="Solicitar análise de velocidade e otimização de Core Web Vitals para um site." class="space-y-5">
                                <div class="js-contact-feedback si-form-feedback" role="status"></div>

                                <div>
                                    <label for="site_url" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        URL do Site <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">link</span>
                                        <input type="url" id="site_url" name="site_url" required toolparamdescription="URL completa (https://...) do site a ser analisado."
                                               placeholder="https://suaempresa.com.br"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="cwv-nome" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        Seu Nome Completo <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">person</span>
                                        <input type="text" id="cwv-nome" name="nome" required toolparamdescription="Nome completo da pessoa solicitante."
                                               placeholder="Ex: Carlos Silva"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="cwv-contato" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        WhatsApp ou E-mail Corporativo <span class="text-primary">*</span>
                                    </label>
                                    <div class="relative">
                                        <span class="material-symbols-outlined absolute left-4 top-3.5 text-muted text-lg pointer-events-none">contact_phone</span>
                                        <input type="text" id="cwv-contato" name="contato" required toolparamdescription="WhatsApp ou endereço de e-mail corporativo para envio da análise."
                                               placeholder="(11) 99999-9999 ou contato@suaempresa.com"
                                               class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 pl-11 text-white placeholder-muted/60 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-all">
                                    </div>
                                </div>

                                <div>
                                    <label for="cwv-objetivo" class="block text-xs font-bold uppercase tracking-wider text-slate-300 mb-2">
                                        Qual o principal desafio atual? <span class="text-muted text-[10px]">(Opcional)</span>
                                    </label>
                                    <select id="cwv-objetivo" name="objetivo" toolparamdescription="Principal objetivo ou gargalo de performance."
                                            class="w-full bg-[#161616] border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500 transition-all">
                                        <option value="Tráfego Pago / Ads perdendo cliques">Tráfego Pago / Anúncios perdendo cliques</option>
                                        <option value="Melhorar posições no SEO orgânico">Melhorar posições no SEO orgânico do Google</option>
                                        <option value="Acelerar checkout e aumentar conversão">Acelerar checkout e aumentar conversão de vendas</option>
                                        <option value="Auditoria geral de Core Web Vitals">Auditoria geral de Core Web Vitals e infraestrutura</option>
                                    </select>
                                </div>

                                <button type="submit"
                                        class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-4 rounded-xl text-base transition-all transform hover:scale-[1.02] shadow-xl shadow-red-600/30 flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined">rocket_launch</span>
                                    Solicitar Análise de Velocidade
                                </button>

                                <p class="text-[11px] text-muted text-center leading-normal">
                                    Seus dados são confidenciais e protegidos pela LGPD. Não enviamos spam.
                                </p>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </div>
</div>

<script src="<?= Security::e(ThemeManager::asset('js/tools-cwv.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/footer.php'; ?>