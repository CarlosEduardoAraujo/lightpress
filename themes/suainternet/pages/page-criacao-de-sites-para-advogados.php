<?php
declare(strict_types=1);

use LightPress\Core\ImageProcessor;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$advPageUrl = $canonicalOrigin . '/criacao-de-sites-para-advogados/';
$advSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Service',
            '@id' => $advPageUrl . '#service',
            'name' => 'Criação de Sites para Advogados e Escritórios de Advocacia',
            'serviceType' => 'Desenvolvimento Web e SEO Jurídico',
            'url' => $advPageUrl,
            'provider' => ['@id' => $canonicalOrigin . '/#organization'],
            'areaServed' => 'BR',
            'description' => 'Desenvolvimento de sites de alta performance para advogados e escritórios em conformidade com o Provimento 205/2021 da OAB e LGPD.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $advPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Serviços', 'item' => $canonicalOrigin . '/servicos/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Sites para Advogados', 'item' => $advPageUrl],
            ],
        ],
    ],
];
$advJson = json_encode($advSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($advJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $advJson . "\n</script>";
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
                    Soluções Jurídicas
                </div>
                <h1 class="text-5xl lg:text-7xl font-black leading-tight tracking-tight text-white">
                    Seu Escritório com <span class="text-primary italic">Autoridade</span> Jurídica
                </h1>
                <p class="text-muted text-xl leading-relaxed max-w-2xl mx-auto lg:mx-0">
                    Desenvolvemos ecossistemas digitais exclusivos para advogados e escritórios que buscam elevar sua
                    autoridade, respeitando o Código de Ética da OAB.
                </p>
                <div class="flex flex-wrap gap-4 justify-center lg:justify-start">
                    <a href="/contato/" class="bg-primary hover:bg-red-700 text-white px-8 py-4 rounded-xl font-bold transition-all transform hover:scale-105 shadow-xl shadow-primary/25 flex items-center gap-2">
                        Falar com Consultor <span class="material-symbols-outlined">gavel</span>
                    </a>
                    <a href="#diferenciais" class="glass-card px-8 py-4 rounded-xl font-bold text-white border border-white/10 hover:border-primary/50 transition-all flex items-center gap-2">
                        Nossos Diferenciais
                    </a>
                </div>
            </div>
            <div class="flex-1 relative w-full max-w-xl mx-auto">
                <div class="relative z-10 rounded-3xl overflow-hidden glass-card p-4 border border-white/10 shadow-2xl">
                    <?= ImageProcessor::renderPicture(
                        '/uploads/2026/03/page-criacao-de-sites-para-advogados.jpg',
                        'Escritório de advocacia moderno',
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
                            <span class="material-symbols-outlined">balance</span>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase font-bold text-primary tracking-tighter">Conformidade</p>
                            <p class="text-white font-bold text-sm">Provimento 205/2021</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="diferenciais" class="py-20 border-t border-white/5">
            <div class="text-center mb-16 space-y-4">
                <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">Especialização Legal</span>
                <h2 class="text-3xl md:text-5xl font-black text-white">Presença Digital que Gera Valor</h2>
                <div class="h-1.5 w-24 bg-primary rounded-full mx-auto"></div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">policy</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Código de Ética OAB</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Projetos 100% alinhados com o Provimento 205/2021 da OAB. Marketing jurídico informativo e discreto que preserva a dignidade da profissão.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">history_edu</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Marketing de Conteúdo</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Estrutura pensada para artigos e insights jurídicos, transformando seu site em um hub de conhecimento e atraindo clientes qualificados.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">search_check</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">SEO Jurídico Avançado</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Posicionamento estratégico para buscas por especialidades e escritórios na sua cidade, focando em consultas e leads de alto ticket.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">lock_open</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Privacidade e Dados</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Implementação focada na LGPD, garantindo a segurança dos dados dos seus clientes e a confiabilidade do seu portal jurídico.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">account_balance</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Design Corporativo</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Interfaces sóbrias, modernas e elegantes que transmitem a solidez e o profissionalismo exigidos pelo mercado jurídico.
                    </p>
                </div>

                <div class="glass-card p-8 rounded-2xl group border border-white/5 hover:border-primary/20 transition-all duration-500">
                    <div class="w-14 h-14 bg-primary/10 rounded-xl flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all mb-6">
                        <span class="material-symbols-outlined text-3xl">chat_bubble</span>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-4">Conversão Especializada</h3>
                    <p class="text-muted leading-relaxed text-sm">
                        Fluxos de contato otimizados para pré-atendimento jurídico, respeitando a sobriedade e a reserva essenciais à advocacia.
                    </p>
                </div>
            </div>
        </div>

        <div class="mt-32 relative overflow-hidden rounded-[3rem] border border-white/10 p-12 lg:p-24 text-center">
            <div class="absolute inset-0 bg-primary/5 -z-10"></div>
            <div class="absolute -top-24 -left-24 w-64 h-64 bg-primary/20 blur-[80px] -z-10"></div>

            <h2 class="text-4xl lg:text-6xl font-black text-white mb-8">Sua <span class="text-primary italic">autoridade</span> jurídica começa aqui.</h2>
            <p class="text-muted text-xl mb-12 max-w-3xl mx-auto">
                Não permita que seu escritório fique para trás na era digital. Tenha um site que transmita confiança e atraia as melhores oportunidades de negócio.
            </p>
            <a href="/contato/" class="inline-flex bg-white text-black hover:bg-primary hover:text-white px-12 py-5 rounded-2xl font-black transition-all transform hover:scale-105 shadow-2xl items-center gap-3">
                Agendar Reunião Estratégica <span class="material-symbols-outlined">mail</span>
            </a>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
