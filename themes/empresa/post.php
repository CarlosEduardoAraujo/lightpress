<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\PostService;
use LightPress\Core\Security;
use LightPress\Core\Seo;
use LightPress\Core\ThemeManager;

require __DIR__ . '/header.php';

$post = isset($post) && is_array($post) ? $post : [];
$authorName = trim((string)($post['author_name'] ?? 'Equipe'));
if ($authorName === '') {
    $authorName = 'Equipe';
}
$authorUsername = trim((string)($post['author_username'] ?? ''));
$authorUrl = $authorUsername !== '' ? '/autor/' . rawurlencode($authorUsername) . '/' : '';
$authorAvatar = trim((string)($post['author_avatar'] ?? ''));
$authorBio = trim((string)($post['author_bio'] ?? ''));
$authorJobTitle = trim((string)($post['author_job_title'] ?? ''));
$authorSocialUrls = Seo::collectSocialUrls($post, 'author_social_');
$postCategorySlug = trim((string)($post['category'] ?? ''));
$postCategoryLabel = $postCategorySlug !== '' ? Seo::resolveCategoryName($postCategorySlug) : '';
$pubTs = !empty($post['published_at']) ? strtotime((string)$post['published_at']) : false;
$modTs = !empty($post['updated_at']) ? strtotime((string)$post['updated_at']) : false;
$showUpdatedBadge = ($pubTs !== false && $modTs !== false && ($modTs - $pubTs) > 300);
$takeaways = PostService::parseKeyTakeaways($post['key_takeaways'] ?? null);

$whatsapp = BlockCompiler::sanitizeUrl((string)ThemeManager::option('contact_whatsapp', ''));
$email = (string)ThemeManager::option('contact_email', '');
$phone = (string)ThemeManager::option('contact_phone', '');
?>

