<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Configurações Gerais do Site
 * 
 * Permite a edição em tempo real de:
 * 1. Título do site (SpeedRacing)
 * 2. Descrição editorial (Tagline / Meta Description)
 * 3. Ícone do site (Favicon com preview e seletor de mídia)
 * 4. Fuso Horário (UTC, UTC-3 Brasília, UTC-12 a UTC+14)
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\CacheManager;
use LightPress\Core\Database;
use LightPress\Core\ObjectCache;
use LightPress\Core\Security;
use LightPress\Core\BlockCompiler;
use LightPress\Core\Settings;
use LightPress\Core\WebSubService;

$currentUser = Security::requireAuth(null, ['admin']);

$successMessage = '';
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Security::verifyCsrfToken(Security::getSafeString($_POST, '_csrf_token'))) {
            $errorMessage = 'Token de segurança CSRF inválido ou expirado. Recarregue a página e tente novamente.';
        } elseif (isset($_POST['test_websub_ping'])) {
            $origin = WebSubService::resolveSiteOrigin($config);
            if ($origin === '') {
                $errorMessage = 'Não foi possível determinar a origem canônica (canonical_origin) para disparar o ping WebSub.';
            } else {
                $pingResult = WebSubService::publishFeeds([$origin . '/feed.xml'], $config);
                if (!empty($pingResult['skipped'])) {
                    $successMessage = $pingResult['error'] !== '' ? $pingResult['error'] : 'Ping WebSub ignorado em ambiente local.';
                } elseif (!empty($pingResult['ok'])) {
                    $successMessage = 'Ping WebSub enviado com sucesso para ' . $pingResult['hub'] . ' (HTTP ' . (int)$pingResult['status'] . ').';
                } else {
                    $errorMessage = 'Falha ao enviar ping WebSub (HTTP ' . (int)$pingResult['status'] . '): ' . ($pingResult['error'] !== '' ? $pingResult['error'] : 'Erro desconhecido.');
                }
            }
        } else {
            $siteTitle = Security::getSafeString($_POST, 'site_title', 'SpeedRacing');
            if ($siteTitle === '') {
                $siteTitle = 'SpeedRacing';
            }

            $siteDescription = Security::getSafeString($_POST, 'site_description');
            $rawFavicon = Security::getSafeString($_POST, 'site_favicon');
            $siteFavicon = '';
            if ($rawFavicon !== '') {
                // Remove qualquer escape prévio e bloqueia caracteres de controle ou caminhos protocol-relative maliciosos
                $rawFavicon = htmlspecialchars_decode($rawFavicon, ENT_QUOTES | ENT_SUBSTITUTE);
                if (!preg_match('/[\x00-\x1f\x7f]/', $rawFavicon) && !str_starts_with($rawFavicon, '//') && !str_starts_with($rawFavicon, '/\\')) {
                    if (str_starts_with($rawFavicon, '/')) {
                        $siteFavicon = $rawFavicon;
                    } elseif (filter_var($rawFavicon, FILTER_VALIDATE_URL)) {
                        $scheme = strtolower((string)parse_url($rawFavicon, PHP_URL_SCHEME));
                        if (in_array($scheme, ['http', 'https'], true)) {
                            $siteFavicon = $rawFavicon;
                        }
                    }
                }
            }
            $siteTimezone = Security::getSafeString($_POST, 'site_timezone', 'America/Sao_Paulo');

            // Validação estrita do Fuso Horário informado
            $validTz = false;
            try {
                new \DateTimeZone($siteTimezone);
                $validTz = true;
            } catch (\Throwable) {
                $validTz = false;
            }

            if (!$validTz) {
                $siteTimezone = 'America/Sao_Paulo';
            }

            $llmsTxtEnabled = isset($_POST['llms_txt_enabled']) ? '1' : '0';
            $llmsFullTxtEnabled = isset($_POST['llms_full_txt_enabled']) ? '1' : '0';
            $llmsTxtIntro = Security::getSafeString($_POST, 'llms_txt_intro');
            $llmsTxtPostsLimit = (int)($_POST['llms_txt_posts_limit'] ?? 20);
            $llmsTxtPostsLimit = max(5, min(50, $llmsTxtPostsLimit));
            $markdownArticlesEnabled = isset($_POST['markdown_articles_enabled']) ? '1' : '0';
            $ardManifestEnabled = isset($_POST['ard_manifest_enabled']) ? '1' : '0';
            $webmcpEnabled = isset($_POST['webmcp_enabled']) ? '1' : '0';
            $websubEnabled = isset($_POST['websub_enabled']) ? '1' : '0';
            $sitemapMaxAgeMonths = max(0, min(120, (int)($_POST['sitemap_max_age_months'] ?? 0)));
            $rawWebsubHub = trim(Security::getSafeString($_POST, 'websub_hub_url', WebSubService::DEFAULT_HUB_URL));
            if ($rawWebsubHub === '') {
                $rawWebsubHub = WebSubService::DEFAULT_HUB_URL;
            }
            if (!WebSubService::isValidHubUrl($rawWebsubHub)) {
                $errorMessage = 'URL do Hub WebSub inválida ou bloqueada pela política de segurança (SSRF).';
            } else {
                Settings::setMany([
                    'site_title' => $siteTitle,
                    'site_description' => $siteDescription,
                    'site_favicon' => $siteFavicon,
                    'site_timezone' => $siteTimezone,
                    'llms_txt_enabled' => $llmsTxtEnabled,
                    'llms_full_txt_enabled' => $llmsFullTxtEnabled,
                    'llms_txt_intro' => $llmsTxtIntro,
                    'llms_txt_posts_limit' => (string)$llmsTxtPostsLimit,
                    'markdown_articles_enabled' => $markdownArticlesEnabled,
                    'ard_manifest_enabled' => $ardManifestEnabled,
                    'webmcp_enabled' => $webmcpEnabled,
                    'websub_enabled' => $websubEnabled,
                    'websub_hub_url' => $rawWebsubHub,
                    'sitemap_max_age_months' => (string)$sitemapMaxAgeMonths,
                ]);

                // Aplicar imediatamente à configuração global em tempo de execução
                Settings::applyToConfig($config);
                ObjectCache::delete('llms_txt_content', 'posts');
                ObjectCache::delete('llms_full_txt_content', 'posts');
                ObjectCache::delete('ard_manifest_json', 'posts');
                ObjectCache::flushGroup('posts');

                // Expurgar cache do Nginx para propagar mudanças instantaneamente
                try {
                    $cacheManager = new CacheManager($config);
                    $cacheManager->purgeUrls(['/', '/feed.xml', '/feed/', '/sitemap.xml', '/sitemap-main.xml', '/sitemap-posts-1.xml', '/llms.txt', '/llms-full.txt', '/.well-known/ard.json']);
                } catch (\Throwable) {
                    // Silencioso em ambiente de desenvolvimento
                }

                $successMessage = 'Configurações do site salvas com sucesso!';
            }
        }
    } catch (\Throwable $e) {
        error_log("[Settings Save Error] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        $errorMessage = 'Erro ao processar as configurações: ' . $e->getMessage();
    }
}

