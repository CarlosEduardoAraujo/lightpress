<?php
declare(strict_types=1);

use LightPress\Core\Security;

require dirname(__DIR__) . '/header.php';

$tools = [
    [
        'icon' => 'image',
        'title' => 'Conversor JPG para WebP',
        'tag' => 'Performance Web',
        'description' => 'Converta imagens em lote direto no navegador com máxima privacidade, zero uploads e foco em Core Web Vitals.',
        'link' => '/conversor-jpg-webp/',
    ],
    [
        'icon' => 'high_quality',
        'title' => 'Upscaler de Imagens com IA',
        'tag' => 'IA & WebGPU',
        'description' => 'Amplie e restaure imagens em 2x ou 4x com Real-ESRGAN direto no navegador, sem enviar arquivos ao servidor.',
        'link' => '/upscaler-imagem/',
    ],
    [
        'icon' => 'lock',
        'title' => 'Gerador de Senhas',
        'tag' => 'Segurança',
        'description' => 'Crie senhas robustas e impossíveis de quebrar utilizando algoritmos modernos direto no navegador.',
        'link' => '/gerador-de-senhas-seguras/',
    ],
    [
        'icon' => 'bolt',
        'title' => 'Melhorador de Prompts',
        'tag' => 'IA & LLM',
        'description' => 'Otimize seus comandos para ChatGPT, Claude e Gemini para obter respostas 10x mais precisas.',
        'link' => '/melhorador-de-prompts/',
    ],
];

$benefits = [
    '100% Gratuito Para Sempre',
    'Privacidade Garantida',
    'Sem Necessidade de Cadastro',
    'Interface Ultra-Rápida',
    'Baseado em IA Real',
    'Foco em Produtividade',
];
?>

<div class="relative min-h-screen overflow-hidden">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary/10 rounded-full blur-[120px] -z-10"></div>
    <div class="absolute bottom-1/4 -left-24 w-72 h-72 bg-primary/5 rounded-full blur-[100px] -z-10"></div>

    <div class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        <div class="flex flex-col gap-4 mb-20 max-w-3xl">
            <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                <span class="w-8 h-px bg-primary"></span>
                Recursos Gratuitos
            </span>
            <h1 class="text-5xl lg:text-7xl font-black leading-tight tracking-tighter text-white">
                Ferramentas <span class="text-primary italic">Online</span>
            </h1>
            <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
            <p class="text-muted text-xl mt-6 leading-relaxed">
                Potencialize sua produtividade e segurança com nossas ferramentas exclusivas movidas a IA e tecnologia de ponta.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 mb-32">
            <?php foreach ($tools as $tool): ?>
                <div class="glass-card flex flex-col gap-6 rounded-3xl p-8 transition-all duration-500 group border border-white/5 hover:border-primary/30">
                    <div class="w-16 h-16 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all duration-500 shadow-xl">
                        <span class="material-symbols-outlined text-[32px]"><?= Security::e($tool['icon']) ?></span>
                    </div>

                    <div class="flex flex-col gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-bold uppercase tracking-widest text-primary/70 bg-primary/10 px-2 py-0.5 rounded-full border border-primary/20">
                                <?= Security::e($tool['tag']) ?>
                            </span>
                        </div>
                        <h2 class="text-white text-2xl font-bold leading-tight group-hover:text-primary transition-colors">
                            <?= Security::e($tool['title']) ?>
                        </h2>
                        <p class="text-muted text-base font-normal leading-relaxed">
                            <?= Security::e($tool['description']) ?>
                        </p>
                    </div>

                    <div class="mt-auto pt-6 border-t border-white/5">
                        <a href="<?= Security::e($tool['link']) ?>" class="flex items-center justify-between text-primary font-bold text-sm group/link">
                            <span class="group-hover/link:mr-2 transition-all">Acessar Ferramenta</span>
                            <span class="material-symbols-outlined transition-transform group-hover:translate-x-2">arrow_forward</span>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid lg:grid-cols-2 gap-16 items-center mb-32">
            <div class="space-y-8">
                <h2 class="text-4xl font-black text-white leading-tight">
                    Por que utilizar nossas <br><span class="text-primary italic">soluções gratuitas?</span>
                </h2>
                <p class="text-muted text-lg">
                    Desenvolvemos estas ferramentas para democratizar o acesso à tecnologia de alta performance, ajudando profissionais e empresas a escalarem seus resultados sem custos iniciais.
                </p>
                <div class="grid sm:grid-cols-2 gap-6">
                    <?php foreach ($benefits as $benefit): ?>
                        <div class="flex items-center gap-3 group">
                            <div class="flex-shrink-0 w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                                <span class="material-symbols-outlined text-sm">check</span>
                            </div>
                            <span class="text-white/80 font-medium"><?= Security::e($benefit) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="glass-card p-10 rounded-[2.5rem] border border-white/10 relative overflow-hidden group">
                <div class="absolute -right-20 -top-20 w-40 h-40 bg-primary/20 blur-[80px]"></div>
                <div class="relative z-10 space-y-6">
                    <div class="w-12 h-12 rounded-xl bg-white/5 flex items-center justify-center text-primary mb-4">
                        <span class="material-symbols-outlined text-2xl">info</span>
                    </div>
                    <h3 class="text-white text-2xl font-bold">Público Alvo</h3>
                    <p class="text-muted leading-relaxed">
                        Nossas ferramentas são ideais para desenvolvedores, criadores de conteúdo, especialistas em marketing e qualquer pessoa que busque otimizar seu fluxo de trabalho digital com segurança e inteligência.
                    </p>
                </div>
            </div>
        </div>

        <div class="text-center rounded-[3rem] border border-white/10 p-16 bg-primary/5 relative overflow-hidden">
            <div class="absolute inset-0 gradient-mesh opacity-20"></div>
            <div class="relative z-10">
                <h2 class="text-4xl md:text-5xl font-black text-white mb-6 tracking-tighter">
                    Quer uma ferramenta EXCLUSIVA <span class="text-primary italic">para sua empresa?</span>
                </h2>
                <p class="text-muted text-xl mb-10 max-w-2xl mx-auto leading-relaxed">
                    Personalizamos soluções de IA e automação para os desafios específicos do seu negócio.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                    <a href="/contato/" class="bg-white text-black px-10 py-5 rounded-2xl font-bold hover:bg-primary hover:text-white transition-all transform hover:scale-105 shadow-xl w-full sm:w-auto">
                        Falar com Especialista
                    </a>
                    <a href="/servicos/" class="text-white px-10 py-5 rounded-2xl font-bold hover:bg-white/5 transition-all w-full sm:w-auto">
                        Ver Todos os Serviços
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
