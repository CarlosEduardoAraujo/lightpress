<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;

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
    'X' => trim((string)($author['social_x'] ?? '')),
    'LinkedIn' => trim((string)($author['social_linkedin'] ?? '')),
    'Instagram' => trim((string)($author['social_instagram'] ?? '')),
];
?>

<div class="max-w-7xl mx-auto w-full px-4 md:px-10 py-10">
    <header class="bg-[#111] border border-white/10 rounded-xl p-6 md:p-8 flex flex-col sm:flex-row gap-6 items-center sm:items-start mb-10">
        <div class="w-24 h-24 rounded-full overflow-hidden shrink-0 bg-primary/20 flex items-center justify-center border border-white/10 font-bold text-primary text-3xl">
            <?php if ($authorAvatar !== ''): ?>
                <img src="<?= Security::e(ImageProcessor::toWebpUrl($authorAvatar)) ?>" alt="<?= Security::e($authorName) ?>" width="96" height="96" class="w-full h-full object-cover" loading="eager">
            <?php else: ?>
                <span><?= Security::e(mb_strtoupper(mb_substr($authorName, 0, 1))) ?></span>
            <?php endif; ?>
        </div>
        <div class="flex-1 text-center sm:text-left">
            <h1 class="text-white text-3xl md:text-4xl font-bold mb-1"><?= Security::e($authorName) ?></h1>
            <?php if ($authorJobTitle !== ''): ?>
                <p class="text-primary text-sm font-bold uppercase tracking-wider mb-3"><?= Security::e($authorJobTitle) ?></p>
            <?php endif; ?>
            <?php if ($authorBio !== ''): ?>
                <p class="text-white/75 text-base leading-relaxed max-w-2xl mb-4"><?= Security::e($authorBio) ?></p>
            <?php endif; ?>
            <div class="flex flex-wrap justify-center sm:justify-start gap-3 text-xs text-white/70">
                <span class="px-3 py-1 bg-white/10 rounded-full text-white font-semibold"><?= number_format($totalPosts, 0, ',', '.') ?> publicações</span>
                <?php foreach ($socials as $sLabel => $sUrl):
                    $safe = $sUrl !== '' ? BlockCompiler::sanitizeUrl($sUrl) : '';
                    if ($safe === '') continue;
                ?>
                    <a href="<?= Security::e($safe) ?>" target="_blank" rel="noopener noreferrer me" class="px-3 py-1 bg-white/5 hover:bg-primary rounded-full text-white transition-colors">
                        <?= Security::e($sLabel) ?> ↗
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </header>

    <?php if (empty($posts)): ?>
        <p class="text-white/60 text-center py-10">Nenhuma publicação encontrada para este autor.</p>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <?php foreach ($posts as $idx => $item):
                $itemPubTs = !empty($item['published_at']) ? (strtotime((string)$item['published_at']) ?: time()) : time();
            ?>
                <a href="/<?= Security::e((string)$item['slug']) ?>/" class="group block overflow-hidden rounded-xl border border-white/10 bg-white/5 hover:bg-white/10 transition-colors">
                    <div class="aspect-video bg-gray-800 overflow-hidden">
                        <?php if (!empty($item['featured_image'])):
                            $imgData = ImageProcessor::getResponsiveCardData((string)$item['featured_image'], (string)$item['title'], !empty($item['featured_media_id']) ? (string)$item['featured_media_id'] : null);
                            $loadingAttr = ($idx === 0) ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
                        ?>
                            <img src="<?= Security::e($imgData['src']) ?>"<?= !empty($imgData['srcset']) ? ' srcset="' . Security::e($imgData['srcset']) . '" sizes="' . Security::e($imgData['sizes']) . '"' : '' ?> alt="<?= Security::e($imgData['alt']) ?>" title="<?= Security::e($imgData['title']) ?>" width="640" height="360" class="w-full h-full object-cover" <?= $loadingAttr ?>>
                        <?php endif; ?>
                    </div>
                    <div class="p-5">
                        <h2 class="text-white font-bold text-lg leading-tight group-hover:text-primary transition-colors line-clamp-3"><?= Security::e((string)$item['title']) ?></h2>
                        <p class="text-white/60 text-xs mt-3"><time datetime="<?= date('c', $itemPubTs) ?>"><?= date('d/m/Y', $itemPubTs) ?></time></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="flex justify-between items-center mt-10">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $currentPage === 2 ? Security::e($authorSlugUrl) : Security::e($authorSlugUrl . 'page/' . ($currentPage - 1) . '/') ?>" class="px-4 py-2 rounded-lg bg-white/10 text-white text-sm font-semibold">&larr; Anterior</a>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
                <span class="text-white/60 text-sm">Página <?= $currentPage ?> de <?= $totalPages ?></span>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= Security::e($authorSlugUrl . 'page/' . ($currentPage + 1) . '/') ?>" class="px-4 py-2 rounded-lg bg-primary text-white text-sm font-semibold">Próxima &rarr;</a>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/footer.php'; ?>
