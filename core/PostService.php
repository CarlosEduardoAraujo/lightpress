<?php
declare(strict_types=1);

namespace LightPress\Core;

use RuntimeException;

/**
 * Serviço Editorial e Gestor de Ciclo de Vida de Publicações
 * 
 * Gerencia a criação atômica de artigos, isolamento de estatísticas (`post_stats`),
 * histórico de revisões (`post_revisions`), detecção de conflitos de gravação (HTTP 409)
 * e acionamento de jobs de purga de cache.
 */
class PostService
{
    public const RESERVED_SLUGS = [
        'admin', 'api', 'uploads', 'assets', 'storage', 'busca', 'feed',
        'feed.xml', 'sitemap', 'sitemap.xml', 'sitemap-main.xml', 'page', 'categoria', 'tag', 'noticia', 'blog', 'autor'
    ];

    /**
     * Limite máximo de páginas enumeradas por listagem na purga imediata de cache HTTP (FastCGI/Cloudflare).
     * Cobre as primeiras 5 páginas (até 60 matérias por listagem); páginas posteriores
     * têm seu cache atualizado pela expiração natural do TTL (300s).
     */
    public const MAX_PAGINATION_PURGE_PAGES = 5;

    private CacheManager $cacheManager;

    public function __construct(?CacheManager $cacheManager = null)
    {
        $this->cacheManager = $cacheManager ?? new CacheManager();
        if (PHP_SAPI === 'cli') {
            $this->ensureScheduledEnumSupported();
        }
    }

    private static bool $enumChecked = false;

    /**
     * Garante que as colunas ENUM suportam 'scheduled', 'pending_review' e 'superseded'.
     * Auto-migra instantaneamente caso o banco de produção (MySQL ou SQLite) esteja com schema legado.
     */
    private function ensureScheduledEnumSupported(): void
    {
        if (self::$enumChecked) {
            return;
        }

        try {
            $driver = Database::getDriver();
            if ($driver === 'mysql') {
                $col = Database::fetchOne("SHOW COLUMNS FROM posts LIKE 'status'");
                if ($col && !empty($col['Type']) && !str_contains($col['Type'], "'scheduled'")) {
                    if (Database::getConnection()->inTransaction()) {
                        throw new RuntimeException('Migre posts antes de iniciar a transação editorial.');
                    }
                    Database::getConnection()->exec(
                        "ALTER TABLE posts MODIFY COLUMN status ENUM('draft', 'pending_review', 'scheduled', 'published', 'archived') NOT NULL DEFAULT 'draft'"
                    );
                }
            }

            Schema::ensureRevisionsSchema(Database::getConnection(), $driver);
            Schema::ensureDiscoverSeoSchema(Database::getConnection(), $driver);
            self::$enumChecked = true;
        } catch (\Throwable $e) {
            throw $e;
        }
    }

    /**
     * Promove automaticamente matérias agendadas cujo horário de publicação foi atingido
     * e dispara a invalidação de cache em disco e na borda Cloudflare.
     */
    public static function promoteScheduledPosts(bool $force = false): int
    {
        $nowUtc = gmdate('Y-m-d H:i:s');
        try {
            if (!$force) {
                if (ObjectCache::get('scheduled_promote_checked', 'posts') !== false) {
                    return 0;
                }
            }

            // Verificação prévia leve sem transação para evitar locks desnecessários sob alta concorrência
            $hasDue = (int)Database::fetchValue(
                "SELECT 1 FROM posts WHERE status = 'scheduled' AND published_at <= ? LIMIT 1",
                [$nowUtc]
            );
            if ($hasDue === 0) {
                if (!$force) {
                    ObjectCache::set('scheduled_promote_checked', 1, 'posts', 60);
                }
                return 0;
            }

            // Transação atômica com FOR UPDATE para bloquear e promover exclusivamente os artigos vencidos
            // evitando qualquer duplicidade em acessos concorrentes ou crons simultâneos
            $cacheManager = new CacheManager();
            $promotedJobs = [];

            $duePosts = Database::transaction(function (\PDO $pdo) use ($nowUtc, $cacheManager, &$promotedJobs): array {
                $posts = Database::fetchAll(
                    "SELECT id, slug, title, summary, category, tags, featured_image, content_html, published_at
                     FROM posts 
                     WHERE status = 'scheduled' AND published_at <= ?" . (Database::getDriver() === 'mysql' ? ' FOR UPDATE' : ''),
                    [$nowUtc]
                );

                if (empty($posts)) {
                    return [];
                }

                $ids = array_column($posts, 'id');
                $inClause = implode(',', array_map('intval', $ids));
                Database::query("UPDATE posts SET status = 'published' WHERE id IN ({$inClause})");

                $totalPublished = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= CURRENT_TIMESTAMP");
                $maxParts = max(1, (int)ceil($totalPublished / 5000));

                // Registra os jobs de purga de forma estritamente atômica dentro da mesma transação
                foreach ($posts as $p) {
                    $affectedUrls = self::buildPostPurgeUrls($p, null, $maxParts);
                    $jobId = $cacheManager->recordPurgeJob((int)$p['id'], 'promote_scheduled', $affectedUrls);
                    $promotedJobs[] = [
                        'post' => $p,
                        'jobId' => $jobId,
                        'affectedUrls' => $affectedUrls,
                    ];
                }

                return $posts;
            });

            if (empty($duePosts)) {
                return 0;
            }

            foreach ($duePosts as $p) {
                if (!empty($p['slug'])) {
                    ObjectCache::delete("post_slug:{$p['slug']}", 'post_items');
                }
            }
            ObjectCache::flushGroup('posts');

            // Executa a purga física do cache estritamente após o commit da transação
            foreach ($promotedJobs as $item) {
                $p = $item['post'];
                $jobId = $item['jobId'];
                $affectedUrls = $item['affectedUrls'];

                $purgeOk = true;
                try {
                    $purgeResults = $cacheManager->purgeUrls($affectedUrls);
                    $purgeOk = empty($purgeResults) || !in_array(false, $purgeResults, true);
                    if ($jobId > 0 && $purgeOk) {
                        $cacheManager->completePurgeJob($jobId);
                    } elseif (!$purgeOk) {
                        $failedUrls = array_keys(array_filter($purgeResults, static fn(bool $ok): bool => !$ok));
                        error_log(sprintf(
                            '[WebSub Warning] Purga de cache incompleta ao promover post #%d (%s). Ping WebSub mantido; URLs com falha: %s',
                            (int)$p['id'],
                            (string)($p['slug'] ?? ''),
                            implode(', ', $failedUrls)
                        ));
                    }
                } catch (\Throwable $e) {
                    $purgeOk = false;
                    error_log("[PostService Cache Purge Error] promoteScheduledPosts: " . $e->getMessage());
                    error_log(sprintf(
                        '[WebSub Warning] Exceção na purga de cache ao promover post #%d. Ping WebSub mantido.',
                        (int)$p['id']
                    ));
                }

                // Disparo de hook para plugins (ex: Webhook Sender) quando a matéria agendada atinge o horário e é publicada
                try {
                    Hook::doAction('post_published', (int)$p['id'], $p, ['status' => 'scheduled'], true);
                } catch (\Throwable $e) {
                    error_log("[PostService Hook Error] post_published on promote: " . $e->getMessage());
                }
            }

            return count($duePosts);
        } catch (\Throwable $e) {
            error_log("[PostService] Falha ao auto-promover agendados: " . $e->getMessage());
            return 0;
        }
    }


