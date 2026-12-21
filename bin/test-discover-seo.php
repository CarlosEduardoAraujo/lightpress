<?php
declare(strict_types=1);

/**
 * Suíte de Testes Integrados - SEO Avançado, Discover, FAQPage, E-E-A-T e Freshness
 * Execução: php bin/test-discover-seo.php
 */

require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\ImageProcessor;
use LightPress\Core\MarkdownExporter;
use LightPress\Core\PostService;
use LightPress\Core\Router;
use LightPress\Core\Schema;
use LightPress\Core\Seo;

echo "========================================================\n";
echo "   Testes: Discover, FAQPage, E-E-A-T & @graph SEO      \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertDiscoverTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$desc}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$desc}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failed++;
    }
}

// -------------------------------------------------------------
// 1. Banco SQLite isolado em storage/test_discover.sqlite
// -------------------------------------------------------------
$tmpDb = dirname(__DIR__) . '/storage/test_discover_' . bin2hex(random_bytes(4)) . '.sqlite';
Database::init([
    'driver' => 'sqlite',
    'sqlite_path' => $tmpDb,
]);
$pdo = Database::getConnection();
Schema::install($pdo, 'sqlite');

// Verifica auto-migração idempotente
Schema::ensureDiscoverSeoSchema($pdo, 'sqlite');
$userCols = array_column($pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC), 'name');
$postCols = array_column($pdo->query("PRAGMA table_info(posts)")->fetchAll(PDO::FETCH_ASSOC), 'name');

assertDiscoverTest("Schema users possui job_title, social_x, social_linkedin, social_instagram",
    in_array('job_title', $userCols, true) && in_array('social_x', $userCols, true)
    && in_array('social_linkedin', $userCols, true) && in_array('social_instagram', $userCols, true)
);
assertDiscoverTest("Schema posts possui discover_title e key_takeaways",
    in_array('discover_title', $postCols, true) && in_array('key_takeaways', $postCols, true)
);

// Criar usuário autor
Database::query(
    "INSERT INTO users (name, username, email, password_hash, role, is_active, bio, job_title, social_x, social_linkedin)
     VALUES (?, ?, ?, ?, 'editor', 1, ?, ?, ?, ?)",
    ['Carlos Araújo', 'carlos', 'carlos@example.com', 'hash', 'Editor-chefe de F1.', 'Editor-Chefe', 'https://x.com/carlos', 'https://linkedin.com/in/carlos']
);
$userId = (int)Database::lastInsertId();

// -------------------------------------------------------------
// 2. BlockCompiler: FAQ <details>, rejeição de <div> sujo e extratores
// -------------------------------------------------------------
$faqHtmlInput = '<div class="sujo-word"><p>Introdução.</p></div>'
    . '<details class="lp-faq-item" onclick="alert(1)"><summary class="lp-faq-q">Que horas começa?</summary>'
    . '<div class="lp-faq-a"><p>Às 14h de Brasília.</p></div></details>'
    . '<details class="lp-faq-item"><summary class="lp-faq-q"></summary><div class="lp-faq-a"><p>Vazio</p></div></details>'
    . '<figure class="video-container"><iframe src="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></iframe></figure>';

$sanitized = BlockCompiler::sanitizeHtml($faqHtmlInput);
assertDiscoverTest("BlockCompiler desembrulha <div class='sujo-word'> comum", !str_contains($sanitized, 'sujo-word'));
assertDiscoverTest("BlockCompiler preserva <details class='lp-faq-item'> e <div class='lp-faq-a'>",
    str_contains($sanitized, '<details class="lp-faq-item">') && str_contains($sanitized, '<summary class="lp-faq-q">Que horas começa?</summary>') && str_contains($sanitized, '<div class="lp-faq-a">')
);
assertDiscoverTest("BlockCompiler remove onclick de <details>", !str_contains($sanitized, 'onclick'));
assertDiscoverTest("BlockCompiler poda <details> sem pergunta", !str_contains($sanitized, 'Vazio'));

$faqs = BlockCompiler::extractFaqsFromHtml($sanitized);
assertDiscoverTest("extractFaqsFromHtml extrai exatamente 1 FAQ válido", count($faqs) === 1 && $faqs[0]['question'] === 'Que horas começa?' && $faqs[0]['answer'] === 'Às 14h de Brasília.');

