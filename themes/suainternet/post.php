<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\ObjectCache;
use LightPress\Core\PostService;
use LightPress\Core\Security;
use LightPress\Core\Seo;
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

$fallbackAuthorBio = trim((string)ThemeManager::option('author_box_bio', 'Conteúdo produzido pela equipe editorial da SuaInternet.COM.'));
$authorBio = trim((string)($post['author_bio'] ?? ''));
if ($authorBio === '') {
    $authorBio = $fallbackAuthorBio !== '' ? $fallbackAuthorBio : 'Conteúdo produzido pela equipe editorial da SuaInternet.COM.';
}
$authorUsername = trim((string)($post['author_username'] ?? ''));
$authorUrl = $authorUsername !== '' ? '/autor/' . rawurlencode($authorUsername) . '/' : '';
$authorJobTitle = trim((string)($post['author_job_title'] ?? ''));
$authorSocialUrls = Seo::collectSocialUrls($post, 'author_social_');
$postCategorySlug = trim((string)($post['category'] ?? ''));
$postCategoryLabel = $postCategorySlug !== '' ? Seo::resolveCategoryName($postCategorySlug) : '';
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
    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 py-2">
        <a class="text-white/60 text-sm font-medium hover:text-primary" href="/">Home</a>
        <span class="text-white/60 text-sm font-medium" aria-hidden="true">/</span>
        <a class="text-white/60 text-sm font-medium hover:text-primary" href="/blog/">Blog</a>
        <?php if ($postCategorySlug !== ''): ?>
            <span class="text-white/60 text-sm font-medium" aria-hidden="true">/</span>
            <a class="text-white/60 text-sm font-medium hover:text-primary" href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/"><?= Security::e($postCategoryLabel) ?></a>
        <?php endif; ?>
        <span class="text-white/60 text-sm font-medium" aria-hidden="true">/</span>
        <span class="text-white text-sm font-medium" aria-current="page"><?= Security::e((string)$post['title']) ?></span>
    </nav>

    <div class="mt-6">
        <?php if ($postCategorySlug !== ''): ?>
            <div class="flex gap-3 mb-4">
                <a href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/" class="flex h-8 items-center justify-center rounded-lg bg-primary px-4">
                    <span class="text-white text-xs font-bold uppercase tracking-wider"><?= Security::e($postCategoryLabel) ?></span>
                </a>
            </div>
        <?php endif; ?>

        <h1 class="text-white tracking-tight text-3xl md:text-5xl font-bold leading-tight pb-6 pt-2">
            <?= Security::e((string)$post['title']) ?>
        </h1>

        <div class="flex items-center gap-4 mb-8 border-b border-white/10 pb-6">
            <div class="w-10 h-10 rounded-full bg-primary/20 border border-white/10 flex items-center justify-center text-primary font-bold overflow-hidden shrink-0">
                <?php if ($authorAvatar !== ''): ?>
                    <img src="<?= Security::e($authorAvatar) ?>" alt="<?= Security::e($authorName) ?>" width="40" height="40" class="w-full h-full object-cover" loading="eager">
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
                    <span title="Autor Verificado" class="inline-flex items-center text-emerald-400">
                        <?= Icon::svg('verified', 'w-4 h-4 text-emerald-400', 16) ?>
                        <span class="sr-only">Autor verificado</span>
                    </span>
                </p>
                <p class="text-white/60 text-xs">
                    <time datetime="<?= date('c', $pubTs ?: time()) ?>">Publicado em <?= date('d/m/Y', $pubTs ?: time()) ?></time>
                    <?php if ($showUpdatedBadge): ?>
                        &bull; <time datetime="<?= date('c', $modTs ?: time()) ?>">Atualizado em <?= date('d/m/Y \à\s H:i', $modTs ?: time()) ?></time>
                    <?php endif; ?>
                    &bull; <?= (int)($readingTime ?? 2) ?> min de leitura
                </p>
            </div>
        </div>
    </div>

    <?php if (!empty($post['featured_image'])):
        $featuredMediaId = !empty($post['featured_media_id']) ? (string)$post['featured_media_id'] : null;
        $featuredMediaDesc = trim(ImageProcessor::getImageDescription((string)$post['featured_image'], null, $featuredMediaId));
        $featuredAlt = $featuredMediaDesc !== '' ? $featuredMediaDesc : (string)$post['title'];
        $featuredCaption = ($featuredMediaDesc !== '' && strcasecmp($featuredMediaDesc, trim((string)$post['title'])) !== 0)
            ? $featuredMediaDesc
            : 'Imagem ilustrativa';
    ?>
        <figure class="mb-10">
            <div class="w-full aspect-video max-h-[520px] rounded-xl overflow-hidden shadow-2xl bg-black/40">
                <?= ImageProcessor::renderPicture(
                    (string)$post['featured_image'],
                    $featuredAlt,
                    [
                        'class' => 'w-full h-full object-cover block',
                        'width' => 1280,
                        'height' => 720,
                        'loading' => 'eager',
                        'fetchpriority' => 'high',
                        'picture_class' => 'block w-full h-full',
                    ],
                    $featuredMediaId
                ) ?>
            </div>
            <figcaption class="mt-2.5 text-xs text-white/55 text-right">
                <?= Security::e($featuredCaption) ?>
            </figcaption>
        </figure>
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
            <?php $renderedPostHtml = BlockCompiler::ensureHeadingAnchors((string)($post['content_html'] ?? '')); ?>
            <?= Seo::renderTocHtml($renderedPostHtml, 4) ?>
            <div class="si-prose max-w-none">
                <?= $renderedPostHtml ?>
            </div>

            <?php if (!empty($tagsList)): ?>
                <div class="mt-12 pt-8 pb-8 border-t border-b border-white/10">
                    <h2 class="text-white font-bold text-lg mb-4">Tópicos Relacionados</h2>
                    <div class="flex gap-2 flex-wrap">
                        <?php foreach ($tagsList as $tagLabel): ?>
                            <span class="px-3 py-1 bg-white/10 rounded text-sm text-white/85">
                                #<?= Security::e($tagLabel) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php
            $postSecurityContext = (bool)preg_match('~(cve|falha|vulnerab|seguran|ddos|malware|ransomware|ataque|breach|patch|wordpress|cloudflare|nginx)~i', $postSlug . ' ' . $postTitle . ' ' . $postCategorySlug);
            ?>
            <section class="mt-10 rounded-2xl border border-primary/30 bg-gradient-to-br from-primary/10 via-[#111] to-emerald-500/10 p-6 md:p-8" aria-labelledby="post-cta-heading">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="space-y-2 max-w-xl">
                        <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-widest <?= $postSecurityContext ? 'text-primary' : 'text-emerald-400' ?>">
                            <?= $postSecurityContext ? 'Segurança &amp; Blindagem Web' : 'Performance &amp; Core Web Vitals' ?>
                        </span>
                        <h2 id="post-cta-heading" class="text-white text-xl md:text-2xl font-black leading-tight">
                            <?= $postSecurityContext
                                ? 'Seu site WordPress ou servidor está vulnerável ou sofrendo ataques?'
                                : 'Seu site está lento no celular e perdendo posições no Google?' ?>
                        </h2>
                        <p class="text-white/75 text-sm md:text-base leading-relaxed">
                            <?= $postSecurityContext
                                ? 'Fazemos auditoria técnica, blindagem com Cloudflare WAF + Nginx e migração segura para arquiteturas de alta performance sem downtime.'
                                : 'Eliminamos gargalos de LCP, INP e CLS para alcançar PageSpeed 90+ no Mobile sem alterar o design nem quebrar seus pixels de rastreamento.' ?>
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row md:flex-col gap-3 shrink-0">
                        <a href="<?= $postSecurityContext ? '/contato/' : '/otimizacao-core-web-vitals/#diagnostico' ?>" class="inline-flex items-center justify-center gap-2 bg-red-600 hover:bg-red-700 text-white px-6 py-3.5 rounded-xl text-sm font-bold transition-all shadow-lg shadow-red-600/25">
                            <span><?= $postSecurityContext ? 'Solicitar Auditoria de Segurança' : 'Pedir Diagnóstico Gratuito' ?></span>
                            <?= Icon::svg('arrow_forward', 'w-4 h-4', 16) ?>
                        </a>
                        <a href="/lightpress/" class="inline-flex items-center justify-center gap-1.5 border border-white/15 hover:border-white/35 text-white/85 hover:text-white px-6 py-2.5 rounded-xl text-xs font-semibold transition-colors">
                            Conhecer o LightPress CMS
                        </a>
                    </div>
                </div>
            </section>

            <aside class="mt-10 bg-[#111] border border-white/10 rounded-xl p-6 md:p-8 flex flex-col sm:flex-row gap-6 items-center sm:items-start" aria-labelledby="author-box-heading">
                <div class="w-20 h-20 md:w-24 md:h-24 rounded-full overflow-hidden shrink-0 bg-primary/20 flex items-center justify-center border border-white/10 shadow-lg font-bold text-primary text-2xl">
                    <?php if ($authorAvatar !== ''): ?>
                        <?php if ($authorUrl !== ''): ?>
                            <a href="<?= Security::e($authorUrl) ?>" class="block w-full h-full" aria-label="<?= Security::e($authorName) ?>">
                                <img src="<?= Security::e(ImageProcessor::toWebpUrl($authorAvatar)) ?>" alt="<?= Security::e($authorName) ?>" width="96" height="96" class="w-full h-full object-cover" loading="lazy">
                            </a>
                        <?php else: ?>
                            <img src="<?= Security::e(ImageProcessor::toWebpUrl($authorAvatar)) ?>" alt="<?= Security::e($authorName) ?>" width="96" height="96" class="w-full h-full object-cover" loading="lazy">
                        <?php endif; ?>
                    <?php else: ?>
                        <span><?= Security::e($authorInitial) ?></span>
                    <?php endif; ?>
                </div>
                <div class="text-center sm:text-left">
                    <h2 id="author-box-heading" class="text-xs font-bold uppercase tracking-widest text-primary mb-1">Sobre o Autor</h2>
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5 mb-2">
                        <h3 class="text-white font-bold text-2xl">
                            <?php if ($authorUrl !== ''): ?>
                                <a href="<?= Security::e($authorUrl) ?>" class="hover:text-primary transition-colors"><?= Security::e($authorName) ?></a>
                            <?php else: ?>
                                <?= Security::e($authorName) ?>
                            <?php endif; ?>
                        </h3>
                        <span class="px-2 py-0.5 bg-white/10 border border-white/10 text-white/90 text-[10px] font-bold uppercase tracking-wider rounded">
                            <?= Security::e($authorJobTitle !== '' ? $authorJobTitle : 'Redação Oficial') ?>
                        </span>
                    </div>
                    <p class="text-white/70 text-base leading-relaxed"><?= Security::e($authorBio) ?></p>
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-3 mt-3 text-xs">
                        <?php if ($authorUrl !== ''): ?>
                            <a href="<?= Security::e($authorUrl) ?>" class="text-primary font-semibold hover:underline">Ver todos os artigos &rarr;</a>
                        <?php endif; ?>
                        <a href="/sobre-e-editorial/" class="text-white/70 hover:text-white underline">Política Editorial e Correções</a>
                        <?php foreach ($authorSocialUrls as $sUrl):
                            $netLabel = str_contains($sUrl, 'linkedin.com') ? 'LinkedIn' : (str_contains($sUrl, 'instagram.com') ? 'Instagram' : 'X / Twitter');
                        ?>
                            <a href="<?= Security::e($sUrl) ?>" target="_blank" rel="noopener noreferrer me" class="text-white/70 hover:text-white underline"><?= Security::e($netLabel) ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>

            <section class="mt-12">
                <h2 class="text-white font-bold text-2xl mb-6">Artigos Relacionados</h2>
                <?php if (!empty($relatedPosts)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <?php foreach (array_slice($relatedPosts, 0, 3) as $rel):
                            $relPubTs = !empty($rel['published_at']) ? (strtotime((string)$rel['published_at']) ?: time()) : time();
                        ?>
                            <a class="group block overflow-hidden rounded-xl border border-white/10 bg-white/5 hover:bg-white/10 transition-colors" href="/<?= Security::e((string)$rel['slug']) ?>/">
                                <div class="aspect-[16/9] bg-gray-800 overflow-hidden">
                                    <?php if (!empty($rel['featured_image'])):
                                        $relImg = ImageProcessor::getResponsiveCardData((string)$rel['featured_image'], (string)$rel['title'], !empty($rel['featured_media_id']) ? (string)$rel['featured_media_id'] : null);
                                    ?>
                                        <img src="<?= Security::e($relImg['src']) ?>"<?= !empty($relImg['srcset']) ? ' srcset="' . Security::e($relImg['srcset']) . '" sizes="' . Security::e($relImg['sizes']) . '"' : '' ?> alt="<?= Security::e($relImg['alt']) ?>" title="<?= Security::e($relImg['title']) ?>" width="640" height="360" class="w-full h-full object-cover" loading="lazy">
                                    <?php endif; ?>
                                </div>
                                <div class="p-5">
                                    <h3 class="text-white font-bold text-lg leading-tight group-hover:text-primary transition-colors line-clamp-3"><?= Security::e((string)$rel['title']) ?></h3>
                                    <p class="text-white/60 text-sm mt-3"><time datetime="<?= date('c', $relPubTs) ?>"><?= date('d/m/Y', $relPubTs) ?></time></p>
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
                <h2 class="text-white font-bold text-lg mb-4">Compartilhar</h2>
                <div class="flex flex-wrap gap-4">
                    <a class="size-10 rounded-full bg-[#25D366] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareWhatsappUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no WhatsApp">
                        <?= Icon::svg('chat', 'w-5 h-5', 20) ?>
                    </a>
                    <a class="size-10 rounded-full bg-[#229ED9] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareTelegramUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no Telegram">
                        <?= Icon::svg('send', 'w-5 h-5', 20) ?>
                    </a>
                    <a class="size-10 rounded-full bg-[#EA4335] flex items-center justify-center text-white hover:opacity-80 transition-opacity" href="<?= Security::e($shareEmailUrl) ?>" aria-label="Compartilhar por e-mail">
                        <?= Icon::svg('mail', 'w-5 h-5', 20) ?>
                    </a>
                    <button class="js-copy-share size-10 rounded-full bg-white/10 flex items-center justify-center text-white hover:opacity-80 transition-opacity"
                            type="button"
                            data-copy-url="<?= Security::e($sharePermalink) ?>"
                            data-default-icon="link"
                            data-success-icon="check"
                            data-default-label="Copiar link"
                            data-success-label="Link copiado"
                            aria-label="Copiar link">
                        <?= Icon::svg('link', 'w-5 h-5', 20) ?>
                    </button>
                </div>
            </div>

            <div>
                <h2 class="text-white font-bold text-xl mb-6">Artigos Recentes</h2>
                <div class="space-y-6">
                    <?php if (!empty($recentSidebarPosts)): ?>
                        <?php foreach ($recentSidebarPosts as $rp):
                            $rpPubTs = !empty($rp['published_at']) ? (strtotime((string)$rp['published_at']) ?: time()) : time();
                        ?>
                            <a class="group flex gap-4" href="/<?= Security::e((string)$rp['slug']) ?>/">
                                <div class="w-24 h-20 rounded-lg flex-shrink-0 bg-gray-800 overflow-hidden">
                                    <?php if (!empty($rp['featured_image'])):
                                        $rpImg = ImageProcessor::getResponsiveCardData((string)$rp['featured_image'], (string)$rp['title'], !empty($rp['featured_media_id']) ? (string)$rp['featured_media_id'] : null);
                                    ?>
                                        <img src="<?= Security::e($rpImg['src']) ?>"<?= !empty($rpImg['srcset']) ? ' srcset="' . Security::e($rpImg['srcset']) . '" sizes="' . Security::e($rpImg['sizes']) . '"' : '' ?> alt="<?= Security::e($rpImg['alt']) ?>" title="<?= Security::e($rpImg['title']) ?>" width="96" height="80" class="w-full h-full object-cover" loading="lazy">
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <h3 class="text-white font-bold leading-tight group-hover:text-primary transition-colors text-sm line-clamp-2"><?= Security::e((string)$rp['title']) ?></h3>
                                    <span class="text-xs text-white/60"><time datetime="<?= date('c', $rpPubTs) ?>"><?= date('d/m/Y', $rpPubTs) ?></time></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-white/60 text-sm">Nenhum outro artigo recente.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-[#111] border border-white/10 p-6 rounded-xl">
                <h2 class="text-white font-bold text-lg mb-2">Ferramentas Gratuitas &amp; Serviços</h2>
                <p class="text-white/65 text-xs mb-4 leading-relaxed">Utilitários desenvolvidos pela nossa engenharia para produtividade, segurança e performance web.</p>
                <ul class="space-y-2.5 text-sm">
                    <li><a href="/gerador-de-senhas-seguras/" class="text-white/85 hover:text-primary transition-colors flex items-center justify-between"><span>Gerador de Senhas Seguras</span><span aria-hidden="true">&rarr;</span></a></li>
                    <li><a href="/melhorador-de-prompts/" class="text-white/85 hover:text-primary transition-colors flex items-center justify-between"><span>Melhorador de Prompts IA</span><span aria-hidden="true">&rarr;</span></a></li>
                    <li><a href="/conversor-jpg-webp/" class="text-white/85 hover:text-primary transition-colors flex items-center justify-between"><span>Conversor JPG para WebP</span><span aria-hidden="true">&rarr;</span></a></li>
                    <li><a href="/upscaler-imagem/" class="text-white/85 hover:text-primary transition-colors flex items-center justify-between"><span>Upscaler de Imagens IA</span><span aria-hidden="true">&rarr;</span></a></li>
                </ul>
                <div class="mt-4 pt-4 border-t border-white/10 flex flex-wrap gap-3 text-xs font-semibold">
                    <a href="/servicos/" class="text-primary hover:underline">Nossos Serviços</a>
                    <span class="text-white/30" aria-hidden="true">&bull;</span>
                    <a href="/contato/" class="text-white/80 hover:text-white underline">Falar com Especialista</a>
                </div>
            </div>

            <div class="bg-primary/10 border border-primary/20 p-6 rounded-xl">
                <h2 class="text-primary font-bold text-lg mb-2">Fique por dentro!</h2>
                <p class="text-white text-sm mb-4">Receba as últimas novidades de tecnologia diretamente no seu e-mail.</p>
                <div data-newsletter-wrap>
                    <div class="hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                    </div>
                    <form method="POST" action="/api/leads/newsletter" data-newsletter-form data-origin="post_sidebar" toolname="subscribe_newsletter_sidebar" tooldescription="Inscrever um endereço de e-mail na newsletter de tecnologia." class="space-y-2">
                        <input name="email" required aria-label="Endereço de e-mail para newsletter" toolparamdescription="Endereço de e-mail válido para receber novidades de tecnologia." class="w-full bg-[#382929] border-none rounded-lg text-sm px-4 py-2 text-white placeholder:text-white/60" placeholder="seu@email.com" type="email">
                        <button type="submit" class="w-full bg-primary text-white font-bold py-2 rounded-lg hover:bg-red-700 transition-colors">Inscrever-se</button>
                        <p class="js-newsletter-msg text-xs hidden"></p>
                    </form>
                </div>
            </div>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
