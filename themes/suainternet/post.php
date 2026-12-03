<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\ImageProcessor;
use LightPress\Core\ObjectCache;
use LightPress\Core\PostService;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

require __DIR__ . '/header.php';

$post = isset($post) && is_array($post) ? $post : [];
$postId = (int)($post['id'] ?? 0);
$postSlug = (string)($post['slug'] ?? '');
$postTitle = (string)($post['title'] ?? '');

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? ''), '/');
$sharePermalink = ($canonicalOrigin !== '' ? $canonicalOrigin : '') . '/' . rawurlencode($postSlug) . '/';
$shareTitle = $postTitle;
$shareText = $shareTitle . ' ' . $sharePermalink;
$shareWhatsappUrl = 'https://wa.me/?text=' . rawurlencode($shareText);
$shareTelegramUrl = 'https://t.me/share/url?url=' . rawurlencode($sharePermalink) . '&text=' . rawurlencode($shareTitle);
$shareEmailUrl = 'mailto:?subject=' . rawurlencode($shareTitle) . '&body=' . rawurlencode($shareText);

$fallbackAuthorName = trim((string)ThemeManager::option('author_box_name', 'Equipe SuaInternet.COM'));
$authorName = trim((string)($post['author_name'] ?? ''));
if ($authorName === '') {
    $authorName = $fallbackAuthorName !== '' ? $fallbackAuthorName : 'Equipe SuaInternet.COM';
}
$authorInitial = mb_strtoupper(mb_substr($authorName, 0, 1, 'UTF-8'), 'UTF-8');

$rawAuthorAvatar = trim((string)($post['author_avatar'] ?? ''));
$authorAvatar = $rawAuthorAvatar !== '' ? BlockCompiler::sanitizeImageUrl($rawAuthorAvatar) : '';

$authorBio = trim((string)($post['author_bio'] ?? ''));
if ($authorBio === '') {
    $authorBio = 'Conteúdo produzido pela equipe editorial da SuaInternet.COM.';
}
$authorUsername = trim((string)($post['author_username'] ?? ''));
$authorUrl = $authorUsername !== '' ? '/autor/' . rawurlencode($authorUsername) . '/' : '';
$pubTs = !empty($post['published_at']) ? strtotime((string)$post['published_at']) : false;
$modTs = !empty($post['updated_at']) ? strtotime((string)$post['updated_at']) : false;
$showUpdatedBadge = ($pubTs !== false && $modTs !== false && ($modTs - $pubTs) > 300);
$takeaways = PostService::parseKeyTakeaways($post['key_takeaways'] ?? null);

$recentSidebarPosts = ObjectCache::remember('suainternet_recent_posts_sidebar:' . $postId, 300, static function () use ($postId): array {
    $nowUtc = gmdate('Y-m-d H:i:s');
    try {
        return Database::fetchAll(
            "SELECT id, slug, title, featured_image, featured_media_id, published_at
             FROM posts
             WHERE status = 'published' AND id != ? AND published_at <= ?
             ORDER BY published_at DESC LIMIT 5",
            [$postId, $nowUtc]
        );
    } catch (\Throwable) {
        return [];
    }
}, 'posts');

$tagsList = array_values(array_filter(array_map('trim', explode(',', (string)($post['tags'] ?? '')))));
?>