// Carregar configurações atuais
$currentTitle = Settings::get('site_title', $config['app']['name'] ?? 'SpeedRacing');
$currentDescription = Settings::get('site_description', $config['app']['description'] ?? 'Automobilismo mundial e nacional - Credibilidade em notícias desde 2002');
$currentFavicon = Settings::get('site_favicon', $config['app']['favicon'] ?? '');
$currentTimezone = Settings::get('site_timezone', $config['app']['display_timezone'] ?? 'America/Sao_Paulo');
$currentLlmsEnabled = Settings::get('llms_txt_enabled', '1') === '1';
$currentLlmsFullEnabled = Settings::get('llms_full_txt_enabled', '1') === '1';
$currentLlmsIntro = Settings::get('llms_txt_intro', '');
$currentLlmsLimit = max(5, min(50, (int)Settings::get('llms_txt_posts_limit', '20')));
$currentMarkdownEnabled = Settings::get('markdown_articles_enabled', '1') === '1';
$currentArdEnabled = Settings::get('ard_manifest_enabled', '1') === '1';
$currentWebmcpEnabled = Settings::get('webmcp_enabled', '1') === '1';
$currentWebsubEnabled = WebSubService::isEnabled();
$currentWebsubHubUrl = WebSubService::getHubUrl();
$currentSitemapMaxAgeMonths = max(0, min(120, (int)Settings::get('sitemap_max_age_months', '0')));
$websubLastStatus = WebSubService::readStatus();
$websubFeedPreview = (WebSubService::resolveSiteOrigin($config) ?: 'https://www.seudominio.com.br') . '/feed.xml';

