<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$contactCity = (string)ThemeManager::option('contact_city', 'Simolândia - GO');
$contactEmail = (string)ThemeManager::option('contact_email', 'contato@suainternet.com');
$contactPhone = (string)ThemeManager::option('contact_phone', '+55 (62) 99682-3791');
$brandName = (string)ThemeManager::option('brand_name', $config['app']['name'] ?? 'SuaInternet.COM');
$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$contactPageUrl = $canonicalOrigin . '/contato/';

$contactSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'ContactPage',
            '@id' => $contactPageUrl . '#contactpage',
            'url' => $contactPageUrl,
            'name' => 'Contato & Orçamentos - ' . $brandName,
            'isPartOf' => ['@id' => $canonicalOrigin . '/#website'],
            'mainEntity' => ['@id' => $canonicalOrigin . '/#localbusiness'],
        ],
        [
            '@type' => 'LocalBusiness',
            '@id' => $canonicalOrigin . '/#localbusiness',
            'name' => $brandName,
            'url' => $canonicalOrigin . '/',
            'email' => $contactEmail,
            'telephone' => $contactPhone,
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => $contactCity,
                'addressCountry' => 'BR',
            ],
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $contactPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Contato', 'item' => $contactPageUrl],
            ],
        ],
    ],
];
$contactJson = json_encode($contactSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($contactJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $contactJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';
?>

<div class="max-w-7xl mx-auto px-6 py-20">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-20">
        <div>
            <span class="text-primary font-bold tracking-[0.2em] uppercase text-xs">Fale Conosco</span>
            <h1 class="text-5xl lg:text-6xl font-black leading-tight tracking-tighter mt-4 mb-8">
                Vamos construir o <span class="text-primary">próximo</span> grande projeto juntos.
            </h1>
            <p class="text-muted text-lg leading-relaxed mb-12 max-w-lg">
                Seja uma consultoria rápida ou um projeto de longo prazo, nossa equipe está pronta para ajudar sua
                empresa a escalar através da tecnologia.
            </p>

            <div class="space-y-8">
                <div class="flex items-center gap-6 group">
                    <div class="w-14 h-14 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">location_on</span>
                    </div>
                    <div>
                        <h2 class="font-bold text-white text-lg">Nosso Escritório</h2>
                        <p class="text-muted"><?= Security::e($contactCity) ?></p>
                    </div>
                </div>

                <div class="flex items-center gap-6 group">
                    <div class="w-14 h-14 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">mail</span>
                    </div>
                    <div>
                        <h2 class="font-bold text-white text-lg">Email</h2>
                        <p class="text-muted"><?= Security::e($contactEmail) ?></p>
                    </div>
                </div>

                <div class="flex items-center gap-6 group">
                    <div class="w-14 h-14 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all">
                        <span class="material-symbols-outlined text-3xl">maps_ugc</span>
                    </div>
                    <div>
                        <h2 class="font-bold text-white text-lg">Telefone</h2>
                        <p class="text-muted"><?= Security::e($contactPhone) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="glass-card rounded-[2.5rem] p-10 lg:p-14 border border-white/5 relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-2 bg-primary"></div>
            <h2 class="text-3xl font-bold mb-8">Solicitar Orçamento</h2>

            <div data-contact-wrap>
                <div class="hidden" aria-hidden="true">
                    <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-label="Campo reservado">
                </div>

                <form class="space-y-6" data-contact-form data-form-load-time="<?= time() ?>" method="POST" action="/api/leads/contact" toolname="request_contact" tooldescription="Enviar solicitação de contato comercial ou orçamento para a equipe SuaInternet.COM.">
                    <div class="js-contact-feedback si-form-feedback" role="status"></div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label for="contato-nome" class="text-xs font-bold uppercase tracking-widest text-muted">Nome Completo</label>
                            <input id="contato-nome" type="text" name="nome" required toolparamdescription="Nome completo da pessoa solicitante." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary text-white" placeholder="Seu Nome">
                        </div>
                        <div class="space-y-2">
                            <label for="contato-empresa" class="text-xs font-bold uppercase tracking-widest text-muted">Empresa</label>
                            <input id="contato-empresa" type="text" name="empresa" toolparamdescription="Nome da empresa ou organização (opcional)." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary text-white" placeholder="Sua Empresa">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label for="contato-telefone" class="text-xs font-bold uppercase tracking-widest text-muted">Telefone</label>
                            <input id="contato-telefone" type="tel" name="telefone" toolparamdescription="Número de telefone ou WhatsApp com DDD (opcional)." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary text-white" placeholder="(00) 00000-0000">
                        </div>
                        <div class="space-y-2">
                            <label for="contato-email" class="text-xs font-bold uppercase tracking-widest text-muted">Email</label>
                            <input id="contato-email" type="email" name="email" required toolparamdescription="Endereço de e-mail válido para retorno do contato." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary text-white" placeholder="nome@suaempresa.com.br">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <label for="contato-servico" class="text-xs font-bold uppercase tracking-widest text-muted">Serviço de Interesse</label>
                        <select id="contato-servico" name="servico" toolparamdescription="Categoria do serviço desejado." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary appearance-none text-white">
                            <option class="bg-surface text-white">Desenvolvimento Web</option>
                            <option class="bg-surface text-white">Inteligência Artificial</option>
                            <option class="bg-surface text-white">Consultoria Estratégica</option>
                            <option class="bg-surface text-white">Cyber Security</option>
                            <option class="bg-surface text-white">Outro</option>
                        </select>
                    </div>

                    <div class="space-y-2">
                        <label for="contato-mensagem" class="text-xs font-bold uppercase tracking-widest text-muted">Sua Mensagem</label>
                        <textarea id="contato-mensagem" name="mensagem" required toolparamdescription="Descrição do projeto, dúvida ou necessidade do solicitante." class="w-full bg-white/5 border border-white/10 rounded-xl px-5 py-4 focus:ring-primary focus:border-primary min-h-[150px] text-white" placeholder="Conte-nos brevemente sobre seu projeto..."></textarea>
                    </div>

                    <div class="flex items-center gap-3">
                        <input type="checkbox" name="aceite_novidades" id="aceite_novidades" value="1" toolparamdescription="Consentimento opcional para receber novidades por e-mail e WhatsApp." class="w-5 h-5 rounded border-white/10 bg-white/5 text-primary focus:ring-primary focus:ring-offset-background" checked>
                        <label for="aceite_novidades" class="text-sm text-muted">
                            Aceito receber novidades via email e WhatsApp
                        </label>
                    </div>

                    <button type="submit" class="w-full bg-primary hover:bg-red-700 text-white font-black py-5 rounded-2xl transition-all shadow-xl shadow-primary/30 text-lg uppercase tracking-widest mt-4">
                        Enviar Solicitação
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/footer.php'; ?>
