<?php
declare(strict_types=1);

use LightPress\Core\AffiliateManager;
use LightPress\Core\BlockCompiler;
use LightPress\Core\Icon;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$rawPartnerSlots = [
    [
        'image' => BlockCompiler::sanitizeImageUrl((string)ThemeManager::option(
            'partner_banner_image',
            '/uploads/2026/10/banner-vertical-qr-site.avif'
        )),
        'url' => BlockCompiler::sanitizeUrl((string)ThemeManager::option(
            'partner_banner_link',
            'https://suainternet.com/jornadas/'
        )),
        'alt' => 'Parceiro Oficial SpeedRacing',
        'width' => 400,
        'height' => 716,
    ],
    [
        'image' => BlockCompiler::sanitizeImageUrl((string)ThemeManager::option(
            'partner_banner_2_image',
            ''
        )),
        'url' => BlockCompiler::sanitizeUrl((string)ThemeManager::option(
            'partner_banner_2_link',
            ''
        )),
        'alt' => 'Parceiro Oficial SpeedRacing',
        'width' => 400,
        'height' => 400,
    ],
];

$partnerSlots = array_values(array_filter(
    $rawPartnerSlots,
    static fn(array $slot): bool => $slot['image'] !== '' && $slot['url'] !== ''
));

$affiliateContextCategory = (isset($affiliateCategorySlug) && is_string($affiliateCategorySlug))
    ? $affiliateCategorySlug
    : '';
$affiliateData = AffiliateManager::getActiveFrontendData(
    $affiliateContextCategory,
    AffiliateManager::DEFAULT_DISPLAY_LIMIT
);
unset($affiliateCategorySlug);
?>
<?php if (!empty($partnerSlots)): ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-space-md items-start">
<?php
foreach ($partnerSlots as $slot):
    $isExternal = str_starts_with($slot['url'], 'http://') || str_starts_with($slot['url'], 'https://');
    ?>
<div class="w-full max-w-[360px] lg:max-w-none mx-auto rounded-xl overflow-hidden border border-subtle-border dark:border-[#2a303c] bg-pure-white dark:bg-carbon-surface shadow-xs p-space-sm flex flex-col items-center">
    <div class="w-full flex items-center justify-between pb-2 px-1 text-[10px] font-label-category uppercase tracking-widest text-secondary dark:text-secondary-fixed-dim">
        <span>Publicidade</span>
        <span class="text-racing-red-text dark:text-racing-red-text-dark font-bold">Parceiro Oficial</span>
    </div>
    <a href="<?= Security::e($slot['url']) ?>"<?= $isExternal ? ' target="_blank" rel="noopener noreferrer nofollow sponsored"' : '' ?> class="w-full block rounded-lg overflow-hidden group shadow-2xs hover:opacity-95 transition-opacity" title="<?= Security::e($slot['alt']) ?>">
        <picture>
            <img src="<?= Security::e($slot['image']) ?>" alt="<?= Security::e($slot['alt']) ?>" width="<?= $slot['width'] ?>" height="<?= $slot['height'] ?>" class="w-full h-auto object-cover rounded-lg group-hover:scale-[1.02] transition-transform duration-300" loading="lazy">
        </picture>
    </a>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($affiliateData['should_render']): ?>
