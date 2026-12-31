<?php
declare(strict_types=1);

/**
 * LightPress / SpeedPress - Painel de Gestão de Publicidade & Vitrine de Afiliados
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\AffiliateManager;
use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\Icon;
use LightPress\Core\LinkPreviewService;
use LightPress\Core\Security;
use LightPress\Core\ThemeManager;

$currentUser = Security::requireAuth(null, ['admin', 'editor'], $config);
$csrfToken = Security::generateCsrfToken();

$message = '';
$error = '';
/** @var list<string> $warnings */
$warnings = [];

$portalThemeSlug = 'portal-noticias';

// Carregar as mesmas categorias ativas gerenciadas em /admin/categories.php
/** @var list<array{slug: string, name: string}> $availableCategories */
$availableCategories = [];
try {
    $catRows = Database::fetchAll("SELECT slug, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
    foreach ($catRows as $row) {
        $cSlug = Security::slugify((string)($row['slug'] ?? ''));
        $cName = trim((string)($row['name'] ?? ''));
        if ($cSlug !== '' && $cName !== '') {
            $availableCategories[] = ['slug' => $cSlug, 'name' => $cName];
        }
    }
} catch (\Throwable) {
    $availableCategories = [];
}

/** @var array<string, string> $categoryNameBySlug */
$categoryNameBySlug = [];
foreach ($availableCategories as $catItem) {
    $categoryNameBySlug[$catItem['slug']] = $catItem['name'];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submittedToken = Security::getSafeString($_POST, '_csrf_token');
    if (!Security::verifyCsrfToken($submittedToken)) {
        $error = 'Token de segurança CSRF inválido ou expirado. Recarregue a página e tente novamente.';
    } else {
        try {
            // 1. Atualizar Banners de Parceiro Oficial no tema Portal de Notícias preservando demais opções
            $availableThemes = ThemeManager::getAvailableThemes();
            if (isset($availableThemes[$portalThemeSlug])) {
                $themeOpts = ThemeManager::getThemeOptions($portalThemeSlug);

                $rawPartner1Link = trim((string)($_POST['partner_banner_link'] ?? ''));
                if ($rawPartner1Link !== '' && !preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $rawPartner1Link) && !str_starts_with($rawPartner1Link, '/') && !str_starts_with($rawPartner1Link, '#')) {
                    $rawPartner1Link = 'https://' . $rawPartner1Link;
                }

                $rawPartner2Link = trim((string)($_POST['partner_banner_2_link'] ?? ''));
                if ($rawPartner2Link !== '' && !preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $rawPartner2Link) && !str_starts_with($rawPartner2Link, '/') && !str_starts_with($rawPartner2Link, '#')) {
                    $rawPartner2Link = 'https://' . $rawPartner2Link;
                }

                $themeOpts['partner_banner_image'] = AffiliateManager::sanitizeRawImageUrl((string)($_POST['partner_banner_image'] ?? ''));
                $themeOpts['partner_banner_link'] = htmlspecialchars_decode(BlockCompiler::sanitizeUrl($rawPartner1Link), ENT_QUOTES | ENT_SUBSTITUTE);
                $themeOpts['partner_banner_2_image'] = AffiliateManager::sanitizeRawImageUrl((string)($_POST['partner_banner_2_image'] ?? ''));
                $themeOpts['partner_banner_2_link'] = htmlspecialchars_decode(BlockCompiler::sanitizeUrl($rawPartner2Link), ENT_QUOTES | ENT_SUBSTITUTE);

                ThemeManager::setThemeOptions($portalThemeSlug, $themeOpts);
            }

            // 2. Ler Lista Dinâmica de Afiliados via JSON único (imune ao limite max_input_vars com 100+ itens)
            //    com fallback seguro para $_POST['aff_items'] caso JS não esteja disponível.
            $submittedItems = [];
            $rawItemsJson = (string)($_POST['aff_items_json'] ?? '');
            $jsonInvalid = false;

            if ($rawItemsJson !== '') {
                $decodedItems = json_decode($rawItemsJson, true);
                if (is_array($decodedItems)) {
                    $submittedItems = $decodedItems;
                } else {
                    $jsonInvalid = true;
                }
            } elseif (is_array($_POST['aff_items'] ?? null)) {
                $submittedItems = $_POST['aff_items'];
            }

            if ($jsonInvalid) {
                $error = 'Os dados enviados da lista de afiliados estão inválidos ou incompletos. Recarregue a página e tente novamente.';
            } else {
                $preparedItems = [];
                $autoFetchCount = 0;
                $userId = (int)($currentUser['id'] ?? 1);

                foreach ($submittedItems as $rawItem) {
                    if (!is_array($rawItem)) {
                        continue;
                    }

                    $itemUrl = trim((string)($rawItem['url'] ?? ''));
                    if ($itemUrl !== '' && !preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $itemUrl) && !str_starts_with($itemUrl, '/')) {
                        $itemUrl = 'https://' . $itemUrl;
                    }
                    $cleanUrl = AffiliateManager::sanitizeAffiliateLink($itemUrl);

                    $cleanImage = AffiliateManager::sanitizeRawImageUrl((string)($rawItem['image'] ?? ''));
                    $mediaId = trim((string)($rawItem['media_id'] ?? ''));
                    $title = trim((string)($rawItem['title'] ?? ''));
                    $ctaText = trim((string)($rawItem['cta_text'] ?? ''));
                    $itemId = trim((string)($rawItem['id'] ?? ''));
                    $rawActive = $rawItem['is_active'] ?? false;
                    $isActive = is_bool($rawActive)
                        ? $rawActive
                        : in_array((string)$rawActive, ['1', 'true', 'on', 'yes'], true);

                    // Filtrar apenas slugs válidos existentes nas categorias ativas (ou previamente salvos)
                    $normalizedCategories = AffiliateManager::normalizeCategorySlugs($rawItem['categories'] ?? []);
                    if (!empty($categoryNameBySlug)) {
                        $normalizedCategories = array_values(array_filter(
                            $normalizedCategories,
                            static fn(string $slug): bool => isset($categoryNameBySlug[$slug])
                        ));
                    }

                    if ($cleanUrl === '' && $cleanImage === '') {
                        continue;
                    }

                    // Se o cliente informou apenas o LINK sem imagem, buscamos e otimizamos automaticamente ao salvar (até 5 por submit para evitar timeout HTTP)
                    if ($cleanUrl !== '' && $cleanImage === '' && (str_starts_with(strtolower($cleanUrl), 'https://') || str_starts_with(strtolower($cleanUrl), 'http://'))) {
                        if ($autoFetchCount < 5) {
                            $autoFetchCount++;
                            $fetched = LinkPreviewService::fetchAndImportImage($cleanUrl, $userId, $config);
                            if ($fetched['ok']) {
                                $cleanImage = $fetched['image_url'];
                                $mediaId = $fetched['media_id'];
                                if ($title === '' && $fetched['title'] !== '') {
                                    $title = $fetched['title'];
                                }
                            } else {
                                $warnings[] = "Não foi possível obter automaticamente a imagem de \"{$cleanUrl}\": " . $fetched['error'];
                            }
                        } else {
                            $warnings[] = "Limite de capturas automáticas simultâneas atingido para \"{$cleanUrl}\". Clique em \"Buscar do Link\" no item ou escolha uma imagem.";
                        }
                    }

                    $preparedItems[] = [
                        'id'         => $itemId,
                        'url'        => $cleanUrl,
                        'image'      => $cleanImage,
                        'media_id'   => $mediaId,
                        'title'      => $title,
                        'cta_text'   => $ctaText,
                        'categories' => $normalizedCategories,
                        'is_active'  => $isActive,
                    ];
                }

                if (count($preparedItems) > AffiliateManager::MAX_ITEMS) {
                    $warnings[] = 'A quantidade máxima permitida é de ' . AffiliateManager::MAX_ITEMS . ' produtos. Os itens excedentes foram ignorados.';
                }

                AffiliateManager::saveConfig([
                    'enabled'       => !empty($_POST['aff_enabled']) && $_POST['aff_enabled'] === '1',
                    'section_label' => (string)($_POST['aff_section_label'] ?? 'Publicidade'),
                    'section_badge' => (string)($_POST['aff_section_badge'] ?? 'Afiliados'),
                    'section_title' => (string)($_POST['aff_section_title'] ?? ''),
                    'default_cta'   => (string)($_POST['aff_default_cta'] ?? 'Ver Oferta'),
                    'items'         => $preparedItems,
                ]);

                $message = 'Publicidade e Vitrine de Afiliados salvas e atualizadas no site com sucesso!';
            }
        } catch (\Throwable $e) {
            error_log('[Advertising Admin Error] ' . $e->getMessage());
            $error = 'Erro ao salvar configurações de publicidade: ' . $e->getMessage();
        }
    }
}

