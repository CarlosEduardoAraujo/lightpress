<?php
declare(strict_types=1);

/**
 * Painel Administrativo - Dashboard de Publicações
 * Filtros por status, categoria, autor, busca textual, paginação e métricas
 */

$config = require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\Authorization;
use LightPress\Core\Database;
use LightPress\Core\ImageProcessor;
use LightPress\Core\Security;
use LightPress\Core\CacheManager;
use LightPress\Core\ObjectCache;
use LightPress\Core\Hook;

$currentUser = Security::requireAuth();

// Auto-promoção de matérias agendadas cujo horário já foi atingido
\LightPress\Core\PostService::promoteScheduledPosts(true);

$cacheMgr = new CacheManager($config);

// Logout seguro (estritamente via POST com CSRF)
$isLogout = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout';
if ($isLogout) {
    $tokenLogout = $_POST['_csrf_token'] ?? '';
    if (Security::verifyCsrfToken($tokenLogout)) {
        Security::destroySession();
        header('Location: /admin/login.php?logged_out=1');
        exit;
    }
}

// Alternar destaque do artigo na Home (estritamente via POST com CSRF; suporta AJAX + fallback)
$toggleFeaturedId = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int)($_POST['toggle_featured_id'] ?? 0) : 0;
$tokenToggle = $_POST['_csrf_token'] ?? '';
if ($toggleFeaturedId > 0 && Security::verifyCsrfToken($tokenToggle)) {
    if (Authorization::can($currentUser, Authorization::ACTION_SET_FEATURED)) {
        Database::query("UPDATE posts SET is_featured = CASE WHEN is_featured = 1 THEN 0 ELSE 1 END, updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$toggleFeaturedId]);
        $newFeatured = (int)Database::fetchValue("SELECT is_featured FROM posts WHERE id = ?", [$toggleFeaturedId]);
        ObjectCache::flushGroup('posts');
        $cacheMgr->purgeUrls(['/']);

        $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'is_featured' => $newFeatured === 1]);
            exit;
        }

        $queryParams = $_GET;
        unset($queryParams['toggle_featured_id'], $queryParams['_csrf_token']);
        $qs = !empty($queryParams) ? '?' . http_build_query($queryParams) : '';
        header('Location: /admin/dashboard.php' . $qs);
        exit;
    }
}

// Excluir publicação (Estritamente via POST com CSRF)
$delPostId = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int)($_POST['delete_id'] ?? 0) : 0;
$tokenDel = $_POST['_csrf_token'] ?? '';
if ($delPostId > 0 && Security::verifyCsrfToken($tokenDel)) {
    $targetPost = Database::fetchOne("SELECT id, slug, category, tags, user_id FROM posts WHERE id = ? LIMIT 1", [$delPostId]);
    
    if ($targetPost) {
        if (Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, $targetPost)) {
            $totalPublished = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= CURRENT_TIMESTAMP");
            $maxParts = max(1, (int)ceil(($totalPublished + 1) / 5000));
            $sitemapPartUrls = [];
            for ($pIdx = 1; $pIdx <= $maxParts; $pIdx++) {
                $sitemapPartUrls[] = "/sitemap-posts-{$pIdx}.xml";
            }

            $affectedUrls = array_merge([
                '/',
                '/blog/',
                '/' . $targetPost['slug'] . '/',
                '/noticia/' . $targetPost['slug'] . '/',
                '/categoria/' . $targetPost['category'] . '/',
                '/categoria/' . $targetPost['category'] . '/page/2/',
                '/categoria/' . $targetPost['category'] . '/feed.xml',
                '/categoria/' . $targetPost['category'] . '/feed',
                '/categoria/' . $targetPost['category'] . '/feed/',
                '/feed.xml',
                '/feed',
                '/feed/',
                '/sitemap.xml',
                '/sitemap-news.xml',
                '/sitemap-main.xml',
                '/page/2/',
                '/blog/page/2/',
            ], $sitemapPartUrls);

            if (!empty($targetPost['tags'])) {
                $tagItems = explode(',', (string)$targetPost['tags']);
                foreach ($tagItems as $t) {
                    $tSlug = Security::slugify(trim($t));
                    if (!empty($tSlug)) {
                        $affectedUrls[] = '/tag/' . $tSlug . '/';
                    }
                }
            }

            $jobId = 0;
            Database::transaction(function (\PDO $pdo) use ($delPostId, $affectedUrls, $cacheMgr, &$jobId): void {
                Database::query("DELETE FROM post_stats WHERE post_id = ?", [$delPostId]);
                Database::query("DELETE FROM post_revisions WHERE post_id = ?", [$delPostId]);
                Database::query("DELETE FROM posts WHERE id = ?", [$delPostId]);
                
                $jobId = $cacheMgr->recordPurgeJob($delPostId, 'post_deletion', $affectedUrls);
            });

            // Invalidação imediata do cache de objetos Redis (CH-02)
            ObjectCache::delete("post_slug:{$targetPost['slug']}", 'post_items');
            ObjectCache::flushGroup('posts');

            // Disparar hook de exclusão de post
            Hook::doAction('post_deleted', $delPostId, $targetPost);

            try {
                $purgeResults = $cacheMgr->purgeUrls($affectedUrls);
                if ($jobId > 0 && (empty($purgeResults) || !in_array(false, $purgeResults, true))) {
                    $cacheMgr->completePurgeJob($jobId);
                }
            } catch (\Throwable $e) {
                error_log("[Dashboard Post Delete Purge Error] " . $e->getMessage());
            }

            $queryParams = $_GET;
            unset($queryParams['delete_id'], $queryParams['delete_revision_id'], $queryParams['rev_deleted'], $queryParams['_csrf_token']);
            $qs = !empty($queryParams) ? '?' . http_build_query($queryParams) : '';
            header('Location: /admin/dashboard.php' . $qs);
            exit;
        }
    }
}

// Excluir revisão definitivamente sem alterar a publicação principal (Estritamente via POST com CSRF)
$delRevId = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int)($_POST['delete_revision_id'] ?? 0) : 0;
$tokenDelRev = $_POST['_csrf_token'] ?? '';
if ($delRevId > 0 && Security::verifyCsrfToken($tokenDelRev)) {
    $targetRev = Database::fetchOne(
        "SELECT r.id, r.post_id, p.user_id FROM post_revisions r JOIN posts p ON p.id = r.post_id WHERE r.id = ? LIMIT 1",
        [$delRevId]
    );
    if ($targetRev && Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, ['id' => $targetRev['post_id'], 'user_id' => $targetRev['user_id']])) {
        Database::transaction(function () use ($delRevId): void {
            Database::query("DELETE FROM media_refs WHERE revision_id = ?", [$delRevId]);
            Database::query("DELETE FROM post_revisions WHERE id = ?", [$delRevId]);
        });

        $queryParams = $_GET;
        unset($queryParams['delete_id'], $queryParams['delete_revision_id'], $queryParams['bulk_ok'], $queryParams['pruned_revs'], $queryParams['_csrf_token']);
        $queryParams['rev_deleted'] = 1;
        $qs = '?' . http_build_query($queryParams);
        header('Location: /admin/dashboard.php' . $qs);
        exit;
    }
}