// Catálogo de Fusos Horários
$timezoneGroups = [
    'Fusos Horários Recomendados' => [
        'America/Sao_Paulo'   => 'America/Sao_Paulo (UTC-3 • Horário Oficial de Brasília)',
        'UTC'                 => 'UTC (UTC+0 • Tempo Universal Coordenado / FIA / WEC)',
        'Europe/London'       => 'Europe/London (UTC+0 / UTC+1 • Reino Unido / Silverstone)',
        'Europe/Paris'        => 'Europe/Paris (UTC+1 / UTC+2 • Europa Central / Le Mans / Monza)',
        'America/New_York'    => 'America/New_York (UTC-5 / UTC-4 • Nova York / Miami / NASCAR)',
        'America/Chicago'     => 'America/Chicago (UTC-6 / UTC-5 • Chicago / Indianápolis)',
        'America/Los_Angeles' => 'America/Los_Angeles (UTC-8 / UTC-7 • Costa Oeste EUA)',
        'America/Buenos_Aires'=> 'America/Buenos_Aires (UTC-3 • Argentina)',
        'Asia/Tokyo'          => 'Asia/Tokyo (UTC+9 • Japão / Suzuka)',
    ],
    'Escala UTC Direta (Offsets Fixos)' => [
        'Etc/GMT+12' => 'UTC-12:00',
        'Etc/GMT+11' => 'UTC-11:00',
        'Etc/GMT+10' => 'UTC-10:00 (Havaí)',
        'Etc/GMT+9'  => 'UTC-09:00 (Alasca)',
        'Etc/GMT+8'  => 'UTC-08:00 (Pacífico)',
        'Etc/GMT+7'  => 'UTC-07:00 (Montanhas)',
        'Etc/GMT+6'  => 'UTC-06:00 (Central)',
        'Etc/GMT+5'  => 'UTC-05:00 (Leste)',
        'Etc/GMT+4'  => 'UTC-04:00 (Atlântico)',
        'Etc/GMT+3'  => 'UTC-03:00 (Brasília / Buenos Aires)',
        'Etc/GMT+2'  => 'UTC-02:00 (Fernando de Noronha)',
        'Etc/GMT+1'  => 'UTC-01:00 (Cabo Verde)',
        'UTC'        => 'UTC (UTC+00:00)',
        'Etc/GMT-1'  => 'UTC+01:00 (Europa Central)',
        'Etc/GMT-2'  => 'UTC+02:00 (Leste Europeu / Cairo)',
        'Etc/GMT-3'  => 'UTC+03:00 (Moscou / Arábia Saudita)',
        'Etc/GMT-4'  => 'UTC+04:00 (Dubai / Abu Dhabi)',
        'Etc/GMT-5'  => 'UTC+05:00 (Paquistão)',
        'Etc/GMT-6'  => 'UTC+06:00 (Bangladesh)',
        'Etc/GMT-7'  => 'UTC+07:00 (Tailândia / Vietnã)',
        'Etc/GMT-8'  => 'UTC+08:00 (Singapura / China)',
        'Etc/GMT-9'  => 'UTC+09:00 (Tóquio / Coreia)',
        'Etc/GMT-10' => 'UTC+10:00 (Sydney / Melbourne)',
        'Etc/GMT-11' => 'UTC+11:00 (Ilhas Salomão)',
        'Etc/GMT-12' => 'UTC+12:00 (Nova Zelândia / Fiji)',
        'Etc/GMT-13' => 'UTC+13:00 (Samoa)',
        'Etc/GMT-14' => 'UTC+14:00 (Ilhas da Linha)',
    ]
];

// Cálculo de Hora Atual no Fuso Ativo
try {
    $nowInTz = new \DateTime('now', new \DateTimeZone($currentTimezone));
    $tzFormattedNow = $nowInTz->format('d/m/Y H:i:s (T, P)');
} catch (\Throwable) {
    $tzFormattedNow = date('d/m/Y H:i:s');
}

