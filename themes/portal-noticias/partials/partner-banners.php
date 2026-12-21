<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$partnerSlots = [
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
            '/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif'
        )),
        'url' => BlockCompiler::sanitizeUrl((string)ThemeManager::option(
            'partner_banner_2_link',
            'https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&nodl_android=1'
        )),
        'alt' => 'Livro Um Bloqueio de Natal — Parceiro SpeedRacing',
        'width' => 578,
        'height' => 925,
    ],
];
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-space-md items-start">
<?php
foreach ($partnerSlots as $slot):
    if ($slot['image'] === '' || $slot['url'] === '') {
        continue;
    }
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