<main class="corp-section">
    <div class="corp-container">
        <div class="corp-layout-sidebar">
            <!-- Artigo Principal -->
            <article <?= empty($isPreview) ? 'data-view-endpoint="/api/view/' . (int)$post['id'] . '"' : '' ?>>
                <div style="margin-bottom: 2rem;">
                    <nav aria-label="Breadcrumb" style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem; font-size: 0.85rem; color: var(--corp-text-muted); margin-bottom: 0.85rem;">
                        <a href="/" style="color: inherit; text-decoration: none;">Home</a>
                        <span aria-hidden="true">/</span>
                        <a href="/blog/" style="color: inherit; text-decoration: none;">Blog</a>
                        <?php if ($postCategorySlug !== ''): ?>
                            <span aria-hidden="true">/</span>
                            <a href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/" style="color: var(--corp-primary); font-weight: 700; text-decoration: none;">
                                <?= Security::e($postCategoryLabel) ?>
                            </a>
                        <?php endif; ?>
                        <span aria-hidden="true">/</span>
                        <span style="color: var(--corp-text); font-weight: 600;"><?= Security::e((string)$post['title']) ?></span>
                    </nav>
                    <?php if ($postCategorySlug !== ''): ?>
                        <div style="margin-bottom: 0.75rem;">
                            <a href="/categoria/<?= Security::e(rawurlencode($postCategorySlug)) ?>/" class="corp-blog-tag" style="text-decoration: none; display: inline-block;">
                                <?= Security::e($postCategoryLabel) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    <h1 style="font-size: 2.5rem; font-weight: 900; line-height: 1.2; letter-spacing: -0.02em; color: var(--corp-text); margin: 0 0 1rem;">
                        <?= Security::e($post['title']) ?>
                    </h1>

                    <?php if (!empty($post['summary'])): ?>
                        <p style="font-size: 1.2rem; color: var(--corp-text-muted); line-height: 1.5; margin-bottom: 1.25rem;">
                            <?= Security::e($post['summary']) ?>
                        </p>
                    <?php endif; ?>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; font-size: 0.88rem; color: var(--corp-text-muted); border-top: 1px solid var(--corp-border); border-bottom: 1px solid var(--corp-border); padding: 0.75rem 0;">
                        <span>Por <?php if ($authorUrl !== ''): ?><a href="<?= Security::e($authorUrl) ?>" style="color: inherit; font-weight: 700; text-decoration: underline;"><?= Security::e($authorName) ?></a><?php else: ?><strong><?= Security::e($authorName) ?></strong><?php endif; ?></span>
                        <span>&bull;</span>
                        <time datetime="<?= date('c', $pubTs ?: time()) ?>">Publicado em <?= date('d/m/Y', $pubTs ?: time()) ?></time>
                        <?php if ($showUpdatedBadge): ?>
                            <span>&bull;</span>
                            <time datetime="<?= date('c', $modTs ?: time()) ?>">Atualizado em <?= date('d/m/Y \à\s H:i', $modTs ?: time()) ?></time>
                        <?php endif; ?>
                        <span>&bull;</span>
                        <span><?= (int)($readingTime ?? 3) ?> min de leitura</span>
                    </div>
                </div>

                <?php if (!empty($post['featured_image'])): ?>
                    <div style="margin-bottom: 2.5rem; border-radius: var(--corp-radius); overflow: hidden; box-shadow: var(--corp-shadow);">
                        <?= ImageProcessor::renderPicture(
                            $post['featured_image'],
                            $post['title'],
                            [
                                'style' => 'width: 100%; height: auto; display: block;',
                                'loading' => 'eager',
                                'picture_class' => 'block w-full',
                            ],
                            $post['featured_media_id'] ?? null
                        ) ?>
                    </div>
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

                <?php $renderedPostHtml = BlockCompiler::ensureHeadingAnchors((string)($post['content_html'] ?? '')); ?>
                <?= Seo::renderTocHtml($renderedPostHtml, 4) ?>
                <div class="corp-content" style="font-size: 1.08rem; line-height: 1.75; color: var(--corp-text);">
                    <?= $renderedPostHtml ?>
                </div>

                <!-- Author Box E-E-A-T -->
                <aside class="corp-card" style="margin-top: 2.5rem; display: flex; flex-wrap: wrap; gap: 1.25rem; align-items: center;" aria-labelledby="corp-author-heading">
                    <div style="width: 72px; height: 72px; border-radius: 999px; overflow: hidden; background: var(--corp-surface); border: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.5rem; flex-shrink: 0;">
                        <?php if ($authorAvatar !== ''): ?>
                            <?php if ($authorUrl !== ''): ?>
                                <a href="<?= Security::e($authorUrl) ?>" style="display: block; width: 100%; height: 100%;" aria-label="<?= Security::e($authorName) ?>">
                                    <?= ImageProcessor::renderPicture($authorAvatar, $authorName, ['width' => 72, 'height' => 72, 'style' => 'width:100%;height:100%;object-fit:cover;', 'picture_class' => 'block w-full h-full']) ?>
                                </a>
                            <?php else: ?>
                                <?= ImageProcessor::renderPicture($authorAvatar, $authorName, ['width' => 72, 'height' => 72, 'style' => 'width:100%;height:100%;object-fit:cover;', 'picture_class' => 'block w-full h-full']) ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <span><?= Security::e(mb_strtoupper(mb_substr($authorName, 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="flex: 1; min-width: 220px;">
                        <h2 id="corp-author-heading" style="font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--corp-primary); font-weight: 800; margin: 0 0 0.25rem;">
                            Sobre o Autor
                        </h2>
                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem;">
                            <h3 style="font-size: 1.2rem; font-weight: 800; margin: 0; color: var(--corp-text);">
                                <?php if ($authorUrl !== ''): ?>
                                    <a href="<?= Security::e($authorUrl) ?>" style="color: inherit; text-decoration: none;"><?= Security::e($authorName) ?></a>
                                <?php else: ?>
                                    <?= Security::e($authorName) ?>
                                <?php endif; ?>
                            </h3>
                            <?php if ($authorJobTitle !== ''): ?>
                                <span style="font-size: 0.78rem; font-weight: 700; color: var(--corp-text-muted);">&bull; <?= Security::e($authorJobTitle) ?></span>
                            <?php endif; ?>
                        </div>
                        <p style="margin: 0 0 0.5rem; font-size: 0.92rem; color: var(--corp-text-muted); line-height: 1.55;">
                            <?= Security::e($authorBio !== '' ? $authorBio : 'Conteúdo técnico e institucional produzido pela nossa equipe editorial.') ?>
                        </p>
                        <?php if ($authorUrl !== '' || !empty($authorSocialUrls)): ?>
                            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; font-size: 0.82rem;">
                                <?php if ($authorUrl !== ''): ?>
                                    <a href="<?= Security::e($authorUrl) ?>" style="color: var(--corp-primary); font-weight: 700; text-decoration: none;">Ver todos os artigos &rarr;</a>
                                <?php endif; ?>
                                <?php foreach ($authorSocialUrls as $sUrl):
                                    $netLabel = str_contains($sUrl, 'linkedin.com') ? 'LinkedIn' : (str_contains($sUrl, 'instagram.com') ? 'Instagram' : 'X / Twitter');
                                ?>
                                    <a href="<?= Security::e($sUrl) ?>" target="_blank" rel="noopener noreferrer me" style="color: var(--corp-text-muted); text-decoration: underline;"><?= Security::e($netLabel) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </aside>
            </article>

            <!-- Barra Lateral com Cartão de Contato -->
            <aside style="display: flex; flex-direction: column; gap: 2rem;">
                <div class="corp-card" style="background: linear-gradient(135deg, var(--corp-surface), var(--corp-bg));">
                    <h2 style="font-size: 1.15rem; font-weight: 800; margin-bottom: 0.5rem; color: var(--corp-text);">
                        Precisa de apoio técnico?
                    </h2>
                    <p style="font-size: 0.9rem; color: var(--corp-text-muted); margin-bottom: 1.25rem;">
                        Nossos consultores estão disponíveis para avaliar sua operação e apresentar uma proposta sob medida.
                    </p>

                    <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                        <?php if (!empty($whatsapp)): ?>
                            <a href="<?= Security::e($whatsapp) ?>" target="_blank" rel="noopener noreferrer" class="corp-btn corp-btn-primary" style="width: 100%; box-sizing: border-box;">
                                💬 Conversar no WhatsApp
                            </a>
                        <?php endif; ?>
                        <a href="/contato/" class="corp-btn corp-btn-secondary" style="width: 100%; box-sizing: border-box;">
                            ✉️ Solicitar Orçamento
                        </a>
                    </div>
                </div>

                <?php if (!empty($relatedPosts)): ?>
                    <div class="corp-card">
                        <h2 style="font-size: 0.95rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 1rem; color: var(--corp-text);">
                            Artigos Relacionados
                        </h2>
                        <div style="display: flex; flex-direction: column; gap: 1rem;">
                            <?php foreach ($relatedPosts as $rel):
                                $relPubTs = !empty($rel['published_at']) ? (strtotime((string)$rel['published_at']) ?: time()) : time();
                            ?>
                                <a href="/<?= Security::e($rel['slug']) ?>/" style="text-decoration: none; color: inherit; display: block;">
                                    <h3 style="font-size: 0.95rem; font-weight: 700; margin: 0 0 0.25rem; color: var(--corp-text); line-height: 1.35;">
                                        <?= Security::e($rel['title']) ?>
                                    </h3>
                                    <span style="font-size: 0.78rem; color: var(--corp-text-muted);">
                                        <time datetime="<?= date('c', $relPubTs) ?>"><?= date('d/m/Y', $relPubTs) ?></time>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</main>

<?php require __DIR__ . '/footer.php'; ?>