$csrfToken = Security::generateCsrfToken();
$pageTitle = 'Configurações do Site';
$activePage = 'settings';
require __DIR__ . '/header.php';
?>
<style>
    .settings-header {
        margin-bottom: 2rem;
    }
    .settings-title {
        font-size: 1.75rem;
        font-weight: 800;
        color: var(--primary);
        letter-spacing: -0.02em;
    }
    .settings-subtitle {
        color: var(--text-muted);
        font-size: 0.95rem;
        margin-top: 0.25rem;
    }

    .settings-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 2rem;
        margin-bottom: 2rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }
    .card-header-line {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding-bottom: 1.25rem;
        border-bottom: 1px solid var(--border);
        margin-bottom: 1.5rem;
    }
    .card-header-line h2 {
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--primary);
    }

    .form-group {
        margin-bottom: 1.5rem;
    }
    .form-group:last-child {
        margin-bottom: 0;
    }
    .form-label {
        display: block;
        font-size: 0.88rem;
        font-weight: 700;
        margin-bottom: 0.4rem;
        color: var(--primary);
    }
    .form-hint {
        font-size: 0.8rem;
        color: var(--text-muted);
        margin-top: 0.4rem;
        line-height: 1.4;
    }

    .form-input, .form-textarea, .form-select {
        width: 100%;
        padding: 0.7rem 0.9rem;
        border: 1px solid var(--border);
        border-radius: var(--radius);
        font-size: 0.92rem;
        background: var(--bg);
        color: var(--text);
        font-family: inherit;
        outline: none;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .form-input:focus, .form-textarea:focus, .form-select:focus {
        border-color: var(--primary-accent);
        box-shadow: 0 0 0 3px rgba(225, 6, 0, 0.15);
    }

    .tab-preview-box {
        background: var(--bg);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 1rem 1.25rem;
        margin-top: 0.75rem;
    }
    .mock-browser-bar {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 6px;
        padding: 0.5rem 0.85rem;
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        max-width: 320px;
        box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }
    .mock-browser-tab {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--text);
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }
    .mock-tab-favicon {
        width: 16px;
        height: 16px;
        object-fit: contain;
        flex-shrink: 0;
    }

    .favicon-preview-grid {
        display: flex;
        gap: 1.5rem;
        align-items: center;
        margin-top: 1rem;
        padding: 1rem;
        background: var(--bg);
        border: 1px solid var(--border);
        border-radius: var(--radius);
    }
    .favicon-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
    }
    .favicon-item span {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-muted);
    }
    .favicon-box {
        background: var(--surface);
        border: 1px dashed var(--border);
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    .alert-success {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
        padding: 1rem 1.25rem;
        border-radius: var(--radius);
        margin-bottom: 2rem;
        font-size: 0.95rem;
        font-weight: 600;
    }
    .alert-error {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
        padding: 1rem 1.25rem;
        border-radius: var(--radius);
        margin-bottom: 2rem;
        font-size: 0.95rem;
        font-weight: 600;
    }

    .modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.6);
        z-index: 1000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 1.5rem;
    }
    .modal-container {
        background: var(--surface);
        border-radius: 12px;
        width: 100%;
        max-width: 900px;
        max-height: 85vh;
        display: flex;
        flex-direction: column;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
        overflow: hidden;
    }
    .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .modal-body {
        padding: 1.5rem;
        overflow-y: auto;
        flex: 1;
    }
    .modal-footer {
        padding: 1rem 1.5rem;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: var(--bg);
    }
    .modal-media-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
        gap: 1rem;
    }
    .modal-media-item {
        border: 2px solid transparent;
        border-radius: 8px;
        padding: 0.35rem;
        cursor: pointer;
        background: var(--bg);
        transition: all 0.15s;
        text-align: center;
    }
    .modal-media-item:hover {
        border-color: var(--primary-accent);
        transform: translateY(-2px);
    }
    .modal-media-item.selected {
        border-color: var(--primary-accent);
        box-shadow: 0 0 0 2px var(--primary-accent);
    }
    .modal-media-thumb {
        width: 100%;
        aspect-ratio: 1;
        object-fit: cover;
        border-radius: 4px;
        background: #e2e8f0;
    }
    .modal-media-title {
        font-size: 0.72rem;
        margin-top: 0.35rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        color: var(--text);
    }
    .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem; }
    .page-title { font-size: 1.75rem; font-weight: 800; color: var(--primary); letter-spacing: -0.02em; }
    .page-desc { color: var(--text-muted); font-size: 0.95rem; margin-top: 0.25rem; }
    .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 2rem; margin-bottom: 2rem; box-shadow: 0 1px 3px rgba(0,0,0,0.03); }
    .section-title { font-size: 1.15rem; font-weight: 800; color: var(--primary); display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem; }
    .section-desc { color: var(--text-muted); font-size: 0.88rem; margin-bottom: 1.5rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border); }
    .browser-tab-mockup { display: flex; flex-direction: column; gap: 0.6rem; }
    .tab-bar { background: var(--surface); border: 1px solid var(--border); border-radius: 8px 8px 0 0; padding: 0.55rem 0.9rem; display: inline-flex; align-items: center; gap: 0.6rem; min-width: 240px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
    .tab-icon { width: 16px; height: 16px; object-fit: contain; flex-shrink: 0; }
    .tab-title { font-size: 0.82rem; font-weight: 600; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px; }
    .tab-close { margin-left: auto; font-size: 0.7rem; color: var(--text-muted); }
    .icon-sizes { display: flex; gap: 1.25rem; align-items: flex-end; }
    .icon-box { display: flex; flex-direction: column; align-items: center; gap: 0.35rem; font-size: 0.75rem; color: var(--text-muted); font-weight: 600; }
    .icon-box img { border: 1px dashed var(--border); border-radius: 6px; padding: 2px; background: var(--surface); object-fit: contain; }
    .modal-content { background: var(--surface); border-radius: 12px; width: 100%; max-width: 900px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2); overflow: hidden; }
    .modal-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 1rem; }