$ytIds = BlockCompiler::extractYouTubeIds($sanitized);
assertDiscoverTest("extractYouTubeIds extrai ID do YouTube", $ytIds === ['dQw4w9WgXcQ']);

// -------------------------------------------------------------
// 3. PostService: Freshness (is_significant_update) + key_takeaways + discover_title
// -------------------------------------------------------------
$ps = new PostService();
$revId = 0;
$postId = $ps->createPost([
    'title' => 'GP de São Paulo: horários e onde assistir',
    'discover_title' => 'A mudança em Interlagos que divide os pilotos',
    'key_takeaways' => ['Largada às 14h', 'Transmissão na Band', 'Previsão de chuva'],
    'summary' => 'Guia completo do GP de São Paulo.',
    'category' => 'geral',
    'tags' => 'Fórmula 1, Interlagos',
    'content_html' => $sanitized,
], $userId, $revId);

$ps->publishOrUpdate($postId, [
    'title' => 'GP de São Paulo: horários e onde assistir',
    'discover_title' => 'A mudança em Interlagos que divide os pilotos',
    'key_takeaways' => ['Largada às 14h', 'Transmissão na Band', 'Previsão de chuva'],
    'summary' => 'Guia completo do GP de São Paulo.',
    'category' => 'geral',
    'tags' => 'Fórmula 1, Interlagos',
    'content_html' => $sanitized,
    'published_at' => '2026-11-01 12:00:00',
], $userId, 1, $revId);

$pubRow = Database::fetchOne("SELECT * FROM posts WHERE id = ?", [$postId]);
assertDiscoverTest("Post publicado gravou discover_title e key_takeaways",
    ($pubRow['discover_title'] ?? '') === 'A mudança em Interlagos que divide os pilotos'
    && count(PostService::parseKeyTakeaways($pubRow['key_takeaways'] ?? null)) === 3
);
$initialUpdatedAt = (string)$pubRow['updated_at'];

// Edição cosmética (is_significant_update = false)
$ps->publishOrUpdate($postId, [
    'title' => 'GP de São Paulo: horários e onde assistir (corrigido)',
    'discover_title' => 'A mudança em Interlagos que divide os pilotos',
    'key_takeaways' => ['Largada às 14h', 'Transmissão na Band', 'Previsão de chuva'],
    'summary' => 'Guia completo do GP de São Paulo.',
    'category' => 'geral',
    'tags' => 'Fórmula 1, Interlagos',
    'content_html' => $sanitized,
    'is_significant_update' => false,
], $userId, (int)$pubRow['version']);

$afterTypoRow = Database::fetchOne("SELECT updated_at, version FROM posts WHERE id = ?", [$postId]);
assertDiscoverTest("Correção ortográfica (is_significant_update=false) preserva updated_at anterior",
    (string)$afterTypoRow['updated_at'] === $initialUpdatedAt && (int)$afterTypoRow['version'] === (int)$pubRow['version'] + 1
);

// Atualização relevante (is_significant_update = true)
$ps->publishOrUpdate($postId, [
    'title' => 'GP de São Paulo: horários atualizados após chuva',
    'discover_title' => 'A mudança em Interlagos que divide os pilotos',
    'key_takeaways' => ['Largada às 14h', 'Transmissão na Band', 'Previsão de chuva'],
    'summary' => 'Guia completo do GP de São Paulo.',
    'category' => 'geral',
    'tags' => 'Fórmula 1, Interlagos',
    'content_html' => $sanitized,
    'is_significant_update' => true,
], $userId, (int)$afterTypoRow['version']);

$afterMajorRow = Database::fetchOne("SELECT updated_at FROM posts WHERE id = ?", [$postId]);
assertDiscoverTest("Atualização relevante (is_significant_update=true) atualiza updated_at",
    (string)$afterMajorRow['updated_at'] !== $initialUpdatedAt
);

// -------------------------------------------------------------
// 4. Seo::renderMetaTags & Seo::renderJsonLd (@graph completo)
// -------------------------------------------------------------
$appConfig = [
    'app' => [
        'name' => 'SpeedRacing',
        'description' => 'Portal de Automobilismo',
        'canonical_origin' => 'https://www.speedracing.com.br',
        'favicon' => '/uploads/logo.webp',
    ],
];

