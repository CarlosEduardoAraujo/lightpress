<?php
declare(strict_types=1);

/**
 * LightPress / SpeedPress - Testes Automatizados de Feeds RSS e Google News Sitemap
 */

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/Router.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Schema.php';
require_once __DIR__ . '/../core/Security.php';
require_once __DIR__ . '/../core/ImageProcessor.php';

use LightPress\Core\Database;
use LightPress\Core\Schema;

$pdo = Database::getConnection();
Schema::install($pdo, 'sqlite');

echo "========================================================\n";
echo "   LightPress - Testes de Feeds RSS & Google News       \n";
echo "========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(string $description, bool $condition): void {
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$description}\n";
        $failCount++;
    }
}

// Configuração de ambiente de teste em memória ou mock
$nowUtc = gmdate('Y-m-d H:i:s');
$recentPostTime = gmdate('Y-m-d H:i:s', time() - 3600); // 1h atrás
$oldPostTime = gmdate('Y-m-d H:i:s', time() - (50 * 3600)); // 50h atrás (fora da janela de 48h)

// Helper para disparar buffer e capturar output
function captureRoute(string $method, string $uri): array {
    global $config;
    $GLOBALS['lightpress_testing'] = true;
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $uri;

    $oldDisplay = ini_get('display_errors');
    ini_set('display_errors', '0');

    ob_start();
    require dirname(__DIR__) . '/public/index.php';
    $output = ob_get_clean();

    ini_set('display_errors', $oldDisplay);

    $code = http_response_code();
    $redirect = isset($router) ? $router->getLastRedirect() : null;

    if ($redirect !== null && isset($redirect['status'])) {
        $status = (int)$redirect['status'];
    } else {
        $is404 = $code === 404 || str_contains($output, 'Página Não Encontrada') || str_contains($output, '404');
        $status = $is404 ? 404 : ($code ?: 200);
    }

    // Extrai o conteúdo XML puro a partir da declaração <?xml
    $xmlPos = strpos($output, '<?xml');
    if ($xmlPos !== false) {
        $output = substr($output, $xmlPos);
    }

    return ['status' => $status, 'body' => trim($output), 'redirect' => $redirect];
}

// -------------------------------------------------------------
// 1. Inserir ou garantir dados de teste com segurança
// -------------------------------------------------------------
$testCatSlug = 'teste-feed-cat';
Database::query(
    Database::getDriver() === 'sqlite'
        ? "INSERT OR IGNORE INTO categories (name, slug, is_active) VALUES ('Categoria Teste', ?, 1)"
        : "INSERT IGNORE INTO categories (name, slug, is_active) VALUES ('Categoria Teste', ?, 1)",
    [$testCatSlug]
);

// Obter ID de usuário válido
$userId = (int)Database::fetchValue("SELECT id FROM users LIMIT 1");
if (!$userId) {
    Database::query(
        "INSERT INTO users (name, username, email, password_hash, role, is_active) 
         VALUES ('Repórter Teste', 'reporter_test', 'reporter@test.com', 'dummy_hash', 'author', 1)"
    );
    $userId = (int)Database::fetchValue("SELECT id FROM users WHERE username = 'reporter_test'");
}

// Matéria recente (dentro das 48h) com links e imagem relativos no corpo
Database::query("DELETE FROM posts WHERE slug = 'materia-recente-teste'");
Database::query(
    "INSERT INTO posts (user_id, slug, title, summary, content_json, content_html, category, status, featured_image, published_at, updated_at)
     VALUES (?, 'materia-recente-teste', 'Matéria Recente Teste', 'Resumo da matéria recente', '[]', '<p>Texto com <a href=\"/outra-materia/\">link interno</a> e <img src=\"/uploads/2026/11/inline.webp\" srcset=\"/uploads/2026/11/inline-600.webp 600w, /uploads/2026/11/inline.webp 1200w\" alt=\"Inline\"></p>', ?, 'published', '/uploads/2026/11/foto-teste.webp', ?, ?)",
    [$userId, $testCatSlug, $recentPostTime, $recentPostTime]
);

// Matéria antiga (50h atrás - fora dos news sitemaps)
Database::query("DELETE FROM posts WHERE slug = 'materia-antiga-teste'");
Database::query(
    "INSERT INTO posts (user_id, slug, title, summary, content_json, content_html, category, status, featured_image, published_at, updated_at)
     VALUES (?, 'materia-antiga-teste', 'Matéria Antiga Teste', 'Resumo da matéria antiga', '[]', '<p>Texto da matéria antiga</p>', ?, 'published', '/uploads/2026/11/foto-antiga.webp', ?, ?)",
    [$userId, $testCatSlug, $oldPostTime, $oldPostTime]
);

