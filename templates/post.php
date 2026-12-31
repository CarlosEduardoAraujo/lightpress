<?php
declare(strict_types=1);
use LightPress\Core\ImageProcessor;
use LightPress\Core\PostService;
use LightPress\Core\Security;
use LightPress\Core\Icon;
use LightPress\Core\Seo;

require __DIR__ . '/header.php';

$post = isset($post) && is_array($post) ? $post : [];

// Formatador de data por extenso em português
$ptMonths = [
    1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
    5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
    9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro'
];
$formatPtFullDate = function(?string $dateStr) use ($ptMonths, $config): string {
    if (empty($dateStr)) return date('d/m/Y');
    try {
        $tz = new \DateTimeZone($config['app']['display_timezone'] ?? 'America/Sao_Paulo');
        $dt = new \DateTime($dateStr, new \DateTimeZone('UTC'));
        $dt->setTimezone($tz);
        $d = (int)$dt->format('j');
        $m = $ptMonths[(int)$dt->format('n')] ?? $dt->format('m');
        $y = (int)$dt->format('Y');
        $h = $dt->format('H:i');
        return sprintf('%02d de %s de %d às %s', $d, $m, $y, $h);
    } catch (\Throwable) {
        $t = strtotime($dateStr) ?: time();
        $d = date('j', $t);
        $m = $ptMonths[(int)date('n', $t)] ?? date('m', $t);
        $y = date('Y', $t);
        $h = date('H:i', $t);
        return sprintf('%02d de %s de %d às %s', $d, $m, $y, $h);
    }
};

$canonicalBase = rtrim($config['app']['canonical_origin'] ?? 'https://www.speedracing.com.br', '/');
$postUrl = $canonicalBase . '/' . rawurlencode($post['slug']) . '/';
$postTitleEncoded = rawurlencode($post['title']);
$postUrlEncoded = rawurlencode($postUrl);

// Tags
$tagsList = !empty($post['tags']) ? array_filter(array_map('trim', explode(',', $post['tags']))) : [];
$postCategorySlug = trim((string)($post['category'] ?? 'geral'));
$postCategoryLabel = Seo::resolveCategoryName($postCategorySlug);
$primarySubtopic = !empty($tagsList[0]) ? $tagsList[0] : $postCategoryLabel;
$authorUsername = trim((string)($post['author_username'] ?? ''));
$authorUrl = $authorUsername !== '' ? '/autor/' . rawurlencode($authorUsername) . '/' : '';
$pubTs = !empty($post['published_at']) ? strtotime((string)$post['published_at']) : false;
$modTs = !empty($post['updated_at']) ? strtotime((string)$post['updated_at']) : false;
$showUpdatedBadge = ($pubTs !== false && $modTs !== false && ($modTs - $pubTs) > 300);
$takeaways = PostService::parseKeyTakeaways($post['key_takeaways'] ?? null);
$authorSocialUrls = Seo::collectSocialUrls($post, 'author_social_');
?>