    /**
     * Retorna o slug da categoria padrão configurada para o site (multi-site safe).
     * Fallback para 'geral' quando não configurada.
     */
    public static function getDefaultCategory(): string
    {
        try {
            $raw = trim((string)Settings::get('default_category', 'geral'));
            $slug = Security::slugify($raw);
            return $slug !== '' ? $slug : 'geral';
        } catch (\Throwable) {
            return 'geral';
        }
    }

    /**
     * Cria um novo artigo em modo rascunho (draft) com integridade transacional.
     * Insere concorrentemente a linha correspondente em `post_stats` com zero visualizações.
     *
     * @param array{
     *   title: string,
     *   slug?: string,
     *   summary?: string,
     *   category?: string,
     *   tags?: string,
     *   featured_image?: ?string,
     *   featured_media_id?: ?string,
     *   content_html?: ?string,
     *   content_json?: string|array<mixed>,
     *   seo_title?: ?string,
     *   seo_description?: ?string,
     *   focus_keyword?: ?string,
     *   discover_title?: ?string,
     *   key_takeaways?: string|array<mixed>|null
     * } $data
     * @param int $userId ID do autor
     * @param int|null $createdRevId ID da revisão inicial criada (retorno por referência)
     * @return int ID do artigo criado
     */
    public function createPost(array $data, int $userId, ?int &$createdRevId = null): int
    {
        $this->ensureScheduledEnumSupported();
        $title = trim($data['title']);
        if (empty($title)) {
            throw new RuntimeException("O título da publicação é obrigatório.", 400);
        }

        $baseSlug = !empty($data['slug']) ? Security::slugify($data['slug']) : Security::slugify($title);
        $slug = $this->resolveUniqueSlug($baseSlug);
        $summary = $data['summary'] ?? null;
        $category = !empty($data['category']) ? Security::slugify($data['category']) : self::getDefaultCategory();
        $tags = $data['tags'] ?? null;
        $featuredImage = $data['featured_image'] ?? null;
        $featuredMediaId = $data['featured_media_id'] ?? null;
        if (empty($featuredMediaId) && !empty($featuredImage)) {
            $parsedImg = parse_url((string)$featuredImage, PHP_URL_PATH);
            $cleanImg = ltrim(is_string($parsedImg) ? $parsedImg : (string)$featuredImage, '/');
            try {
                $featuredMediaId = Database::fetchValue(
                    "SELECT media_id FROM media_variants WHERE url_path = ? LIMIT 1",
                    [$cleanImg]
                ) ?: null;
            } catch (\Throwable) {}
        }

        if (!empty($data['content_html'])) {
            $contentHtml = BlockCompiler::sanitizeHtml($data['content_html']);
            $rawContentJson = $data['content_json'] ?? null;
            $contentJson = !empty($rawContentJson) && $rawContentJson !== '[]'
                ? (is_array($rawContentJson) ? (json_encode($rawContentJson) ?: '[]') : (string)$rawContentJson)
                : BlockCompiler::htmlToBlocks($contentHtml);
        } else {
            $rawContentJson = $data['content_json'] ?? '[]';
            $contentJson = is_array($rawContentJson)
                ? (json_encode($rawContentJson) ?: '[]')
                : (string)$rawContentJson;
            $contentHtml = BlockCompiler::compile($contentJson);
        }

        $seoTitle = $data['seo_title'] ?? null;
        $seoDesc = $data['seo_description'] ?? null;
        $focusKw = $data['focus_keyword'] ?? null;
        $discoverTitle = isset($data['discover_title']) ? (trim((string)$data['discover_title']) ?: null) : null;
        $keyTakeaways = self::normalizeKeyTakeaways($data['key_takeaways'] ?? null);

        return Database::transaction(function (\PDO $pdo) use (
            $userId, $slug, $title, $summary, $category, $tags, $featuredImage, $featuredMediaId,
            $contentJson, $contentHtml, $seoTitle, $seoDesc, $focusKw, $discoverTitle, $keyTakeaways, &$createdRevId
        ): int {
            // 1. Inserir artigo em posts
            Database::query(
                "INSERT INTO posts (
                    user_id, slug, title, summary, category, tags, featured_image, featured_media_id,
                    content_json, content_html, status, is_featured, version,
                    seo_title, seo_description, focus_keyword, discover_title, key_takeaways, published_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, 'draft', 0, 1,
                    ?, ?, ?, ?, ?, NULL, CURRENT_TIMESTAMP
                )",
                [
                    $userId, $slug, $title, $summary, $category, $tags, $featuredImage, $featuredMediaId,
                    $contentJson, $contentHtml,
                    $seoTitle, $seoDesc, $focusKw, $discoverTitle, $keyTakeaways
                ]
            );

            $postId = (int)Database::lastInsertId();

            // 2. Inicializar post_stats na mesma transação
            Database::query(
                "INSERT INTO post_stats (post_id, views) VALUES (?, 0)",
                [$postId]
            );

            // 3. Gravar snapshot inicial em post_revisions
            $payload = json_encode([
                'title' => $title,
                'slug' => $slug,
                'summary' => $summary,
                'category' => $category,
                'tags' => $tags,
                'featured_image' => $featuredImage,
                'content_json' => $contentJson,
                'content_html' => $contentHtml,
                'seo_title' => $seoTitle,
                'seo_description' => $seoDesc,
                'focus_keyword' => $focusKw,
                'discover_title' => $discoverTitle,
                'key_takeaways' => $keyTakeaways,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            Database::query(
                "INSERT INTO post_revisions (
                    post_id, editor_id, base_version, status, payload_json, content_html, created_at
                ) VALUES (?, ?, 1, 'draft', ?, ?, CURRENT_TIMESTAMP)",
                [$postId, $userId, $payload, $contentHtml]
            );

            $revId = (int)Database::getConnection()->lastInsertId();
            $createdRevId = $revId;
            ImageProcessor::syncRefs($postId, $revId > 0 ? $revId : null, $contentHtml, $featuredImage);

            return $postId;
        });
    }