</style>

    <div class="container">
        <div class="page-header">
            <div>
                <h1 class="page-title">Configurações Gerais</h1>
                <p class="page-desc">Gerencie a identidade visual, títulos, ícone oficial e fuso horário do portal SpeedRacing.</p>
            </div>
            <a href="/" target="_blank" class="btn btn-secondary">
                <span>🌐</span> Ver Site Ao Vivo
            </a>
        </div>

        <?php if (!empty($successMessage)): ?>
            <div class="alert-success">
                <span>✓</span> <?= Security::e($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert-error">
                <span>⚠</span> <?= Security::e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/admin/settings.php" id="formSettings">
            <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

            <!-- Card 1: Identidade do Site -->
            <div class="card">
                <h2 class="section-title">
                    <span>🏁</span> Identidade &amp; Metadados do Portal
                </h2>
                <p class="section-desc">Defina o nome oficial da publicação e o resumo editorial padrão utilizado para SEO e compartilhamento nas redes sociais.</p>

                <!-- Título do Site -->
                <div class="form-group">
                    <label class="form-label" for="site_title">Título do Site (Nome da Publicação)</label>
                    <input type="text" id="site_title" name="site_title" class="form-input" value="<?= Security::e($currentTitle) ?>" required placeholder="Ex: SpeedRacing" oninput="updateTabPreview()">
                    <p class="form-hint">Exibido na tag &lt;title&gt;, no cabeçalho das abas, nos feeds RSS e nas buscas do Google Notícias.</p>
                </div>

                <!-- Descrição do Site -->
                <div class="form-group">
                    <label class="form-label" for="site_description">Descrição / Slogan (Tagline)</label>
                    <textarea id="site_description" name="site_description" rows="3" class="form-textarea" placeholder="Ex: Automobilismo mundial e nacional - Credibilidade em notícias desde 2002"><?= Security::e($currentDescription) ?></textarea>
                    <p class="form-hint">Meta description padrão para a Home e quando matérias ou páginas não possuírem resumo próprio.</p>
                </div>
            </div>

            <!-- Card 2: Ícone do Site (Favicon) -->
            <div class="card">
                <h2 class="section-title">
                    <span>🖼️</span> Ícone do Site (Favicon)
                </h2>
                <p class="section-desc">O ícone oficial exibido nas abas dos navegadores, favoritos, tela inicial de celulares e resultados do Google.</p>

                <div class="form-group">
                    <label class="form-label" for="site_favicon">URL / Caminho da Imagem do Favicon</label>
                    <div style="display: flex; gap: 0.75rem; align-items: center;">
                        <input type="text" id="site_favicon" name="site_favicon" class="form-input" value="<?= Security::e($currentFavicon) ?>" placeholder="/favicon.ico ou /uploads/2026/10/icone.png" oninput="updateFaviconPreview(this.value)">
                        <button type="button" class="btn btn-secondary" onclick="openMediaModal()" style="white-space: nowrap;">
                            <span>📷</span> Selecionar da Biblioteca
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="clearFavicon()" style="white-space: nowrap; color: #ef4444;" title="Limpar / Usar Padrão">
                            ✕
                        </button>
                    </div>
                    <p class="form-hint">Formatos ideais: .ico, .png, .svg ou .webp quadrado (recomendado: 32x32, 64x64, 192x192 ou 512x512 pixels).</p>
                </div>

                <!-- Live Browser Tab Preview -->
                <div class="form-group">
                    <label class="form-label">Pré-visualização em Tempo Real</label>
                    <div class="favicon-preview-grid">
                        <div class="browser-tab-mockup">
                            <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted);">
                                Simulação de Aba do Navegador
                            </span>
                            <div class="tab-bar">
                                <img id="previewTabIcon" class="tab-icon" src="<?= !empty($currentFavicon) ? Security::e($currentFavicon) : '/favicon.ico' ?>" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🏁</text></svg>'">
                                <span id="previewTabTitle" class="tab-title"><?= Security::e($currentTitle) ?> - Notícias</span>
                                <span class="tab-close">✕</span>
                            </div>
                        </div>

                        <div class="browser-tab-mockup">
                            <span style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted);">
                                Dimensões
                            </span>
                            <div class="icon-sizes">
                                <div class="icon-box">
                                    <img id="preview32" src="<?= !empty($currentFavicon) ? Security::e($currentFavicon) : '/favicon.ico' ?>" width="32" height="32" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🏁</text></svg>'">
                                    <span>32x32</span>
                                </div>
                                <div class="icon-box">
                                    <img id="preview64" src="<?= !empty($currentFavicon) ? Security::e($currentFavicon) : '/favicon.ico' ?>" width="48" height="48" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🏁</text></svg>'">
                                    <span>48x48</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 3: Fuso Horário e Localização -->
            <div class="card">
                <h2 class="section-title">
                    <span>🕒</span> Fuso Horário do Sistema (Timezone)
                </h2>
                <p class="section-desc">Define a hora e a data exibidas nas matérias, agendamentos editoriais e logs do servidor.</p>

                <div class="form-group">
                    <label class="form-label" for="site_timezone">Fuso Horário Oficial</label>
                    <select id="site_timezone" name="site_timezone" class="form-select" onchange="updateTimezonePreview(this.value)">
                        <?php foreach ($timezoneGroups as $groupLabel => $options): ?>
                            <optgroup label="<?= Security::e($groupLabel) ?>">
                                <?php foreach ($options as $tzKey => $tzLabel): ?>
                                    <option value="<?= Security::e($tzKey) ?>" <?= ($currentTimezone === $tzKey) ? 'selected' : '' ?>>
                                        <?= Security::e($tzLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint" id="tzFeedback">
                        Hora atual neste fuso: <strong><?= Security::e($tzFormattedNow) ?></strong>
                    </p>
                </div>
            </div>

            <!-- Card 4: Web Agêntica (/llms.txt e Markdown) -->
            <div class="card">
                <h2 class="section-title">
                    <span>🤖</span> Web Agêntica (<code>/llms.txt</code> e Markdown)
                </h2>
                <p class="section-desc">Disponibiliza índice estruturado e versões em Markdown limpo de artigos e páginas para agentes de IA e ferramentas de busca agêntica.</p>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="llms_txt_enabled" value="1" <?= $currentLlmsEnabled ? 'checked' : '' ?>>
                        Habilitar manifesto público <code>/llms.txt</code>
                    </label>
                    <p class="form-hint">
                        Endpoint cacheado: <a href="/llms.txt" target="_blank" rel="noopener"><code>/llms.txt</code></a> (padrão llmstxt.org).
                    </p>
                </div>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.6rem; cursor: pointer; font-weight: 600;">
                        <input type="checkbox" name="llms_full_txt_enabled" value="1" <?= $currentLlmsFullEnabled ? 'checked' : '' ?>>
                        Habilitar contexto consolidado <code>/llms-full.txt</code>
                    </label>
                    <p class="form-hint">
                        Endpoint cacheado: <a href="/llms-full.txt" target="_blank" rel="noopener"><code>/llms-full.txt</code></a> (páginas institucionais + artigos recentes completos para ingestão RAG/LLM).
                    </p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="llms_txt_intro">Introdução / Diretrizes para Agentes (opcional)</label>
                    <textarea id="llms_txt_intro" name="llms_txt_intro" class="form-input" rows="3" placeholder="Ex: Portal independente de notícias. Cite sempre a URL canônica ao referenciar matérias."><?= Security::e($currentLlmsIntro) ?></textarea>
                    <p class="form-hint">Texto exibido logo após a descrição principal no arquivo <code>/llms.txt</code>.</p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="llms_txt_posts_limit">Artigos recentes listados no <code>/llms.txt</code></label>
                    <input id="llms_txt_posts_limit" name="llms_txt_posts_limit" type="number" min="5" max="50" class="form-input" style="max-width: 140px;" value="<?= (int)$currentLlmsLimit ?>">
                    <p class="form-hint">Quantidade de artigos publicados mais recentes exibidos no índice (mínimo 5, máximo 50).</p>
                </div>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="markdown_articles_enabled" value="1" <?= $currentMarkdownEnabled ? 'checked' : '' ?>>
                        Habilitar versão Markdown <code>/{slug}.md</code> nos artigos e páginas
                    </label>
                    <p class="form-hint">
                        Atenção: arquivos <code>/{slug}.md</code> utilizam TTL de 1 a 10 dias no FastCGI Cache do Nginx. Caso desative este recurso, execute uma <strong>Purga Global</strong> em <a href="/admin/system.php">Sistema &amp; Cache</a> para remover versões <code>.md</code> já cacheadas.
                    </p>
                </div>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="ard_manifest_enabled" value="1" <?= $currentArdEnabled ? 'checked' : '' ?>>
                        Habilitar manifesto ARD (<code>/.well-known/ard.json</code> e <code>rel="ard"</code>)
                    </label>
                    <p class="form-hint">
                        Manifesto Agentic Resource Discovery v0.91+: <a href="/.well-known/ard.json" target="_blank" rel="noopener"><code>/.well-known/ard.json</code></a>.
                    </p>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="webmcp_enabled" value="1" <?= $currentWebmcpEnabled ? 'checked' : '' ?>>
                        Habilitar ferramentas imperativas WebMCP no navegador (<code>/assets/js/webmcp.js</code>)
                    </label>
                    <p class="form-hint">
                        Expõe ferramentas via <code>document.modelContext</code> / <code>navigator.modelContext</code> para agentes compatíveis no navegador.
                    </p>
                </div>
            </div>

            <!-- Card 5: Distribuição Instantânea (WebSub / PubSubHubbub) -->
            <div class="card">
                <h2 class="section-title">
                    <span>📡</span> Distribuição Instantânea (WebSub / PubSubHubbub)
                </h2>
                <p class="section-desc">Anuncia o Hub oficial no <code>/feed.xml</code> e dispara um ping assíncrono em tempo real ao publicar matérias para acelerar a descoberta no Google Discover e Google Notícias.</p>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.6rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" name="websub_enabled" value="1" <?= $currentWebsubEnabled ? 'checked' : '' ?>>
                        Habilitar WebSub nativo (<code>&lt;atom:link rel="hub"&gt;</code> + ping pós-publicação)
                    </label>
                    <p class="form-hint">
                        Feed principal anunciado: <a href="/feed.xml" target="_blank" rel="noopener"><code><?= Security::e($websubFeedPreview) ?></code></a> (inclui automaticamente o feed da categoria da matéria publicada).
                    </p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="websub_hub_url">URL do Hub WebSub</label>
                    <input type="url" id="websub_hub_url" name="websub_hub_url" class="form-input" value="<?= Security::e($currentWebsubHubUrl) ?>" placeholder="<?= Security::e(WebSubService::DEFAULT_HUB_URL) ?>">
                    <p class="form-hint">Padrão recomendado para Google Discover e Google Notícias: <code><?= Security::e(WebSubService::DEFAULT_HUB_URL) ?></code>.</p>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; justify-content: space-between;">
                        <div style="font-size: 0.85rem; color: var(--text-muted);">
                            <?php if ($websubLastStatus === null): ?>
                                Nenhum ping WebSub registrado ainda.
                            <?php else: ?>
                                <strong>Último ping (UTC):</strong> <?= Security::e((string)($websubLastStatus['updated_at'] ?? '-')) ?> &bull;
                                <strong>HTTP:</strong> <?= (int)($websubLastStatus['status'] ?? 0) ?>
                                (<?= !empty($websubLastStatus['skipped']) ? 'Ignorado: Host Local' : (!empty($websubLastStatus['ok']) ? 'OK' : 'Falha') ?>)
                                &bull; <strong>Feeds:</strong> <?= (int)($websubLastStatus['count'] ?? 0) ?>
                                <?php if (!empty($websubLastStatus['error'])): ?>
                                    <br><span style="color: #ef4444;"><?= Security::e((string)$websubLastStatus['error']) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <button type="submit" name="test_websub_ping" value="1" class="btn btn-secondary">
                            Testar Ping WebSub Agora
                        </button>
                    </div>
                </div>
            </div>

            <!-- Card 6: Sitemap XML Curado (Controle de Crawl Budget) -->
            <div class="card">
                <h2 class="section-title">
                    <span>🗺️</span> Sitemap XML Curado (Crawl Budget)
                </h2>
                <p class="section-desc">Controla quais artigos entram em <code>/sitemap.xml</code> e <code>/sitemap-posts-*.xml</code>. Portais com grandes acervos históricos podem limitar o sitemap aos artigos recentes ou atualizados recentemente para concentrar o rastreamento do Googlebot e reduzir páginas em <em>&ldquo;Rastreada, mas não indexada&rdquo;</em>.</p>

                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="sitemap_max_age_months">Janela de artigos incluídos no Sitemap de Posts</label>
                    <select id="sitemap_max_age_months" name="sitemap_max_age_months" class="form-select" style="max-width: 420px;">
                        <option value="0" <?= $currentSitemapMaxAgeMonths === 0 ? 'selected' : '' ?>>Todos os artigos publicados (sem filtro de data)</option>
                        <option value="12" <?= $currentSitemapMaxAgeMonths === 12 ? 'selected' : '' ?>>Últimos 12 meses (publicados ou atualizados)</option>
                        <option value="24" <?= $currentSitemapMaxAgeMonths === 24 ? 'selected' : '' ?>>Últimos 24 meses — Recomendado para grandes acervos</option>
                        <option value="36" <?= $currentSitemapMaxAgeMonths === 36 ? 'selected' : '' ?>>Últimos 36 meses (3 anos)</option>
                        <option value="60" <?= $currentSitemapMaxAgeMonths === 60 ? 'selected' : '' ?>>Últimos 60 meses (5 anos)</option>
                    </select>
                    <p class="form-hint">
                        Artigos mais antigos continuam publicados e acessíveis normalmente (sem 404), mas deixam de consumir orçamento de rastreamento via <code>/sitemap.xml</code>. Qualquer artigo antigo que for revisado/atualizado entra automaticamente de volta pela data <code>updated_at</code>.
                    </p>
                </div>
            </div>

            <!-- Ações -->
            <div style="display: flex; gap: 1rem; align-items: center;">
                <button type="submit" class="btn btn-primary" style="padding: 0.9rem 2rem; font-size: 1rem;">
                    <span>💾</span> Salvar Configurações
                </button>
                <a href="/admin/dashboard.php" class="btn btn-secondary">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

    <!-- Modal Seletor de Mídia Integrado -->
    <div id="mediaModal" class="modal-backdrop">
        <div class="modal-content">
            <div class="modal-header">
                <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--text);">Biblioteca de Mídias</h3>
                <button type="button" onclick="closeMediaModal()" style="background: none; border: none; font-size: 1.5rem; color: var(--text-muted); cursor: pointer;">✕</button>
            </div>
            <div style="padding: 1rem 1.5rem 0.5rem; display: flex; gap: 1rem; align-items: center; background: var(--bg); border-bottom: 1px solid var(--border);">
                <input type="text" id="modalSearch" placeholder="Filtrar por nome do arquivo..." class="form-input" style="flex-grow: 1;" oninput="filterMediaItems(this.value)">
                <label class="btn btn-primary" style="cursor: pointer; white-space: nowrap; font-size: 0.85rem; padding: 0.6rem 1rem;">
                    <span>⬆</span> Enviar Foto
                    <input type="file" id="modalUploadInput" accept="image/*,.ico" style="display: none;" onchange="uploadFromModal(this)">
                </label>
            </div>
            <div class="modal-body">
                <div id="modalLoading" style="display: none; text-align: center; padding: 2rem; color: var(--text-muted);">
                    Carregando catálogo de fotos...
                </div>
                <div id="modalMediaGrid" class="modal-grid"></div>
            </div>
            <div class="modal-footer">
                <div id="modalSelectionDetails" style="font-size: 0.85rem; color: var(--text-muted);">
                    Selecione uma imagem na grade acima
                </div>
                <div style="display: flex; gap: 0.75rem;">
                    <button type="button" class="btn btn-secondary" onclick="closeMediaModal()">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btnApplySelection" disabled onclick="applyMediaSelection()">
                        Aplicar como Ícone
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        

        // Atualizar Mockup de Aba em Tempo Real
        function updateTabPreview() {
            var titleInput = document.getElementById('site_title');
            var tabTitle = document.getElementById('previewTabTitle');
            if (titleInput && tabTitle) {
                tabTitle.innerText = (titleInput.value || 'SpeedRacing') + ' - Notícias';
            }
        }

        function updateFaviconPreview(url) {
            var finalUrl = (url && url.trim()) ? url.trim() : '/favicon.ico';
            var tabIcon = document.getElementById('previewTabIcon');
            var p32 = document.getElementById('preview32');
            var p64 = document.getElementById('preview64');

            if (tabIcon) tabIcon.src = finalUrl;
            if (p32) p32.src = finalUrl;
            if (p64) p64.src = finalUrl;
        }

        function clearFavicon() {
            document.getElementById('site_favicon').value = '';
            updateFaviconPreview('');
        }

        function updateTimezonePreview(tz) {
            var feedback = document.getElementById('tzFeedback');
            try {
                var now = new Date();
                var formatted = new Intl.DateTimeFormat('pt-BR', {
                    timeZone: tz.startsWith('Etc/') ? 'UTC' : tz,
                    dateStyle: 'short',
                    timeStyle: 'medium'
                }).format(now);
                feedback.innerHTML = 'Hora estimada neste fuso: <strong>' + formatted + '</strong>';
            } catch (e) {
                feedback.innerHTML = 'Fuso selecionado: <strong>' + tz + '</strong>';
            }
        }

        // Lógica do Modal de Mídias
        var modalMediaList = [];
        var selectedMediaItem = null;

        function openMediaModal() {
            document.getElementById('mediaModal').style.display = 'flex';
            loadMediaCatalog();
        }

        function closeMediaModal() {
            document.getElementById('mediaModal').style.display = 'none';
        }

        function loadMediaCatalog() {
            var grid = document.getElementById('modalMediaGrid');
            var loading = document.getElementById('modalLoading');
            grid.innerHTML = '';
            loading.style.display = 'block';

            fetch('/admin/api/media.php')
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    loading.style.display = 'none';
                    if (data.ok && Array.isArray(data.media)) {
                        modalMediaList = data.media;
                        renderModalGrid(modalMediaList);
                    } else {
                        grid.innerHTML = '<p style="padding: 2rem; color: #dc2626;">Erro ao carregar mídias.</p>';
                    }
                })
                .catch(function(err) {
                    loading.style.display = 'none';
                    grid.innerHTML = '<p style="padding: 2rem; color: #dc2626;">Falha de comunicação: ' + err.message + '</p>';
                });
        }

        function renderModalGrid(items) {
            var grid = document.getElementById('modalMediaGrid');
            grid.innerHTML = '';

            if (items.length === 0) {
                grid.innerHTML = '<p style="padding: 3rem; text-align: center; color: var(--text-muted); grid-column: 1 / -1;">Nenhuma imagem encontrada.</p>';
                return;
            }

            items.forEach(function(item) {
                var card = document.createElement('div');
                card.className = 'modal-media-item';
                if (selectedMediaItem && selectedMediaItem.id === item.id) {
                    card.classList.add('selected');
                }

                var img = document.createElement('img');
                img.className = 'modal-media-thumb';
                img.loading = 'lazy';
                var safeThumb = (typeof item.thumb_url === 'string' && (item.thumb_url.startsWith('/') || item.thumb_url.startsWith('http://') || item.thumb_url.startsWith('https://')))
                    ? item.thumb_url : '';
                img.src = safeThumb;
                img.alt = item.original_name || 'Mídia';

                var titleEl = document.createElement('div');
                titleEl.className = 'modal-media-title';
                titleEl.title = item.original_name || '';
                titleEl.textContent = item.original_name || '';

                card.appendChild(img);
                card.appendChild(titleEl);

                card.onclick = function() {
                    document.querySelectorAll('.modal-media-item').forEach(function(el) { el.classList.remove('selected'); });
                    card.classList.add('selected');
                    selectedMediaItem = item;

                    var detailsEl = document.getElementById('modalSelectionDetails');
                    detailsEl.textContent = '';
                    var strong = document.createElement('strong');
                    strong.textContent = 'Selecionada: ';
                    detailsEl.appendChild(strong);
                    var textNode = document.createTextNode((item.original_name || '') + ' (' + Math.round(item.file_size / 1024) + ' KiB)');
                    detailsEl.appendChild(textNode);

                    document.getElementById('btnApplySelection').disabled = false;
                };

                card.ondblclick = function() {
                    selectedMediaItem = item;
                    applyMediaSelection();
                };

                grid.appendChild(card);
            });
        }

        function filterMediaItems(query) {
            query = query.toLowerCase().trim();
            if (!query) {
                renderModalGrid(modalMediaList);
                return;
            }
            var filtered = modalMediaList.filter(function(it) {
                return it.original_name.toLowerCase().includes(query);
            });
            renderModalGrid(filtered);
        }

        function uploadFromModal(input) {
            if (!input.files || input.files.length === 0) return;
            var file = input.files[0];
            var formData = new FormData();
            formData.append('media_file', file);
            formData.append('_csrf_token', '<?= Security::e($csrfToken) ?>');

            document.getElementById('modalLoading').style.display = 'block';
            document.getElementById('modalLoading').innerText = 'Enviando e processando ícone...';

            fetch('/admin/media.php', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                input.value = '';
                document.getElementById('modalLoading').innerText = 'Carregando fotos...';
                if (data.ok && data.media) {
                    loadMediaCatalog();
                } else {
                    alert('Erro no upload: ' + (data.error || 'Falha ao processar'));
                    document.getElementById('modalLoading').style.display = 'none';
                }
            })
            .catch(function(err) {
                input.value = '';
                alert('Erro ao enviar imagem: ' + err.message);
                document.getElementById('modalLoading').style.display = 'none';
            });
        }

        function applyMediaSelection() {
            if (!selectedMediaItem) return;
            var url = selectedMediaItem.full_url || selectedMediaItem.thumb_url;
            document.getElementById('site_favicon').value = url;
            updateFaviconPreview(url);
            closeMediaModal();
        }

        // Fechar modal ao clicar fora
        window.onclick = function(event) {
            var modal = document.getElementById('mediaModal');
            if (event.target === modal) {
                closeMediaModal();
            }
        };
    </script>
<?php require __DIR__ . '/footer.php'; ?>
