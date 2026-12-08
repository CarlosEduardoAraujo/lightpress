<?php
declare(strict_types=1);

use LightPress\Core\ImageProcessor;

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="flex flex-col gap-4 mb-16 max-w-3xl">
        <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase">Full Throttle eSports</span>
        <h1 class="text-4xl md:text-5xl font-black leading-tight tracking-tight">Projeto, Desenvolvimento e Tokenização da equipe Full Throttle eSports</h1>
        <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center mb-24">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">flag</span>
                </span>
                <h2 class="text-2xl font-bold text-white">O que fizemos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed">
                Nossa iniciativa focou no desenvolvimento e gestão de uma equipe de corrida de alta performance, unindo tecnologia de ponta e análise de dados para otimizar o desempenho em competições. Atuamos desde a estruturação técnica até a integração de sistemas na rede Polygon, garantindo transparência e rastreabilidade em nossos processos.
            </p>
        </div>
        <div class="relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <?= ImageProcessor::renderPicture(
                '/uploads/2026/03/2026-fte-suainternet-1.jpg',
                'Equipe de Corrida',
                [
                    'class' => 'relative rounded-2xl shadow-2xl w-full object-cover',
                    'loading' => 'eager',
                    'fetchpriority' => 'high',
                    'width' => 1024,
                    'height' => 683,
                    'picture_class' => 'block w-full',
                ]
            ) ?>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center mb-24">
        <div class="order-2 lg:order-1 relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <?= ImageProcessor::renderPicture(
                '/uploads/2026/03/2026-fte-suainternet-2.jpg',
                'Tecnologia e Dados',
                [
                    'class' => 'relative rounded-2xl shadow-2xl w-full object-cover',
                    'loading' => 'lazy',
                    'width' => 1024,
                    'height' => 683,
                    'picture_class' => 'block w-full',
                ]
            ) ?>
        </div>
        <div class="order-1 lg:order-2 flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">settings_suggest</span>
                </span>
                <h2 class="text-2xl font-bold text-white">Como fizemos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed mb-4">
                A execução do projeto baseou-se em três pilares fundamentais:
            </p>
            <div class="grid gap-6">
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2">Engenharia e Design</h3>
                    <p class="text-muted text-sm italic">Utilizamos ferramentas avançadas de renderização (como Skia/PDF) para o planejamento detalhado dos componentes e da identidade visual da equipe.</p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2">Gestão de Dados</h3>
                    <p class="text-muted text-sm italic">Implementamos uma arquitetura de dados robusta para monitorar métricas de desempenho em tempo real.</p>
                </div>
                <div class="glass-card p-6 rounded-xl border border-white/5">
                    <h3 class="text-primary font-bold mb-2">Inovação Blockchain</h3>
                    <p class="text-muted text-sm italic">Integramos nossos ativos e resultados à rede Polygon, utilizando contratos inteligentes para validar conquistas e parcerias de forma descentralizada.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center text-primary">
                    <span class="material-symbols-outlined">workspace_premium</span>
                </span>
                <h2 class="text-2xl font-bold text-white">Resultados obtidos</h2>
            </div>
            <p class="text-muted text-lg leading-relaxed">
                O projeto alcançou marcos significativos que consolidaram nossa posição no cenário automobilístico:
            </p>
            <ul class="flex flex-col gap-4">
                <li class="flex gap-4">
                    <span class="text-primary font-bold">01.</span>
                    <div>
                        <strong class="text-white block">Eficiência Operacional</strong>
                        <span class="text-muted text-sm italic">Adoção de processos digitais que agilizaram a tomada de decisão técnica.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">02.</span>
                    <div>
                        <strong class="text-white block">Transparência Total</strong>
                        <span class="text-muted text-sm italic">Registro de operações e tokens na Polygonscan, permitindo auditoria pública e maior confiança para patrocinadores.</span>
                    </div>
                </li>
                <li class="flex gap-4">
                    <span class="text-primary font-bold">03.</span>
                    <div>
                        <strong class="text-white block">Alta Performance</strong>
                        <span class="text-muted text-sm italic">Superação de metas de tempo e estabilidade nas pistas através do ajuste fino baseado em dados coletados.</span>
                    </div>
                </li>
            </ul>
        </div>
        <div class="relative group">
            <div class="absolute -inset-1 bg-gradient-to-r from-primary to-primary/50 rounded-2xl blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
            <?= ImageProcessor::renderPicture(
                '/uploads/2026/03/2026-fte-suainternet-3.jpg',
                'Pódio e Sucesso',
                [
                    'class' => 'relative rounded-2xl shadow-2xl w-full object-cover',
                    'loading' => 'lazy',
                    'width' => 1024,
                    'height' => 683,
                    'picture_class' => 'block w-full',
                ]
            ) ?>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