// -------------------------------------------------------------
// 2. Testar Feed RSS Geral (/feed.xml)
// -------------------------------------------------------------
echo "[1] Testando Feed RSS Geral (/feed.xml)\n";
$resFeed = captureRoute('GET', '/feed.xml');
assertTest("Rota /feed.xml responde com status 200", $resFeed['status'] === 200);

$xmlFeed = @simplexml_load_string($resFeed['body']);
assertTest("/feed.xml retorna XML válido", $xmlFeed !== false);
assertTest("/feed.xml declara versão 2.0", (string)$xmlFeed['version'] === '2.0');

// Verificar namespaces
$namespaces = $xmlFeed ? $xmlFeed->getNamespaces(true) : [];
assertTest("/feed.xml declara namespace atom", isset($namespaces['atom']));
assertTest("/feed.xml declara namespace content", isset($namespaces['content']));
assertTest("/feed.xml declara namespace media", isset($namespaces['media']));
assertTest("/feed.xml declara namespace dc", isset($namespaces['dc']));

// Verificar presença de matérias no feed
$body = $resFeed['body'];
assertTest("/feed.xml contém título da matéria recente", str_contains($body, 'Matéria Recente Teste'));
assertTest("/feed.xml contém enclosure com type='image/webp'", str_contains($body, 'type="image/webp"'));
assertTest("/feed.xml contém <dc:creator>", str_contains($body, '<dc:creator>'));
assertTest("/feed.xml contém <content:encoded>", str_contains($body, '<content:encoded>'));
assertTest("/feed.xml contém <atom:link rel=\"hub\"> para PubSubHubbub", str_contains($body, 'href="https://pubsubhubbub.appspot.com/" rel="hub"'));
assertTest("/feed.xml contém <atom:link rel=\"self\">", str_contains($body, 'rel="self" type="application/rss+xml"'));
assertTest("/feed.xml contém <lastBuildDate> válido", isset($xmlFeed->channel->lastBuildDate) && strtotime((string)$xmlFeed->channel->lastBuildDate) !== false);

$testOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'http://localhost:8080'), '/');
assertTest("/feed.xml converte href relativo em URL absoluta no content:encoded", str_contains($body, 'href="' . $testOrigin . '/outra-materia/"'));
assertTest("/feed.xml converte src relativo em URL absoluta no content:encoded", str_contains($body, 'src="' . $testOrigin . '/uploads/2026/11/inline.webp"'));
assertTest("/feed.xml converte srcset relativo em URLs absolutas no content:encoded", str_contains($body, 'srcset="' . $testOrigin . '/uploads/2026/11/inline-600.webp 600w, ' . $testOrigin . '/uploads/2026/11/inline.webp 1200w"'));

// -------------------------------------------------------------
// 2b. Testar Redirecionamento Canônico (/feed/ -> /feed.xml)
// -------------------------------------------------------------
echo "\n[1b] Testando Redirecionamento Canônico de /feed/ para /feed.xml\n";
$resFeedSlash = captureRoute('GET', '/feed/');
assertTest("Rota /feed/ responde com redirecionamento canônico 301", $resFeedSlash['status'] === 301);
assertTest("Redirecionamento de /feed/ aponta para /feed.xml", ($resFeedSlash['redirect']['url'] ?? '') === '/feed.xml');

// -------------------------------------------------------------
// 2c. Testar Redirecionamento Canônico (/feed -> /feed.xml) sem cadeia
// -------------------------------------------------------------
echo "\n[1c] Testando Redirecionamento Canônico direto de /feed para /feed.xml\n";
$resFeedNoSlash = captureRoute('GET', '/feed');
assertTest("Rota /feed responde com redirecionamento canônico 301", $resFeedNoSlash['status'] === 301);
assertTest("Redirecionamento de /feed aponta diretamente para /feed.xml", ($resFeedNoSlash['redirect']['url'] ?? '') === '/feed.xml');

// -------------------------------------------------------------
// 2d. Testar Rotas Administrativas (/admin/ e /admin - ARCH-01)
// -------------------------------------------------------------
echo "\n[1d] Testando Rotas Administrativas (/admin/ e /admin - ARCH-01)\n";
$resAdminSlash = captureRoute('GET', '/admin/');
assertTest("Rota /admin/ responde com status 302 (não sombreada por /{slug}/)", $resAdminSlash['status'] === 302);
assertTest("Rota /admin/ redireciona para /admin/login.php", ($resAdminSlash['redirect']['url'] ?? '') === '/admin/login.php');

