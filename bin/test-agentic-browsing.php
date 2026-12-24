<?php
declare(strict_types=1);

/**
 * Suíte de Testes para Agentic Browsing (ARD Manifest + WebMCP Declarativo/Imperativo)
 * Execução: php bin/test-agentic-browsing.php
 */

$config = require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\AgentDiscovery;
use LightPress\Core\Settings;
use LightPress\Core\ThemeManager;

echo "========================================================\n";
echo "   LightPress - Testes Agentic Browsing (ARD & WebMCP)  \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertAgentTest(string $description, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
        $failed++;
    }
}

/**
 * Valida todas as regras WebMCP declarativas de um documento HTML renderizado.
 *
 * @return array{forms: int, toolnames: list<string>, errors: list<string>}
 */
function inspectRenderedWebMcpHtml(string $html): array
{
    $errors = [];
    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $xpath = new DOMXPath($dom);

    $ardLinks = $xpath->query('//head/link[@rel="ard" and @href="/.well-known/ard.json"]');
    if (!$ardLinks || $ardLinks->length < 1) {
        $errors[] = 'Ausência de <link rel="ard" href="/.well-known/ard.json"> no <head>';
    }

    $webmcpScripts = $xpath->query('//head/script[contains(@src, "/assets/js/webmcp.js")]');
    if (!$webmcpScripts || $webmcpScripts->length < 1) {
        $errors[] = 'Ausência de <script src="/assets/js/webmcp.js..." defer> no <head>';
    }

    $forms = $xpath->query('//form');
    $toolnames = [];
    $formCount = $forms ? $forms->length : 0;

    if ($forms) {
        foreach ($forms as $idx => $form) {
            if (!($form instanceof DOMElement)) {
                continue;
            }
            $toolname = trim($form->getAttribute('toolname'));
            $tooldesc = trim($form->getAttribute('tooldescription'));

            if ($toolname === '') {
                $errors[] = "Form #{$idx} sem atributo toolname";
                continue;
            }
            if ($tooldesc === '') {
                $errors[] = "Form '{$toolname}' sem atributo tooldescription";
            }
            if (in_array($toolname, $toolnames, true)) {
                $errors[] = "Colisão de toolname duplicado na mesma página: '{$toolname}'";
            }
            $toolnames[] = $toolname;

            $controls = $xpath->query('.//input | .//select | .//textarea', $form);
            if ($controls) {
                foreach ($controls as $ctrl) {
                    if (!($ctrl instanceof DOMElement)) {
                        continue;
                    }
                    $type = strtolower(trim($ctrl->getAttribute('type')));
                    if (in_array($type, ['submit', 'button', 'reset', 'image'], true)) {
                        continue;
                    }
                    $name = trim($ctrl->getAttribute('name'));
                    if ($name === 'website' || $type === 'hidden') {
                        $errors[] = "Form '{$toolname}' contém campo oculto/honeypot '{$name}' que polui o schema WebMCP";
                        continue;
                    }
                    if ($name === '') {
                        $errors[] = "Form '{$toolname}' possui controle sem atributo name";
                        continue;
                    }
                    $paramDesc = trim($ctrl->getAttribute('toolparamdescription'));
                    $ctrlId = trim($ctrl->getAttribute('id'));
                    $hasLabel = false;
                    if ($ctrlId !== '') {
                        $labels = $xpath->query('.//label[@for="' . $ctrlId . '"]', $form);
                        $hasLabel = $labels !== false && $labels->length > 0;
                    }
                    if ($paramDesc === '' && !$hasLabel) {
                        $errors[] = "Form '{$toolname}' campo '{$name}' sem toolparamdescription nem <label for>";
                    }
                }
            }
        }
    }

    return [
        'forms' => $formCount,
        'toolnames' => $toolnames,
        'errors' => $errors,
    ];
}

$originalTheme = ThemeManager::getActiveTheme();
$originalArdSetting = Settings::get('ard_manifest_enabled', '1');
$originalWebmcpSetting = Settings::get('webmcp_enabled', '1');

