<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$promptPageUrl = $canonicalOrigin . '/melhorador-de-prompts/';
$promptFaqs = [
    [
        'q' => 'O Melhorador de Prompts é realmente gratuito e precisa de cadastro?',
        'a' => 'Sim. A ferramenta é 100% gratuita, funciona direto no navegador sem exigir login ou cadastro e entrega seu prompt otimizado pronto para copiar em segundos.',
    ],
    [
        'q' => 'Em quais inteligências artificiais posso usar o prompt melhorado?',
        'a' => 'Os prompts estruturados funcionam em ChatGPT (OpenAI), Claude (Anthropic), Gemini (Google), Copilot, Perplexity e modelos open-source locais como Llama e DeepSeek.',
    ],
    [
        'q' => 'O que muda quando eu melhoro um prompt antes de enviar para a IA?',
        'a' => 'A ferramenta adiciona papel especialista, contexto claro, formato de saída esperado, critérios de qualidade e restrições objetivas — reduzindo respostas genéricas e alucinações.',
    ],
];
$promptFaqEntities = [];
foreach ($promptFaqs as $item) {
    $promptFaqEntities[] = [
        '@type' => 'Question',
        'name' => $item['q'],
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text' => $item['a'],
        ],
    ];
}
$siExtraGraphNodes = [
    [
        '@type' => 'WebApplication',
        '@id' => $promptPageUrl . '#app',
        'name' => 'Melhorador de Prompts com IA Grátis - SuaInternet.COM',
        'url' => $promptPageUrl,
        'applicationCategory' => 'UtilitiesApplication',
        'operatingSystem' => 'All',
        'inLanguage' => 'pt-BR',
        'provider' => ['@id' => $canonicalOrigin . '/#organization'],
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BRL'],
        'description' => 'Ferramenta gratuita para estruturar, analisar e otimizar prompts para ChatGPT, Claude e Gemini sem cadastro.',
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $promptPageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ferramentas', 'item' => $canonicalOrigin . '/ferramentas/'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Melhorador de Prompts', 'item' => $promptPageUrl],
        ],
    ],
    [
        '@type' => 'FAQPage',
        '@id' => $promptPageUrl . '#faq',
        'mainEntity' => $promptFaqEntities,
    ],
];
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';

$features = [
    ['title' => 'Mais Clareza', 'desc' => 'Instruções bem estruturadas geram respostas mais precisas.', 'icon' => 'visibility'],
    ['title' => 'Melhor Performance', 'desc' => 'Extraia o máximo das LLMs com técnicas avançadas.', 'icon' => 'speed'],
    ['title' => 'Uso Profissional', 'desc' => 'Ideal para criadores, empresas e desenvolvedores.', 'icon' => 'work'],
];
?>

