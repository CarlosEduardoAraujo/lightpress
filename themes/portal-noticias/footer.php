<?php
declare(strict_types=1);
use LightPress\Core\Icon;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$footerDefaultColorMode = (string)ThemeManager::option('default_color_mode', 'dark');
$footerShowThemeToggle = (bool)ThemeManager::option('show_theme_toggle', true);
$footerInitialIsDark = ($footerDefaultColorMode !== 'light');
?>
        </div>
    </main>

    <footer class="w-full bg-carbon-black text-pure-white mt-space-xl pt-space-xl pb-space-lg border-t border-track-asphalt">
        <div class="max-w-[1900px] mx-auto px-margin-mobile md:px-margin flex flex-col gap-space-xl">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-space-lg">
                <div class="lg:col-span-2 flex flex-col gap-space-sm">
                    <div class="flex items-center gap-space-sm">
                        <?php 
                        $siteName = $config['app']['name'] ?? 'SpeedRacing';
                        if (strcasecmp($siteName, 'SpeedRacing') === 0): 
                        ?>
                            <span class="font-headline-sm text-headline-sm uppercase tracking-tighter text-pure-white">SPEED<span class="text-racing-red-text-dark">RACING</span></span>
                        <?php else: ?>
                            <span class="font-headline-sm text-headline-sm uppercase tracking-tighter text-pure-white"><?= Security::e($siteName) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="font-body-md text-body-md text-secondary-fixed max-w-md"><?= Security::e(!empty($config['app']['description']) ? $config['app']['description'] : 'Automobilismo mundial e nacional com rigor técnico, telemetria e bastidores. Credibilidade ininterrupta em notícias desde 2002.') ?></p>
                    <div class="flex items-center gap-space-xs text-data-telemetry font-data-telemetry text-flag-yellow">
                        <?= Icon::svg('verified', 'text-flag-yellow', 18) ?>
                        <span><?= Security::e((string)ThemeManager::option('footer_badge_text', 'Cobertura FIA • CBA • IMSA • ACO')) ?></span>
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <span class="font-label-category text-label-category uppercase tracking-widest text-racing-red-text-dark pb-1">Fórmulas</span>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/formula-1/" aria-label="Notícias da Categoria Fórmula 1">Fórmula 1</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/formula-2/" aria-label="Notícias da Categoria Fórmula 2">Fórmula 2</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/formula-e/" aria-label="Notícias da Categoria Fórmula E">Fórmula E</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/indycar/" aria-label="Notícias da Categoria IndyCar">IndyCar Series</a>
                </div>

                <div class="flex flex-col gap-1">
                    <span class="font-label-category text-label-category uppercase tracking-widest text-racing-red-text-dark pb-1">Turismo &amp; Endurance</span>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/stockcar/" aria-label="Notícias da Categoria Stock Car">Stock Car Pro Series</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/nascar/" aria-label="Notícias da Categoria NASCAR">NASCAR Cup</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/endurance/" aria-label="Notícias da Categoria Endurance (FIA WEC / 24h Le Mans)">FIA WEC / 24h Le Mans</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/categoria/motovelocidade/" aria-label="Notícias da Categoria Motovelocidade">Motovelocidade</a>
                </div>

                <div class="flex flex-col gap-1">
                    <span class="font-label-category text-label-category uppercase tracking-widest text-racing-red-text-dark pb-1">Institucional</span>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/nossa-equipe/">Nossa Equipe Editorial</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/codigo-de-etica/">Código de Ética</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/politica-de-privacidade/">Política de Privacidade</a>
                    <a class="font-body-sm text-body-sm text-surface-container hover:text-racing-red-text-dark transition-colors py-1 inline-block" href="/contato/">Fale Conosco / Anuncie</a>
                </div>
            </div>

            <div class="w-full h-px bg-track-asphalt"></div>

            <div class="flex flex-col sm:flex-row items-center justify-between gap-space-sm font-label-meta text-label-meta text-secondary-fixed-dim">
                <div class="flex flex-col gap-1 text-center sm:text-left">
                    <span>© 2002–<?= date('Y') ?> <?= Security::e((string)ThemeManager::option('footer_copyright_company', ($config['app']['name'] ?? 'SpeedRacing') . ' Comunicação Ltda.')) ?> Todos os direitos reservados.</span>
                    <span>
                        <a href="https://suainternet.com" target="_blank" rel="noopener noreferrer nofollow" class="hover:text-pure-white hover:underline transition-colors">Powered by Light Press - SuaInternet.COM</a>
                    </span>
                </div>
                <div class="flex flex-wrap items-center justify-center sm:justify-end gap-space-md">
                    <a class="hover:text-pure-white transition-colors" href="/termos-de-uso/">Termos de Uso</a>
                    <a class="hover:text-pure-white transition-colors" href="/politica-de-privacidade/">Privacidade</a>
                    <a class="hover:text-pure-white transition-colors" href="/feed.xml">RSS Feed</a>
                    <?php if ($footerShowThemeToggle): ?>
                        <button type="button"
                                data-theme-toggle
                                aria-label="<?= $footerInitialIsDark ? 'Mudar para tema claro' : 'Mudar para tema escuro' ?>"
                                aria-pressed="<?= $footerInitialIsDark ? 'true' : 'false' ?>"
                                title="<?= $footerInitialIsDark ? 'Mudar para tema claro' : 'Mudar para tema escuro' ?>"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-carbon-surface hover:bg-[#252b36] text-pure-white border border-[#2f3744] hover:border-racing-red-text-dark transition-colors cursor-pointer">
                            <span data-theme-icon class="inline-flex items-center text-flag-yellow"><?= Icon::svg($footerInitialIsDark ? 'light_mode' : 'dark_mode', 'w-3.5 h-3.5', 14) ?></span>
                            <span data-theme-label="long" class="text-[11px] font-label-category uppercase tracking-wider leading-none"><?= $footerInitialIsDark ? 'Tema Claro' : 'Tema Escuro' ?></span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </footer>
    <?php \LightPress\Core\Hook::doAction('frontend_footer'); ?>
</body>
</html>
