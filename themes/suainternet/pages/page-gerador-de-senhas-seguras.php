<?php
declare(strict_types=1);

use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'https://suainternet.com'), '/');
$pwdPageUrl = $canonicalOrigin . '/gerador-de-senhas-seguras/';
$pwdSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebApplication',
            '@id' => $pwdPageUrl . '#app',
            'name' => 'Gerador de Senhas Fortes e Seguras - SuaInternet.COM',
            'url' => $pwdPageUrl,
            'applicationCategory' => 'SecurityApplication',
            'operatingSystem' => 'All',
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BRL'],
            'description' => 'Gerador gratuito de senhas fortes e aleatórias com processamento 100% local no navegador.',
        ],
        [
            '@type' => 'BreadcrumbList',
            '@id' => $pwdPageUrl . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $canonicalOrigin . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ferramentas', 'item' => $canonicalOrigin . '/ferramentas/'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Gerador de Senhas Seguras', 'item' => $pwdPageUrl],
            ],
        ],
    ],
];
$pwdJson = json_encode($pwdSchema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($pwdJson !== false) {
    $extraHeadHtml = ($extraHeadHtml ?? '') . "\n<script type=\"application/ld+json\">\n" . $pwdJson . "\n</script>";
}
if (isset($seoContext) && is_array($seoContext)) {
    $seoContext['custom_breadcrumb'] = true;
}

require dirname(__DIR__) . '/header.php';

$options = [
    'uppercase' => 'Maiúsculas',
    'lowercase' => 'Minúsculas',
    'numbers' => 'Números',
    'symbols' => 'Símbolos',
];

$reasons = [
    ['icon' => 'verified_user', 'title' => 'Anti-Brute Force', 'desc' => 'Dificulte ataques de tentativa e erro por softwares maliciosos.'],
    ['icon' => 'shield', 'title' => 'Proteção de Dados', 'desc' => 'Evite o acesso não autorizado às suas informações críticas.'],
    ['icon' => 'privacy_tip', 'title' => 'Privacidade Total', 'desc' => 'Suas senhas nunca saem do seu computador ou servidor.'],
];

$tips = [
    'Utilize senhas exclusivas para cada site',
    'Considere frases longas (Passphrases)',
    'Ative a Autenticação de 2 Fatores (MFA)',
    'Não armazene senhas em locais de texto puro',
];
?>

<div class="relative min-h-screen overflow-hidden text-white">
    <div class="absolute top-0 left-0 w-full h-full gradient-mesh opacity-30 -z-10"></div>
    <div class="absolute -top-24 -right-24 w-96 h-96 bg-primary/10 rounded-full blur-[120px] -z-10"></div>
    <div class="absolute bottom-1/4 -left-24 w-72 h-72 bg-primary/5 rounded-full blur-[100px] -z-10"></div>

    <div class="max-w-7xl mx-auto px-6 py-20 lg:py-32">
        <div class="flex flex-col gap-4 mb-16 max-w-3xl">
            <span class="text-primary font-bold tracking-[0.2em] text-xs uppercase inline-flex items-center gap-2">
                <span class="w-8 h-px bg-primary"></span>
                Segurança Digital
            </span>
            <h1 class="text-5xl lg:text-7xl font-black leading-tight tracking-tighter">
                Gerador de <span class="text-primary italic">Senhas Fortes</span>
            </h1>
            <div class="h-1.5 w-24 bg-primary rounded-full mt-2"></div>
            <p class="text-muted text-xl mt-6 leading-relaxed">
                Proteja suas contas e dados com combinações impossíveis de quebrar, geradas localmente no seu navegador para total privacidade.
            </p>
        </div>

        <div class="glass-card p-10 rounded-[2.5rem] border border-white/10 shadow-2xl mb-24 relative overflow-hidden group">
            <div class="absolute -right-20 -bottom-20 w-40 h-40 bg-primary/5 blur-[80px]"></div>

            <div class="grid lg:grid-cols-2 gap-16 relative z-10">
                <div class="space-y-10">
                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <label for="length" class="font-bold text-lg">Tamanho da Senha:</label>
                            <span id="lengthVal" class="text-3xl font-black text-primary">12</span>
                        </div>
                        <input type="range" id="length" min="8" max="64" value="12" class="w-full h-2 bg-white/10 rounded-lg appearance-none cursor-pointer accent-primary">
                    </div>

                    <div class="grid sm:grid-cols-2 gap-6">
                        <?php foreach ($options as $id => $label): ?>
                            <label class="flex items-center gap-3 cursor-pointer group/opt">
                                <div class="relative w-6 h-6">
                                    <input type="checkbox" id="<?= Security::e($id) ?>" checked class="peer appearance-none w-6 h-6 border-2 border-white/20 rounded-md checked:border-primary checked:bg-primary/20 transition-all">
                                    <span class="material-symbols-outlined absolute top-0 left-0 text-primary opacity-0 peer-checked:opacity-100 text-sm w-full h-full flex items-center justify-center font-bold">check</span>
                                </div>
                                <span class="group-hover/opt:text-primary transition-colors"><?= Security::e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" id="btn-generate-password" class="w-full bg-primary hover:bg-red-700 py-5 rounded-2xl font-black text-lg transition-all transform hover:scale-[1.02] active:scale-95 shadow-xl shadow-primary/20 flex items-center justify-center gap-3">
                        <span class="material-symbols-outlined font-bold">refresh</span>
                        GERAR SENHA SEGURA
                    </button>
                </div>

                <div class="flex flex-col justify-center gap-6">
                    <label for="result" class="text-muted font-bold uppercase tracking-widest text-xs">Resultado:</label>
                    <div class="relative">
                        <textarea id="result" readonly rows="2" class="w-full p-8 rounded-3xl bg-black/40 border-2 border-white/5 text-primary text-3xl font-black tracking-widest text-center resize-none transition-all focus:border-primary/50 overflow-hidden break-all" placeholder="*************"></textarea>

                        <div id="copyBadge" class="absolute -top-4 left-1/2 -translate-x-1/2 bg-green-500 text-white text-[10px] font-black uppercase px-3 py-1 rounded-full opacity-0 translate-y-2 transition-all pointer-events-none">
                            Copiado com sucesso!
                        </div>
                    </div>

                    <button type="button" id="btn-copy-password" class="w-full bg-white text-black py-5 rounded-2xl font-black text-lg hover:bg-primary hover:text-white transition-all transform flex items-center justify-center gap-3">
                        <span class="material-symbols-outlined">content_copy</span>
                        COPIAR SENHA
                    </button>
                </div>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-16 mb-32 items-stretch">
            <div class="flex flex-col gap-8">
                <h2 class="text-4xl font-black leading-tight">
                    Por que usar <span class="text-primary italic">senhas fortes?</span>
                </h2>
                <div class="grid gap-6">
                    <?php foreach ($reasons as $r): ?>
                        <div class="flex gap-6 group">
                            <div class="w-14 h-14 rounded-2xl bg-primary/10 flex items-center justify-center text-primary group-hover:bg-primary group-hover:text-white transition-all shadow-inner">
                                <span class="material-symbols-outlined text-2xl"><?= Security::e($r['icon']) ?></span>
                            </div>
                            <div class="space-y-1">
                                <h3 class="text-white font-bold text-xl"><?= Security::e($r['title']) ?></h3>
                                <p class="text-muted text-base leading-relaxed"><?= Security::e($r['desc']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="glass-card p-10 rounded-[2.5rem] border border-white/10 flex flex-col justify-center">
                <h3 class="text-2xl font-black mb-6">Dicas de Especialista</h3>
                <ul class="space-y-4">
                    <?php foreach ($tips as $tip): ?>
                        <li class="flex items-center gap-3 group">
                            <span class="material-symbols-outlined text-primary text-sm font-bold">check_circle</span>
                            <span class="text-muted group-hover:text-white transition-colors"><?= Security::e($tip) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="text-center rounded-[3rem] border border-white/10 p-16 bg-primary/5 relative overflow-hidden shadow-2xl">
            <div class="absolute inset-0 gradient-mesh opacity-20"></div>
            <div class="relative z-10">
                <h2 class="text-4xl md:text-5xl font-black text-white mb-6 tracking-tighter leading-tight">
                    Quer blindar sua <span class="text-primary italic">empresa?</span>
                </h2>
                <p class="text-muted text-xl mb-10 max-w-2xl mx-auto leading-relaxed">
                    Consultoria em Cyber Security e infraestrutura segura para proteger seu ecossistema digital.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                    <a href="/contato/" class="bg-white text-black px-10 py-5 rounded-2xl font-bold hover:bg-primary hover:text-white transition-all transform hover:scale-105 shadow-xl w-full sm:w-auto">
                        Consultar Especialista
                    </a>
                    <a href="/ferramentas/" class="text-white px-10 py-5 rounded-2xl font-bold hover:bg-white/5 transition-all w-full sm:w-auto">
                        Outras Ferramentas
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= Security::e(ThemeManager::asset('js/tools-passwords.js')) ?>" defer></script>
<?php require dirname(__DIR__) . '/footer.php'; ?>