<div class="relative min-h-screen overflow-hidden text-white">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary/10 rounded-full blur-[120px] -z-10"></div>
    <div class="absolute bottom-1/4 -left-24 w-72 h-72 bg-primary/5 rounded-full blur-[100px] -z-10"></div>

    <div class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        <div class="flex flex-col gap-4 mb-20 max-w-3xl">
            <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                <span class="w-8 h-px bg-primary"></span>
                IA &amp; Produtividade
            </span>
            <h1 class="text-5xl lg:text-7xl font-black leading-tight tracking-tighter">
                Melhorador de Prompts com <span class="text-primary italic">IA Gratuito</span>
            </h1>
            <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
            <p class="text-muted text-xl mt-6 leading-relaxed">
                Cole seu rascunho e melhore seu prompt em 1 clique. Estruturamos contexto, papel especialista e formato de saída para extrair o máximo do ChatGPT, Claude e Gemini — grátis e sem cadastro.
            </p>
        </div>

        <div class="glass-card p-10 rounded-[2.5rem] border border-white/10 shadow-2xl mb-24 relative overflow-hidden group">
            <div class="absolute -right-20 -top-20 w-40 h-40 bg-primary/5 blur-[80px]"></div>

            <div class="space-y-8 relative z-10">
                <div class="flex items-center gap-3 mb-2">
                    <span class="material-symbols-outlined text-primary">chat_bubble</span>
                    <label for="promptInput" class="text-white font-bold uppercase tracking-widest text-sm">Digite seu prompt:</label>
                </div>

                <textarea id="promptInput" rows="6" class="w-full p-6 rounded-2xl bg-black/40 border-2 border-white/5 text-white focus:border-primary/50 focus:outline-none transition-all text-lg placeholder:text-muted/50" placeholder="Ex: Crie um roteiro de vídeo sobre as tendências de tecnologia para 2026..."></textarea>

                <button type="button" id="btn-melhorar-prompt" class="w-full bg-primary hover:bg-red-700 text-white py-5 rounded-2xl font-black text-xl transition-all transform hover:scale-[1.02] active:scale-95 shadow-xl shadow-primary/30 flex items-center justify-center gap-3">
                    <span class="material-symbols-outlined font-bold">bolt</span>
                    🚀 Analisar e Melhorar Prompt
                </button>

                <div id="resultado" class="hidden mt-12 space-y-8">
                    <div class="h-px w-full bg-white/5"></div>

                    <div class="grid lg:grid-cols-2 gap-8">
                        <div class="space-y-4">
                            <h2 class="text-primary font-black uppercase tracking-widest text-sm flex items-center gap-2">
                                <span class="material-symbols-outlined text-sm">auto_fix_high</span>
                                Prompt Otimizado:
                            </h2>
                            <div id="promptMelhorado" class="p-6 rounded-2xl bg-black/60 border border-white/10 text-white italic leading-relaxed text-lg break-words"></div>
                            <button type="button" id="btn-copy-prompt" class="flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-muted hover:text-primary transition-colors py-2">
                                <span class="material-symbols-outlined text-sm">content_copy</span>
                                <span id="copyPromptLabel">Copiar Resultado</span>
                            </button>
                        </div>

                        <div class="space-y-6">
                            <div>
                                <h2 class="text-primary font-black uppercase tracking-widest text-sm flex items-center gap-2 mb-4">
                                    <span class="material-symbols-outlined text-sm">lightbulb</span>
                                    Sugestões Estratégicas:
                                </h2>
                                <ul id="sugestoes" class="grid gap-3"></ul>
                            </div>

                            <div class="p-6 rounded-2xl bg-primary/5 border border-primary/20 inline-block">
                                <h3 class="text-muted font-bold uppercase tracking-widest text-[10px] mb-1">Score de Qualidade:</h3>
                                <div id="score" class="text-4xl font-black text-white tracking-tighter"></div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-8 p-6 rounded-2xl border border-emerald-500/25 bg-emerald-500/5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <p class="text-white font-bold text-base">Gostou da velocidade desta ferramenta?</p>
                            <p class="text-white/75 text-sm">Aceleramos sites lentos (Core Web Vitals 90+ no Mobile) e desenvolvemos automações de IA sob medida para empresas.</p>
                        </div>
                        <a href="/otimizacao-core-web-vitals/#diagnostico" class="inline-flex items-center justify-center bg-emerald-700 hover:bg-emerald-800 text-white px-6 py-3 rounded-xl text-sm font-bold transition-colors shrink-0">
                            Solicitar Diagnóstico Gratuito &rarr;
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid md:grid-cols-3 gap-8 mb-20">
            <?php foreach ($features as $f): ?>
                <div class="glass-card p-10 rounded-3xl border border-white/5 hover:border-primary/20 transition-all group">
                    <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary mb-6 group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined"><?= Security::e($f['icon']) ?></span>
                    </div>
                    <h3 class="text-white font-bold text-2xl mb-4 group-hover:text-primary transition-colors"><?= Security::e($f['title']) ?></h3>
                    <p class="text-muted leading-relaxed"><?= Security::e($f['desc']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <section class="mb-24 max-w-4xl mx-auto" aria-labelledby="prompt-faq-heading">
            <h2 id="prompt-faq-heading" class="text-3xl md:text-4xl font-black text-white mb-4 tracking-tight">
                Perguntas Frequentes sobre o Melhorador de Prompts
            </h2>
            <p class="text-muted text-base mb-8 leading-relaxed">
                Entenda como a engenharia de prompts estruturada melhora a precisão das respostas em modelos como ChatGPT, Claude e Gemini.
            </p>
            <div class="space-y-4">
                <?php foreach ($promptFaqs as $faqItem): ?>
                    <details class="glass-card rounded-2xl border border-white/10 p-6 group">
                        <summary class="text-white font-bold text-lg cursor-pointer list-none flex items-center justify-between gap-4">
                            <span><?= Security::e($faqItem['q']) ?></span>
                            <span class="text-primary font-black text-xl group-open:rotate-45 transition-transform" aria-hidden="true">+</span>
                        </summary>
                        <p class="text-muted text-base leading-relaxed mt-4 pt-4 border-t border-white/10">
                            <?= Security::e($faqItem['a']) ?>
                        </p>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="text-center rounded-[3rem] border border-white/10 p-16 bg-primary/5 relative overflow-hidden shadow-2xl">
            <div class="absolute inset-0 gradient-mesh opacity-20"></div>
            <div class="relative z-10">
                <h2 class="text-4xl md:text-5xl font-black text-white mb-6 tracking-tighter leading-tight">
                    Quer levar sua <span class="text-primary italic">IA ao próximo nível?</span>
                </h2>
                <p class="text-muted text-xl mb-10 max-w-2xl mx-auto leading-relaxed">
                    Desenvolvemos soluções personalizadas para automatizar processos e escalar resultados.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                    <a href="/contato/" class="bg-white text-black px-10 py-5 rounded-2xl font-bold hover:bg-primary hover:text-white transition-all transform hover:scale-105 shadow-xl w-full sm:w-auto">
                        Falar com Especialista
                    </a>
                    <a href="/ferramentas/" class="text-white px-10 py-5 rounded-2xl font-bold hover:bg-white/5 transition-all w-full sm:w-auto">
                        Ver Outras Ferramentas
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= Security::e(ThemeManager::asset('js/tools-prompts.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/footer.php'; ?>
