<?php
declare(strict_types=1);

use LightPress\Core\Icon;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$brandName = (string)ThemeManager::option('brand_name', $config['app']['name'] ?? 'SuaInternet.COM');
if (trim($brandName) === '') {
    $brandName = (string)($config['app']['name'] ?? 'SuaInternet.COM');
}

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$aboutPageUrl = $canonicalOrigin . '/sobre-e-editorial/';
$authorProfilePath = '/autor/suainternet/';
$authorProfileDisplay = preg_replace('~^https?://~i', '', $canonicalOrigin) . $authorProfilePath;

$founderAvatar = 'https://suainternet.com/uploads/2026/11/2027-autor-carlos-araujo-2-58daf61f.webp';

$siWebPageReplacement = [
    '@type' => 'AboutPage',
    '@id' => $aboutPageUrl . '#aboutpage',
    'url' => $aboutPageUrl,
    'name' => 'Sobre a ' . $brandName . ' e Nossa Linha Editorial',
    'description' => 'Conheça a história institucional da ' . $brandName . ', expediente editorial liderado por Carlos Araújo, critérios de apuração em fontes primárias e política de correções.',
    'inLanguage' => 'pt-BR',
    'isPartOf' => ['@id' => $canonicalOrigin . '/#website'],
    'about' => ['@id' => $canonicalOrigin . '/#organization'],
    'mainEntity' => ['@id' => $canonicalOrigin . '/#organization'],
    'breadcrumb' => ['@id' => $aboutPageUrl . '#breadcrumb'],
];

$siExtraGraphNodes = [
    [
        '@type' => 'BreadcrumbList',
        '@id' => $aboutPageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Sobre e Linha Editorial', 'item' => $aboutPageUrl],
        ],
    ],
];

