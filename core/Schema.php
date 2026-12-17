<?php
declare(strict_types=1);

namespace LightPress\Core;

use PDO;
use RuntimeException;

/**
 * Gerenciador de Esquema do Banco de Dados.
 * Cria e atualiza as tabelas nos bancos MariaDB/MySQL e SQLite.
 */
class Schema
{
    /**
     * Garante a existência da tabela de Páginas Institucionais e faz seed das páginas iniciais.
     */
    public static function ensurePagesTable(?PDO $pdo = null, ?string $driver = null): void
    {
        $conn = $pdo ?? Database::getConnection();
        $drv = $driver ?? Database::getDriver();
        if ($drv === 'sqlite') {
            $conn->exec("CREATE TABLE IF NOT EXISTS pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                slug TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                content_html TEXT NOT NULL,
                featured_image TEXT NULL,
                seo_title TEXT NULL,
                seo_description TEXT NULL,
                focus_keyword TEXT NULL,
                discover_title TEXT NULL,
                status TEXT NOT NULL DEFAULT 'published',
                views INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                updated_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );");
            $conn->exec("CREATE INDEX IF NOT EXISTS idx_page_status_slug ON pages (status, slug);");
        } else {
            $conn->exec("CREATE TABLE IF NOT EXISTS `pages` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `user_id` SMALLINT UNSIGNED NULL,
                `slug` VARCHAR(191) NOT NULL UNIQUE,
                `title` VARCHAR(255) NOT NULL,
                `content_html` MEDIUMTEXT NOT NULL,
                `featured_image` VARCHAR(500) NULL,
                `seo_title` VARCHAR(255) NULL,
                `seo_description` VARCHAR(500) NULL,
                `focus_keyword` VARCHAR(255) NULL,
                `discover_title` VARCHAR(255) NULL,
                `status` ENUM('published', 'draft', 'archived') NOT NULL DEFAULT 'published',
                `views` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_page_status_slug` (`status`, `slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        }

        self::ensureViewDedupeSchema($conn, $drv);
        self::ensurePagesSeoSchema($conn, $drv);

        // Se a tabela estiver vazia, cria as páginas institucionais padrão
        $stmt = $conn->query("SELECT COUNT(*) FROM pages");
        $count = $stmt ? (int)$stmt->fetchColumn() : 0;
        if ($count === 0) {
            $initialPages = [
                [
                    'slug' => 'nossa-equipe',
                    'title' => 'Nossa Equipe Editorial',
                    'seo_title' => 'Nossa Equipe - SpeedRacing',
                    'seo_description' => 'Conheça a equipe editorial, jornalistas e colunistas especializados do portal SpeedRacing.',
                    'content_html' => "<p>Fundado em 2002, o <strong>SpeedRacing</strong> é uma das publicações pioneiras na cobertura de automobilismo no Brasil, unindo o universo das pistas reais ao dinamismo do SimRacing e das novas tecnologias do esporte a motor.</p>\n<h2>Redação & Direção Geral</h2>\n<p>Nossa equipe reúne profissionais apaixonados pela velocidade, com décadas de experiência prática nos autódromos, telemetria avançada e rigor informativo.</p>\n<ul>\n<li><strong>Carlos Araújo</strong> — Diretor Geral & Fundador</li>\n<li><strong>Redação SpeedRacing Press</strong> — Notícias, bastidores e paddock oficial</li>\n<li><strong>Equipe Técnica SpeedRacing</strong> — Telemetria e dados de pista FIA, CBA e IMSA</li>\n</ul>",
                ],
                [
                    'slug' => 'equipe',
                    'title' => 'Equipe SpeedRacing',
                    'seo_title' => 'Equipe Técnica e Editorial - SpeedRacing',
                    'seo_description' => 'Equipe técnica, jornalistas e analistas do portal SpeedRacing.',
                    'content_html' => "<p>Conheça os profissionais que trazem as melhores análises, telemetrias e notícias do automobilismo mundial para o portal SpeedRacing desde 2002.</p>\n<h2>Corpo Editorial</h2>\n<ul>\n<li><strong>Carlos Araújo</strong> — Fundador e Especialista Técnico</li>\n<li><strong>Redação SpeedRacing</strong> — Plantão 24/7 em finais de semana de corrida</li>\n</ul>",
                ],
                [
                    'slug' => 'contato',
                    'title' => 'Fale Conosco / Anuncie',
                    'seo_title' => 'Contato & Redação - SpeedRacing',
                    'seo_description' => 'Entre em contato com a equipe do SpeedRacing para pautas, parcerias comerciais e sugestões.',
                    'content_html' => "<p>Estamos à disposição para atender leitores, assessorias de imprensa, equipes e parceiros comerciais.</p>\n<h2>Canais Diretos de Comunicação</h2>\n<p>Escolha o canal mais adequado para a sua solicitação:</p>\n<ul>\n<li><strong>Redação & Envio de Press Releases:</strong> redacao@speedracing.com.br</li>\n<li><strong>Publicidade & Parcerias Comerciais:</strong> comercial@speedracing.com.br</li>\n<li><strong>Contato Geral & Paddock:</strong> contato@speedracing.com.br</li>\n</ul>\n<p>Respondemos a todos os comunicados com agilidade durante os finais de semana de corrida e dias úteis.</p>",
                ],
                [
                    'slug' => 'termos-de-uso',
                    'title' => 'Termos de Uso',
                    'seo_title' => 'Termos de Uso - SpeedRacing',
                    'seo_description' => 'Termos e condições gerais de uso do portal de notícias SpeedRacing.',
                    'content_html' => "<p>Bem-vindo ao <strong>SpeedRacing</strong>. Ao acessar este portal, você concorda em cumprir e sujeitar-se aos seguintes Termos e Condições de Uso.</p>\n<h2>1. Propriedade Intelectual & Direitos Autorais</h2>\n<p>Todo o conteúdo publicado no portal — incluindo textos, matérias investigativas, telemetrias, dados de timing e composições fotográficas — é protegido pela legislação brasileira de direitos autorais. Qualquer reprodução exige citação expressa da fonte com link direto.</p>\n<h2>2. Conduta do Usuário</h2>\n<p>É vedada qualquer tentativa de ataque cibernético, raspagem não autorizada ou uso abusivo que comprometa a integridade dos servidores e o acesso dos demais leitores.</p>",
                ],
                [
                    'slug' => 'politica-de-privacidade',
                    'title' => 'Política de Privacidade',
                    'seo_title' => 'Política de Privacidade & LGPD - SpeedRacing',
                    'seo_description' => 'Diretrizes de proteção e privacidade de dados dos usuários do SpeedRacing.',
                    'content_html' => "<p>O <strong>SpeedRacing</strong> preza pela total transparência e segurança no tratamento dos dados pessoais de seus visitantes, em integral conformidade com a Lei Geral de Proteção de Dados Pessoais (LGPD — Lei nº 13.709/2018).</p>\n<h2>1. Coleta e Uso de Dados</h2>\n<p>Nosso portal é projetado com arquitetura de privacidade por padrão (Privacy by Design). Não realizamos coleta involuntária de dados pessoais ou cadastros sem seu consentimento explícito.</p>\n<h2>2. Cookies & Preferências Locais</h2>\n<p>Utilizamos apenas cookies essenciais para manter preferências do leitor, como a alternância entre o Modo Escuro e o Modo Claro. Não realizamos rastreamento invasivo nem comercializamos dados de usuários com terceiros.</p>",
                ],
                [
                    'slug' => 'codigo-de-etica',
                    'title' => 'Código de Ética Editorial',
                    'seo_title' => 'Código de Ética Editorial - SpeedRacing',
                    'seo_description' => 'Diretrizes editoriais de imparcialidade, checagem e rigor jornalístico do SpeedRacing.',
                    'content_html' => "<p>Desde sua fundação em 2002, o <strong>SpeedRacing</strong> rege sua produção jornalística sob os princípios fundamentais da verdade factual, rigor técnico e transparência com seus leitores.</p>\n<h2>1. Rigor na Apuração e Checagem</h2>\n<p>Não publicamos boatos sem a devida contextualização e consulta prévia às partes envolvidas (equipes, montadoras, pilotos e federações).</p>\n<h2>2. Separação entre Publicidade e Opinião</h2>\n<p>Conteúdos patrocinados ou comerciais são explicitamente identificados, preservando a independência do juízo crítico de nossos colunistas e analistas.</p>",
                ],
            ];

            $insertStmt = $conn->prepare(
                "INSERT INTO pages (slug, title, content_html, seo_title, seo_description, status) VALUES (?, ?, ?, ?, ?, 'published')"
            );
            foreach ($initialPages as $pg) {
                $insertStmt->execute([$pg['slug'], $pg['title'], $pg['content_html'], $pg['seo_title'], $pg['seo_description']]);
            }
        } else {
            // Se já existia 'quem-somos' e ainda não existe 'nossa-equipe', migra o slug automaticamente
            try {
                $stmtCheck = $conn->query("SELECT id FROM pages WHERE slug = 'nossa-equipe' LIMIT 1");
                $hasNossaEquipe = $stmtCheck ? $stmtCheck->fetch() : false;
                if (!$hasNossaEquipe) {
                    $conn->exec("UPDATE pages SET slug = 'nossa-equipe' WHERE slug = 'quem-somos'");
                }
            } catch (\Throwable $e) {
                // Silencioso se o banco estiver em processo de criação
            }
        }
    }

    /**
     * Executa a instalação completa do esquema com base no driver configurado.
     */
    public static function install(PDO $pdo, string $driver = 'mysql'): void
    {
        if ($driver === 'sqlite') {
            self::installSqlite($pdo);
        } else {
            self::installMysql($pdo);
        }

        self::ensurePagesTable($pdo, $driver);
        Settings::ensureTable($pdo, $driver);
    }

    /**
     * Remove todas as tabelas gerenciadas pelo LightPress (para reinstalação limpa).
     */
    public static function dropAll(PDO $pdo, string $driver = 'mysql'): void
    {
        $tables = [
            'settings',
            'pages',
            'redirects',
            'migration_map',
            'cache_purge_jobs',
            'view_dedupe',
            'media_refs',
            'media',
            'user_reset_tokens',
            'post_revisions',
            'post_stats',
            'posts',
            'categories',
            'users',
        ];

        if ($driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = OFF;');
            foreach ($tables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS {$table};");
            }
            $pdo->exec('PRAGMA foreign_keys = ON;');
        } else {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0;');
            foreach ($tables as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `{$table}`;");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1;');
        }
    }

    /**
     * Cria as tabelas para MySQL / MariaDB a partir do script SQL padrão executando instrução por instrução.
     */
    private static function installMysql(PDO $pdo): void
    {
        $sqlFile = dirname(__DIR__) . '/bin/schema.sql';
        if (!file_exists($sqlFile)) {
            throw new RuntimeException("Arquivo de schema não encontrado: {$sqlFile}");
        }

        $sql = file_get_contents($sqlFile);
        $lines = explode("\n", $sql);
        $cleanLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $cleanLines[] = $line;
        }

        $statements = explode(';', implode("\n", $cleanLines));
        foreach ($statements as $stmt) {
            $trimmed = trim($stmt);
            if ($trimmed !== '') {
                $pdo->exec($trimmed);
            }
        }

        // Migrações incrementais seguras e idempotentes
        try {
            $pdo->exec("ALTER TABLE posts MODIFY COLUMN status ENUM('draft', 'pending_review', 'scheduled', 'published', 'archived') NOT NULL DEFAULT 'draft'");
        } catch (\Throwable $e) {
            // Ignora se já estiver atualizado
        }

        try {
            $pdo->exec("ALTER TABLE post_revisions MODIFY COLUMN status ENUM('draft', 'pending_review', 'applied', 'superseded') NOT NULL DEFAULT 'draft'");
        } catch (\Throwable $e) {
            // Ignora se já estiver atualizado
        }

        try {
            $hasFulltext = $pdo->query("SHOW INDEX FROM posts WHERE Key_name = 'idx_fulltext_search'")->fetch();
            if (!$hasFulltext) {
                $pdo->exec("ALTER TABLE posts ADD FULLTEXT INDEX idx_fulltext_search (title, summary, tags)");
            }
        } catch (\Throwable $e) {
            // Ignora se já estiver criado ou não suportado
        }

        try {
            $hasMediaCreated = $pdo->query("SHOW INDEX FROM media WHERE Key_name = 'idx_media_created'")->fetch();
            if (!$hasMediaCreated) {
                $pdo->exec("ALTER TABLE media ADD INDEX idx_media_created (created_at DESC)");
            }
        } catch (\Throwable $e) {
            // Ignora se já existir
        }

        try {
            $stmt = $pdo->query("SHOW INDEX FROM media WHERE Key_name = 'idx_media_original_name'");
            $hasMediaOrigName = $stmt ? $stmt->fetch() : false;
            if (!$hasMediaOrigName) {
                $pdo->exec("ALTER TABLE media ADD INDEX idx_media_original_name (original_name(191))");
            }
        } catch (\Throwable $e) {
            // Ignora se já existir
        }

        self::ensureMediaAiSchema($pdo, 'mysql');
        self::ensureMediaFulltextSchema($pdo, 'mysql');
        self::ensureMediaVariantsSchema($pdo, 'mysql');
        self::ensureViewDedupeSchema($pdo, 'mysql');
        self::ensureDiscoverSeoSchema($pdo, 'mysql');
    }

    /**
     * Cria as tabelas equivalentes para SQLite.
     */
    private static function installSqlite(PDO $pdo): void
    {
        $statements = [
            // 1. users
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'author' CHECK(role IN ('author', 'editor', 'admin')),
                is_active INTEGER NOT NULL DEFAULT 1,
                password_reset_required INTEGER NOT NULL DEFAULT 0,
                session_version INTEGER NOT NULL DEFAULT 1,
                bio TEXT NULL,
                avatar TEXT NULL,
                job_title TEXT NULL,
                social_x TEXT NULL,
                social_linkedin TEXT NULL,
                social_instagram TEXT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",
            "CREATE INDEX IF NOT EXISTS idx_user_role ON users (role, is_active);",

            // 2. categories
            "CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",
            "CREATE INDEX IF NOT EXISTS idx_category_active ON categories (is_active, slug);",
            "INSERT OR IGNORE INTO categories (id, slug, name, is_active) VALUES (1, 'geral', 'Geral', 1);",

            // 3. posts
            "CREATE TABLE IF NOT EXISTS posts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                summary TEXT NULL,
                category TEXT NOT NULL DEFAULT 'geral',
                tags TEXT NULL,
                featured_image TEXT NULL,
                content_json TEXT NOT NULL,
                content_html TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft', 'pending_review', 'scheduled', 'published', 'archived')),
                is_featured INTEGER NOT NULL DEFAULT 0,
                version INTEGER NOT NULL DEFAULT 1,
                seo_title TEXT NULL,
                seo_description TEXT NULL,
                focus_keyword TEXT NULL,
                discover_title TEXT NULL,
                key_takeaways TEXT NULL,
                published_at TEXT NULL,
                updated_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
            );",
            "CREATE INDEX IF NOT EXISTS idx_home ON posts (status, published_at DESC);",
            "CREATE INDEX IF NOT EXISTS idx_featured ON posts (is_featured, status, published_at DESC);",
            "CREATE INDEX IF NOT EXISTS idx_category ON posts (category, status, published_at DESC);",
            "CREATE INDEX IF NOT EXISTS idx_author ON posts (user_id);",

            // 4. post_stats
            "CREATE TABLE IF NOT EXISTS post_stats (
                post_id INTEGER PRIMARY KEY,
                views INTEGER NOT NULL DEFAULT 0,
                FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
            );",

            // 5. post_revisions
            "CREATE TABLE IF NOT EXISTS post_revisions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                post_id INTEGER NOT NULL,
                editor_id INTEGER NOT NULL,
                base_version INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft', 'pending_review', 'applied', 'superseded')),
                payload_json TEXT NOT NULL,
                content_html TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                FOREIGN KEY (editor_id) REFERENCES users (id) ON DELETE RESTRICT
            );",
            "CREATE INDEX IF NOT EXISTS idx_revision_post ON post_revisions (post_id, id);",