$resAdminNoSlash = captureRoute('GET', '/admin');
assertTest("Rota /admin responde com redirecionamento canônico 301", $resAdminNoSlash['status'] === 301);
assertTest("Redirecionamento de /admin aponta para /admin/", ($resAdminNoSlash['redirect']['url'] ?? '') === '/admin/');

// -------------------------------------------------------------
// 3. Testar Feed RSS por Categoria (/categoria/{slug}/feed.xml)
// -------------------------------------------------------------
echo "\n[2] Testando Feed RSS Específico por Categoria\n";
$resCatFeed = captureRoute('GET', "/categoria/{$testCatSlug}/feed.xml");
assertTest("Rota /categoria/{slug}/feed.xml responde com 200", $resCatFeed['status'] === 200);

$xmlCatFeed = @simplexml_load_string($resCatFeed['body']);
assertTest("Feed de categoria retorna XML válido", $xmlCatFeed !== false);
assertTest("Feed de categoria inclui nome da categoria no canal", str_contains((string)$xmlCatFeed->channel->title, 'Categoria Teste'));
assertTest("Feed de categoria inclui matérias daquela categoria", str_contains($resCatFeed['body'], 'Matéria Recente Teste'));
assertTest("Feed de categoria inclui <atom:link rel=\"hub\">", str_contains($resCatFeed['body'], 'href="https://pubsubhubbub.appspot.com/" rel="hub"'));

$resCat404 = captureRoute('GET', "/categoria/categoria-inexistente-xyz/feed.xml");
assertTest("Feed de categoria inexistente retorna HTTP 404", $resCat404['status'] === 404);

$resCatFeedSlash = captureRoute('GET', "/categoria/{$testCatSlug}/feed/");
assertTest("Rota /categoria/{slug}/feed/ responde com 301 para /feed.xml", $resCatFeedSlash['status'] === 301 && ($resCatFeedSlash['redirect']['url'] ?? '') === "/categoria/{$testCatSlug}/feed.xml");

$resCatFeedNoSlash = captureRoute('GET', "/categoria/{$testCatSlug}/feed");
assertTest("Rota /categoria/{slug}/feed responde com 301 direto para /feed.xml", $resCatFeedNoSlash['status'] === 301 && ($resCatFeedNoSlash['redirect']['url'] ?? '') === "/categoria/{$testCatSlug}/feed.xml");

// -------------------------------------------------------------
// 3b. Testar Tabelas Markdown GFM no ApiPublisher\MarkdownParser
// -------------------------------------------------------------
echo "\n[2b] Testando Conversão de Tabelas Markdown GFM\n";
require_once __DIR__ . '/../plugins/api-publisher/src/MarkdownParser.php';
$mdTable = "| Superpoder | Pilotos | Efeito |\n| --- | :---: | ---: |\n| **Boost** | Di Grassi | +50 kW |\n| *Freeze* | Câmara | [Detalhes](/regras/) |";
$parsedTable = \LightPress\Plugin\ApiPublisher\MarkdownParser::parse($mdTable);
assertTest("MarkdownParser converte tabela GFM em <table><thead><tbody>", str_contains($parsedTable, '<table><thead><tr>') && str_contains($parsedTable, '<tbody><tr>'));
assertTest("MarkdownParser gera células <th scope=\"col\"> e <td>", str_contains($parsedTable, '<th scope="col">Superpoder</th>') && str_contains($parsedTable, '<td><strong>Boost</strong></td>'));
assertTest("MarkdownParser preserva formatação inline e links nas células", str_contains($parsedTable, '<td><em>Freeze</em></td>') && str_contains($parsedTable, '<a href="/regras/">Detalhes</a>'));

// -------------------------------------------------------------
// 4. Testar Google News XML Sitemap (/sitemap-news.xml)
// -------------------------------------------------------------
echo "\n[3] Testando Google News XML Sitemap (/sitemap-news.xml - Regra das 48 Horas)\n";
$resNewsSitemap = captureRoute('GET', '/sitemap-news.xml');
assertTest("Rota /sitemap-news.xml responde com status 200", $resNewsSitemap['status'] === 200);

$xmlNews = @simplexml_load_string($resNewsSitemap['body']);
assertTest("/sitemap-news.xml retorna XML válido", $xmlNews !== false);

$newsNamespaces = $xmlNews ? $xmlNews->getNamespaces(true) : [];
assertTest("/sitemap-news.xml declara namespace news", isset($newsNamespaces['news']));
assertTest("/sitemap-news.xml declara namespace image", isset($newsNamespaces['image']));

