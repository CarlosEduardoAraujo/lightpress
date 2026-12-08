<?php
declare(strict_types=1);

use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;

require __DIR__ . '/header.php';

$category = isset($category) && is_array($category) ? $category : ['name' => 'Categoria', 'slug' => '', 'description' => ''];
$currentPage = max(1, (int)($currentPage ?? 1));

if (!empty($posts)) {
    ImageProcessor::preloadDescriptions(array_filter(array_column($posts, 'featured_image')));
}
?>

<div class="max-w-7xl mx-auto px-6 py-10 lg:py-20">
    <div class="mb-12">
        <span class="text-primary font-bold tracking-[0.2em] uppercase text-xs">Categoria</span>
        <h1 class="text-4xl lg:text-5xl font-black tracking-tighter mt-2 mb-4"><?= Security::e((string)$category['name']) ?></h1>
        <?php if (!empty($category['description'])): ?>
            <p class="text-muted text-lg max-w-2xl border-l-4 border-primary pl-6 py-1">
                <?= Security::e((string)$category['description']) ?>
            </p>
        <?php endif; ?>
    </div>

    <?php if (empty($posts)): ?>
        <div class="glass-card rounded-3xl p-12 text-center border border-white/10">
            <p class="text-muted text-lg">Nenhum artigo encontrado nesta categoria.</p>
            <a href="/blog/" class="inline-flex items-center gap-2 mt-6 bg-primary text-white px-6 py-3 rounded-xl font-bold hover:bg-red-700 transition-all">Voltar ao Blog</a>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-10">
            <?php foreach ($posts as $idx => $p):
                $pPubTs = !empty($p['published_at']) ? (strtotime((string)$p['published_at']) ?: time()) : time();
            ?>
                <article class="glass-card rounded-3xl overflow-hidden border border-white/10 flex flex-col group">
                    <a href="/<?= Security::e((string)$p['slug']) ?>/" class="aspect-video w-full overflow-hidden bg-surface block">
                        <?php if (!empty($p['featured_image'])):
                            $cardImg = ImageProcessor::getResponsiveCardData((string)$p['featured_image'], (string)$p['title'], !empty($p['featured_media_id']) ? (string)$p['featured_media_id'] : null);
                            $loadingAttr = ($idx === 0) ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
                        ?>
                            <img src="<?= Security::e($cardImg['src']) ?>"<?= !empty($cardImg['srcset']) ? ' srcset="' . Security::e($cardImg['srcset']) . '" sizes="' . Security::e($cardImg['sizes']) . '"' : '' ?> width="640" height="360" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" alt="<?= Security::e($cardImg['alt']) ?>" title="<?= Security::e($cardImg['title']) ?>" <?= $loadingAttr ?>>
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center bg-gradient-to-br from-primary/15 to-black">
                                <?= Icon::svg('article', 'w-10 h-10 text-primary/40', 40) ?>
                            </div>
                        <?php endif; ?>
                    </a>
                    <div class="p-6 flex flex-col gap-3 flex-grow">
                        <span class="text-primary text-[10px] font-bold uppercase tracking-widest"><?= Security::e((string)$category['name']) ?></span>
                        <h2 class="text-xl font-bold leading-tight text-white group-hover:text-primary transition-colors">
                            <a href="/<?= Security::e((string)$p['slug']) ?>/"><?= Security::e((string)$p['title']) ?></a>
                        </h2>
                        <p class="text-muted text-sm line-clamp-3 leading-relaxed">
                            <?= Security::e(mb_strimwidth((string)($p['summary'] ?? ''), 0, 140, '...')) ?>
                        </p>
                        <div class="mt-auto pt-4 border-t border-white/5 text-xs text-white/50">
                            Por <?= Security::e((string)($p['author_name'] ?? 'Equipe')) ?> &bull; <time datetime="<?= date('c', $pPubTs) ?>"><?= date('d/m/Y', $pPubTs) ?></time>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($totalPages) && $totalPages > 1): ?>
            <div class="flex justify-center items-center gap-4 mt-12">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= ($currentPage === 2) ? '/categoria/' . Security::e(rawurlencode((string)$category['slug'])) . '/' : '/categoria/' . Security::e(rawurlencode((string)$category['slug'])) . '/page/' . (int)($currentPage - 1) . '/' ?>" class="glass-card px-5 py-2.5 rounded-xl text-sm font-bold text-white hover:border-primary/50 transition-all">
                        &larr; Anterior
                    </a>
                <?php endif; ?>
                <span class="text-sm font-bold text-muted">Página <?= (int)$currentPage ?> de <?= (int)$totalPages ?></span>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="/categoria/<?= Security::e(rawurlencode((string)$category['slug'])) ?>/page/<?= (int)($currentPage + 1) ?>/" class="glass-card px-5 py-2.5 rounded-xl text-sm font-bold text-white hover:border-primary/50 transition-all">
                        Próxima &rarr;
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/footer.php'; ?>
