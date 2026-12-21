<?php
declare(strict_types=1);

use LightPress\Core\BlockCompiler;
use LightPress\Core\Hook;
use LightPress\Core\Icon;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$brandName = (string)ThemeManager::option('brand_name', $config['app']['name'] ?? 'SuaInternet.COM');
if (trim($brandName) === '') {
    $brandName = (string)($config['app']['name'] ?? 'SuaInternet.COM');
}
$contactEmail = (string)ThemeManager::option('contact_email', 'contato@suainternet.com');
$youtubeUrl = BlockCompiler::sanitizeUrl((string)ThemeManager::option('social_youtube_url', 'https://www.youtube.com/@carloseduardoaraujo')) ?: 'https://www.youtube.com/@carloseduardoaraujo';
$techLabUrl = BlockCompiler::sanitizeUrl((string)ThemeManager::option('social_techlab_url', 'https://chat.suatechlab.com.br/?invite=inv_1jsndp')) ?: 'https://chat.suatechlab.com.br/?invite=inv_1jsndp';
$InstagramUrl = BlockCompiler::sanitizeUrl((string)ThemeManager::option('social_instagram_url', 'https://www.instagram.com/suainternetcom/')) ?: 'https://www.instagram.com/suainternetcom/';
$githubUrl = BlockCompiler::sanitizeUrl((string)ThemeManager::option('social_github_url', 'https://github.com/CarlosEduardoAraujo')) ?: 'https://github.com/CarlosEduardoAraujo';
$footerDesc = (string)ThemeManager::option('footer_description', 'Agência de Engenharia Web, Core Web Vitals, Segurança (Cloudflare/Nginx) e IA — atendimento em todo o Brasil.');
$footerCopy = (string)ThemeManager::option('footer_copyright', '© 2026 SuaInternet.COM. Todos os direitos reservados. Elevando o padrão da tecnologia digital.');
?>
</main>

