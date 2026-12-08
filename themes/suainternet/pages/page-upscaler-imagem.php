<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; script-src 'self' 'wasm-unsafe-eval' https://static.cloudflareinsights.com; connect-src 'self' blob: data: https://cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; worker-src 'self' blob:; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com; frame-ancestors 'self';");
}

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$upscalerPageUrl = $canonicalOrigin . '/upscaler-imagem/';
$upscalerSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebApplication',
            '@id' => $upscalerPageUrl . '#app',
            'name' => 'Upscaler de Imagens com IA 2x e 4x - SuaInternet.COM',
            'url' => $upscalerPageUrl,
            'applicationCategory' => 'MultimediaApplication',
            'operatingSystem' => 'All',
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BRL'],
            'description' => 'Amplie e restaure imagens em 2x ou 4x com IA (Real-ESRGAN) diretamente no navegador via WebGPU, sem enviar arquivos para servidores e com download em ZIP.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $upscalerPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ferramentas', 'item' => $canonicalOrigin . '/ferramentas/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Upscaler de Imagens IA', 'item' => $upscalerPageUrl],
            ],
        ],
        [
            '@type' => 'FAQPage',
            '@id' => $upscalerPageUrl . '#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'Minhas imagens são enviadas para algum servidor?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Não. Todo o processamento é executado localmente no seu dispositivo usando WebGPU ou WebAssembly (WASM). Nenhuma imagem sai da sua máquina.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Funciona com imagens PNG com fundo transparente?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Sim! Ao exportar para PNG ou WebP, o canal de transparência (Alpha) é preservado e ampliado proporcionalmente. No formato JPG, aplicamos fundo branco puro (#FFFFFF) automaticamente.'],
                ],
            ],
        ],
    ],
];
$upscalerJson = json_encode($upscalerSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($upscalerJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $upscalerJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>


<div class="relative min-h-screen overflow-hidden text-white">
    <!-- Ambient Background Gradients -->
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10 pointer-events-none"></div>
    <div class="absolute -top-32 -right-32 w-[500px] h-[500px] bg-primary/15 rounded-full blur-[140px] -z-10 pointer-events-none"></div>
    <div class="absolute top-1/3 -left-32 w-[400px] h-[400px] bg-emerald-500/10 rounded-full blur-[130px] -z-10 pointer-events-none"></div>
    <div class="absolute bottom-1/4 right-0 w-[450px] h-[450px] bg-primary/10 rounded-full blur-[150px] -z-10 pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-6 py-16 lg:py-24">

        <!-- ========================================== -->
        <!-- BLOCO 1: HERO & CORE UPSCALER UI           -->
        <!-- ========================================== -->
        <section class="text-center mb-24">
            <!-- Badge / Credencial -->
            <div class="inline-flex flex-wrap items-center justify-center gap-2.5 px-4 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-bold uppercase tracking-widest mb-6">
                <span class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                </span>
                <span>IA no Navegador • Zero Uploads • 100% Privado</span>
                <span id="upscaler-backend-badge" class="hidden"></span>
            </div>

            <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black leading-[1.1] tracking-tight mb-6">
                Upscaler de Imagens com IA <br class="hidden sm:inline">
                <span class="bg-gradient-to-r from-emerald-400 via-primary to-red-400 bg-clip-text text-transparent">Amplie em 2x ou 4x Sem Perder Qualidade</span>
            </h1>

            <p class="text-muted text-lg sm:text-xl leading-relaxed max-w-3xl mx-auto mb-12">
                Aumente a resolução de fotos, logotipos e ilustrações com inteligência artificial (<strong class="text-white font-semibold">Real-ESRGAN</strong>) diretamente no seu navegador. <strong class="text-emerald-400 font-semibold">Zero envios para servidor, sem filas e com privacidade total</strong>.
            </p>

            <!-- A INTERFACE PRINCIPAL DO UPSCALER -->
            <div class="glass-card rounded-[2.5rem] p-6 sm:p-10 border border-white/10 shadow-2xl relative overflow-hidden backdrop-blur-xl text-left">

                <!-- Alerta Dinâmico -->
                <div id="upscaler-alert-container" class="hidden mb-6 p-4 sm:p-5 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-200 transition-all duration-300">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-amber-400 text-2xl flex-shrink-0 mt-0.5">warning</span>
                            <div class="text-sm">
                                <p id="upscaler-alert-title" class="font-bold text-amber-300 mb-0.5">Aviso</p>
                                <p id="upscaler-alert-message" class="text-amber-200/90 leading-relaxed"></p>
                            </div>
                        </div>
                        <button type="button" id="upscaler-alert-close" class="text-amber-400/80 hover:text-amber-200 p-1 rounded-lg hover:bg-amber-500/10 transition-colors flex-shrink-0" aria-label="Fechar aviso">
                            <span class="material-symbols-outlined text-xl">close</span>
                        </button>
                    </div>
                </div>

                <!-- Área de Dropzone (Focável via Teclado e Acessível - a11y) -->
                <div id="upscaler-dropzone"
                     role="button"
                     tabindex="0"
                     aria-label="Área para envio de imagens. Pressione Enter ou Barra de Espaço para selecionar arquivos JPG, PNG, WebP ou AVIF, ou arraste e solte seus arquivos aqui."
                     class="border-2 border-dashed border-primary/40 hover:border-primary focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-[#111111] bg-surface/50 hover:bg-primary/5 rounded-3xl p-8 sm:p-14 text-center cursor-pointer transition-all duration-300 flex flex-col items-center justify-center group relative">

                    <input type="file" id="upscaler-file-input" multiple accept="image/jpeg,image/png,image/webp,image/avif" class="hidden">

                    <div class="w-20 h-20 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all duration-300 shadow-xl mb-5 group-hover:scale-110">
                        <span class="material-symbols-outlined text-4xl">auto_fix_high</span>
                    </div>

                    <h2 class="text-xl sm:text-2xl font-bold text-white mb-2">
                        Arraste suas imagens aqui ou <span class="text-primary underline decoration-primary/40 underline-offset-4 group-hover:decoration-primary">clique para selecionar</span>
                    </h2>

                    <p class="text-muted text-sm max-w-md">
                        Suporta múltiplos arquivos em lote (JPG, PNG, WebP e AVIF). A IA reconstrói detalhes e nitidez direto na GPU do seu dispositivo.
                    </p>

                    <div class="flex flex-wrap items-center justify-center gap-4 mt-6 text-xs text-slate-400">
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">lock</span>
                            100% Local
                        </span>
                        <span class="w-1 h-1 rounded-full bg-white/20"></span>
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">memory</span>
                            WebGPU / WASM
                        </span>
                        <span class="w-1 h-1 rounded-full bg-white/20"></span>
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">folder_zip</span>
                            Download em ZIP
                        </span>
                    </div>
                </div>

                <!-- SEÇÃO DE RESULTADOS & FILA DINÂMICA -->
                <div id="upscaler-results-section" class="hidden mt-8 pt-8 border-t border-white/10">
                    <!-- Barra de Sumário e Ações Globais -->
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface rounded-2xl p-5 border border-white/10 mb-6 shadow-lg">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-emerald-400 text-xl">insights</span>
                                <span id="stat-total-count" class="text-base font-bold text-white">0 imagens</span>
                            </div>
                            <p id="stat-total-info" class="text-sm font-semibold text-emerald-400">
                                Preparando fila...
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" id="btn-add-more"
                                    class="flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white transition-all border border-white/10">
                                <span class="material-symbols-outlined text-base">add</span>
                                <span>Adicionar Mais</span>
                            </button>

                            <button type="button" id="btn-clear-all"
                                    class="flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-red-500/20 text-slate-300 hover:text-red-400 transition-all border border-white/10">
                                <span class="material-symbols-outlined text-base">delete_sweep</span>
                                <span>Limpar Fila</span>
                            </button>

                            <button type="button" id="btn-download-all-zip" disabled
                                    class="flex items-center gap-2 px-6 py-2.5 rounded-xl text-xs sm:text-sm font-black bg-emerald-600 hover:bg-emerald-500 text-white transition-all transform opacity-50 cursor-not-allowed shadow-xl shadow-emerald-600/30">
                                <span class="material-symbols-outlined text-lg">folder_zip</span>
                                <span>Baixar Todas (.ZIP)</span>
                            </button>
                        </div>
                    </div>

                    <!-- Lista de Itens Processados -->
                    <div id="upscaler-items-list" class="flex flex-col gap-3" style="flex-direction: column-reverse;">
                    </div>
                </div>

                <!-- Painel de Controles Enxuto -->
                <div class="mt-8 pt-6 border-t border-white/10 space-y-5">

                    <!-- Controle 1: Fator de Ampliação + Modelo IA -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <!-- Escala -->
                        <div class="bg-black/40 rounded-2xl p-5 border border-white/5 flex flex-col justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-xl">zoom_out_map</span>
                                <span class="text-sm font-bold text-white">Fator de Ampliação:</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" data-scale="2" class="scale-select-btn px-4 py-2.5 rounded-xl text-xs font-black bg-primary text-white border border-primary transition-all flex items-center justify-center gap-1.5 shadow-lg">
                                    <span>2x</span>
                                    <span class="text-[10px] opacity-75">(Rápido)</span>
                                </button>
                                <button type="button" data-scale="4" class="scale-select-btn px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center gap-1.5">
                                    <span>4x</span>
                                    <span class="text-[9px] bg-black/30 px-1.5 py-0.5 rounded uppercase">Máximo</span>
                                </button>
                            </div>
                        </div>

                        <!-- Tipo de Imagem (Modelo IA) -->
                        <div class="bg-black/40 rounded-2xl p-5 border border-white/5 flex flex-col justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-xl">psychology</span>
                                <span class="text-sm font-bold text-white">Modelo de IA:</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" data-model="general" class="model-select-btn px-4 py-2.5 rounded-xl text-xs font-black bg-primary text-white border border-primary transition-all flex items-center justify-center gap-1.5 shadow-lg">
                                    <span>Foto Real</span>
                                    <span class="text-[9px] bg-black/30 px-1.5 py-0.5 rounded uppercase">Padrão</span>
                                </button>
                                <button type="button" data-model="anime" class="model-select-btn px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>Anime / Arte</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Controle 2: Formato de Saída -->
                    <div class="bg-black/40 rounded-2xl p-5 border border-white/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-xl">imagesmode</span>
                                <span class="text-sm font-bold text-white">Formato de Saída:</span>
                            </div>

                            <div class="grid grid-cols-3 sm:flex items-center gap-2">
                                <button type="button" data-format="png" class="format-select-btn px-4 py-2 rounded-xl text-xs font-black bg-primary text-white border border-primary transition-all flex items-center justify-center gap-1.5 shadow-lg">
                                    <span>PNG</span>
                                    <span class="text-[9px] bg-black/30 px-1.5 py-0.5 rounded uppercase">Lossless</span>
                                </button>
                                <button type="button" data-format="webp" class="format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>WebP</span>
                                </button>
                                <button type="button" data-format="jpeg" class="format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>JPG</span>
                                </button>
                            </div>
                        </div>
                        <p class="text-[11px] text-muted mt-3 leading-relaxed">
                            <strong class="text-slate-300">Processamento inteligente:</strong> Na primeira execução, o modelo compacto (~5 MB) é baixado e salvo no cache do seu navegador para uso instantâneo nas próximas imagens. Imagens grandes são fatiadas automaticamente para não travar a aba.
                        </p>
                    </div>

                </div>

            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 2: FEATURES / POR QUE USAR?          -->
        <!-- ========================================== -->
        <section class="mb-32">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    IA Client-Side de Alta Performance
                    <span class="w-8 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl font-black text-white mt-3 tracking-tight">
                    Por que ampliar imagens na <span class="text-primary italic">SuaInternet.COM</span>?
                </h2>
                <p class="text-muted text-base sm:text-lg mt-4">
                    Eliminamos filas de servidores, limites artificiais e riscos de privacidade. A rede neural roda diretamente na placa de vídeo do seu dispositivo via WebGPU.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">verified_user</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-emerald-400 transition-colors">
                        Privacidade Absoluta
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Suas fotos nunca saem do seu computador ou celular. Toda a inferência de IA acontece localmente no navegador via Web Worker.
                    </p>
                </div>

                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">auto_awesome</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-primary transition-colors">
                        Real-ESRGAN via WebGPU
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Em vez de apenas esticar pixels, a rede neural reconstrói texturas, remove ruído de compressão e define bordas com precisão.
                    </p>
                </div>

                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-blue-500/10 flex items-center justify-center text-blue-400 group-hover:bg-blue-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">compare</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-blue-400 transition-colors">
                        Comparador Antes & Depois
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Inspecione o ganho de nitidez pixel a pixel com nosso slider interativo antes de baixar o arquivo final em PNG, WebP ou JPG.
                    </p>
                </div>

                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-purple-500/10 flex items-center justify-center text-purple-400 group-hover:bg-purple-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">dynamic_feed</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-purple-400 transition-colors">
                        Lote Ilimitado + ZIP
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Sem travas de "1 imagem grátis". Envie várias imagens em sequência e baixe todas juntas em um único pacote .ZIP.
                    </p>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 3: COMO FUNCIONA (PASSO A PASSO)    -->
        <!-- ========================================== -->
        <section class="mb-32">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Simplicidade & Produtividade
                    <span class="w-8 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl font-black text-white mt-3 tracking-tight">
                    Como Funciona em <span class="text-primary italic">3 Passos Rápidos</span>
                </h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 relative">
                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">01</span>
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                            <span class="material-symbols-outlined text-2xl">tune</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Escolha Escala e Modelo</h3>
                    <p class="text-muted text-base leading-relaxed">
                        Defina a ampliação desejada (<strong>2x ou 4x</strong>), selecione entre <strong>Foto Real</strong> ou <strong>Anime / Arte</strong> e escolha o formato final.
                    </p>
                </div>

                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">02</span>
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                            <span class="material-symbols-outlined text-2xl">memory</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Processamento em Blocos</h3>
                    <p class="text-muted text-base leading-relaxed">
                        A imagem é fatiada em blocos inteligentes com sobreposição suave e processada em segundo plano sem travar seu navegador.
                    </p>
                </div>

                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">03</span>
                        <div class="w-12 h-12 rounded-xl bg-emerald-500/10 flex items-center justify-center text-emerald-400">
                            <span class="material-symbols-outlined text-2xl">download</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Compare e Baixe</h3>
                    <p class="text-muted text-base leading-relaxed">
                        Visualize o antes e depois no comparador interativo e faça o download individual ou em lote no formato <strong>.ZIP</strong>.
                    </p>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 4: SEO & CONTEÚDO EDUCACIONAL        -->
        <!-- ========================================== -->
        <section class="mb-32 space-y-12">

            <div class="text-left space-y-6">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Guia Técnico de Super-Resolução
                </span>

                <h2 class="text-3xl sm:text-4xl font-black text-white leading-tight">
                    Qual a diferença entre Upscale com IA (Real-ESRGAN) e redimensionamento tradicional?
                </h2>

                <p class="text-muted text-lg leading-relaxed">
                    Softwares tradicionais utilizam interpolação matemática simples (como Bilinear ou Bicúbica) que apenas duplicam e borram pixels vizinhos. Já modelos de <strong class="text-white">Super-Resolução por Redes Neurais</strong> analisam padrões de textura, bordas e iluminação para gerar novos detalhes nítidos em <strong class="text-emerald-400">2x ou 4x</strong> a resolução original.
                </p>

                <div class="overflow-x-auto rounded-2xl border border-white/10">
                    <table class="w-full text-left text-sm text-slate-300">
                        <thead class="bg-white/5 text-xs uppercase font-bold text-white tracking-wider border-b border-white/10">
                            <tr>
                                <th class="p-4 sm:p-5">Método</th>
                                <th class="p-4 sm:p-5">Nitidez de Bordas</th>
                                <th class="p-4 sm:p-5">Remoção de Ruído</th>
                                <th class="p-4 sm:p-5">Uso Recomendado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 font-mono text-xs">
                            <tr class="bg-emerald-500/5 hover:bg-emerald-500/10 font-bold">
                                <td class="p-4 sm:p-5 text-emerald-400 font-sans">IA Foto Real (Real-ESRGAN v3)</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Alta reconstrução</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sim (Remove artefatos JPG)</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Produtos, Retratos, Banners</td>
                            </tr>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="p-4 sm:p-5 font-bold text-purple-400 font-sans">IA Anime / Arte (AnimeVideo v3)</td>
                                <td class="p-4 sm:p-5 text-purple-400">Traços ultra-definidos</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sim (Preserva cores chapadas)</td>
                                <td class="p-4 sm:p-5 text-purple-300">Ilustrações, Logotipos, Vetores</td>
                            </tr>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="p-4 sm:p-5 font-bold text-white font-sans">Bicúbico Tradicional</td>
                                <td class="p-4 sm:p-5 text-amber-400">Borrado / Serrilhado</td>
                                <td class="p-4 sm:p-5 text-red-400">Não (Amplia o ruído)</td>
                                <td class="p-4 sm:p-5 text-slate-400">Apenas redução de tamanho</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- FAQ Acordeão -->
            <div class="space-y-4 pt-6">
                <h3 class="text-2xl font-black text-white mb-6">
                    Perguntas Frequentes sobre o Upscaler de Imagens
                </h3>

                <div class="space-y-3">
                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Minhas imagens são enviadas para algum servidor?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Não. Todo o processamento é executado localmente no seu dispositivo usando <strong>WebGPU</strong> ou <strong>WebAssembly (WASM)</strong>. Nenhuma imagem sai da sua máquina.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Por que a primeira imagem demora um pouco mais para iniciar?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Na primeira utilização, o navegador baixa os pesos da rede neural (~5 MB) e os armazena automaticamente no cache local. Nas próximas imagens ou visitas, o carregamento é imediato.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Funciona com imagens PNG com fundo transparente?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Sim! Ao exportar para <strong>PNG</strong> ou <strong>WebP</strong>, o canal de transparência (Alpha) é preservado e ampliado proporcionalmente. No formato <strong>JPG</strong>, aplicamos fundo branco puro (<code>#FFFFFF</code>) automaticamente.
                        </p>
                    </details>
                </div>
            </div>

        </section>

        <!-- ========================================== -->
        <!-- BLOCO 5: CTA DE CONVERSÃO PARA A AGÊNCIA   -->
        <!-- ========================================== -->
        <section>
            <div class="glass-card rounded-[2.5rem] p-8 sm:p-14 border border-primary/30 relative overflow-hidden text-center bg-gradient-to-b from-primary/10 via-surface to-background shadow-2xl">

                <div class="absolute -top-24 -left-24 w-60 h-60 bg-primary/20 rounded-full blur-[100px] pointer-events-none"></div>
                <div class="absolute -bottom-24 -right-24 w-60 h-60 bg-emerald-500/20 rounded-full blur-[100px] pointer-events-none"></div>

                <div class="relative z-10 max-w-3xl mx-auto space-y-6">
                    <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-primary/20 text-primary border border-primary/30 text-xs font-bold uppercase tracking-widest">
                        <span class="material-symbols-outlined text-base">rocket_launch</span>
                        Próximo Nível de Performance
                    </span>

                    <h2 class="text-3xl sm:text-5xl font-black text-white tracking-tight leading-tight">
                        Quer imagens nítidas e site ultra-rápido no Google?
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        Nossa equipe analisa seu WordPress e otimiza código, cache, imagens e Core Web Vitals para melhorar o posicionamento e a velocidade real do seu projeto.
                    </p>

                    <div class="pt-4 flex flex-col sm:flex-row items-center justify-center gap-4">
                        <a href="/otimizacao-core-web-vitals/"
                           class="flex items-center gap-2.5 bg-red-600 hover:bg-red-700 text-white px-8 py-4 rounded-xl text-base font-bold transition-all transform hover:scale-[1.05] shadow-xl shadow-red-600/30 w-full sm:w-auto justify-center">
                            <span>Descubra a Otimização Core Web Vitals</span>
                            <span class="material-symbols-outlined text-xl">arrow_forward</span>
                        </a>

                        <a href="/contato/"
                           class="flex items-center gap-2 border border-white/15 hover:border-white/30 hover:bg-white/5 text-slate-300 hover:text-white px-7 py-4 rounded-xl text-base font-semibold transition-all w-full sm:w-auto justify-center">
                            <span>Falar com um Especialista</span>
                        </a>
                    </div>
                </div>

            </div>
        </section>

    </div>
</div>

<!-- MODAL DE COMPARAÇÃO ANTES E DEPOIS -->
<div id="upscaler-compare-modal" class="hidden fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-4 sm:p-6">
    <div class="glass-card rounded-3xl border border-white/15 w-full max-w-4xl overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex items-center justify-between px-6 py-4 border-b border-white/10 bg-black/40">
            <div class="min-w-0">
                <h3 id="compare-modal-title" class="text-base font-bold text-white truncate">Comparação</h3>
                <p id="compare-modal-meta" class="text-xs text-emerald-400 font-mono"></p>
            </div>
            <div class="flex items-center gap-3">
                <a id="compare-download-btn" href="#" download="imagem-upscale.png"
                   class="flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-black bg-emerald-600 hover:bg-emerald-500 text-white transition-all">
                    <span class="material-symbols-outlined text-base">download</span>
                    <span>Baixar</span>
                </a>
                <button type="button" id="compare-modal-close" class="p-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white transition-colors" aria-label="Fechar comparação">
                    <span class="material-symbols-outlined text-xl">close</span>
                </button>
            </div>
        </div>

        <div class="relative flex-1 bg-[#0b0b0d] flex items-center justify-center overflow-hidden p-4 select-none">
            <div class="relative inline-block max-w-full max-h-[65vh] overflow-hidden rounded-xl border border-white/10">
                <img id="compare-before-img" src="" alt="Original" class="block max-w-full max-h-[65vh] object-contain">
                <div id="compare-after-overlay" class="absolute inset-0 overflow-hidden" style="clip-path: inset(0 50% 0 0);">
                    <img id="compare-after-img" src="" alt="Ampliada com IA" class="block w-full h-full object-contain">
                </div>
                <div id="compare-divider" class="absolute top-0 bottom-0 w-0.5 bg-white shadow-[0_0_10px_rgba(0,0,0,0.8)] pointer-events-none" style="left: 50%;">
                    <div class="absolute top-1/2 -translate-y-1/2 -translate-x-1/2 w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center shadow-lg border-2 border-white">
                        <span class="material-symbols-outlined text-sm">compare_arrows</span>
                    </div>
                </div>
                <span class="absolute top-3 left-3 px-2.5 py-1 rounded-lg bg-black/70 text-[11px] font-bold text-emerald-400 border border-emerald-500/30 pointer-events-none">Depois (IA)</span>
                <span class="absolute top-3 right-3 px-2.5 py-1 rounded-lg bg-black/70 text-[11px] font-bold text-slate-300 border border-white/15 pointer-events-none">Antes</span>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-white/10 bg-black/40 flex items-center gap-4">
            <span class="text-xs font-bold text-emerald-400">IA</span>
            <input type="range" id="compare-range-slider" min="0" max="100" value="50" class="w-full h-2 bg-white/10 rounded-lg appearance-none cursor-pointer accent-primary">
            <span class="text-xs font-bold text-slate-400">Original</span>
        </div>
    </div>
</div>

<div id="upscaler-config" class="hidden"
     data-assets-uri="<?= Security::e('/assets/themes/' . ThemeManager::getActiveTheme()) ?>"
     data-worker-url="<?= Security::e(ThemeManager::asset('js/upscaler-worker.js')) ?>"
     data-cache-bust="<?= (int)@filemtime(dirname(__DIR__) . '/assets/js/upscaler-worker.js') ?>"></div>

<script src="<?= Security::e(ThemeManager::asset('js/vendor/jszip.min.js')) ?>" defer></script>
<script src="<?= Security::e(ThemeManager::asset('js/tools-upscaler-init.js')) ?>" defer></script>
<script type="module" src="<?= Security::e(ThemeManager::asset('js/upscaler-main.js')) ?>"></script>

<?php require dirname(__DIR__) . '/footer.php'; ?>