$fullPost = Database::fetchOne(
    "SELECT p.*, u.name as author_name, u.username as author_username, u.avatar as author_avatar, u.bio as author_bio,
            u.job_title as author_job_title, u.social_x as author_social_x, u.social_linkedin as author_social_linkedin, u.social_instagram as author_social_instagram
     FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?",
    [$postId]
);

$metaHtml = Seo::renderMetaTags($fullPost, $appConfig);
assertDiscoverTest("Seo::renderMetaTags usa discover_title no og:title",
    str_contains($metaHtml, '<meta property="og:title" content="A mudança em Interlagos que divide os pilotos">')
);

$jsonLdHtml = Seo::renderJsonLd($fullPost, $appConfig);
preg_match('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $jsonLdHtml, $m);
$decoded = isset($m[1]) ? json_decode($m[1], true) : null;
$graphTypes = is_array($decoded['@graph'] ?? null) ? array_column($decoded['@graph'], '@type') : [];

assertDiscoverTest("JSON-LD emite @graph com WebSite, NewsMediaOrganization/Organization, BreadcrumbList, NewsArticle, FAQPage e VideoObject",
    in_array('WebSite', $graphTypes, true)
    && (in_array('NewsMediaOrganization', $graphTypes, true) || in_array('Organization', $graphTypes, true))
    && in_array('BreadcrumbList', $graphTypes, true)
    && in_array('NewsArticle', $graphTypes, true)
    && in_array('FAQPage', $graphTypes, true)
    && in_array('VideoObject', $graphTypes, true)
);

$websiteNode = null;
$orgNode = null;
$newsNode = null;
$videoNode = null;
foreach ($decoded['@graph'] ?? [] as $node) {
    if (($node['@type'] ?? '') === 'WebSite') $websiteNode = $node;
    if (in_array($node['@type'] ?? '', ['NewsMediaOrganization', 'Organization'], true)) $orgNode = $node;
    if (($node['@type'] ?? '') === 'NewsArticle') $newsNode = $node;
    if (($node['@type'] ?? '') === 'VideoObject') $videoNode = $node;
}

assertDiscoverTest("WebSite e NewsArticle declaram inLanguage=pt-BR",
    ($websiteNode['inLanguage'] ?? '') === 'pt-BR'
    && ($newsNode['inLanguage'] ?? '') === 'pt-BR'
);

assertDiscoverTest("Publisher logo inclui width e height explícitos no ImageObject",
    empty($orgNode['logo']) || (!empty($orgNode['logo']['width']) && !empty($orgNode['logo']['height']))
);

assertDiscoverTest("NewsMediaOrganization inclui sameAs, masthead e publishingPrinciples quando disponíveis",
    ($orgNode['@type'] ?? '') !== 'NewsMediaOrganization'
    || (
        !empty($orgNode['sameAs'])
        && ($orgNode['masthead'] ?? '') === 'https://www.speedracing.com.br/nossa-equipe/'
        && ($orgNode['publishingPrinciples'] ?? '') === 'https://www.speedracing.com.br/codigo-de-etica/'
    )
);

assertDiscoverTest("NewsArticle contém isAccessibleForFree=true, about, mentions e author @id/sameAs",
    ($newsNode['isAccessibleForFree'] ?? false) === true
    && !empty($newsNode['about']['sameAs'])
    && !empty($newsNode['mentions'][0]['url'])
    && ($newsNode['author']['@id'] ?? '') === 'https://www.speedracing.com.br/autor/carlos/#person'
    && in_array('https://x.com/carlos', $newsNode['author']['sameAs'] ?? [], true)
);

assertDiscoverTest("VideoObject contém thumbnailUrl duplo, uploadDate ISO-8601 e description não-vazia",
    is_array($videoNode['thumbnailUrl'] ?? null)
    && count($videoNode['thumbnailUrl']) === 2
    && str_contains((string)($videoNode['uploadDate'] ?? ''), '+')
    && !empty($videoNode['description'])
);

// ProfilePage schema
$authorRow = Database::fetchOne("SELECT * FROM users WHERE id = ?", [$userId]);
$authorJsonLd = Seo::renderJsonLd(null, $appConfig, ['type' => 'author', 'author' => $authorRow, 'page' => 1]);
preg_match('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $authorJsonLd, $am);
$authorDecoded = isset($am[1]) ? json_decode($am[1], true) : null;
$authorTypes = is_array($authorDecoded['@graph'] ?? null) ? array_column($authorDecoded['@graph'], '@type') : [];
assertDiscoverTest("Página de autor emite ProfilePage + Person no @graph",
    in_array('ProfilePage', $authorTypes, true) && in_array('Person', $authorTypes, true)
);

// Colunas de SEO/Discover em pages + renderMetaTags/renderJsonLd multi-rota
$pageCols = array_column($pdo->query("PRAGMA table_info(pages)")->fetchAll(PDO::FETCH_ASSOC), 'name');
assertDiscoverTest("Schema pages possui focus_keyword e discover_title",
    in_array('focus_keyword', $pageCols, true) && in_array('discover_title', $pageCols, true)
);

$homeMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'home', 'page' => 1]);
$homeP2Meta = Seo::renderMetaTags(null, $appConfig, ['type' => 'home', 'page' => 2]);
assertDiscoverTest("Home emite canonical limpa e max-image-preview:large",
    str_contains($homeMeta, '<link rel="canonical" href="https://www.speedracing.com.br/" />')
    && str_contains($homeMeta, 'max-image-preview:large')
    && str_contains($homeP2Meta, '<link rel="canonical" href="https://www.speedracing.com.br/page/2/" />')
);

$blogMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'blog', 'page' => 2]);
assertDiscoverTest("Blog paginado emite canonical /blog/page/2/",
    str_contains($blogMeta, '<link rel="canonical" href="https://www.speedracing.com.br/blog/page/2/" />')
);

$catMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'category', 'category' => ['slug' => 'formula-1', 'name' => 'Fórmula 1', 'description' => 'Cobertura F1'], 'page' => 1]);
$tagMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'tag', 'tag_slug' => 'interlagos', 'tag_name' => 'Interlagos', 'page' => 1]);
assertDiscoverTest("Categoria emite canonical/description e Tag emite noindex, follow",
    str_contains($catMeta, '<link rel="canonical" href="https://www.speedracing.com.br/categoria/formula-1/" />')
    && str_contains($catMeta, 'content="Cobertura F1"')
    && str_contains($tagMeta, '<link rel="canonical" href="https://www.speedracing.com.br/tag/interlagos/" />')
    && str_contains($tagMeta, "content='noindex, follow'")
);

$citations = Seo::extractCitationsFromHtml(
    '<p>Veja o <a href="https://github.com/BerriAI/litellm/security/advisories/GHSA-1234">GHSA</a>, <a href="https://www.speedracing.com.br/interno/">interno</a> e <a href="https://x.com/teste">X</a>.</p>',
    'https://www.speedracing.com.br'
);
assertDiscoverTest("Seo::extractCitationsFromHtml extrai fontes primárias externas e ignora domínio próprio/redes sociais",
    $citations === ['https://github.com/BerriAI/litellm/security/advisories/GHSA-1234']
);

\LightPress\Core\Settings::set('default_category', 'tecnologia');
$customDefaultCat = \LightPress\Core\PostService::getDefaultCategory();
\LightPress\Core\Settings::set('default_category', 'geral');
assertDiscoverTest("PostService::getDefaultCategory() lê default_category configurável via Settings",
    $customDefaultCat === 'tecnologia' && \LightPress\Core\PostService::getDefaultCategory() === 'geral'
);

$pageRow = [
    'slug' => 'consultoria-seo',
    'title' => 'Consultoria SEO',
    'seo_title' => 'Consultoria SEO Técnica',
    'discover_title' => 'Consultoria SEO para Máxima Performance',
    'seo_description' => 'Descrição da página de consultoria SEO.',
    'focus_keyword' => 'consultoria seo',
    'featured_image' => '/uploads/2026/03/consultoria.jpg',
];
$pageMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'page', 'page' => $pageRow]);
assertDiscoverTest("Página emite canonical, og:title (discover_title), keywords e og:image WebP",
    str_contains($pageMeta, '<link rel="canonical" href="https://www.speedracing.com.br/consultoria-seo/" />')
    && str_contains($pageMeta, '<meta property="og:title" content="Consultoria SEO para Máxima Performance">')
    && str_contains($pageMeta, '<meta name="keywords" content="consultoria seo">')
    && str_contains($pageMeta, 'https://www.speedracing.com.br/uploads/2026/03/consultoria.webp')
);

