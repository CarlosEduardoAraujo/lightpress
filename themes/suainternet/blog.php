<?php
declare(strict_types=1);

use LightPress\Core\Database;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\ObjectCache;
use LightPress\Core\Security;
use LightPress\Core\Seo;
use LightPress\Core\ThemeManager;

require __DIR__ . '/header.php';

$brandName = (string)ThemeManager::option('brand_name', $config['app']['name'] ?? 'SuaInternet.COM');
$activeCategories = ObjectCache::remember('suainternet_blog_categories', 3600, static function (): array {
    try {
        $nowUtc = gmdate('Y-m-d H:i:s');
        return Database::fetchAll(
            "SELECT c.slug, c.name
             FROM categories c
             WHERE c.is_active = 1
               AND EXISTS (
                   SELECT 1 FROM posts p
                   WHERE p.category = c.slug AND p.status = 'published' AND p.published_at <= ?
               )
             ORDER BY c.name ASC",
            [$nowUtc]
        );
    } catch (\Throwable) {
        return [];
    }
}, 'categories');

$currentPage = max(1, (int)($currentPage ?? 1));
$isFirstPage = ($currentPage === 1);
$featuredPost = ($isFirstPage && !empty($posts)) ? $posts[0] : null;
$gridPosts = ($isFirstPage && !empty($posts)) ? array_slice($posts, 1) : ($posts ?? []);

if (!empty($posts)) {
    ImageProcessor::preloadDescriptions(array_filter(array_column($posts, 'featured_image')));
}
?>