    /**
     * Publica ou atualiza um artigo já existente.
     * Detecta conflitos de concorrência com base no campo `version` (HTTP 409).
     *
     * @param int $postId
     * @param array $data Dados a serem atualizados
     * @param int $editorId ID do usuário que está aplicando
     * @param int $knownVersion Versão conhecida pelo cliente antes da edição
     * @param int $knownRevisionId Revisão ativa conhecida pelo cliente (controle de concorrência)
     * @param int|null $appliedRevisionId Snapshot histórico escolhido para restauração, se houver
     * @return bool
     */
    public function publishOrUpdate(int $postId, array $data, int $editorId, int $knownVersion, int $knownRevisionId = 0, ?int $appliedRevisionId = null): bool
    {
        $this->ensureScheduledEnumSupported();
        $affectedUrls = [];
        $isNowPublished = false;
        $isFirstPublish = false;
        $current = null;
        $jobId = 0;
        $resolvedSlug = '';

        $success = Database::transaction(function (\PDO $pdo) use ($postId, $data, $editorId, $knownVersion, $knownRevisionId, $appliedRevisionId, &$affectedUrls, &$isNowPublished, &$isFirstPublish, &$current, &$jobId, &$resolvedSlug): bool {
            $prevPublishedCount = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= CURRENT_TIMESTAMP");

            // Bloqueio pessimista de linha com FOR UPDATE
            $current = Database::fetchOne(
                "SELECT id, user_id, slug, category, tags, status, is_featured, version, published_at FROM posts WHERE id = ?" . (Database::getDriver() === 'mysql' ? ' FOR UPDATE' : ''),
                [$postId]
            );
            $currentUpdatedAt = $current
                ? (string)(Database::fetchValue("SELECT updated_at FROM posts WHERE id = ? LIMIT 1", [$postId]) ?? '')
                : '';

            $prevCatCount = (!empty($current) && !empty($current['category'])) 
                ? (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= CURRENT_TIMESTAMP", [$current['category']]) 
                : 0;

            if (!$current) {
                throw new RuntimeException("Publicação não encontrada.", 404);
            }

            // Detecção de conflito de concorrência otimista (HTTP 409)
            if ((int)$current['version'] !== $knownVersion) {
                throw new RuntimeException(
                    "Conflito de edição detectado! A publicação foi alterada por outro usuário (versão atual: {$current['version']}, versão base: {$knownVersion}).",
                    409
                );
            }

            // Validação de concorrência entre rascunhos de revisão da versão atual
            $latestRev = Database::fetchOne(
                "SELECT id, base_version FROM post_revisions 
                 WHERE post_id = ? AND base_version = ? AND status IN ('draft', 'pending_review') 
                 ORDER BY id DESC LIMIT 1",
                [$postId, $knownVersion]
            );
            $latestRevId = $latestRev ? (int)$latestRev['id'] : 0;
            if ($latestRevId > 0) {
                if ($knownRevisionId > 0 && $latestRevId !== $knownRevisionId) {
                    throw new RuntimeException(
                        "Conflito de rascunho detectado! Outra revisão desta matéria foi salva enquanto você editava. Recarregue a página para mesclar as alterações antes de publicar.",
                        409
                    );
                } elseif ($knownRevisionId === 0) {
                    // Se a matéria já estiver publicada ou agendada, um rascunho desconhecido representa trabalho não publicado de outro autor
                    if (in_array($current['status'], ['published', 'scheduled'], true)) {
                        throw new RuntimeException(
                            "Conflito de rascunho detectado! Um rascunho não publicado foi criado recentemente para esta matéria. Recarregue a página antes de publicar.",
                            409
                        );
                    }
                    // Para artigos em rascunho ('draft'), adota a revisão existente como a revisão que está sendo publicada
                    $knownRevisionId = $latestRevId;
                }
            }

            $title = trim($data['title'] ?? '');
            $baseSlug = !empty($data['slug']) ? Security::slugify($data['slug']) : $current['slug'];
            $slug = $this->resolveUniqueSlug($baseSlug, $postId);
            $resolvedSlug = $slug;
            $summary = $data['summary'] ?? null;
            $category = !empty($data['category']) ? Security::slugify($data['category']) : $current['category'];
            $tags = $data['tags'] ?? null;
            $featuredImage = $data['featured_image'] ?? null;
            $featuredMediaId = $data['featured_media_id'] ?? null;
            if (empty($featuredMediaId) && !empty($featuredImage)) {
                $parsedImg = parse_url((string)$featuredImage, PHP_URL_PATH);
                $cleanImg = ltrim(is_string($parsedImg) ? $parsedImg : (string)$featuredImage, '/');
                try {
                    $featuredMediaId = Database::fetchValue(
                        "SELECT media_id FROM media_variants WHERE url_path = ? LIMIT 1",
                        [$cleanImg]
                    ) ?: null;
                } catch (\Throwable) {}
            }
            $isFeatured = array_key_exists('is_featured', $data) ? (!empty($data['is_featured']) ? 1 : 0) : (int)($current['is_featured'] ?? 0);

            if (array_key_exists('content_html', $data) && $data['content_html'] !== null) {
                $sanitized = BlockCompiler::sanitizeHtml((string)$data['content_html']);
                if (trim($sanitized) === '') {
                    $contentHtml = '';
                    $contentJson = '[]';
                } else {
                    $contentHtml = $sanitized;
                    $contentJson = !empty($data['content_json']) && $data['content_json'] !== '[]'
                        ? (is_array($data['content_json']) ? json_encode($data['content_json'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $data['content_json'])
                        : BlockCompiler::htmlToBlocks($contentHtml);
                }
            } else {
                $contentJson = is_array($data['content_json'] ?? null)
                    ? json_encode($data['content_json'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    : ($data['content_json'] ?? '');
                $contentHtml = (!empty($contentJson) && $contentJson !== '[]') ? BlockCompiler::compile($contentJson) : '';
            }

            $seoTitle = $data['seo_title'] ?? null;
            $seoDesc = $data['seo_description'] ?? null;
            $focusKw = $data['focus_keyword'] ?? null;
            $discoverTitle = isset($data['discover_title']) ? (trim((string)$data['discover_title']) ?: null) : null;
            $keyTakeaways = self::normalizeKeyTakeaways($data['key_takeaways'] ?? null);

            // Tratamento de Data de Publicação e Agendamento (em UTC estrito)
            $nowUtc = gmdate('Y-m-d H:i:s');
            $currentPub = (!empty($current['published_at']) && !str_starts_with($current['published_at'], '1970'))
                ? $current['published_at']
                : $nowUtc;

            if (!empty($data['published_at'])) {
                $parsedTs = strtotime($data['published_at']);
                if ($parsedTs !== false && $parsedTs > 0 && (int)gmdate('Y', $parsedTs) > 1970) {
                    $publishedAt = gmdate('Y-m-d H:i:s', $parsedTs);
                } else {
                    $publishedAt = $currentPub;
                }
            } else {
                $publishedAt = $currentPub;
            }

            // Se a data de publicação for no futuro, o status é 'scheduled'. Se for agora/passado, 'published'.
            $targetStatus = ($publishedAt > $nowUtc) ? 'scheduled' : 'published';

            if (!empty($data['status']) && in_array($data['status'], ['draft', 'pending_review', 'archived'], true)) {
                // P2 / Item 4: Proteção contra rebaixamento acidental de matéria pública por snapshot de revisão:
                // Se a matéria já estava publicada ou agendada e o status vindo do payload for 'pending_review',
                // mantém o estado público ('published' ou 'scheduled')
                if ($data['status'] === 'pending_review' && in_array($current['status'], ['published', 'scheduled'], true)) {
                    $targetStatus = ($publishedAt > $nowUtc) ? 'scheduled' : 'published';
                } else {
                    $targetStatus = $data['status'];
                }
            }

            // Validação estrita de autorização no serviço editorial (LP-06)
            $editor = Database::fetchOne("SELECT id, role, is_active FROM users WHERE id = ? LIMIT 1", [$editorId]);
            if (!$editor || !Authorization::can($editor, Authorization::ACTION_PUBLISH_POST)) {
                if (in_array($targetStatus, ['published', 'scheduled'], true)) {
                    throw new RuntimeException("Apenas Editores e Administradores possuem autorização para publicar ou agendar matérias.", 403);
                }
            }

            $isNowPublished = ($targetStatus === 'published');
            $isFirstPublish = ($isNowPublished && ($current['status'] ?? '') !== 'published');
            $isSignificantUpdate = !array_key_exists('is_significant_update', $data) || !empty($data['is_significant_update']);

            if (($current['status'] ?? '') === 'published' && $isNowPublished && !$isSignificantUpdate) {
                $updatedAtVal = $currentUpdatedAt !== '' ? $currentUpdatedAt : $nowUtc;
            } elseif ($isFirstPublish) {
                $updatedAtVal = $publishedAt;
            } else {
                $updatedAtVal = $nowUtc;
            }

            $newVersion = (int)$current['version'] + 1;

            // Atualiza o artigo condicionalmente
            $stmt = Database::query(
                "UPDATE posts SET
                    slug = ?, title = ?, summary = ?, category = ?, tags = ?, featured_image = ?, featured_media_id = ?,
                    content_json = ?, content_html = ?, status = ?, is_featured = ?, version = ?,
                    seo_title = ?, seo_description = ?, focus_keyword = ?, discover_title = ?, key_takeaways = ?,
                    published_at = ?, updated_at = ?
                 WHERE id = ? AND version = ?",
                [
                    $slug, $title, $summary, $category, $tags, $featuredImage, $featuredMediaId,
                    $contentJson, $contentHtml, $targetStatus, $isFeatured, $newVersion,
                    $seoTitle, $seoDesc, $focusKw, $discoverTitle, $keyTakeaways,
                    $publishedAt, $updatedAtVal,
                    $postId, $knownVersion
                ]
            );

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException("Conflito de concorrência detectado durante a gravação. Nenhuma linha foi alterada.", 409);
            }

            // Se a publicação foi baseada em uma revisão específica conhecida, marca-a como aplicada
            $revisionToApply = $appliedRevisionId ?? $knownRevisionId;
            if ($revisionToApply > 0) {
                Database::query(
                    "UPDATE post_revisions SET status = 'applied' WHERE id = ? AND post_id = ?",
                    [$revisionToApply, $postId]
                );
            }

            // Quaisquer outras revisões pendentes anteriores são marcadas como 'superseded'
            Database::query(
                "UPDATE post_revisions SET status = 'superseded' WHERE post_id = ? AND status IN ('draft', 'pending_review')",
                [$postId]
            );

            $payload = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            Database::query(
                "INSERT INTO post_revisions (
                    post_id, editor_id, base_version, status, payload_json, content_html, created_at
                ) VALUES (?, ?, ?, 'applied', ?, ?, CURRENT_TIMESTAMP)",
                [$postId, $editorId, $newVersion, $payload, $contentHtml]
            );

            $revId = (int)Database::getConnection()->lastInsertId();
            ImageProcessor::syncRefs($postId, $revId > 0 ? $revId : null, $contentHtml, $featuredImage);
            self::enforceRevisionLimit($postId);

            // Invalidação e registro de purga de cache (LP-09)
            $newPublishedCount = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= CURRENT_TIMESTAMP");
            $newCatCount = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= CURRENT_TIMESTAMP", [$category]);

            $maxHome = max($prevPublishedCount, $newPublishedCount);
            $maxParts = max(1, (int)ceil($maxHome / 5000));
            $maxCat = max($prevCatCount, $newCatCount);

            $paginationTotals = [
                'home' => $maxHome,
                'categories' => [
                    $category => $maxCat,
                ],
            ];
            if (!empty($current['category']) && $current['category'] !== $category) {
                $newPrevCatCount = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= CURRENT_TIMESTAMP", [$current['category']]);
                $paginationTotals['categories'][$current['category']] = max($prevCatCount, $newPrevCatCount);
            }

            $postDataForPurge = array_merge($current, $data, [
                'slug' => $slug,
                'category' => $category,
                'tags' => $tags,
            ]);
            $affectedUrls = self::buildPostPurgeUrls($postDataForPurge, $current, $maxParts, $paginationTotals);

            // Registra job de purga atomicamente dentro da transação
            $jobId = $this->cacheManager->recordPurgeJob($postId, 'publish_update', $affectedUrls);

            return true;
        });

        // Executa a purga física do cache estritamente após o commit (LP-09 / P2 / AUD-ARCH-02)
        if ($success) {
            Database::afterCommit(function () use (
                $resolvedSlug, $current, $affectedUrls, $jobId, $isNowPublished, $postId, $data, $isFirstPublish
            ): void {
                if (!empty($resolvedSlug)) {
                    ObjectCache::delete("post_slug:{$resolvedSlug}", 'post_items');
                }
                if (!empty($current['slug']) && $current['slug'] !== $resolvedSlug) {
                    ObjectCache::delete("post_slug:{$current['slug']}", 'post_items');
                }
                ObjectCache::flushGroup('posts');
                if (!empty($affectedUrls)) {
                    try {
                        $purgeResults = $this->cacheManager->purgeUrls($affectedUrls);
                        $purgeOk = empty($purgeResults) || !in_array(false, $purgeResults, true);
                        if ($jobId > 0 && $purgeOk) {
                            $this->cacheManager->completePurgeJob($jobId);
                        } elseif (!$purgeOk && $isNowPublished) {
                            $failedUrls = array_keys(array_filter($purgeResults, static fn(bool $ok): bool => !$ok));
                            error_log(sprintf(
                                '[WebSub Warning] Purga de cache incompleta ao publicar post #%d (%s). Ping WebSub mantido; URLs com falha: %s',
                                $postId,
                                $resolvedSlug,
                                implode(', ', $failedUrls)
                            ));
                        }
                    } catch (\Throwable $e) {
                        error_log("[PostService Cache Purge Error] " . $e->getMessage());
                        if ($isNowPublished) {
                            error_log(sprintf(
                                '[WebSub Warning] Exceção na purga de cache ao publicar post #%d (%s). Ping WebSub mantido.',
                                $postId,
                                $resolvedSlug
                            ));
                        }
                    }
                }

                if ($isNowPublished) {
                    try {
                        $publishedPayload = array_merge($data, [
                            'slug' => $resolvedSlug,
                            'status' => 'published',
                        ]);
                        Hook::doAction('post_published', $postId, $publishedPayload, $current, $isFirstPublish);
                    } catch (\Throwable $e) {
                        error_log("[PostService Hook Error] post_published: " . $e->getMessage());
                    }
                } elseif (($current['status'] ?? '') === 'published') {
                    try {
                        Hook::doAction('post_unpublished', $postId, $current, $data);
                    } catch (\Throwable $e) {
                        error_log("[PostService Hook Error] post_unpublished: " . $e->getMessage());
                    }
                }
            });
        }

        return $success;
    }

    /**
     * Conta de forma eficiente os artigos publicados associados a uma tag específica.
     */
    public static function countPublishedTagPosts(string $tagSlug): int
    {
        $nowUtc = gmdate('Y-m-d H:i:s');
        $tagRaw = $tagSlug;
        $tagClean = trim(str_replace('-', ' ', $tagSlug));

        try {
            if (Database::getDriver() === 'sqlite') {
                $tagCondition = "((',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ? OR (',' || REPLACE(REPLACE(COALESCE(p.tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ?)";
                $tagCriteria = ['%,' . Security::escapeLike($tagClean) . ',%', '%,' . Security::escapeLike($tagRaw) . ',%'];
                return (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts p WHERE p.status = 'published' AND p.published_at <= ? AND {$tagCondition}",
                    array_merge([$nowUtc], $tagCriteria)
                );
            } else {
                return (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts p 
                     WHERE p.status = 'published' AND p.published_at <= ? 
                       AND (FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0 OR FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ',')) > 0)",
                    [$nowUtc, $tagClean, $tagRaw]
                );
            }
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Constrói a lista abrangente de URLs afetadas pela publicação, agendamento ou alteração de um post.
     * Cobre rotas raiz, paginação dinâmica profunda (home, blog, categorias e tags), feeds e sitemaps.
     *
     * @param array $post Dados do post (atuais ou novos)
     * @param array|null $previous Dados anteriores do post (para detectar renomeação de slug/categoria/tags)
     * @param int|null $maxParts Número máximo de partições de sitemap de posts
     * @param array|null $paginationTotals Totais de posts para cálculo de paginação [home => int, categories => [...], tags => [...]]
     * @return array<int, string>
     */
    public static function buildPostPurgeUrls(
        array $post, 
        ?array $previous = null, 
        ?int $maxParts = null,
        ?array $paginationTotals = null
    ): array {
        $slug = (string)($post['slug'] ?? '');
        $category = (string)($post['category'] ?? '');
        $tags = (string)($post['tags'] ?? '');
        $perPage = 12;

        $totals = $paginationTotals ?? ($post['pagination_totals'] ?? []);
        $maxAllowedPages = (int)($totals['max_pages'] ?? self::MAX_PAGINATION_PURGE_PAGES);

        // 1. Home e Blog: total de matérias publicadas considerando totais informados ou banco
        $homeTotal = $totals['home'] ?? $totals['total'] ?? null;
        if ($homeTotal === null) {
            try {
                $homeTotal = (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= CURRENT_TIMESTAMP"
                );
            } catch (\Throwable) {
                $homeTotal = 0;
            }
        }
        $homeTotal = (int)$homeTotal;

        if ($maxParts === null) {
            $maxParts = max(1, (int)ceil($homeTotal / 5000));
        }

        $sitemapPartUrls = [];
        for ($pIdx = 1; $pIdx <= $maxParts; $pIdx++) {
            $sitemapPartUrls[] = "/sitemap-posts-{$pIdx}.xml";
        }

        $urls = [
            '/',
            '/blog/',
            '/feed.xml',
            '/feed',
            '/feed/',
            '/sitemap.xml',
            '/sitemap-news.xml',
            '/sitemap-main.xml',
            '/llms.txt',
            '/llms-full.txt',
        ];

        // Paginação dinâmica de Home e Blog (limitada a MAX_PAGINATION_PURGE_PAGES)
        $homePages = max(1, (int)ceil($homeTotal / $perPage));
        $maxHomePages = min($maxAllowedPages, $homePages);
        for ($p = 2; $p <= $maxHomePages; $p++) {
            $urls[] = "/page/{$p}/";
            $urls[] = "/blog/page/{$p}/";
        }

        if (!empty($slug)) {
            $urls[] = "/{$slug}/";
            $urls[] = "/{$slug}.md";
            $urls[] = "/noticia/{$slug}/";
        }

        if (!empty($previous['slug']) && $previous['slug'] !== $slug) {
            $prevSlug = (string)$previous['slug'];
            $urls[] = "/{$prevSlug}/";
            $urls[] = "/{$prevSlug}.md";
            $urls[] = "/noticia/{$prevSlug}/";
        }

        // Categorias afetadas (atual e anterior)
        $categoriesToPurge = array_unique(array_filter([
            $category,
            (string)($previous['category'] ?? '')
        ]));

        foreach ($categoriesToPurge as $cat) {
            $urls[] = "/categoria/{$cat}/";
            $urls[] = "/categoria/{$cat}/feed.xml";
            $urls[] = "/categoria/{$cat}/feed";
            $urls[] = "/categoria/{$cat}/feed/";

            // Paginação dinâmica da categoria (limitada a MAX_PAGINATION_PURGE_PAGES)
            $catTotal = $totals['categories'][$cat] ?? $totals['category'] ?? null;
            if ($catTotal === null) {
                try {
                    $catTotal = (int)Database::fetchValue(
                        "SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= CURRENT_TIMESTAMP",
                        [$cat]
                    );
                } catch (\Throwable) {
                    $catTotal = 0;
                }
            }
            $catPages = max(1, (int)ceil((int)$catTotal / $perPage));
            $maxCatPages = min($maxAllowedPages, $catPages);
            for ($p = 2; $p <= $maxCatPages; $p++) {
                $urls[] = "/categoria/{$cat}/page/{$p}/";
            }
        }

        // Tags afetadas (atuais e anteriores)
        $tagSlugsToPurge = [];
        if (!empty($tags)) {
            foreach (explode(',', (string)$tags) as $t) {
                $s = Security::slugify(trim($t));
                if (!empty($s)) {
                    $tagSlugsToPurge[$s] = true;
                }
            }
        }
        if (!empty($previous['tags'])) {
            foreach (explode(',', (string)$previous['tags']) as $ot) {
                $os = Security::slugify(trim($ot));
                if (!empty($os)) {
                    $tagSlugsToPurge[$os] = true;
                }
            }
        }

        foreach (array_keys($tagSlugsToPurge) as $tSlug) {
            $urls[] = '/tag/' . $tSlug . '/';

            // Paginação dinâmica da tag (limitada a MAX_PAGINATION_PURGE_PAGES)
            $tTotal = $totals['tags'][$tSlug] ?? $totals['tag'] ?? null;
            if ($tTotal === null) {
                $tTotal = self::countPublishedTagPosts($tSlug);
            }
            $tPages = max(1, (int)ceil((int)$tTotal / $perPage));
            $maxTagPages = min($maxAllowedPages, $tPages);
            for ($p = 2; $p <= $maxTagPages; $p++) {
                $urls[] = "/tag/{$tSlug}/page/{$p}/";
            }
        }

        // Página pública do autor (/autor/{username}/)
        $authorIds = array_values(array_unique(array_filter([
            (int)($post['user_id'] ?? 0),
            (int)($previous['user_id'] ?? 0),
        ])));
        if (!empty($authorIds)) {
            try {
                $ph = implode(',', array_fill(0, count($authorIds), '?'));
                $authors = Database::fetchAll("SELECT id, username FROM users WHERE id IN ({$ph})", $authorIds);
                foreach ($authors as $au) {
                    $uName = trim((string)($au['username'] ?? ''));
                    if ($uName !== '') {
                        $urls[] = "/autor/{$uName}/";
                        $aTotal = (int)Database::fetchValue(
                            "SELECT COUNT(*) FROM posts WHERE user_id = ? AND status = 'published' AND published_at <= CURRENT_TIMESTAMP",
                            [(int)$au['id']]
                        );
                        $aPages = min($maxAllowedPages, max(1, (int)ceil($aTotal / $perPage)));
                        for ($p = 2; $p <= $aPages; $p++) {
                            $urls[] = "/autor/{$uName}/page/{$p}/";
                        }
                    }
                }
            } catch (\Throwable) {
                // Silencioso se o banco estiver indisponível durante testes isolados
            }
        }

        $allUrls = array_merge($urls, $sitemapPartUrls);
        return array_values(array_unique($allUrls));
    }

    /**
     * Garante unicidade do slug de forma eficiente, evitando loops de queries O(N).
     * Adiciona sufixo numérico incremental (-2, -3) ou sufixo aleatório seguro em caso de alta colisão.
     */
    public function resolveUniqueSlug(string $baseSlug, ?int $ignorePostId = null): string
    {
        $baseSlug = trim($baseSlug, '-');
        if (empty($baseSlug)) {
            $baseSlug = 'artigo';
        }

        // 1. Caminho Rápido: verifica se o slug base está livre e não é reservado
        $isReserved = in_array(strtolower($baseSlug), self::RESERVED_SLUGS, true) || str_starts_with($baseSlug, 'sitemap-posts-');
        if ($ignorePostId !== null) {
            $exists = Database::fetchOne("SELECT id FROM posts WHERE slug = ? AND id != ? LIMIT 1", [$baseSlug, $ignorePostId]);
        } else {
            $exists = Database::fetchOne("SELECT id FROM posts WHERE slug = ? LIMIT 1", [$baseSlug]);
        }

        if (!$exists && !$isReserved) {
            return $baseSlug;
        }

        // 2. Se houver colisão, busca de uma só vez todos os slugs existentes com o mesmo prefixo
        $likePattern = Security::escapeLike($baseSlug) . '-%';
        if ($ignorePostId !== null) {
            $similarSlugs = Database::fetchAll(
                "SELECT slug FROM posts WHERE (slug = ? OR slug LIKE ?) AND id != ?",
                [$baseSlug, $likePattern, $ignorePostId]
            );
        } else {
            $similarSlugs = Database::fetchAll(
                "SELECT slug FROM posts WHERE slug = ? OR slug LIKE ?",
                [$baseSlug, $likePattern]
            );
        }

        $existingMap = [];
        $maxSuffix = 1;
        $regex = '/^' . preg_quote($baseSlug, '/') . '-(\d+)$/';

        foreach ($similarSlugs as $row) {
            $s = (string)($row['slug'] ?? '');
            $existingMap[$s] = true;
            if (preg_match($regex, $s, $m)) {
                $num = (int)$m[1];
                if ($num > $maxSuffix) {
                    $maxSuffix = $num;
                }
            }
        }

        // 3. Testa sequencialmente até 10 candidatos a partir de maxSuffix + 1
        $candidateCounter = $maxSuffix + 1;
        for ($i = 0; $i < 10; $i++, $candidateCounter++) {
            $candidateSlug = "{$baseSlug}-{$candidateCounter}";
            $reserved = in_array(strtolower($candidateSlug), self::RESERVED_SLUGS, true) || str_starts_with($candidateSlug, 'sitemap-posts-');
            if (!isset($existingMap[$candidateSlug]) && !$reserved) {
                return $candidateSlug;
            }
        }

        // 4. Fallback de alta concorrência/colisão: gera sufixo pseudoaleatório curto
        return "{$baseSlug}-" . bin2hex(random_bytes(3));
    }

    /**
     * Limite padrão de revisões históricas preservadas por artigo.
     */
    public const MAX_REVISIONS_PER_POST = 5;

    /**
     * Retenção padrão em dias para poda automática de revisões históricas.
     */
    public const REVISION_RETENTION_DAYS = 30;

    /**
     * Remove revisões históricas excedentes de um artigo mantendo as mais recentes
     * e preservando intactas revisões ativas ('draft' / 'pending_review') da versão atual.
     */
    public static function enforceRevisionLimit(int $postId, int $maxHistory = self::MAX_REVISIONS_PER_POST): int
    {
        if ($postId <= 0 || $maxHistory < 1) {
            return 0;
        }

        $currentVersion = (int)(Database::fetchValue("SELECT version FROM posts WHERE id = ? LIMIT 1", [$postId]) ?? 0);
        if ($currentVersion <= 0) {
            return 0;
        }

        $rows = Database::fetchAll(
            "SELECT id FROM post_revisions
             WHERE post_id = ?
               AND (status IN ('superseded', 'applied') OR base_version < ?)
             ORDER BY id DESC",
            [$postId, $currentVersion]
        );

        if (count($rows) <= $maxHistory) {
            return 0;
        }

        $excessIds = array_values(array_filter(
            array_map(static fn(array $r): int => (int)($r['id'] ?? 0), array_slice($rows, $maxHistory)),
            static fn(int $id): bool => $id > 0
        ));

        return self::deleteRevisionIds($excessIds);
    }

    /**
     * Condição SQL (ANSI compatível com MySQL e SQLite) que identifica revisões históricas
     * preservando rascunhos/revisões pendentes ativas da versão vigente em `posts`.
     */
    private const HISTORICAL_REVISION_CONDITION = "status IN ('superseded', 'applied') OR base_version < COALESCE((SELECT p.version FROM posts p WHERE p.id = post_revisions.post_id), 0)";

    /**
     * Remove todas as revisões com status 'superseded' e seus vínculos em media_refs.
     */
    public static function pruneSupersededRevisions(): int
    {
        $deleted = 0;
        Database::transaction(static function () use (&$deleted): void {
            Database::query(
                "DELETE FROM media_refs WHERE revision_id IN (SELECT id FROM post_revisions WHERE status = 'superseded')"
            );
            $stmt = Database::query("DELETE FROM post_revisions WHERE status = 'superseded'");
            $deleted = $stmt->rowCount();
        });
        return $deleted;
    }

    /**
     * Remove todas as revisões históricas (aplicadas, substituídas e rascunhos desatualizados),
     * preservando os posts e eventuais revisões ativas da versão atual.
     */
    public static function pruneHistoricalRevisions(): int
    {
        $deleted = 0;
        Database::transaction(static function () use (&$deleted): void {
            $condition = self::HISTORICAL_REVISION_CONDITION;
            Database::query(
                "DELETE FROM media_refs WHERE revision_id IN (SELECT id FROM post_revisions WHERE {$condition})"
            );
            $stmt = Database::query("DELETE FROM post_revisions WHERE {$condition}");
            $deleted = $stmt->rowCount();
        });
        return $deleted;
    }

    /**
     * Remove revisões históricas mais antigas que N dias, preservando posts e revisões ativas da versão atual.
     */
    public static function pruneOldRevisions(int $days = self::REVISION_RETENTION_DAYS): int
    {
        $days = max(1, $days);
        $cutoffUtc = gmdate('Y-m-d H:i:s', time() - ($days * 86400));
        $deleted = 0;

        Database::transaction(static function () use ($cutoffUtc, &$deleted): void {
            $condition = "created_at < ? AND (" . self::HISTORICAL_REVISION_CONDITION . ")";
            Database::query(
                "DELETE FROM media_refs WHERE revision_id IN (SELECT id FROM post_revisions WHERE {$condition})",
                [$cutoffUtc]
            );
            $stmt = Database::query("DELETE FROM post_revisions WHERE {$condition}", [$cutoffUtc]);
            $deleted = $stmt->rowCount();
        });

        return $deleted;
    }

    /**
     * Remove uma lista específica de revisões e seus vínculos em media_refs.
     *
     * @param int[] $revisionIds
     */
    private static function deleteRevisionIds(array $revisionIds): int
    {
        if (empty($revisionIds)) {
            return 0;
        }
        $ph = implode(',', array_fill(0, count($revisionIds), '?'));
        Database::query("DELETE FROM media_refs WHERE revision_id IN ({$ph})", $revisionIds);
        $stmt = Database::query("DELETE FROM post_revisions WHERE id IN ({$ph})", $revisionIds);
        return $stmt->rowCount();
    }

    /**
     * Normaliza os tópicos do bloco "Em Resumo" para armazenamento seguro em JSON.
     */
    public static function normalizeKeyTakeaways(mixed $raw): ?string
    {
        $items = self::parseKeyTakeaways($raw);
        if (empty($items)) {
            return null;
        }
        return json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Converte key_takeaways (JSON, array ou texto com quebras de linha) em lista limpa de até 5 tópicos.
     *
     * @return list<string>
     */
    public static function parseKeyTakeaways(mixed $raw): array
    {
        $candidates = [];
        if (is_array($raw)) {
            $candidates = $raw;
        } elseif (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }
            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $candidates = $decoded;
                }
            } else {
                $candidates = preg_split('/\r?\n/', $trimmed) ?: [];
            }
        }

        $result = [];
        foreach ($candidates as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $clean = trim(strip_tags((string)$item));
            if ($clean !== '') {
                $result[] = mb_substr($clean, 0, 280);
            }
            if (count($result) >= 5) {
                break;
            }
        }

        return $result;
    }
}
