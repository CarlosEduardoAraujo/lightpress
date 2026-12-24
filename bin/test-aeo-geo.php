<?php
declare(strict_types=1);

/**
 * Suíte de Testes Integrados — Etapa 2 (AEO) e Etapa 3 (GEO)
 * Execução: php bin/test-aeo-geo.php
 */

require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\AgentDiscovery;
use LightPress\Core\BlockCompiler;
use LightPress\Core\Database;
use LightPress\Core\Hook;
use LightPress\Core\MarkdownExporter;
use LightPress\Core\PostService;
use LightPress\Core\Schema;
use LightPress\Core\Seo;
use LightPress\Core\Settings;
use LightPress\Plugin\IndexNow\IndexNowService;

require_once dirname(__DIR__) . '/plugins/indexnow/indexnow.php';

echo "========================================================\n";
echo "   Testes: Etapa 2 (AEO) e Etapa 3 (GEO)                \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertAeoGeo(string $desc, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$desc}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$desc}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failed++;
    }
}

$tmpDb = dirname(__DIR__) . '/storage/test_aeo_geo_' . bin2hex(random_bytes(4)) . '.sqlite';
Database::init([
    'driver' => 'sqlite',
    'sqlite_path' => $tmpDb,
]);
$pdo = Database::getConnection();
Schema::install($pdo, 'sqlite');
Settings::reset();

$appConfig = [
    'app' => [
        'name' => 'Portal Teste GEO',
        'description' => 'Análises técnicas de engenharia web e SEO.',
        'canonical_origin' => 'https://exemplo.com.br',
    ],
];
$GLOBALS['config'] = $appConfig;

// -------------------------------------------------------------
// [1] Etapa 2 (AEO): Âncoras H2/H3/H4, Deduplicação e TOC
// -------------------------------------------------------------
echo "[1] Testando Âncoras Automáticas e Sumário (TOC) no BlockCompiler\n";

$rawHtml = '<h2 id="malicioso">Como funciona</h2><p>Texto.</p>'
    . '<h2>Como funciona</h2><p>Outro.</p>'
    . '<h3>Header</h3><p>Colisão UI.</p>'
    . '<details class="lp-faq-item"><summary class="lp-faq-q">É grátis?</summary><div class="lp-faq-a"><p>Sim, totalmente gratuito.</p></div></details>'
    . '<figure class="video-container"><iframe src="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></iframe></figure>';

$sanitized = BlockCompiler::sanitizeHtml($rawHtml);
assertAeoGeo("sanitizeHtml substitui id arbitrário e gera âncora determinística", str_contains($sanitized, '<h2 id="como-funciona">Como funciona</h2>') && !str_contains($sanitized, 'id="malicioso"'));
assertAeoGeo("sanitizeHtml deduplica cabeçalhos repetidos com sufixo -2", str_contains($sanitized, '<h2 id="como-funciona-2">Como funciona</h2>'));
assertAeoGeo("sanitizeHtml evita colisão com IDs reservados da UI (header -> secao-header)", str_contains($sanitized, '<h3 id="secao-header">Header</h3>'));

$compiled = BlockCompiler::compile([
    ['type' => 'heading', 'level' => 2, 'content' => 'Introdução Técnica'],
    ['type' => 'heading', 'level' => 3, 'content' => 'Detalhes de Cache'],
    ['type' => 'heading', 'level' => 2, 'content' => 'Conclusão'],
]);
assertAeoGeo("BlockCompiler::compile gera IDs determinísticos nos headings", str_contains($compiled, 'id="introducao-tecnica"') && str_contains($compiled, 'id="detalhes-de-cache"'));

$tocItems = BlockCompiler::extractTocFromHtml($sanitized, 3);
assertAeoGeo("extractTocFromHtml retorna 3 itens estruturados", count($tocItems) === 3 && $tocItems[0]['id'] === 'como-funciona' && $tocItems[1]['id'] === 'como-funciona-2' && $tocItems[2]['level'] === 3);
assertAeoGeo("extractTocFromHtml retorna vazio quando abaixo de minItems", BlockCompiler::extractTocFromHtml($sanitized, 5) === []);