$portalOptions = ThemeManager::getThemeOptions($portalThemeSlug);
$partner1Image = AffiliateManager::sanitizeRawImageUrl((string)($portalOptions['partner_banner_image'] ?? ''));
$partner1Link = AffiliateManager::sanitizeAffiliateLink((string)($portalOptions['partner_banner_link'] ?? ''));
$partner2Image = AffiliateManager::sanitizeRawImageUrl((string)($portalOptions['partner_banner_2_image'] ?? ''));
$partner2Link = AffiliateManager::sanitizeAffiliateLink((string)($portalOptions['partner_banner_2_link'] ?? ''));

$affConfig = AffiliateManager::getConfig();

// Contadores rápidos para o topo da gestão de catálogo
$totalCount = count($affConfig['items']);
$activeCount = 0;
$uncategorizedCount = 0;
foreach ($affConfig['items'] as $it) {
    if ($it['is_active'] && $it['url'] !== '' && $it['image'] !== '') {
        $activeCount++;
    }
    if (empty($it['categories'])) {
        $uncategorizedCount++;
    }
}
// Quando há mais de 10 produtos cadastrados, iniciar recolhido para manter a página enxuta e ágil
$startCollapsed = $totalCount > 10;

$pageTitle = 'Publicidade & Afiliados';
$activePage = 'advertising';
require __DIR__ . '/header.php';
?>
<style>
    .adv-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.75rem; }
    .adv-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius, 12px); box-shadow: 0 1px 3px rgba(0,0,0,0.03); padding: 1.75rem; margin-bottom: 1.75rem; }
    .adv-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; padding-bottom: 1.15rem; margin-bottom: 1.35rem; border-bottom: 1px solid var(--border); }
    .adv-card-title { font-size: 1.18rem; font-weight: 800; color: var(--text); display: flex; align-items: center; gap: 0.5rem; margin: 0; }
    .adv-card-desc { font-size: 0.86rem; color: var(--text-muted); margin-top: 0.25rem; }

    .adv-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 1.25rem; }
    .adv-grid-4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
    .partner-slot-box { border: 1px solid var(--border); border-radius: 10px; padding: 1.15rem; background: var(--bg); }

    .form-group { margin-bottom: 1rem; }
    .form-group:last-child { margin-bottom: 0; }
    .form-label { display: block; font-weight: 700; font-size: 0.84rem; color: var(--text); margin-bottom: 0.35rem; }
    .form-help { font-size: 0.78rem; color: var(--text-muted); margin-top: 0.25rem; }
    .form-control { width: 100%; padding: 0.6rem 0.8rem; border: 1px solid var(--border); border-radius: var(--radius, 8px); background: var(--surface); color: var(--text); font-size: 0.88rem; }
    .form-control:focus { outline: none; border-color: var(--primary-accent); }

    .image-picker-row { display: flex; align-items: center; gap: 0.9rem; margin-top: 0.4rem; }
    .image-preview-thumb { width: 88px; height: 88px; border-radius: 8px; border: 1px solid var(--border); object-fit: contain; background: var(--surface); flex-shrink: 0; }
    .image-preview-empty { width: 88px; height: 88px; border-radius: 8px; border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; color: var(--text-muted); background: var(--surface); flex-shrink: 0; }

    /* Barra de Ferramentas & Resumo para 100+ Produtos */
    .aff-stats-bar { display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center; margin-top: 1.1rem; }
    .aff-stat-pill { font-size: 0.8rem; font-weight: 700; padding: 0.35rem 0.75rem; border-radius: 9999px; background: var(--bg); border: 1px solid var(--border); color: var(--text); display: inline-flex; align-items: center; gap: 0.35rem; }
    .aff-stat-pill.highlight { border-color: var(--primary-accent); color: var(--primary-accent); }
    .aff-toolbar { display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center; margin-top: 1rem; padding: 0.85rem; border-radius: 10px; background: var(--bg); border: 1px solid var(--border); }
    .aff-toolbar .form-control { width: auto; flex: 1 1 200px; padding: 0.5rem 0.75rem; font-size: 0.84rem; }
    .aff-toolbar select.form-control { flex: 0 1 205px; }
    .aff-toolbar-actions { display: flex; gap: 0.45rem; flex-wrap: wrap; margin-left: auto; }
    .aff-filter-info { font-size: 0.8rem; color: var(--text-muted); margin-top: 0.6rem; display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap; }

    /* Lista Dinâmica de Cards de Afiliados */
    .aff-list { display: flex; flex-direction: column; gap: 0.85rem; margin-top: 0.9rem; }
    .aff-item-card { border: 1px solid var(--border); border-radius: 10px; background: var(--bg); padding: 0.95rem 1.15rem; transition: border-color 0.15s, opacity 0.15s; }
    .aff-item-card.is-paused { opacity: 0.68; border-style: dashed; }
    .aff-item-card.is-collapsed .aff-item-body { display: none; }
    .aff-item-card.is-collapsed .aff-item-top { padding-bottom: 0; margin-bottom: 0; border-bottom: none; }
    .aff-item-top { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; padding-bottom: 0.75rem; margin-bottom: 0.9rem; border-bottom: 1px solid var(--border); }
    .aff-item-summary { display: flex; align-items: center; gap: 0.65rem; min-width: 0; flex: 1 1 260px; cursor: pointer; }
    .aff-mini-thumb { width: 34px; height: 34px; border-radius: 6px; border: 1px solid var(--border); object-fit: contain; background: var(--surface); flex-shrink: 0; }
    .aff-mini-empty { width: 34px; height: 34px; border-radius: 6px; border: 1px dashed var(--border); display: inline-flex; align-items: center; justify-content: center; font-size: 0.85rem; color: var(--text-muted); background: var(--surface); flex-shrink: 0; }
    .aff-summary-text { display: flex; flex-direction: column; min-width: 0; gap: 0.2rem; }
    .aff-summary-title-row { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
    .aff-item-badge { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; color: var(--primary-accent); white-space: nowrap; }
    .aff-summary-title { font-size: 0.88rem; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 340px; }
    .aff-summary-cats { display: flex; flex-wrap: wrap; gap: 0.3rem; }
    .aff-cat-tag { font-size: 0.7rem; font-weight: 700; padding: 0.12rem 0.5rem; border-radius: 9999px; background: var(--surface); border: 1px solid var(--border); color: var(--text); }
    .aff-cat-tag.general { color: var(--text-muted); border-style: dashed; }

    .aff-item-actions { display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap; }
    .aff-item-body { display: grid; grid-template-columns: 185px 1fr; gap: 1.25rem; align-items: start; }
    @media (max-width: 720px) {
        .aff-item-body { grid-template-columns: 1fr; }
    }
    .aff-thumb-col { display: flex; flex-direction: column; align-items: center; gap: 0.5rem; padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); text-align: center; }
    .aff-thumb-box { width: 140px; height: 140px; display: flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 6px; background: var(--bg); border: 1px dashed var(--border); }
    .aff-thumb-box img { width: 100%; height: 100%; object-fit: contain; }
    .aff-url-row { display: flex; gap: 0.5rem; align-items: stretch; flex-wrap: wrap; }
    .aff-url-row .form-control { flex: 1 1 240px; }
    .aff-fetch-status { font-size: 0.8rem; margin-top: 0.35rem; font-weight: 600; min-height: 1.1rem; }
    .aff-fetch-status.ok { color: #16a34a; }
    .aff-fetch-status.err { color: #dc2626; }
    .aff-fetch-status.loading { color: var(--primary-accent); }

    /* Seletor de Múltiplas Categorias (Chips) */
    .aff-cats-grid { display: flex; flex-wrap: wrap; gap: 0.45rem; padding: 0.65rem; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); }
    .aff-cat-chip { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.3rem 0.65rem; border-radius: 9999px; border: 1px solid var(--border); background: var(--bg); color: var(--text); font-size: 0.8rem; font-weight: 600; cursor: pointer; user-select: none; transition: border-color 0.15s, background 0.15s, color 0.15s; }
    .aff-cat-chip:hover { border-color: var(--primary-accent); }
    .aff-cat-chip input { margin: 0; accent-color: var(--primary-accent); cursor: pointer; }
    .aff-cat-chip.is-checked { border-color: var(--primary-accent); background: rgba(225, 6, 0, 0.08); color: var(--primary-accent); font-weight: 700; }

    .aff-empty-state { text-align: center; padding: 2.25rem 1rem; border: 2px dashed var(--border); border-radius: 10px; color: var(--text-muted); background: var(--bg); }

    /* Alertas */
    .alert-success { background: #dcfce7; color: #166534; padding: 0.9rem 1.1rem; border-radius: var(--radius, 8px); margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; }
    .alert-error { background: #fee2e2; color: #991b1b; padding: 0.9rem 1.1rem; border-radius: var(--radius, 8px); margin-bottom: 1.25rem; font-weight: 600; font-size: 0.9rem; }
    .alert-warn { background: #fef3c7; color: #92400e; padding: 0.9rem 1.1rem; border-radius: var(--radius, 8px); margin-bottom: 1.25rem; font-size: 0.88rem; }
    [data-theme="dark"] .alert-success { background: #064e3b; color: #6ee7b7; }
    [data-theme="dark"] .alert-error { background: #7f1d1d; color: #fca5a5; }
    [data-theme="dark"] .alert-warn { background: #78350f; color: #fde68a; }

    .sticky-save-bar { position: sticky; bottom: 1rem; z-index: 50; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.18); }

    /* Modal de Mídia */
    .modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 9999; display: none; align-items: center; justify-content: center; backdrop-filter: blur(2px); }
    .modal-container { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; width: 92%; max-width: 860px; max-height: 85vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3); }
    .modal-header { padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
    .modal-body { padding: 1.25rem 1.5rem; overflow-y: auto; flex-grow: 1; }
    .modal-footer { padding: 1rem 1.5rem; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
    .modal-media-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 0.85rem; margin-top: 0.75rem; }
    .modal-media-item { border: 2px solid transparent; border-radius: 8px; overflow: hidden; cursor: pointer; aspect-ratio: 1; position: relative; background: var(--bg); transition: border-color 0.15s, transform 0.15s; }
    .modal-media-item:hover { transform: scale(1.02); }
    .modal-media-item.selected { border-color: var(--primary-accent); }
    .modal-media-item img { width: 100%; height: 100%; object-fit: cover; }
</style>

<div class="container">
    <?php if ($message !== ''): ?>
        <div class="alert-success"><?= Security::e($message) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert-error"><?= Security::e($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($warnings)): ?>
        <div class="alert-warn">
            <strong>Atenção na captura automática de imagens:</strong>
            <ul style="margin: 0.4rem 0 0 1.2rem; padding: 0;">
                <?php foreach ($warnings as $w): ?>
                    <li><?= Security::e($w) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="adv-header">
        <div>
            <h1 style="font-size: 1.6rem; font-weight: 800; letter-spacing: -0.02em; display: flex; align-items: center; gap: 0.5rem; margin: 0;">
                <?= Icon::svg('campaign', '', 24) ?>
                Publicidade &amp; Afiliados
            </h1>
            <p style="color: var(--text-muted); font-size: 0.92rem; margin-top: 0.3rem;">
                Gerencie os banners de parceiros oficiais e o catálogo de produtos afiliados. O site exibe <strong>no máximo 2 produtos por página</strong>, priorizando a categoria da notícia ou página de categoria (com fallback aleatório).
            </p>
        </div>
        <a href="/" target="_blank" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 0.4rem;">
            <?= Icon::svg('open_in_new', '', 16) ?>
            Ver no Site
        </a>
    </div>

    <form method="POST" action="/admin/advertising.php" id="advertisingForm">
        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
        <input type="hidden" name="aff_items_json" id="aff_items_json" value="">

        <!-- BLOCO 1: BANNERS DE PARCEIROS OFICIAIS (PUBLICIDADE PRINCIPAL) -->
        <section class="adv-card" aria-labelledby="heading-partner-banners">
            <div class="adv-card-head">
                <div>
                    <h2 id="heading-partner-banners" class="adv-card-title">
                        1. Banners de Publicidade (Parceiro Oficial)
                    </h2>
                    <p class="adv-card-desc">
                        Banners exibidos no topo da barra lateral direita do tema Portal de Notícias. Ao clicar, abrem em nova guia.
                    </p>
                </div>
            </div>

            <div class="adv-grid-2">
                <!-- Slot 1 -->
                <div class="partner-slot-box">
                    <div style="font-weight: 800; font-size: 0.9rem; margin-bottom: 0.85rem; color: var(--text);">Banner Principal de Parceiro</div>
                    <div class="form-group">
                        <label class="form-label" for="partner_banner_link">Link de Destino</label>
                        <input type="text" inputmode="url" class="form-control" id="partner_banner_link" name="partner_banner_link" value="<?= Security::e($partner1Link) ?>" placeholder="https://...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Imagem do Banner</label>
                        <input type="hidden" id="partner_banner_image" name="partner_banner_image" value="<?= Security::e($partner1Image) ?>">
                        <div class="image-picker-row">
                            <div id="preview_partner_1">
                                <?php if ($partner1Image !== ''): ?>
                                    <img src="<?= Security::e($partner1Image) ?>" class="image-preview-thumb" alt="Banner 1">
                                <?php else: ?>
                                    <div class="image-preview-empty">📷</div>
                                <?php endif; ?>
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 0.4rem;">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openMediaModalForPartner('partner_banner_image', 'preview_partner_1')">
                                    📷 Escolher / Enviar Imagem
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" style="color: #dc2626;" onclick="clearPartnerImage('partner_banner_image', 'preview_partner_1')">
                                    Remover Imagem
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Slot 2 -->
                <div class="partner-slot-box">
                    <div style="font-weight: 800; font-size: 0.9rem; margin-bottom: 0.85rem; color: var(--text);">2º Banner Lateral (Opcional)</div>
                    <div class="form-group">
                        <label class="form-label" for="partner_banner_2_link">Link de Destino</label>
                        <input type="text" inputmode="url" class="form-control" id="partner_banner_2_link" name="partner_banner_2_link" value="<?= Security::e($partner2Link) ?>" placeholder="https://... (deixe vazio para ocultar)">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Imagem do 2º Banner</label>
                        <input type="hidden" id="partner_banner_2_image" name="partner_banner_2_image" value="<?= Security::e($partner2Image) ?>">
                        <div class="image-picker-row">
                            <div id="preview_partner_2">
                                <?php if ($partner2Image !== ''): ?>
                                    <img src="<?= Security::e($partner2Image) ?>" class="image-preview-thumb" alt="Banner 2">
                                <?php else: ?>
                                    <div class="image-preview-empty">📷</div>
                                <?php endif; ?>
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 0.4rem;">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openMediaModalForPartner('partner_banner_2_image', 'preview_partner_2')">
                                    📷 Escolher / Enviar Imagem
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" style="color: #dc2626;" onclick="clearPartnerImage('partner_banner_2_image', 'preview_partner_2')">
                                    Remover Imagem
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- BLOCO 2: SEÇÃO DE AFILIADOS (CATÁLOGO CATEGORIZADO — EXIBE ATÉ 2 POR PÁGINA) -->
        <section class="adv-card" aria-labelledby="heading-affiliates">
            <div class="adv-card-head">
                <div>
                    <h2 id="heading-affiliates" class="adv-card-title">
                        2. Seção de Afiliados (Vitrine abaixo da Publicidade)
                    </h2>
                    <p class="adv-card-desc">
                        Cadastre até <strong><?= AffiliateManager::MAX_ITEMS ?> produtos</strong> e marque uma ou mais categorias (mesmas de <a href="/admin/categories.php" style="color: var(--primary-accent); font-weight: 700;">Categorias</a>). Em notícias e páginas de categoria, mostramos até <strong>2 produtos daquela categoria</strong>; se não houver suficientes, completamos com produtos aleatórios.
                    </p>
                </div>
                <button type="button" class="btn btn-primary" onclick="addAffiliateItem()" style="display: inline-flex; align-items: center; gap: 0.4rem; font-weight: 700;">
                    <?= Icon::svg('plus', '', 16) ?>
                    Adicionar Afiliado
                </button>
            </div>

            <!-- Configurações Gerais do Cabeçalho da Vitrine -->
            <div class="adv-grid-4" style="padding: 1rem; border-radius: 10px; background: var(--bg); border: 1px solid var(--border);">
                <div class="form-group">
                    <label class="form-label" for="aff_enabled">Status da Seção</label>
                    <select class="form-control" id="aff_enabled" name="aff_enabled">
                        <option value="1" <?= $affConfig['enabled'] ? 'selected' : '' ?>>Ativada (Visível no site)</option>
                        <option value="0" <?= !$affConfig['enabled'] ? 'selected' : '' ?>>Pausada (Oculta)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="aff_section_title">Título da Vitrine (Opcional)</label>
                    <input type="text" class="form-control" id="aff_section_title" name="aff_section_title" value="<?= Security::e($affConfig['section_title']) ?>" maxlength="80" placeholder="Ex: Ofertas & Recomendados">
                </div>
                <div class="form-group">
                    <label class="form-label" for="aff_section_badge">Selo Superior Direito</label>
                    <input type="text" class="form-control" id="aff_section_badge" name="aff_section_badge" value="<?= Security::e($affConfig['section_badge']) ?>" maxlength="32" placeholder="Ex: Afiliados">
                    <input type="hidden" name="aff_section_label" value="<?= Security::e($affConfig['section_label']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="aff_default_cta">Texto Padrão do Botão</label>
                    <input type="text" class="form-control" id="aff_default_cta" name="aff_default_cta" value="<?= Security::e($affConfig['default_cta']) ?>" maxlength="40" placeholder="Ex: Ver Oferta">
                </div>
            </div>

            <!-- Contadores & Regra de Exibição -->
            <div class="aff-stats-bar">
                <span class="aff-stat-pill">Total: <strong id="statTotal"><?= $totalCount ?></strong> / <?= AffiliateManager::MAX_ITEMS ?></span>
                <span class="aff-stat-pill">Ativos no site: <strong id="statActive"><?= $activeCount ?></strong></span>
                <span class="aff-stat-pill">Sem categoria (Geral): <strong id="statUncategorized"><?= $uncategorizedCount ?></strong></span>
                <span class="aff-stat-pill highlight">Exibição pública: máx. <?= AffiliateManager::DEFAULT_DISPLAY_LIMIT ?> por página</span>
            </div>

            <!-- Barra de Busca, Filtro por Categoria e Recolhimento (facilita 100+ produtos) -->
            <div class="aff-toolbar" id="affToolbar" style="<?= $totalCount === 0 ? 'display: none;' : '' ?>">
                <input type="text" id="affSearchInput" class="form-control" placeholder="Buscar por título, link ou categoria..." oninput="applyAffiliateFilters()">
                <select id="affCategoryFilter" class="form-control" onchange="applyAffiliateFilters()">
                    <option value="__all__">Todas as categorias</option>
                    <option value="__none__">Sem categoria (Geral)</option>
                    <?php foreach ($availableCategories as $catItem): ?>
                        <option value="<?= Security::e($catItem['slug']) ?>"><?= Security::e($catItem['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="affStatusFilter" class="form-control" style="flex: 0 1 155px;" onchange="applyAffiliateFilters()">
                    <option value="all">Todos os status</option>
                    <option value="active">Somente ativos</option>
                    <option value="paused">Somente pausados</option>
                </select>
                <div class="aff-toolbar-actions">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="setAllCardsCollapsed(false)">Expandir todos</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="setAllCardsCollapsed(true)">Recolher todos</button>
                </div>
            </div>
            <div class="aff-filter-info" id="affFilterInfo" style="<?= $totalCount === 0 ? 'display: none;' : '' ?>">
                <span id="affVisibleCounter">Exibindo <?= $totalCount ?> de <?= $totalCount ?> produto(s)</span>
                <button type="button" id="affClearFiltersBtn" class="btn btn-secondary btn-sm" style="display: none; font-size: 0.76rem; padding: 0.2rem 0.55rem;" onclick="clearAffiliateFilters()">Limpar filtros</button>
            </div>

            <!-- Lista Dinâmica de Itens -->
            <div id="affiliateEmptyState" class="aff-empty-state" style="<?= empty($affConfig['items']) ? '' : 'display: none;' ?> margin-top: 1.25rem;">
                <p style="font-size: 1rem; font-weight: 700; color: var(--text); margin-bottom: 0.35rem;">Nenhum link de afiliado cadastrado ainda.</p>
                <p style="font-size: 0.86rem; margin-bottom: 1rem;">Clique no botão abaixo para incluir seu primeiro link de afiliado com captura automática de imagem.</p>
                <button type="button" class="btn btn-primary" onclick="addAffiliateItem()">
                    + Adicionar Primeiro Afiliado
                </button>
            </div>

            <div id="affiliateNoMatchState" class="aff-empty-state" style="display: none; margin-top: 0.9rem;">
                <p style="font-size: 0.95rem; font-weight: 700; color: var(--text); margin-bottom: 0.35rem;">Nenhum produto corresponde aos filtros atuais.</p>
                <button type="button" class="btn btn-secondary btn-sm" onclick="clearAffiliateFilters()">Mostrar todos os produtos</button>
            </div>

            <div id="affiliateItemsList" class="aff-list">
                <?php foreach ($affConfig['items'] as $idx => $item):
                    $itemCats = $item['categories'];
                ?>
                    <div class="aff-item-card <?= !$item['is_active'] ? 'is-paused' : '' ?> <?= $startCollapsed ? 'is-collapsed' : '' ?>" data-aff-card>
                        <input type="hidden" data-field="id" value="<?= Security::e($item['id']) ?>">
                        <input type="hidden" data-field="image" value="<?= Security::e($item['image']) ?>">
                        <input type="hidden" data-field="media_id" value="<?= Security::e($item['media_id']) ?>">

                        <div class="aff-item-top">
                            <div class="aff-item-summary" onclick="toggleAffiliateCardCollapse(this)" title="Clique para expandir ou recolher">
                                <span data-mini-preview>
                                    <?php if ($item['image'] !== ''): ?>
                                        <img src="<?= Security::e($item['image']) ?>" class="aff-mini-thumb" alt="">
                                    <?php else: ?>
                                        <span class="aff-mini-empty">📷</span>
                                    <?php endif; ?>
                                </span>
                                <div class="aff-summary-text">
                                    <div class="aff-summary-title-row">
                                        <span class="aff-item-badge" data-item-number>Afiliado #<?= $idx + 1 ?></span>
                                        <span class="aff-summary-title" data-summary-title><?= Security::e($item['title'] !== '' ? $item['title'] : ($item['url'] !== '' ? $item['url'] : 'Novo produto')) ?></span>
                                    </div>
                                    <div class="aff-summary-cats" data-summary-cats>
                                        <?php if (empty($itemCats)): ?>
                                            <span class="aff-cat-tag general">Geral / Aleatório</span>
                                        <?php else: ?>
                                            <?php foreach ($itemCats as $cSlug): ?>
                                                <span class="aff-cat-tag"><?= Security::e($categoryNameBySlug[$cSlug] ?? $cSlug) ?></span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="aff-item-actions">
                                <label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.82rem; font-weight: 700; cursor: pointer; margin-right: 0.35rem;">
                                    <input type="checkbox" data-field="is_active" value="1" <?= $item['is_active'] ? 'checked' : '' ?> onchange="toggleCardActiveState(this)">
                                    Ativo
                                </label>
                                <button type="button" class="btn btn-secondary btn-sm" data-toggle-collapse-btn onclick="toggleAffiliateCardCollapse(this)" title="Expandir/Recolher"><?= $startCollapsed ? 'Editar' : 'Recolher' ?></button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="moveAffiliateCard(this, -1)" title="Mover para cima">&uarr;</button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="moveAffiliateCard(this, 1)" title="Mover para baixo">&darr;</button>
                                <button type="button" class="btn btn-secondary btn-sm" style="color: #dc2626;" onclick="removeAffiliateCard(this)" title="Remover item">Remover</button>
                            </div>
                        </div>

                        <div class="aff-item-body">
                            <div class="aff-thumb-col">
                                <div class="aff-thumb-box" data-preview-box>
                                    <?php if ($item['image'] !== ''): ?>
                                        <img src="<?= Security::e($item['image']) ?>" alt="Preview Afiliado">
                                    <?php else: ?>
                                        <span style="font-size: 0.78rem; color: var(--text-muted); padding: 0.5rem;">Automática pelo link ou manual</span>
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" style="width: 100%; font-size: 0.78rem;" onclick="openMediaModalForAffiliate(this)">
                                    📷 Biblioteca / Enviar
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" style="width: 100%; font-size: 0.75rem; color: #dc2626;" onclick="clearAffiliateImage(this)">
                                    Limpar Imagem
                                </button>
                            </div>

                            <div>
                                <div class="form-group">
                                    <label class="form-label">Link de Afiliado (abre em nova guia) *</label>
                                    <div class="aff-url-row">
                                        <input type="text" inputmode="url" class="form-control" data-field="url" value="<?= Security::e($item['url']) ?>" placeholder="https://amzn.to/... ou link da loja parceira" oninput="updateCardSummary(this.closest('[data-aff-card]'))">
                                        <button type="button" class="btn btn-secondary" data-fetch-btn onclick="fetchFromAffiliateLink(this)" style="font-weight: 700; white-space: nowrap;">
                                            🔍 Buscar do Link
                                        </button>
                                    </div>
                                    <div class="aff-fetch-status" data-fetch-status></div>
                                    <p class="form-help">Se deixar sem imagem, buscaremos automaticamente a foto do link ao clicar em <strong>Buscar do Link</strong> ou ao <strong>Salvar</strong>.</p>
                                </div>

                                <div class="adv-grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Título do Produto / Oferta (Opcional)</label>
                                        <input type="text" class="form-control" data-field="title" value="<?= Security::e($item['title']) ?>" maxlength="140" placeholder="Extraído do link ou digite (vazio = só imagem + botão)" oninput="updateCardSummary(this.closest('[data-aff-card]'))">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Texto do Botão (Opcional)</label>
                                        <input type="text" class="form-control" data-field="cta_text" value="<?= Security::e($item['cta_text']) ?>" maxlength="40" placeholder="Padrão: <?= Security::e($affConfig['default_cta']) ?>">
                                    </div>
                                </div>

                                <div class="form-group" style="margin-top: 0.9rem;">
                                    <label class="form-label">Categorias do Produto (pode marcar mais de uma)</label>
                                    <?php if (empty($availableCategories)): ?>
                                        <p class="form-help">Nenhuma categoria ativa encontrada em <a href="/admin/categories.php" style="color: var(--primary-accent);">Categorias</a>.</p>
                                    <?php else: ?>
                                        <div class="aff-cats-grid">
                                            <?php foreach ($availableCategories as $catItem):
                                                $isChecked = in_array($catItem['slug'], $itemCats, true);
                                            ?>
                                                <label class="aff-cat-chip <?= $isChecked ? 'is-checked' : '' ?>">
                                                    <input type="checkbox" data-cat-checkbox value="<?= Security::e($catItem['slug']) ?>" <?= $isChecked ? 'checked' : '' ?> onchange="onCategoryChipChange(this)">
                                                    <span><?= Security::e($catItem['name']) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <p class="form-help">Deixe todas desmarcadas se quiser que o produto entre apenas no sorteio geral/aleatório.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="sticky-save-bar">
            <span style="font-size: 0.85rem; color: var(--text-muted);">
                O salvamento envia todos os produtos (inclusive os filtrados ou recolhidos) e atualiza o site imediatamente.
            </span>
            <div style="display: flex; gap: 0.75rem; align-items: center;">
                <button type="button" class="btn btn-secondary" onclick="addAffiliateItem()">+ Novo Afiliado</button>
                <button type="submit" class="btn btn-primary" style="padding: 0.7rem 1.75rem; font-weight: 800;">
                    💾 Salvar Publicidade &amp; Afiliados
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Modal da Biblioteca de Mídias -->
<div id="mediaModal" class="modal-backdrop">
    <div class="modal-container">
        <div class="modal-header">
            <h3 style="font-size: 1.15rem; font-weight: 700; margin: 0;">Biblioteca de Mídias</h3>
            <button type="button" class="btn btn-secondary" onclick="closeMediaModal()" style="padding: 0.3rem 0.6rem;">&times;</button>
        </div>
        <div style="padding: 0.75rem 1.5rem; background: var(--bg); border-bottom: 1px solid var(--border); display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
            <input type="text" id="modalSearchInput" placeholder="Buscar imagem..." class="form-control" style="max-width: 280px; padding: 0.45rem 0.75rem;" oninput="filterMediaItems(this.value)">
            <label class="btn btn-secondary" style="cursor: pointer; margin: 0; font-size: 0.85rem;">
                ⬆️ Enviar Nova Imagem do Computador
                <input type="file" id="modalUploadInput" style="display: none;" accept="image/*" onchange="uploadFromModal(this)">
            </label>
            <span id="modalLoading" style="font-size: 0.85rem; color: var(--text-muted); display: none;">Carregando...</span>
        </div>
        <div class="modal-body">
            <div id="modalGrid" class="modal-media-grid"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeMediaModal()">Cancelar</button>
            <button type="button" class="btn btn-primary" id="btnSelectMedia" onclick="applyMediaSelection()" disabled>Usar Imagem Selecionada</button>
        </div>
    </div>
</div>

<script>
    var csrfToken = <?= json_encode($csrfToken) ?>;
    var defaultCtaPlaceholder = <?= json_encode('Padrão: ' . $affConfig['default_cta']) ?>;
    var availableCategories = <?= json_encode($availableCategories, JSON_UNESCAPED_UNICODE) ?>;
    var categoryNameBySlug = <?= json_encode($categoryNameBySlug, JSON_UNESCAPED_UNICODE) ?>;
    var maxAffiliateItems = <?= (int)AffiliateManager::MAX_ITEMS ?>;

    // Estado do seletor de mídia (suporta tanto Banner Parceiro quanto Card de Afiliado)
    var mediaTargetContext = null;
    var selectedMediaItem = null;
    var searchDebounceTimer = null;

    function isSafeMediaUrl(url) {
        if (typeof url !== 'string' || url.trim() === '') return false;
        var u = url.trim();
        return (u.startsWith('/') && !u.startsWith('//') && !u.startsWith('/\\'))
            || u.startsWith('https://')
            || u.startsWith('http://');
    }

    function getCardCategories(card) {
        var cats = [];
        card.querySelectorAll('[data-cat-checkbox]:checked').forEach(function(cb) {
            if (cb.value) cats.push(cb.value);
        });
        return cats;
    }

    function updateCardSummary(card) {
        if (!card) return;
        var titleInput = card.querySelector('[data-field="title"]');
        var urlInput = card.querySelector('[data-field="url"]');
        var summaryTitleEl = card.querySelector('[data-summary-title]');
        if (summaryTitleEl) {
            var t = titleInput ? titleInput.value.trim() : '';
            var u = urlInput ? urlInput.value.trim() : '';
            summaryTitleEl.textContent = t !== '' ? t : (u !== '' ? u : 'Novo produto');
        }

        var summaryCatsEl = card.querySelector('[data-summary-cats]');
        if (summaryCatsEl) {
            summaryCatsEl.replaceChildren();
            var cats = getCardCategories(card);
            if (cats.length === 0) {
                var genTag = document.createElement('span');
                genTag.className = 'aff-cat-tag general';
                genTag.textContent = 'Geral / Aleatório';
                summaryCatsEl.appendChild(genTag);
            } else {
                cats.forEach(function(slug) {
                    var tag = document.createElement('span');
                    tag.className = 'aff-cat-tag';
                    tag.textContent = categoryNameBySlug[slug] || slug;
                    summaryCatsEl.appendChild(tag);
                });
            }
        }
    }

    function onCategoryChipChange(checkbox) {
        var chip = checkbox.closest('.aff-cat-chip');
        if (chip) {
            chip.classList.toggle('is-checked', checkbox.checked);
        }
        var card = checkbox.closest('[data-aff-card]');
        updateCardSummary(card);
        refreshAffiliateStats();
        applyAffiliateFilters();
    }

    function toggleAffiliateCardCollapse(el) {
        var card = el.closest('[data-aff-card]');
        if (!card) return;
        var collapsed = card.classList.toggle('is-collapsed');
        var btn = card.querySelector('[data-toggle-collapse-btn]');
        if (btn) {
            btn.textContent = collapsed ? 'Editar' : 'Recolher';
        }
    }

    function setAllCardsCollapsed(collapsed) {
        document.querySelectorAll('#affiliateItemsList [data-aff-card]').forEach(function(card) {
            card.classList.toggle('is-collapsed', collapsed);
            var btn = card.querySelector('[data-toggle-collapse-btn]');
            if (btn) {
                btn.textContent = collapsed ? 'Editar' : 'Recolher';
            }
        });
    }

    function refreshAffiliateStats() {
        var cards = document.querySelectorAll('#affiliateItemsList [data-aff-card]');
        var total = cards.length;
        var active = 0;
        var uncat = 0;

        cards.forEach(function(card, idx) {
            var numLabel = card.querySelector('[data-item-number]');
            if (numLabel) {
                numLabel.textContent = 'Afiliado #' + (idx + 1);
            }
            var activeCb = card.querySelector('[data-field="is_active"]');
            var urlVal = (card.querySelector('[data-field="url"]').value || '').trim();
            var imgVal = (card.querySelector('[data-field="image"]').value || '').trim();
            if (activeCb && activeCb.checked && urlVal !== '' && imgVal !== '') {
                active++;
            }
            if (getCardCategories(card).length === 0) {
                uncat++;
            }
        });

        var statTotal = document.getElementById('statTotal');
        var statActive = document.getElementById('statActive');
        var statUncat = document.getElementById('statUncategorized');
        if (statTotal) statTotal.textContent = String(total);
        if (statActive) statActive.textContent = String(active);
        if (statUncat) statUncat.textContent = String(uncat);

        var emptyState = document.getElementById('affiliateEmptyState');
        if (emptyState) emptyState.style.display = total === 0 ? '' : 'none';

        var toolbar = document.getElementById('affToolbar');
        var filterInfo = document.getElementById('affFilterInfo');
        if (toolbar) toolbar.style.display = total === 0 ? 'none' : '';
        if (filterInfo) filterInfo.style.display = total === 0 ? 'none' : '';
    }

    function applyAffiliateFilters() {
        var cards = document.querySelectorAll('#affiliateItemsList [data-aff-card]');
        var q = (document.getElementById('affSearchInput').value || '').trim().toLowerCase();
        var catFilter = document.getElementById('affCategoryFilter').value || '__all__';
        var statusFilter = document.getElementById('affStatusFilter').value || 'all';

        var visibleCount = 0;

        cards.forEach(function(card) {
            var title = (card.querySelector('[data-field="title"]').value || '').toLowerCase();
            var url = (card.querySelector('[data-field="url"]').value || '').toLowerCase();
            var cats = getCardCategories(card);
            var catNamesLower = cats.map(function(s) { return (categoryNameBySlug[s] || s).toLowerCase(); }).join(' ');
            var isActive = Boolean(card.querySelector('[data-field="is_active"]').checked);

            var matchesSearch = (q === '') || title.includes(q) || url.includes(q) || catNamesLower.includes(q);
            var matchesCat = true;
            if (catFilter === '__none__') {
                matchesCat = cats.length === 0;
            } else if (catFilter !== '__all__') {
                matchesCat = cats.indexOf(catFilter) !== -1;
            }
            var matchesStatus = (statusFilter === 'all')
                || (statusFilter === 'active' && isActive)
                || (statusFilter === 'paused' && !isActive);

            var show = matchesSearch && matchesCat && matchesStatus;
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        var counterEl = document.getElementById('affVisibleCounter');
        if (counterEl) {
            counterEl.textContent = 'Exibindo ' + visibleCount + ' de ' + cards.length + ' produto(s)';
        }

        var hasActiveFilters = (q !== '' || catFilter !== '__all__' || statusFilter !== 'all');
        var clearBtn = document.getElementById('affClearFiltersBtn');
        if (clearBtn) clearBtn.style.display = hasActiveFilters ? '' : 'none';

        var noMatchEl = document.getElementById('affiliateNoMatchState');
        if (noMatchEl) {
            noMatchEl.style.display = (cards.length > 0 && visibleCount === 0) ? '' : 'none';
        }
    }

    function clearAffiliateFilters() {
        document.getElementById('affSearchInput').value = '';
        document.getElementById('affCategoryFilter').value = '__all__';
        document.getElementById('affStatusFilter').value = 'all';
        applyAffiliateFilters();
    }

    function reindexAffiliateCards() {
        refreshAffiliateStats();
        applyAffiliateFilters();
    }

    function buildCategoryChipsContainer() {
        var wrapper = document.createElement('div');
        wrapper.className = 'form-group';
        wrapper.style.marginTop = '0.9rem';

        var label = document.createElement('label');
        label.className = 'form-label';
        label.textContent = 'Categorias do Produto (pode marcar mais de uma)';
        wrapper.appendChild(label);

        if (!Array.isArray(availableCategories) || availableCategories.length === 0) {
            var emptyHelp = document.createElement('p');
            emptyHelp.className = 'form-help';
            emptyHelp.textContent = 'Nenhuma categoria ativa cadastrada em Categorias.';
            wrapper.appendChild(emptyHelp);
            return wrapper;
        }

        var grid = document.createElement('div');
        grid.className = 'aff-cats-grid';

        availableCategories.forEach(function(cat) {
            var chip = document.createElement('label');
            chip.className = 'aff-cat-chip';

            var cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.setAttribute('data-cat-checkbox', '');
            cb.value = cat.slug;
            cb.onchange = function() { onCategoryChipChange(cb); };

            var span = document.createElement('span');
            span.textContent = cat.name;

            chip.appendChild(cb);
            chip.appendChild(span);
            grid.appendChild(chip);
        });

        wrapper.appendChild(grid);

        var help = document.createElement('p');
        help.className = 'form-help';
        help.textContent = 'Deixe todas desmarcadas se quiser que o produto entre apenas no sorteio geral/aleatório.';
        wrapper.appendChild(help);

        return wrapper;
    }

    function addAffiliateItem() {
        var list = document.getElementById('affiliateItemsList');
        if (list.querySelectorAll('[data-aff-card]').length >= maxAffiliateItems) {
            alert('Limite máximo de ' + maxAffiliateItems + ' produtos atingido.');
            return;
        }

        // Limpar filtros ativos para garantir que o novo card apareça imediatamente
        clearAffiliateFilters();

        var uniqueId = 'aff_' + Math.random().toString(16).slice(2, 10) + Date.now().toString(16).slice(-4);
        var card = document.createElement('div');
        card.className = 'aff-item-card';
        card.setAttribute('data-aff-card', '');

        card.innerHTML =
            '<input type="hidden" data-field="id" value="">' +
            '<input type="hidden" data-field="image" value="">' +
            '<input type="hidden" data-field="media_id" value="">' +
            '<div class="aff-item-top">' +
                '<div class="aff-item-summary" onclick="toggleAffiliateCardCollapse(this)" title="Clique para expandir ou recolher">' +
                    '<span data-mini-preview><span class="aff-mini-empty">📷</span></span>' +
                    '<div class="aff-summary-text">' +
                        '<div class="aff-summary-title-row">' +
                            '<span class="aff-item-badge" data-item-number>Novo Afiliado</span>' +
                            '<span class="aff-summary-title" data-summary-title>Novo produto</span>' +
                        '</div>' +
                        '<div class="aff-summary-cats" data-summary-cats><span class="aff-cat-tag general">Geral / Aleatório</span></div>' +
                    '</div>' +
                '</div>' +
                '<div class="aff-item-actions">' +
                    '<label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.82rem; font-weight: 700; cursor: pointer; margin-right: 0.35rem;">' +
                        '<input type="checkbox" data-field="is_active" value="1" checked onchange="toggleCardActiveState(this)"> Ativo' +
                    '</label>' +
                    '<button type="button" class="btn btn-secondary btn-sm" data-toggle-collapse-btn onclick="toggleAffiliateCardCollapse(this)" title="Expandir/Recolher">Recolher</button>' +
                    '<button type="button" class="btn btn-secondary btn-sm" onclick="moveAffiliateCard(this, -1)" title="Mover para cima">&uarr;</button>' +
                    '<button type="button" class="btn btn-secondary btn-sm" onclick="moveAffiliateCard(this, 1)" title="Mover para baixo">&darr;</button>' +
                    '<button type="button" class="btn btn-secondary btn-sm" style="color: #dc2626;" onclick="removeAffiliateCard(this)" title="Remover item">Remover</button>' +
                '</div>' +
            '</div>' +
            '<div class="aff-item-body">' +
                '<div class="aff-thumb-col">' +
                    '<div class="aff-thumb-box" data-preview-box>' +
                        '<span style="font-size: 0.78rem; color: var(--text-muted); padding: 0.5rem;">Automática pelo link ou manual</span>' +
                    '</div>' +
                    '<button type="button" class="btn btn-secondary btn-sm" style="width: 100%; font-size: 0.78rem;" onclick="openMediaModalForAffiliate(this)">📷 Biblioteca / Enviar</button>' +
                    '<button type="button" class="btn btn-secondary btn-sm" style="width: 100%; font-size: 0.75rem; color: #dc2626;" onclick="clearAffiliateImage(this)">Limpar Imagem</button>' +
                '</div>' +
                '<div data-fields-col>' +
                    '<div class="form-group">' +
                        '<label class="form-label">Link de Afiliado (abre em nova guia) *</label>' +
                        '<div class="aff-url-row">' +
                            '<input type="text" inputmode="url" class="form-control" data-field="url" value="" placeholder="https://amzn.to/... ou link da loja parceira" oninput="updateCardSummary(this.closest(\'[data-aff-card]\'))">' +
                            '<button type="button" class="btn btn-secondary" data-fetch-btn onclick="fetchFromAffiliateLink(this)" style="font-weight: 700; white-space: nowrap;">🔍 Buscar do Link</button>' +
                        '</div>' +
                        '<div class="aff-fetch-status" data-fetch-status></div>' +
                        '<p class="form-help">Se deixar sem imagem, buscaremos automaticamente a foto do link ao clicar em <strong>Buscar do Link</strong> ou ao <strong>Salvar</strong>.</p>' +
                    '</div>' +
                    '<div class="adv-grid-2">' +
                        '<div class="form-group">' +
                            '<label class="form-label">Título do Produto / Oferta (Opcional)</label>' +
                            '<input type="text" class="form-control" data-field="title" value="" maxlength="140" placeholder="Extraído do link ou digite (vazio = só imagem + botão)" oninput="updateCardSummary(this.closest(\'[data-aff-card]\'))">' +
                        '</div>' +
                        '<div class="form-group">' +
                            '<label class="form-label">Texto do Botão (Opcional)</label>' +
                            '<input type="text" class="form-control" data-field="cta_text" value="" maxlength="40">' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';

        card.querySelector('[data-field="id"]').value = uniqueId;
        card.querySelector('[data-field="cta_text"]').placeholder = defaultCtaPlaceholder;
        card.querySelector('[data-fields-col]').appendChild(buildCategoryChipsContainer());

        // Inserir no topo para facilitar a edição quando o catálogo tiver 100+ itens
        list.insertBefore(card, list.firstChild);
        reindexAffiliateCards();

        var urlInput = card.querySelector('[data-field="url"]');
        if (urlInput) {
            urlInput.focus();
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function toggleCardActiveState(checkbox) {
        var card = checkbox.closest('[data-aff-card]');
        if (!card) return;
        card.classList.toggle('is-paused', !checkbox.checked);
        refreshAffiliateStats();
        applyAffiliateFilters();
    }

    function moveAffiliateCard(btn, direction) {
        var card = btn.closest('[data-aff-card]');
        var list = document.getElementById('affiliateItemsList');
        if (!card || !list) return;

        if (direction < 0 && card.previousElementSibling) {
            list.insertBefore(card, card.previousElementSibling);
        } else if (direction > 0 && card.nextElementSibling) {
            list.insertBefore(card.nextElementSibling, card);
        }
        reindexAffiliateCards();
    }

    function removeAffiliateCard(btn) {
        var card = btn.closest('[data-aff-card]');
        if (!card) return;
        card.remove();
        reindexAffiliateCards();
    }

    function setCardPreviewImage(card, imageUrl) {
        var previewBox = card.querySelector('[data-preview-box]');
        if (previewBox) {
            previewBox.replaceChildren();
            if (imageUrl && isSafeMediaUrl(imageUrl)) {
                var img = document.createElement('img');
                img.src = imageUrl;
                img.alt = 'Preview Afiliado';
                previewBox.appendChild(img);
            } else {
                var span = document.createElement('span');
                span.style.fontSize = '0.78rem';
                span.style.color = 'var(--text-muted)';
                span.style.padding = '0.5rem';
                span.textContent = 'Automática pelo link ou manual';
                previewBox.appendChild(span);
            }
        }

        var miniPreview = card.querySelector('[data-mini-preview]');
        if (miniPreview) {
            miniPreview.replaceChildren();
            if (imageUrl && isSafeMediaUrl(imageUrl)) {
                var mImg = document.createElement('img');
                mImg.src = imageUrl;
                mImg.className = 'aff-mini-thumb';
                mImg.alt = '';
                miniPreview.appendChild(mImg);
            } else {
                var mEmpty = document.createElement('span');
                mEmpty.className = 'aff-mini-empty';
                mEmpty.textContent = '📷';
                miniPreview.appendChild(mEmpty);
            }
        }
    }

    function clearAffiliateImage(btn) {
        var card = btn.closest('[data-aff-card]');
        if (!card) return;
        card.querySelector('[data-field="image"]').value = '';
        card.querySelector('[data-field="media_id"]').value = '';
        setCardPreviewImage(card, '');
        refreshAffiliateStats();
    }

    function fetchFromAffiliateLink(btn) {
        var card = btn.closest('[data-aff-card]');
        if (!card) return;

        var urlInput = card.querySelector('[data-field="url"]');
        var statusEl = card.querySelector('[data-fetch-status]');
        var rawUrl = (urlInput.value || '').trim();

        if (rawUrl === '') {
            statusEl.className = 'aff-fetch-status err';
            statusEl.textContent = 'Cole o link de afiliado primeiro.';
            urlInput.focus();
            return;
        }

        btn.disabled = true;
        var originalBtnText = btn.textContent;
        btn.textContent = '⏳ Buscando...';
        statusEl.className = 'aff-fetch-status loading';
        statusEl.textContent = 'Acessando link e otimizando imagem em WebP/AVIF...';

        var formData = new FormData();
        formData.append('_csrf_token', csrfToken);
        formData.append('url', rawUrl);

        fetch('/admin/api/link-preview.php', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            btn.disabled = false;
            btn.textContent = originalBtnText;

            if (data && data.ok && isSafeMediaUrl(data.image_url)) {
                if (data.normalized_url) {
                    urlInput.value = data.normalized_url;
                }
                card.querySelector('[data-field="image"]').value = data.image_url;
                card.querySelector('[data-field="media_id"]').value = data.media_id || '';
                setCardPreviewImage(card, data.thumb_url || data.image_url);

                var titleInput = card.querySelector('[data-field="title"]');
                if (titleInput && titleInput.value.trim() === '' && data.title) {
                    titleInput.value = data.title;
                }

                updateCardSummary(card);
                refreshAffiliateStats();

                statusEl.className = 'aff-fetch-status ok';
                statusEl.textContent = '✓ Imagem capturada e otimizada localmente com sucesso!';
            } else {
                statusEl.className = 'aff-fetch-status err';
                statusEl.textContent = (data && data.error) ? data.error : 'Não foi possível capturar a imagem deste link.';
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.textContent = originalBtnText;
            statusEl.className = 'aff-fetch-status err';
            statusEl.textContent = 'Falha de rede ao consultar o link. Você pode escolher uma imagem manualmente.';
        });
    }

    // Serialização em JSON único no submit para suportar 100-500+ produtos sem bater no max_input_vars do PHP
    document.getElementById('advertisingForm').addEventListener('submit', function() {
        var payload = [];
        document.querySelectorAll('#affiliateItemsList [data-aff-card]').forEach(function(card) {
            var id = (card.querySelector('[data-field="id"]').value || '').trim();
            var url = (card.querySelector('[data-field="url"]').value || '').trim();
            var image = (card.querySelector('[data-field="image"]').value || '').trim();
            var mediaId = (card.querySelector('[data-field="media_id"]').value || '').trim();
            var title = (card.querySelector('[data-field="title"]').value || '').trim();
            var ctaText = (card.querySelector('[data-field="cta_text"]').value || '').trim();
            var isActive = Boolean(card.querySelector('[data-field="is_active"]').checked);
            var categories = getCardCategories(card);

            payload.push({
                id: id,
                url: url,
                image: image,
                media_id: mediaId,
                title: title,
                cta_text: ctaText,
                categories: categories,
                is_active: isActive ? 1 : 0
            });
        });

        document.getElementById('aff_items_json').value = JSON.stringify(payload);
    });

    // --- Integração com Modal da Biblioteca de Mídias ---
    function openMediaModalForPartner(inputId, previewBoxId) {
        mediaTargetContext = { type: 'partner', inputId: inputId, previewBoxId: previewBoxId };
        openMediaModal();
    }

    function clearPartnerImage(inputId, previewBoxId) {
        var input = document.getElementById(inputId);
        if (input) input.value = '';
        var box = document.getElementById(previewBoxId);
        if (box) {
            box.replaceChildren();
            var emptyDiv = document.createElement('div');
            emptyDiv.className = 'image-preview-empty';
            emptyDiv.textContent = '📷';
            box.appendChild(emptyDiv);
        }
    }

    function openMediaModalForAffiliate(btn) {
        var card = btn.closest('[data-aff-card]');
        if (!card) return;
        mediaTargetContext = { type: 'affiliate', card: card };
        openMediaModal();
    }

    function openMediaModal() {
        var searchInput = document.getElementById('modalSearchInput');
        if (searchInput) searchInput.value = '';
        document.getElementById('mediaModal').style.display = 'flex';
        loadMediaCatalog();
    }

    function closeMediaModal() {
        document.getElementById('mediaModal').style.display = 'none';
        selectedMediaItem = null;
        document.getElementById('btnSelectMedia').disabled = true;
    }

    function selectModalMediaCard(item, cardEl) {
        document.querySelectorAll('#modalGrid .modal-media-item').forEach(function(el) {
            el.classList.remove('selected');
        });
        if (cardEl) {
            cardEl.classList.add('selected');
        }
        selectedMediaItem = item;
        document.getElementById('btnSelectMedia').disabled = false;
    }

    function renderModalMessage(grid, text, isError) {
        grid.replaceChildren();
        var p = document.createElement('p');
        p.style.gridColumn = '1 / -1';
        p.style.textAlign = 'center';
        p.style.padding = '2rem';
        p.style.color = isError ? '#dc2626' : 'var(--text-muted)';
        p.textContent = text;
        grid.appendChild(p);
    }

    function loadMediaCatalog(query, autoSelectId) {
        var loadingEl = document.getElementById('modalLoading');
        var grid = document.getElementById('modalGrid');
        loadingEl.textContent = 'Carregando...';
        loadingEl.style.display = 'inline';

        var url = '/admin/api/media.php' + (query ? '?q=' + encodeURIComponent(query) : '');
        fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            loadingEl.style.display = 'none';
            if (data && data.ok && Array.isArray(data.media)) {
                renderModalGrid(data.media, autoSelectId);
            } else {
                renderModalMessage(grid, (data && data.error) ? data.error : 'Erro ao carregar mídias.', true);
            }
        })
        .catch(function() {
            loadingEl.style.display = 'none';
            renderModalMessage(grid, 'Falha de comunicação ao carregar a biblioteca de mídias.', true);
        });
    }

    function renderModalGrid(items, autoSelectId) {
        var grid = document.getElementById('modalGrid');
        grid.replaceChildren();
        if (!items || items.length === 0) {
            renderModalMessage(grid, 'Nenhuma imagem encontrada.', false);
            return;
        }

        items.forEach(function(item) {
            var card = document.createElement('div');
            card.className = 'modal-media-item';
            card.title = item.original_name || 'Mídia';

            var img = document.createElement('img');
            var candidateUrl = item.thumb_url || item.full_url || '';
            img.src = isSafeMediaUrl(candidateUrl) ? candidateUrl : '';
            img.alt = item.original_name || 'Mídia';
            img.loading = 'lazy';
            card.appendChild(img);

            card.onclick = function() { selectModalMediaCard(item, card); };
            card.ondblclick = function() {
                selectModalMediaCard(item, card);
                applyMediaSelection();
            };

            grid.appendChild(card);

            if (autoSelectId && String(item.id) === String(autoSelectId)) {
                selectModalMediaCard(item, card);
            }
        });
    }

    function filterMediaItems(query) {
        var clean = (query || '').trim();
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(function() {
            loadMediaCatalog(clean);
        }, 300);
    }

    function uploadFromModal(input) {
        if (!input.files || input.files.length === 0) return;
        var formData = new FormData();
        formData.append('media_file', input.files[0]);
        formData.append('_csrf_token', csrfToken);

        var loadingEl = document.getElementById('modalLoading');
        loadingEl.style.display = 'inline';
        loadingEl.textContent = 'Enviando e otimizando imagem...';

        fetch('/admin/media.php', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            input.value = '';
            if (data && data.ok && data.media) {
                loadMediaCatalog('', data.media.id);
            } else {
                loadingEl.style.display = 'none';
                alert('Erro no envio da imagem: ' + ((data && data.error) ? data.error : 'Falha ao processar'));
            }
        })
        .catch(function(err) {
            input.value = '';
            loadingEl.style.display = 'none';
            alert('Erro no envio da imagem: ' + err.message);
        });
    }

    function applyMediaSelection() {
        if (!selectedMediaItem || !mediaTargetContext) return;
        var url = selectedMediaItem.full_url || selectedMediaItem.thumb_url;
        if (!isSafeMediaUrl(url)) return;

        if (mediaTargetContext.type === 'partner') {
            var input = document.getElementById(mediaTargetContext.inputId);
            if (input) input.value = url;
            var box = document.getElementById(mediaTargetContext.previewBoxId);
            if (box) {
                box.replaceChildren();
                var img = document.createElement('img');
                img.src = url;
                img.className = 'image-preview-thumb';
                img.alt = selectedMediaItem.original_name || 'Preview';
                box.appendChild(img);
            }
        } else if (mediaTargetContext.type === 'affiliate' && mediaTargetContext.card) {
            var card = mediaTargetContext.card;
            card.querySelector('[data-field="image"]').value = url;
            card.querySelector('[data-field="media_id"]').value = String(selectedMediaItem.id || '');
            setCardPreviewImage(card, selectedMediaItem.thumb_url || url);
            refreshAffiliateStats();
            var statusEl = card.querySelector('[data-fetch-status]');
            if (statusEl) {
                statusEl.className = 'aff-fetch-status ok';
                statusEl.textContent = '✓ Imagem selecionada da Biblioteca de Mídias.';
            }
        }

        closeMediaModal();
    }

    window.addEventListener('click', function(event) {
        var modal = document.getElementById('mediaModal');
        if (event.target === modal) {
            closeMediaModal();
        }
    });
</script>

<?php require __DIR__ . '/footer.php'; ?>