$pageJsonLd = Seo::renderJsonLd(null, $appConfig, ['type' => 'page', 'page' => $pageRow]);
$pageCustomJsonLd = Seo::renderJsonLd(null, $appConfig, ['type' => 'page', 'page' => $pageRow, 'custom_breadcrumb' => true]);
assertDiscoverTest("JSON-LD de página emite WebPage + BreadcrumbList (e respeita custom_breadcrumb)",
    str_contains($pageJsonLd, '"@type": "WebPage"')
    && str_contains($pageJsonLd, '"@type": "BreadcrumbList"')
    && str_contains($pageCustomJsonLd, '"@type": "WebPage"')
    && !str_contains($pageCustomJsonLd, '"@type": "BreadcrumbList"')
);

$searchMeta = Seo::renderMetaTags(null, $appConfig, ['type' => 'search', 'query' => 'teste']);
$notFoundMeta = Seo::renderMetaTags(null, $appConfig, ['type' => '404']);
assertDiscoverTest("Busca e 404 emitem noindex, follow sem canonical",
    str_contains($searchMeta, 'content="noindex, follow"') && !str_contains($searchMeta, 'rel="canonical"')
    && str_contains($notFoundMeta, 'content="noindex, follow"') && !str_contains($notFoundMeta, 'rel="canonical"')
);
assertDiscoverTest("Seo::resolveCategoryName é público e resolve fallback", Seo::resolveCategoryName('formula-1') !== '');

// -------------------------------------------------------------
// 5. MarkdownExporter: ## Em Resumo e <details>
// -------------------------------------------------------------
$md = MarkdownExporter::postToMarkdown($fullPost, 'https://www.speedracing.com.br');
assertDiscoverTest("MarkdownExporter inclui seção ## Em Resumo e converte <details> para ### Pergunta",
    str_contains($md, '## Em Resumo') && str_contains($md, '- Largada às 14h') && str_contains($md, '### Que horas começa?')
);

// -------------------------------------------------------------
// 6. ImageProcessor: Crops 16:9, 4:3, 1:1 sem upscaling
// -------------------------------------------------------------
$tmpImg = dirname(__DIR__) . '/storage/test_src_' . bin2hex(random_bytes(4)) . '.png';
$im = imagecreatetruecolor(1600, 1200);
$red = imagecolorallocate($im, 225, 6, 0);
imagefill($im, 0, 0, $red);
imagepng($im, $tmpImg);
unset($im);

$proc = new ImageProcessor([
    'media' => [
        'upload_dir' => dirname(__DIR__) . '/storage/test_uploads',
        'staging_dir' => dirname(__DIR__) . '/storage/staging',
    ],
]);
$manifest = $proc->processUpload($tmpImg, 'teste-discover.png');
$v = $manifest['variants'] ?? [];
assertDiscoverTest("ImageProcessor gera variantes discover_16x9, discover_4x3 e discover_1x1 em WebP",
    ($v['discover_16x9']['webp']['width'] ?? 0) === 1600 && ($v['discover_16x9']['webp']['height'] ?? 0) === 900
    && ($v['discover_4x3']['webp']['width'] ?? 0) === 1200 && ($v['discover_4x3']['webp']['height'] ?? 0) === 900
    && ($v['discover_1x1']['webp']['width'] ?? 0) === 1200 && ($v['discover_1x1']['webp']['height'] ?? 0) === 1200
);

// Limpeza de arquivos temporários de teste
@unlink($tmpImg);
@unlink($tmpDb);
@unlink($tmpDb . '-wal');
@unlink($tmpDb . '-shm');
$testUploadsDir = dirname(__DIR__) . '/storage/test_uploads';
if (is_dir($testUploadsDir)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testUploadsDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
    }
    @rmdir($testUploadsDir);
}

// -------------------------------------------------------------
// 7. Router: canonicalização /autor/{username}/page/1/ -> 301
// -------------------------------------------------------------
$router = new Router();
$router->setTestingMode(true);
$router->dispatch('GET', '/autor/carlos/page/1/');
$redir = $router->getLastRedirect();
assertDiscoverTest("Router redireciona /autor/carlos/page/1/ para /autor/carlos/ (301)",
    is_array($redir) && ($redir['url'] ?? '') === '/autor/carlos/' && ($redir['status'] ?? 0) === 301
);

echo "\n========================================================\n";
echo "Total de Testes: " . ($passed + $failed) . "\n";
echo "Aprovados:       {$passed}\n";
echo "Falhas:          {$failed}\n\n";

exit($failed === 0 ? 0 : 1);