$tocHtml = Seo::renderTocHtml($sanitized, 3);
assertAeoGeo("Seo::renderTocHtml emite <nav class=\"lp-toc\"> com links de âncora", str_contains($tocHtml, 'class="lp-toc"') && str_contains($tocHtml, 'href="#como-funciona"'));

$numberedHtml = '<h2>1. Rigor</h2><h2>2. Ética</h2><h2>3. Correções</h2>';
$numberedToc = Seo::renderTocHtml($numberedHtml, 3, 'Nesta página');
assertAeoGeo("Seo::renderTocHtml evita numeração dupla e suporta rótulo 'Nesta página'", str_contains($numberedToc, 'lp-toc-list-plain') && str_contains($numberedToc, '>Nesta página</summary>'));

// Compatibilidade retroativa para artigos legados sem id=
$legacyHtml = '<h2>Primeiro</h2><h2>Segundo</h2><h3>Terceiro</h3>';
$anchoredLegacy = BlockCompiler::ensureHeadingAnchors($legacyHtml);
assertAeoGeo("ensureHeadingAnchors injeta IDs em HTML legado sem re-sanitizar", str_contains($anchoredLegacy, '<h2 id="primeiro">') && str_contains($anchoredLegacy, '<h3 id="terceiro">'));

// -------------------------------------------------------------
// [2] Etapa 2 (AEO): Speakable em Artigos + FAQPage/VideoObject em Páginas
// -------------------------------------------------------------
echo "\n[2] Testando Schema.org AEO (Speakable + FAQPage/VideoObject em páginas)\n";

$articleJsonLd = Seo::renderJsonLd([
    'slug' => 'artigo-aeo',
    'title' => 'Guia AEO Completo',
    'summary' => 'Resumo do guia.',
    'category' => 'geral',
    'content_html' => $sanitized,
    'published_at' => '2026-12-01 12:00:00',
    'updated_at' => '2026-12-01 12:00:00',
], $appConfig);
assertAeoGeo("Artigo emite SpeakableSpecification (h1 e .lp-key-takeaways)", str_contains($articleJsonLd, '"SpeakableSpecification"') && str_contains($articleJsonLd, '.lp-key-takeaways'));

$pageJsonLd = Seo::renderJsonLd(null, $appConfig, [
    'type' => 'page',
    'page' => [
        'slug' => 'servico-seo',
        'title' => 'Consultoria de SEO',
        'seo_description' => 'Consultoria técnica especializada.',
        'content_html' => $sanitized,
        'updated_at' => '2026-12-01 12:00:00',
    ],
]);
assertAeoGeo("Página institucional emite FAQPage automaticamente", str_contains($pageJsonLd, '"@type": "FAQPage"') && str_contains($pageJsonLd, 'É grátis?'));
assertAeoGeo("Página institucional emite VideoObject automaticamente", str_contains($pageJsonLd, '"@type": "VideoObject"') && str_contains($pageJsonLd, 'dQw4w9WgXcQ'));

// -------------------------------------------------------------
// [3] Etapa 3 (GEO): /llms.txt, /llms-full.txt, Frontmatter & ARD
// -------------------------------------------------------------
echo "\n[3] Testando GEO (llms.txt, llms-full.txt, Frontmatter rico e ARD)\n";

Database::query("DELETE FROM pages");
Database::query(
    "INSERT INTO pages (slug, title, seo_description, content_html, status) VALUES (?, ?, ?, ?, 'published')",
    ['consultoria-seo', 'Consultoria SEO', 'Serviço especializado em performance e SEO técnico.', '<h2 id="escopo">Escopo</h2><p>Auditoria completa.</p>',]
);
Database::query(
    "INSERT INTO users (name, username, email, password_hash, role, is_active, job_title) VALUES (?, ?, ?, ?, 'editor', 1, ?)",
    ['Ana Souza', 'ana', 'ana@exemplo.com.br', 'hash', 'Engenheira de SEO']
);
$userId = (int)Database::lastInsertId();
Database::query(
    "INSERT INTO posts (user_id, slug, title, summary, category, tags, content_json, content_html, key_takeaways, status, published_at, updated_at)
     VALUES (?, ?, ?, ?, 'geral', 'SEO, GEO', '[]', ?, ?, 'published', ?, ?)",
    [
        $userId,
        'guia-geo',
        'Guia Definitivo de GEO',
        'Como aparecer em ChatGPT e Perplexity.',
        '<p>Dados de <a href="https://developers.google.com/search">Google Search Central</a> mostram ganhos reais.</p>',
        json_encode(['Use dados primários', 'Exponha autoria clara', 'Mantenha Markdown limpo'], JSON_UNESCAPED_UNICODE),
        '2026-12-01 10:00:00',
        '2026-12-01 10:00:00',
    ]
);