<div class="flex flex-col w-full">
    <!-- Breadcrumbs & Live Pill Strip -->
    <nav aria-label="Navegação Estrutural" class="flex flex-wrap items-center justify-between gap-space-sm pb-space-md">
        <div class="flex items-center gap-space-xs font-label-meta text-label-meta text-secondary dark:text-secondary-fixed-dim">
            <a class="hover:text-racing-red-text dark:hover:text-racing-red-text-dark transition-colors flex items-center gap-1" href="/">
                <?= Icon::svg('home', '', 15) ?>
                Home
            </a>
            <?= Icon::svg('chevron_right', 'text-secondary-fixed-dim', 13) ?>
            <a class="hover:text-racing-red-text dark:hover:text-racing-red-text-dark transition-colors" href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/">
                <?= Security::e($postCategoryLabel) ?>
            </a>
            <?= Icon::svg('chevron_right', 'text-secondary-fixed-dim', 13) ?>
            <span class="text-carbon-black dark:text-pure-white font-semibold truncate max-w-[200px] sm:max-w-xs md:max-w-md">
                <?= Security::e((string)($post['title'] ?? '')) ?>
            </span>
        </div>
        <div class="inline-flex items-center gap-2 px-space-sm py-1 bg-surface-container dark:bg-carbon-surface rounded-full text-label-category font-label-category text-carbon-black dark:text-pure-white uppercase border border-subtle-border dark:border-[#2a303c]">
            <span class="w-2 h-2 rounded-full bg-racing-red animate-pulse"></span>
            <span>SpeedRacing Paddock • F1 &amp; Velocidade</span>
        </div>
    </nav>

    <!-- Main Editorial Grid: 8 Cols Article / 4 Cols Trackside Sidebar -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter items-start">
        
        <!-- Left Column (Article Core - 8 Cols) -->
        <article class="lg:col-span-8 flex flex-col gap-space-lg" <?= empty($isPreview) ? 'data-view-endpoint="/api/view/' . (int)$post['id'] . '"' : '' ?>>
            
            <!-- 1. Header Section -->
            <header class="flex flex-col gap-space-sm">
                <div class="flex items-center gap-space-xs flex-wrap">
                    <a href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/" class="bg-carbon-black text-pure-white text-label-category font-label-category px-space-sm py-1 uppercase rounded-sm hover:bg-racing-red transition-colors">
                        <?= Security::e($postCategoryLabel) ?>
                    </a>
                    <span class="bg-surface-container dark:bg-carbon-surface text-racing-red-text dark:text-racing-red-text-dark text-label-category font-label-category px-space-sm py-1 uppercase rounded-sm font-bold border border-subtle-border dark:border-[#2a303c]">
                        <?= Security::e($primarySubtopic) ?>
                    </span>
                    <span class="bg-surface-container-high dark:bg-[#252b36] text-on-surface-variant dark:text-secondary-fixed text-label-category font-label-category px-space-sm py-1 uppercase rounded-sm flex items-center gap-1">
                        <?= Icon::svg('military_tech', 'text-on-surface-variant dark:text-secondary-fixed', 13) ?>
                        Temporada <?= date('Y') ?>
                    </span>
                </div>

                <!-- Título H1 -->
                <h1 class="font-display-hero text-headline-lg md:text-display-hero text-carbon-black dark:text-pure-white leading-[1.12] tracking-tight font-bold">
                    <?= Security::e($post['title']) ?>
                </h1>

                <!-- Resumo / Subtítulo / Lead -->
                <?php if (!empty($post['summary'])): ?>
                    <p class="font-body-lg text-body-lg text-secondary dark:text-secondary-fixed-dim leading-relaxed">
                        <?= Security::e($post['summary']) ?>
                    </p>
                <?php endif; ?>

                <!-- Byline, Publication Time & Social Sharing Deck -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md py-space-sm mt-space-xs bg-canvas-cream dark:bg-carbon-surface p-space-sm rounded-lg border border-subtle-border dark:border-[#2a303c]">
                    <div class="flex items-center gap-space-sm">
                        <div class="relative w-11 h-11 rounded-full overflow-hidden shrink-0 shadow-sm bg-surface-container dark:bg-[#252b36] flex items-center justify-center font-bold text-carbon-black dark:text-pure-white">
                            <?php if (!empty($post['author_avatar'])): ?>
                                <?= ImageProcessor::renderPicture($post['author_avatar'], (string)($post['author_name'] ?? 'Autor'), ['width' => 44, 'height' => 44, 'class' => 'w-full h-full object-cover', 'picture_class' => 'w-full h-full block']) ?>
                            <?php else: ?>
                                <span class="text-racing-red-text dark:text-racing-red-text-dark font-headline-sm"><?= mb_strtoupper(mb_substr($post['author_name'] ?? 'S', 0, 1)) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col">
                            <div class="flex items-center gap-1 flex-wrap">
                                <?php if ($authorUrl !== ''): ?>
                                    <a href="<?= Security::e($authorUrl) ?>" class="font-headline-sm text-body-md font-bold text-carbon-black dark:text-pure-white hover:text-racing-red-text dark:hover:text-racing-red-text-dark transition-colors">
                                        <?= Security::e($post['author_name'] ?? 'Redação SpeedRacing') ?>
                                    </a>
                                <?php else: ?>
                                    <span class="font-headline-sm text-body-md font-bold text-carbon-black dark:text-pure-white">
                                        <?= Security::e($post['author_name'] ?? 'Redação SpeedRacing') ?>
                                    </span>
                                <?php endif; ?>
                                <span title="Jornalista Verificado SpeedRacing"><?= Icon::svg('verified', 'text-flag-green', 15) ?></span>
                                <?php if (!empty($post['author_job_title'])): ?>
                                    <span class="text-label-meta text-secondary dark:text-secondary-fixed-dim">• <?= Security::e((string)$post['author_job_title']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-label-meta font-label-meta text-secondary dark:text-secondary-fixed-dim">
                                <time datetime="<?= date('c', $pubTs ?: time()) ?>">Publicado em <?= $formatPtFullDate($post['published_at'] ?? null) ?></time>
                                <?php if ($showUpdatedBadge): ?>
                                    <span>•</span>
                                    <time datetime="<?= date('c', $modTs ?: time()) ?>" class="font-semibold text-carbon-black dark:text-pure-white">Atualizado em <?= $formatPtFullDate($post['updated_at'] ?? null) ?></time>
                                <?php endif; ?>
                                <span>•</span>
                                <span class="flex items-center gap-1 text-carbon-black dark:text-pure-white">
                                    <?= Icon::svg('schedule', 'text-carbon-black dark:text-pure-white', 14) ?> <?= (int)($readingTime ?? 3) ?> min de leitura
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Social Action Ribbon (Botões de Compartilhamento Leves) -->
                    <div class="flex items-center gap-1 shrink-0">
                        <a href="https://twitter.com/intent/tweet?text=<?= $postTitleEncoded ?>&url=<?= $postUrlEncoded ?>" target="_blank" rel="noopener noreferrer" class="w-8 h-8 rounded-lg bg-surface-container dark:bg-[#252b36] hover:bg-surface-container-high dark:hover:bg-[#2f3744] text-carbon-black dark:text-pure-white flex items-center justify-center transition-colors border border-subtle-border dark:border-[#2a303c]" title="Compartilhar no X">
                            <span class="font-headline-sm text-[12px] font-bold">𝕏</span>
                        </a>
                        <a href="https://api.whatsapp.com/send?text=<?= $postTitleEncoded ?>%20-%20<?= $postUrlEncoded ?>" target="_blank" rel="noopener noreferrer" class="w-8 h-8 rounded-lg bg-surface-container dark:bg-[#252b36] hover:bg-surface-container-high dark:hover:bg-[#2f3744] text-flag-green flex items-center justify-center transition-colors border border-subtle-border dark:border-[#2a303c]" title="Compartilhar no WhatsApp">
                            <?= Icon::svg('chat', 'text-flag-green', 18) ?>
                        </a>
                        <a href="https://t.me/share/url?url=<?= $postUrlEncoded ?>&text=<?= $postTitleEncoded ?>" target="_blank" rel="noopener noreferrer" class="w-8 h-8 rounded-lg bg-surface-container dark:bg-[#252b36] hover:bg-surface-container-high dark:hover:bg-[#2f3744] text-racing-red-text dark:text-racing-red-text-dark flex items-center justify-center transition-colors border border-subtle-border dark:border-[#2a303c]" title="Compartilhar no Telegram">
                            <?= Icon::svg('send', 'text-racing-red-text dark:text-racing-red-text-dark', 18) ?>
                        </a>
                        <button type="button" class="w-8 h-8 rounded-lg bg-surface-container dark:bg-[#252b36] hover:bg-surface-container-high dark:hover:bg-[#2f3744] text-carbon-black dark:text-pure-white flex items-center justify-center transition-colors border border-subtle-border dark:border-[#2a303c]" id="copy-btn" data-copy-url="<?= Security::e($postUrl) ?>" title="Copiar link da matéria">
                            <span id="copy-icon"><?= Icon::svg('link', 'text-carbon-black dark:text-pure-white', 18) ?></span>
                        </button>
                    </div>
                </div>
            </header>

            <!-- 2. Feature Hero Image Block -->
            <?php if (!empty($post['featured_image'])): ?>
                <?php 
                    $heroImageDesc = ImageProcessor::getImageDescription($post['featured_image'], null, $post['featured_media_id'] ?? null);
                    $heroAltAttr = !empty($heroImageDesc) ? Security::e($heroImageDesc) : '';
                    $heroTitleAttr = !empty($heroImageDesc) ? ' title="' . Security::e($heroImageDesc) . '"' : '';
                ?>
                <figure class="-mx-margin-mobile sm:mx-0 my-space-xs">
                    <div class="relative w-full aspect-[16/9] sm:rounded-xl overflow-hidden shadow-md group bg-carbon-black border border-subtle-border dark:border-[#2a303c]">
                        <?= ImageProcessor::renderPicture(
                            $post['featured_image'],
                            $heroImageDesc,
                            [
                                'class' => 'w-full h-full object-cover transition-transform duration-500 group-hover:scale-[1.01]',
                                'title' => !empty($heroImageDesc) ? $heroImageDesc : null,
                                'width' => 1280,
                                'height' => 720,
                                'loading' => 'eager',
                                'fetchpriority' => 'high',
                                'decoding' => 'async',
                                'picture_class' => 'w-full h-full block',
                            ],
                            $post['featured_media_id'] ?? null
                        ) ?>
                        <div class="absolute top-space-sm left-space-sm bg-carbon-black/85 backdrop-blur-md px-2.5 py-1 rounded text-label-category font-data-telemetry text-pure-white flex items-center gap-1.5 shadow-sm">
                            <span class="w-2 h-2 rounded-full bg-flag-green"></span>
                            <span>SPEEDRACING • <?= Security::e(strtoupper((string)($post['category'] ?? ''))) ?></span>
                        </div>
                    </div>
                </figure>
            <?php endif; ?>

            <?php if (!empty($takeaways)): ?>
                <aside class="lp-key-takeaways" aria-label="Em resumo">
                    <h2>O que você precisa saber</h2>
                    <ul>
                        <?php foreach ($takeaways as $tkItem): ?>
                            <li><?= Security::e($tkItem) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </aside>
            <?php endif; ?>

            <!-- 3. Main Narrative Body (HTML Compilado & Sanitizado) -->
            <?php $renderedPostHtml = \LightPress\Core\BlockCompiler::ensureHeadingAnchors((string)($post['content_html'] ?? '')); ?>
            <?= Seo::renderTocHtml($renderedPostHtml, 4) ?>
            <section class="article-body article-body-post flex flex-col gap-space-md">
                <?= $renderedPostHtml ?>
            </section>

            <!-- 4. Tópicos Relacionados (badges sem link /tag/ para preservar crawl budget) -->
            <?php if (!empty($tagsList)): ?>
                <div class="flex items-center gap-space-xs flex-wrap py-space-md border-t border-b border-subtle-border dark:border-[#2a303c]">
                    <span class="font-label-category text-label-category text-secondary dark:text-secondary-fixed uppercase">Tópicos:</span>
                    <?php foreach ($tagsList as $tItem): ?>
                        <span class="px-space-sm py-1 bg-surface-container dark:bg-carbon-surface rounded text-label-meta font-label-meta text-carbon-black dark:text-pure-white border border-subtle-border dark:border-[#2a303c]">
                            #<?= Security::e($tItem) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- 5. Author Profile Dossier Box -->
            <aside class="p-space-lg bg-canvas-cream dark:bg-carbon-surface rounded-xl shadow-xs border border-subtle-border dark:border-[#2a303c] flex flex-col sm:flex-row items-start sm:items-center gap-space-md">
                <div class="flex items-center gap-space-md">
                    <div class="w-16 h-16 rounded-full overflow-hidden shrink-0 shadow-md bg-surface-container dark:bg-[#252b36] flex items-center justify-center font-bold text-carbon-black dark:text-pure-white text-xl">
                        <?php if (!empty($post['author_avatar'])): ?>
                            <?= ImageProcessor::renderPicture($post['author_avatar'], (string)($post['author_name'] ?? 'Autor'), ['width' => 64, 'height' => 64, 'class' => 'w-full h-full object-cover', 'picture_class' => 'w-full h-full block']) ?>
                        <?php else: ?>
                            <span class="text-racing-red-text dark:text-racing-red-text-dark"><?= mb_strtoupper(mb_substr($post['author_name'] ?? 'S', 0, 1)) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-col">
                        <div class="flex items-center gap-2 flex-wrap">
                            <?php if ($authorUrl !== ''): ?>
                                <h2 class="font-headline-sm text-headline-sm text-carbon-black dark:text-pure-white font-bold">
                                    <a href="<?= Security::e($authorUrl) ?>" class="hover:text-racing-red-text dark:hover:text-racing-red-text-dark transition-colors">
                                        <?= Security::e($post['author_name'] ?? 'Redação SpeedRacing') ?>
                                    </a>
                                </h2>
                            <?php else: ?>
                                <h2 class="font-headline-sm text-headline-sm text-carbon-black dark:text-pure-white font-bold">
                                    <?= Security::e($post['author_name'] ?? 'Redação SpeedRacing') ?>
                                </h2>
                            <?php endif; ?>
                            <span class="px-1.5 py-0.5 bg-carbon-black dark:bg-[#252b36] text-pure-white text-[10px] font-label-category rounded uppercase">
                                <?= !empty($post['author_job_title']) ? Security::e((string)$post['author_job_title']) : 'Redação Oficial' ?>
                            </span>
                        </div>
                        <p class="font-body-sm text-body-sm text-secondary dark:text-secondary-fixed-dim mt-1 max-w-xl">
                            <?= Security::e($post['author_bio'] ?? 'Cobertura técnica in loco, telemetria de precisão e bastidores do automobilismo mundial pelo SpeedRacing desde 2002.') ?>
                        </p>
                        <?php if ($authorUrl !== '' || !empty($authorSocialUrls)): ?>
                            <div class="flex flex-wrap items-center gap-3 mt-2 text-label-meta font-label-meta">
                                <?php if ($authorUrl !== ''): ?>
                                    <a href="<?= Security::e($authorUrl) ?>" class="text-racing-red-text dark:text-racing-red-text-dark font-semibold hover:underline">Ver todos os artigos &rarr;</a>
                                <?php endif; ?>
                                <?php foreach ($authorSocialUrls as $sUrl):
                                    $label = str_contains($sUrl, 'linkedin.com') ? 'LinkedIn' : (str_contains($sUrl, 'instagram.com') ? 'Instagram' : 'X');
                                ?>
                                    <a href="<?= Security::e($sUrl) ?>" target="_blank" rel="noopener noreferrer me" class="text-secondary dark:text-secondary-fixed-dim hover:text-racing-red-text dark:hover:text-racing-red-text-dark underline"><?= Security::e($label) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </article>

        <!-- Right Column (Trackside Technical Sidebar - 4 Cols) -->
        <aside class="lg:col-span-4 flex flex-col gap-space-lg">
            
            <!-- Banners Parceiros Oficiais (Substitui Paddock Radar) -->
            <?php
            $affiliateCategorySlug = $postCategorySlug;
            require __DIR__ . '/partials/partner-banners.php';
            ?>

            <!-- Banner Parceiro 2 (Substitui Mundial de Construtores) -->
            <div class="rounded-xl overflow-hidden border border-subtle-border dark:border-[#2a303c] bg-pure-white dark:bg-carbon-surface shadow-xs p-space-sm flex flex-col items-center">
                <div class="w-full flex items-center justify-between pb-2 px-1 text-[10px] font-label-category uppercase tracking-widest text-secondary dark:text-secondary-fixed-dim">
                    <span>Publicidade</span>
                    <span class="text-racing-red-text dark:text-racing-red-text-dark font-bold">Parceiro Oficial</span>
                </div>
                <div class="w-full aspect-[300/250] bg-surface-container-low dark:bg-[#151920] rounded-lg border border-dashed border-subtle-border dark:border-[#2a303c] flex flex-col items-center justify-center p-4 text-center group hover:border-racing-red transition-colors">
                    <?= Icon::svg('verified', 'text-racing-red-text dark:text-racing-red-text-dark mb-2 group-hover:scale-110 transition-transform', 42) ?>
                    <span class="font-headline-sm text-body-md font-bold text-carbon-black dark:text-pure-white">Espaço Parceiro SpeedRacing</span>
                    <span class="text-label-meta text-[11px] text-secondary dark:text-secondary-fixed-dim mt-1">300x250 • Banner Publicitário</span>
                    <a href="/contato/" class="mt-3 px-space-md py-1.5 rounded bg-racing-red hover:bg-tertiary text-pure-white font-label-category text-[11px] uppercase font-bold transition-colors shadow-xs">
                        Anuncie Aqui
                    </a>
                </div>
            </div>

            <!-- Widget 3: Matérias Relacionadas do Banco de Dados -->
            <?php if (!empty($relatedPosts)): ?>
                <div class="bg-pure-white dark:bg-carbon-surface rounded-xl p-space-md shadow-xs border border-subtle-border dark:border-[#2a303c] flex flex-col gap-space-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <?= Icon::svg('recommend', 'text-racing-red-text dark:text-racing-red-text-dark', 20) ?>
                            <h2 class="font-headline-sm text-headline-sm text-carbon-black dark:text-pure-white font-bold">Notícias Relacionadas</h2>
                        </div>
                        <?= Icon::svg('trending_up', 'text-secondary dark:text-secondary-fixed-dim', 18) ?>
                    </div>
                    <div class="flex flex-col gap-space-sm mt-1">
                        <?php foreach (array_slice($relatedPosts, 0, 4) as $rel):
                            $relPubTs = !empty($rel['published_at']) ? (strtotime((string)$rel['published_at']) ?: time()) : time();
                        ?>
                            <a class="group flex gap-space-sm items-start p-space-xs rounded-lg hover:bg-canvas-cream dark:hover:bg-[#252b36] transition-colors border border-transparent hover:border-subtle-border dark:hover:border-[#2a303c]" href="/<?= Security::e($rel['slug']) ?>/">
                                <div class="w-20 h-20 rounded-md overflow-hidden shrink-0 shadow-xs relative bg-surface-container dark:bg-[#151920]">
                                    <?php if (!empty($rel['featured_image'])):
                                        $relCardImg = ImageProcessor::getResponsiveCardData((string)$rel['featured_image'], (string)$rel['title'], !empty($rel['featured_media_id']) ? (string)$rel['featured_media_id'] : null);
                                    ?>
                                        <figure class="w-full h-full m-0 p-0 overflow-hidden">
                                            <img alt="<?= Security::e($relCardImg['alt']) ?>" title="<?= Security::e($relCardImg['title']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" src="<?= Security::e($relCardImg['src']) ?>"<?= !empty($relCardImg['srcset']) ? ' srcset="' . Security::e($relCardImg['srcset']) . '" sizes="' . Security::e($relCardImg['sizes']) . '"' : '' ?> width="80" height="80" loading="lazy">
                                        </figure>
                                    <?php else: ?>
                                        <div class="w-full h-full flex items-center justify-center text-[10px] text-secondary">Sem foto</div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col gap-1 min-w-0 flex-1">
                                    <span class="text-[10px] font-label-category uppercase text-racing-red-text dark:text-racing-red-text-dark font-bold">
                                        <?= Security::e(Seo::resolveCategoryName((string)($rel['category'] ?? 'geral'))) ?>
                                    </span>
                                    <h3 class="font-headline-sm text-body-sm font-semibold text-carbon-black dark:text-pure-white group-hover:text-racing-red-text dark:group-hover:text-racing-red-text-dark line-clamp-2 transition-colors leading-snug">
                                        <?= Security::e($rel['title']) ?>
                                    </h3>
                                    <span class="text-[11px] font-label-meta text-secondary dark:text-secondary-fixed-dim">
                                        <time datetime="<?= date('c', $relPubTs) ?>"><?= date('d/m/Y', $relPubTs) ?></time>
                                    </span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- CANAL OFICIAL WHATSAPP -->
            <div id="newsletter" class="bg-carbon-black text-pure-white rounded-xl p-space-lg shadow-md relative overflow-hidden flex flex-col gap-space-sm border border-subtle-border/30 dark:border-[#2a303c]">
                <div class="w-24 h-24 rounded-full bg-racing-red/20 blur-2xl absolute -top-8 -right-8 pointer-events-none"></div>
                <div class="flex items-center gap-2">
                    <?= Icon::svg('chat', 'text-flag-green', 24) ?>
                    <span class="font-label-category text-label-category uppercase tracking-wider text-pure-white font-bold">Canal Oficial</span>
                </div>
                <h2 class="font-headline-sm text-headline-sm text-pure-white leading-tight font-bold">
                    Receba notícias e resultados direto no WhatsApp
                </h2>
                <p class="font-body-sm text-body-sm text-surface-container">
                    Siga o canal oficial do SpeedRacing para acompanhar bastidores, classificações e matérias em tempo real.
                </p>
                <a href="https://whatsapp.com/channel/0029VbDiks83GJP7Lbzm2d3c"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="w-full py-2.5 px-3 bg-whatsapp-green hover:opacity-90 text-pure-white font-label-category text-label-category uppercase font-bold rounded-lg transition-opacity flex items-center justify-center gap-2 shadow-sm mt-1">
                    <span>Entrar no Canal do WhatsApp</span>
                    <?= Icon::svg('open_in_new', 'text-pure-white', 16) ?>
                </a>
                <span class="text-[10px] font-label-meta text-surface-container-high/60 text-center">
                    Sem spam. Seu número permanece oculto para todos.
                </span>
            </div>

        </aside>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
