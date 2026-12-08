<?php
declare(strict_types=1);

use LightPress\Core\ImageProcessor;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$legPageUrl = $canonicalOrigin . '/modernizacao-de-legado-com-ia/';
$legSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Service',
            '@id' => $legPageUrl . '#service',
            'name' => 'Modernização de Sistemas Legados com Inteligência Artificial',
            'serviceType' => 'Engenharia de Software e Migração de Sistemas Legados',
            'url' => $legPageUrl,
            'provider' => ['@id' => $canonicalOrigin . '/#organization'],
            'areaServed' => 'BR',
            'description' => 'Migração assistida por IA de sistemas legados em PHP, Java e bancos obsoletos para arquiteturas modernas, escaláveis e seguras.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $legPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Serviços', 'item' => $canonicalOrigin . '/servicos/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Modernização de Legado', 'item' => $legPageUrl],
            ],
        ],
    ],
];
$legJson = json_encode($legSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($legJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $legJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="relative min-h-screen overflow-hidden">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary/10 rounded-full blur-[120px] -z-10"></div>
    <div class="absolute bottom-1/4 -left-24 w-72 h-72 bg-primary/5 rounded-full blur-[100px] -z-10"></div>

    <div class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        <div class="flex flex-col lg:flex-row items-center gap-12 mb-24 transition-all duration-1000">
            <div class="flex-1 space-y-8 text-center lg:text-left">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary/10 border border-primary/20 text-primary text-xs font-bold uppercase tracking-widest leading-none">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                    </span>
                    Engenharia de Software &amp; IA
                </div>
                <h1 class="text-5xl lg:text-7xl font-black leading-tight tracking-tight text-white">
                    Do Legado ao <span class="text-primary italic">Futuro</span> em Velocidade de IA
                </h1>
                <p class="text-muted text-xl leading-relaxed max-w-2xl mx-auto lg:mx-0">
                    Migramos seus sistemas antigos (PHP Legado, Java antigo, Bancos de Dados obsoletos) para arquiteturas modernas, escaláveis e seguras usando IA para acelerar a conversão de código.
                </p>
                <div class="flex flex-wrap gap-4 justify-center lg:justify-start">
                    <a href="/contato/" class="bg-primary hover:bg-red-700 text-white px-8 py-4 rounded-xl font-bold transition-all transform hover:scale-105 shadow-xl shadow-primary/25 flex items-center gap-2">
                        Avaliar Meu Legado <span class="material-symbols-outlined">memory</span>
                    </a>
                    <a href="#como-funciona" class="glass-card px-8 py-4 rounded-xl font-bold text-white border border-white/10 hover:border-primary/50 transition-all flex items-center gap-2">
                        Ver a Mágica Acontecer
                    </a>
                </div>
            </div>
            <div class="flex-1 relative w-full max-w-xl mx-auto">
                <div class="relative z-10 rounded-3xl overflow-hidden glass-card p-4 border border-white/10 shadow-2xl">
                    <?= ImageProcessor::renderPicture(
                        '/uploads/2026/03/page-modernizacao-de-legado-com-ia.jpg',
                        'Tecnologia de ponta e processamento',
                        [
                            'class' => 'rounded-2xl w-full h-auto grayscale-[0.2] hover:grayscale-0 transition-all duration-700',
                            'loading' => 'eager',
                            'fetchpriority' => 'high',
                            'width' => 1024,
                            'height' => 683,
                            'picture_class' => 'block w-full',
                        ]
                    ) ?>
                </div>
                <div class="absolute -bottom-6 -right-6 glass-card p-6 rounded-2xl border border-primary/30 shadow-2xl animate-bounce-slow z-20">
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 bg-primary rounded-lg flex items-center justify-center text-white">
                            <span class="material-symbols-outlined">bolt</span>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase font-bold text-primary tracking-tighter">Aceleração</p>
                            <p class="text-white font-bold text-sm">3x Mais Rápido</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="como-funciona" class="py-20 border-t border-white/5">
            <div class="text-center mb-16 space-y-4">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">Evolução Inteligente</span>
                <h2 class="text-3xl md:text-5xl font-black text-white">Modernização sem Dor</h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mx-auto"></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">terminal</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Conversão Automática</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Usamos LLMs treinados para converter código legado (PHP 5.x, Java 8) para padrões modernos, mantendo a lógica de negócio intacta e reduzindo erros humanos.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">rule</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Testes Automatizados</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        A IA gera automaticamente suítes de testes unitários e de integração para garantir que o novo sistema se comporte exatamente como o original, mas com código limpo.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">cloud_sync</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Migração para Nuvem</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Modernizamos não apenas o código, mas a infraestrutura. Levamos seu sistema para AWS, Azure ou GCP usando conteinerização (Docker/Kubernetes).
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">security</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Segurança Refatorada</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Sistemas antigos são vulneráveis. Nossa modernização aplica padrões de segurança atuais (OAuth2, Criptografia de ponta) durante a conversão do código.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">database</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Otimização de Dados</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Migramos e otimizamos bancos de dados legados para arquiteturas modernas, melhorando o tempo de resposta das consultas em até 80%.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">dashboard_customize</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">UX/UI de Nova Geração</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Damos vida nova às interfaces obsoletas, transformando a experiência do usuário com dashboards modernos e responsivos.
                    </p>
                </div>
            </div>
        </div>

        <div class="mt-32 relative overflow-hidden rounded-[3rem] border border-white/10 p-12 lg:p-24 text-center">
            <div class="absolute inset-0 bg-primary/5 -z-10"></div>
            <div class="absolute -top-24 -left-24 w-64 h-64 bg-primary/20 blur-[80px] -z-10"></div>

            <h2 class="text-4xl lg:text-6xl font-black text-white mb-8">Pare de manter o <span class="text-primary italic">passado</span>. Construa o futuro.</h2>
            <p class="text-muted text-xl mb-12 max-w-3xl mx-auto">
                O custo de manter um sistema legado é maior que o custo de modernizá-lo. Deixe a IA acelerar sua jornada e elimine sua dívida técnica hoje.
            </p>
            <a href="/contato/" class="inline-flex bg-white text-black hover:bg-primary hover:text-white px-12 py-5 rounded-2xl font-black transition-all transform hover:scale-105 shadow-2xl items-center gap-3">
                Solicitar Diagnóstico Técnico <span class="material-symbols-outlined">analytics</span>
            </a>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