$newsBody = $resNewsSitemap['body'];
assertTest("Artigo publicado há 1h (<= 48h) ESTÁ PRESENTE no news sitemap", str_contains($newsBody, 'materia-recente-teste'));
assertTest("Artigo publicado há 50h (> 48h) NÃO ESTÁ PRESENTE no news sitemap", !str_contains($newsBody, 'materia-antiga-teste'));
assertTest("/sitemap-news.xml contém tag <news:publication>", str_contains($newsBody, '<news:publication>'));
assertTest("/sitemap-news.xml usa código ISO 639 <news:language>pt</news:language>", str_contains($newsBody, '<news:language>pt</news:language>'));
assertTest("/sitemap-news.xml contém tag <news:publication_date>", str_contains($newsBody, '<news:publication_date>'));
assertTest("/sitemap-news.xml contém tag <image:image>", str_contains($newsBody, '<image:image>'));
assertTest("/sitemap-news.xml não emite tag descontinuada <image:title>", !str_contains($newsBody, '<image:title>'));

// -------------------------------------------------------------
// 5. Testar Sitemap Índice (/sitemap.xml) por Tipo de Tema (com e sem Blog)
// -------------------------------------------------------------
echo "\n[4] Testando Inclusão no Índice Mestre (/sitemap.xml - News vs. Corporate com/sem Blog)\n";
$originalActiveTheme = \LightPress\Core\ThemeManager::getActiveTheme();

\LightPress\Core\ThemeManager::activate('portal-noticias');
$resSitemap = captureRoute('GET', '/sitemap.xml');
assertTest("/sitemap.xml (tema news) inclui referência para /sitemap-news.xml", str_contains($resSitemap['body'], '/sitemap-news.xml'));

// Tema corporativo COM blog (artigos publicados presentes) -> DEVE incluir /sitemap-news.xml e /blog/
\LightPress\Core\ThemeManager::activate('empresa');
$resCorpWithBlog = captureRoute('GET', '/sitemap.xml');
$resCorpMainWithBlog = captureRoute('GET', '/sitemap-main.xml');
assertTest("/sitemap.xml (tema corporate COM blog) inclui /sitemap-news.xml", str_contains($resCorpWithBlog['body'], '/sitemap-news.xml'));
assertTest("/sitemap-main.xml (tema corporate COM blog) inclui /blog/", str_contains($resCorpMainWithBlog['body'], '/blog/</loc>'));

// Tema corporativo SEM blog (zero artigos publicados) -> NÃO deve incluir /sitemap-news.xml nem /blog/
$publishedRows = Database::fetchAll("SELECT id FROM posts WHERE status = 'published'");
$publishedIds = array_map(static fn(array $r): int => (int)$r['id'], $publishedRows);
try {
    Database::query("UPDATE posts SET status = 'draft' WHERE status = 'published'");
    \LightPress\Core\ObjectCache::flush();

    $resCorpNoBlog = captureRoute('GET', '/sitemap.xml');
    $resCorpMainNoBlog = captureRoute('GET', '/sitemap-main.xml');
    assertTest("/sitemap.xml (tema corporate SEM blog) omite /sitemap-news.xml", !str_contains($resCorpNoBlog['body'], '/sitemap-news.xml'));
    assertTest("/sitemap.xml (tema corporate SEM blog) omite /sitemap-posts-1.xml vazio", !str_contains($resCorpNoBlog['body'], '/sitemap-posts-1.xml'));
    assertTest("/sitemap-main.xml (tema corporate SEM blog) omite /blog/ vazio", !str_contains($resCorpMainNoBlog['body'], '/blog/</loc>'));
} finally {
    if ($publishedIds !== []) {
        $placeholders = implode(',', array_fill(0, count($publishedIds), '?'));
        Database::query("UPDATE posts SET status = 'published' WHERE id IN ({$placeholders})", $publishedIds);
    }
    \LightPress\Core\ThemeManager::activate($originalActiveTheme);
    \LightPress\Core\ObjectCache::flush();
}

// Limpeza de fixtures
Database::query("DELETE FROM posts WHERE slug IN ('materia-recente-teste', 'materia-antiga-teste')");
Database::query("DELETE FROM categories WHERE slug = ?", [$testCatSlug]);
\LightPress\Core\ObjectCache::flush();

echo "\n========================================================\n";
echo "Total de Testes: " . ($passCount + $failCount) . "\n";
echo "Aprovados:       {$passCount}\n";
echo "Falhas:          {$failCount}\n";
echo "\n";

if ($failCount === 0) {
    echo ">>> TODOS OS TESTES DE FEEDS E GOOGLE NEWS PASSARAM COM SUCESSO! <<<\n";
    exit(0);
} else {
    echo ">>> ALGUNS TESTES FALHARAM! <<<\n";
    exit(1);
}