try {
    // -------------------------------------------------------------
    // 1. Manifesto ARD (AgentDiscovery) e Conformidade de Schema
    // -------------------------------------------------------------
    echo "[1] Testando Manifesto ARD (/.well-known/ard.json)\n";

    Settings::set('ard_manifest_enabled', '1');
    Settings::set('webmcp_enabled', '1');

    $testConfig = $config;
    $testConfig['app']['canonical_origin'] = 'https://www.speedracing.com.br';
    $ardJson = AgentDiscovery::generateArdJson($testConfig);
    $ardData = json_decode($ardJson, true);

    assertAgentTest("ARD JSON é válido e possui @context oficial", is_array($ardData) && ($ardData['@context'] ?? '') === AgentDiscovery::ARD_CONTEXT_URL);
    $entries = is_array($ardData['entries'] ?? null) ? $ardData['entries'] : [];
    assertAgentTest("ARD possui entradas não vazias", count($entries) >= 3, 'count=' . count($entries));

    $allEntriesValid = true;
    $entryErrors = [];
    foreach ($entries as $i => $entry) {
        if (!is_array($entry)) {
            $allEntriesValid = false;
            $entryErrors[] = "entry #{$i} não é objeto";
            continue;
        }
        $id = (string)($entry['identifier'] ?? '');
        if (!preg_match('/^urn:air:[a-zA-Z0-9.-]+(:[a-zA-Z0-9._-]+)+$/', $id)) {
            $allEntriesValid = false;
            $entryErrors[] = "identifier inválido: {$id}";
        }
        if (trim((string)($entry['displayName'] ?? '')) === '') {
            $allEntriesValid = false;
            $entryErrors[] = "displayName vazio em {$id}";
        }
        $type = (string)($entry['type'] ?? '');
        if (!preg_match('/^[a-z0-9!#$&^_.+-]+\/[a-z0-9!#$&^_.+-]+$/i', $type)) {
            $allEntriesValid = false;
            $entryErrors[] = "type inválido em {$id}: {$type}";
        }
        $hasUrl = !empty($entry['url']);
        $hasData = array_key_exists('data', $entry);
        if ($hasUrl === $hasData) {
            $allEntriesValid = false;
            $entryErrors[] = "url/data devem ser mutuamente exclusivos em {$id}";
        }
        $queries = $entry['representativeQueries'] ?? [];
        if (!is_array($queries) || count($queries) < 2 || count($queries) > 5) {
            $allEntriesValid = false;
            $entryErrors[] = "representativeQueries fora de 2..5 em {$id}";
        }
    }
    assertAgentTest("Todas as entradas ARD respeitam ArdEntry (urn:air, type, url XOR data, 2..5 queries)", $allEntriesValid, implode('; ', $entryErrors));

    $indexSource = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
    assertAgentTest("public/index.php registra rota GET /.well-known/ard.json", str_contains($indexSource, "\$router->get('/.well-known/ard.json'"));

    // -------------------------------------------------------------
    // 2. Infraestrutura Nginx & robots.txt
    // -------------------------------------------------------------
    echo "\n[2] Testando Nginx (/.well-known/) e robots.txt\n";

    foreach (['nginx/lightpress.conf', 'nginx/speedracing-tunnel.conf'] as $nginxRel) {
        $nginxContent = (string)file_get_contents(dirname(__DIR__) . '/' . $nginxRel);
        $wkPos = strpos($nginxContent, 'location ^~ /.well-known/');
        $dotPos = strpos($nginxContent, 'location ~ /\\.');
        assertAgentTest(
            "{$nginxRel} libera /.well-known/ antes de location ~ /\\.",
            $wkPos !== false && $dotPos !== false && $wkPos < $dotPos
        );
        assertAgentTest(
            "{$nginxRel} converte HEAD->GET em REQUEST_METHOD para proteger o FastCGI Cache de respostas 0-byte",
            (bool)preg_match('/fastcgi_param\s+REQUEST_METHOD\s+\$(?:lp|sr)_cache_method\s*;/', $nginxContent)
        );
    }

    $robotsContent = (string)file_get_contents(dirname(__DIR__) . '/public/robots.txt');
    assertAgentTest(
        "public/robots.txt declara Allow e Agentmap para /.well-known/ard.json e Allow: /api/search.php",
        str_contains($robotsContent, 'Allow: /.well-known/ard.json')
            && str_contains($robotsContent, 'Allow: /api/search.php')
            && str_contains($robotsContent, 'Agentmap: ')
    );
    assertAgentTest(
        "public/robots.txt nao bloqueia parametros utm_* (preserva consolidacao via canonical)",
        !str_contains($robotsContent, '?utm_') && !str_contains($robotsContent, '&utm_')
    );
    assertAgentTest(
        "public/robots.txt corrige SEBot-WA/SEOkicks, bloqueia treino de IA e mantem Google-Extended liberado",
        !str_contains($robotsContent, 'SEPRanking')
            && str_contains($robotsContent, 'User-agent: SEBot-WA')
            && str_contains($robotsContent, 'User-agent: SEOkicks')
            && str_contains($robotsContent, 'User-agent: Meta-ExternalAgent')
            && str_contains($robotsContent, 'User-agent: Applebot-Extended')
            && str_contains($robotsContent, 'User-agent: MistralAI-Training')
            && str_contains($robotsContent, 'User-agent: ImagesiftBot')
            && str_contains($robotsContent, 'User-agent: BLEXBot')
            && str_contains($robotsContent, 'User-agent: Scrapy')
            && !str_contains($robotsContent, 'User-agent: Google-Extended')
    );
    assertAgentTest(
        "public/robots.txt anuncia sitemap.xml e sitemap-news.xml dedicados",
        str_contains($robotsContent, 'Sitemap: https://www.speedracing.com.br/sitemap.xml')
            && str_contains($robotsContent, 'Sitemap: https://www.speedracing.com.br/sitemap-news.xml')
    );

    $apiSearchSource = (string)file_get_contents(dirname(__DIR__) . '/public/api/search.php');
    assertAgentTest(
        "public/api/search.php emite X-Robots-Tag: noindex, nofollow",
        str_contains($apiSearchSource, "X-Robots-Tag: noindex, nofollow")
    );

    // -------------------------------------------------------------
    // 3. Renderização Multi-Tema: <link rel="ard"> & WebMCP Forms
    // -------------------------------------------------------------
    echo "\n[3] Testando Cobertura & Validade de Schemas WebMCP em Todos os Temas\n";

    $renderFile = static function (string $file, array $vars = []): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    };

    // 3A. Tema portal-noticias
    ThemeManager::activate('portal-noticias');
    $pnHome = $renderFile(dirname(__DIR__) . '/themes/portal-noticias/home.php', [
        'config' => $config,
        'pageTitle' => 'Portal Teste',
        'featuredPosts' => [],
        'posts' => [],
        'currentPage' => 1,
        'totalPages' => 1,
    ]);
    $pnRes = inspectRenderedWebMcpHtml($pnHome);
    assertAgentTest(
        "Tema 'portal-noticias': 1 formulário de busca anotado, sem colisão nem erros",
        $pnRes['forms'] === 1 && $pnRes['toolnames'] === ['search_articles'] && empty($pnRes['errors']),
        implode('; ', $pnRes['errors'])
    );

    // 3B. Templates raiz (/templates/header.php)
    $tplHeaderHtml = $renderFile(dirname(__DIR__) . '/templates/header.php', [
        'config' => $config,
        'pageTitle' => 'Templates Teste',
    ]) . '</main></body></html>';
    $tplRes = inspectRenderedWebMcpHtml($tplHeaderHtml);
    assertAgentTest(
        "Templates raiz (/templates/): 1 formulário de busca anotado, sem colisão nem erros",
        $tplRes['forms'] === 1 && $tplRes['toolnames'] === ['search_articles'] && empty($tplRes['errors']),
        implode('; ', $tplRes['errors'])
    );

    // 3C. Tema empresa
    ThemeManager::activate('empresa');
    $empHome = $renderFile(dirname(__DIR__) . '/themes/empresa/home.php', [
        'config' => $config,
        'pageTitle' => 'Empresa Teste',
        'recentPosts' => [],
        'staticPage' => null,
    ]);
    $empRes = inspectRenderedWebMcpHtml($empHome);
    assertAgentTest(
        "Tema 'empresa': head com rel=\"ard\" e webmcp.js sem erros",
        empty($empRes['errors']),
        implode('; ', $empRes['errors'])
    );

    // 3D. Tema suainternet (home, blog, post, e todas as 5 páginas com formulários)
    ThemeManager::activate('suainternet');
    $siDir = dirname(__DIR__) . '/themes/suainternet';

    $siBlog = $renderFile($siDir . '/blog.php', [
        'config' => $config,
        'pageTitle' => 'Blog Teste',
        'posts' => [],
        'currentPage' => 1,
        'totalPages' => 1,
        'seoContext' => ['type' => 'blog', 'page' => 1],
    ]);
    $siBlogRes = inspectRenderedWebMcpHtml($siBlog);
    assertAgentTest(
        "Tema 'suainternet' (blog.php): sidebar + footer sem colisão de toolname e schema limpo",
        $siBlogRes['forms'] === 2
        && $siBlogRes['toolnames'] === ['subscribe_newsletter_sidebar', 'subscribe_newsletter']
        && empty($siBlogRes['errors']),
        implode('; ', $siBlogRes['errors'])
    );

    $siPost = $renderFile($siDir . '/post.php', [
        'config' => $config,
        'pageTitle' => 'Post Teste',
        'post' => [
            'id' => 10,
            'slug' => 'post-teste-agentic',
            'title' => 'Post Teste Agentic',
            'summary' => 'Resumo teste',
            'content_html' => '<p>Conteúdo</p>',
            'category' => 'tecnologia',
            'published_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
            'author_name' => 'Carlos',
            'author_username' => 'carlos',
        ],
        'relatedPosts' => [],
        'readingTime' => 2,
    ]);
    $siPostRes = inspectRenderedWebMcpHtml($siPost);
    assertAgentTest(
        "Tema 'suainternet' (post.php): sidebar + footer sem colisão de toolname e schema limpo",
        $siPostRes['forms'] === 2
        && $siPostRes['toolnames'] === ['subscribe_newsletter_sidebar', 'subscribe_newsletter']
        && empty($siPostRes['errors']),
        implode('; ', $siPostRes['errors'])
    );

    $siContactSlugs = [
        'contato' => 'request_contact',
        'bot-monitoramento' => 'request_bot_automation_quote',
        'lightpress' => 'request_lightpress_migration_quote',
        'otimizacao-core-web-vitals' => 'request_cwv_speed_audit',
        'sua-tech-lab-chat' => 'request_techlab_chat_quote',
    ];
    foreach ($siContactSlugs as $slug => $expectedTool) {
        $pageHtml = $renderFile($siDir . '/page.php', [
            'config' => $config,
            'pageTitle' => ucfirst($slug),
            'page' => ['id' => 1, 'slug' => $slug, 'title' => ucfirst($slug), 'content_html' => '', 'seo_description' => 'Desc'],
            'seoContext' => ['type' => 'page', 'page' => ['id' => 1, 'slug' => $slug, 'title' => ucfirst($slug)]],
        ]);
        $pageRes = inspectRenderedWebMcpHtml($pageHtml);
        assertAgentTest(
            "Tema 'suainternet' (/{$slug}/): '{$expectedTool}' + 'subscribe_newsletter' sem erros de schema",
            $pageRes['forms'] === 2
            && $pageRes['toolnames'] === [$expectedTool, 'subscribe_newsletter']
            && empty($pageRes['errors']),
            implode('; ', $pageRes['errors'])
        );
    }

    // -------------------------------------------------------------
    // 4. Assets JS WebMCP & Sincronização
    // -------------------------------------------------------------
    echo "\n[4] Testando Assets JS WebMCP e Sincronização de Temas\n";

    $webmcpJs = (string)file_get_contents(dirname(__DIR__) . '/public/assets/js/webmcp.js');
    assertAgentTest(
        "public/assets/js/webmcp.js suporta document.modelContext + navigator.modelContext e registra 4 ferramentas",
        str_contains($webmcpJs, 'document.modelContext')
        && str_contains($webmcpJs, 'navigator.modelContext')
        && str_contains($webmcpJs, "'search_site_articles'")
        && str_contains($webmcpJs, "'get_article_markdown'")
        && str_contains($webmcpJs, "'generate_secure_password'")
        && str_contains($webmcpJs, "'improve_prompt'")
    );

    $siJsSrc = (string)file_get_contents(dirname(__DIR__) . '/themes/suainternet/assets/js/suainternet.js');
    $siJsPub = (string)file_get_contents(dirname(__DIR__) . '/public/assets/themes/suainternet/js/suainternet.js');
    assertAgentTest(
        "suainternet.js trata e.agentInvoked / e.respondWith e está sincronizado com public/",
        str_contains($siJsSrc, 'e.agentInvoked') && str_contains($siJsSrc, 'e.respondWith') && $siJsSrc === $siJsPub
    );

    $pnJsSrc = (string)file_get_contents(dirname(__DIR__) . '/themes/portal-noticias/assets/js/app.js');
    $pnJsPub = (string)file_get_contents(dirname(__DIR__) . '/public/assets/themes/portal-noticias/js/app.js');
    assertAgentTest(
        "portal-noticias app.js trata data-mobile-search e está sincronizado com public/",
        str_contains($pnJsSrc, 'data-mobile-search') && $pnJsSrc === $pnJsPub
    );
} finally {
    Settings::set('ard_manifest_enabled', $originalArdSetting);
    Settings::set('webmcp_enabled', $originalWebmcpSetting);
    if ($originalTheme !== '' && isset(ThemeManager::getAvailableThemes()[$originalTheme])) {
        ThemeManager::activate($originalTheme);
    }
}

echo "\n========================================================\n";
echo "   Resumo: {$passed} passou(aram) | {$failed} falhou(aram)\n";
echo "========================================================\n";

exit($failed > 0 ? 1 : 0);
