<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Editor de Páginas Institucionais com Suporte a Rich Text / Docs / Word
 * e Modal de Seleção de Mídias Estilo WordPress
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\Authorization;
use LightPress\Core\Database;
use LightPress\Core\Security;
use LightPress\Core\Schema;
use LightPress\Core\BlockCompiler;
use LightPress\Core\CacheManager;
use LightPress\Core\Hook;
use LightPress\Core\ObjectCache;
use LightPress\Core\Seo;

$currentUser = Security::requireAuth(null, ['admin', 'editor'], $config);

Schema::ensurePagesTable();

$pageId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$page = null;
$message = '';
$error = '';
$isAiCopilotActive = \LightPress\Core\PluginManager::isActive('ai-copilot');
$isAiVisionEnabled = $isAiCopilotActive && (\LightPress\Core\Settings::get('ai_copilot_vision_enabled', '1') === '1');

if ($pageId > 0) {
    $page = Database::fetchOne("SELECT * FROM pages WHERE id = ? LIMIT 1", [$pageId]);
    if (!$page) {
        die("Página não encontrada.");
    }
}

// Processamento do formulário de salvamento
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = Security::getSafeString($_POST, '_csrf_token');
    if (!Security::verifyCsrfToken($csrf)) {
        $error = "Token CSRF inválido ou expirado. Recarregue e tente novamente.";
    } else {
        $action = Security::getSafeString($_POST, 'form_action', 'publish');
        $title = Security::getSafeString($_POST, 'title');
        $slug = Security::getSafeString($_POST, 'slug');
        $rawContentHtml = Security::getSafeString($_POST, 'content_html');
        $contentHtml = BlockCompiler::sanitizeHtml($rawContentHtml);
        $featuredImageRaw = Security::getSafeString($_POST, 'featured_image');
        $featuredImage = $featuredImageRaw !== '' ? BlockCompiler::sanitizeImageUrl($featuredImageRaw) : null;
        $seoTitle = Security::getSafeString($_POST, 'seo_title');
        $seoDesc = Security::getSafeString($_POST, 'seo_description');
        $focusKeyword = Security::getSafeString($_POST, 'focus_keyword');
        $discoverTitle = Security::getSafeString($_POST, 'discover_title');
        
        $statusRaw = Security::getSafeString($_POST, 'status', 'published');
        $status = in_array($statusRaw, ['published', 'draft', 'archived'], true) ? $statusRaw : 'published';
        if ($action === 'save_draft') {
            $status = 'draft';
        } elseif ($action === 'publish' && $status === 'draft') {
            $status = 'published';
        }

        if (empty($title)) {
            $error = "O título da página é obrigatório.";
        } else {
            if (empty($slug)) {
                $slug = Security::slugify($title);
            } else {
                $slug = Security::slugify($slug);
            }

            // Verificar slug duplicado em pages
            $dupCheckSql = "SELECT id FROM pages WHERE slug = ?";
            $dupParams = [$slug];
            if ($pageId > 0) {
                $dupCheckSql .= " AND id != ?";
                $dupParams[] = $pageId;
            }
            $duplicate = Database::fetchOne($dupCheckSql, $dupParams);

            if ($duplicate) {
                $error = "O slug '{$slug}' já está em uso por outra página.";
            } else {
                // Verificar palavras reservadas do sistema
                $reserved = ['admin', 'api', 'uploads', 'assets', 'storage', 'busca', 'feed', 'sitemap', 'page', 'categoria', 'tag', 'blog'];
                if (in_array(strtolower($slug), $reserved, true)) {
                    $error = "O slug '{$slug}' é reservado pelo sistema. Por favor, escolha outro.";
                } else {
                    $contentHtml = BlockCompiler::sanitizeHtml($contentHtml);

                    if ($pageId === 0) {
                        // Criar nova página
                        Database::query(
                            "INSERT INTO pages (user_id, slug, title, content_html, featured_image, seo_title, seo_description, focus_keyword, discover_title, status) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                            [(int)$currentUser['id'], $slug, $title, $contentHtml, $featuredImage ?: null, $seoTitle ?: null, $seoDesc ?: null, $focusKeyword ?: null, $discoverTitle ?: null, $status]
                        );
                        $newId = (int)Database::lastInsertId();

                        // Invalidação de Cache de Objetos e Purga no Nginx
                        ObjectCache::delete("page_slug:{$slug}", 'pages');
                        ObjectCache::delete('all_published_page_slugs', 'pages');
                        ObjectCache::delete('sitemap_main_pages', 'pages');
                        ObjectCache::flushGroup('pages');
                        ObjectCache::delete('llms_txt_content', 'posts');
                        ObjectCache::delete('llms_full_txt_content', 'posts');
                        try {
                            $cacheMgr = new CacheManager($config);
                            $purgeUrls = ["/{$slug}/", "/{$slug}.md", "/sitemap.xml", "/sitemap-main.xml", "/llms.txt", "/llms-full.txt"];
                            $jobId = $cacheMgr->recordPurgeJob($newId, 'page_create', $purgeUrls);
                            $purgeResults = $cacheMgr->purgeUrls($purgeUrls);
                            if ($jobId > 0 && (empty($purgeResults) || !in_array(false, $purgeResults, true))) {
                                $cacheMgr->completePurgeJob($jobId);
                            }
                        } catch (\Throwable $e) {}

                        if ($status === 'published') {
                            try {
                                Hook::doAction('page_published', $newId, ['id' => $newId, 'slug' => $slug, 'title' => $title, 'status' => $status], null, true);
                            } catch (\Throwable $e) {
                                error_log('[page-edit Hook Error] page_published: ' . $e->getMessage());
                            }
                        }

                        header("Location: /admin/page-edit.php?id={$newId}&saved=1");
                        exit;
                    } else {
                        $prevPage = is_array($page) ? $page : null;
                        $wasPublished = $prevPage !== null && (($prevPage['status'] ?? '') === 'published');

                        // Atualizar página existente
                        Database::query(
                            "UPDATE pages 
                             SET slug = ?, title = ?, content_html = ?, featured_image = ?, seo_title = ?, seo_description = ?, focus_keyword = ?, discover_title = ?, status = ? 
                             WHERE id = ?",
                            [$slug, $title, $contentHtml, $featuredImage ?: null, $seoTitle ?: null, $seoDesc ?: null, $focusKeyword ?: null, $discoverTitle ?: null, $status, $pageId]
                        );

                        // Invalidação de Cache de Objetos e Purga no Nginx
                        ObjectCache::delete("page_slug:{$slug}", 'pages');
                        if (!empty($page['slug']) && $page['slug'] !== $slug) {
                            ObjectCache::delete("page_slug:{$page['slug']}", 'pages');
                        }
                        ObjectCache::delete('all_published_page_slugs', 'pages');
                        ObjectCache::delete('sitemap_main_pages', 'pages');
                        ObjectCache::flushGroup('pages');
                        ObjectCache::delete('llms_txt_content', 'posts');
                        ObjectCache::delete('llms_full_txt_content', 'posts');

                        try {
                            $cacheMgr = new CacheManager($config);
                            $purgeUrls = ["/{$slug}/", "/{$slug}.md", "/sitemap.xml", "/sitemap-main.xml", "/llms.txt", "/llms-full.txt"];
                            if (!empty($page['slug']) && $page['slug'] !== $slug) {
                                $purgeUrls[] = "/{$page['slug']}/";
                                $purgeUrls[] = "/{$page['slug']}.md";
                            }
                            $jobId = $cacheMgr->recordPurgeJob($pageId, 'page_update', $purgeUrls);
                            $purgeResults = $cacheMgr->purgeUrls($purgeUrls);
                            if ($jobId > 0 && (empty($purgeResults) || !in_array(false, $purgeResults, true))) {
                                $cacheMgr->completePurgeJob($jobId);
                            }
                        } catch (\Throwable $e) {}

                        try {
                            $pagePayload = ['id' => $pageId, 'slug' => $slug, 'title' => $title, 'status' => $status];
                            if ($status === 'published') {
                                Hook::doAction('page_published', $pageId, $pagePayload, $prevPage, !$wasPublished);
                            } elseif ($wasPublished) {
                                Hook::doAction('page_unpublished', $pageId, $prevPage, $pagePayload);
                            }
                        } catch (\Throwable $e) {
                            error_log('[page-edit Hook Error]: ' . $e->getMessage());
                        }

                        header("Location: /admin/page-edit.php?id={$pageId}&saved=1");
                        exit;
                    }
                }
            }
        }
    }
}

if (isset($_GET['saved'])) {
    $message = "Página salva com sucesso!";
}

