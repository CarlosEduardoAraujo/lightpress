<?php
declare(strict_types=1);

/**
 * LightPress / SpeedPress - Painel de Gestão de Publicidade & Vitrine de Afiliados
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\AffiliateManager;
use LightPress\Core\BlockCompiler;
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

            // 2. Processar Lista Dinâmica de Afiliados (com captura automática de imagem se só o link foi informado)
            $submittedItems = is_array($_POST['aff_items'] ?? null) ? $_POST['aff_items'] : [];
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
                $isActive = !empty($rawItem['is_active']) && in_array((string)$rawItem['is_active'], ['1', 'true', 'on', 'yes'], true);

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
                    'id'        => $itemId,
                    'url'       => $cleanUrl,
                    'image'     => $cleanImage,
                    'media_id'  => $mediaId,
                    'title'     => $title,
                    'cta_text'  => $ctaText,
                    'is_active' => $isActive,
                ];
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
    .image-preview-thumb { width: 88px; height: 88px; border-radius: 8px; border: 1px solid var(--border); object-fit: contain; background: var(--surface); shrink: 0; }
    .image-preview-empty { width: 88px; height: 88px; border-radius: 8px; border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; color: var(--text-muted); background: var(--surface); shrink: 0; }

    /* Lista Dinâmica de Cards de Afiliados */
    .aff-list { display: flex; flex-direction: column; gap: 1rem; margin-top: 1.25rem; }
    .aff-item-card { border: 1px solid var(--border); border-radius: 10px; background: var(--bg); padding: 1.15rem; transition: border-color 0.15s, opacity 0.15s; }
    .aff-item-card.is-paused { opacity: 0.68; border-style: dashed; }
    .aff-item-top { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; padding-bottom: 0.75rem; margin-bottom: 0.9rem; border-bottom: 1px solid var(--border); }
    .aff-item-badge { font-size: 0.78rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; color: var(--primary-accent); display: inline-flex; align-items: center; gap: 0.4rem; }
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
                Gerencie os banners de parceiros oficiais e a vitrine dinâmica de links de afiliados exibida logo abaixo na barra lateral do Portal de Notícias.
            </p>
        </div>
        <a href="/" target="_blank" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 0.4rem;">
            <?= Icon::svg('open_in_new', '', 16) ?>
            Ver no Site
        </a>
    </div>

    <form method="POST" action="/admin/advertising.php" id="advertisingForm">
        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">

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

        <!-- BLOCO 2: SEÇÃO DE AFILIADOS (LOGO ABAIXO DO BANNER ATUAL) -->
        <section class="adv-card" aria-labelledby="heading-affiliates">
            <div class="adv-card-head">
                <div>
                    <h2 id="heading-affiliates" class="adv-card-title">
                        2. Seção de Afiliados (Vitrine abaixo da Publicidade)
                    </h2>
                    <p class="adv-card-desc">
                        Adicione produtos, livros, equipamentos ou ofertas parceiras. Você pode escolher uma imagem ou colar <strong>apenas o link</strong> para buscarmos e otimizarmos a imagem automaticamente. Todos os links abrem em nova guia.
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

            <!-- Lista Dinâmica de Itens -->
            <div id="affiliateEmptyState" class="aff-empty-state" style="<?= empty($affConfig['items']) ? '' : 'display: none;' ?> margin-top: 1.25rem;">
                <p style="font-size: 1rem; font-weight: 700; color: var(--text); margin-bottom: 0.35rem;">Nenhum link de afiliado cadastrado ainda.</p>
                <p style="font-size: 0.86rem; margin-bottom: 1rem;">Clique no botão abaixo para incluir seu primeiro link de afiliado com captura automática de imagem.</p>
                <button type="button" class="btn btn-primary" onclick="addAffiliateItem()">
                    + Adicionar Primeiro Afiliado
                </button>
            </div>

            <div id="affiliateItemsList" class="aff-list">
                <?php foreach ($affConfig['items'] as $idx => $item): ?>
                    <div class="aff-item-card <?= !$item['is_active'] ? 'is-paused' : '' ?>" data-aff-card>
                        <input type="hidden" data-field="id" name="aff_items[<?= $idx ?>][id]" value="<?= Security::e($item['id']) ?>">
                        <input type="hidden" data-field="image" name="aff_items[<?= $idx ?>][image]" value="<?= Security::e($item['image']) ?>">
                        <input type="hidden" data-field="media_id" name="aff_items[<?= $idx ?>][media_id]" value="<?= Security::e($item['media_id']) ?>">

                        <div class="aff-item-top">
                            <span class="aff-item-badge">
                                <span data-item-number>Afiliado #<?= $idx + 1 ?></span>
                            </span>
                            <div class="aff-item-actions">
                                <label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.82rem; font-weight: 700; cursor: pointer; margin-right: 0.5rem;">
                                    <input type="checkbox" data-field="is_active" name="aff_items[<?= $idx ?>][is_active]" value="1" <?= $item['is_active'] ? 'checked' : '' ?> onchange="toggleCardActiveState(this)">
                                    Visível no site
                                </label>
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
                                        <input type="text" inputmode="url" class="form-control" data-field="url" name="aff_items[<?= $idx ?>][url]" value="<?= Security::e($item['url']) ?>" placeholder="https://amzn.to/... ou link da loja parceira">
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
                                        <input type="text" class="form-control" data-field="title" name="aff_items[<?= $idx ?>][title]" value="<?= Security::e($item['title']) ?>" maxlength="140" placeholder="Extraído do link ou digite (vazio = só imagem + botão)">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Texto do Botão (Opcional)</label>
                                        <input type="text" class="form-control" data-field="cta_text" name="aff_items[<?= $idx ?>][cta_text]" value="<?= Security::e($item['cta_text']) ?>" maxlength="40" placeholder="Padrão: <?= Security::e($affConfig['default_cta']) ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="sticky-save-bar">
            <span style="font-size: 0.85rem; color: var(--text-muted);">
                As alterações atualizam imediatamente a barra lateral do tema <strong>Portal de Notícias</strong>.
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

    function reindexAffiliateCards() {
        var list = document.getElementById('affiliateItemsList');
        var cards = list.querySelectorAll('[data-aff-card]');
        var emptyState = document.getElementById('affiliateEmptyState');
        if (emptyState) {
            emptyState.style.display = cards.length === 0 ? '' : 'none';
        }

        cards.forEach(function(card, idx) {
            var numLabel = card.querySelector('[data-item-number]');
            if (numLabel) {
                numLabel.textContent = 'Afiliado #' + (idx + 1);
            }
            card.querySelectorAll('[data-field]').forEach(function(input) {
                var field = input.getAttribute('data-field');
                input.setAttribute('name', 'aff_items[' + idx + '][' + field + ']');
            });
        });
    }

    function addAffiliateItem() {
        var list = document.getElementById('affiliateItemsList');
        var uniqueId = 'aff_' + Math.random().toString(16).slice(2, 10) + Date.now().toString(16).slice(-4);

        var card = document.createElement('div');
        card.className = 'aff-item-card';
        card.setAttribute('data-aff-card', '');

        card.innerHTML =
            '<input type="hidden" data-field="id" value="">' +
            '<input type="hidden" data-field="image" value="">' +
            '<input type="hidden" data-field="media_id" value="">' +
            '<div class="aff-item-top">' +
                '<span class="aff-item-badge"><span data-item-number>Novo Afiliado</span></span>' +
                '<div class="aff-item-actions">' +
                    '<label style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.82rem; font-weight: 700; cursor: pointer; margin-right: 0.5rem;">' +
                        '<input type="checkbox" data-field="is_active" value="1" checked onchange="toggleCardActiveState(this)"> Visível no site' +
                    '</label>' +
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
                '<div>' +
                    '<div class="form-group">' +
                        '<label class="form-label">Link de Afiliado (abre em nova guia) *</label>' +
                        '<div class="aff-url-row">' +
                            '<input type="text" inputmode="url" class="form-control" data-field="url" value="" placeholder="https://amzn.to/... ou link da loja parceira">' +
                            '<button type="button" class="btn btn-secondary" data-fetch-btn onclick="fetchFromAffiliateLink(this)" style="font-weight: 700; white-space: nowrap;">🔍 Buscar do Link</button>' +
                        '</div>' +
                        '<div class="aff-fetch-status" data-fetch-status></div>' +
                        '<p class="form-help">Se deixar sem imagem, buscaremos automaticamente a foto do link ao clicar em <strong>Buscar do Link</strong> ou ao <strong>Salvar</strong>.</p>' +
                    '</div>' +
                    '<div class="adv-grid-2">' +
                        '<div class="form-group">' +
                            '<label class="form-label">Título do Produto / Oferta (Opcional)</label>' +
                            '<input type="text" class="form-control" data-field="title" value="" maxlength="140" placeholder="Extraído do link ou digite (vazio = só imagem + botão)">' +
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

        list.appendChild(card);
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
        if (checkbox.checked) {
            card.classList.remove('is-paused');
        } else {
            card.classList.add('is-paused');
        }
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
        if (!previewBox) return;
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

    function clearAffiliateImage(btn) {
        var card = btn.closest('[data-aff-card]');
        if (!card) return;
        card.querySelector('[data-field="image"]').value = '';
        card.querySelector('[data-field="media_id"]').value = '';
        setCardPreviewImage(card, '');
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