<div class="max-w-7xl mx-auto px-6 py-10 lg:py-20">
    <div class="mb-12">
        <h1 class="text-4xl lg:text-5xl font-black tracking-tighter mb-4"><?= Security::e($brandName) ?> - News</h1>
        <p class="text-muted text-lg max-w-2xl border-l-4 border-primary pl-6 py-1">
            As últimas novidades do mundo da tecnologia, inovação e o futuro digital.
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
        <div class="lg:col-span-8 flex flex-col gap-12">
            <?php if ($featuredPost !== null): ?>
                <a href="/<?= Security::e((string)$featuredPost['slug']) ?>/" class="group cursor-pointer block">
                    <div class="relative overflow-hidden rounded-2xl aspect-[21/9] mb-8 shadow-2xl bg-surface">
                        <?php if (!empty($featuredPost['featured_image'])): ?>
                            <?= ImageProcessor::renderPicture(
                                (string)$featuredPost['featured_image'],
                                (string)$featuredPost['title'],
                                [
                                    'class' => 'absolute inset-0 w-full h-full object-cover transition-transform duration-700 group-hover:scale-105',
                                    'width' => 1200,
                                    'height' => 514,
                                    'loading' => 'eager',
                                    'fetchpriority' => 'high',
                                    'picture_class' => 'absolute inset-0 w-full h-full block',
                                ],
                                !empty($featuredPost['featured_media_id']) ? (string)$featuredPost['featured_media_id'] : null
                            ) ?>
                        <?php else: ?>
                            <div class="absolute inset-0 bg-gradient-to-br from-primary/20 to-black flex items-center justify-center">
                                <?= Icon::svg('article', 'w-14 h-14 text-primary/40', 56) ?>
                            </div>
                        <?php endif; ?>
                        <div class="absolute inset-0 bg-gradient-to-t from-background via-transparent to-transparent opacity-90"></div>
                        <div class="absolute bottom-8 left-8 right-8">
                            <span class="bg-primary text-white text-[10px] font-bold px-4 py-1.5 rounded-full mb-4 inline-block uppercase tracking-[0.2em]">Destaque</span>
                            <h2 class="text-white text-3xl md:text-4xl font-black leading-tight mb-4 group-hover:text-primary transition-colors"><?= Security::e((string)$featuredPost['title']) ?></h2>
                            <?php if (!empty($featuredPost['summary'])): ?>
                                <div class="text-gray-300 line-clamp-2 text-base max-w-2xl"><?= Security::e((string)$featuredPost['summary']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>

                <div class="h-px bg-white/5 w-full"></div>
            <?php endif; ?>

            <?php if (empty($posts)): ?>
                <p class="text-muted">Nenhum post encontrado.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
                    <?php foreach ($gridPosts as $idx => $p):
                        $pPubTs = !empty($p['published_at']) ? (strtotime((string)$p['published_at']) ?: time()) : time();
                        $pCatSlug = trim((string)($p['category'] ?? ''));
                    ?>
                        <article class="group flex flex-col gap-5">
                            <a href="/<?= Security::e((string)$p['slug']) ?>/" class="aspect-video w-full rounded-2xl overflow-hidden shadow-lg bg-surface block">
                                <?php if (!empty($p['featured_image'])):
                                    $cardImg = ImageProcessor::getResponsiveCardData((string)$p['featured_image'], (string)$p['title'], !empty($p['featured_media_id']) ? (string)$p['featured_media_id'] : null);
                                    $loadingAttr = (!$isFirstPage && $idx === 0) ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
                                ?>
                                    <img src="<?= Security::e($cardImg['src']) ?>"<?= !empty($cardImg['srcset']) ? ' srcset="' . Security::e($cardImg['srcset']) . '" sizes="' . Security::e($cardImg['sizes']) . '"' : '' ?> width="640" height="360" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" alt="<?= Security::e($cardImg['alt']) ?>" title="<?= Security::e($cardImg['title']) ?>" <?= $loadingAttr ?>>
                                <?php else: ?>
                                    <div class="w-full h-full bg-gradient-to-br from-primary/15 to-black flex items-center justify-center">
                                        <?= Icon::svg('article', 'w-12 h-12 text-primary/40', 48) ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                            <div class="space-y-3">
                                <?php if ($pCatSlug !== ''): ?>
                                    <a href="/categoria/<?= Security::e(rawurlencode($pCatSlug)) ?>/" class="text-primary text-[10px] font-bold uppercase tracking-widest inline-block"><?= Security::e(Seo::resolveCategoryName($pCatSlug)) ?></a>
                                <?php endif; ?>
                                <h2 class="text-2xl font-bold leading-tight group-hover:text-primary transition-colors">
                                    <a href="/<?= Security::e((string)$p['slug']) ?>/"><?= Security::e((string)$p['title']) ?></a>
                                </h2>
                                <div class="text-muted text-sm line-clamp-3 leading-relaxed">
                                    <?= Security::e(mb_strimwidth((string)($p['summary'] ?? ''), 0, 150, '...')) ?>
                                </div>
                                <div class="text-xs text-white/50">
                                    Por <?= Security::e((string)($p['author_name'] ?? 'Equipe')) ?> &bull; <time datetime="<?= date('c', $pPubTs) ?>"><?= date('d/m/Y', $pPubTs) ?></time>
                                </div>
                                <a href="/<?= Security::e((string)$p['slug']) ?>/" class="text-white font-bold text-sm flex items-center gap-2 group-hover:text-primary transition-all">
                                    Ler Mais <?= Icon::svg('arrow_forward', 'w-4 h-4', 16) ?>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($totalPages) && $totalPages > 1): ?>
                    <div class="flex justify-center items-center gap-4 pt-6 border-t border-white/5">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= ($currentPage === 2) ? '/blog/' : '/blog/page/' . (int)($currentPage - 1) . '/' ?>" class="glass-card px-5 py-2.5 rounded-xl text-sm font-bold text-white hover:border-primary/50 transition-all">
                                &larr; Anterior
                            </a>
                        <?php endif; ?>
                        <span class="text-sm font-bold text-muted">Página <?= (int)$currentPage ?> de <?= (int)$totalPages ?></span>
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="/blog/page/<?= (int)($currentPage + 1) ?>/" class="glass-card px-5 py-2.5 rounded-xl text-sm font-bold text-white hover:border-primary/50 transition-all">
                                Próxima &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <aside class="lg:col-span-4 flex flex-col gap-10">
            <div class="bg-surface border border-white/5 p-8 rounded-3xl shadow-xl">
                <h2 class="text-xl font-bold mb-8 flex items-center gap-3">
                    <span class="w-1.5 h-6 bg-primary rounded-full"></span>
                    Categorias
                </h2>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($activeCategories as $cat): ?>
                        <a href="/categoria/<?= Security::e(rawurlencode((string)$cat['slug'])) ?>/" class="bg-white/5 hover:bg-primary transition-colors cursor-pointer px-4 py-2 rounded-xl text-xs font-medium text-slate-300 hover:text-white">
                            <?= Security::e((string)$cat['name']) ?>
                        </a>
                    <?php endforeach; ?>
                    <?php if (empty($activeCategories)): ?>
                        <span class="text-muted text-sm">Nenhuma categoria cadastrada.</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-primary/10 border border-primary/20 p-10 rounded-3xl text-center shadow-2xl relative overflow-hidden group">
                <div class="absolute top-0 right-0 w-24 h-24 bg-primary/20 rounded-full blur-3xl -mr-12 -mt-12"></div>
                <div class="mb-6 flex justify-center">
                    <?= Icon::svg('mail', 'w-12 h-12 text-primary', 48) ?>
                </div>
                <h3 class="text-2xl font-bold mb-3">Fique por dentro!</h3>
                <p class="text-muted text-sm mb-8 leading-relaxed">Receba as novidades da <?= Security::e($brandName) ?> diretamente no seu e-mail semanalmente.</p>
                <div data-newsletter-wrap>
                    <div class="hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                    </div>
                    <form method="POST" action="/api/leads/newsletter" data-newsletter-form data-origin="blog_sidebar" toolname="subscribe_newsletter_sidebar" tooldescription="Inscrever um endereço de e-mail na newsletter semanal do blog." class="flex flex-col gap-3">
                        <input name="email" required aria-label="Endereço de e-mail para newsletter" toolparamdescription="Endereço de e-mail válido para assinar a newsletter semanal do blog." class="w-full bg-background/50 border border-white/10 rounded-xl px-5 py-3 text-sm focus:ring-primary focus:border-primary text-white placeholder:text-gray-500" placeholder="Seu melhor e-mail" type="email">
                        <button type="submit" class="w-full bg-primary hover:bg-red-700 text-white font-bold py-4 rounded-xl transition-all shadow-lg shadow-primary/20">
                            Assinar Agora
                        </button>
                        <p class="js-newsletter-msg text-xs hidden"></p>
                    </form>
                </div>
            </div>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