Settings::set('llms_txt_enabled', '1');
Settings::set('llms_full_txt_enabled', '1');

$llmsTxt = MarkdownExporter::generateLlmsTxt($appConfig);
assertAeoGeo("/llms.txt inclui seo_description das páginas institucionais", str_contains($llmsTxt, 'Consultoria SEO') && str_contains($llmsTxt, 'Serviço especializado em performance e SEO técnico.'));
assertAeoGeo("/llms.txt inclui link para /llms-full.txt quando habilitado", str_contains($llmsTxt, 'https://exemplo.com.br/llms-full.txt'));

$llmsFullTxt = MarkdownExporter::generateLlmsFullTxt($appConfig);
assertAeoGeo("/llms-full.txt consolida páginas e artigos completos", str_contains($llmsFullTxt, 'Consultoria SEO') && str_contains($llmsFullTxt, 'Guia Definitivo de GEO') && str_contains($llmsFullTxt, 'Engenheira de SEO'));

$mdPost = MarkdownExporter::postToMarkdown([
    'slug' => 'guia-geo',
    'title' => 'Guia Definitivo de GEO',
    'summary' => 'Resumo.',
    'author_name' => 'Ana Souza',
    'author_username' => 'ana',
    'author_job_title' => 'Engenheira de SEO',
    'content_html' => '<p>Fonte oficial: <a href="https://developers.google.com/search">Google</a> com 10 palavras aqui.</p>',
], 'https://exemplo.com.br');
assertAeoGeo("postToMarkdown inclui author_job_title, author_url, word_count e citations",
    str_contains($mdPost, 'author_job_title: "Engenheira de SEO"')
    && str_contains($mdPost, 'author_url: "https://exemplo.com.br/autor/ana/"')
    && str_contains($mdPost, 'word_count: ')
    && str_contains($mdPost, 'citations: ["https://developers.google.com/search"]')
);

$ard = AgentDiscovery::generateArdManifest($appConfig);
$ardIds = array_column($ard['entries'], 'identifier');
assertAeoGeo("ARD manifest anuncia /llms-full.txt quando habilitado", in_array('urn:air:exemplo.com.br:guide:llms-full-txt', $ardIds, true));

$purgeUrls = PostService::buildPostPurgeUrls(['slug' => 'guia-geo', 'category' => 'geral'], null, 1);
assertAeoGeo("PostService::buildPostPurgeUrls inclui /llms-full.txt", in_array('/llms-full.txt', $purgeUrls, true));

// -------------------------------------------------------------
// [4] Etapa 3 (GEO): IndexNow para páginas institucionais
// -------------------------------------------------------------
echo "\n[4] Testando Hooks de Páginas Institucionais no IndexNow\n";

Settings::set('indexnow_enabled', '1');
Settings::set('indexnow_key', IndexNowService::generateKey());
IndexNowService::resetQueue();

Hook::doAction('page_published', 10, ['id' => 10, 'slug' => 'consultoria-seo', 'status' => 'published'], null, true);
Hook::doAction('page_deleted', 11, ['id' => 11, 'slug' => 'pagina-removida', 'status' => 'published']);
$queued = IndexNowService::getQueuedUrls();
assertAeoGeo("Hooks page_published e page_deleted enfileiram URLs no IndexNow",
    in_array('https://exemplo.com.br/consultoria-seo/', $queued, true)
    && in_array('https://exemplo.com.br/pagina-removida/', $queued, true)
);
IndexNowService::resetQueue();

// Limpeza
@unlink($tmpDb);

echo "\n========================================================\n";
echo "Total: " . ($passed + $failed) . " | Aprovados: {$passed} | Falhas: {$failed}\n";
exit($failed > 0 ? 1 : 0);
