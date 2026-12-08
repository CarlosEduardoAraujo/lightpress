<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; script-src 'self' 'wasm-unsafe-eval' https://static.cloudflareinsights.com; connect-src 'self' blob: data: https://cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; worker-src 'self' blob:; frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com; frame-ancestors 'self';");
}

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$convPageUrl = $canonicalOrigin . '/conversor-jpg-webp/';
$convSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebApplication',
            '@id' => $convPageUrl . '#app',
            'name' => 'Conversor de Imagens WebP, AVIF, JPG e PNG - SuaInternet.COM',
            'url' => $convPageUrl,
            'applicationCategory' => 'MultimediaApplication',
            'operatingSystem' => 'All',
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BRL'],
            'description' => 'Conversor e otimizador gratuito de imagens JPG, PNG, WebP e AVIF com processamento 100% local via navegador, redimensionamento em lote e download em ZIP.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $convPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ferramentas', 'item' => $canonicalOrigin . '/ferramentas/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Conversor JPG para WebP', 'item' => $convPageUrl],
            ],
        ],
        [
            '@type' => 'FAQPage',
            '@id' => $convPageUrl . '#faq',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'O que acontece se eu converter uma imagem com fundo transparente (PNG/WebP) para JPG?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Como o formato JPG não possui suporte técnico a canal de transparência (Alpha), nossa ferramenta aplica automaticamente um fundo branco puro (#FFFFFF) nas áreas transparentes antes de gerar o JPG, evitando que logotipos ou fotos de produtos fiquem com fundo preto.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Posso converter arquivos para formatos diferentes na mesma fila?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Sim! Cada imagem enviada respeita o formato de saída (WebP, AVIF, JPG ou PNG), o nível de compressão e o redimensionamento que estavam selecionados no momento do envio, permitindo baixar tudo junto em um único arquivo .ZIP.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'Qual a diferença entre converter para WebP e AVIF?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Ambos são formatos Next-Gen recomendados pelo Google. O WebP oferece excelente equilíbrio entre compressão e compatibilidade universal (97%+), enquanto o AVIF alcança taxas de compressão ainda maiores para máxima pontuação no Core Web Vitals.'],
                ],
            ],
        ],
    ],
];
$convJson = json_encode($convSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($convJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $convJson . "\n</script>";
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
        <!-- BLOCO 1: HERO & CORE CONVERSOR UI          -->
        <!-- ========================================== -->
        <section class="text-center mb-28 lg:mb-36">
            <div class="max-w-4xl mx-auto">
                <!-- Badge / Credencial -->
                <div class="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-bold uppercase tracking-widest mb-6">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                    </span>
                    Processamento Local • Zero Uploads • 100% Seguro
                </div>

                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black leading-[1.1] tracking-tight mb-6">
                    Conversor de Imagens <span class="text-white">WebP, AVIF, JPG e PNG</span> <br class="hidden sm:inline">
                    <span class="bg-gradient-to-r from-emerald-400 via-primary to-red-400 bg-clip-text text-transparent">Gratuito e Ultra-Rápido</span>
                </h1>

                <p class="text-muted text-lg sm:text-xl leading-relaxed max-w-3xl mx-auto mb-12">
                    Converta e otimize suas imagens entre <strong class="text-white font-semibold">WebP, AVIF, JPG e PNG</strong> mantendo excelente qualidade visual e melhore a pontuação do seu site no Google (<strong class="text-white font-semibold">Core Web Vitals</strong>). Tudo direto no seu navegador: <strong class="text-emerald-400 font-semibold">zero uploads, privacidade total</strong>.
                </p>
            </div>

            <!-- A INTERFACE PRINCIPAL DO CONVERSOR -->
            <div class="glass-card rounded-[2.5rem] p-6 sm:p-10 border border-white/10 shadow-2xl relative overflow-hidden backdrop-blur-xl text-left">
                
                <!-- Alerta de Formato Incompatível (Toast Dinâmico) -->
                <div id="conversor-alert-container" class="hidden mb-6 p-4 sm:p-5 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-200 transition-all duration-300">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-amber-400 text-2xl flex-shrink-0 mt-0.5">warning</span>
                            <div class="text-sm">
                                <p class="font-bold text-amber-300 mb-0.5">Formato não suportado</p>
                                <p id="conversor-alert-message" class="text-amber-200/90 leading-relaxed"></p>
                            </div>
                        </div>
                        <button type="button" id="conversor-alert-close" class="text-amber-400/80 hover:text-amber-200 p-1 rounded-lg hover:bg-amber-500/10 transition-colors flex-shrink-0" aria-label="Fechar aviso">
                            <span class="material-symbols-outlined text-xl">close</span>
                        </button>
                    </div>
                </div>

                <!-- Área de Dropzone (Focável via Teclado e Acessível - a11y) -->
                <div id="conversor-dropzone" 
                     role="button"
                     tabindex="0"
                     aria-label="Área para envio de imagens. Pressione Enter ou Barra de Espaço para selecionar arquivos JPG, PNG, WebP ou AVIF, ou arraste e solte seus arquivos aqui."
                     class="border-2 border-dashed border-primary/40 hover:border-primary focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-[#111111] bg-surface/50 hover:bg-primary/5 rounded-3xl p-8 sm:p-14 text-center cursor-pointer transition-all duration-300 flex flex-col items-center justify-center group relative">
                    
                    <input type="file" id="conversor-file-input" multiple accept="image/jpeg,image/png,image/webp,image/avif" class="hidden">
                    
                    <div class="w-20 h-20 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all duration-300 shadow-xl mb-5 group-hover:scale-110">
                        <span class="material-symbols-outlined text-4xl">cloud_upload</span>
                    </div>

                    <h2 class="text-xl sm:text-2xl font-bold text-white mb-2">
                        Arraste suas imagens JPG, PNG, WebP ou AVIF aqui ou <span class="text-primary underline decoration-primary/40 underline-offset-4 group-hover:decoration-primary">clique para selecionar</span>
                    </h2>
                    
                    <p class="text-muted text-sm max-w-md">
                        Suporta múltiplos arquivos em lote (JPG, JPEG, PNG, WebP e AVIF). Exporte para o formato que desejar instantaneamente e sem limite de fotos.
                    </p>

                    <div class="flex items-center gap-4 mt-6 text-xs text-slate-400">
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">lock</span>
                            100% Privado
                        </span>
                        <span class="w-1 h-1 rounded-full bg-white/20"></span>
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">offline_bolt</span>
                            Off-Main-Thread
                        </span>
                        <span class="w-1 h-1 rounded-full bg-white/20"></span>
                        <span class="flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-emerald-400">folder_zip</span>
                            Download em ZIP
                        </span>
                    </div>
                </div>

                <!-- SEÇÃO DE RESULTADOS & FILA DINÂMICA (Acima do Painel de Controles) -->
                <div id="conversion-results-section" class="hidden mt-8 pt-8 border-t border-white/10">
                    <!-- Barra de Sumário e Ações Globais -->
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-surface rounded-2xl p-5 border border-white/10 mb-6 shadow-lg">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-emerald-400 text-xl">insights</span>
                                <span id="stat-total-count" class="text-base font-bold text-white">0 imagens</span>
                            </div>
                            <p id="stat-total-savings" class="text-sm font-semibold text-emerald-400">
                                Calculando economia de tamanho...
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <!-- Adicionar mais imagens -->
                            <button type="button" id="btn-add-more" 
                                    class="flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white transition-all border border-white/10">
                                <span class="material-symbols-outlined text-base">add</span>
                                <span>Adicionar Mais</span>
                            </button>

                            <!-- Limpar Tudo -->
                            <button type="button" id="btn-clear-all" 
                                    class="flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-red-500/20 text-slate-300 hover:text-red-400 transition-all border border-white/10">
                                <span class="material-symbols-outlined text-base">delete_sweep</span>
                                <span>Limpar Fila</span>
                            </button>

                            <!-- Baixar Todas as Imagens (.zip) -->
                            <button type="button" id="btn-download-all-zip" disabled
                                    class="flex items-center gap-2 px-6 py-2.5 rounded-xl text-xs sm:text-sm font-black bg-emerald-600 hover:bg-emerald-500 text-white transition-all transform opacity-50 cursor-not-allowed shadow-xl shadow-emerald-600/30">
                                <span class="material-symbols-outlined text-lg">folder_zip</span>
                                <span>Baixar Todas (.ZIP)</span>
                            </button>
                        </div>
                    </div>

                    <!-- Lista de Itens Convertidos (flex-col mantido + column-reverse via style inline) -->
                    <div id="conversion-items-list" class="flex flex-col gap-3" style="flex-direction: column-reverse;">
                        <!-- Cards injetados dinamicamente pelo conversor-main.js -->
                    </div>
                </div>

                <!-- Painel de Controles Avançados -->
                <div class="mt-8 pt-6 border-t border-white/10 space-y-6">
                    
                    <!-- Controle 0: Seletor de Formato de Saída -->
                    <div class="bg-black/40 rounded-2xl p-5 border border-white/5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-xl">imagesmode</span>
                                <span class="text-sm font-bold text-white">Formato de Saída (Converter para):</span>
                            </div>

                            <div class="grid grid-cols-2 sm:flex items-center gap-2" id="conversor-format-selector">
                                <button type="button" data-format="webp" class="format-select-btn px-4 py-2 rounded-xl text-xs font-black bg-primary text-white border border-primary transition-all flex items-center justify-center gap-1.5 shadow-lg">
                                    <span>WebP</span>
                                    <span class="text-[9px] bg-black/30 px-1.5 py-0.5 rounded uppercase">Padrão</span>
                                </button>
                                <button type="button" data-format="avif" class="format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>AVIF</span>
                                </button>
                                <button type="button" data-format="jpeg" class="format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>JPG</span>
                                </button>
                                <button type="button" data-format="png" class="format-select-btn px-4 py-2 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition-all flex items-center justify-center">
                                    <span>PNG</span>
                                </button>
                            </div>
                        </div>
                        <p class="text-[11px] text-muted mt-3 leading-relaxed">
                            <strong class="text-slate-300">Dica inteligente:</strong> Você pode alternar o formato e a compressão a qualquer momento para converter novos arquivos na mesma fila sem alterar as imagens já processadas. Ao exportar para <strong class="text-white">JPG</strong>, áreas transparentes recebem fundo branco (<code class="text-emerald-400">#FFFFFF</code>) automaticamente.
                        </p>
                    </div>

                    <!-- Controle 1: Slider de Qualidade -->
                    <div id="conversor-quality-box" class="bg-black/40 rounded-2xl p-5 border border-white/5 transition-opacity duration-300">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-3">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-xl">tune</span>
                                <label for="conversor-quality-slider" id="conversor-quality-label" class="text-sm font-bold text-white">Qualidade da Compressão WebP:</label>
                            </div>
                            <div class="flex items-center gap-2">
                                <span id="conversor-quality-val" class="text-lg font-black text-primary bg-primary/10 px-3 py-1 rounded-lg border border-primary/20">80%</span>
                                <span id="conversor-quality-hint" class="text-xs text-muted font-medium">(Padrão recomendado)</span>
                            </div>
                        </div>

                        <input type="range" id="conversor-quality-slider" min="10" max="100" value="80" step="5"
                               class="w-full h-2 bg-white/10 rounded-lg appearance-none cursor-pointer accent-primary focus:outline-none">

                        <div class="flex justify-between items-center text-[11px] text-muted mt-2 font-mono">
                            <span>10% (Máxima Redução)</span>
                            <span class="hidden sm:inline">80% (Equilíbrio Otimizado Core Web Vitals)</span>
                            <span>100% (Sem perdas perceptíveis)</span>
                        </div>
                    </div>

                    <!-- Grid de Recursos Pro: Resize + Metadados EXIF -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        
                        <!-- Controle 2: Redimensionamento Automático -->
                        <div class="bg-black/40 rounded-2xl p-5 border border-white/5 flex flex-col justify-between gap-4">
                            <div>
                                <label class="flex items-start gap-3 cursor-pointer group/resize">
                                    <input type="checkbox" id="conversor-resize-enable"
                                           class="mt-1 w-4 h-4 rounded border-white/20 bg-black/60 text-primary focus:ring-primary focus:ring-offset-0 transition cursor-pointer">
                                    <div class="flex flex-col">
                                        <span class="text-sm font-bold text-white group-hover/resize:text-primary transition-colors flex items-center gap-1.5">
                                            <span class="material-symbols-outlined text-base text-primary">aspect_ratio</span>
                                            Redimensionar se a largura for maior que:
                                        </span>
                                        <span class="text-xs text-muted mt-0.5">Mantém a proporção original automaticamente sem distorção.</span>
                                    </div>
                                </label>

                                <div class="mt-4 flex items-center gap-3">
                                    <div class="relative flex-1">
                                        <input type="number" id="conversor-resize-width" value="1920" min="320" max="7680" step="10"
                                               class="w-full bg-surface border border-white/10 rounded-xl px-4 py-2 text-white font-mono text-sm focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition">
                                        <span class="absolute right-3 top-2.5 text-xs text-muted font-bold font-mono">px</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="preset-resize-btn px-2.5 py-1.5 rounded-lg text-xs font-mono bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition" data-width="1280">1280</button>
                                        <button type="button" class="preset-resize-btn px-2.5 py-1.5 rounded-lg text-xs font-mono bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition" data-width="1920">1920</button>
                                        <button type="button" class="preset-resize-btn px-2.5 py-1.5 rounded-lg text-xs font-mono bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 transition" data-width="2560">2560</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Controle 3: Metadados EXIF -->
                        <div class="bg-black/40 rounded-2xl p-5 border border-white/5 flex flex-col justify-between gap-3">
                            <div class="flex items-center gap-1.5 text-sm font-bold text-white mb-1">
                                <span class="material-symbols-outlined text-base text-primary">shield</span>
                                Metadados (Dados EXIF):
                            </div>

                            <div class="space-y-2.5">
                                <label class="flex items-center gap-3 cursor-pointer group/exif">
                                    <input type="radio" name="conversor-exif-mode" value="strip" checked
                                           class="w-4 h-4 border-white/20 bg-black/60 text-primary focus:ring-primary focus:ring-offset-0 cursor-pointer">
                                    <span class="text-xs text-slate-300 group-hover/exif:text-white transition-colors">
                                        <strong>Remover metadados</strong> <span class="text-emerald-400 font-semibold">(Máxima privacidade e menor tamanho)</span>
                                    </span>
                                </label>

                                <label class="flex items-center gap-3 cursor-pointer group/exif">
                                    <input type="radio" name="conversor-exif-mode" value="keep"
                                           class="w-4 h-4 border-white/20 bg-black/60 text-primary focus:ring-primary focus:ring-offset-0 cursor-pointer">
                                    <span class="text-xs text-slate-300 group-hover/exif:text-white transition-colors">
                                        <strong>Manter dados EXIF</strong> <span class="text-muted">(Preserva dados da câmera em WebP e JPG)</span>
                                    </span>
                                </label>
                            </div>

                            <p class="text-[11px] text-muted leading-tight mt-1">
                                Remover metadados apaga informações de GPS, modelo da câmera e data, reduzindo bytes na página.
                            </p>
                        </div>

                    </div>

                </div>

            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 2: FEATURES / POR QUE USAR?          -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                    <span class="w-8 h-px bg-primary"></span>
                    Engenharia de Alta Performance
                    <span class="w-8 h-px bg-primary"></span>
                </span>
                <h2 class="text-3xl sm:text-5xl font-black text-white mt-3 tracking-tight">
                    Por que converter com a <span class="text-primary italic">SuaInternet.COM</span>?
                </h2>
                <p class="text-muted text-base sm:text-lg mt-4">
                    Eliminamos servidores lentos, filas de espera e riscos de privacidade. Criamos um hub multi-formato de compressão e conversão de imagens direto no navegador.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- Feature 1 -->
                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 flex items-center justify-center text-emerald-400 group-hover:bg-emerald-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">verified_user</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-emerald-400 transition-colors">
                        Privacidade Absoluta
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Suas imagens nunca saem do seu computador ou celular. Todo o processamento acontece localmente no seu navegador via Web Worker isolado.
                    </p>
                </div>

                <!-- Feature 2 -->
                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">bolt</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-primary transition-colors">
                        Multi-Formato Flexível
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Exporte para WebP, AVIF, JPG ou PNG. Você pode configurar formatos, redimensionamento e níveis de compressão diferentes para cada lote enviado.
                    </p>
                </div>

                <!-- Feature 3 -->
                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-blue-500/10 flex items-center justify-center text-blue-400 group-hover:bg-blue-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">dynamic_feed</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-blue-400 transition-colors">
                        Processamento em Lote
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Converta dezenas de imagens simultaneamente com pool de threads paralelas e baixe tudo com um clique empacotado em um único arquivo .ZIP.
                    </p>
                </div>

                <!-- Feature 4 -->
                <div class="glass-card flex flex-col gap-4 rounded-3xl p-8 border border-white/5 hover:border-primary/30 transition-all duration-300 group">
                    <div class="w-14 h-14 rounded-2xl bg-purple-500/10 flex items-center justify-center text-purple-400 group-hover:bg-purple-500 group-hover:text-white transition-all shadow-lg">
                        <span class="material-symbols-outlined text-3xl">speed</span>
                    </div>
                    <h3 class="text-xl font-bold text-white group-hover:text-purple-400 transition-colors">
                        Foco em Core Web Vitals
                    </h3>
                    <p class="text-muted text-sm leading-relaxed">
                        Formatos Next-Gen como WebP e AVIF reduzem drasticamente o peso das imagens, melhorando o tempo de carregamento (LCP) e a nota no Google PageSpeed.
                    </p>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 3: COMO FUNCIONA (PASSO A PASSO)    -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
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
                <!-- Step 1 -->
                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">01</span>
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                            <span class="material-symbols-outlined text-2xl">tune</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Escolha o Formato e Ajustes</h3>
                    <p class="text-muted text-base leading-relaxed">
                        Defina o formato de saída desejado (<strong>WebP, AVIF, JPG ou PNG</strong>), ajuste a taxa de compressão e, se desejar, ative o redimensionamento automático.
                    </p>
                </div>

                <!-- Step 2 -->
                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">02</span>
                        <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary">
                            <span class="material-symbols-outlined text-2xl">memory</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Envie e Converta na Hora</h3>
                    <p class="text-muted text-base leading-relaxed">
                        Arraste seus arquivos JPG, PNG, WebP ou AVIF. Nossos Web Workers convertem cada imagem em segundo plano mantendo 60 FPS sem travar a tela.
                    </p>
                </div>

                <!-- Step 3 -->
                <div class="glass-card rounded-3xl p-8 border border-white/5 relative group hover:border-primary/30 transition-all">
                    <div class="flex items-center justify-between mb-6">
                        <span class="text-5xl font-black text-white/20 group-hover:text-primary/40 transition-colors">03</span>
                        <div class="w-12 h-12 rounded-xl bg-emerald-500/10 flex items-center justify-center text-emerald-400">
                            <span class="material-symbols-outlined text-2xl">download</span>
                        </div>
                    </div>
                    <h3 class="text-2xl font-bold text-white mb-3">Baixe Individual ou em ZIP</h3>
                    <p class="text-muted text-base leading-relaxed">
                        A última imagem convertida fica sempre no topo da lista para download rápido, ou você pode baixar todos os formatos juntos em um único arquivo .ZIP.
                    </p>
                </div>
            </div>
        </section>

        <!-- ========================================== -->
        <!-- BLOCO 4: SEO & CONTEÚDO EDUCACIONAL        -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10 space-y-12">
            
            <div class="text-left space-y-6">
                <div class="max-w-3xl space-y-4">
                    <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                        <span class="w-8 h-px bg-primary"></span>
                        Guia Técnico de Formatos & SEO
                    </span>
                    
                    <h2 class="text-3xl sm:text-4xl font-black text-white leading-tight">
                        WebP, AVIF, JPG ou PNG: Qual formato de imagem escolher e quais as vantagens de cada um?
                    </h2>
                    
                    <p class="text-muted text-lg leading-relaxed">
                        Escolher o formato correto de imagem é um dos pilares mais importantes tanto para a <strong class="text-white">velocidade de carregamento de um site (SEO e Core Web Vitals)</strong> quanto para a compatibilidade com softwares de edição, redes sociais e sistemas corporativos. Abaixo, explicamos as vantagens técnicas de cada formato disponível em nosso conversor:
                    </p>
                </div>

                <!-- Grid Explicativo dos 4 Formatos -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4">
                    
                    <!-- Card 1: WebP -->
                    <div class="glass-card rounded-2xl p-6 border border-emerald-500/20 bg-emerald-500/[0.03] space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-black text-emerald-400 flex items-center gap-2">
                                <span class="material-symbols-outlined">verified</span>
                                1. WebP (Padrão Recomendado)
                            </h3>
                            <span class="text-[10px] font-mono uppercase bg-emerald-500/20 text-emerald-300 px-2.5 py-1 rounded-full font-bold">Ideal para Web</span>
                        </div>
                        <p class="text-muted text-sm leading-relaxed">
                            Desenvolvido pelo Google, o <strong class="text-white">WebP</strong> oferece o equilíbrio perfeito entre compressão extrema e qualidade visual. Ele gera arquivos de <strong class="text-emerald-400">25% a 80% mais leves</strong> que o JPG e o PNG, suporta fundo transparente (canal Alpha) e possui mais de <strong class="text-white">97% de compatibilidade global</strong> nos navegadores modernos. É a escolha número #1 para WordPress, lojas WooCommerce, blogs e landing pages.
                        </p>
                    </div>

                    <!-- Card 2: AVIF -->
                    <div class="glass-card rounded-2xl p-6 border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-black text-purple-400 flex items-center gap-2">
                                <span class="material-symbols-outlined">auto_awesome</span>
                                2. AVIF (Ultra Compressão Next-Gen)
                            </h3>
                            <span class="text-[10px] font-mono uppercase bg-purple-500/20 text-purple-300 px-2.5 py-1 rounded-full font-bold">Mais Leve</span>
                        </div>
                        <p class="text-muted text-sm leading-relaxed">
                            Baseado no moderno codec de vídeo AV1, o <strong class="text-white">AVIF</strong> representa a vanguarda da compressão de imagens. Ele consegue produzir arquivos até <strong class="text-purple-400">20% a 50% menores que o próprio WebP</strong> mantendo nitidez impressionante, suporte a HDR e transparência. É altamente recomendado pelo Google PageSpeed Insights para projetos que buscam nota máxima em performance.
                        </p>
                    </div>

                    <!-- Card 3: JPG / JPEG (Com explicação do Fundo Branco) -->
                    <div class="glass-card rounded-2xl p-6 border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-black text-amber-400 flex items-center gap-2">
                                <span class="material-symbols-outlined">photo_camera</span>
                                3. JPG / JPEG (Compatibilidade Universal)
                            </h3>
                            <span class="text-[10px] font-mono uppercase bg-amber-500/20 text-amber-300 px-2.5 py-1 rounded-full font-bold">100% Compatível</span>
                        </div>
                        <p class="text-muted text-sm leading-relaxed">
                            Ideal quando você precisa converter uma imagem <strong class="text-white">WebP, AVIF ou PNG para JPG</strong> para enviar por e-mail, cadastrar em marketplaces, usar em sistemas antigos ou imprimir.
                        </p>
                        <div class="bg-black/40 p-3.5 rounded-xl border border-amber-500/20 text-xs text-slate-300 leading-relaxed">
                            <strong class="text-amber-400 block mb-1">💡 Tratamento Inteligente de Transparência no JPG:</strong>
                            O formato JPG não suporta pixels transparentes. Enquanto conversores comuns transformam o fundo transparente em um bloco preto indesejado, nossa ferramenta <strong class="text-white">substitui automaticamente qualquer área transparente por fundo branco puro (<code class="text-emerald-400">#FFFFFF</code>)</strong>, garantindo um visual limpo para fotos de produtos e logotipos.
                        </div>
                    </div>

                    <!-- Card 4: PNG -->
                    <div class="glass-card rounded-2xl p-6 border border-white/10 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-black text-blue-400 flex items-center gap-2">
                                <span class="material-symbols-outlined">high_quality</span>
                                4. PNG (Lossless / Sem Perda de Qualidade)
                            </h3>
                            <span class="text-[10px] font-mono uppercase bg-blue-500/20 text-blue-300 px-2.5 py-1 rounded-full font-bold">Lossless</span>
                        </div>
                        <p class="text-muted text-sm leading-relaxed">
                            O formato <strong class="text-white">PNG</strong> utiliza compressão <em>Lossless</em> (sem perdas), preservando 100% dos pixels originais e o canal Alpha de transparência. É a opção perfeita quando você baixa uma imagem em <strong class="text-white">WebP ou AVIF da internet e precisa convertê-la para PNG</strong> para abrir em programas de edição gráfica, usar logotipos recortados ou preservar textos pequenos e capturas de tela com máxima precisão.
                        </p>
                    </div>

                </div>
            </div>

            <!-- Por que WebP e AVIF melhoram o Core Web Vitals -->
            <div class="glass-card rounded-3xl p-8 sm:p-10 border border-white/10 space-y-6">
                <h3 class="text-2xl sm:text-3xl font-black text-white">
                    Como a otimização de imagens impacta diretamente seu <span class="text-primary">Core Web Vitals</span>?
                </h3>
                
                <p class="text-muted text-base sm:text-lg leading-relaxed">
                    O algoritmo de ranqueamento do Google avalia rigorosamente a velocidade da experiência real dos usuários através do Core Web Vitals. Imagens pesadas e sem redimensionamento são a causa número #1 de reprovação em métricas críticas:
                </p>

                <div class="grid sm:grid-cols-2 gap-6 pt-2">
                    <div class="bg-black/40 p-5 rounded-2xl border border-white/5 space-y-2">
                        <div class="flex items-center gap-2 text-emerald-400 font-bold text-lg">
                            <span class="material-symbols-outlined">speed</span>
                            LCP (Largest Contentful Paint)
                        </div>
                        <p class="text-sm text-muted">
                            Normalmente, o maior elemento visível no topo da página é um banner ou imagem hero. Converter de PNG/JPG para WebP ou AVIF e limitar a largura máxima (ex: 1920px) reduz drasticamente o tempo de renderização do LCP, garantindo nota verde no PageSpeed.
                        </p>
                    </div>

                    <div class="bg-black/40 p-5 rounded-2xl border border-white/5 space-y-2">
                        <div class="flex items-center gap-2 text-primary font-bold text-lg">
                            <span class="material-symbols-outlined">network_check</span>
                            Economia de Banda & SEO Mobile
                        </div>
                        <p class="text-sm text-muted">
                            Em conexões móveis (4G/5G), páginas leves economizam o pacote de dados do visitante, diminuem o custo de CDN/hospedagem e reduzem a taxa de rejeição causada por lentidão no carregamento inicial.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Tabela Comparativa JPG vs PNG vs WebP vs AVIF -->
            <div class="space-y-4">
                <h3 class="text-2xl font-black text-white">
                    Comparativo Técnico: JPG vs PNG vs WebP vs AVIF
                </h3>
                
                <div class="overflow-x-auto rounded-2xl border border-white/10">
                    <table class="w-full text-left text-sm text-slate-300">
                        <thead class="bg-white/5 text-xs uppercase font-bold text-white tracking-wider border-b border-white/10">
                            <tr>
                                <th class="p-4 sm:p-5">Formato</th>
                                <th class="p-4 sm:p-5">Tipo de Compressão</th>
                                <th class="p-4 sm:p-5">Transparência (Alpha)</th>
                                <th class="p-4 sm:p-5">Suporte em Navegadores</th>
                                <th class="p-4 sm:p-5">Uso Mais Indicado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 font-mono text-xs">
                            <tr class="bg-emerald-500/5 hover:bg-emerald-500/10 font-bold">
                                <td class="p-4 sm:p-5 text-emerald-400 font-sans flex items-center gap-2">
                                    <span>WebP</span>
                                    <span class="text-[9px] bg-emerald-500/20 text-emerald-400 px-1.5 py-0.5 rounded border border-emerald-500/30">Padrão</span>
                                </td>
                                <td class="p-4 sm:p-5 text-emerald-400">25% a 80% menor (Com/Sem perda)</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sim</td>
                                <td class="p-4 sm:p-5">97%+ (Universal Web)</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sites, Blogs e E-commerces</td>
                            </tr>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="p-4 sm:p-5 font-bold text-purple-400 font-sans">AVIF</td>
                                <td class="p-4 sm:p-5 text-purple-400">Até 50% menor que WebP</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sim</td>
                                <td class="p-4 sm:p-5">93%+ (Navegadores atuais)</td>
                                <td class="p-4 sm:p-5 text-purple-300">Performance Extrema / Next-Gen</td>
                            </tr>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="p-4 sm:p-5 font-bold text-white font-sans">JPEG / JPG</td>
                                <td class="p-4 sm:p-5">Compressão com perdas (Lossy)</td>
                                <td class="p-4 sm:p-5 text-amber-400">Não (Fundo Branco automático)</td>
                                <td class="p-4 sm:p-5">100% (Todos os sistemas)</td>
                                <td class="p-4 sm:p-5 text-slate-300">Sistemas legados, Impressão e Fotos</td>
                            </tr>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="p-4 sm:p-5 font-bold text-white font-sans">PNG</td>
                                <td class="p-4 sm:p-5 text-blue-400">Sem perdas (Lossless / Maior peso)</td>
                                <td class="p-4 sm:p-5 text-emerald-400">Sim (Total fidelidade)</td>
                                <td class="p-4 sm:p-5">100% (Todos os sistemas)</td>
                                <td class="p-4 sm:p-5 text-slate-300">Logotipos, Edição e Design Gráfico</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- FAQ Acordeão Expandido para SEO -->
            <div class="space-y-4 pt-6">
                <h3 class="text-2xl font-black text-white mb-6">
                    Perguntas Frequentes sobre o Conversor de Imagens
                </h3>

                <div class="space-y-3 max-w-4xl">
                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>O que acontece se eu converter uma imagem com fundo transparente (PNG/WebP) para JPG?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Como o formato JPG não possui suporte técnico a canal de transparência (Alpha), nossa ferramenta aplica automaticamente um <strong>fundo branco puro (<code>#FFFFFF</code>)</strong> nas áreas transparentes antes de gerar o JPG. Isso evita que seus logotipos ou fotos de produtos fiquem com o fundo preto que costuma ocorrer em conversores comuns.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Posso converter arquivos para formatos diferentes na mesma fila?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Sim! Cada imagem enviada respeita o formato de saída, o nível de compressão e o redimensionamento que estavam selecionados no momento do envio. Você pode converter um lote para <strong>WebP</strong>, mudar o seletor para <strong>AVIF</strong> ou <strong>PNG</strong> e enviar novas imagens sem alterar as anteriores. Ao final, pode baixar cada uma no topo da lista ou todas juntas no arquivo <strong>.ZIP</strong>.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Qual a diferença entre converter para WebP e AVIF?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Ambos são formatos modernos recomendados pelo Google para acelerar sites. O <strong>WebP</strong> é o padrão mais versátil e rápido de processar, com compatibilidade superior a 97%. Já o <strong>AVIF</strong> oferece uma taxa de compressão ainda maior (arquivos menores com altíssima qualidade), sendo excelente para máxima pontuação no PageSpeed Insights em navegadores modernos.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Qual nível de qualidade devo usar no conversor?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Para <strong>WebP, AVIF e JPG</strong>, nossa ferramenta já vem configurada no valor ideal de <strong>80%</strong>, que proporciona até 80% de redução de peso mantendo fidelidade visual perfeita em telas de alta resolução. Já quando você seleciona o formato <strong>PNG</strong>, a conversão é automaticamente feita em modo <strong>Lossless (100% sem perdas)</strong>.
                        </p>
                    </details>

                    <details class="glass-card rounded-2xl p-6 border border-white/5 group cursor-pointer">
                        <summary class="font-bold text-lg text-white flex items-center justify-between list-none">
                            <span>Existe limite de imagens e o conversor funciona no celular?</span>
                            <span class="material-symbols-outlined text-primary transition-transform group-open:rotate-180">expand_more</span>
                        </summary>
                        <p class="text-muted text-sm mt-4 leading-relaxed">
                            Não impomos nenhum limite artificial de quantidade ou tamanho de arquivo! Tanto no computador quanto no celular (Android e iPhone/iOS), o processamento ocorre diretamente na memória do seu dispositivo com total privacidade e segurança.
                        </p>
                    </details>
                </div>
            </div>

        </section>

        <!-- ========================================== -->
        <!-- BLOCO 5: CTA DE CONVERSÃO PARA A AGÊNCIA   -->
        <!-- ========================================== -->
        <section class="py-20 lg:py-28 border-t border-white/10">
            <div class="glass-card rounded-[3rem] p-8 sm:p-14 lg:p-16 border border-primary/30 relative overflow-hidden text-center bg-gradient-to-b from-primary/10 via-surface to-background shadow-2xl">
                
                <div class="absolute -top-24 -left-24 w-60 h-60 bg-primary/20 rounded-full blur-[100px] pointer-events-none"></div>
                <div class="absolute -bottom-24 -right-24 w-60 h-60 bg-emerald-500/20 rounded-full blur-[100px] pointer-events-none"></div>

                <div class="relative z-10 max-w-3xl mx-auto space-y-6">
                    <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-primary/20 text-primary border border-primary/30 text-xs font-bold uppercase tracking-widest">
                        <span class="material-symbols-outlined text-base">rocket_launch</span>
                        Próximo Nível de Velocidade
                    </span>

                    <h2 class="text-3xl sm:text-5xl font-black text-white tracking-tight leading-tight">
                        Seu site ainda está lento mesmo com imagens otimizadas?
                    </h2>

                    <p class="text-muted text-base sm:text-lg leading-relaxed">
                        A conversão de imagens é apenas o primeiro passo. Nossa equipe analisa seu WordPress e identifica gargalos de código, imagens, cache, carregamento e Core Web Vitals para melhorar o desempenho real do seu site.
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

<div id="conversor-config" class="hidden"
     data-assets-uri="<?= Security::e('/assets/themes/' . ThemeManager::getActiveTheme()) ?>"
     data-worker-ver="<?= (int)@filemtime(dirname(__DIR__) . '/assets/js/conversor-worker.js') ?>"></div>

<script src="<?= Security::e(ThemeManager::asset('js/vendor/jszip.min.js')) ?>" defer></script>
<script src="<?= Security::e(ThemeManager::asset('js/tools-conversor-init.js')) ?>" defer></script>
<script type="module" src="<?= Security::e(ThemeManager::asset('js/conversor-main.js')) ?>"></script>

<?php require dirname(__DIR__) . '/footer.php'; ?>