// Limpeza rápida em lote de revisões antigas (Estritamente via POST com CSRF; exclusivo para Admin)
$pruneRevsMode = $_SERVER['REQUEST_METHOD'] === 'POST' ? Security::getSafeString($_POST, 'prune_revisions_mode') : '';
$tokenPruneRevs = $_POST['_csrf_token'] ?? '';
if (in_array($pruneRevsMode, ['superseded', 'historical', 'older_than_30d'], true) && Security::verifyCsrfToken($tokenPruneRevs)) {
    if (($currentUser['role'] ?? '') === Authorization::ROLE_ADMIN) {
        $prunedCount = match ($pruneRevsMode) {
            'superseded' => \LightPress\Core\PostService::pruneSupersededRevisions(),
            'historical' => \LightPress\Core\PostService::pruneHistoricalRevisions(),
            default => \LightPress\Core\PostService::pruneOldRevisions(\LightPress\Core\PostService::REVISION_RETENTION_DAYS),
        };

        $queryParams = $_GET;
        unset($queryParams['delete_id'], $queryParams['delete_revision_id'], $queryParams['rev_deleted'], $queryParams['bulk_ok'], $queryParams['_csrf_token']);
        $queryParams['pruned_revs'] = $prunedCount;
        $qs = '?' . http_build_query($queryParams);
        header('Location: /admin/dashboard.php' . $qs);
        exit;
    }
}

// Ações em Massa (Bulk Actions) estritamente via POST com CSRF
$bulkAction = $_SERVER['REQUEST_METHOD'] === 'POST' ? Security::getSafeString($_POST, 'bulk_action') : '';
$tokenBulk = $_POST['_csrf_token'] ?? '';
if ($bulkAction !== '' && Security::verifyCsrfToken($tokenBulk)) {
    $rawIds = $_POST['post_ids'] ?? [];
    $bulkIds = is_array($rawIds) ? array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0))) : [];
    $bulkCategory = Security::getSafeString($_POST, 'bulk_category');
    $affectedCount = 0;

    if (!empty($bulkIds)) {
        $placeholders = implode(',', array_fill(0, count($bulkIds), '?'));
        $purgeUrls = ['/', '/blog/', '/feed.xml', '/sitemap.xml', '/sitemap-main.xml', '/sitemap-news.xml', '/llms.txt'];
        $allowedIds = [];

        if ($bulkAction === 'delete_revisions') {
            $targetRevs = Database::fetchAll(
                "SELECT r.id, r.post_id, p.user_id FROM post_revisions r JOIN posts p ON p.id = r.post_id WHERE r.id IN ({$placeholders})",
                $bulkIds
            );
            foreach ($targetRevs as $tr) {
                if (Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, ['id' => $tr['post_id'], 'user_id' => $tr['user_id']])) {
                    $allowedIds[] = (int)$tr['id'];
                }
            }
            if (!empty($allowedIds)) {
                $idPh = implode(',', array_fill(0, count($allowedIds), '?'));
                Database::transaction(function () use ($allowedIds, $idPh, &$affectedCount): void {
                    Database::query("DELETE FROM media_refs WHERE revision_id IN ({$idPh})", $allowedIds);
                    Database::query("DELETE FROM post_revisions WHERE id IN ({$idPh})", $allowedIds);
                    $affectedCount = count($allowedIds);
                });
            }
        } else {
            $selectCols = $bulkAction === 'publish'
                ? 'id, slug, title, summary, category, tags, featured_image, content_html, published_at, status, user_id'
                : 'id, slug, category, status, user_id';
            $targetPosts = Database::fetchAll("SELECT {$selectCols} FROM posts WHERE id IN ({$placeholders})", $bulkIds);
            $hookPosts = [];

            foreach ($targetPosts as $tp) {
                if ($bulkAction === 'delete') {
                    if (Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, $tp)) {
                        $allowedIds[] = (int)$tp['id'];
                        $hookPosts[] = $tp;
                        $purgeUrls[] = '/' . $tp['slug'] . '/';
                        $purgeUrls[] = '/' . $tp['slug'] . '.md';
                        $purgeUrls[] = '/categoria/' . $tp['category'] . '/';
                    }
                } elseif ($bulkAction === 'publish') {
                    if (Authorization::can($currentUser, Authorization::ACTION_PUBLISH_POST, $tp)) {
                        $allowedIds[] = (int)$tp['id'];
                        if (($tp['status'] ?? '') !== 'published') {
                            $hookPosts[] = $tp;
                        }
                        $purgeUrls[] = '/' . $tp['slug'] . '/';
                        $purgeUrls[] = '/' . $tp['slug'] . '.md';
                        $purgeUrls[] = '/categoria/' . $tp['category'] . '/';
                    }
                } elseif (in_array($bulkAction, ['draft', 'category'], true)) {
                    if (Authorization::can($currentUser, Authorization::ACTION_EDIT_POST, $tp)) {
                        $allowedIds[] = (int)$tp['id'];
                        if ($bulkAction === 'draft' && ($tp['status'] ?? '') === 'published') {
                            $hookPosts[] = $tp;
                        }
                        $purgeUrls[] = '/' . $tp['slug'] . '/';
                        $purgeUrls[] = '/' . $tp['slug'] . '.md';
                        $purgeUrls[] = '/categoria/' . $tp['category'] . '/';
                    }
                }
            }

            if (!empty($allowedIds)) {
                $idPh = implode(',', array_fill(0, count($allowedIds), '?'));
                Database::transaction(function () use ($bulkAction, $bulkCategory, $allowedIds, $idPh, &$affectedCount): void {
                    if ($bulkAction === 'delete') {
                        Database::query("DELETE FROM post_stats WHERE post_id IN ({$idPh})", $allowedIds);
                        Database::query("DELETE FROM post_revisions WHERE post_id IN ({$idPh})", $allowedIds);
                        Database::query("DELETE FROM posts WHERE id IN ({$idPh})", $allowedIds);
                        $affectedCount = count($allowedIds);
                    } elseif ($bulkAction === 'publish') {
                        Database::query("UPDATE posts SET status = 'published', published_at = COALESCE(published_at, CURRENT_TIMESTAMP), updated_at = CURRENT_TIMESTAMP WHERE id IN ({$idPh})", $allowedIds);
                        $affectedCount = count($allowedIds);
                    } elseif ($bulkAction === 'draft') {
                        Database::query("UPDATE posts SET status = 'draft', updated_at = CURRENT_TIMESTAMP WHERE id IN ({$idPh})", $allowedIds);
                        $affectedCount = count($allowedIds);
                    } elseif ($bulkAction === 'category' && $bulkCategory !== '') {
                        $catExists = Database::fetchValue("SELECT COUNT(*) FROM categories WHERE slug = ? AND is_active = 1", [$bulkCategory]);
                        if ((int)$catExists > 0) {
                            Database::query("UPDATE posts SET category = ?, updated_at = CURRENT_TIMESTAMP WHERE id IN ({$idPh})", array_merge([$bulkCategory], $allowedIds));
                            $affectedCount = count($allowedIds);
                        }
                    }
                });

                if ($affectedCount > 0) {
                    ObjectCache::flushGroup('posts');
                    try {
                        $purgeResults = $cacheMgr->purgeUrls(array_values(array_unique($purgeUrls)));
                        if ($bulkAction === 'publish' && !empty($purgeResults) && in_array(false, $purgeResults, true)) {
                            $failedUrls = array_keys(array_filter($purgeResults, static fn(bool $ok): bool => !$ok));
                            error_log(sprintf(
                                '[WebSub Warning] Purga de cache incompleta no bulk publish. Ping WebSub mantido; URLs com falha: %s',
                                implode(', ', $failedUrls)
                            ));
                        }
                    } catch (\Throwable $e) {
                        error_log("[Dashboard Bulk Purge Error] " . $e->getMessage());
                        if ($bulkAction === 'publish') {
                            error_log('[WebSub Warning] Exceção na purga de cache no bulk publish. Ping WebSub mantido.');
                        }
                    }

                    foreach ($hookPosts as $hp) {
                        try {
                            if ($bulkAction === 'delete') {
                                Hook::doAction('post_deleted', (int)$hp['id'], $hp);
                            } elseif ($bulkAction === 'publish') {
                                $publishedPayload = array_merge($hp, ['status' => 'published']);
                                Hook::doAction('post_published', (int)$hp['id'], $publishedPayload, $hp, false);
                            } elseif ($bulkAction === 'draft') {
                                Hook::doAction('post_unpublished', (int)$hp['id'], $hp, ['status' => 'draft']);
                            }
                        } catch (\Throwable $e) {
                            error_log("[Dashboard Bulk Hook Error] " . $e->getMessage());
                        }
                    }
                }
            }
        }
    }

    $queryParams = $_GET;
    unset($queryParams['delete_id'], $queryParams['delete_revision_id'], $queryParams['rev_deleted'], $queryParams['toggle_featured_id'], $queryParams['_csrf_token']);
    if ($affectedCount > 0) {
        $queryParams['bulk_ok'] = $affectedCount;
    }
    $qs = !empty($queryParams) ? '?' . http_build_query($queryParams) : '';
    header('Location: /admin/dashboard.php' . $qs);
    exit;
}