$csrfToken = Security::generateCsrfToken();
$pageTitle = !empty($page['id']) ? 'Editar Página' : 'Nova Página';
$activePage = 'pages';
require __DIR__ . '/header.php';
?>
<style>
    body { padding-bottom: 5rem; }

    [data-theme="dark"] .editor-toolbar { background: #1a233a; border-color: #1e293b; }
    [data-theme="dark"] .tool-btn { background: #131b2e; color: #f1f5f9; border-color: #1e293b; }
    [data-theme="dark"] .tool-btn:hover { background: #1e293b; }
    [data-theme="dark"] .editor-canvas { background: #131b2e; color: #f1f5f9; border-color: #1e293b; }
    [data-theme="dark"] .editor-canvas h2, [data-theme="dark"] .editor-canvas h3 { color: #f1f5f9; }
    [data-theme="dark"] .editor-canvas blockquote { background: #1a233a; color: #cbd5e1; }
    [data-theme="dark"] .editor-canvas table { border-color: #1e293b; }
    [data-theme="dark"] .editor-canvas th { background: #1a233a; color: #f1f5f9; border-bottom-color: var(--primary-accent); border-right-color: #1e293b; }
    [data-theme="dark"] .editor-canvas td { border-bottom-color: #1e293b; border-right-color: #1e293b; }
    [data-theme="dark"] .editor-canvas tr:nth-child(even) { background: #151d30; }
    [data-theme="dark"] input, [data-theme="dark"] textarea, [data-theme="dark"] select { background: #131b2e; color: #f1f5f9; border-color: #1e293b; }
    [data-theme="dark"] label { color: #f1f5f9; }
    [data-theme="dark"] .btn-secondary { background: #1e293b; color: #f1f5f9; border: 1px solid #334155; }
    [data-theme="dark"] .btn-secondary:hover { background: #334155; }
    [data-theme="dark"] .media-modal-dialog { background: #131b2e; color: #f1f5f9; }
    [data-theme="dark"] .media-modal-header, [data-theme="dark"] .media-modal-footer { background: #090d16; border-color: #1e293b; }
    [data-theme="dark"] .media-modal-header h2 { color: #f1f5f9; }
    [data-theme="dark"] .modal-media-item { background: #131b2e; border-color: #1e293b; }
    [data-theme="dark"] .modal-media-title { color: #f1f5f9; }

    .editor-grid { display: grid; grid-template-columns: 2.2fr 1fr; gap: 2rem; }
    @media (max-width: 1024px) {
        .editor-grid { grid-template-columns: 1fr; }
    }
    body.lp-focus-mode .admin-sidebar,
    body.lp-focus-mode .admin-topbar,
    body.lp-focus-mode .editor-grid > div:last-child { display: none !important; }
    body.lp-focus-mode .admin-main { margin-left: 0 !important; }
    body.lp-focus-mode .editor-grid { grid-template-columns: 1fr; max-width: 860px; margin: 0 auto; }
    .editor-statusbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
        padding: 0.45rem 0.9rem;
        background: var(--surface-subtle);
        border-top: 1px solid var(--border);
        font-size: 0.76rem;
        color: var(--text-muted);
        font-variant-numeric: tabular-nums;
    }

    .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.5rem; margin-bottom: 1.5rem; transition: background 0.2s, border-color 0.2s; }
    .form-group { margin-bottom: 1.25rem; }
    label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 0.4rem; color: #334155; }
    input[type="text"], textarea, select { width: 100%; padding: 0.75rem; border: 1px solid var(--border); border-radius: var(--radius); font-size: 0.95rem; font-family: inherit; }
    input:focus, textarea:focus, select:focus { outline: none; border-color: var(--primary-accent); box-shadow: 0 0 0 3px rgba(225, 6, 0, 0.15); }
    .title-input { font-size: 1.4rem; font-weight: 800; }

    .btn-primary { background: var(--primary-accent); color: white; }
    .btn-primary:hover { background: var(--primary-hover); }
    .btn-secondary { background: #e2e8f0; color: #334155; }
    .btn-secondary:hover { background: #cbd5e1; }
    .alert-success { background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 0.85rem; border-radius: var(--radius); margin-bottom: 1.5rem; }
    .alert-error { background: #fee2e2; border: 1px solid #f87171; color: #991b1b; padding: 0.85rem; border-radius: var(--radius); margin-bottom: 1.5rem; }

    /* Barra de Ferramentas Rica */
    .editor-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        padding: 0.55rem 0.65rem;
        background: #f1f5f9;
        border: 1px solid var(--border);
        border-radius: var(--radius) var(--radius) 0 0;
        position: relative;
        z-index: 10;
    }
    .tool-btn {
        background: white;
        border: 1px solid var(--border);
        padding: 0.4rem 0.65rem;
        border-radius: 4px;
        font-size: 0.85rem;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        line-height: 1;
    }
    .tool-btn:hover { background: #e2e8f0; color: var(--primary); }
    .tool-separator { width: 1px; background: var(--border); margin: 0 0.2rem; }

    /* Canvas de Escrita Visual */
    .editor-canvas {
        min-height: 480px;
        padding: 1.5rem;
        background: white;
        border: 1px solid var(--border);
        border-top: none;
        border-radius: 0 0 var(--radius) var(--radius);
        font-family: inherit;
        font-size: 1.05rem;
        line-height: 1.7;
        color: #1e293b;
        outline: none;
    }
    .editor-canvas:focus {
        border-color: var(--primary-accent);
        box-shadow: 0 0 0 3px rgba(225, 6, 0, 0.1);
    }
    .editor-canvas p { margin-bottom: 1.25rem; }
    .editor-canvas h2 { font-size: 1.5rem; font-weight: 800; margin: 1.75rem 0 0.75rem; color: #0f172a; }
    .editor-canvas h3 { font-size: 1.25rem; font-weight: 700; margin: 1.5rem 0 0.5rem; color: #1e293b; }
    .editor-canvas blockquote { border-left: 4px solid var(--primary-accent); padding: 0.5rem 0 0.5rem 1rem; margin: 1.25rem 0; color: #475569; font-style: italic; background: #f8fafc; }
    .editor-canvas ul, .editor-canvas ol { margin: 1rem 0 1.25rem 1.75rem; }
    .editor-canvas li { margin-bottom: 0.4rem; }
    .editor-canvas img { max-width: 100%; height: auto; border-radius: var(--radius); margin: 1rem 0; display: block; }
    .editor-canvas figure { margin: 1.5rem 0; }
    .editor-canvas figure.video-container {
        position: relative;
        width: 100%;
        max-width: 100%;
        margin: 1.75rem 0;
        border-radius: var(--radius);
        overflow: hidden;
        background: #000000;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
    }
    .editor-canvas figure.video-container iframe {
        width: 100%;
        aspect-ratio: 16 / 9;
        height: auto;
        display: block;
        border: none;
    }
    .editor-canvas figcaption { font-size: 0.85rem; color: var(--text-muted); text-align: center; margin-top: 0.4rem; font-style: italic; }
    .editor-canvas table { display: table; width: 100%; border-collapse: collapse; margin: 1.5rem 0; border: 1px solid var(--border); font-size: 0.95rem; }
    .editor-canvas th { background: #f8fafc; color: #0f172a; font-weight: 700; text-align: left; padding: 0.65rem 0.85rem; border-bottom: 2px solid var(--primary-accent); border-right: 1px solid var(--border); }
    .editor-canvas td { padding: 0.65rem 0.85rem; border-bottom: 1px solid var(--border); border-right: 1px solid var(--border); color: inherit; }
    .editor-canvas tr:nth-child(even) { background: #f8fafc; }
    .editor-canvas caption { caption-side: bottom; padding: 0.5rem; font-size: 0.825rem; color: var(--text-muted); font-style: italic; text-align: left; }

    /* Modal de Mídias (WordPress-Style) */
    .media-modal { position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; }
    .media-modal-backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(2px); }
    .media-modal-dialog { position: relative; width: 92%; max-width: 950px; max-height: 88vh; background: white; border-radius: 12px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); }
    .media-modal-header { padding: 1rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: #f8fafc; }
    .media-modal-header h2 { font-size: 1.25rem; font-weight: 800; color: #0f172a; }
    .media-modal-close { background: transparent; border: none; font-size: 1.5rem; font-weight: 700; color: var(--text-muted); cursor: pointer; line-height: 1; }
    .media-modal-close:hover { color: #ef4444; }
    .media-modal-body { padding: 1.25rem 1.5rem; overflow-y: auto; flex-grow: 1; min-height: 350px; }
    .media-modal-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.25rem; }
    .media-modal-toolbar input { width: 60%; }
    .media-modal-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 1rem; }
    .modal-media-item { border: 2px solid transparent; border-radius: var(--radius); overflow: hidden; cursor: pointer; background: #f8fafc; display: flex; flex-direction: column; transition: all 0.15s ease; position: relative; }
    .modal-media-item:hover { border-color: #fca5a5; transform: translateY(-2px); }
    .modal-media-item.selected { border-color: var(--primary-accent); box-shadow: 0 0 0 3px rgba(225, 6, 0, 0.25); }
    .modal-media-thumb { width: 100%; aspect-ratio: 16/9; object-fit: cover; background: #e2e8f0; }
    .modal-media-title { padding: 0.5rem; font-size: 0.72rem; font-weight: 600; line-height: 1.3; word-break: break-all; color: #334155; }
    .media-modal-footer { padding: 0.85rem 1.5rem; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: #f8fafc; }

    /* Área de Drop Zone no Modal de Mídias */
    .modal-drop-zone {
        border: 2px dashed #cbd5e1;
        border-radius: var(--radius);
        padding: 1.25rem 1rem;
        text-align: center;
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.2s ease;
        margin-bottom: 1.25rem;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
    }
    .modal-drop-zone:hover {
        border-color: var(--primary-accent);
        background: rgba(225, 6, 0, 0.03);
    }
    .modal-drop-zone.dragover {
        border-color: var(--primary-accent);
        background: rgba(225, 6, 0, 0.08);
        border-style: solid;
        transform: scale(1.01);
        box-shadow: 0 0 0 4px rgba(225, 6, 0, 0.15);
    }
    .modal-drop-icon { font-size: 1.8rem; line-height: 1; }
    .modal-drop-text { font-size: 0.92rem; color: #334155; }
    .modal-drop-browse { color: var(--primary-accent); font-weight: 700; text-decoration: underline; }
    .modal-drop-hint { font-size: 0.75rem; color: var(--text-muted); }
    [data-theme="dark"] .modal-drop-zone { background: #0b1120; border-color: #334155; }
    [data-theme="dark"] .modal-drop-zone:hover { border-color: var(--primary-accent); background: rgba(225, 6, 0, 0.1); }
    [data-theme="dark"] .modal-drop-zone.dragover { background: rgba(225, 6, 0, 0.2); border-color: var(--primary-accent); }
    [data-theme="dark"] .modal-drop-text { color: #f1f5f9; }
</style>

    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert-success"><?= Security::e($message) ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert-error"><?= Security::e($error) ?></div>
        <?php endif; ?>

        <form method="POST" id="editorForm" onsubmit="return handleFormSubmit()">
            <input type="hidden" name="_csrf_token" id="csrfToken" value="<?= Security::e($csrfToken) ?>">
            <input type="hidden" name="content_html" id="contentHtmlInput" value="">

            <div class="editor-grid">
                <!-- Coluna Principal (Texto e Títulos) -->
                <div>
                    <div class="card">
                        <div class="form-group">
                            <label for="title">Título da Página *</label>
                            <input type="text" id="title" name="title" value="<?= Security::e($page['title'] ?? '') ?>" required style="font-size: 1.35rem; font-weight: 800;" placeholder="Ex: Quem Somos, Termos de Uso, Política de Privacidade...">
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.35rem;">
                                <label for="slug" style="margin-bottom: 0;">Slug / URL Permanente *</label>
                                <span style="font-size: 0.78rem; color: var(--text-muted);">
                                    Link: <strong>/<span id="slugPreviewText"><?= Security::e($page['slug'] ?? 'url-da-pagina') ?></span>/</strong>
                                </span>
                            </div>
                            <div style="display: flex; gap: 0.5rem; align-items: center;">
                                <span style="font-size: 0.85rem; color: var(--text-muted); font-family: monospace; white-space: nowrap;">/</span>
                                <input type="text" id="slug" name="slug" value="<?= Security::e($page['slug'] ?? '') ?>" placeholder="ex: quem-somos" style="font-family: monospace; font-size: 0.9rem;" required>
                                <button type="button" class="btn btn-secondary" onclick="generateSlugFromTitle(true)" title="Gerar automaticamente com base no título" style="padding: 0.65rem 0.9rem; font-size: 0.82rem; white-space: nowrap;">
                                    Auto 🪄
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card" style="padding: 0; overflow: hidden;">
                        <!-- Barra de Ferramentas Rica -->
                        <div class="editor-toolbar">
                            <button type="button" class="tool-btn" onclick="execCmd('formatBlock', '<h2>')" title="Título de Seção (H2)">H2</button>
                            <button type="button" class="tool-btn" onclick="execCmd('formatBlock', '<h3>')" title="Intertítulo (H3)">H3</button>
                            <button type="button" class="tool-btn" onclick="execCmd('formatBlock', '<p>')" title="Parágrafo Normal">P</button>
                            <div class="tool-separator"></div>
                            <button type="button" class="tool-btn" onclick="execCmd('bold')" title="Negrito (Ctrl+B)"><b>B</b></button>
                            <button type="button" class="tool-btn" onclick="execCmd('italic')" title="Itálico (Ctrl+I)"><i>I</i></button>
                            <button type="button" class="tool-btn" onclick="execCmd('underline')" title="Sublinhado"><u>U</u></button>
                            <div class="tool-separator"></div>
                            <button type="button" class="tool-btn" onclick="execCmd('insertUnorderedList')" title="Lista com Marcadores">• Lista</button>
                            <button type="button" class="tool-btn" onclick="execCmd('insertOrderedList')" title="Lista Numerada">1. Lista</button>
                            <button type="button" class="tool-btn" onclick="execCmd('formatBlock', '<blockquote>')" title="Citação em Destaque">❝ Citação</button>
                            <div class="tool-separator"></div>
                            <button type="button" class="tool-btn" onclick="promptLink()" title="Inserir Link">🔗 Link</button>
                            <button type="button" class="tool-btn" onclick="openMediaModal('content')" style="background: #e0f2fe; color: #0369a1;" title="Inserir Foto da Biblioteca">📷 Inserir Foto</button>
                            <button type="button" class="tool-btn" onclick="insertTableDialog()" title="Inserir Tabela">⊞ Tabela</button>
                            <button type="button" class="tool-btn" onclick="promptYouTubeVideo()" style="background: #fee2e2; color: #b91c1c;" title="Inserir Vídeo do YouTube">▶ Vídeo</button>
                            <div class="tool-separator"></div>
                            <button type="button" class="tool-btn" onclick="execCmd('removeFormat')" title="Limpar Formatação">✕ Limpar</button>
                            <button type="button" class="tool-btn" onclick="toggleFocusMode()" id="btnFocusMode" style="margin-left: auto;" title="Alternar Modo Foco (Esc para sair)">⛶ Foco</button>
                            <button type="button" class="tool-btn" onclick="toggleHtmlSource()" id="btnToggleSource" title="Alternar entre Visual e Código HTML">&lt;/&gt; HTML</button>
                        </div>

                        <!-- Canvas Visual com Suporte a Colar Direto do Docs / Word -->
                        <div class="editor-canvas" id="editorCanvas" contenteditable="true" spellcheck="true" placeholder="Cole ou digite aqui o conteúdo institucional da página (suporta Ctrl+V direto do Google Docs, Word ou web)..."><?= BlockCompiler::sanitizeHtml((string)($page['content_html'] ?? '')) ?></div>
                        
                        <!-- Textarea de Fallback / Código HTML Direto -->
                        <textarea id="rawHtmlArea" style="display: none; min-height: 480px; font-family: monospace; font-size: 0.9rem; line-height: 1.5; padding: 1.25rem; border: none; border-radius: 0; outline: none; resize: vertical;"><?= Security::e((string)($page['content_html'] ?? ''), true) ?></textarea>

                        <div class="editor-statusbar">
                            <span id="editorWordStats">0 palavras · 0 caracteres · ~1 min de leitura</span>
                            <span>Dica: <strong>Ctrl+S</strong> para salvar rascunho</span>
                        </div>
                    </div>
                </div>

                <!-- Coluna Lateral (Metadados, Publicação e SEO) -->
                <div>
                    <div class="card">
                        <?php if ($page): ?>
                            <?php if ($page['status'] === 'published'): ?>
                                <div style="background: #dcfce7; color: #15803d; padding: 0.5rem 0.75rem; border-radius: var(--radius); font-weight: 700; font-size: 0.82rem; margin-bottom: 1rem; text-align: center; border: 1px solid #bbf7d0;">
                                    <span>✓ Publicada no Ar</span>
                                    <a href="/<?= Security::e($page['slug']) ?>/" target="_blank" style="color: #15803d; font-weight: 800; text-decoration: underline; margin-left: 0.5rem;">Ver ↗</a>
                                </div>
                            <?php elseif ($page['status'] === 'archived'): ?>
                                <div style="background: #fee2e2; color: #991b1b; padding: 0.5rem 0.75rem; border-radius: var(--radius); font-weight: 700; font-size: 0.82rem; margin-bottom: 1rem; text-align: center; border: 1px solid #f87171;">
                                    📦 Arquivada
                                </div>
                            <?php else: ?>
                                <div style="background: rgba(148, 163, 184, 0.15); color: var(--text-muted); padding: 0.5rem 0.75rem; border-radius: var(--radius); font-weight: 700; font-size: 0.82rem; margin-bottom: 1rem; text-align: center; border: 1px solid var(--border);">
                                    📝 Modo Rascunho
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <div style="margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.5rem;">
                            <button type="submit" name="form_action" value="publish" id="btnPublishAction" class="btn btn-primary" style="width: 100%; font-size: 1rem; padding: 0.85rem;">
                                <?= ($page && $page['status'] === 'published') ? 'Atualizar Página' : '🚀 Publicar Página' ?>
                            </button>
                            <button type="submit" name="form_action" value="save_draft" class="btn btn-secondary" style="width: 100%;">
                                💾 Salvar como Rascunho
                            </button>
                        </div>

                        <div class="form-group">
                            <label for="status">Status da Página</label>
                            <select id="status" name="status">
                                <option value="published" <?= ($page['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Publicada (Visível ao público)</option>
                                <option value="draft" <?= ($page['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Rascunho (Privada)</option>
                                <option value="archived" <?= ($page['status'] ?? '') === 'archived' ? 'selected' : '' ?>>Arquivada</option>
                            </select>
                        </div>

                        <?php if ($page): ?>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-bottom: 0; line-height: 1.6; border-top: 1px solid var(--border); padding-top: 1rem;">
                                <div><strong>ID:</strong> #<?= (int)$page['id'] ?></div>
                                <div><strong>Visualizações:</strong> <?= number_format((int)$page['views'], 0, ',', '.') ?></div>
                                <div><strong>Criada em:</strong> <?= date('d/m/Y H:i', strtotime($page['created_at'])) ?></div>
                                <?php if (!empty($page['updated_at'])): ?>
                                    <div><strong>Atualizada em:</strong> <?= date('d/m/Y H:i', strtotime($page['updated_at'])) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Imagem de Destaque com Modal Seletor Estilo WordPress -->
                    <div class="card">
                        <h3 style="font-size: 1rem; font-weight: 700; margin-bottom: 1rem; color: #334155;">Imagem de Destaque</h3>
                        <input type="hidden" id="featured_image" name="featured_image" value="<?= Security::e($page['featured_image'] ?? '') ?>">
                        <?php
                            $initialFeatWidth = 0;
                            if (!empty($page['featured_image'])) {
                                $dims = Seo::getImageDimensions((string)$page['featured_image']);
                                $initialFeatWidth = $dims['width'];
                            }
                            $showInitialDiscoverWarn = ($initialFeatWidth > 0 && $initialFeatWidth < 1200);
                        ?>
                        
                        <div id="featuredPreviewBox" style="<?= empty($page['featured_image']) ? 'display: none;' : '' ?> margin-bottom: 0.75rem;">
                            <div style="position: relative; border-radius: var(--radius); overflow: hidden; border: 1px solid var(--border); background: #f1f5f9;">
                                <img id="featuredPreviewImg" src="<?= Security::e($page['featured_image'] ?? '') ?>" style="width: 100%; aspect-ratio: 16/9; object-fit: cover; display: block;">
                                <button type="button" onclick="removeFeaturedImage()" style="position: absolute; top: 8px; right: 8px; background: rgba(220,38,38,0.9); color: white; border: none; border-radius: 4px; padding: 4px 8px; font-size: 0.75rem; font-weight: 700; cursor: pointer;">
                                    ✕ Remover Imagem
                                </button>
                            </div>
                        </div>

                        <div id="discoverImageWarning" style="<?= $showInitialDiscoverWarn ? 'display: block;' : 'display: none;' ?> background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; border-radius: var(--radius-sm); padding: 0.55rem 0.75rem; font-size: 0.78rem; line-height: 1.4; margin-bottom: 0.75rem;">
                            ⚠️ <strong>Atenção (Google Discover):</strong> Esta imagem tem <span id="discoverWarnWidth"><?= $initialFeatWidth ?></span>px de largura (&lt; 1200px) e não terá destaque grande no Discover.
                        </div>

                        <button type="button" class="btn btn-secondary" onclick="openMediaModal('featured')" style="width: 100%;">
                            <span>📷</span> Selecionar da Biblioteca
                        </button>
                    </div>

                    <!-- Bloco de SEO Completo com Primary Focus Keyword -->
                    <div class="card">
                        <h3 style="font-size: 1rem; font-weight: 700; margin-bottom: 1rem; color: #334155;">SEO Nativo</h3>

                        <div class="form-group">
                            <label for="focus_keyword">Palavra-chave Principal (Focus Keyword)</label>
                            <input type="text" id="focus_keyword" name="focus_keyword" value="<?= Security::e($page['focus_keyword'] ?? '') ?>" placeholder="ex: otimização core web vitals">
                            <span style="font-size: 0.72rem; color: var(--text-muted);">Termo central para ranqueamento no Google</span>
                        </div>
                        
                        <div class="form-group">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label for="seo_title" style="margin-bottom: 0;">Título SEO (Tag Title)</label>
                                <span id="seoTitleCounter" class="tabular-nums" style="font-size: 0.75rem; font-weight: 700; color: var(--text-muted);">0 / 60</span>
                            </div>
                            <input type="text" id="seo_title" name="seo_title" value="<?= Security::e($page['seo_title'] ?? '') ?>" placeholder="Título nos motores de busca (Google)" style="margin-top: 0.35rem;">
                            <div class="lp-progress"><div class="lp-progress-bar" id="seoTitleBar" style="width: 0%;"></div></div>
                        </div>

                        <div class="form-group">
                            <label for="discover_title">Título Discover / Redes Sociais (og:title — opcional)</label>
                            <input type="text" id="discover_title" name="discover_title" value="<?= Security::e($page['discover_title'] ?? '') ?>" placeholder="Opcional: título de maior CTR para Discover e social (usa H1/SEO se vazio)">
                            <span style="font-size: 0.72rem; color: var(--text-muted);">Permite otimizar o <code>&lt;title&gt;</code> para Search e o <code>og:title</code> para Discover simultaneamente.</span>
                        </div>

                        <div class="form-group">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label for="seo_description" style="margin-bottom: 0;">Meta Description</label>
                                <span id="seoDescCounter" class="tabular-nums" style="font-size: 0.75rem; font-weight: 700; color: var(--text-muted);">0 / 160</span>
                            </div>
                            <textarea id="seo_description" name="seo_description" rows="3" placeholder="Resumo de até 160 caracteres exibido na página de resultados..." style="margin-top: 0.35rem;"><?= Security::e($page['seo_description'] ?? '') ?></textarea>
                            <div class="lp-progress"><div class="lp-progress-bar" id="seoDescBar" style="width: 0%;"></div></div>
                        </div>

                        <!-- Diagnóstico ao Vivo SEO, AEO & GEO -->
                        <div id="lpSeoGeoChecklist" style="background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 0.85rem 0.95rem; margin: 0.75rem 0;"></div>
                        <script src="/assets/admin/seo-checklist.js" defer></script>

                        <!-- Prévia ao Vivo no Google (SERP Preview) -->
                        <div style="background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 0.9rem 1rem; margin-top: 0.5rem;">
                            <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); margin-bottom: 0.45rem;">
                                Prévia no Google (SERP)
                            </div>
                            <?php
                                $serpOrigin = rtrim((string)($config['app']['canonical_origin'] ?? ''), '/');
                                if ($serpOrigin === '' && !empty($_SERVER['HTTP_HOST'])) {
                                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                    $serpOrigin = $scheme . '://' . $_SERVER['HTTP_HOST'];
                                }
                            ?>
                            <div id="serpUrl" style="font-size: 0.76rem; color: var(--success-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                <?= Security::e($serpOrigin) ?>/<span id="serpSlug"><?= Security::e($page['slug'] ?? 'url-da-pagina') ?></span>/
                            </div>
                            <div id="serpTitle" style="font-size: 1rem; font-weight: 700; color: #1a0dab; line-height: 1.3; margin: 0.15rem 0 0.25rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= Security::e(!empty($page['seo_title']) ? $page['seo_title'] : ($page['title'] ?? 'Título da sua página aparecerá aqui')) ?>
                            </div>
                            <div id="serpDesc" style="font-size: 0.8rem; color: var(--text-muted); line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= Security::e(!empty($page['seo_description']) ? $page['seo_description'] : 'A descrição da página exibida nos resultados de busca aparecerá aqui.') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Modal de Biblioteca de Mídias (WordPress-Style) -->
    <div id="mediaModal" class="media-modal" style="display: none;">
        <div class="media-modal-backdrop" onclick="closeMediaModal()"></div>
        <div class="media-modal-dialog">
            <div class="media-modal-header">
                <h2 id="modalHeaderTitle">Biblioteca de Mídias</h2>
                <button type="button" class="media-modal-close" onclick="closeMediaModal()">&times;</button>
            </div>
            
            <div class="media-modal-body">
                <!-- Área de Arrastar e Soltar / Upload Rápido -->
                <div id="modalDropZone" class="modal-drop-zone">
                    <input type="file" id="modalUploadInput" accept="image/jpeg,image/png,image/webp,image/avif,.jpg,.jpeg,.png,.webp,.avif" style="display: none;" onchange="uploadFromModal(this)">
                    <div class="modal-drop-icon">☁️</div>
                    <div class="modal-drop-text">
                        <strong>Solte arquivos aqui para enviar</strong> ou <span class="modal-drop-browse">Enviar nova foto</span>
                    </div>
                    <div class="modal-drop-hint">Formatos suportados: WebP, AVIF, JPEG, PNG (otimização e geração de miniaturas automática)</div>
                </div>

                <div class="media-modal-toolbar">
                    <input type="text" id="modalSearchInput" placeholder="🔍 Filtrar fotos por nome..." oninput="filterMediaItems(this.value)">
                    <label class="btn btn-secondary" style="margin: 0; cursor: pointer; white-space: nowrap;">
                        + Enviar Nova Foto
                        <input type="file" accept="image/jpeg,image/png,image/webp,image/avif,.jpg,.jpeg,.png,.webp,.avif" style="display: none;" onchange="uploadFromModal(this)">
                    </label>
                </div>

                <div id="modalLoading" style="display: none; text-align: center; padding: 2rem; color: var(--text-muted); font-weight: 600;">
                    Carregando fotos da biblioteca...
                </div>

                <div class="media-modal-grid" id="modalMediaGrid"></div>
            </div>

            <div class="media-modal-footer" style="flex-direction: column; align-items: stretch; gap: 0.75rem;">
                <div id="modalContentMetaFields" style="display: none; padding: 0.75rem; background: var(--bg); border: 1px solid var(--border); border-radius: var(--radius);">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <span style="font-size: 0.8rem; font-weight: 700; color: var(--text);">Metadados da Imagem para a Página</span>
                            <span id="modalMetaSaveStatus" style="font-size: 0.75rem; font-weight: 600; color: var(--text-muted);"></span>
                        </div>
                        <?php if ($isAiVisionEnabled): ?>
                            <button type="button" id="btnModalAiDescribe" class="btn btn-secondary btn-sm" onclick="generateAiInMediaModal(this)" style="font-size: 0.75rem; padding: 0.25rem 0.6rem; background: #f0fdf4; color: #166534; border-color: #bbf7d0; font-weight: 600;" title="Gera texto alternativo e legenda automaticamente usando IA">
                                ✨ Gerar com IA
                            </button>
                        <?php endif; ?>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                        <div>
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 0.25rem;">Texto Alternativo (Alt Text - Acessibilidade & SEO)</label>
                            <input type="text" id="modalAltTextInput" style="width: 100%; padding: 0.45rem 0.65rem; font-size: 0.85rem; border: 1px solid var(--border); border-radius: 4px; background: var(--surface); color: var(--text);" placeholder="Descrição visual da foto...">
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.78rem; font-weight: 700; margin-bottom: 0.25rem;">Legenda da Imagem (&lt;figcaption&gt;)</label>
                            <input type="text" id="modalCaptionInput" style="width: 100%; padding: 0.45rem 0.65rem; font-size: 0.85rem; border: 1px solid var(--border); border-radius: 4px; background: var(--surface); color: var(--text);" placeholder="Legenda editorial sob a foto...">
                        </div>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div id="modalSelectionDetails" style="font-size: 0.85rem; color: #475569;">
                        Nenhuma imagem selecionada.
                    </div>
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="button" class="btn btn-secondary" onclick="closeMediaModal()">Cancelar</button>
                        <button type="button" class="btn btn-primary" id="btnApplySelection" disabled onclick="applyMediaSelection()">
                            Confirmar Seleção
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        var editorCanvas = document.getElementById('editorCanvas');
        var rawHtmlArea = document.getElementById('rawHtmlArea');
        var isSourceMode = false;

        function execCmd(command, val) {
            if (isSourceMode) return;
            document.execCommand(command, false, val || null);
            editorCanvas.focus();
        }

        function promptLink() {
            if (isSourceMode) return;
            var url = prompt('Digite a URL do link (ex: https://site.com.br):', 'https://');
            if (url && url !== 'https://') {
                execCmd('createLink', url);
            }
        }

        function toggleHtmlSource() {
            var btn = document.getElementById('btnToggleSource');
            if (!isSourceMode) {
                rawHtmlArea.value = editorCanvas.innerHTML;
                editorCanvas.style.display = 'none';
                rawHtmlArea.style.display = 'block';
                btn.innerText = 'Visual';
                btn.style.background = '#0f172a';
                btn.style.color = '#ffffff';
                isSourceMode = true;
            } else {
                editorCanvas.innerHTML = rawHtmlArea.value;
                rawHtmlArea.style.display = 'none';
                editorCanvas.style.display = 'block';
                btn.innerText = '</> HTML';
                btn.style.background = 'white';
                btn.style.color = '#334155';
                isSourceMode = false;
            }
        }

        function isCanvasEmpty(el) {
            if (!el) return true;
            var text = (el.textContent || el.innerText || '').replace(/[\s\u00A0\u200B]+/g, '');
            var hasMedia = el.querySelector('img, table, figure, picture, hr, iframe, video, audio');
            return text === '' && !hasMedia;
        }

        function ensureCursorAfterTable(el) {
            if (el && el.lastElementChild && el.lastElementChild.tagName === 'TABLE') {
                var p = document.createElement('p');
                p.innerHTML = '<br>';
                el.appendChild(p);
            }
        }

        // -------------------------------------------------------------
        // Suporte e Detecção Inteligente de Embeds do YouTube
        // -------------------------------------------------------------
        function parseYouTubeUrl(urlStr) {
            if (!urlStr || typeof urlStr !== 'string') return null;
            var str = urlStr.trim().replace(/^[<"']+|[>"']+$/g, '');

            // Se for tag iframe completa
            if (str.indexOf('<iframe') !== -1) {
                var srcMatch = str.match(/src=["']([^"']+)["']/i);
                if (srcMatch && srcMatch[1]) {
                    str = srcMatch[1].trim();
                }
            }

            try {
                var urlObj = null;
                if (/^https?:\/\//i.test(str)) {
                    urlObj = new URL(str);
                } else if (/^\/\//.test(str)) {
                    urlObj = new URL('https:' + str);
                } else if (/^(?:www\.|m\.|music\.)?(?:youtube\.com|youtu\.be)\//i.test(str)) {
                    urlObj = new URL('https://' + str);
                }

                if (urlObj) {
                    var host = urlObj.hostname.toLowerCase();
                    var pathname = urlObj.pathname;
                    var videoId = null;

                    if (host === 'youtu.be') {
                        var pathParts = pathname.split('/').filter(Boolean);
                        if (pathParts.length > 0 && /^[a-zA-Z0-9_-]{11}$/.test(pathParts[0])) {
                            videoId = pathParts[0];
                        }
                    } else if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtube-nocookie.com' || host.endsWith('.youtube-nocookie.com')) {
                        if (pathname === '/watch') {
                            var v = urlObj.searchParams.get('v');
                            if (v && /^[a-zA-Z0-9_-]{11}$/.test(v)) {
                                videoId = v;
                            }
                        } else {
                            var m = pathname.match(/^\/(?:embed|shorts|live|v)\/([a-zA-Z0-9_-]{11})/i);
                            if (m && m[1]) {
                                videoId = m[1];
                            }
                        }
                    }

                    if (videoId) {
                        var start = null;
                        var tParam = urlObj.searchParams.get('t') || urlObj.searchParams.get('start');
                        if (tParam) {
                            var tStr = tParam.trim();
                            if (/^\d+$/.test(tStr)) {
                                start = parseInt(tStr, 10);
                            } else {
                                var timeMatch = tStr.match(/(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?/i);
                                if (timeMatch) {
                                    var h = parseInt(timeMatch[1] || 0, 10);
                                    var min = parseInt(timeMatch[2] || 0, 10);
                                    var s = parseInt(timeMatch[3] || 0, 10);
                                    var total = (h * 3600) + (min * 60) + s;
                                    if (total > 0) start = total;
                                }
                            }
                        }
                        return { videoId: videoId, start: start };
                    }
                }
            } catch (e) {
                // Fallback para regex
            }

            // Fallback por regex direto caso o construtor URL falhe
            var regExp = /(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?|shorts|live)\/|.*[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i;
            var match = str.match(regExp);
            if (match && match[1] && /^[a-zA-Z0-9_-]{11}$/.test(match[1])) {
                return { videoId: match[1], start: null };
            }

            return null;
        }

        function parseYouTubeFromHtml(html) {
            if (!html || typeof html !== 'string') return null;
            try {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                if (!doc || !doc.body) return null;

                // Caso 1: tag iframe direta
                var iframes = doc.querySelectorAll('iframe');
                if (iframes.length === 1) {
                    var src = iframes[0].getAttribute('src') || '';
                    var ytIframe = parseYouTubeUrl(src);
                    if (ytIframe) return ytIframe;
                }

                // Caso 2: tag link <a> exclusiva
                var links = doc.querySelectorAll('a');
                var text = (doc.body.textContent || '').trim();
                if (links.length === 1 && (text === links[0].textContent.trim() || text === links[0].href.trim())) {
                    var href = links[0].getAttribute('href') || links[0].textContent.trim();
                    var ytLink = parseYouTubeUrl(href);
                    if (ytLink) return ytLink;
                }
            } catch (e) {}
            return null;
        }

        function insertYouTubeEmbed(ytInfo) {
            if (!ytInfo || !ytInfo.videoId) return;

            var embedUrl = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(ytInfo.videoId);
            if (ytInfo.start && ytInfo.start > 0) {
                embedUrl += '?start=' + encodeURIComponent(ytInfo.start);
            }

            var embedHtml = '<figure class="video-container" contenteditable="false">'
                + '<iframe src="' + embedUrl + '" title="Vídeo do YouTube" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>'
                + '</figure><p><br></p>';

            if (isCanvasEmpty(editorCanvas)) {
                editorCanvas.innerHTML = '';
            }

            editorCanvas.focus();
            document.execCommand('insertHTML', false, embedHtml);
            ensureCursorAfterTable(editorCanvas);
        }

        function promptYouTubeVideo() {
            var url = prompt('Cole o link do vídeo do YouTube (ex: https://www.youtube.com/watch?v=... ou https://youtu.be/...):');
            if (!url || !url.trim()) return;

            var ytInfo = parseYouTubeUrl(url.trim());
            if (ytInfo && ytInfo.videoId) {
                if (isSourceMode) {
                    var embedUrl = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(ytInfo.videoId) + (ytInfo.start ? '?start=' + encodeURIComponent(ytInfo.start) : '');
                    var htmlSnippet = '\n<figure class="video-container">\n  <iframe src="' + embedUrl + '" title="Vídeo do YouTube" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>\n</figure>\n<p></p>\n';
                    rawHtmlArea.value += htmlSnippet;
                } else {
                    insertYouTubeEmbed(ytInfo);
                }
            } else {
                alert('URL do YouTube não reconhecida. Por favor, cole um link válido do YouTube (watch, youtu.be, shorts ou live).');
            }
        }

        // -------------------------------------------------------------
        // Limpador Inteligente de Ctrl+V (Google Docs / MS Word)
        // -------------------------------------------------------------
        editorCanvas.addEventListener('paste', function(e) {
            e.preventDefault();
            var clipboardData = e.clipboardData || window.clipboardData;
            if (!clipboardData) return;

            var html = clipboardData.getData('text/html');
            var text = clipboardData.getData('text/plain');

            // 1. Interceptar e auto-incorporar links ou iframes do YouTube
            var trimmedText = (text || '').trim();
            var ytInfo = null;

            // Se for link colado como texto puro (sem quebras de linha ou múltiplos parágrafos)
            if (trimmedText && (!/\s/.test(trimmedText) || trimmedText.indexOf('<iframe') !== -1)) {
                ytInfo = parseYouTubeUrl(trimmedText);
            }

            // Se não encontrou pelo texto mas há HTML (ex: link rico isolado ou iframe)
            if (!ytInfo && html) {
                ytInfo = parseYouTubeFromHtml(html);
            }

            if (ytInfo && ytInfo.videoId) {
                insertYouTubeEmbed(ytInfo);
                return;
            }

            // Se o canvas estiver vazio (apenas <p><br></p> ou espaços), limpa para evitar parágrafo vazio no topo
            if (isCanvasEmpty(editorCanvas)) {
                editorCanvas.innerHTML = '';
            }

            if (html && html.trim() !== '') {
                try {
                    var cleanHtml = cleanWordOrDocsHtml(html);
                    if (cleanHtml && cleanHtml.trim() !== '') {
                        document.execCommand('insertHTML', false, cleanHtml);
                        ensureCursorAfterTable(editorCanvas);
                        return;
                    }
                } catch (err) {
                    console.error('Erro ao processar HTML colado:', err);
                }
            }
            
            if (text && text.trim() !== '') {
                var lines = text.split(/\r?\n/).map(function(l) { return l.trim(); });
                var paragraphs = [];
                var cur = [];
                for (var i = 0; i < lines.length; i++) {
                    if (lines[i] === '') {
                        if (cur.length > 0) {
                            paragraphs.push('<p>' + escapeHtml(cur.join(' ')) + '</p>');
                            cur = [];
                        }
                    } else {
                        cur.push(lines[i]);
                    }
                }
                if (cur.length > 0) {
                    paragraphs.push('<p>' + escapeHtml(cur.join(' ')) + '</p>');
                }
                document.execCommand('insertHTML', false, paragraphs.join('') || escapeHtml(text));
                ensureCursorAfterTable(editorCanvas);
            }
        });

        function insertTableDialog() {
            var rows = parseInt(prompt("Número de linhas (incluindo cabeçalho):", "3"), 10);
            var cols = parseInt(prompt("Número de colunas:", "3"), 10);
            if (!rows || rows < 1 || !cols || cols < 1) return;
            if (rows > 50) rows = 50;
            if (cols > 20) cols = 20;

            var html = '<table class="content-table"><thead><tr>';
            for (var c = 1; c <= cols; c++) {
                html += '<th>Cabeçalho ' + c + '</th>';
            }
            html += '</tr></thead><tbody>';
            for (var r = 1; r < rows; r++) {
                html += '<tr>';
                for (var c = 1; c <= cols; c++) {
                    html += '<td>Item ' + r + '.' + c + '</td>';
                }
                html += '</tr>';
            }
            html += '</tbody></table>';

            if (isCanvasEmpty(editorCanvas)) {
                editorCanvas.innerHTML = '';
            }
            document.execCommand('insertHTML', false, html);
            ensureCursorAfterTable(editorCanvas);
        }

        function isInternalUrl(href) {
            if (!href || typeof href !== 'string') return false;
            var trimmed = href.trim();
            if (!trimmed) return false;
            if (trimmed.startsWith('#') || (trimmed.startsWith('/') && !trimmed.startsWith('//'))) {
                return true;
            }
            try {
                var parsed = new URL(trimmed, window.location.origin);
                if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
                    return parsed.origin === window.location.origin;
                }
            } catch (e) {
                return false;
            }
            return false;
        }

        function normalizeLinkNode(node) {
            var hrefVal = (node.getAttribute('href') || '').trim();
            var allowedRel = ['noopener', 'noreferrer', 'nofollow', 'sponsored', 'ugc'];
            var rawRelTokens = (node.getAttribute('rel') || '')
                .toLowerCase()
                .split(/\s+/)
                .filter(function(t) { return t && allowedRel.includes(t); });

            if (isInternalUrl(hrefVal)) {
                node.removeAttribute('target');
                var internalRel = rawRelTokens.filter(function(t, idx, arr) {
                    return t !== 'noopener' && t !== 'noreferrer' && arr.indexOf(t) === idx;
                });
                if (internalRel.length > 0) {
                    node.setAttribute('rel', internalRel.join(' '));
                } else {
                    node.removeAttribute('rel');
                }
            } else {
                node.setAttribute('target', '_blank');
                var externalRel = ['noopener', 'noreferrer'];
                rawRelTokens.forEach(function(t) {
                    if (!externalRel.includes(t)) {
                        externalRel.push(t);
                    }
                });
                node.setAttribute('rel', externalRel.join(' '));
            }
        }

        function cleanWordOrDocsHtml(html) {
            if (!html || typeof html !== 'string') return '';

            // 1. Pré-limpeza de comentários condicionais e tags proprietárias de XML/Office
            html = html.replace(/<!--[\s\S]*?-->/g, '');
            html = html.replace(/<xml[\s\S]*?<\/xml>/gi, '');
            html = html.replace(/<style[\s\S]*?<\/style>/gi, '');
            html = html.replace(/<script[\s\S]*?<\/script>/gi, '');
            html = html.replace(/<br class="Apple-interchange-newline">/gi, '');

            var doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc || !doc.body) return '';

            // 2. Remover tags indesejadas remanescentes (incluindo colgroup e col de planilhas)
            var badTags = doc.querySelectorAll('script, style, meta, link, o\\:p, xml, font, colgroup, col');
            badTags.forEach(function(el) { el.remove(); });

            var allowedTags = [
                'P', 'H2', 'H3', 'H4', 'STRONG', 'B', 'EM', 'I', 'U', 'S',
                'BLOCKQUOTE', 'UL', 'OL', 'LI', 'A', 'IMG', 'FIGURE', 'FIGCAPTION',
                'BR', 'HR', 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'CAPTION',
                'IFRAME'
            ];

            function cleanNode(node) {
                if (!node) return;

                if (node.nodeType === Node.COMMENT_NODE) {
                    if (node.parentNode) node.parentNode.removeChild(node);
                    return;
                }

                if (node.nodeType === Node.ELEMENT_NODE) {
                    var tag = node.tagName.toUpperCase();

                    // Nunca desestruturar ou remover o BODY ou HTML
                    if (tag === 'BODY' || tag === 'HTML') {
                        var bodyChildren = Array.from(node.childNodes);
                        bodyChildren.forEach(cleanNode);
                        return;
                    }

                    // Se for H1, converte para H2 (hierarquia de página)
                    if (tag === 'H1') {
                        var h2 = doc.createElement('h2');
                        while (node.firstChild) h2.appendChild(node.firstChild);
                        if (node.parentNode) node.parentNode.replaceChild(h2, node);
                        node = h2;
                        tag = 'H2';
                    } else if (tag === 'H5' || tag === 'H6') {
                        var h3 = doc.createElement('h3');
                        while (node.firstChild) h3.appendChild(node.firstChild);
                        if (node.parentNode) node.parentNode.replaceChild(h3, node);
                        node = h3;
                        tag = 'H3';
                    }

                    // Se for DIV, SECTION, ARTICLE ou MAIN fora de células de tabela
                    if (tag === 'DIV' || tag === 'SECTION' || tag === 'ARTICLE' || tag === 'MAIN') {
                        var hasBlock = node.querySelector('p, h1, h2, h3, h4, h5, h6, ul, ol, blockquote, div, table');
                        if (hasBlock) {
                            var parentDiv = node.parentNode;
                            if (parentDiv) {
                                while (node.firstChild) {
                                    var childDiv = node.firstChild;
                                    parentDiv.insertBefore(childDiv, node);
                                    cleanNode(childDiv);
                                }
                                parentDiv.removeChild(node);
                            }
                            return;
                        } else {
                            var p = doc.createElement('p');
                            while (node.firstChild) p.appendChild(node.firstChild);
                            if (node.parentNode) node.parentNode.replaceChild(p, node);
                            node = p;
                            tag = 'P';
                        }
                    }

                    // Wrapper padrão do Google Docs (<b id="docs-internal-guid-...">)
                    if ((tag === 'B' || tag === 'STRONG') && (node.querySelector('p, h1, h2, h3, h4, ul, ol, div, table') || (node.id && node.id.indexOf('docs-internal-guid') !== -1))) {
                        var parentB = node.parentNode;
                        if (parentB) {
                            while (node.firstChild) {
                                var childB = node.firstChild;
                                parentB.insertBefore(childB, node);
                                cleanNode(childB);
                            }
                            parentB.removeChild(node);
                        }
                        return;
                    }

                    // Células de tabela (TD e TH): lidar com múltiplos parágrafos internos e preservar spans
                    if (tag === 'TD' || tag === 'TH') {
                        var innerBlocks = Array.from(node.querySelectorAll(':scope > p, :scope > div'));
                        if (innerBlocks.length > 1) {
                            for (var b = 0; b < innerBlocks.length; b++) {
                                if (b > 0) {
                                    node.insertBefore(doc.createElement('br'), innerBlocks[b]);
                                }
                                while (innerBlocks[b].firstChild) {
                                    node.insertBefore(innerBlocks[b].firstChild, innerBlocks[b]);
                                }
                                node.removeChild(innerBlocks[b]);
                            }
                        } else if (innerBlocks.length === 1) {
                            var singleBlock = innerBlocks[0];
                            while (singleBlock.firstChild) {
                                node.insertBefore(singleBlock.firstChild, singleBlock);
                            }
                            node.removeChild(singleBlock);
                        }

                        // Preservar apenas colspan, rowspan e scope válidos
                        var cSpan = node.getAttribute('colspan');
                        var rSpan = node.getAttribute('rowspan');
                        var scope = node.getAttribute('scope');

                        var cellAttrs = Array.from(node.attributes);
                        cellAttrs.forEach(function(attr) {
                            node.removeAttribute(attr.name);
                        });

                        var cVal = parseInt(cSpan, 10);
                        if (cVal > 1 && cVal <= 50) node.setAttribute('colspan', String(cVal));
                        var rVal = parseInt(rSpan, 10);
                        if (rVal > 1 && rVal <= 50) node.setAttribute('rowspan', String(rVal));
                        if (tag === 'TH' && scope && ['col', 'row', 'colgroup', 'rowgroup'].includes(scope.toLowerCase())) {
                            node.setAttribute('scope', scope.toLowerCase());
                        }
                    } else if (['TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'CAPTION'].includes(tag)) {
                        // Remover todos os atributos de formatação sujos de tabelas
                        var tblAttrs = Array.from(node.attributes);
                        tblAttrs.forEach(function(attr) {
                            node.removeAttribute(attr.name);
                        });
                    }

                    // Mapeamento semântico
                    if (tag === 'B') {
                        var strong = doc.createElement('strong');
                        while (node.firstChild) strong.appendChild(node.firstChild);
                        if (node.parentNode) node.parentNode.replaceChild(strong, node);
                        node = strong;
                        tag = 'STRONG';
                    } else if (tag === 'I') {
                        var em = doc.createElement('em');
                        while (node.firstChild) em.appendChild(node.firstChild);
                        if (node.parentNode) node.parentNode.replaceChild(em, node);
                        node = em;
                        tag = 'EM';
                    }

                    if (!allowedTags.includes(tag)) {
                        // Desembrulhar elemento não permitido (ex: <span>, <font>) preservando conteúdo
                        var parent = node.parentNode;
                        if (parent) {
                            while (node.firstChild) {
                                var child = node.firstChild;
                                parent.insertBefore(child, node);
                                cleanNode(child);
                            }
                            parent.removeChild(node);
                        }
                        return;
                    }

                    // Remover estilos sujos, classes de Word, IDs e eventos on*
                    if (tag !== 'TD' && tag !== 'TH') {
                        var isFig = (tag === 'FIGURE');
                        var isIfr = (tag === 'IFRAME');
                        var attrs = Array.from(node.attributes);
                        attrs.forEach(function(attr) {
                            var name = attr.name.toLowerCase();
                            if (isFig && name === 'class') {
                                if (node.classList.contains('video-container')) {
                                    node.setAttribute('class', 'video-container');
                                    return;
                                }
                            }
                            if (isIfr && ['src', 'title', 'frameborder', 'allow', 'allowfullscreen', 'loading', 'referrerpolicy'].includes(name)) {
                                return;
                            }
                            if (name.startsWith('on') || name === 'style' || name === 'class' || name === 'id' || name === 'dir' || name === 'lang' || name === 'width' || name === 'height' || name === 'border') {
                                node.removeAttribute(attr.name);
                            }
                        });
                    }

                    // Validação estrita de iframes: apenas YouTube autorizado
                    if (tag === 'IFRAME') {
                        var yt = parseYouTubeUrl(node.getAttribute('src') || '');
                        if (yt && yt.videoId) {
                            var normSrc = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(yt.videoId) + (yt.start ? '?start=' + encodeURIComponent(yt.start) : '');
                            node.setAttribute('src', normSrc);
                            node.setAttribute('frameborder', '0');
                            node.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
                            node.setAttribute('allowfullscreen', 'allowfullscreen');
                            node.setAttribute('loading', 'lazy');
                            node.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
                            if (!node.getAttribute('title')) node.setAttribute('title', 'Vídeo do YouTube');

                            // Garantir encapsulamento em <figure class="video-container">
                            if (node.parentNode && node.parentNode.tagName !== 'FIGURE') {
                                var fig = doc.createElement('figure');
                                fig.className = 'video-container';
                                node.parentNode.insertBefore(fig, node);
                                fig.appendChild(node);
                            } else if (node.parentNode && node.parentNode.tagName === 'FIGURE') {
                                node.parentNode.setAttribute('class', 'video-container');
                            }
                        } else {
                            node.remove();
                            return;
                        }
                    }

                    // Limpar e blindar links: internos abrem na mesma guia; externos abrem em nova guia com proteção
                    if (tag === 'A') {
                        normalizeLinkNode(node);
                    }
                }

                var children = Array.from(node.childNodes);
                children.forEach(cleanNode);
            }

            cleanNode(doc.body);

            // 3. Promoção automática de cabeçalho para planilhas (Excel / Google Sheets)
            var tables = Array.from(doc.querySelectorAll('table'));
            tables.forEach(function(table) {
                var rows = Array.from(table.querySelectorAll('tr'));
                var ths = table.querySelectorAll('th');
                if (ths.length === 0 && rows.length >= 2) {
                    var firstRow = rows[0];
                    var thead = doc.createElement('thead');
                    var newTr = doc.createElement('tr');
                    Array.from(firstRow.children).forEach(function(cell) {
                        var th = doc.createElement('th');
                        if (cell.hasAttribute('colspan')) th.setAttribute('colspan', cell.getAttribute('colspan'));
                        if (cell.hasAttribute('rowspan')) th.setAttribute('rowspan', cell.getAttribute('rowspan'));
                        if (cell.hasAttribute('scope')) th.setAttribute('scope', cell.getAttribute('scope'));
                        while (cell.firstChild) th.appendChild(cell.firstChild);
                        newTr.appendChild(th);
                    });
                    thead.appendChild(newTr);
                    firstRow.remove();

                    var tbody = table.querySelector('tbody');
                    if (!tbody) {
                        tbody = doc.createElement('tbody');
                        rows.slice(1).forEach(function(r) { tbody.appendChild(r); });
                        table.appendChild(tbody);
                    }
                    table.insertBefore(thead, table.firstChild);
                }
            });

            // 4. Poda de <br> finais úteis em blocos de texto e células
            doc.querySelectorAll('p, h2, h3, h4, li, td, th').forEach(function(el) {
                while (el.lastChild && el.lastChild.nodeType === Node.TEXT_NODE && el.lastChild.textContent.trim().replace(/[\s\u00A0\u200B]+/g, '') === '') {
                    el.removeChild(el.lastChild);
                }
                if (el.lastChild && el.lastChild.nodeName === 'BR') {
                    el.removeChild(el.lastChild);
                }
            });

            // 5. Poda de blocos vazios de baixo para cima
            doc.querySelectorAll('li').forEach(function(li) {
                var text = (li.textContent || '').replace(/[\s\u00A0\u200B]+/g, '');
                var hasMedia = li.querySelector('img, table, figure, picture, hr, iframe, video, audio');
                if (text === '' && !hasMedia) li.remove();
            });

            doc.querySelectorAll('ul, ol').forEach(function(list) {
                if (list.querySelectorAll('li').length === 0) list.remove();
            });

            doc.querySelectorAll('tr').forEach(function(tr) {
                var cells = Array.from(tr.querySelectorAll('td, th'));
                if (cells.length === 0) {
                    tr.remove();
                    return;
                }
                var allEmpty = cells.every(function(c) {
                    var t = (c.textContent || '').replace(/[\s\u00A0\u200B]+/g, '');
                    return t === '' && !c.querySelector('img, table, figure, hr');
                });
                if (allEmpty) tr.remove();
            });

            doc.querySelectorAll('thead, tbody, tfoot').forEach(function(sec) {
                if (sec.querySelectorAll('tr').length === 0) sec.remove();
            });

            doc.querySelectorAll('table').forEach(function(tbl) {
                if (tbl.querySelectorAll('tr').length === 0) tbl.remove();
            });

            doc.querySelectorAll('p, h2, h3, h4, blockquote, caption').forEach(function(el) {
                var text = (el.textContent || '').replace(/[\s\u00A0\u200B]+/g, '');
                var hasMedia = el.querySelector('img, table, figure, picture, hr, iframe, video, audio');
                if (text === '' && !hasMedia) {
                    el.remove();
                }
            });

            // 6. Remover <br> soltos que sejam filhos diretos de doc.body
            Array.from(doc.body.childNodes).forEach(function(child) {
                if (child.nodeName === 'BR') child.remove();
            });

            return doc.body ? doc.body.innerHTML : '';
        }

        function escapeHtml(text) {
            if (text === null || text === undefined) return '';
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // -------------------------------------------------------------
        // Gerenciamento e Sincronização do Slug
        // -------------------------------------------------------------
        var titleInput = document.getElementById('title');
        var slugInput = document.getElementById('slug');
        var slugPreviewText = document.getElementById('slugPreviewText');
        var userEditedSlug = <?= (!empty($page['slug'])) ? 'true' : 'false' ?>;

        function slugifyJs(text) {
            return text.toString().toLowerCase().trim()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9\s-]/g, '')
                .replace(/[\s_]+/g, '-')
                .replace(/-+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        if (slugInput) {
            slugInput.addEventListener('input', function() {
                userEditedSlug = true;
                if (slugPreviewText) {
                    slugPreviewText.innerText = slugifyJs(slugInput.value) || 'url-da-pagina';
                }
            });

            slugInput.addEventListener('blur', function() {
                slugInput.value = slugifyJs(slugInput.value);
                if (slugPreviewText) {
                    slugPreviewText.innerText = slugInput.value || 'url-da-pagina';
                }
            });
        }

        if (titleInput) {
            titleInput.addEventListener('input', function() {
                if (!userEditedSlug || !slugInput.value.trim()) {
                    var auto = slugifyJs(titleInput.value);
                    slugInput.value = auto;
                    if (slugPreviewText) {
                        slugPreviewText.innerText = auto || 'url-da-pagina';
                    }
                }
            });
        }

        function generateSlugFromTitle(force) {
            var auto = slugifyJs(titleInput.value);
            slugInput.value = auto;
            if (slugPreviewText) {
                slugPreviewText.innerText = auto || 'url-da-pagina';
            }
            if (force) {
                userEditedSlug = false;
            }
        }

        function handleFormSubmit() {
            var html = isSourceMode ? rawHtmlArea.value : editorCanvas.innerHTML;
            if (!isSourceMode && html && html.trim() !== '') {
                var temp = document.createElement('div');
                temp.innerHTML = html;
                temp.querySelectorAll('a').forEach(normalizeLinkNode);
                html = temp.innerHTML;
            }
            document.getElementById('contentHtmlInput').value = html;
            return true;
        }

        // -------------------------------------------------------------
        // Modal de Seleção de Mídias Estilo WordPress
        // -------------------------------------------------------------
        var currentModalTarget = 'featured'; // 'featured' ou 'content'
        var modalMediaList = [];
        var selectedMediaItem = null;
        var metaSaveTimer = null;
        var metaSaveStatusTimer = null;

        function setModalMetaStatus(text, color) {
            var statusEl = document.getElementById('modalMetaSaveStatus');
            if (!statusEl) return;
            clearTimeout(metaSaveStatusTimer);
            statusEl.textContent = text || '';
            statusEl.style.color = color || 'var(--text-muted)';
            if (text && text.indexOf('Salvo') !== -1) {
                metaSaveStatusTimer = setTimeout(function() {
                    statusEl.textContent = '';
                }, 2500);
            }
        }

        async function saveMediaMetaInModal(targetItem) {
            var item = targetItem || selectedMediaItem;
            if (!item || !item.id) return;

            var altInput = document.getElementById('modalAltTextInput');
            var capInput = document.getElementById('modalCaptionInput');
            if (!altInput || !capInput) return;

            var newAlt = altInput.value.trim();
            var newCap = capInput.value.trim();
            var currentAlt = (item.alt_text || '').trim();
            var currentCap = (item.caption || '').trim();

            if (newAlt === currentAlt && newCap === currentCap) {
                return;
            }

            var csrfInput = document.getElementById('csrfToken') || document.querySelector('input[name="_csrf_token"]');
            var csrf = csrfInput ? csrfInput.value : '';

            if (selectedMediaItem && String(selectedMediaItem.id) === String(item.id)) {
                setModalMetaStatus('Salvando...', 'var(--text-muted)');
            }

            try {
                var res = await fetch('/admin/api/media.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrf
                    },
                    body: new URLSearchParams({
                        '_csrf_token': csrf,
                        'media_id': item.id,
                        'alt_text': newAlt,
                        'caption': newCap
                    })
                });
                var data = await res.json();
                if (res.ok && data.ok) {
                    item.alt_text = data.alt_text;
                    item.caption = data.caption;
                    var listMatch = modalMediaList.find(function(m) { return String(m.id) === String(item.id); });
                    if (listMatch) {
                        listMatch.alt_text = data.alt_text;
                        listMatch.caption = data.caption;
                    }
                    if (selectedMediaItem && String(selectedMediaItem.id) === String(item.id)) {
                        setModalMetaStatus('✓ Salvo', '#166534');
                    }
                } else {
                    if (selectedMediaItem && String(selectedMediaItem.id) === String(item.id)) {
                        setModalMetaStatus('⚠ Erro ao salvar', '#dc2626');
                    }
                }
            } catch (err) {
                if (selectedMediaItem && String(selectedMediaItem.id) === String(item.id)) {
                    setModalMetaStatus('⚠ Erro ao salvar', '#dc2626');
                }
            }
        }

        function scheduleMediaMetaSave() {
            if (!selectedMediaItem || !selectedMediaItem.id) return;
            clearTimeout(metaSaveTimer);
            var targetItem = selectedMediaItem;
            metaSaveTimer = setTimeout(function() {
                saveMediaMetaInModal(targetItem);
            }, 600);
        }

        ['modalAltTextInput', 'modalCaptionInput'].forEach(function(inputId) {
            var el = document.getElementById(inputId);
            if (!el) return;
            el.addEventListener('input', scheduleMediaMetaSave);
            el.addEventListener('change', function() {
                clearTimeout(metaSaveTimer);
                saveMediaMetaInModal(selectedMediaItem);
            });
            el.addEventListener('blur', function() {
                clearTimeout(metaSaveTimer);
                saveMediaMetaInModal(selectedMediaItem);
            });
        });

        function openMediaModal(target) {
            currentModalTarget = target;
            selectedMediaItem = null;
            clearTimeout(metaSaveTimer);
            setModalMetaStatus('');
            document.getElementById('modalSelectionDetails').innerText = 'Nenhuma imagem selecionada.';
            document.getElementById('btnApplySelection').disabled = true;
            document.getElementById('modalSearchInput').value = '';

            var metaBox = document.getElementById('modalContentMetaFields');
            if (metaBox) {
                metaBox.style.display = (target === 'content') ? 'block' : 'none';
            }
            if (document.getElementById('modalAltTextInput')) document.getElementById('modalAltTextInput').value = '';
            if (document.getElementById('modalCaptionInput')) document.getElementById('modalCaptionInput').value = '';

            document.getElementById('modalHeaderTitle').innerText = (target === 'featured')
                ? 'Selecionar Imagem de Destaque'
                : 'Inserir Imagem no Conteúdo da Página';

            document.getElementById('mediaModal').style.display = 'flex';
            loadMediaCatalog();
        }

        function closeMediaModal() {
            document.getElementById('mediaModal').style.display = 'none';
        }

        function selectModalItem(item) {
            if (selectedMediaItem && String(selectedMediaItem.id) !== String(item.id)) {
                clearTimeout(metaSaveTimer);
                saveMediaMetaInModal(selectedMediaItem);
            }
            setModalMetaStatus('');
            selectedMediaItem = item;
            document.querySelectorAll('.modal-media-item').forEach(function(el) {
                if (el.dataset.id === String(item.id)) {
                    el.classList.add('selected');
                    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    el.classList.remove('selected');
                }
            });

            if (document.getElementById('modalContentMetaFields')) {
                document.getElementById('modalContentMetaFields').style.display = 'block';
            }
            if (document.getElementById('modalAltTextInput')) {
                document.getElementById('modalAltTextInput').value = item.alt_text || '';
            }
            if (document.getElementById('modalCaptionInput')) {
                document.getElementById('modalCaptionInput').value = item.caption || '';
            }

            var detailsEl = document.getElementById('modalSelectionDetails');
            detailsEl.textContent = '';
            var strong = document.createElement('strong');
            strong.textContent = 'Selecionada: ';
            detailsEl.appendChild(strong);
            var safeName = item.original_name || 'Mídia';
            var safeSize = Math.round((item.file_size || 0) / 1024);
            var dims = (item.width && item.height) ? (item.width + 'x' + item.height + 'px') : '';
            var textNode = document.createTextNode(safeName + ' (' + safeSize + ' KiB' + (dims ? ' • ' + dims : '') + ')');
            detailsEl.appendChild(textNode);

            document.getElementById('btnApplySelection').disabled = false;
        }

        async function generateAiInMediaModal(btn) {
            if (!selectedMediaItem || !selectedMediaItem.id) {
                alert('Selecione uma imagem na lista antes de gerar metadados.');
                return;
            }

            var oldText = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '⏳ Gerando com IA...';
            }

            var csrfInput = document.getElementById('csrfToken') || document.querySelector('input[name="_csrf_token"]');
            var csrf = csrfInput ? csrfInput.value : '';

            try {
                var res = await fetch('/admin/api/ai.php?action=describe_media', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-Token': csrf
                    },
                    body: new URLSearchParams({
                        '_csrf_token': csrf,
                        'media_id': selectedMediaItem.id
                    })
                });

                var data = await res.json();
                if (res.ok && data.ok) {
                    if (document.getElementById('modalAltTextInput')) {
                        document.getElementById('modalAltTextInput').value = data.alt_text || '';
                    }
                    if (document.getElementById('modalCaptionInput')) {
                        document.getElementById('modalCaptionInput').value = data.caption || '';
                    }
                    clearTimeout(metaSaveTimer);
                    selectedMediaItem.alt_text = data.alt_text || '';
                    selectedMediaItem.caption = data.caption || '';
                    selectedMediaItem.ai_tags = data.ai_tags || '';
                    var listMatch = modalMediaList.find(function(m) { return String(m.id) === String(selectedMediaItem.id); });
                    if (listMatch) {
                        listMatch.alt_text = selectedMediaItem.alt_text;
                        listMatch.caption = selectedMediaItem.caption;
                        listMatch.ai_tags = selectedMediaItem.ai_tags;
                    }
                    setModalMetaStatus('✓ Salvo', '#166534');

                    if (btn) {
                        btn.innerHTML = '✨ Gerado!';
                        setTimeout(function() { btn.innerHTML = oldText; btn.disabled = false; }, 2000);
                    }
                } else {
                    alert((data && data.error) ? data.error : 'Erro ao analisar imagem com IA.');
                    if (btn) {
                        btn.innerHTML = oldText;
                        btn.disabled = false;
                    }
                }
            } catch (err) {
                alert('Falha de conexão com a IA: ' + err.message);
                if (btn) {
                    btn.innerHTML = oldText;
                    btn.disabled = false;
                }
            }
        }

        function loadMediaCatalog(query, autoSelectId) {
            var grid = document.getElementById('modalMediaGrid');
            var loading = document.getElementById('modalLoading');
            grid.innerHTML = '';
            loading.style.display = 'block';

            var url = '/admin/api/media.php' + (query ? '?q=' + encodeURIComponent(query) : '');
            fetch(url)
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    loading.style.display = 'none';
                    if (data.ok && Array.isArray(data.media)) {
                        modalMediaList = data.media;
                        renderModalGrid(modalMediaList);

                        if (autoSelectId) {
                            var targetItem = modalMediaList.find(function(m) {
                                return String(m.id) === String(autoSelectId);
                            });
                            if (targetItem) {
                                selectModalItem(targetItem);
                            }
                        }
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
                card.dataset.id = item.id;
                if (selectedMediaItem && String(selectedMediaItem.id) === String(item.id)) {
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
                    selectModalItem(item);
                };

                card.ondblclick = function() {
                    selectModalItem(item);
                    applyMediaSelection();
                };

                grid.appendChild(card);
            });
        }

        var searchDebounceTimer = null;
        function filterMediaItems(query) {
            query = query.trim();
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(function() {
                loadMediaCatalog(query);
            }, 300);
        }

        function uploadMediaFile(file) {
            if (!file) return;

            var validExts = /\.(jpe?g|png|webp|avif)$/i;
            var isImage = (file.type && file.type.startsWith('image/')) || validExts.test(file.name);
            if (!isImage) {
                alert('Formato de arquivo não suportado. Por favor, envie uma imagem WebP, AVIF, JPEG ou PNG.');
                return;
            }

            var csrf = document.getElementById('csrfToken').value;
            var formData = new FormData();
            formData.append('media_file', file);
            formData.append('_csrf_token', csrf);

            var loadingEl = document.getElementById('modalLoading');
            loadingEl.style.display = 'block';
            loadingEl.innerText = 'Enviando "' + file.name + '" e gerando WebP / AVIF...';

            fetch('/admin/media.php', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                loadingEl.innerText = 'Carregando fotos...';
                if (data.ok && data.media) {
                    loadMediaCatalog('', data.media.id);
                } else {
                    alert('Erro no upload: ' + (data.error || 'Falha ao processar'));
                    loadingEl.style.display = 'none';
                }
            })
            .catch(function(err) {
                alert('Erro de conexão ao enviar foto: ' + err.message);
                loadingEl.style.display = 'none';
            });
        }

        function uploadFromModal(input) {
            if (!input.files || !input.files[0]) return;
            uploadMediaFile(input.files[0]);
            input.value = '';
        }

        // Configuração de Drag and Drop para o Modal de Mídias
        var dropZone = document.getElementById('modalDropZone');
        if (dropZone) {
            dropZone.addEventListener('click', function(e) {
                if (e.target && e.target.tagName !== 'INPUT') {
                    document.getElementById('modalUploadInput').click();
                }
            });

            ['dragenter', 'dragover'].forEach(function(evt) {
                dropZone.addEventListener(evt, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropZone.classList.add('dragover');
                }, false);
            });

            ['dragleave', 'drop'].forEach(function(evt) {
                dropZone.addEventListener(evt, function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropZone.classList.remove('dragover');
                }, false);
            });

            dropZone.addEventListener('drop', function(e) {
                var dt = e.dataTransfer;
                if (dt && dt.files && dt.files.length > 0) {
                    uploadMediaFile(dt.files[0]);
                }
            }, false);

            var modalDialog = document.querySelector('.media-modal-dialog');
            if (modalDialog) {
                ['dragenter', 'dragover'].forEach(function(evt) {
                    modalDialog.addEventListener(evt, function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        dropZone.classList.add('dragover');
                    }, false);
                });

                modalDialog.addEventListener('dragleave', function(e) {
                    if (e.target === modalDialog) {
                        dropZone.classList.remove('dragover');
                    }
                }, false);

                modalDialog.addEventListener('drop', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropZone.classList.remove('dragover');
                    var dt = e.dataTransfer;
                    if (dt && dt.files && dt.files.length > 0) {
                        uploadMediaFile(dt.files[0]);
                    }
                }, false);
            }
        }

        async function applyMediaSelection() {
            if (!selectedMediaItem) return;

            clearTimeout(metaSaveTimer);
            await saveMediaMetaInModal(selectedMediaItem);

            if (currentModalTarget === 'featured') {
                var url = selectedMediaItem.full_hd_url || selectedMediaItem.full_url;
                document.getElementById('featured_image').value = url;
                document.getElementById('featuredPreviewImg').src = url;
                document.getElementById('featuredPreviewBox').style.display = 'block';
                updateDiscoverWidthWarning(parseInt(selectedMediaItem.width || 0, 10));
            } else if (currentModalTarget === 'content') {
                var safeUrl = escapeHtml(selectedMediaItem.full_url);
                var altInput = document.getElementById('modalAltTextInput');
                var capInput = document.getElementById('modalCaptionInput');
                var reviewedAlt = altInput ? altInput.value.trim() : '';
                var reviewedCap = capInput ? capInput.value.trim() : '';

                var safeAlt = escapeHtml(reviewedAlt || selectedMediaItem.alt_text || '');
                var safeCap = escapeHtml(reviewedCap || selectedMediaItem.caption || '');
                var hoverTitle = safeAlt || safeCap;
                var titleAttr = hoverTitle ? ' title="' + hoverTitle + '"' : '';
                var capTag = safeCap ? '<figcaption>' + safeCap + '</figcaption>' : '';
                var imgHtml = '<figure><img src="' + safeUrl + '" alt="' + safeAlt + '"' + titleAttr + '>' + capTag + '</figure><p></p>';
                if (isSourceMode) {
                    rawHtmlArea.value += '\n' + imgHtml;
                } else {
                    editorCanvas.focus();
                    document.execCommand('insertHTML', false, imgHtml);
                }
            }

            closeMediaModal();
        }

        function updateDiscoverWidthWarning(width) {
            var box = document.getElementById('discoverImageWarning');
            var span = document.getElementById('discoverWarnWidth');
            if (!box || !span) return;
            if (width > 0 && width < 1200) {
                span.textContent = String(width);
                box.style.display = 'block';
            } else {
                box.style.display = 'none';
            }
        }

        function removeFeaturedImage() {
            document.getElementById('featured_image').value = '';
            document.getElementById('featuredPreviewImg').src = '';
            document.getElementById('featuredPreviewBox').style.display = 'none';
            updateDiscoverWidthWarning(0);
        }

        // SERP Preview & Contadores de SEO ao Vivo
        (function () {
            var titleEl = document.getElementById('title');
            var slugEl = document.getElementById('slug');
            var seoTitleEl = document.getElementById('seo_title');
            var seoDescEl = document.getElementById('seo_description');

            var titleCounter = document.getElementById('seoTitleCounter');
            var titleBar = document.getElementById('seoTitleBar');
            var descCounter = document.getElementById('seoDescCounter');
            var descBar = document.getElementById('seoDescBar');

            var serpTitle = document.getElementById('serpTitle');
            var serpSlug = document.getElementById('serpSlug');
            var serpDesc = document.getElementById('serpDesc');

            function updateSeoWidgets() {
                var effectiveTitle = (seoTitleEl && seoTitleEl.value.trim()) ? seoTitleEl.value.trim() : (titleEl ? titleEl.value.trim() : '');
                var effectiveDesc = (seoDescEl && seoDescEl.value.trim()) ? seoDescEl.value.trim() : '';
                var effectiveSlug = (slugEl && slugEl.value.trim()) ? slugEl.value.trim() : 'url-da-pagina';

                var tLen = effectiveTitle.length;
                if (titleCounter && titleBar) {
                    titleCounter.textContent = tLen + ' / 60';
                    var tPct = Math.min(100, Math.round((tLen / 60) * 100));
                    titleBar.style.width = tPct + '%';
                    if (tLen === 0) {
                        titleBar.style.background = 'var(--border-strong)';
                        titleCounter.style.color = 'var(--text-muted)';
                    } else if (tLen >= 35 && tLen <= 60) {
                        titleBar.style.background = 'var(--success)';
                        titleCounter.style.color = 'var(--success-text)';
                    } else if (tLen <= 70) {
                        titleBar.style.background = 'var(--warning)';
                        titleCounter.style.color = 'var(--warning-text)';
                    } else {
                        titleBar.style.background = 'var(--danger)';
                        titleCounter.style.color = 'var(--danger-text)';
                    }
                }

                var dLen = effectiveDesc.length;
                if (descCounter && descBar) {
                    descCounter.textContent = dLen + ' / 160';
                    var dPct = Math.min(100, Math.round((dLen / 160) * 100));
                    descBar.style.width = dPct + '%';
                    if (dLen === 0) {
                        descBar.style.background = 'var(--border-strong)';
                        descCounter.style.color = 'var(--text-muted)';
                    } else if (dLen >= 100 && dLen <= 160) {
                        descBar.style.background = 'var(--success)';
                        descCounter.style.color = 'var(--success-text)';
                    } else if (dLen <= 175) {
                        descBar.style.background = 'var(--warning)';
                        descCounter.style.color = 'var(--warning-text)';
                    } else {
                        descBar.style.background = 'var(--danger)';
                        descCounter.style.color = 'var(--danger-text)';
                    }
                }

                if (serpTitle) serpTitle.textContent = effectiveTitle || 'Título da sua página aparecerá aqui';
                if (serpSlug) serpSlug.textContent = effectiveSlug;
                if (serpDesc) serpDesc.textContent = effectiveDesc || 'A descrição da página exibida nos resultados de busca aparecerá aqui.';
            }

            [titleEl, slugEl, seoTitleEl, seoDescEl].forEach(function (el) {
                if (el) el.addEventListener('input', updateSeoWidgets);
            });
            updateSeoWidgets();
        })();

        // Auto-Save Local de Segurança (localStorage)
        (function () {
            var pageId = <?= (int)($page['id'] ?? 0) ?>;
            var storageKey = 'lp_autosave_page_' + pageId;
            var form = document.querySelector('form[method="POST"]');
            var titleEl = document.getElementById('title');
            var canvasEl = document.getElementById('editorCanvas');
            if (!form || !titleEl || !canvasEl) return;

            var initialSnapshot = JSON.stringify({
                title: titleEl.value,
                html: canvasEl.innerHTML
            });

            try {
                var savedRaw = localStorage.getItem(storageKey);
                if (savedRaw) {
                    var saved = JSON.parse(savedRaw);
                    var currentSnap = JSON.stringify({ title: saved.title || '', html: saved.html || '' });
                    if (saved && currentSnap !== initialSnapshot && (saved.title || saved.html)) {
                        var banner = document.createElement('div');
                        banner.className = 'alert-warning';
                        banner.style.justifyContent = 'space-between';
                        banner.style.flexWrap = 'wrap';
                        banner.innerHTML =
                            '<span>Rascunho local salvo automaticamente em <strong>' + (saved.time || '') + '</strong> foi encontrado.</span>' +
                            '<span style="display:inline-flex; gap:0.5rem;">' +
                                '<button type="button" class="btn btn-sm" id="lpRestoreLocalPageBtn">Restaurar</button>' +
                                '<button type="button" class="btn btn-secondary btn-sm" id="lpDiscardLocalPageBtn">Descartar</button>' +
                            '</span>';
                        form.parentNode.insertBefore(banner, form);

                        document.getElementById('lpRestoreLocalPageBtn').onclick = function () {
                            if (saved.title) titleEl.value = saved.title;
                            if (typeof saved.html === 'string') canvasEl.innerHTML = saved.html;
                            banner.remove();
                            if (window.LPAdmin) window.LPAdmin.toast('Rascunho local restaurado!', 'success');
                        };
                        document.getElementById('lpDiscardLocalPageBtn').onclick = function () {
                            localStorage.removeItem(storageKey);
                            banner.remove();
                        };
                    }
                }
            } catch (e) {}

            var saveTimer = null;
            function scheduleLocalSave() {
                clearTimeout(saveTimer);
                saveTimer = setTimeout(function () {
                    try {
                        var now = new Date();
                        var hh = String(now.getHours()).padStart(2, '0');
                        var mm = String(now.getMinutes()).padStart(2, '0');
                        localStorage.setItem(storageKey, JSON.stringify({
                            title: titleEl.value,
                            html: canvasEl.innerHTML,
                            time: hh + ':' + mm
                        }));
                    } catch (e) {}
                }, 2500);
            }

            titleEl.addEventListener('input', scheduleLocalSave);
            canvasEl.addEventListener('input', scheduleLocalSave);

            form.addEventListener('submit', function () {
                try { localStorage.removeItem(storageKey); } catch (e) {}
            });
        })();

        // Modo Foco, Contador de Palavras e Atalho Ctrl+S
        window.toggleFocusMode = function (force) {
            var active = typeof force === 'boolean'
                ? document.body.classList.toggle('lp-focus-mode', force)
                : document.body.classList.toggle('lp-focus-mode');
            var btn = document.getElementById('btnFocusMode');
            if (btn) {
                btn.textContent = active ? '✕ Sair do Foco' : '⛶ Foco';
            }
        };

        (function () {
            var canvasEl = document.getElementById('editorCanvas');
            var statsEl = document.getElementById('editorWordStats');

            function updateWordStats() {
                if (!canvasEl || !statsEl) return;
                var text = (canvasEl.innerText || canvasEl.textContent || '').trim();
                var words = text ? text.split(/\s+/).filter(Boolean).length : 0;
                var chars = text.length;
                var mins = Math.max(1, Math.ceil(words / 200));
                statsEl.textContent = words + (words === 1 ? ' palavra' : ' palavras') + ' · ' + chars + ' caracteres · ~' + mins + ' min de leitura';
            }

            if (canvasEl) {
                canvasEl.addEventListener('input', updateWordStats);
                updateWordStats();
            }

            document.addEventListener('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                    e.preventDefault();
                    var draftBtn = document.querySelector('button[name="form_action"][value="save_draft"]') || document.querySelector('button[name="form_action"][value="publish"]');
                    if (draftBtn) draftBtn.click();
                } else if (e.key === 'Escape' && document.body.classList.contains('lp-focus-mode')) {
                    window.toggleFocusMode(false);
                }
            });
        })();
    </script>
<?php require __DIR__ . '/footer.php'; ?>
