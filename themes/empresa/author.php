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

<main class="corp-section">
    <div class="corp-container">
        <div class="corp-card" style="margin-bottom: 2.5rem; display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: center;">
            <div style="width: 84px; height: 84px; border-radius: 999px; overflow: hidden; background: var(--corp-surface); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.75rem; flex-shrink: 0;">
                <?php if ($authorAvatar !== ''): ?>
                    <?= ImageProcessor::renderPicture($authorAvatar, $authorName, ['width' => 84, 'height' => 84, 'style' => 'width:100%;height:100%;object-fit:cover;', 'picture_class' => 'block w-full h-full']) ?>
                <?php else: ?>
                    <span><?= Security::e(mb_strtoupper(mb_substr($authorName, 0, 1))) ?></span>
                <?php endif; ?>
            </div>
            <div style="flex: 1; min-width: 240px;">
                <h1 style="margin: 0 0 0.25rem; font-size: 2rem; font-weight: 900; color: var(--corp-text);">
                    <?= Security::e($authorName) ?>
                </h1>
                <?php if ($authorJobTitle !== ''): ?>
                    <p style="margin: 0 0 0.5rem; font-size: 0.9rem; font-weight: 700; color: var(--corp-primary);">
                        <?= Security::e($authorJobTitle) ?>
                    </p>
                <?php endif; ?>
                <?php if ($authorBio !== ''): ?>
                    <p style="margin: 0 0 0.75rem; color: var(--corp-text-muted); line-height: 1.6;">
                        <?= Security::e($authorBio) ?>
                    </p>
                <?php endif; ?>
                <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; font-size: 0.85rem;">
                    <span><strong><?= number_format($totalPosts, 0, ',', '.') ?></strong> publicações</span>
                    <?php foreach ($socials as $sLabel => $sUrl):
                        $safe = $sUrl !== '' ? BlockCompiler::sanitizeUrl($sUrl) : '';
                        if ($safe === '') continue;
                    ?>
                        <a href="<?= Security::e($safe) ?>" target="_blank" rel="noopener noreferrer me" style="color: var(--corp-primary); font-weight: 600;">
                            <?= Security::e($sLabel) ?> ↗
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if (empty($posts)): ?>
            <div class="corp-card" style="text-align: center;">
                <p style="color: var(--corp-text-muted); margin: 0;">Nenhum artigo publicado por este autor.</p>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.5rem;">
                <?php foreach ($posts as $idx => $item):
                    $itemPubTs = !empty($item['published_at']) ? (strtotime((string)$item['published_at']) ?: time()) : time();
                ?>
                    <article class="corp-card" style="padding: 1.25rem; display: flex; flex-direction: column; gap: 0.75rem;">
                        <?php if (!empty($item['featured_image'])):
                            $cardImg = ImageProcessor::getResponsiveCardData((string)$item['featured_image'], (string)$item['title'], !empty($item['featured_media_id']) ? (string)$item['featured_media_id'] : null);
                            $loadingAttr = ($idx === 0) ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
                        ?>
                            <a href="/<?= Security::e((string)$item['slug']) ?>/" style="display: block; border-radius: var(--corp-radius); overflow: hidden;">
                                <img src="<?= Security::e($cardImg['src']) ?>"<?= !empty($cardImg['srcset']) ? ' srcset="' . Security::e($cardImg['srcset']) . '" sizes="' . Security::e($cardImg['sizes']) . '"' : '' ?> width="640" height="360" class="corp-blog-thumb" alt="<?= Security::e($cardImg['alt']) ?>" title="<?= Security::e($cardImg['title']) ?>" <?= $loadingAttr ?>>
                            </a>
                        <?php endif; ?>
                        <a href="/<?= Security::e((string)$item['slug']) ?>/" style="font-size: 1.15rem; font-weight: 800; color: var(--corp-text); text-decoration: none; line-height: 1.35;">
                            <?= Security::e((string)$item['title']) ?>
                        </a>
                        <?php if (!empty($item['summary'])): ?>
                            <p style="font-size: 0.9rem; color: var(--corp-text-muted); margin: 0; line-height: 1.5;">
                                <?= Security::e((string)$item['summary']) ?>
                            </p>
                        <?php endif; ?>
                        <span style="font-size: 0.8rem; color: var(--corp-text-muted); margin-top: auto;">
                            <time datetime="<?= date('c', $itemPubTs) ?>"><?= date('d/m/Y', $itemPubTs) ?></time>
                        </span>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav style="display: flex; justify-content: space-between; align-items: center; margin-top: 2rem;">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= $currentPage === 2 ? Security::e($authorSlugUrl) : Security::e($authorSlugUrl . 'page/' . ($currentPage - 1) . '/') ?>" class="corp-btn corp-btn-secondary">&larr; Anterior</a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                    <span style="font-size: 0.88rem; color: var(--corp-text-muted);">Página <?= $currentPage ?> de <?= $totalPages ?></span>
                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= Security::e($authorSlugUrl . 'page/' . ($currentPage + 1) . '/') ?>" class="corp-btn corp-btn-primary">Próxima &rarr;</a>
                    <?php else: ?>
                        <span></span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<?php require __DIR__ . '/footer.php'; ?>