// Métricas do Topo (inclui agendadas cujo horário já foi atingido como publicadas)
$nowUtc = gmdate('Y-m-d H:i:s');
$totalPosts = (int)Database::fetchValue("SELECT COUNT(*) FROM posts");
$scheduledPosts = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE (status = 'scheduled' AND published_at > ?) OR (status = 'published' AND published_at > ?)", [$nowUtc, $nowUtc]);
$publishedPosts = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE (status = 'published' AND (published_at IS NULL OR published_at <= ?)) OR (status = 'scheduled' AND published_at <= ?)", [$nowUtc, $nowUtc]);
$draftPosts = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status IN ('draft', 'pending_review')");
$featuredPosts = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE is_featured = 1");
$oldRevisionsCount = (int)Database::fetchValue("SELECT COUNT(*) FROM post_revisions");
$totalViews = (int)Database::fetchValue("SELECT COALESCE(SUM(views), 0) FROM post_stats");

// Carregar Categorias e Autores para os filtros
$categories = Database::fetchAll("SELECT slug, name FROM categories WHERE is_active = 1 ORDER BY name ASC");
$authors = Database::fetchAll("SELECT id, name FROM users WHERE is_active = 1 ORDER BY name ASC");

// Parâmetros de Filtro
$filterStatus = Security::getSafeString($_GET, 'status');
$filterCategory = Security::getSafeString($_GET, 'category');
$filterAuthor = (int)($_GET['author_id'] ?? 0);
$filterSearch = Security::getSafeString($_GET, 'q');
$filterFeatured = !empty($_GET['featured']) ? 1 : 0;
$isOldRevisionsMode = ($filterStatus === 'old_revisions');

$whereClauses = ["1=1"];
$params = [];

if (!$isOldRevisionsMode) {
    if ($filterStatus === 'scheduled') {
        $whereClauses[] = "((p.status = 'scheduled' AND p.published_at > ?) OR (p.status = 'published' AND p.published_at > ?))";
        $params[] = $nowUtc;
        $params[] = $nowUtc;
    } elseif ($filterStatus === 'published') {
        $whereClauses[] = "((p.status = 'published' AND (p.published_at IS NULL OR p.published_at <= ?)) OR (p.status = 'scheduled' AND p.published_at <= ?))";
        $params[] = $nowUtc;
        $params[] = $nowUtc;
    } elseif (!empty($filterStatus)) {
        $whereClauses[] = "p.status = ?";
        $params[] = $filterStatus;
    }
}

if (!empty($filterCategory)) {
    $whereClauses[] = "p.category = ?";
    $params[] = $filterCategory;
}

if ($filterAuthor > 0) {
    if ($isOldRevisionsMode) {
        $whereClauses[] = "(p.user_id = ? OR r.editor_id = ?)";
        $params[] = $filterAuthor;
        $params[] = $filterAuthor;
    } else {
        $whereClauses[] = "p.user_id = ?";
        $params[] = $filterAuthor;
    }
}

if (!empty($filterSearch)) {
    // Busca FULLTEXT booleana de alta performance (InnoDB) com fallback para LIKE
    $driver = $config['database']['driver'] ?? 'mysql';
    $words = array_filter(preg_split('/\s+/', $filterSearch));
    $boolQuery = '';
    foreach ($words as $w) {
        $cleanW = preg_replace('/[+\-><()~*\"@]+/', '', $w);
        if (strlen($cleanW) >= 2) {
            $boolQuery .= "+{$cleanW}* ";
        }
    }
    $boolQuery = trim($boolQuery);

    if ($driver === 'mysql' && !empty($boolQuery)) {
        $whereClauses[] = "MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)";
        $params[] = $boolQuery;
    } else {
        $safeSearch = Security::escapeLike($filterSearch);
        $whereClauses[] = "(p.title LIKE ? OR p.summary LIKE ? OR p.tags LIKE ?)";
        $params[] = '%' . $safeSearch . '%';
        $params[] = '%' . $safeSearch . '%';
        $params[] = '%' . $safeSearch . '%';
    }
}

if ($filterFeatured === 1) {
    $whereClauses[] = "p.is_featured = 1";
}

$whereSql = implode(" AND ", $whereClauses);

// Paginação
$page = min(10000, max(1, (int)($_GET['page'] ?? 1)));
$perPage = 25;

if ($isOldRevisionsMode) {
    $filteredCount = (int)Database::fetchValue(
        "SELECT COUNT(*) FROM post_revisions r JOIN posts p ON p.id = r.post_id WHERE {$whereSql}",
        $params
    );
} else {
    $filteredCount = (int)Database::fetchValue(
        "SELECT COUNT(*) FROM posts p WHERE {$whereSql}",
        $params
    );
}

$totalPages = max(1, (int)ceil($filteredCount / $perPage));
if ($page > $totalPages && $filteredCount > 0) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$queryParams = array_merge($params, [$perPage, $offset]);
$posts = [];
$oldRevisions = [];

if ($isOldRevisionsMode) {
    $querySql = "SELECT r.id, r.post_id, r.editor_id, r.base_version, r.status AS revision_status,
                        r.payload_json, r.created_at,
                        p.user_id AS post_user_id, p.title AS post_title, p.slug AS post_slug,
                        p.category AS post_category, p.featured_image AS post_featured_image,
                        p.version AS post_version, p.status AS post_status,
                        u.name AS editor_name
                 FROM post_revisions r
                 JOIN posts p ON p.id = r.post_id
                 LEFT JOIN users u ON u.id = r.editor_id
                 WHERE {$whereSql}
                 ORDER BY r.id DESC
                 LIMIT ? OFFSET ?";
    $oldRevisions = Database::fetchAll($querySql, $queryParams);
} else {
    $querySql = "SELECT p.id, p.user_id, p.title, p.slug, p.category, p.tags, p.featured_image, p.status, p.is_featured, p.updated_at, p.published_at,
                        u.name as author_name, COALESCE(s.views, 0) as views
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 LEFT JOIN post_stats s ON s.post_id = p.id
                 WHERE {$whereSql}
                 ORDER BY COALESCE(p.published_at, p.updated_at) DESC, p.id DESC
                 LIMIT ? OFFSET ?";
    $posts = Database::fetchAll($querySql, $queryParams);
}

$csrfToken = Security::generateCsrfToken();

$displayTz = new \DateTimeZone($config['app']['display_timezone'] ?? 'America/Sao_Paulo');
$formatDisplayDate = function(?string $dateStr, string $format = 'd/m/Y \à\s H:i') use ($displayTz): string {
    if (empty($dateStr)) return '';
    try {
        $dt = new \DateTime($dateStr, new \DateTimeZone('UTC'));
        $dt->setTimezone($displayTz);
        return $dt->format($format);
    } catch (\Throwable) {
        return date($format, strtotime($dateStr));
    }
};

