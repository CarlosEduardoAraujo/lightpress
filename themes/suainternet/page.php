<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;

$customPages = [
    'jornadas' => 'pages/page-jornadas.php',
    'servicos' => 'pages/page-servicos.php',
    'portfolio' => 'pages/page-portfolio.php',
    'ferramentas' => 'pages/page-ferramentas.php',
    'contato' => 'pages/page-contato.php',
    'conversor-jpg-webp' => 'pages/page-conversor-jpg-webp.php',
    'upscaler-imagem' => 'pages/page-upscaler-imagem.php',
    'gerador-de-senhas-seguras' => 'pages/page-gerador-de-senhas-seguras.php',
    'melhorador-de-prompts' => 'pages/page-melhorador-de-prompts.php',
    'otimizacao-core-web-vitals' => 'pages/page-otimizacao-core-web-vitals.php',
    'criacao-de-sites-para-advogados' => 'pages/page-criacao-de-sites-para-advogados.php',
    'criacao-de-sites-para-medicos' => 'pages/page-criacao-de-sites-para-medicos.php',
    'modernizacao-de-legado-com-ia' => 'pages/page-modernizacao-de-legado-com-ia.php',
    'nossa-jornada-full-throttle-esports' => 'pages/page-nossa-jornada-full-throttle-esports.php',
    'bot-monitoramento' => 'pages/page-bot-monitoramento.php',
    'sua-tech-lab-chat' => 'pages/page-sua-tech-lab-chat.php',
    'tracker' => 'pages/page-tracker.php',
    'lightpress' => 'pages/page-lightpress.php',
    'sobre-e-editorial' => 'pages/page-sobre-e-editorial.php',
];

$slug = strtolower(trim((string)($page['slug'] ?? '')));
if ($slug !== '' && isset($customPages[$slug])) {
    $targetTemplate = __DIR__ . '/' . $customPages[$slug];
    if (file_exists($targetTemplate)) {
        require $targetTemplate;
        return;
    }
}

require __DIR__ . '/header.php';
?>

<div class="max-w-5xl mx-auto px-6 py-16 lg:py-24">
    <article <?= empty($isPreview) ? 'data-view-endpoint="/api/view/page/' . (int)($page['id'] ?? 0) . '"' : '' ?>>
        <header class="mb-12">
            <h1 class="text-4xl md:text-5xl font-black tracking-tight text-white mb-4">
                <?= Security::e((string)($page['title'] ?? '')) ?>
            </h1>
            <div class="h-1.5 w-24 bg-primary rounded-full"></div>
        </header>

        <?php if (!empty($page['featured_image'])): ?>
            <div class="mb-10 rounded-2xl overflow-hidden shadow-2xl border border-white/10">
                <?= ImageProcessor::renderPicture(
                    (string)$page['featured_image'],
                    (string)($page['title'] ?? ''),
                    [
                        'class' => 'w-full h-auto block',
                        'loading' => 'eager',
                        'picture_class' => 'block w-full',
                    ]
                ) ?>
            </div>
        <?php endif; ?>

        <div class="glass-card rounded-3xl p-8 md:p-12 border border-white/10">
            <?php $renderedPageHtml = BlockCompiler::sanitizeHtml((string)($page['content_html'] ?? '')); ?>
            <?= \LightPress\Core\Seo::renderTocHtml($renderedPageHtml, 3, 'Nesta página') ?>
            <div class="si-prose max-w-none">
                <?= $renderedPageHtml ?>
            </div>
        </div>
    </article>
</div>

<?php require __DIR__ . '/footer.php'; ?>
