<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\Seo;

require __DIR__ . '/header.php';

$author = isset($author) && is_array($author) ? $author : [];
$posts = isset($posts) && is_array($posts) ? $posts : [];
$currentPage = (int)($currentPage ?? 1);
$totalPages = (int)($totalPages ?? 1);
$totalPosts = (int)($totalPosts ?? 0);

$authorName = (string)($author['name'] ?? 'Autor');
$authorUsername = (string)($author['username'] ?? '');
$authorSlugUrl = '/autor/' . rawurlencode($authorUsername) . '/';
$authorJobTitle = trim((string)($author['job_title'] ?? ''));
$authorBio = trim((string)($author['bio'] ?? ''));
$authorAvatar = trim((string)($author['avatar'] ?? ''));

$socials = [
    'X / Twitter' => trim((string)($author['social_x'] ?? '')),
    'LinkedIn' => trim((string)($author['social_linkedin'] ?? '')),
    'Instagram' => trim((string)($author['social_instagram'] ?? '')),
];
?>

<div class="flex flex-col gap-space-lg w-full">
    <!-- Breadcrumbs & Author Hero Card -->
    <header class="flex flex-col gap-space-md pb-space-md border-b border-subtle-border dark:border-[#2a303c]">
        <nav aria-label="Navegação Estrutural" class="flex items-center gap-space-xs font-label-meta text-label-meta text-secondary dark:text-secondary-fixed-dim">
            <a class="hover:text-racing-red-text dark:hover:text-racing-red-text-dark transition-colors flex items-center gap-1" href="/">
                <?= Icon::svg('home', '', 15) ?>
                Home
            </a>
            <?= Icon::svg('chevron_right', 'text-secondary-fixed-dim', 13) ?>
            <span class="text-secondary dark:text-secondary-fixed-dim">Autores</span>
            <?= Icon::svg('chevron_right', 'text-secondary-fixed-dim', 13) ?>
            <span class="text-carbon-black dark:text-pure-white font-semibold">
                <?= Security::e($authorName) ?>
            </span>
        </nav>

        <div class="bg-canvas-cream dark:bg-carbon-surface rounded-xl p-space-lg border border-subtle-border dark:border-[#2a303c] flex flex-col md:flex-row items-start md:items-center justify-between gap-space-md">
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-space-md">
                <div class="w-20 h-20 rounded-full overflow-hidden shrink-0 shadow-md bg-surface-container dark:bg-[#252b36] flex items-center justify-center font-bold text-carbon-black dark:text-pure-white text-2xl">
                    <?php if ($authorAvatar !== ''): ?>
                        <?= ImageProcessor::renderPicture($authorAvatar, $authorName, ['width' => 80, 'height' => 80, 'class' => 'w-full h-full object-cover', 'picture_class' => 'w-full h-full block']) ?>
                    <?php else: ?>
                        <span class="text-racing-red-text dark:text-racing-red-text-dark"><?= mb_strtoupper(mb_substr($authorName, 0, 1)) ?></span>
                    <?php endif; ?>
                </div>
                <div class="flex flex-col gap-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="font-display-hero text-headline-lg md:text-display-hero text-carbon-black dark:text-pure-white font-bold tracking-tight">
                            <?= Security::e($authorName) ?>
                        </h1>
                        <span title="Jornalista Verificado"><?= Icon::svg('verified', 'text-flag-green', 20) ?></span>
                    </div>
                    <?php if ($authorJobTitle !== ''): ?>
                        <p class="font-label-category text-label-category uppercase tracking-wider text-racing-red-text dark:text-racing-red-text-dark font-bold">
                            <?= Security::e($authorJobTitle) ?>
                        </p>
                    <?php endif; ?>
                    <p class="text-secondary dark:text-secondary-fixed-dim text-body-sm md:text-body-md max-w-2xl mt-1">
                        <?= Security::e($authorBio !== '' ? $authorBio : 'Jornalista e colunista editorial.') ?>
                    </p>
                    <?php
                        $validSocials = [];
                        foreach ($socials as $sLabel => $sUrl) {
                            $safe = $sUrl !== '' ? BlockCompiler::sanitizeUrl($sUrl) : '';
                            if ($safe !== '') {
                                $validSocials[$sLabel] = $safe;
                            }
                        }
                    ?>
                    <?php if (!empty($validSocials)): ?>
                        <div class="flex flex-wrap items-center gap-2 mt-2">
                            <?php foreach ($validSocials as $sLabel => $sUrl): ?>
                                <a href="<?= Security::e($sUrl) ?>" target="_blank" rel="noopener noreferrer me" class="px-3 py-1 rounded-full bg-pure-white dark:bg-[#252b36] border border-subtle-border dark:border-[#2a303c] text-label-meta font-label-meta text-carbon-black dark:text-pure-white hover:border-racing-red transition-colors">
                                    <?= Security::e($sLabel) ?> ↗
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="shrink-0">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-surface-container dark:bg-[#252b36] rounded-full text-label-category font-label-category text-carbon-black dark:text-pure-white uppercase border border-subtle-border dark:border-[#2a303c]">
                    <span class="w-2 h-2 rounded-full bg-racing-red"></span>
                    <span><?= number_format($totalPosts, 0, ',', '.') ?> <?= $totalPosts === 1 ? 'matéria' : 'matérias' ?></span>
                </span>
            </div>
        </div>
    </header>

    <!-- Author Articles Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-start">
        <section class="lg:col-span-8 flex flex-col gap-space-md">
            <div class="flex items-center justify-between">
                <h2 class="font-headline-lg text-headline-md text-carbon-black dark:text-pure-white font-bold">
                    <?= $currentPage > 1 ? "Página {$currentPage} • Matérias de {$authorName}" : "Publicações de " . Security::e($authorName) ?>
                </h2>
            </div>

            <?php if (empty($posts)): ?>
                <div class="bg-pure-white dark:bg-carbon-surface rounded-xl p-space-xl border border-subtle-border dark:border-[#2a303c] text-center">
                    <p class="font-headline-sm text-body-lg font-bold text-carbon-black dark:text-pure-white">Nenhuma matéria publicada por este autor até o momento.</p>
                </div>
            <?php else: ?>
                <div class="flex flex-col gap-space-md">
                    <?php foreach ($posts as $idx => $item):
                        $itemPubTs = !empty($item['published_at']) ? (strtotime((string)$item['published_at']) ?: time()) : time();
                        $itemCatSlug = trim((string)($item['category'] ?? 'geral'));
                    ?>
                        <article class="group bg-pure-white dark:bg-carbon-surface p-space-md rounded-xl shadow-xs border border-subtle-border dark:border-[#2a303c] hover:shadow-md transition-all flex flex-col sm:flex-row gap-space-md items-start">
                            <a href="/<?= Security::e((string)$item['slug']) ?>/" class="w-full sm:w-48 h-32 rounded-lg overflow-hidden shrink-0 relative bg-surface-container dark:bg-[#151920] block">
                                <?php if (!empty($item['featured_image'])):
                                    $cardImg = ImageProcessor::getResponsiveCardData((string)$item['featured_image'], (string)$item['title'], !empty($item['featured_media_id']) ? (string)$item['featured_media_id'] : null);
                                    $loadingAttr = ($idx === 0) ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
                                ?>
                                    <img class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                         src="<?= Security::e($cardImg['src']) ?>"<?= !empty($cardImg['srcset']) ? ' srcset="' . Security::e($cardImg['srcset']) . '" sizes="(max-width: 639px) 92vw, 192px"' : '' ?>
                                         alt="<?= Security::e($cardImg['alt']) ?>"
                                         title="<?= Security::e($cardImg['title']) ?>"
                                         width="192" height="128"
                                         decoding="async"
                                         <?= $loadingAttr ?>>
                                <?php else: ?>
                                    <div class="w-full h-full flex items-center justify-center text-secondary text-xs">Sem foto</div>
                                <?php endif; ?>
                            </a>
                            <div class="flex-1 flex flex-col gap-1.5">
                                <div class="flex items-center gap-2 text-label-meta font-label-meta text-secondary dark:text-secondary-fixed-dim">
                                    <span class="uppercase font-bold text-racing-red-text dark:text-racing-red-text-dark"><?= Security::e(Seo::resolveCategoryName($itemCatSlug)) ?></span>
                                    <span>•</span>
                                    <time datetime="<?= date('c', $itemPubTs) ?>"><?= date('d/m/Y', $itemPubTs) ?></time>
                                </div>
                                <h3 class="font-headline-md text-headline-sm text-carbon-black dark:text-pure-white group-hover:text-racing-red-text dark:group-hover:text-racing-red-text-dark transition-colors font-bold leading-snug">
                                    <a href="/<?= Security::e((string)$item['slug']) ?>/"><?= Security::e((string)$item['title']) ?></a>
                                </h3>
                                <?php if (!empty($item['summary'])): ?>
                                    <p class="text-body-sm text-secondary dark:text-secondary-fixed-dim line-clamp-2"><?= Security::e((string)$item['summary']) ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Paginação" class="flex items-center justify-between pt-space-md">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= $currentPage === 2 ? Security::e($authorSlugUrl) : Security::e($authorSlugUrl . 'page/' . ($currentPage - 1) . '/') ?>" class="px-space-md py-2 rounded-lg bg-surface-container dark:bg-[#252b36] text-carbon-black dark:text-pure-white font-label-category text-label-category uppercase">
                                &larr; Página Anterior
                            </a>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>

                        <span class="text-label-meta text-secondary dark:text-secondary-fixed-dim">
                            Página <?= $currentPage ?> de <?= $totalPages ?>
                        </span>

                        <?php if ($currentPage < $totalPages): ?>
                            <a href="<?= Security::e($authorSlugUrl . 'page/' . ($currentPage + 1) . '/') ?>" class="px-space-md py-2 rounded-lg bg-carbon-black hover:bg-racing-red text-pure-white font-label-category text-label-category uppercase">
                                Próxima Página &rarr;
                            </a>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <aside class="lg:col-span-4 flex flex-col gap-space-lg">
            <?php if (file_exists(__DIR__ . '/partials/partner-banners.php')) { require __DIR__ . '/partials/partner-banners.php'; } ?>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