            // 6. user_reset_tokens
            "CREATE TABLE IF NOT EXISTS user_reset_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                purpose TEXT NOT NULL CHECK(purpose IN ('activation', 'password_reset')),
                expires_at TEXT NOT NULL,
                used_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            );",
            "CREATE INDEX IF NOT EXISTS idx_reset_user ON user_reset_tokens (user_id);",
            "CREATE INDEX IF NOT EXISTS idx_reset_expiry ON user_reset_tokens (expires_at);",

            // 7. media
            "CREATE TABLE IF NOT EXISTS media (
                id TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL,
                mime_type TEXT NOT NULL,
                file_size INTEGER NOT NULL,
                variants_manifest TEXT NOT NULL,
                is_finalized INTEGER NOT NULL DEFAULT 0,
                alt_text TEXT NULL,
                caption TEXT NULL,
                ai_tags TEXT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
            );",
            "CREATE INDEX IF NOT EXISTS idx_media_user ON media (user_id);",
            "CREATE INDEX IF NOT EXISTS idx_media_created ON media (created_at DESC);",

            // 8. media_refs
            "CREATE TABLE IF NOT EXISTS media_refs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                media_id TEXT NOT NULL,
                post_id INTEGER NOT NULL,
                revision_id INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                UNIQUE (media_id, post_id, revision_id),
                FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE,
                FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
            );",
            "CREATE INDEX IF NOT EXISTS idx_ref_post ON media_refs (post_id);",

            // 9. view_dedupe
            "CREATE TABLE IF NOT EXISTS view_dedupe (
                post_id INTEGER NOT NULL,
                ip_hash TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                PRIMARY KEY (post_id, ip_hash)
            );",
            "CREATE INDEX IF NOT EXISTS idx_view_expiry ON view_dedupe (expires_at);",

            // 10. cache_purge_jobs
            "CREATE TABLE IF NOT EXISTS cache_purge_jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                post_id INTEGER NULL,
                event TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'completed', 'failed')),
                attempts INTEGER NOT NULL DEFAULT 0,
                next_run_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                lease_expires_at TEXT NULL,
                last_error TEXT NULL,
                completed_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",
            "CREATE INDEX IF NOT EXISTS idx_purge_queue ON cache_purge_jobs (status, next_run_at);",

            // 11. migration_map
            "CREATE TABLE IF NOT EXISTS migration_map (
                source TEXT NOT NULL,
                entity_type TEXT NOT NULL,
                source_id TEXT NOT NULL,
                target_id TEXT NOT NULL,
                checksum TEXT NULL,
                status TEXT NOT NULL DEFAULT 'completed',
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                PRIMARY KEY (source, entity_type, source_id)
            );",

            // 12. redirects
            "CREATE TABLE IF NOT EXISTS redirects (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                old_path TEXT NOT NULL,
                path_hash TEXT NOT NULL UNIQUE,
                target_path TEXT NOT NULL,
                status_code INTEGER NOT NULL DEFAULT 301,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",

            // 13. pages
            "CREATE TABLE IF NOT EXISTS pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                slug TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                content_html TEXT NOT NULL,
                featured_image TEXT NULL,
                seo_title TEXT NULL,
                seo_description TEXT NULL,
                focus_keyword TEXT NULL,
                discover_title TEXT NULL,
                status TEXT NOT NULL DEFAULT 'published',
                views INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                updated_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",
            "CREATE INDEX IF NOT EXISTS idx_page_status_slug ON pages (status, slug);",

            // 14. settings
            "CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT NULL,
                created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                updated_at TEXT NOT NULL DEFAULT (DATETIME('now'))
            );",

            // 15. índice em media.original_name
            "CREATE INDEX IF NOT EXISTS idx_media_original_name ON media (original_name);",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        self::ensureRevisionsSchema($pdo, 'sqlite');
        self::ensureViewDedupeSchema($pdo, 'sqlite');
        self::ensureMediaAiSchema($pdo, 'sqlite');
        self::ensureMediaVariantsSchema($pdo, 'sqlite');
        self::ensureDiscoverSeoSchema($pdo, 'sqlite');
    }

    /**
     * Garante que o status 'superseded' e demais estados de post_revisions sejam aceitos nos dois bancos.
     * Auto-migra tabelas existentes sem perda de dados.
     */
    public static function ensureRevisionsSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        $ownsTransaction = false;
        $foreignKeys = null;
        try {
            if ($driver === 'sqlite') {
                $revTable = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'post_revisions'")->fetch();
                if ($revTable && !empty($revTable['sql']) && !str_contains($revTable['sql'], "'superseded'")) {
                    if ($pdo->inTransaction()) {
                        throw new RuntimeException('Migre post_revisions antes de iniciar a transação editorial.');
                    }
                    $foreignKeys = (int)$pdo->query('PRAGMA foreign_keys')->fetchColumn();
                    $pdo->exec('PRAGMA foreign_keys = OFF;');
                    $pdo->beginTransaction();
                    $ownsTransaction = true;
                    $pdo->exec("CREATE TABLE post_revisions_new (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        post_id INTEGER NOT NULL,
                        editor_id INTEGER NOT NULL,
                        base_version INTEGER NOT NULL,
                        status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft', 'pending_review', 'applied', 'superseded')),
                        payload_json TEXT NOT NULL,
                        content_html TEXT NOT NULL,
                        created_at TEXT NOT NULL DEFAULT (DATETIME('now')),
                        FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
                        FOREIGN KEY (editor_id) REFERENCES users (id) ON DELETE RESTRICT
                    );");
                    $pdo->exec("INSERT INTO post_revisions_new (id, post_id, editor_id, base_version, status, payload_json, content_html, created_at)
                                SELECT id, post_id, editor_id, base_version, status, payload_json, content_html, created_at FROM post_revisions;");
                    $pdo->exec("DROP TABLE post_revisions;");
                    $pdo->exec("ALTER TABLE post_revisions_new RENAME TO post_revisions;");
                    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_revision_post ON post_revisions (post_id, id);");
                    $pdo->commit();
                    $ownsTransaction = false;
                }
            } else {
                $col = $pdo->query("SHOW COLUMNS FROM post_revisions LIKE 'status'")->fetch();
                if ($col && !empty($col['Type']) && !str_contains($col['Type'], "'superseded'")) {
                    if ($pdo->inTransaction()) {
                        throw new RuntimeException('Migre post_revisions antes de iniciar a transação editorial.');
                    }
                    $pdo->exec("ALTER TABLE post_revisions MODIFY COLUMN status ENUM('draft', 'pending_review', 'applied', 'superseded') NOT NULL DEFAULT 'draft'");
                }
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            if ($foreignKeys !== null) {
                $pdo->exec('PRAGMA foreign_keys = ' . $foreignKeys);
            }
        }
    }

    /**
     * Garante que a tabela view_dedupe suporte IDs de páginas e posts (post_id assinado e sem FK para posts).
     * Auto-migra tabelas existentes sem perda de dados.
     */
    public static function ensureViewDedupeSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        $ownsTransaction = false;
        $foreignKeys = null;
        try {
            if ($driver === 'sqlite') {
                $dedupeTable = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'view_dedupe'")->fetch();
                if ($dedupeTable && !empty($dedupeTable['sql']) && str_contains($dedupeTable['sql'], 'FOREIGN KEY')) {
                    if ($pdo->inTransaction()) {
                        throw new RuntimeException('Migre view_dedupe antes de iniciar a transação.');
                    }
                    $foreignKeys = (int)$pdo->query('PRAGMA foreign_keys')->fetchColumn();
                    $pdo->exec('PRAGMA foreign_keys = OFF;');
                    $pdo->beginTransaction();
                    $ownsTransaction = true;
                    $pdo->exec("CREATE TABLE view_dedupe_new (
                        post_id INTEGER NOT NULL,
                        ip_hash TEXT NOT NULL,
                        expires_at TEXT NOT NULL,
                        PRIMARY KEY (post_id, ip_hash)
                    );");
                    $pdo->exec("INSERT INTO view_dedupe_new (post_id, ip_hash, expires_at)
                                SELECT post_id, ip_hash, expires_at FROM view_dedupe;");
                    $pdo->exec("DROP TABLE view_dedupe;");
                    $pdo->exec("ALTER TABLE view_dedupe_new RENAME TO view_dedupe;");
                    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_view_expiry ON view_dedupe (expires_at);");
                    $pdo->commit();
                    $ownsTransaction = false;
                }
            } else {
                // MySQL / MariaDB
                $tableExists = $pdo->query("SHOW TABLES LIKE 'view_dedupe'")->fetch();
                if ($tableExists) {
                    try {
                        $fk = $pdo->query(
                            "SELECT CONSTRAINT_NAME 
                             FROM information_schema.TABLE_CONSTRAINTS 
                             WHERE TABLE_SCHEMA = DATABASE() 
                               AND TABLE_NAME = 'view_dedupe' 
                               AND CONSTRAINT_TYPE = 'FOREIGN KEY'
                             LIMIT 1"
                        )->fetchColumn();
                        if ($fk) {
                            $pdo->exec("ALTER TABLE view_dedupe DROP FOREIGN KEY `{$fk}`");
                        }
                    } catch (\Throwable) {
                        // Ignora se não existir
                    }

                    try {
                        $col = $pdo->query("SHOW COLUMNS FROM view_dedupe LIKE 'post_id'")->fetch();
                        if ($col && (str_contains(strtolower($col['Type']), 'unsigned') || !str_contains(strtolower($col['Type']), 'bigint'))) {
                            $pdo->exec("ALTER TABLE view_dedupe MODIFY COLUMN post_id BIGINT NOT NULL");
                        }
                    } catch (\Throwable) {
                        // Ignora se já estiver modificado
                    }
                }
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            if ($foreignKeys !== null) {
                $pdo->exec('PRAGMA foreign_keys = ' . $foreignKeys);
            }
        }
    }

    /**
     * Garante a presença das colunas alt_text, caption e ai_tags na tabela media nos dois bancos.
     * Auto-migra tabelas existentes sem perda de dados.
     */
    public static function ensureMediaAiSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        try {
            if ($driver === 'sqlite') {
                $cols = $pdo->query("PRAGMA table_info(media)")->fetchAll(PDO::FETCH_ASSOC);
                $existingCols = array_column($cols, 'name');

                if (!in_array('alt_text', $existingCols, true)) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN alt_text TEXT NULL;");
                }
                if (!in_array('caption', $existingCols, true)) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN caption TEXT NULL;");
                }
                if (!in_array('ai_tags', $existingCols, true)) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN ai_tags TEXT NULL;");
                }
            } else {
                $existing = $pdo->query("SHOW COLUMNS FROM media LIKE 'alt_text'")->fetch();
                if (!$existing) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN alt_text VARCHAR(255) NULL AFTER is_finalized");
                }
                $existingCap = $pdo->query("SHOW COLUMNS FROM media LIKE 'caption'")->fetch();
                if (!$existingCap) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN caption VARCHAR(500) NULL AFTER alt_text");
                }
                $existingTags = $pdo->query("SHOW COLUMNS FROM media LIKE 'ai_tags'")->fetch();
                if (!$existingTags) {
                    $pdo->exec("ALTER TABLE media ADD COLUMN ai_tags VARCHAR(500) NULL AFTER caption");
                }
            }
        } catch (\Throwable $e) {
            error_log('[Schema] ensureMediaAiSchema error: ' . $e->getMessage());
        }
    }

    /**
     * Garante a criação da tabela media_variants e a coluna featured_media_id na tabela posts.
     * Auto-migra tabelas existentes sem indisponibilidade ou perda de dados.
     */
    public static function ensureMediaVariantsSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        try {
            if ($driver === 'sqlite') {
                $pdo->exec("CREATE TABLE IF NOT EXISTS media_variants (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    media_id TEXT NOT NULL,
                    url_path TEXT NOT NULL UNIQUE,
                    FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
                );");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_media_variant_mid ON media_variants (media_id);");
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_media_variant_url ON media_variants (url_path);");

                $cols = $pdo->query("PRAGMA table_info(posts)")->fetchAll(PDO::FETCH_ASSOC);
                $existingCols = array_column($cols, 'name');
                if (!in_array('featured_media_id', $existingCols, true)) {
                    $pdo->exec("ALTER TABLE posts ADD COLUMN featured_media_id TEXT NULL;");
                    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_featured_media ON posts (featured_media_id);");
                }
            } else {
                // MariaDB / MySQL
                $pdo->exec("CREATE TABLE IF NOT EXISTS `media_variants` (
                    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `media_id` VARCHAR(32) NOT NULL,
                    `url_path` VARCHAR(255) NOT NULL,
                    UNIQUE KEY `uq_media_variant_url` (`url_path`),
                    INDEX `idx_media_variant_mid` (`media_id`),
                    CONSTRAINT `fk_media_variants_media` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

                $hasCol = $pdo->query("SHOW COLUMNS FROM posts LIKE 'featured_media_id'")->fetch();
                if (!$hasCol) {
                    $pdo->exec("ALTER TABLE posts ADD COLUMN featured_media_id VARCHAR(32) NULL AFTER featured_image");
                    $pdo->exec("ALTER TABLE posts ADD INDEX idx_featured_media (featured_media_id)");
                }
            }
        } catch (\Throwable $e) {
            error_log('[Schema] ensureMediaVariantsSchema error: ' . $e->getMessage());
        }
    }

    /**
     * Garante a criação do índice FULLTEXT na tabela media para busca instantânea.
     * Executado em setup/instalação CLI após a garantia das colunas alt_text, caption e ai_tags.
     */
    public static function ensureMediaFulltextSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        if ($driver !== 'mysql') {
            return;
        }
        try {
            $hasFulltext = $pdo->query("SHOW INDEX FROM media WHERE Key_name = 'idx_media_fulltext'")->fetch();
            if (!$hasFulltext) {
                $pdo->exec("ALTER TABLE media ADD FULLTEXT INDEX idx_media_fulltext (original_name, alt_text, caption, ai_tags)");
            }
        } catch (\Throwable $e) {
            error_log('[Schema] ensureMediaFulltextSchema error: ' . $e->getMessage());
        }
    }

    /**
     * Garante de forma idempotente as colunas de E-E-A-T de autores (`users`) e
     * recursos de Discover/AI Overviews (`posts`) em MySQL/MariaDB e SQLite.
     */
    public static function ensureDiscoverSeoSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        static $checked = false;
        if ($checked && PHP_SAPI !== 'cli') {
            return;
        }
        $checked = true;

        try {
            if ($driver === 'sqlite') {
                $stmtUsers = $pdo->query("PRAGMA table_info(users)");
                if ($stmtUsers !== false) {
                    $userCols = array_column($stmtUsers->fetchAll(PDO::FETCH_ASSOC), 'name');
                    foreach (['job_title', 'social_x', 'social_linkedin', 'social_instagram'] as $col) {
                        if (!in_array($col, $userCols, true)) {
                            $pdo->exec("ALTER TABLE users ADD COLUMN {$col} TEXT NULL;");
                        }
                    }
                }

                $stmtPosts = $pdo->query("PRAGMA table_info(posts)");
                if ($stmtPosts !== false) {
                    $postCols = array_column($stmtPosts->fetchAll(PDO::FETCH_ASSOC), 'name');
                    foreach (['discover_title', 'key_takeaways'] as $col) {
                        if (!in_array($col, $postCols, true)) {
                            $pdo->exec("ALTER TABLE posts ADD COLUMN {$col} TEXT NULL;");
                        }
                    }
                }
            } else {
                $userSpecs = [
                    'job_title' => 'VARCHAR(120) NULL AFTER avatar',
                    'social_x' => 'VARCHAR(255) NULL AFTER job_title',
                    'social_linkedin' => 'VARCHAR(255) NULL AFTER social_x',
                    'social_instagram' => 'VARCHAR(255) NULL AFTER social_linkedin',
                ];
                foreach ($userSpecs as $col => $def) {
                    $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE '{$col}'");
                    if ($stmt !== false && !$stmt->fetch()) {
                        $pdo->exec("ALTER TABLE users ADD COLUMN `{$col}` {$def}");
                    }
                }

                $postSpecs = [
                    'discover_title' => 'VARCHAR(255) NULL AFTER focus_keyword',
                    'key_takeaways' => 'TEXT NULL AFTER discover_title',
                ];
                foreach ($postSpecs as $col => $def) {
                    $stmt = $pdo->query("SHOW COLUMNS FROM posts LIKE '{$col}'");
                    if ($stmt !== false && !$stmt->fetch()) {
                        $pdo->exec("ALTER TABLE posts ADD COLUMN `{$col}` {$def}");
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[Schema] ensureDiscoverSeoSchema error: ' . $e->getMessage());
        }
        self::ensurePagesSeoSchema($pdo, $driver);
    }

    /**
     * Garante de forma idempotente as colunas de SEO/Discover (`focus_keyword`, `discover_title`)
     * na tabela `pages` em MySQL/MariaDB e SQLite.
     */
    public static function ensurePagesSeoSchema(PDO $pdo, string $driver = 'mysql'): void
    {
        static $checkedPages = false;
        if ($checkedPages && PHP_SAPI !== 'cli') {
            return;
        }
        $checkedPages = true;

        try {
            if ($driver === 'sqlite') {
                $stmtPages = $pdo->query("PRAGMA table_info(pages)");
                if ($stmtPages !== false) {
                    $pageCols = array_column($stmtPages->fetchAll(PDO::FETCH_ASSOC), 'name');
                    foreach (['focus_keyword', 'discover_title'] as $col) {
                        if (!in_array($col, $pageCols, true)) {
                            $pdo->exec("ALTER TABLE pages ADD COLUMN {$col} TEXT NULL;");
                        }
                    }
                }
            } else {
                $pageSpecs = [
                    'focus_keyword' => 'VARCHAR(255) NULL AFTER seo_description',
                    'discover_title' => 'VARCHAR(255) NULL AFTER focus_keyword',
                ];
                foreach ($pageSpecs as $col => $def) {
                    $stmt = $pdo->query("SHOW COLUMNS FROM pages LIKE '{$col}'");
                    if ($stmt !== false && !$stmt->fetch()) {
                        $pdo->exec("ALTER TABLE pages ADD COLUMN `{$col}` {$def}");
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[Schema] ensurePagesSeoSchema error: ' . $e->getMessage());
        }
    }
}