// Função auxiliar para montar links de paginação e filtros
function buildFilterUrl(array $overrides = []): string {
    $current = $_GET;
    unset($current['delete_id'], $current['delete_revision_id'], $current['rev_deleted'], $current['bulk_ok'], $current['pruned_revs'], $current['toggle_featured_id'], $current['_csrf_token']);
    $merged = array_merge($current, $overrides);
    // Remove chaves vazias
    $cleaned = array_filter($merged, fn($v) => $v !== '' && $v !== null && $v !== 0);
    return '/admin/dashboard.php' . (!empty($cleaned) ? '?' . http_build_query($cleaned) : '');
}

$pageTitle = 'Painel Editorial';
$activePage = 'dashboard';
require __DIR__ . '/header.php';
?>
<style>
    /* Cards de Métricas */
    .metrics-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 1rem;
        margin-bottom: 1.75rem;
    }
    @media (max-width: 1400px) { .metrics-grid { grid-template-columns: repeat(3, 1fr); } }
    @media (max-width: 900px) { .metrics-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 560px) { .metrics-grid { grid-template-columns: 1fr; } }

    .metric-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 1.15rem 1.25rem;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        box-shadow: var(--shadow-sm);
        transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    }
    .metric-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
        border-color: var(--border-strong);
    }
    .metric-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .metric-icon {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-sm);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .metric-label { font-size: 0.76rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em; }
    .metric-value { font-size: 1.75rem; font-weight: 900; color: var(--primary); font-variant-numeric: tabular-nums; line-height: 1.15; }
    .metric-sub { font-size: 0.78rem; color: var(--text-muted); }

    /* Barra de Filtros */
    .filter-bar {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 0.9rem 1.15rem;
        margin-bottom: 1.35rem;
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        align-items: center;
        justify-content: space-between;
        box-shadow: var(--shadow-sm);
    }
    .filter-group {
        display: flex;
        flex-wrap: wrap;
        gap: 0.65rem;
        align-items: center;
        flex: 1;
    }
    .filter-bar .form-input { min-width: 220px; flex: 1; max-width: 320px; }

    .star-featured {
        font-size: 0.75rem;
        padding: 0.2rem 0.55rem;
        border-radius: var(--radius-pill);
        text-decoration: none;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 0.28rem;
        transition: all 0.15s ease;
    }
    .star-active { background: var(--warning-bg); color: var(--warning-text); border: 1px solid rgba(217, 119, 6, 0.25); }
    .star-inactive { background: var(--surface-hover); color: var(--text-muted); border: 1px solid var(--border); }
    .star-inactive:hover { color: var(--warning-text); border-color: rgba(217, 119, 6, 0.35); }

    /* Paginação */
    .pagination {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 1rem 1.25rem;
        background: var(--surface);
        border-top: 1px solid var(--border);
        font-size: 0.85rem;
        color: var(--text-muted);
    }
    .page-links { display: flex; flex-wrap: wrap; gap: 0.35rem; align-items: center; }
    .page-num {
        padding: 0.38rem 0.72rem;
        border: 1px solid var(--border);
        border-radius: var(--radius-sm);
        text-decoration: none;
        color: var(--text);
        font-weight: 600;
        font-size: 0.83rem;
        background: var(--surface);
        transition: background 0.15s, border-color 0.15s;
    }
    .page-num.active { background: var(--primary-accent); color: #fff; border-color: var(--primary-accent); }
    .page-num:hover:not(.active) { background: var(--surface-hover); }
</style>

    <div class="container">
        <!-- Cards de Métricas em Tempo Real -->
        <div class="metrics-grid">
            <div class="metric-card">
                <div class="metric-top">
                    <span class="metric-label">Total de Artigos</span>
                    <span class="metric-icon" style="background: var(--surface-hover); color: var(--primary);"><?= \LightPress\Core\Icon::svg('newspaper', '', 17) ?></span>
                </div>
                <span class="metric-value"><?= number_format($totalPosts, 0, ',', '.') ?></span>
                <span class="metric-sub">Acervo completo no banco</span>
            </div>
            <div class="metric-card">
                <div class="metric-top">
                    <span class="metric-label">Publicadas</span>
                    <span class="metric-icon" style="background: var(--success-bg); color: var(--success-text);"><?= \LightPress\Core\Icon::svg('check', '', 17) ?></span>
                </div>
                <span class="metric-value" style="color: var(--success-text);"><?= number_format($publishedPosts, 0, ',', '.') ?></span>
                <span class="metric-sub">Disponíveis ao público</span>
            </div>
            <div class="metric-card">
                <div class="metric-top">
                    <span class="metric-label">Agendadas</span>
                    <span class="metric-icon" style="background: var(--warning-bg); color: var(--warning-text);"><?= \LightPress\Core\Icon::svg('calendar_today', '', 16) ?></span>
                </div>
                <span class="metric-value" style="color: var(--warning-text);"><?= number_format($scheduledPosts, 0, ',', '.') ?></span>
                <span class="metric-sub">Publicação futura automática</span>
            </div>
            <div class="metric-card">
                <div class="metric-top">
                    <span class="metric-label">Rascunhos / Revisão</span>
                    <span class="metric-icon" style="background: var(--info-bg); color: var(--info-text);"><?= \LightPress\Core\Icon::svg('edit_note', '', 17) ?></span>
                </div>
                <span class="metric-value" style="color: var(--info-text);"><?= number_format($draftPosts, 0, ',', '.') ?></span>
                <span class="metric-sub">Em preparação editorial</span>
            </div>
            <div class="metric-card">
                <div class="metric-top">
                    <span class="metric-label">Visualizações</span>
                    <span class="metric-icon" style="background: var(--primary-light); color: var(--primary-accent);"><?= \LightPress\Core\Icon::svg('trending_up', '', 17) ?></span>
                </div>
                <span class="metric-value" style="color: var(--primary-accent);"><?= number_format($totalViews, 0, ',', '.') ?></span>
                <span class="metric-sub">Leituras reais registradas</span>
            </div>
        </div>

        <div class="page-header">
            <div>
                <h1 class="page-title">Gerenciador de Notícias</h1>
                <p class="page-subtitle">
                    Exibindo <strong class="tabular-nums"><?= number_format($filteredCount, 0, ',', '.') ?></strong>
                    <?php if ($isOldRevisionsMode): ?>
                        <?= $filteredCount === 1 ? 'revisão encontrada' : 'revisões encontradas' ?>
                    <?php else: ?>
                        <?= $filteredCount === 1 ? 'matéria encontrada' : 'matérias encontradas' ?>
                    <?php endif; ?>
                </p>
            </div>
            <a href="/admin/editor.php" class="btn">
                <?= \LightPress\Core\Icon::svg('plus', '', 17) ?>
                Nova Publicação
            </a>
        </div>

        <!-- Abas Rápidas de Status (Pills) -->
        <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; margin-bottom: 1rem;">
            <?php
                $isAllActive = ($filterStatus === '' && !$filterFeatured);
                $pillBase = 'display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.42rem 0.85rem; border-radius: var(--radius-pill); font-size: 0.82rem; font-weight: 700; text-decoration: none; border: 1px solid var(--border); transition: all 0.15s;';
                $pillActive = 'background: var(--primary-accent); color: #fff; border-color: var(--primary-accent);';
                $pillIdle = 'background: var(--surface); color: var(--text-muted);';
            ?>
            <a href="/admin/dashboard.php" style="<?= $pillBase . ($isAllActive ? $pillActive : $pillIdle) ?>">
                Todas <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($totalPosts, 0, ',', '.') ?>)</span>
            </a>
            <a href="<?= buildFilterUrl(['status' => 'published', 'featured' => 0, 'page' => 1]) ?>" style="<?= $pillBase . ($filterStatus === 'published' && !$filterFeatured ? $pillActive : $pillIdle) ?>">
                Publicadas <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($publishedPosts, 0, ',', '.') ?>)</span>
            </a>
            <a href="<?= buildFilterUrl(['status' => 'scheduled', 'featured' => 0, 'page' => 1]) ?>" style="<?= $pillBase . ($filterStatus === 'scheduled' ? $pillActive : $pillIdle) ?>">
                Agendadas <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($scheduledPosts, 0, ',', '.') ?>)</span>
            </a>
            <a href="<?= buildFilterUrl(['status' => 'draft', 'featured' => 0, 'page' => 1]) ?>" style="<?= $pillBase . ($filterStatus === 'draft' ? $pillActive : $pillIdle) ?>">
                Rascunhos <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($draftPosts, 0, ',', '.') ?>)</span>
            </a>
            <a href="<?= buildFilterUrl(['status' => 'pending_review', 'featured' => 0, 'page' => 1]) ?>" style="<?= $pillBase . ($filterStatus === 'pending_review' ? $pillActive : $pillIdle) ?>">
                Em Revisão
            </a>
            <a href="<?= buildFilterUrl(['status' => 'old_revisions', 'featured' => 0, 'page' => 1]) ?>" style="<?= $pillBase . ($isOldRevisionsMode ? $pillActive : $pillIdle) ?>">
                <?= \LightPress\Core\Icon::svg('history', '', 13) ?> Revisões Antigas <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($oldRevisionsCount, 0, ',', '.') ?>)</span>
            </a>
            <a href="<?= buildFilterUrl(['status' => '', 'featured' => 1, 'page' => 1]) ?>" style="<?= $pillBase . ($filterFeatured && !$isOldRevisionsMode ? $pillActive : $pillIdle) ?>">
                <?= \LightPress\Core\Icon::svg('star_filled', '', 12) ?> Destaques <span class="tabular-nums" style="opacity: 0.8;">(<?= number_format($featuredPosts, 0, ',', '.') ?>)</span>
            </a>
        </div>

        <?php if ($isOldRevisionsMode && ($currentUser['role'] ?? '') === Authorization::ROLE_ADMIN): ?>
            <?php
                $cutoff30d = gmdate('Y-m-d H:i:s', time() - (\LightPress\Core\PostService::REVISION_RETENTION_DAYS * 86400));
                $supersededRevsCount = (int)Database::fetchValue("SELECT COUNT(*) FROM post_revisions WHERE status = 'superseded'");
                $histCond = "status IN ('superseded', 'applied') OR base_version < COALESCE((SELECT p.version FROM posts p WHERE p.id = post_revisions.post_id), 0)";
                $historicalRevsCount = (int)Database::fetchValue("SELECT COUNT(*) FROM post_revisions WHERE {$histCond}");
                $older30dRevsCount = (int)Database::fetchValue("SELECT COUNT(*) FROM post_revisions WHERE created_at < ? AND ({$histCond})", [$cutoff30d]);
            ?>
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 0.75rem 1.15rem; margin-bottom: 1rem;">
                <div style="font-size: 0.85rem; color: var(--text-muted);">
                    <strong style="color: var(--primary);">Limpeza rápida:</strong> remove apenas snapshots antigos (os posts publicados e rascunhos ativos não são alterados).
                </div>
                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                    <form method="POST" action="<?= buildFilterUrl([]) ?>" style="display:inline;" data-confirm="Deseja excluir definitivamente todas as <?= number_format($supersededRevsCount, 0, ',', '.') ?> revisões com status 'Substituída' (superseded)? Os posts originais permanecerão intactos." data-confirm-title="Limpar Substituídas" data-confirm-btn="Excluir Substituídas">
                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="prune_revisions_mode" value="superseded">
                        <button type="submit" class="btn btn-secondary btn-sm" <?= $supersededRevsCount === 0 ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                            <?= \LightPress\Core\Icon::svg('trash', '', 14) ?> Excluir Substituídas (<?= number_format($supersededRevsCount, 0, ',', '.') ?>)
                        </button>
                    </form>
                    <form method="POST" action="<?= buildFilterUrl([]) ?>" style="display:inline;" data-confirm="Deseja excluir definitivamente todas as <?= number_format($older30dRevsCount, 0, ',', '.') ?> revisões históricas com mais de 30 dias? Os posts originais e revisões pendentes ativas permanecerão intactos." data-confirm-title="Limpar Histórico (> 30 dias)" data-confirm-btn="Limpar (> 30 dias)">
                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="prune_revisions_mode" value="older_than_30d">
                        <button type="submit" class="btn btn-secondary btn-sm" <?= $older30dRevsCount === 0 ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                            <?= \LightPress\Core\Icon::svg('trash', '', 14) ?> Mais de 30 dias (<?= number_format($older30dRevsCount, 0, ',', '.') ?>)
                        </button>
                    </form>
                    <form method="POST" action="<?= buildFilterUrl([]) ?>" style="display:inline;" data-confirm="Deseja excluir definitivamente todo o histórico aplicado/antigo (<?= number_format($historicalRevsCount, 0, ',', '.') ?> revisões)? Os posts publicados e eventuais rascunhos ativos da versão atual permanecerão intactos." data-confirm-title="Limpar Histórico Completo" data-confirm-btn="Limpar Histórico">
                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="prune_revisions_mode" value="historical">
                        <button type="submit" class="btn btn-danger-soft btn-sm" <?= $historicalRevsCount === 0 ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                            <?= \LightPress\Core\Icon::svg('trash', '', 14) ?> Limpar Histórico Aplicado/Antigo (<?= number_format($historicalRevsCount, 0, ',', '.') ?>)
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <!-- Barra Contextual de Ações em Massa -->
        <form id="bulkActionForm" method="POST" action="<?= buildFilterUrl([]) ?>" style="display: none; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem; background: var(--surface); border: 1px solid var(--primary-accent); border-radius: var(--radius); padding: 0.75rem 1.15rem; margin-bottom: 1rem; box-shadow: var(--shadow-md);">
            <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
            <div id="bulkHiddenIds"></div>
            <div style="display: flex; align-items: center; gap: 0.65rem; font-size: 0.88rem; font-weight: 700; color: var(--primary);">
                <span class="badge" style="background: var(--primary-light); color: var(--primary-accent);" id="bulkSelectedCount">0 selecionadas</span>
                <span>Ações em massa:</span>
            </div>
            <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                <?php if ($isOldRevisionsMode): ?>
                    <button type="button" onclick="confirmBulkDelete('delete_revisions')" class="btn btn-danger-soft btn-sm">
                        <?= \LightPress\Core\Icon::svg('trash', '', 14) ?> Excluir Revisões
                    </button>
                <?php else: ?>
                    <?php if (Authorization::can($currentUser, Authorization::ACTION_PUBLISH_POST)): ?>
                        <button type="submit" name="bulk_action" value="publish" class="btn btn-sm">Publicar</button>
                    <?php endif; ?>
                    <button type="submit" name="bulk_action" value="draft" class="btn btn-secondary btn-sm">Mover p/ Rascunho</button>
                    <div style="display: inline-flex; align-items: center; gap: 0.35rem;">
                        <select name="bulk_category" class="form-select" style="padding: 0.35rem 0.6rem; font-size: 0.8rem;">
                            <option value="">Alterar categoria...</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= Security::e($cat['slug']) ?>"><?= Security::e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" name="bulk_action" value="category" class="btn btn-secondary btn-sm">Aplicar</button>
                    </div>
                    <button type="button" onclick="confirmBulkDelete('delete')" class="btn btn-danger-soft btn-sm">
                        <?= \LightPress\Core\Icon::svg('trash', '', 14) ?> Excluir
                    </button>
                <?php endif; ?>
            </div>
        </form>

        <!-- Barra de Filtros e Busca -->
        <form method="GET" action="/admin/dashboard.php" class="filter-bar">
            <div class="filter-group">
                <input type="text" name="q" value="<?= Security::e($filterSearch) ?>" placeholder="Buscar por título, resumo ou tag... (Ctrl+K)" class="form-input">

                <select name="status" class="form-select">
                    <option value="">Todos os Status</option>
                    <option value="published" <?= $filterStatus === 'published' ? 'selected' : '' ?>>Publicados</option>
                    <option value="scheduled" <?= $filterStatus === 'scheduled' ? 'selected' : '' ?>>Agendados</option>
                    <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Rascunhos</option>
                    <option value="pending_review" <?= $filterStatus === 'pending_review' ? 'selected' : '' ?>>Em Revisão</option>
                    <option value="archived" <?= $filterStatus === 'archived' ? 'selected' : '' ?>>Arquivados</option>
                    <option value="old_revisions" <?= $filterStatus === 'old_revisions' ? 'selected' : '' ?>>Revisões Antigas</option>
                </select>

                <select name="category" class="form-select">
                    <option value="">Todas as Categorias</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= Security::e($cat['slug']) ?>" <?= $filterCategory === $cat['slug'] ? 'selected' : '' ?>>
                            <?= Security::e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if (in_array($currentUser['role'], ['admin', 'editor'], true)): ?>
                    <select name="author_id" class="form-select">
                        <option value="">Todos os Autores</option>
                        <?php foreach ($authors as $auth): ?>
                            <option value="<?= (int)$auth['id'] ?>" <?= $filterAuthor === (int)$auth['id'] ? 'selected' : '' ?>>
                                <?= Security::e($auth['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <label style="display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.85rem; font-weight: 600; cursor: pointer; white-space: nowrap;">
                    <input type="checkbox" name="featured" value="1" <?= $filterFeatured ? 'checked' : '' ?>>
                    Apenas Destaques
                </label>
            </div>

            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-sm">
                    <?= \LightPress\Core\Icon::svg('search', '', 14) ?>
                    Filtrar
                </button>
                <?php if (!empty($filterStatus) || !empty($filterCategory) || !empty($filterAuthor) || !empty($filterSearch) || !empty($filterFeatured)): ?>
                    <a href="/admin/dashboard.php" class="btn btn-secondary btn-sm" title="Limpar todos os filtros">Limpar</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Tabela de Publicações -->
        <div class="table-card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 38px; text-align: center;">
                                <input type="checkbox" id="bulkSelectAll" title="Selecionar todas" style="cursor: pointer;">
                            </th>
                            <?php if ($isOldRevisionsMode): ?>
                                <th style="width: 40%;">Revisão / Snapshot</th>
                                <th>Editor</th>
                                <th>Categoria</th>
                                <th>Status da Revisão</th>
                                <th style="text-align: right;">Versão</th>
                                <th>Data</th>
                                <th style="text-align: right;">Ações</th>
                            <?php else: ?>
                                <th style="width: 40%;">Título / Manchete</th>
                                <th>Autor</th>
                                <th>Categoria</th>
                                <th>Status</th>
                                <th style="text-align: right;">Views</th>
                                <th>Data</th>
                                <th style="text-align: right;">Ações</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($isOldRevisionsMode): ?>
                            <?php if (empty($oldRevisions)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 3rem;">
                                        Nenhuma revisão encontrada com os filtros selecionados.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($oldRevisions as $rev): ?>
                                    <?php
                                        $snap = json_decode((string)($rev['payload_json'] ?? ''), true);
                                        if (!is_array($snap)) {
                                            $snap = [];
                                        }
                                        $snapTitle = trim((string)($snap['title'] ?? '')) ?: (string)$rev['post_title'];
                                        $snapCat = trim((string)($snap['category'] ?? '')) ?: (string)$rev['post_category'];
                                        $snapImg = trim((string)($snap['featured_image'] ?? '')) ?: (string)($rev['post_featured_image'] ?? '');
                                        $revBaseVer = (int)$rev['base_version'];
                                        $postCurVer = (int)$rev['post_version'];
                                        $revStatus = (string)$rev['revision_status'];
                                        $revBadgeClass = match ($revStatus) {
                                            'applied' => 'status-published',
                                            'pending_review' => 'status-pending_review',
                                            'draft' => 'status-draft',
                                            default => 'status-archived',
                                        };
                                        $revStatusLabel = match ($revStatus) {
                                            'superseded' => 'Substituída',
                                            'applied' => $revBaseVer < $postCurVer ? 'Aplicada (Histórica)' : 'Aplicada (Atual)',
                                            'draft' => $revBaseVer < $postCurVer ? 'Rascunho (Antigo)' : 'Rascunho',
                                            'pending_review' => $revBaseVer < $postCurVer ? 'Em Revisão (Antiga)' : 'Em Revisão',
                                            default => $revStatus,
                                        };
                                        $canDeleteRev = Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, [
                                            'id' => $rev['post_id'],
                                            'user_id' => $rev['post_user_id'],
                                        ]);
                                    ?>
                                    <tr>
                                        <td style="text-align: center;">
                                            <input type="checkbox" class="js-bulk-cb" value="<?= (int)$rev['id'] ?>" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 0.9rem;">
                                                <a href="/admin/preview.php?id=<?= (int)$rev['post_id'] ?>&revision_id=<?= (int)$rev['id'] ?>" target="_blank" style="flex-shrink: 0; display: block;" title="Visualizar snapshot da revisão">
                                                    <?php if (!empty($snapImg)): ?>
                                                        <img src="<?= Security::e(ImageProcessor::toThumbUrl($snapImg, 'avif')) ?>"
                                                             alt=""
                                                             loading="lazy"
                                                             style="width: 76px; height: 48px; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--border); display: block; background: var(--surface-hover);">
                                                    <?php else: ?>
                                                        <div style="width: 76px; height: 48px; border-radius: var(--radius-sm); border: 1px dashed var(--border-strong); background: var(--surface-subtle); display: flex; align-items: center; justify-content: center; color: var(--text-muted);">
                                                            <?= \LightPress\Core\Icon::svg('image', '', 18) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </a>

                                                <div style="flex-grow: 1; min-width: 0;">
                                                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.45rem;">
                                                        <a href="/admin/preview.php?id=<?= (int)$rev['post_id'] ?>&revision_id=<?= (int)$rev['id'] ?>" target="_blank" style="color: var(--primary); text-decoration: none; font-weight: 700; font-size: 0.94rem; line-height: 1.35;">
                                                            <?= Security::e($snapTitle) ?>
                                                        </a>
                                                    </div>
                                                    <div style="font-size: 0.77rem; color: var(--text-muted); margin-top: 0.25rem;">
                                                        Revisão <strong>#<?= (int)$rev['id'] ?></strong> &bull; Matéria <strong>#<?= (int)$rev['post_id'] ?></strong> &bull; <code>/<?= Security::e($rev['post_slug']) ?>/</code>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="font-weight: 600; font-size: 0.86rem;"><?= Security::e($rev['editor_name'] ?? 'Desconhecido') ?></span>
                                        </td>
                                        <td>
                                            <span class="badge" style="background: var(--primary-light); color: var(--primary-accent);">
                                                <?= Security::e($snapCat) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= Security::e($revBadgeClass) ?>">
                                                <?= Security::e($revStatusLabel) ?>
                                            </span>
                                        </td>
                                        <td class="tabular-nums" style="text-align: right; font-weight: 700; color: var(--primary); white-space: nowrap;">
                                            v.<?= $revBaseVer ?>
                                            <div style="font-size: 0.72rem; font-weight: 500; color: var(--text-muted);">atual v.<?= $postCurVer ?></div>
                                        </td>
                                        <td class="tabular-nums" style="font-size: 0.8rem; color: var(--text-muted); white-space: nowrap;">
                                            <?= $formatDisplayDate($rev['created_at']) ?>
                                        </td>
                                        <td style="text-align: right; white-space: nowrap;">
                                            <div style="display: inline-flex; align-items: center; gap: 0.35rem;">
                                                <a href="/admin/preview.php?id=<?= (int)$rev['post_id'] ?>&revision_id=<?= (int)$rev['id'] ?>" target="_blank" class="btn btn-secondary btn-sm btn-icon" title="Visualizar snapshot da revisão" aria-label="Visualizar snapshot da revisão">
                                                    <?= \LightPress\Core\Icon::svg('eye', '', 14) ?>
                                                </a>

                                                <a href="/admin/revisions.php?post_id=<?= (int)$rev['post_id'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Ver histórico da matéria" aria-label="Ver histórico da matéria">
                                                    <?= \LightPress\Core\Icon::svg('history', '', 14) ?>
                                                </a>

                                                <a href="/admin/editor.php?id=<?= (int)$rev['post_id'] ?>" class="btn btn-sm btn-icon" style="background: var(--warning-bg); color: var(--warning-text);" title="Editar matéria atual" aria-label="Editar matéria atual">
                                                    <?= \LightPress\Core\Icon::svg('edit', '', 14) ?>
                                                </a>

                                                <?php if ($canDeleteRev): ?>
                                                    <form method="POST" action="<?= buildFilterUrl([]) ?>" style="display:inline;" data-confirm="Tem certeza que deseja excluir definitivamente esta revisão? A matéria principal não será alterada." data-confirm-title="Excluir Revisão" data-confirm-btn="Excluir Revisão">
                                                        <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                        <input type="hidden" name="delete_revision_id" value="<?= (int)$rev['id'] ?>">
                                                        <button type="submit" class="btn btn-danger-soft btn-sm btn-icon" title="Excluir Revisão Definitivamente">
                                                            <?= \LightPress\Core\Icon::svg('trash', '', 14) ?>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        <?php elseif (empty($posts)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 3rem;">
                                    Nenhuma publicação encontrada com os filtros selecionados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($posts as $p): ?>
                                <tr>
                                    <td style="text-align: center;">
                                        <input type="checkbox" class="js-bulk-cb" value="<?= (int)$p['id'] ?>" style="cursor: pointer;">
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 0.9rem;">
                                            <a href="/admin/editor.php?id=<?= (int)$p['id'] ?>" style="flex-shrink: 0; display: block;" title="Editar publicação">
                                                <?php if (!empty($p['featured_image'])): ?>
                                                    <img src="<?= Security::e(ImageProcessor::toThumbUrl($p['featured_image'], 'avif')) ?>"
                                                         alt=""
                                                         loading="lazy"
                                                         style="width: 76px; height: 48px; object-fit: cover; border-radius: var(--radius-sm); border: 1px solid var(--border); display: block; background: var(--surface-hover);">
                                                <?php else: ?>
                                                    <div style="width: 76px; height: 48px; border-radius: var(--radius-sm); border: 1px dashed var(--border-strong); background: var(--surface-subtle); display: flex; align-items: center; justify-content: center; color: var(--text-muted);">
                                                        <?= \LightPress\Core\Icon::svg('image', '', 18) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </a>

                                            <div style="flex-grow: 1; min-width: 0;">
                                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.45rem;">
                                                    <a href="/admin/editor.php?id=<?= (int)$p['id'] ?>" style="color: var(--primary); text-decoration: none; font-weight: 700; font-size: 0.94rem; line-height: 1.35;">
                                                        <?= Security::e($p['title']) ?>
                                                    </a>

                                                    <?php if (Authorization::can($currentUser, Authorization::ACTION_SET_FEATURED)): ?>
                                                        <form method="POST" action="<?= buildFilterUrl([]) ?>" class="js-toggle-featured" style="display:inline;">
                                                            <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                            <input type="hidden" name="toggle_featured_id" value="<?= (int)$p['id'] ?>">
                                                            <button type="submit" class="star-featured <?= !empty($p['is_featured']) ? 'star-active' : 'star-inactive' ?>" style="cursor:pointer;" title="Clique para alternar presença no Hero Quad Grid da Home">
                                                                <?= !empty($p['is_featured']) ? \LightPress\Core\Icon::svg('star_filled', '', 12) . ' Destaque' : \LightPress\Core\Icon::svg('star', '', 12) . ' Destacar' ?>
                                                            </button>
                                                        </form>
                                                    <?php elseif (!empty($p['is_featured'])): ?>
                                                        <span class="star-featured star-active"><?= \LightPress\Core\Icon::svg('star_filled', '', 12) ?> Destaque</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div style="font-size: 0.77rem; color: var(--text-muted); margin-top: 0.25rem;">
                                                    <code>/<?= Security::e($p['slug']) ?>/</code>
                                                </div>

                                                <?php if (!empty($p['tags'])): ?>
                                                    <div style="display: flex; flex-wrap: wrap; gap: 0.3rem; margin-top: 0.3rem;">
                                                        <?php foreach (array_slice(array_map('trim', explode(',', $p['tags'])), 0, 4) as $tg): ?>
                                                            <?php if (!empty($tg)): ?>
                                                                <span style="font-size: 0.7rem; font-weight: 600; background: var(--primary-light); color: var(--primary-accent); padding: 0.1rem 0.45rem; border-radius: 4px;">
                                                                    #<?= Security::e($tg) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span style="font-weight: 600; font-size: 0.86rem;"><?= Security::e($p['author_name']) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge" style="background: var(--primary-light); color: var(--primary-accent);">
                                            <?= Security::e($p['category']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                            $pubTime = !empty($p['published_at']) ? strtotime($p['published_at']) : 0;
                                            $isSched = ($pubTime > time()) && ($p['status'] === 'scheduled' || $p['status'] === 'published');
                                            $isPub = ($p['status'] === 'published') || ($pubTime > 0 && $pubTime <= time() && $p['status'] === 'scheduled');
                                        ?>
                                        <?php if ($isSched): ?>
                                            <span class="status-badge status-scheduled" title="Agendado para <?= $formatDisplayDate($p['published_at']) ?>">
                                                <?= \LightPress\Core\Icon::svg('schedule', '', 12) ?>
                                                Agendado (<?= $formatDisplayDate($p['published_at'], 'd/m H:i') ?>)
                                            </span>
                                        <?php elseif ($isPub): ?>
                                            <span class="status-badge status-published">Publicado</span>
                                        <?php else: ?>
                                            <span class="status-badge status-<?= Security::e($p['status']) ?>">
                                                <?= match($p['status']) {
                                                    'draft' => 'Rascunho',
                                                    'pending_review' => 'Em Revisão',
                                                    'archived' => 'Arquivado',
                                                    default => $p['status']
                                                } ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="tabular-nums" style="text-align: right; font-weight: 800; color: var(--primary);">
                                        <?= number_format((int)$p['views'], 0, ',', '.') ?>
                                    </td>
                                    <td class="tabular-nums" style="font-size: 0.8rem; color: var(--text-muted); white-space: nowrap;">
                                        <?= $formatDisplayDate($p['published_at'] ?? $p['updated_at']) ?>
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <div style="display: inline-flex; align-items: center; gap: 0.35rem;">
                                            <a href="/admin/editor.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-icon" style="background: var(--warning-bg); color: var(--warning-text);" title="Editar publicação" aria-label="Editar publicação">
                                                <?= \LightPress\Core\Icon::svg('edit', '', 14) ?>
                                            </a>

                                            <button type="button"
                                                    class="btn btn-secondary btn-sm btn-icon"
                                                    onclick="LPAdmin.copyText(window.location.origin + '/<?= Security::e($p['slug']) ?>/', 'URL da matéria copiada!')"
                                                    title="Copiar URL completa"
                                                    aria-label="Copiar URL completa">
                                                <?= \LightPress\Core\Icon::svg('copy', '', 14) ?>
                                            </button>

                                            <?php if ($isPub): ?>
                                                <a href="/<?= Security::e($p['slug']) ?>/" target="_blank" class="btn btn-secondary btn-sm btn-icon" title="Ver publicação no site" aria-label="Ver publicação no site">
                                                    <?= \LightPress\Core\Icon::svg('open_in_new', '', 14) ?>
                                                </a>
                                            <?php endif; ?>

                                            <?php
                                            $canDelete = Authorization::can($currentUser, Authorization::ACTION_DELETE_POST, $p);
                                            if ($canDelete):
                                            ?>
                                                <form method="POST" action="<?= buildFilterUrl([]) ?>" style="display:inline;" data-confirm="Tem certeza que deseja excluir esta publicação? Essa ação removerá o artigo e seu cache." data-confirm-title="Excluir Publicação" data-confirm-btn="Excluir">
                                                    <input type="hidden" name="_csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                    <input type="hidden" name="delete_id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-danger-soft btn-sm btn-icon" title="Excluir Artigo">
                                                        <?= \LightPress\Core\Icon::svg('trash', '', 14) ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Rodapé com Paginação -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <div>
                        Página <strong class="tabular-nums"><?= $page ?></strong> de <strong class="tabular-nums"><?= $totalPages ?></strong>
                    </div>
                    <div class="page-links">
                        <?php if ($page > 1): ?>
                            <a href="<?= buildFilterUrl(['page' => $page - 1]) ?>" class="page-num">&larr; Anterior</a>
                        <?php endif; ?>

                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        if ($startPage > 1) {
                            echo '<a href="' . buildFilterUrl(['page' => 1]) . '" class="page-num">1</a>';
                            if ($startPage > 2) echo '<span style="padding: 0.35rem;">...</span>';
                        }
                        for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
                            <a href="<?= buildFilterUrl(['page' => $i]) ?>" class="page-num <?= $i === $page ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                        <?php
                        if ($endPage < $totalPages) {
                            if ($endPage < $totalPages - 1) echo '<span style="padding: 0.35rem;">...</span>';
                            echo '<a href="' . buildFilterUrl(['page' => $totalPages]) . '" class="page-num">' . $totalPages . '</a>';
                        }
                        ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= buildFilterUrl(['page' => $page + 1]) ?>" class="page-num">Próxima &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form.classList || !form.classList.contains('js-toggle-featured')) return;
            e.preventDefault();
            var btn = form.querySelector('button[type="submit"]');
            if (btn) btn.disabled = true;

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.success && btn) {
                    var active = !!data.is_featured;
                    btn.className = 'star-featured ' + (active ? 'star-active' : 'star-inactive');
                    btn.innerHTML = active
                        ? '<?= \LightPress\Core\Icon::svg('star_filled', '', 12) ?> Destaque'
                        : '<?= \LightPress\Core\Icon::svg('star', '', 12) ?> Destacar';
                    if (window.LPAdmin) {
                        window.LPAdmin.toast(active ? 'Matéria adicionada aos destaques da Home.' : 'Matéria removida dos destaques.', 'success');
                    }
                } else {
                    form.submit();
                }
            })
            .catch(function () {
                form.classList.remove('js-toggle-featured');
                form.submit();
            })
            .finally(function () {
                if (btn) btn.disabled = false;
            });
        });

        // Ações em Massa (Checkboxes)
        (function () {
            var selectAll = document.getElementById('bulkSelectAll');
            var bulkForm = document.getElementById('bulkActionForm');
            var countBadge = document.getElementById('bulkSelectedCount');
            var hiddenBox = document.getElementById('bulkHiddenIds');

            function syncBulkBar() {
                var checked = Array.prototype.slice.call(document.querySelectorAll('.js-bulk-cb:checked'));
                if (!bulkForm) return;
                if (checked.length > 0) {
                    bulkForm.style.display = 'flex';
                    countBadge.textContent = checked.length + (checked.length === 1 ? ' selecionada' : ' selecionadas');
                    hiddenBox.innerHTML = '';
                    checked.forEach(function (cb) {
                        var inp = document.createElement('input');
                        inp.type = 'hidden';
                        inp.name = 'post_ids[]';
                        inp.value = cb.value;
                        hiddenBox.appendChild(inp);
                    });
                } else {
                    bulkForm.style.display = 'none';
                    hiddenBox.innerHTML = '';
                }
            }

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    document.querySelectorAll('.js-bulk-cb').forEach(function (cb) {
                        cb.checked = selectAll.checked;
                    });
                    syncBulkBar();
                });
            }

            document.addEventListener('change', function (e) {
                if (e.target && e.target.classList && e.target.classList.contains('js-bulk-cb')) {
                    syncBulkBar();
                }
            });

            window.confirmBulkDelete = function (mode) {
                var count = document.querySelectorAll('.js-bulk-cb:checked').length;
                if (count === 0) return;
                var actionValue = (mode === 'delete_revisions') ? 'delete_revisions' : 'delete';
                var confirmMsg = (actionValue === 'delete_revisions')
                    ? 'Deseja realmente excluir definitivamente as ' + count + ' revisões selecionadas? As matérias originais permanecerão intactas.'
                    : 'Deseja realmente excluir as ' + count + ' publicações selecionadas? Esta ação é irreversível.';
                var confirmTitle = (actionValue === 'delete_revisions') ? 'Excluir Revisões em Massa' : 'Exclusão em Massa';
                var doSubmit = function () {
                    var act = document.createElement('input');
                    act.type = 'hidden';
                    act.name = 'bulk_action';
                    act.value = actionValue;
                    bulkForm.appendChild(act);
                    bulkForm.submit();
                };
                if (window.LPAdmin) {
                    window.LPAdmin.confirm(
                        confirmMsg,
                        doSubmit,
                        { title: confirmTitle, confirmText: 'Excluir Selecionadas', danger: true }
                    );
                } else if (confirm(confirmMsg)) {
                    doSubmit();
                }
            };

            <?php if (isset($_GET['pruned_revs'])): ?>
                document.addEventListener('DOMContentLoaded', function () {
                    if (window.LPAdmin) {
                        <?php $prunedRes = (int)$_GET['pruned_revs']; ?>
                        window.LPAdmin.toast('<?= $prunedRes > 0 ? "Limpeza concluída: {$prunedRes} revisão(ões) removida(s) sem alterar os posts." : "Nenhuma revisão antiga elegível encontrada para remoção." ?>', '<?= $prunedRes > 0 ? 'success' : 'info' ?>');
                    }
                });
            <?php elseif (!empty($_GET['rev_deleted'])): ?>
                document.addEventListener('DOMContentLoaded', function () {
                    if (window.LPAdmin) {
                        window.LPAdmin.toast('Revisão excluída definitivamente! A matéria original foi preservada.', 'success');
                    }
                });
            <?php elseif (!empty($_GET['bulk_ok'])): ?>
                document.addEventListener('DOMContentLoaded', function () {
                    if (window.LPAdmin) {
                        window.LPAdmin.toast('Ação em massa aplicada em <?= (int)$_GET['bulk_ok'] ?> <?= $isOldRevisionsMode ? 'revisão(ões)' : 'matéria(s)' ?>.', 'success');
                    }
                });
            <?php endif; ?>
        })();
    </script>
<?php require __DIR__ . '/footer.php'; ?>