<section aria-label="<?= Security::e($affiliateData['section_title'] !== '' ? $affiliateData['section_title'] : 'Afiliados') ?>" class="w-full max-w-[360px] sm:max-w-none mx-auto rounded-xl border border-subtle-border dark:border-[#2a303c] bg-pure-white dark:bg-carbon-surface shadow-xs p-space-md flex flex-col gap-space-sm">
    <div class="w-full flex items-center justify-between px-0.5 text-[10px] font-label-category uppercase tracking-widest text-secondary dark:text-secondary-fixed-dim">
        <span><?= Security::e($affiliateData['section_label']) ?></span>
        <span class="text-racing-red-text dark:text-racing-red-text-dark font-bold"><?= Security::e($affiliateData['section_badge']) ?></span>
    </div>

    <?php if ($affiliateData['section_title'] !== ''): ?>
    <div class="flex items-center gap-2 pb-1 border-b border-subtle-border/70 dark:border-[#2a303c]">
        <span class="w-2 h-4 bg-racing-red rounded-sm shrink-0"></span>
        <h2 class="font-headline-sm text-body-md font-bold text-carbon-black dark:text-pure-white leading-tight">
            <?= Security::e($affiliateData['section_title']) ?>
        </h2>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-space-sm items-stretch">
        <?php foreach ($affiliateData['items'] as $affItem):
            $affTitle = $affItem['title'];
            $affCta = $affItem['cta_text'] !== '' ? $affItem['cta_text'] : $affiliateData['default_cta'];
            $affAlt = $affTitle !== '' ? $affTitle : ($affiliateData['section_title'] !== '' ? $affiliateData['section_title'] : 'Oferta Recomendada');
            $usePicturePipeline = $affItem['media_id'] !== '';
            if (!$usePicturePipeline && str_starts_with($affItem['image'], '/uploads/')) {
                $webpCandidate = ImageProcessor::toWebpUrl($affItem['image']);
                $docRoot = dirname(__DIR__, 3) . '/public';
                $usePicturePipeline = is_file($docRoot . $webpCandidate);
            }
        ?>
        <a href="<?= Security::e($affItem['url']) ?>"
           target="_blank"
           rel="noopener noreferrer nofollow sponsored"
           title="<?= Security::e($affAlt) ?>"
           class="group rounded-lg border border-subtle-border dark:border-[#252b36] bg-canvas-cream dark:bg-[#151920] hover:border-racing-red/60 dark:hover:border-racing-red/60 p-space-sm flex flex-col gap-space-sm transition-all shadow-2xs hover:shadow-sm">
            <div class="w-full rounded-md overflow-hidden bg-pure-white dark:bg-carbon-black flex items-center justify-center p-1.5 min-h-[140px]">
                <?php if ($usePicturePipeline): ?>
                    <?= ImageProcessor::renderPicture(
                        $affItem['image'],
                        $affAlt,
                        [
                            'class' => 'w-full h-auto max-h-56 object-contain rounded group-hover:scale-[1.03] transition-transform duration-300',
                            'width' => 340,
                            'height' => 224,
                            'loading' => 'lazy',
                            'decoding' => 'async',
                            'sizes' => '(max-width: 639px) 88vw, 320px',
                            'picture_class' => 'w-full flex items-center justify-center',
                        ],
                        $affItem['media_id'] !== '' ? $affItem['media_id'] : null
                    ) ?>
                <?php else: ?>
                    <picture class="w-full flex items-center justify-center">
                        <img src="<?= Security::e($affItem['image']) ?>"
                             alt="<?= Security::e($affAlt) ?>"
                             width="340"
                             height="224"
                             loading="lazy"
                             decoding="async"
                             class="w-full h-auto max-h-56 object-contain rounded group-hover:scale-[1.03] transition-transform duration-300">
                    </picture>
                <?php endif; ?>
            </div>

            <?php if ($affTitle !== ''): ?>
            <span class="font-headline-sm text-body-sm sm:text-body-md font-bold text-carbon-black dark:text-pure-white group-hover:text-racing-red-text dark:group-hover:text-racing-red-text-dark line-clamp-2 leading-snug transition-colors px-0.5">
                <?= Security::e($affTitle) ?>
            </span>
            <?php endif; ?>

            <span class="mt-auto w-full py-2 px-space-sm rounded-lg bg-racing-red group-hover:bg-tertiary text-pure-white font-label-category text-label-category uppercase tracking-wider font-bold flex items-center justify-center gap-1.5 transition-colors">
                <span><?= Security::e($affCta) ?></span>
                <?= Icon::svg('open_in_new', 'text-pure-white', 14) ?>
            </span>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