<footer class="bg-[#080808] border-t border-white/5 pt-16 pb-8">
    <div class="max-w-7xl mx-auto px-6">
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-12 mb-16">
            <div class="flex flex-col gap-6">
                <div class="flex items-center gap-3">
                    <div class="flex h-8 w-8 items-center justify-center rounded bg-primary text-white">
                        <?= Icon::svg('bolt', 'w-5 h-5', 20) ?>
                    </div>
                    <h2 class="text-lg font-bold"><?= Security::e($brandName) ?></h2>
                </div>
                <p class="text-muted text-sm leading-relaxed">
                    <?= Security::e($footerDesc) ?>
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="<?= Security::e($githubUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Perfil oficial no GitHub" class="h-10 w-10 rounded-lg border border-white/10 flex items-center justify-center hover:bg-primary hover:text-white transition-all">
                        <?= Icon::svg('github', 'w-5 h-5', 20) ?>
                    </a>
                    <a href="<?= Security::e($youtubeUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Canal no YouTube" class="h-10 w-10 rounded-lg border border-white/10 flex items-center justify-center hover:bg-primary hover:text-white transition-all">
                        <?= Icon::svg('live_tv', 'w-5 h-5', 20) ?>
                    </a>
                    <a href="mailto:<?= Security::e($contactEmail) ?>" aria-label="Enviar e-mail" class="h-10 w-10 rounded-lg border border-white/10 flex items-center justify-center hover:bg-primary hover:text-white transition-all">
                        <?= Icon::svg('alternate_email', 'w-5 h-5', 20) ?>
                    </a>
                    <a href="<?= Security::e($techLabUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Comunidade Sua Tech Lab" class="h-10 w-10 rounded-lg border border-white/10 flex items-center justify-center hover:bg-primary hover:text-white transition-all">
                        <?= Icon::svg('phone_in_talk', 'w-5 h-5', 20) ?>
                    </a>
                    <a href="<?= Security::e($InstagramUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="Perfil no Instagram" class="h-10 w-10 rounded-lg border border-white/10 flex items-center justify-center hover:bg-primary hover:text-white transition-all">
                        <?= Icon::svg('instagram', 'w-5 h-5', 20) ?>
                    </a>
                </div>
            </div>

            <div>
                <h3 class="text-white font-bold text-sm uppercase tracking-widest border-l-2 border-primary pl-3 mb-6">Links Rápidos</h3>
                <nav class="flex flex-col gap-3">
                    <a href="/" class="text-muted hover:text-primary transition-colors text-sm">Home</a>
                    <a href="/lightpress/" class="text-muted hover:text-primary transition-colors text-sm inline-flex items-center gap-1.5">
                        LightPress
                        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-700 text-white leading-none">CMS</span>
                    </a>
                    <a href="/jornadas/" class="text-muted hover:text-primary transition-colors text-sm inline-flex items-center gap-1.5">
                        Jornadas
                        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-red-600 text-white leading-none">Novo</span>
                    </a>
                    <a href="/servicos/" class="text-muted hover:text-primary transition-colors text-sm">Serviços</a>
                    <a href="/portfolio/" class="text-muted hover:text-primary transition-colors text-sm">Portfolio</a>
                    <a href="/blog/" class="text-muted hover:text-primary transition-colors text-sm">Blog</a>
                </nav>
            </div>

            <div>
                <h3 class="text-white font-bold text-sm uppercase tracking-widest border-l-2 border-primary pl-3 mb-6">Especialidades</h3>
                <nav class="flex flex-col gap-3 text-muted text-sm">
                    <a href="/otimizacao-core-web-vitals/" class="hover:text-primary transition-colors">Otimização Core Web Vitals</a>
                    <a href="/criacao-de-sites-para-advogados/" class="hover:text-primary transition-colors">Sites para Advogados</a>
                    <a href="/criacao-de-sites-para-medicos/" class="hover:text-primary transition-colors">Sites para Médicos</a>
                    <a href="/modernizacao-de-legado-com-ia/" class="hover:text-primary transition-colors">Modernização de Legado</a>
                    <a href="/servicos/" class="hover:text-primary transition-colors">Todos os Serviços</a>
                </nav>
            </div>

            <div>
                <h3 class="text-white font-bold text-sm uppercase tracking-widest border-l-2 border-primary pl-3 mb-6">Ferramentas</h3>
                <nav class="flex flex-col gap-3 text-muted text-sm">
                    <a href="/conversor-jpg-webp/" class="text-muted hover:text-primary transition-colors inline-flex items-center gap-1.5">
                        <span>Conversor JPG para WebP</span>
                        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-700 text-white leading-none">Grátis</span>
                    </a>
                    <a href="/upscaler-imagem/" class="text-muted hover:text-primary transition-colors inline-flex items-center gap-1.5">
                        <span>Upscaler de Imagens IA</span>
                        <span class="text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-700 text-white leading-none">IA</span>
                    </a>
                    <a href="/gerador-de-senhas-seguras/" class="hover:text-primary transition-colors">Gerador de Senhas</a>
                    <a href="/melhorador-de-prompts/" class="hover:text-primary transition-colors">Melhorador de Prompts</a>
                </nav>
            </div>

            <div>
                <h3 class="text-white font-bold text-sm uppercase tracking-widest border-l-2 border-primary pl-3 mb-6">Newsletter</h3>
                <p class="text-muted text-sm mb-4">Assine para receber novidades sobre IA e Web Dev.</p>
                <div data-newsletter-wrap>
                    <div class="hidden" aria-hidden="true">
                        <input type="text" name="website" tabindex="-1" autocomplete="off" value="" aria-label="Campo reservado">
                    </div>
                    <form method="POST" action="/api/leads/newsletter" data-newsletter-form data-origin="footer" toolname="subscribe_newsletter" tooldescription="Inscrever um endereço de e-mail na newsletter para receber novidades sobre IA e desenvolvimento web." class="space-y-2">
                        <div class="flex w-full items-stretch rounded-lg h-12 overflow-hidden border border-white/10 bg-surface/50">
                            <input type="email" name="email" required placeholder="Seu e-mail" aria-label="Endereço de e-mail para newsletter" toolparamdescription="Endereço de e-mail válido para receber a newsletter." class="bg-transparent border-none focus:ring-0 text-white px-4 text-sm w-full placeholder:text-gray-500">
                            <button type="submit" aria-label="Inscrever-se na newsletter" class="bg-primary hover:bg-red-700 transition-colors px-4 flex items-center justify-center text-white">
                                <?= Icon::svg('send', 'w-5 h-5 text-white', 20) ?>
                            </button>
                        </div>
                        <p class="js-newsletter-msg text-xs hidden"></p>
                    </form>
                </div>
            </div>
        </div>

        <div class="pt-8 border-t border-white/5 flex flex-col md:flex-row justify-between items-center gap-6 text-xs text-muted">
            <p><?= Security::e($footerCopy) ?></p>
            <div class="flex flex-wrap justify-center gap-6">
                <a href="/sobre-e-editorial/" class="hover:text-white transition-colors">Sobre e Linha Editorial</a>
                <a href="/termos-de-uso/" class="hover:text-white transition-colors">Termos de Uso</a>
                <a href="/politica-de-privacidade/" class="hover:text-white transition-colors">Política de Privacidade</a>
                <a href="/contato/" class="hover:text-white transition-colors">Fale Conosco</a>
            </div>
        </div>
    </div>
</footer>
<?php Hook::doAction('frontend_footer'); ?>
</body>
</html>