$disableMaterialSymbols = true;
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="relative overflow-hidden text-white">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-25 -z-10 pointer-events-none"></div>

    <div class="max-w-5xl mx-auto px-6 py-16 lg:py-24">
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 mb-8">
            <a class="text-white/60 text-sm font-medium hover:text-primary transition-colors" href="/">Home</a>
            <span class="text-white/60 text-sm font-medium" aria-hidden="true">/</span>
            <span class="text-white text-sm font-medium" aria-current="page">Sobre e Linha Editorial</span>
        </nav>

        <article class="glass-card rounded-3xl p-6 sm:p-10 lg:p-14 border border-white/10 shadow-2xl">
            <header class="mb-10 pb-8 border-b border-white/10">
                <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-primary/10 border border-primary/30 text-primary text-xs font-bold uppercase tracking-widest mb-5">
                    <?= Icon::svg('verified', 'w-4 h-4 shrink-0', 16) ?>
                    Institucional &amp; Transparência Editorial
                </div>

                <h1 class="text-3xl sm:text-4xl md:text-5xl font-black tracking-tight text-white leading-tight mb-5">
                    Sobre a <?= Security::e($brandName) ?> e Nossa Linha Editorial
                </h1>
                <div class="h-1.5 w-24 bg-primary rounded-full mb-8"></div>

                <div class="si-prose max-w-none">
                    <p class="mb-0">
                        A <strong><?= Security::e($brandName) ?></strong> atua há mais de 20 anos no mercado brasileiro de tecnologia, oferecendo desenvolvimento web de alta performance, otimização de Core Web Vitals, infraestrutura em nuvem, análise de dados e consultoria estratégica em Inteligência Artificial. Além da atuação como agência e desenvolvedora do <a href="/lightpress/">LightPress CMS</a>, mantemos um portal editorial independente dedicado a cobrir tecnologia, cibersegurança, sistemas operacionais (Linux e Windows), engenharia web e avanços em IA.
                    </p>
                </div>

                <div class="flex flex-wrap gap-3 mt-8 pt-2 text-xs font-semibold">
                    <a href="#expediente" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-slate-300 hover:text-white transition-colors">
                        <svg class="w-4 h-4 text-primary shrink-0" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2"/>
                            <circle cx="9" cy="10" r="2"/>
                            <path d="M15 8h2"/>
                            <path d="M15 12h2"/>
                            <path d="M7 16h10"/>
                        </svg>
                        Expediente Editorial
                    </a>
                    <a href="#linha-editorial" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-slate-300 hover:text-white transition-colors">
                        <svg class="w-4 h-4 text-emerald-400 shrink-0" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 11l3 3L22 4"/>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                        </svg>
                        Critérios de Apuração
                    </a>
                    <a href="#correcoes" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-slate-300 hover:text-white transition-colors">
                        <svg class="w-4 h-4 text-amber-400 shrink-0" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                            <path d="M3 3v5h5"/>
                            <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/>
                            <path d="M16 16h5v5"/>
                        </svg>
                        Política de Correções
                    </a>
                </div>
            </header>

            <div class="si-prose max-w-none">
                <section aria-labelledby="expediente" class="mb-12">
                    <h2 id="expediente" class="mt-0">Expediente e Responsabilidade Editorial</h2>
                    <p>
                        O conteúdo publicado no blog da <?= Security::e($brandName) ?> é produzido, apurado e editado de forma independente por seu fundador:
                    </p>

                    <div class="bg-[#111] border border-white/10 rounded-2xl p-6 md:p-8 mt-6 mb-6 flex flex-col sm:flex-row gap-6 items-center sm:items-start">
                        <div class="w-20 h-20 md:w-24 md:h-24 rounded-full overflow-hidden shrink-0 bg-primary/20 flex items-center justify-center border border-white/10 shadow-lg font-bold text-primary text-2xl">
                            <img src="<?= Security::e($founderAvatar) ?>" alt="Carlos Araújo" width="96" height="96" style="margin:0;border-radius:9999px;" class="w-full h-full object-cover" loading="lazy">
                        </div>

                        <div class="flex-1 text-center sm:text-left">
                            <p class="mb-3">
                                <strong class="text-white">Editor-chefe e Redator:</strong>
                                <strong class="text-white">Carlos Araújo</strong>
                                <span title="Editor Verificado" class="inline-flex items-center text-emerald-400 ml-1">
                                    <?= Icon::svg('verified', 'w-4 h-4 text-emerald-400', 16) ?>
                                </span>
                                — Desenvolvedor full-stack, administrador de sistemas Linux e especialista em arquitetura web com quase três décadas de experiência prática em infraestrutura, servidores, bancos de dados e desenvolvimento de software.
                            </p>

                            <p class="mb-2 text-sm">
                                <strong class="text-white">Perfil do Autor:</strong>
                                <a href="<?= Security::e($authorProfilePath) ?>"><?= Security::e($authorProfileDisplay) ?></a>
                            </p>

                            <p class="mb-0 text-sm">
                                <strong class="text-white">Canais Oficiais:</strong>
                                <a href="https://www.youtube.com/@carloseduardoaraujo" target="_blank" rel="noopener noreferrer me">YouTube</a>
                                <span class="text-white/40 px-2" aria-hidden="true">|</span>
                                <a href="https://x.com/AraujoCarlosEdu" target="_blank" rel="noopener noreferrer me">X (Twitter)</a>
                                <span class="text-white/40 px-2" aria-hidden="true">|</span>
                                <a href="https://www.instagram.com/suainternetcom/" target="_blank" rel="noopener noreferrer me">Instagram</a>
                            </p>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="linha-editorial" class="mb-12 pt-4 border-t border-white/10">
                    <h2 id="linha-editorial">Critérios de Apuração e Fontes</h2>
                    <p>
                        Nosso objetivo é traduzir acontecimentos técnicos complexos em análises claras, verificadas e úteis para profissionais de TI, desenvolvedores e leitores interessados em tecnologia:
                    </p>
                    <ul>
                        <li>
                            <strong class="text-white">Prioridade a fontes primárias:</strong> Alertas de vulnerabilidades (CVEs), boletins oficiais de segurança (como CISA, Microsoft, Kernel.org e fornecedores de software), notas de lançamento (changelogs) e documentação técnica oficial são sempre a base da nossa cobertura.
                        </li>
                        <li>
                            <strong class="text-white">Independência editorial:</strong> Análises, tutoriais e notícias são elaborados sem interferência comercial. Quando algum conteúdo envolver parceria, patrocínio ou produto próprio (como o LightPress), essa relação é sinalizada de forma explícita.
                        </li>
                        <li>
                            <strong class="text-white">Uso transparente de Inteligência Artificial:</strong> Ferramentas de IA podem ser utilizadas como apoio na triagem de pautas, organização estrutural ou geração de ilustrações editoriais. Contudo, toda publicação passa por validação técnica, checagem factual em fontes primárias e revisão final humana antes de ir ao ar.
                        </li>
                    </ul>
                </section>

                <section aria-labelledby="correcoes" class="pt-4 border-t border-white/10">
                    <h2 id="correcoes">Política de Correções e Atualizações</h2>
                    <p>
                        A precisão técnica é inegociável. Caso uma informação mude após a publicação (como a liberação de um hotpatch ou atualização de um boletim de segurança) ou seja identificado algum erro factual, o artigo é atualizado prontamente com a data de modificação visível no topo da página.
                    </p>
                    <p class="mb-0">
                        Para reportar correções, sugerir pautas ou tratar de assuntos institucionais e comerciais, utilize nossa página de <a href="/contato/">Contato</a>.
                    </p>
                </section>
            </div>
        </article>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