<div class="max-w-7xl mx-auto w-full px-4 md:px-10 py-6 pt-12">
    <div class="flex flex-wrap gap-2 py-2">
        <a class="text-white/60 text-sm font-medium hover:text-primary" href="/">Home</a>
        <span class="text-white/60 text-sm font-medium">/</span>
        <a class="text-white/60 text-sm font-medium hover:text-primary" href="/blog/">Blog</a>
        <span class="text-white/60 text-sm font-medium">/</span>
        <span class="text-white text-sm font-medium"><?= Security::e((string)$post['title']) ?></span>
    </div>

    <div class="mt-6">
        <?php if (!empty($post['category'])): ?>
            <div class="flex gap-3 mb-4">
                <a href="/categoria/<?= Security::e((string)$post['category']) ?>/" class="flex h-8 items-center justify-center rounded-lg bg-primary px-4">
                    <span class="text-white text-xs font-bold uppercase tracking-wider"><?= Security::e((string)$post['category']) ?></span>
                </a>
            </div>
        <?php endif; ?>

        <h1 class="text-white tracking-tight text-3xl md:text-5xl font-bold leading-tight pb-6 pt-2">
            <?= Security::e((string)$post['title']) ?>
        </h1>

        <div class="flex items-center gap-4 mb-8 border-b border-white/10 pb-6">
            <div class="w-10 h-10 rounded-full bg-primary/20 border border-white/10 flex items-center justify-center text-primary font-bold overflow-hidden shrink-0">
                <?php if ($authorAvatar !== ''): ?>
                    <img src="<?= Security::e($authorAvatar) ?>" alt="<?= Security::e($authorName) ?>" class="w-full h-full object-cover" loading="eager">
                <?php else: ?>
                    <span><?= Security::e($authorInitial) ?></span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-white text-sm font-bold flex items-center gap-1.5">
                    <?php if ($authorUrl !== ''): ?>
                        <a href="<?= Security::e($authorUrl) ?>" class="hover:text-primary transition-colors">Por <?= Security::e($authorName) ?></a>
                    <?php else: ?>
                        <span>Por <?= Security::e($authorName) ?></span>
                    <?php endif; ?>
                    <span class="material-symbols-outlined text-emerald-400 text-base" title="Autor Verificado">verified</span>
                </p>
                <p class="text-white/60 text-xs">
                    <time datetime="<?= Security::e((string)($post['published_at'] ?? '')) ?>">Publicado em <?= date('d/m/Y', $pubTs ?: time()) ?></time>
                    <?php if ($showUpdatedBadge): ?>
                        &bull; <time datetime="<?= Security::e((string)($post['updated_at'] ?? '')) ?>">Atualizado em <?= date('d/m/Y \à\s H:i', $modTs ?: time()) ?></time>
                    <?php endif; ?>
                    &bull; <?= (int)($readingTime ?? 2) ?> min de leitura
                </p>
            </div>
        </div>
    </div>

    <?php if (!empty($post['featured_image'])): ?>
        <div class="w-full mb-10 rounded-xl overflow-hidden shadow-2xl">
            <?= ImageProcessor::renderPicture(
                (string)$post['featured_image'],
                (string)$post['title'],
                [
                    'class' => 'w-full max-h-[520px] object-cover block',
                    'loading' => 'eager',
                    'fetchpriority' => 'high',
                    'picture_class' => 'block w-full',
                ],
                $post['featured_media_id'] ?? null
            ) ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
        <article class="lg:col-span-8" <?= empty($isPreview) ? 'data-view-endpoint="/api/view/' . (int)$post['id'] . '"' : '' ?>>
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
            <div class="si-prose max-w-none">
                <?= $post['content_html'] ?>
            </div>

            <?php if (!empty($tagsList)): ?>
                <div class="mt-12 pt-8 pb-8 border-t border-b border-white/10">
                    <h4 class="text-white font-bold mb-4">Tags:</h4>
                    <div class="flex gap-2 flex-wrap">
                        <?php foreach ($tagsList as $tagLabel): ?>
                            <a href="/tag/<?= urlencode(Security::slugify($tagLabel)) ?>/" class="px-3 py-1 bg-white/10 hover:bg-primary rounded text-sm text-white transition-colors">
                                #<?= Security::e($tagLabel) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <aside class="mt-10 bg-[#111] border border-white/10 rounded-xl p-6 md:p-8 flex flex-col sm:flex-row gap-6 items-center sm:items-start">
                <div class="w-20 h-20 md:w-24 md:h-24 rounded-full overflow-hidden shrink-0 bg-primary/20 flex items-center justify-center border border-white/10 shadow-lg font-bold text-primary text-2xl">
                    <?php if ($authorAvatar !== ''): ?>
                        <img src="<?= Security::e($authorAvatar) ?>" alt="<?= Security::e($authorName) ?>" class="w-full h-full object-cover" loading="lazy">
                    <?php else: ?>
                        <span><?= Security::e($authorInitial) ?></span>
                    <?php endif; ?>
                </div>
                <div class="text-center sm:text-left">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5 mb-2">
                        <h3 class="text-white font-bold text-2xl"><?= Security::e($authorName) ?></h3>
                        <span class="px-2 py-0.5 bg-white/10 border border-white/10 text-white/90 text-[10px] font-bold uppercase tracking-wider rounded">
                            Redação Oficial
                        </span>
                    </div>
                    <p class="text-white/70 text-base leading-relaxed"><?= Security::e($authorBio) ?></p>
                </div>
            </aside>

            <section class="mt-12">
                <h3 class="text-white font-bold text-2xl mb-6">Artigos Relacionados</h3>
                <?php if (!empty($relatedPosts)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <?php foreach (array_slice($relatedPosts, 0, 3) as $rel): ?>
                            <a class="group block overflow-hidden rounded-xl border border-white/10 bg-white/5 hover:bg-white/10 transition-colors" href="/<?= Security::e((string)$rel['slug']) ?>/">
                                <div class="h-48 bg-gray-800 overflow-hidden">
                                    <?php if (!empty($rel['featured_image'])):
                                        $relImg = ImageProcessor::getResponsiveCardData((string)$rel['featured_image'], (string)$rel['title'], !empty($rel['featured_media_id']) ? (string)$rel['featured_media_id'] : null);
                                    ?>
                                        <img src="<?= Security::e($relImg['src']) ?>" alt="<?= Security::e($relImg['alt']) ?>" class="w-full h-full object-cover" loading="lazy">
                                    <?php endif; ?>
                                </div>
                                <div class="p-5">
                                    <h4 class="text-white font-bold text-lg leading-tight group-hover:text-primary transition-colors line-clamp-3"><?= Security::e((string)$rel['title']) ?></h4>
                                    <p class="text-white/60 text-sm mt-3"><?= date('d/m/Y', strtotime((string)($rel['published_at'] ?? 'now')) ?: time()) ?></p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-white/60">Nenhum artigo relacionado encontrado.</p>
                <?php endif; ?>
            </section>
        </article>

        <aside class="lg:col-span-4 space-y-10">
            <div class="bg-[#111] p-6 rounded-xl border border-white/10">
                <h3 class="text-white font-bold text-lg mb-4">Compartilhar</h3>
                <div class="flex flex-wrap gap-4">
                    <a class="size-10 rounded-full bg-[#25D366] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareWhatsappUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no WhatsApp">
                        <span class="material-symbols-outlined text-lg">forum</span>
                    </a>
                    <a class="size-10 rounded-full bg-[#229ED9] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareTelegramUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no Telegram">
                        <span class="material-symbols-outlined text-lg">send</span>
                    </a>
                    <a class="size-10 rounded-full bg-[#EA4335] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareEmailUrl) ?>" aria-label="Compartilhar por e-mail">
                        <span class="material-symbols-outlined text-lg">mail</span>
                    </a>
                    <button class="js-copy-share size-10 rounded-full bg-white/10 flex items-center justify-center text-white hover:opacity-80 transition-opacity"
                            type="button"
                            data-copy-url="<?= Security::e($sharePermalink) ?>"
                            data-default-icon="link"
                            data-success-icon="check"
                            data-default-label="Copiar link"
                            data-success-label="Link copiado"
                            aria-label="Copiar link">
                        <span class="material-symbols-outlined text-lg">link</span>
                    </button>
                </div>
            </div>

            <div>
                <h3 class="text-white font-bold text-xl mb-6">Artigos Recentes</h3>
                <div class="space-y-6">
                    <?php if (!empty($recentSidebarPosts)): ?>
                        <?php foreach ($recentSidebarPosts as $rp): ?>
                            <a class="group flex gap-4" href="/<?= Security::e((string)$rp['slug']) ?>/">
                                <div class="w-24 h-20 rounded-lg flex-shrink-0 bg-gray-800 overflow-hidden">
                                    <?php if (!empty($rp['featured_image'])):
                                        $rpImg = ImageProcessor::getResponsiveCardData((string)$rp['featured_image'], (string)$rp['title'], !empty($rp['featured_media_id']) ? (string)$rp['featured_media_id'] : null);
                                    ?>
                                        <img src="<?= Security::e($rpImg['src']) ?>" alt="<?= Security::e($rpImg['alt']) ?>" class="w-full h-full object-cover" loading="lazy">
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <h4 class="text-white font-bold leading-tight group-hover:text-primary transition-colors text-sm line-clamp-2"><?= Security::e((string)$rp['title']) ?></h4>
                                    <span class="text-xs text-white/60"><?= date('d/m/Y', strtotime((string)($rp['published_at'] ?? 'now')) ?: time()) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-white/60 text-sm">Nenhum outro artigo recente.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-primary/10 border border-primary/20 p-6 rounded-xl">
                <h3 class="text-primary font-bold text-lg mb-2">Fique por dentro!</h3>
                <p class="text-white text-sm mb-4">Receba as últimas novidades de tecnologia diretamente no seu e-mail.</p>
                <form data-newsletter-form data-origin="post_sidebar" class="space-y-2">
                    <div class="hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off" value="">
                    </div>
                    <input name="email" required class="w-full bg-[#382929] border-none rounded-lg text-sm px-4 py-2 text-white" placeholder="seu@email.com" type="email">
                    <button type="submit" class="w-full bg-primary text-white font-bold py-2 rounded-lg hover:bg-red-700 transition-colors">Inscrever-se</button>
                    <p class="js-newsletter-msg text-xs hidden"></p>
                </form>
            </div>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
