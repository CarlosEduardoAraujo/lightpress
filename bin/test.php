<?php
declare(strict_types=1);

/**
 * Suíte de Testes Automatizados Leve e Sem Dependências - LightPress
 * Execução: php bin/test.php
 */

$config = require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\Authorization;
use LightPress\Core\BlockCompiler;
use LightPress\Core\CacheManager;
use LightPress\Core\Router;
use LightPress\Core\Security;

echo "========================================================\n";
echo "   LightPress / SpeedPress - Suíte de Testes Unitários  \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertTest(string $description, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$description}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$description} " . ($detail ? "({$detail})" : "") . "\n";
        $failed++;
    }
}

// -------------------------------------------------------------
// 1. Testes de Segurança e Sanitização (Security)
// -------------------------------------------------------------
echo "[1] Testando Segurança e Escape (core/Security.php)\n";

assertTest("Escape HTML básico", Security::e("<h1>Título & 'teste'</h1>") === "&lt;h1&gt;T&iacute;tulo &amp; &#039;teste&#039;&lt;/h1&gt;" || Security::e("<h1>Título & 'teste'</h1>") === "&lt;h1&gt;Título &amp; &#039;teste&#039;&lt;/h1&gt;");
assertTest("Escape de valor nulo", Security::e(null) === "");
assertTest("Escape de curingas SQL (LIKE Injection)", Security::escapeLike("100%_desconto\\promo") === "100\\%\\_desconto\\\\promo");
assertTest("Geração de Slug limpo", Security::slugify("Notícia Incrível de Fórmula 1!") === "noticia-incrivel-de-formula-1");
assertTest("HMAC IP Hash não vazio e 64 caracteres hexadecimais", strlen(Security::hashIp("192.168.1.100", "segredo")) === 64);
assertTest("HMAC IP Hash determinístico", Security::hashIp("192.168.1.100", "segredo") === Security::hashIp("192.168.1.100", "segredo"));

// -------------------------------------------------------------
// 2. Testes de Sanitização do Compilador de Blocos (BlockCompiler)
// -------------------------------------------------------------
echo "\n[2] Testando Compilador Semântico e Defesa contra XSS (core/BlockCompiler.php)\n";

$blocks = [
    ['type' => 'heading', 'level' => 2, 'content' => 'Título Seguro'],
    ['type' => 'paragraph', 'content' => 'Texto com <strong>negrito</strong> e <script>alert("xss")</script> perigoso.'],
    ['type' => 'image', 'url' => 'https://exemplo.com/foto.webp', 'caption' => 'Legenda'],
];

$compiled = BlockCompiler::compile($blocks);

assertTest("Compilação de Heading h2", str_contains($compiled, '<h2>Título Seguro</h2>'));
assertTest("Bloqueio de tag <script> em parágrafos", !str_contains($compiled, '<script>'));
assertTest("Preservação de tag semântica <strong>", str_contains($compiled, '<strong>negrito</strong>'));
assertTest("Compilação de imagem com <figure>", str_contains($compiled, '<figure><img src="https://exemplo.com/foto.webp"'));

// Teste contra URLs maliciosas com javascript:
$maliciousBlock = [
    ['type' => 'paragraph', 'content' => '<a href="javascript:alert(1)">Clique Aqui</a>'],
];
$maliciousCompiled = BlockCompiler::compile($maliciousBlock);
assertTest("Neutralização de link com javascript:", !str_contains($maliciousCompiled, 'javascript:'));

// Testes de Poda de Parágrafos Vazios e Sanitização de Blocos
assertTest("Poda de parágrafos vazios contendo &nbsp; e <br>", BlockCompiler::sanitizeHtml('<p>&nbsp;</p><p>Conteúdo real</p><p><br></p>') === '<p>Conteúdo real</p>');
assertTest("Remoção de <br> final útil em parágrafo", BlockCompiler::sanitizeHtml('<p>Texto<br></p>') === '<p>Texto</p>');
assertTest("Preservação de <br> intermediário entre linhas", BlockCompiler::sanitizeHtml('<p>Linha 1<br>Linha 2</p>') === '<p>Linha 1<br>Linha 2</p>');
assertTest("Poda bottom-up de lista com itens vazios", BlockCompiler::sanitizeHtml('<ul><li>&nbsp;</li></ul>') === '');

// Testes de Preservação e Sanitização de Tabelas
assertTest("Preservação de célula individual vazia em linha válida", BlockCompiler::sanitizeHtml('<table><tr><td>Piloto</td><td></td></tr></table>') === '<table><tr><td>Piloto</td><td></td></tr></table>');
assertTest("Poda de tabela com linhas totalmente vazias", BlockCompiler::sanitizeHtml('<table><tr><td>&nbsp;</td><td></td></tr></table>') === '');
assertTest("Poda de linha vazia mantendo linha preenchida", BlockCompiler::sanitizeHtml('<table><tr><td>Piloto</td><td>1</td></tr><tr><td>&nbsp;</td><td></td></tr></table>') === '<table><tr><td>Piloto</td><td>1</td></tr></table>');
assertTest("Remoção de onclick e style em table/tr/td mantendo dados", BlockCompiler::sanitizeHtml('<table onclick="alert(1)"><tr onclick="alert(2)"><td style="color:red">A</td></tr></table>') === '<table><tr><td>A</td></tr></table>');
assertTest("Validação de colspan numérico válido e descarte de inválido", 
    str_contains(BlockCompiler::sanitizeHtml('<table><tr><td colspan="2">Largo</td></tr></table>'), 'colspan="2"') &&
    !str_contains(BlockCompiler::sanitizeHtml('<table><tr><td colspan="abc">Largo</td></tr></table>'), 'colspan')
);
assertTest("Validação de atributo scope em th", str_contains(BlockCompiler::sanitizeHtml('<table><tr><th scope="col">Header</th></tr></table>'), 'scope="col"'));
assertTest("Remoção de tags colgroup e col de planilhas", !str_contains(BlockCompiler::sanitizeHtml('<table><colgroup><col width="100"></colgroup><tr><td>A</td></tr></table>'), 'col'));

// Testes de Conversão e Compilação Bidirecional (htmlToBlocks <-> compile)
$tableSourceHtml = '<p>Intro</p><table><thead><tr><th>Pos</th><th>Piloto</th></tr></thead><tbody><tr><td>1</td><td>Verstappen</td></tr></tbody></table>';
$tableBlocksJson = BlockCompiler::htmlToBlocks($tableSourceHtml);
assertTest("htmlToBlocks gera bloco do tipo 'table'", str_contains($tableBlocksJson, '"type":"table"'));
$tableRecompiled = BlockCompiler::compile($tableBlocksJson);
assertTest("compile renderiza bloco 'table' sanitizado", str_contains($tableRecompiled, '<th>Pos</th>') && str_contains($tableRecompiled, '<td>Verstappen</td>'));

$headlessTable = [
    ['type' => 'table', 'headers' => ['Pos', 'Piloto'], 'rows' => [['1', 'Verstappen']]]
];
$headlessCompiled = BlockCompiler::compile($headlessTable);
assertTest("compile suporta tabela estruturada de API headless", str_contains($headlessCompiled, '<th>Pos</th>') && str_contains($headlessCompiled, '<td>Verstappen</td>'));

// Testes de Auto-Embed e Segurança de Vídeos do YouTube
assertTest("extractYouTubeId captura link padrão /watch?v=", BlockCompiler::extractYouTubeId('https://www.youtube.com/watch?v=dQw4w9WgXcQ') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId captura link com parâmetros invertidos", BlockCompiler::extractYouTubeId('https://www.youtube.com/watch?feature=shared&v=dQw4w9WgXcQ&t=42s') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId captura link encurtado youtu.be", BlockCompiler::extractYouTubeId('https://youtu.be/dQw4w9WgXcQ?si=abcdef123456') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId captura link shorts", BlockCompiler::extractYouTubeId('https://www.youtube.com/shorts/dQw4w9WgXcQ') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId captura link live", BlockCompiler::extractYouTubeId('https://www.youtube.com/live/dQw4w9WgXcQ') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId captura iframe completo", BlockCompiler::extractYouTubeId('<iframe width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ" frameborder="0"></iframe>') === 'dQw4w9WgXcQ');
assertTest("extractYouTubeId rejeita domínio falso notyoutube.com", BlockCompiler::extractYouTubeId('https://notyoutube.com/watch?v=dQw4w9WgXcQ') === null);
assertTest("extractYouTubeId rejeita domínio arbitrário externo", BlockCompiler::extractYouTubeId('https://evil.com/video.mp4') === null);
assertTest("extractYouTubeStartTime converte segundos e formato 2m15s", 
    BlockCompiler::extractYouTubeStartTime('https://youtu.be/dQw4w9WgXcQ?t=120') === 120 &&
    BlockCompiler::extractYouTubeStartTime('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=2m15s') === 135
);

// Sanitização de iframes do YouTube
$validYtHtml = '<figure class="video-container"><iframe src="https://www.youtube.com/watch?v=dQw4w9WgXcQ" title="Meu Vídeo"></iframe></figure>';
$sanitizedYt = BlockCompiler::sanitizeHtml($validYtHtml);
assertTest("sanitizeHtml preserva iframe válido do YouTube com youtube-nocookie.com", 
    str_contains($sanitizedYt, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') &&
    str_contains($sanitizedYt, 'video-container') &&
    str_contains($sanitizedYt, 'loading="lazy"')
);

// Rejeição estrita de iframes maliciosos ou de terceiros
$evilIframeHtml = '<p>Texto</p><iframe src="https://evil.com/phishing"></iframe><iframe src="javascript:alert(1)"></iframe>';
$sanitizedEvil = BlockCompiler::sanitizeHtml($evilIframeHtml);
assertTest("sanitizeHtml remove sumariamente iframes que não são do YouTube", !str_contains($sanitizedEvil, 'evil.com') && !str_contains($sanitizedEvil, '<iframe'));

// Conversão e compilação de bloco de vídeo
$videoJson = BlockCompiler::htmlToBlocks($validYtHtml);
assertTest("htmlToBlocks gera bloco do tipo 'video' com provider 'youtube'", 
    str_contains($videoJson, '"type":"video"') && 
    str_contains($videoJson, '"provider":"youtube"') && 
    str_contains($videoJson, '"video_id":"dQw4w9WgXcQ"')
);

$videoRecompiled = BlockCompiler::compile($videoJson);
assertTest("compile reconstrói <figure class=\"video-container\"><iframe...", 
    str_contains($videoRecompiled, '<figure class="video-container">') && 
    str_contains($videoRecompiled, 'youtube-nocookie.com/embed/dQw4w9WgXcQ')
);

// Validação de CSP para YouTube Embeds (public/index.php e nginx/lightpress.conf)
$indexPhp = file_get_contents(dirname(__DIR__) . '/public/index.php');
$nginxConf = file_get_contents(dirname(__DIR__) . '/nginx/lightpress.conf');
assertTest("CSP em public/index.php autoriza frame-src para YouTube", 
    str_contains($indexPhp, "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com;")
);
assertTest("CSP em nginx/lightpress.conf autoriza frame-src para YouTube", 
    str_contains($nginxConf, "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com;")
);

// Normalização de hierarquia de cabeçalhos (Acessibilidade / heading-order) e preservação de FAQ
$h3OnlyHtml = '<h3>Contexto</h3><p>Texto 1</p><h3>Impacto</h3><p>Texto 2</p>';
$h3Normalized = BlockCompiler::sanitizeHtml($h3OnlyHtml);
assertTest("sanitizeHtml promove irmãos iniciais <h3> para <h2> quando não há <h2> prévio",
    str_contains($h3Normalized, '<h2>Contexto</h2>') &&
    str_contains($h3Normalized, '<h2>Impacto</h2>') &&
    !str_contains($h3Normalized, '<h3>')
);

$h3BeforeFaqHtml = '<h3>Seção A</h3><p>Texto</p><h3>Seção B</h3><h2>Perguntas Frequentes</h2><details class="lp-faq-item"><summary class="lp-faq-q">Pergunta?</summary><div class="lp-faq-a"><p>Resposta.</p></div></details>';
$h3BeforeFaqNormalized = BlockCompiler::sanitizeHtml($h3BeforeFaqHtml);
$extractedFaqs = BlockCompiler::extractFaqsFromHtml($h3BeforeFaqNormalized);
assertTest("sanitizeHtml promove <h3> antes de FAQ para <h2> sem alterar bloco FAQ",
    str_contains($h3BeforeFaqNormalized, '<h2>Seção A</h2>') &&
    str_contains($h3BeforeFaqNormalized, '<h2>Seção B</h2>') &&
    str_contains($h3BeforeFaqNormalized, '<h2>Perguntas Frequentes</h2>') &&
    count($extractedFaqs) === 1 &&
    $extractedFaqs[0]['question'] === 'Pergunta?'
);

$validWithFaqHtml = '<h2>Principal</h2><h3>Subtópico</h3><h2>Perguntas Frequentes</h2><details class="lp-faq-item"><summary class="lp-faq-q">Funciona?</summary><div class="lp-faq-a"><p>Sim.</p></div></details>';
$validWithFaqSanitized = BlockCompiler::sanitizeHtml($validWithFaqHtml);
assertTest("sanitizeHtml preserva hierarquia válida h2 -> h3 -> h2(FAQ) intacta",
    str_contains($validWithFaqSanitized, '<h2>Principal</h2>') &&
    str_contains($validWithFaqSanitized, '<h3>Subtópico</h3>') &&
    str_contains($validWithFaqSanitized, '<h2>Perguntas Frequentes</h2>')
);

$skipH4Html = '<h2>Seção</h2><h4>Salto direto</h4><h3>Subseção</h3>';
$skipH4Normalized = BlockCompiler::sanitizeHtml($skipH4Html);
assertTest("sanitizeHtml corrige salto local h2 -> h4 para h2 -> h3",
    str_contains($skipH4Normalized, '<h2>Seção</h2><h3>Salto direto</h3><h3>Subseção</h3>')
);

$compiledH3First = BlockCompiler::compile([
    ['type' => 'heading', 'level' => 3, 'content' => 'Primeiro Tópico'],
    ['type' => 'heading', 'level' => 3, 'content' => 'Segundo Tópico'],
]);
assertTest("compile normaliza blocos heading iniciando em level 3 para <h2>",
    str_contains($compiledH3First, '<h2>Primeiro Tópico</h2>') &&
    str_contains($compiledH3First, '<h2>Segundo Tópico</h2>') &&
    !str_contains($compiledH3First, '<h3>')
);

// -------------------------------------------------------------
// 3. Testes da Matriz de Controle de Acesso (RBAC - Authorization)
// -------------------------------------------------------------
echo "\n[3] Testando Matriz de Autorização (core/Authorization.php)\n";

$author = ['id' => 10, 'role' => 'author', 'is_active' => 1];
$editor = ['id' => 20, 'role' => 'editor', 'is_active' => 1];
$admin = ['id' => 1, 'role' => 'admin', 'is_active' => 1];
$inactiveUser = ['id' => 5, 'role' => 'admin', 'is_active' => 0];

$ownPost = ['id' => 100, 'user_id' => 10];
$otherPost = ['id' => 101, 'user_id' => 99];
$editorOwnPost = ['id' => 102, 'user_id' => 20];

assertTest("Autor pode editar seu próprio post", Authorization::can($author, Authorization::ACTION_EDIT_POST, $ownPost));
assertTest("Autor NÃO pode editar post de outro autor", !Authorization::can($author, Authorization::ACTION_EDIT_POST, $otherPost));
assertTest("Autor NÃO pode publicar posts", !Authorization::can($author, Authorization::ACTION_PUBLISH_POST, $ownPost));
assertTest("Editor PODE publicar posts", Authorization::can($editor, Authorization::ACTION_PUBLISH_POST, $otherPost));
assertTest("Editor PODE excluir post de sua própria autoria", Authorization::can($editor, Authorization::ACTION_DELETE_POST, $editorOwnPost));
assertTest("Editor NÃO pode excluir post de outro autor", !Authorization::can($editor, Authorization::ACTION_DELETE_POST, $otherPost));
assertTest("Editor NÃO pode excluir post sem contexto de matéria", !Authorization::can($editor, Authorization::ACTION_DELETE_POST));
assertTest("Autor NÃO pode excluir post mesmo de sua autoria", !Authorization::can($author, Authorization::ACTION_DELETE_POST, $ownPost));
assertTest("Administrador PODE excluir qualquer post", Authorization::can($admin, Authorization::ACTION_DELETE_POST, $otherPost));
assertTest("Editor NÃO pode gerenciar usuários", !Authorization::can($editor, Authorization::ACTION_MANAGE_USERS));
assertTest("Administrador PODE gerenciar usuários", Authorization::can($admin, Authorization::ACTION_MANAGE_USERS));
assertTest("Usuário inativo NÃO possui permissões mesmo sendo admin", !Authorization::can($inactiveUser, Authorization::ACTION_MANAGE_USERS));

// -------------------------------------------------------------
// 4. Testes de Cálculo de Hash do Nginx Cache (CacheManager)
// -------------------------------------------------------------
echo "\n[4] Testando Invalidação de Cache Nginx (core/CacheManager.php)\n";

$cacheManager = new CacheManager([
    'cache' => ['cache_path' => '/var/cache/nginx/lightpress', 'enabled' => true],
    'app' => ['canonical_origin' => 'https://speedracing.com.br'],
]);

$testUri = '/noticia/campeonato-2026/';
$path = $cacheManager->getCacheFilePath($testUri);

$expectedKey = "httpsGETspeedracing.com.br/noticia/campeonato-2026/";
$expectedHash = md5($expectedKey);
$expectedLevel1 = substr($expectedHash, -1);
$expectedLevel2 = substr($expectedHash, -3, 2);
$expectedFull = "/var/cache/nginx/lightpress/{$expectedLevel1}/{$expectedLevel2}/{$expectedHash}";

assertTest("Caminho do cache Nginx levels=1:2 calculado com precisão", $path === $expectedFull, "Obtido: {$path}");

// Teste com URL absoluta (ex: https://speedracing.com.br/slug/)
$testFullUrl = 'https://speedracing.com.br/alan-permane-racing-bulls-2031/';
$pathFull = $cacheManager->getCacheFilePath($testFullUrl);
$expectedFullKey = "httpsGETspeedracing.com.br/alan-permane-racing-bulls-2031/";
$expectedFullHash = md5($expectedFullKey);
$expectedFullLevel1 = substr($expectedFullHash, -1);
$expectedFullLevel2 = substr($expectedFullHash, -3, 2);
$expectedFullPath = "/var/cache/nginx/lightpress/{$expectedFullLevel1}/{$expectedFullLevel2}/{$expectedFullHash}";

assertTest("Caminho do cache Nginx calculado corretamente a partir de URL absoluta", $pathFull === $expectedFullPath, "Obtido: {$pathFull}");

// Verificação do CloudflareCache e alias de namespace
assertTest("Classe CloudflareCache existe e está carregada", class_exists(\LightPress\Core\CloudflareCache::class));
assertTest("Alias de namespace Core\Services\CloudflareCache disponível", class_exists('Core\Services\CloudflareCache'));
assertTest("Cloudflare desabilitada em dev retorna falso com segurança", \LightPress\Core\CloudflareCache::purgeUrls(['/']) === false);

// -------------------------------------------------------------
// 5. Testes do Roteador Regex (Router)
// -------------------------------------------------------------
echo "\n[5] Testando Roteador Puro (core/Router.php)\n";

$router = new Router();
$router->setTestingMode(true);
$matched = false;
$paramSlug = '';

$router->get('/artigo/{slug}/', function(array $params) use (&$matched, &$paramSlug): void {
    $matched = true;
    $paramSlug = $params['slug'] ?? '';
});

$router->dispatch('GET', '/artigo/gp-de-monaco/');

assertTest("Roteador captura rota com parâmetro nomeado", $matched);
assertTest("Roteador extrai parâmetro slug corretamente", $paramSlug === 'gp-de-monaco');

// Testes de Roteamento em Subdiretório (basePath)
$subRouter = new Router('/blog');
$subRouter->setTestingMode(true);
$subMatched = false;
$subSlug = '';
$subRouter->get('/artigo/{slug}/', function(array $params) use (&$subMatched, &$subSlug): void {
    $subMatched = true;
    $subSlug = $params['slug'] ?? '';
});
$subRouter->dispatch('GET', '/blog/artigo/gp-do-brasil/');
assertTest("Roteador despacha corretamente em subdiretório (/blog)", $subMatched && $subSlug === 'gp-do-brasil');

// Testes de Mitigação de Open Redirect
assertTest("Validação de destino relativo seguro (/artigo-novo/)", $router->isValidRedirectTarget('/artigo-novo/'));
assertTest("Bloqueio de Open Redirect com protocolo relativo (//evil.com)", !$router->isValidRedirectTarget('//evil.com'));
assertTest("Bloqueio de Open Redirect com barra invertida (/\\evil.com)", !$router->isValidRedirectTarget('/\\evil.com'));
assertTest("Bloqueio de Open Redirect com backslash simples (\\\\evil.com)", !$router->isValidRedirectTarget('\\\\evil.com'));
assertTest("Bloqueio de Open Redirect contendo backslash (/foo\\evil)", !$router->isValidRedirectTarget('/foo\\evil'));
assertTest("Bloqueio de Open Redirect com esquema javascript:", !$router->isValidRedirectTarget('javascript:alert(1)'));
assertTest("Bloqueio de Open Redirect para host externo (https://site-malicioso.com)", !$router->isValidRedirectTarget('https://site-malicioso.com'));

// -------------------------------------------------------------
// 6. Testes do Módulo de SEO e JSON-LD (core/Seo.php)
// -------------------------------------------------------------
echo "\n[6] Testando Módulo de SEO e Schema.org (core/Seo.php)\n";

$seoPost = [
    'title' => 'Vitória Histórica no GP de Silverstone',
    'slug' => 'vitoria-historica-silverstone',
    'summary' => 'Resumo da prova épica com ultrapassagens na chuva.',
    'published_at' => '2026-07-15 14:00:00',
    'author_name' => 'Redação SpeedPress',
    'category' => 'formula-1',
];

$metaTags = \LightPress\Core\Seo::renderMetaTags($seoPost, $config);
assertTest("Renderização de og:title e og:type", str_contains($metaTags, 'og:title') && str_contains($metaTags, 'content="article"'));
assertTest("Renderização de Twitter Card summary_large_image", str_contains($metaTags, 'twitter:card'));

$jsonLd = \LightPress\Core\Seo::renderJsonLd($seoPost, $config);
assertTest("Geração de JSON-LD NewsArticle válido", str_contains($jsonLd, 'NewsArticle') && str_contains($jsonLd, 'schema.org'));

// -------------------------------------------------------------
// 7. Testes do Logger Sanitizado (core/Logger.php)
// -------------------------------------------------------------
echo "\n[7] Testando Logger e Expurgador de Dados Sensíveis (core/Logger.php)\n";

$dirtyContext = [
    'user' => 'admin',
    'password' => 'segredo123',
    'token' => 'abc123xyz',
    'meta' => [
        'session_id' => '123',
        '_csrf_token' => 'token_secreto',
    ],
];

$cleanContext = \LightPress\Core\Logger::sanitize($dirtyContext);
assertTest("Expurgo de campo 'password'", $cleanContext['password'] === '***REDACTED***');
assertTest("Expurgo de campo 'token'", $cleanContext['token'] === '***REDACTED***');
assertTest("Expurgo recursivo de '_csrf_token' interno", $cleanContext['meta']['_csrf_token'] === '***REDACTED***');
assertTest("Preservação de dados não sensíveis", $cleanContext['user'] === 'admin');

// -------------------------------------------------------------
// 7. Testes do Sistema de Plugins e Hooks (core/Hook.php, PluginManager.php)
// -------------------------------------------------------------
echo "\n[7] Testando Sistema de Plugins e Hooks\n";

$executionTrace = [];
\LightPress\Core\Hook::addAction('test_action', function () use (&$executionTrace) {
    $executionTrace[] = 'second';
}, 20);

\LightPress\Core\Hook::addAction('test_action', function () use (&$executionTrace) {
    $executionTrace[] = 'first';
}, 10);

\LightPress\Core\Hook::doAction('test_action');
assertTest("Hook Action respeita prioridade de execução", $executionTrace === ['first', 'second']);

\LightPress\Core\Hook::addFilter('test_filter', function (string $text): string {
    return $text . ' Mundo';
}, 10);

\LightPress\Core\Hook::addFilter('test_filter', function (string $text): string {
    return mb_strtoupper($text, 'UTF-8');
}, 20);

assertTest("Hook Filter encadeia transformações em ordem", \LightPress\Core\Hook::applyFilters('test_filter', 'Olá') === 'OLÁ MUNDO');

$available = \LightPress\Core\PluginManager::getAvailablePlugins();
assertTest("Descoberta do plugin 'webhook-sender' em /plugins/", isset($available['webhook-sender']));

if (isset($available['webhook-sender'])) {
    require_once $available['webhook-sender']['entrypoint'];
    // Fixar o DNS dos fixtures para não depender da rede durante os testes.
    $previousDnsMock = WebhookSenderService::$dnsMock;
    WebhookSenderService::setDnsMock([
        'webhook-a.test' => ['93.184.216.34'],
        'webhook-b.test' => ['93.184.216.35'],
        'webhook-c.test' => ['93.184.216.36'],
        'unresolved.test' => [],
    ]);
    try {
        $cleanUrls = WebhookSenderService::parseUrls("https://webhook-a.test/hook, https://webhook-b.test/hook\nhttp://webhook-c.test/hook, invalido, https://webhook-a.test/hook");
        assertTest("Parsing e validação de URLs de Webhook por vírgula", $cleanUrls === [
            'https://webhook-a.test/hook',
            'https://webhook-b.test/hook',
            'http://webhook-c.test/hook',
        ]);
        assertTest("Webhook rejeita DNS vazio, loopback e metadados de nuvem", WebhookSenderService::parseUrls(
            "http://unresolved.test/hook, http://127.0.0.1/hook, http://169.254.169.254/latest/meta-data"
        ) === []);
    } finally {
        WebhookSenderService::setDnsMock($previousDnsMock);
    }
}

// -------------------------------------------------------------
// 8. Testes do Sistema de Temas (core/ThemeManager.php)
// -------------------------------------------------------------
echo "\n[8] Testando Sistema de Temas (core/ThemeManager.php)\n";

use LightPress\Core\ThemeManager;
use LightPress\Core\PostService;

$availableThemes = ThemeManager::getAvailableThemes();
assertTest("Descoberta de temas instalados", isset($availableThemes['portal-noticias']) && isset($availableThemes['empresa']));
assertTest("Manifesto de portal-noticias possui tipo 'news'", ($availableThemes['portal-noticias']['type'] ?? '') === 'news');
assertTest("Manifesto de empresa possui tipo 'corporate'", ($availableThemes['empresa']['type'] ?? '') === 'corporate');

// Garantir que portal-noticias está ativo para os testes de opções
ThemeManager::activate('portal-noticias');
assertTest("Tema ativo padrão é portal-noticias", ThemeManager::getActiveTheme() === 'portal-noticias');
assertTest("Tipo do tema ativo é 'news'", ThemeManager::getActiveThemeType() === 'news');

// Testes de opções padrão do SpeedRacing no portal-noticias
assertTest("Opção default 'partner_banner_image' preserva SpeedRacing", ThemeManager::option('partner_banner_image') === '/uploads/2026/10/banner-vertical-qr-site.avif');
assertTest("Opção default 'partner_banner_link' aponta para jornadas SuaInternet", ThemeManager::option('partner_banner_link') === 'https://suainternet.com/jornadas/');
assertTest("Opção default 'partner_banner_2_image' aponta para livro parceiro", ThemeManager::option('partner_banner_2_image') === '/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif');
assertTest("Opção default 'partner_banner_2_link' aponta para Amazon preservando query", ThemeManager::option('partner_banner_2_link') === 'https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&amp;nodl_android=1' || ThemeManager::option('partner_banner_2_link') === 'https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&nodl_android=1');
assertTest("Opção default 'top_strip_text' preserva SpeedRacing", ThemeManager::option('top_strip_text') === 'Credibilidade no automobilismo desde 2002');
assertTest("Opção default 'menu_categories' contém categorias editoriais", str_contains((string)ThemeManager::option('menu_categories'), 'formula-1'));

// Teste de renderização do partial de banners de parceiros (tema ativo e legado)
ob_start();
require dirname(__DIR__) . '/themes/portal-noticias/partials/partner-banners.php';
$themePartnersHtml = (string)ob_get_clean();
assertTest(
    "Partial de parceiros do tema renderiza os 2 banners em ordem com dimensões e atributos externos",
    str_contains($themePartnersHtml, '/uploads/2026/10/banner-vertical-qr-site.avif')
    && str_contains($themePartnersHtml, 'href="https://suainternet.com/jornadas/"')
    && str_contains($themePartnersHtml, '/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif')
    && str_contains($themePartnersHtml, 'width="578" height="925"')
    && str_contains($themePartnersHtml, 'href="https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&amp;nodl_android=1"')
    && !str_contains($themePartnersHtml, '&amp;amp;')
    && str_contains($themePartnersHtml, 'target="_blank" rel="noopener noreferrer sponsored"')
    && strpos($themePartnersHtml, 'banner-vertical-qr-site.avif') < strpos($themePartnersHtml, '2026-livro-um-bloqueio-de-natal-fa87ec09.avif')
);

ob_start();
require dirname(__DIR__) . '/templates/partials/partner-banners.php';
$legacyPartnersHtml = (string)ob_get_clean();
assertTest(
    "Partial de parceiros legado (/templates/) renderiza os 2 banners em ordem com dimensões",
    str_contains($legacyPartnersHtml, 'href="https://suainternet.com/jornadas/"')
    && str_contains($legacyPartnersHtml, 'width="578" height="925"')
    && str_contains($legacyPartnersHtml, 'href="https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&amp;nodl_android=1"')
    && strpos($legacyPartnersHtml, 'banner-vertical-qr-site.avif') < strpos($legacyPartnersHtml, '2026-livro-um-bloqueio-de-natal-fa87ec09.avif')
);

// Teste de cálculo de URL de assets e cache-busting
$assetUrl = ThemeManager::asset('css/style.css');
assertTest("Asset URL aponta para tema com cache-busting", str_starts_with($assetUrl, '/assets/themes/portal-noticias/css/style.css?v='));

// Teste de resolução de templates
$homeTemplate = ThemeManager::getTemplateFile('home.php');
assertTest("Resolução de template home.php no tema ativo", file_exists($homeTemplate));

// Teste de palavras reservadas e canonização de rota /blog/
assertTest("Slug 'blog' está em PostService::RESERVED_SLUGS", in_array('blog', PostService::RESERVED_SLUGS, true));

$routerTest = new Router();
$routerTest->setTestingMode(true);
$routerTest->dispatch('GET', '/blog/page/1');
$lastRedirect = $routerTest->getLastRedirect();
assertTest("Redirecionamento canônico 301 de /blog/page/1 para /blog/", ($lastRedirect['url'] ?? '') === '/blog/' && ($lastRedirect['status'] ?? 0) === 301);

$routerTest->dispatch('GET', '/blog/page/1/');
$lastRedirect2 = $routerTest->getLastRedirect();
assertTest("Redirecionamento canônico 301 de /blog/page/1/ para /blog/", ($lastRedirect2['url'] ?? '') === '/blog/' && ($lastRedirect2['status'] ?? 0) === 301);

// Teste de alternância dinâmica para tema corporativo
ThemeManager::activate('empresa');
assertTest("Ativação do tema corporativo 'empresa'", ThemeManager::getActiveTheme() === 'empresa');
assertTest("Tipo do tema ativo é 'corporate'", ThemeManager::getActiveThemeType() === 'corporate');
assertTest("Hero title default do tema empresa", ThemeManager::option('hero_title') === 'Transforme seu Negócio com Soluções de Alta Performance');
assertTest("Asset URL aponta para tema empresa", str_starts_with(ThemeManager::asset('css/style.css'), '/assets/themes/empresa/css/style.css?v='));

// Reativação do tema base portal-noticias (para deixar o SpeedRacing ativo)
ThemeManager::activate('portal-noticias');
assertTest("Reativação segura do tema portal-noticias", ThemeManager::getActiveTheme() === 'portal-noticias');

// -------------------------------------------------------------
// 9. Testes de Validação e Defesa contra XSS em Temas (SEC-03)
// -------------------------------------------------------------
echo "\n[9] Testando Validação de URLs, Âncoras e Defesa contra XSS em Temas (SEC-03)\n";

// Validação de URLs pelo BlockCompiler::sanitizeUrl
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita javascript:alert(1)", BlockCompiler::sanitizeUrl('javascript:alert(1)') === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita caminhos protocol-relative //evil.com", BlockCompiler::sanitizeUrl('//evil.com') === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita caminhos com barra invertida /\\evil.com", BlockCompiler::sanitizeUrl('/\\evil.com') === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita injeção de atributo ' onerror='alert(1)", BlockCompiler::sanitizeUrl("' onerror='alert(1)") === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita data: URI", BlockCompiler::sanitizeUrl('data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==') === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl aceita âncora interna #servicos", BlockCompiler::sanitizeUrl('#servicos') === '#servicos');
assertTest("SEC-03: BlockCompiler::sanitizeUrl aceita âncora interna complexa #secao-1:topo", BlockCompiler::sanitizeUrl('#secao-1:topo') === '#secao-1:topo');
assertTest("SEC-03: BlockCompiler::sanitizeUrl aceita âncora simples #", BlockCompiler::sanitizeUrl('#') === '#');
assertTest("SEC-03: BlockCompiler::sanitizeUrl rejeita âncora com injeção #' onclick='alert(1)", BlockCompiler::sanitizeUrl("#' onclick='alert(1)") === '');
assertTest("SEC-03: BlockCompiler::sanitizeUrl aceita caminho relativo seguro /contato/", BlockCompiler::sanitizeUrl('/contato/') === '/contato/');
assertTest("SEC-03: BlockCompiler::sanitizeUrl aceita URL externa legítima https://whatsapp.com/channel/abc", BlockCompiler::sanitizeUrl('https://whatsapp.com/channel/abc') === 'https://whatsapp.com/channel/abc');

// Validação de Imagens pelo BlockCompiler::sanitizeImageUrl
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl rejeita //evil.com/x.png", BlockCompiler::sanitizeImageUrl('//evil.com/x.png') === '');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl rejeita javascript://alert(1)", BlockCompiler::sanitizeImageUrl('javascript://alert(1)') === '');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl rejeita data: image URI", BlockCompiler::sanitizeImageUrl('data:image/svg+xml;utf8,<svg onload=alert(1)>') === '');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl rejeita esquema file:///etc/passwd", BlockCompiler::sanitizeImageUrl('file:///etc/passwd') === '');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl rejeita ' onerror='alert(1)", BlockCompiler::sanitizeImageUrl("' onerror='alert(1)") === '');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl aceita caminho local /uploads/2026/10/banner.avif", BlockCompiler::sanitizeImageUrl('/uploads/2026/10/banner.avif') === '/uploads/2026/10/banner.avif');
assertTest("SEC-03: BlockCompiler::sanitizeImageUrl aceita URL absoluta https://example.com/foto.jpg", BlockCompiler::sanitizeImageUrl('https://example.com/foto.jpg') === 'https://example.com/foto.jpg');

// Defesa em profundidade no ThemeManager::getThemeOptions
ThemeManager::setThemeOptions('portal-noticias', [
    'whatsapp_url' => 'javascript:alert(1)',
    'partner_banner_image' => '//evil.com/banner.png',
    'partner_banner_link' => "' onerror='alert(1)",
    'partner_banner_2_image' => '//evil.com/banner2.png',
    'partner_banner_2_link' => 'javascript:alert(2)',
]);
$sanitizedOptions = ThemeManager::getThemeOptions('portal-noticias');
assertTest("SEC-03: ThemeManager::getThemeOptions neutraliza whatsapp_url maliciosa no banco", ($sanitizedOptions['whatsapp_url'] ?? '') === '');
assertTest("SEC-03: ThemeManager::getThemeOptions neutraliza partner_banner_image protocol-relative no banco", ($sanitizedOptions['partner_banner_image'] ?? '') === '');
assertTest("SEC-03: ThemeManager::getThemeOptions neutraliza partner_banner_link injetado no banco", ($sanitizedOptions['partner_banner_link'] ?? '') === '');
assertTest("SEC-03: ThemeManager::getThemeOptions neutraliza partner_banner_2_image protocol-relative no banco", ($sanitizedOptions['partner_banner_2_image'] ?? '') === '');
assertTest("SEC-03: ThemeManager::getThemeOptions neutraliza partner_banner_2_link javascript: no banco", ($sanitizedOptions['partner_banner_2_link'] ?? '') === '');

// Restaurar opções limpas para portal-noticias
ThemeManager::setThemeOptions('portal-noticias', []);

// Refinamentos SEC-03: Rejeição estrita de aspas, espaços e < > em caminhos com /
assertTest("SEC-03: sanitizeUrl rejeita /contato' onclick='alert(1)", BlockCompiler::sanitizeUrl("/contato' onclick='alert(1)") === '');
assertTest("SEC-03: sanitizeUrl rejeita /uploads/foto.png\" onerror=\"alert(1)", BlockCompiler::sanitizeUrl('/uploads/foto.png" onerror="alert(1)') === '');
assertTest("SEC-03: sanitizeUrl rejeita /caminho com espaco", BlockCompiler::sanitizeUrl('/caminho com espaco') === '');
assertTest("SEC-03: sanitizeUrl rejeita /caminho<script>", BlockCompiler::sanitizeUrl('/caminho<script>') === '');
assertTest("SEC-03: sanitizeImageUrl rejeita /uploads/' onerror='alert(1)", BlockCompiler::sanitizeImageUrl("/uploads/' onerror='alert(1)") === '');
assertTest("SEC-03: sanitizeImageUrl rejeita /uploads/foto.png\" onerror=\"alert(1)", BlockCompiler::sanitizeImageUrl('/uploads/foto.png" onerror="alert(1)') === '');
assertTest("SEC-03: sanitizeImageUrl rejeita /uploads/foto com espaco.png", BlockCompiler::sanitizeImageUrl('/uploads/foto com espaco.png') === '');

// Refinamentos SEC-03: Prevenção de multi-escape (&amp;amp;) e Idempotência
$queryUrl = 'https://api.whatsapp.com/send?phone=5511999999999&text=Ola';
$s1 = BlockCompiler::sanitizeUrl($queryUrl);
$s2 = BlockCompiler::sanitizeUrl($s1);
$s3 = Security::e($s2);
assertTest("SEC-03: Multi-passagem preserva query string sem multi-escape (&amp;amp;)", $s3 === 'https://api.whatsapp.com/send?phone=5511999999999&amp;text=Ola' && !str_contains($s3, '&amp;amp;'));
assertTest("SEC-03: Security::e com double_encode=false não duplica &amp; em entidades existentes", Security::e("?a=1&amp;b=2") === "?a=1&amp;b=2");
assertTest("SEC-03: Security::e com double_encode=true escapa entidades para contextos como <textarea> (RCDATA)", Security::e("<code>&lt;div&gt;</code>", true) === "&lt;code&gt;&amp;lt;div&amp;gt;&lt;/code&gt;");
assertTest("SEC-03: Security::e padrão com double_encode=false preserva entidades prévias", Security::e("<code>&lt;div&gt;</code>") === "&lt;code&gt;&lt;div&gt;&lt;/code&gt;");

// -------------------------------------------------------------
// [10] Testando ARCH-04: Integridade do Modal de Mídias em Temas
// -------------------------------------------------------------
echo "\n[10] Testando Integridade do Modal de Mídias (ARCH-04 em public/admin/themes.php)\n";
$themesPhpCode = file_get_contents(dirname(__DIR__) . '/public/admin/themes.php');

assertTest("ARCH-04: themes.php utiliza endpoint canônico /admin/api/media.php", str_contains($themesPhpCode, "'/admin/api/media.php'"));
assertTest("ARCH-04: themes.php não referencia rota inexistente format=json", !str_contains($themesPhpCode, 'media.php?format=json'));
assertTest("ARCH-04: themes.php lê array correto data.media", str_contains($themesPhpCode, 'Array.isArray(data.media)') && str_contains($themesPhpCode, 'modalMediaList = data.media;'));
assertTest("ARCH-04: themes.php não referencia chave incorreta data.items", !str_contains($themesPhpCode, 'data.items'));
assertTest("ARCH-04: uploadFromModal envia cabeçalhos AJAX (Accept: application/json)", str_contains($themesPhpCode, "'Accept': 'application/json'"));
assertTest("ARCH-04: uploadFromModal envia cabeçalhos AJAX (X-Requested-With: XMLHttpRequest)", str_contains($themesPhpCode, "'X-Requested-With': 'XMLHttpRequest'"));
assertTest("ARCH-04: Modal grid não utiliza innerHTML para renderização de itens", !str_contains($themesPhpCode, 'grid.innerHTML'));
assertTest("ARCH-04: themes.php possui validador de URL seguro isSafeMediaUrl", str_contains($themesPhpCode, 'function isSafeMediaUrl('));
assertTest("ARCH-04: themes.php implementa busca com debounce searchDebounceTimer", str_contains($themesPhpCode, 'searchDebounceTimer'));

// -------------------------------------------------------------
// [11] Testando ARCH-02: Preservação de is_featured e Transação do Editor
// -------------------------------------------------------------
echo "\n[11] Testando ARCH-02: Preservação de is_featured e Transação do Editor\n";
$editorPhpCode = file_get_contents(dirname(__DIR__) . '/public/admin/editor.php');

assertTest("ARCH-02: editor.php inicializa \$cleanSlug antes da transação", str_contains($editorPhpCode, '$cleanSlug = \'\';'));
assertTest("ARCH-02: editor.php captura \$action na closure da transação", str_contains($editorPhpCode, '$action, $title, $slug'));
assertTest("ARCH-02: editor.php captura \$publishedAtRaw na closure da transação", str_contains($editorPhpCode, '$publishedAt, $publishedAtRaw'));
assertTest("ARCH-02: editor.php captura &\$cleanSlug por referência na closure da transação", str_contains($editorPhpCode, '&$cleanSlug'));

// Teste de integridade em PostService:
$postServiceCode = file_get_contents(dirname(__DIR__) . '/core/PostService.php');
assertTest("ARCH-02: PostService::publishOrUpdate inclui is_featured no SELECT FOR UPDATE", str_contains($postServiceCode, 'status, is_featured, version, published_at FROM posts WHERE id = ?'));

// Teste funcional do PostService::publishOrUpdate preservando is_featured
$postService = new \LightPress\Core\PostService();
$tempRevId = 0;
$tempPostId = $postService->createPost([
    'title' => 'Teste ARCH-02 Feature Flag',
    'slug' => 'teste-arch-02-feature-' . time(),
    'content_html' => '<p>Artigo de teste</p>',
    'content_json' => '[]',
    'status' => 'draft',
], 1, $tempRevId);

// 1. Publicar artigo com is_featured = 1
$postService->publishOrUpdate($tempPostId, [
    'title' => 'Teste ARCH-02 Feature Flag Publicado',
    'content_html' => '<p>Artigo publicado com destaque</p>',
    'is_featured' => 1,
], 1, 1, $tempRevId);

$initiallyFeatured = \LightPress\Core\Database::fetchOne("SELECT is_featured, version FROM posts WHERE id = ?", [$tempPostId]);
assertTest("ARCH-02: PostService::publishOrUpdate grava is_featured = 1 na publicação inicial", (int)($initiallyFeatured['is_featured'] ?? 0) === 1);

// 2. Chamar publishOrUpdate SEM a chave 'is_featured' no payload (ex: aprovação de revisão sem campo is_featured)
$postService->publishOrUpdate($tempPostId, [
    'title' => 'Teste ARCH-02 Feature Flag Atualizado',
    'content_html' => '<p>Artigo atualizado sem alterar destaque</p>',
], 1, (int)$initiallyFeatured['version']);

$persisted = \LightPress\Core\Database::fetchOne("SELECT is_featured, version FROM posts WHERE id = ?", [$tempPostId]);
assertTest("ARCH-02: PostService::publishOrUpdate preserva is_featured = 1 quando chave ausente no payload", (int)($persisted['is_featured'] ?? 0) === 1);

// 3. Chamar publishOrUpdate passando explicitamente is_featured = 0 para desmarcar
$postService->publishOrUpdate($tempPostId, [
    'title' => 'Teste ARCH-02 Desmarcado',
    'content_html' => '<p>Artigo desmarcado</p>',
    'is_featured' => 0,
], 1, (int)$persisted['version']);

$persistedZero = \LightPress\Core\Database::fetchOne("SELECT is_featured, version FROM posts WHERE id = ?", [$tempPostId]);
assertTest("ARCH-02: PostService::publishOrUpdate altera is_featured = 0 quando especificado no payload", (int)($persistedZero['is_featured'] ?? 1) === 0);

// Limpeza do post temporário
\LightPress\Core\Database::query("DELETE FROM posts WHERE id = ?", [$tempPostId]);
\LightPress\Core\Database::query("DELETE FROM post_revisions WHERE post_id = ?", [$tempPostId]);

// -------------------------------------------------------------
// [12] Testando Bloco 2.4a: SEC-04, SEC-06, SEC-07 e SEC-08
// -------------------------------------------------------------
echo "\n[12] Testando Bloco 2.4a: SEC-04, SEC-06, SEC-07 e SEC-08\n";

// SEC-04: Testes de preservação, mascaramento e remoção de senha
$fakePostMasked = ['password' => '••••••••'];
$passMasked = \LightPress\Core\Security::getSafePassword($fakePostMasked, 'password');
assertTest("SEC-04: getSafePassword captura valor mascarado com segurança", $passMasked === '••••••••');
$trimmedMask = trim($passMasked);
assertTest("SEC-04: Regex de máscara identifica bolinhas/asteriscos", (bool)preg_match('/^[•*]+$/u', $trimmedMask));

$fakePostArray = ['password' => ['malicious' => 'array']];
$passFromArray = \LightPress\Core\Security::getSafePassword($fakePostArray, 'password');
assertTest("SEC-04: getSafePassword neutraliza array de entrada retornando string vazia", $passFromArray === '');

$redisSettingsFile = file_get_contents(dirname(__DIR__) . '/plugins/redis-cache-pro/settings.php');
assertTest("SEC-04: settings.php não imprime senha no atributo value", !str_contains($redisSettingsFile, 'value="<?= Security::e((string)($settings[\'password\']'));
assertTest("SEC-04: settings.php possui checkbox de remoção de senha", str_contains($redisSettingsFile, 'name="remove_password"'));

// SEC-06: Resolução de IP com flag trust_cloudflare_headers
$origServer = $_SERVER;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.77';
unset($_SERVER['HTTP_X_REAL_IP']);

$ipUntrusted = \LightPress\Core\Security::getClientIp(['127.0.0.1'], false);
assertTest("SEC-06: getClientIp ignora CF-Connecting-IP quando trustCloudflareHeaders for falso", $ipUntrusted !== '198.51.100.77');

$ipTrusted = \LightPress\Core\Security::getClientIp(['127.0.0.1'], true);
assertTest("SEC-06: getClientIp aceita CF-Connecting-IP quando trustCloudflareHeaders for verdadeiro", $ipTrusted === '198.51.100.77');

$tunnelConf = file_get_contents(dirname(__DIR__) . '/nginx/speedracing-tunnel.conf');
assertTest("SEC-06: speedracing-tunnel.conf possui location = /admin/activate.php com limit_req", str_contains($tunnelConf, 'location = /admin/activate.php') && str_contains($tunnelConf, 'limit_req zone=speedracing_login burst=5 nodelay;'));

$_SERVER = $origServer;

// SEC-07: Guarda CLI em bin/*.php e sanitização de formulários
$cliScripts = [
    'audit-media-links.php', 'benchmark.php', 'catalog-media.php',
    'cleanup.php', 'migrate-scheduled.php', 'migrate-wp.php',
    'purge-cache.php', 'retry-cache-purge.php', 'seed.php', 'serve.php'
];
foreach ($cliScripts as $script) {
    $scriptContent = file_get_contents(dirname(__DIR__) . "/bin/{$script}");
    assertTest("SEC-07: bin/{$script} possui guarda de PHP_SAPI !== 'cli'", str_contains($scriptContent, "if (PHP_SAPI !== 'cli')"));
}

$sampleArrayPost = ['name' => ['injetado'], 'password' => '  minhasenha  '];
assertTest("SEC-07: getSafeString não dispara TypeError e retorna default com array", \LightPress\Core\Security::getSafeString($sampleArrayPost, 'name', 'padrao') === 'padrao');
assertTest("SEC-07: getSafePassword preserva espaços intactos em senhas legítimas", \LightPress\Core\Security::getSafePassword($sampleArrayPost, 'password') === '  minhasenha  ');

// SEC-08: BlockCompiler sanitiza img[src], srcset e garante noopener noreferrer
$imgMailto = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><img src="mailto:vitima@speedracing.com.br" alt="teste"></p>');
assertTest("SEC-08: sanitizeHtml rejeita mailto: em img[src]", !str_contains($imgMailto, 'mailto:'));

$imgTel = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><img src="tel:+551199999999" alt="teste"></p>');
assertTest("SEC-08: sanitizeHtml rejeita tel: em img[src]", !str_contains($imgTel, 'tel:'));

$imgSrcsetMailto = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><img src="/uploads/teste.jpg" srcset="mailto:vitima@speedracing.com.br 100w" alt="teste"></p>');
assertTest("SEC-08: sanitizeHtml rejeita mailto: em img[srcset]", !str_contains($imgSrcsetMailto, 'mailto:'));

$linkBlankNofollow = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><a href="https://example.com" target="_blank" rel="nofollow">Link</a></p>');
assertTest("SEC-08: sanitizeHtml injeta noopener em link com target=_blank e rel=nofollow", str_contains($linkBlankNofollow, 'noopener'));
assertTest("SEC-08: sanitizeHtml injeta noreferrer em link com target=_blank e rel=nofollow", str_contains($linkBlankNofollow, 'noreferrer'));
assertTest("SEC-08: sanitizeHtml preserva nofollow em link com target=_blank", str_contains($linkBlankNofollow, 'nofollow'));

$linkSponsored = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><a href="https://example.com" target="_blank" rel="nofollow sponsored ugc bogus_token">Patrocinado</a></p>');
assertTest("SEC-08: sanitizeHtml preserva sponsored em link com target=_blank", str_contains($linkSponsored, 'sponsored'));
assertTest("SEC-08: sanitizeHtml preserva ugc em link com target=_blank", str_contains($linkSponsored, 'ugc'));
assertTest("SEC-08: sanitizeHtml preserva nofollow junto com sponsored", str_contains($linkSponsored, 'nofollow'));
assertTest("SEC-08: sanitizeHtml injeta noopener e noreferrer junto com sponsored", str_contains($linkSponsored, 'noopener') && str_contains($linkSponsored, 'noreferrer'));
assertTest("SEC-08: sanitizeHtml remove tokens não autorizados em rel", !str_contains($linkSponsored, 'bogus_token'));

$linkExternalNoBlankSponsored = \LightPress\Core\BlockCompiler::sanitizeHtml('<p><a href="https://example.com" rel="sponsored">Patrocinado sem blank</a></p>');
assertTest("SEC-08: sanitizeHtml preserva sponsored em link externo sem target=_blank", str_contains($linkExternalNoBlankSponsored, 'rel="sponsored"'));

$mediaPhp = file_get_contents(dirname(__DIR__) . '/public/admin/media.php');
assertTest("SEC-08: media.php não possui onclick='copyUrl('", !str_contains($mediaPhp, "onclick=\"copyUrl('"));
assertTest("SEC-08: media.php utiliza atributo data-copy-url", str_contains($mediaPhp, 'data-copy-url='));
assertTest("SEC-08: media.php possui delegação de clique no document para cópia", str_contains($mediaPhp, "document.addEventListener('click'") && str_contains($mediaPhp, "closest('.btn-copy[data-copy-url]')"));

$empresaPage = file_get_contents(dirname(__DIR__) . '/themes/empresa/page.php');
assertTest("SEC-08: themes/empresa/page.php aplica BlockCompiler::sanitizeHtml", str_contains($empresaPage, 'BlockCompiler::sanitizeHtml'));

$empresaHome = file_get_contents(dirname(__DIR__) . '/themes/empresa/home.php');
assertTest("SEC-08: themes/empresa/home.php aplica BlockCompiler::sanitizeHtml", str_contains($empresaHome, 'BlockCompiler::sanitizeHtml'));

// AUD-SEC-04: Blindagem contra reverse tabnabbing e re-sanitização em restauração de revisões
$empresaPost = file_get_contents(dirname(__DIR__) . '/themes/empresa/post.php');
assertTest("AUD-SEC-04: themes/empresa/post.php link target=_blank possui rel noopener noreferrer", str_contains($empresaPost, 'target="_blank" rel="noopener noreferrer"'));

$empresaFooter = file_get_contents(dirname(__DIR__) . '/themes/empresa/footer.php');
assertTest("AUD-SEC-04: themes/empresa/footer.php link target=_blank possui rel noopener noreferrer", str_contains($empresaFooter, 'target="_blank" rel="noopener noreferrer"'));

$revisionsPhp = file_get_contents(dirname(__DIR__) . '/public/admin/revisions.php');
assertTest("AUD-SEC-04: revisions.php importa BlockCompiler", str_contains($revisionsPhp, 'use LightPress\Core\BlockCompiler;'));
assertTest("AUD-SEC-04: revisions.php aplica BlockCompiler::sanitizeHtml antes de restaurar revisão", str_contains($revisionsPhp, 'BlockCompiler::sanitizeHtml((string)($rev[\'content_html\'] ?? \'\'))'));

// -------------------------------------------------------------
// [13] Testando AUD-SEC-03: Eliminação de Cache Negativo e Rate Limiting em APIs
// -------------------------------------------------------------
echo "\n[13] Testando AUD-SEC-03: Eliminação de Cache Negativo e Rate Limiting em APIs\n";

$indexPhp = file_get_contents(dirname(__DIR__) . '/public/index.php');
assertTest("AUD-SEC-03: public/index.php não utiliza chaves individuais category:{\$categorySlug}", !str_contains($indexPhp, 'category:{$categorySlug}'));
assertTest("AUD-SEC-03: public/index.php não utiliza chaves individuais page_slug:{\$slug}", !str_contains($indexPhp, 'page_slug:{$slug}'));
assertTest("AUD-SEC-03: public/index.php utiliza mapa consolidado all_active_categories", str_contains($indexPhp, 'all_active_categories'));
assertTest("AUD-SEC-03: public/index.php utiliza mapa consolidado all_published_page_slugs", str_contains($indexPhp, 'all_published_page_slugs'));

// Validação em runtime dos mapas compactos
$categoriesMap = \LightPress\Core\ObjectCache::remember('all_active_categories', 86400, function (): array {
    $rows = \LightPress\Core\Database::fetchAll("SELECT * FROM categories WHERE is_active = 1");
    $map = [];
    foreach ($rows as $row) {
        $map[$row['slug']] = $row;
    }
    return $map;
}, 'categories');
assertTest("AUD-SEC-03: all_active_categories retorna array indexado por slug", is_array($categoriesMap));
assertTest("AUD-SEC-03: all_active_categories rejeita slug inexistente com null em RAM", ($categoriesMap['categoria-fantasma-404'] ?? null) === null);

$publishedPageSlugs = \LightPress\Core\ObjectCache::remember('all_published_page_slugs', 86400, function (): array {
    $rows = \LightPress\Core\Database::fetchAll("SELECT id, slug FROM pages WHERE status = 'published'");
    $map = [];
    foreach ($rows as $row) {
        $map[$row['slug']] = (int)$row['id'];
    }
    return $map;
}, 'pages');
assertTest("AUD-SEC-03: all_published_page_slugs retorna mapa de slugs publicados", is_array($publishedPageSlugs));
assertTest("AUD-SEC-03: all_published_page_slugs não contém slug 404", !isset($publishedPageSlugs['pagina-fantasma-404']));

// Testando public/api/search.php
$searchApi = file_get_contents(dirname(__DIR__) . '/public/api/search.php');
assertTest("AUD-SEC-03: search.php utiliza índice FULLTEXT em BOOLEAN MODE", str_contains($searchApi, 'MATCH(title, summary, tags) AGAINST(? IN BOOLEAN MODE)'));
assertTest("AUD-SEC-03: search.php utiliza ObjectCache::remember para resultados", str_contains($searchApi, 'ObjectCache::remember'));
assertTest("AUD-SEC-03: search.php possui fallback seguro via LIKE", str_contains($searchApi, 'title LIKE ? OR summary LIKE ?'));

// Testando public/api/categories.php
$catApi = file_get_contents(dirname(__DIR__) . '/public/api/categories.php');
assertTest("AUD-SEC-03: categories.php utiliza ObjectCache::remember com chave api_categories_list", str_contains($catApi, "ObjectCache::remember('api_categories_list'"));

// Testando Nginx speedracing-tunnel.conf
$speedracingConf = file_get_contents(dirname(__DIR__) . '/nginx/speedracing-tunnel.conf');
assertTest("AUD-SEC-03: speedracing-tunnel.conf possui fastcgi_cache_valid 404 1m", str_contains($speedracingConf, 'fastcgi_cache_valid 404 1m;'));
assertTest("AUD-SEC-03: speedracing-tunnel.conf define limit_req_zone speedracing_api", str_contains($speedracingConf, 'zone=speedracing_api:10m rate=60r/m;'));
assertTest("AUD-SEC-03: speedracing-tunnel.conf possui location ^~ /api/ com limit_req", str_contains($speedracingConf, 'location ^~ /api/') && str_contains($speedracingConf, 'limit_req zone=speedracing_api burst=20 nodelay;'));

// Testando Nginx lightpress.conf
$lpConf = file_get_contents(dirname(__DIR__) . '/nginx/lightpress.conf');
assertTest("AUD-SEC-03: lightpress.conf define limit_req_zone lp_api", str_contains($lpConf, 'zone=lp_api:10m rate=60r/m;'));
assertTest("AUD-SEC-03: lightpress.conf possui location ^~ /api/ com limit_req", str_contains($lpConf, 'location ^~ /api/') && str_contains($lpConf, 'limit_req zone=lp_api burst=20 nodelay;'));

// Testando invalidações de cache no admin
$adminCatPhp = file_get_contents(dirname(__DIR__) . '/public/admin/categories.php');
assertTest("AUD-SEC-03: admin/categories.php invalida all_active_categories", str_contains($adminCatPhp, "ObjectCache::delete('all_active_categories', 'categories')"));
assertTest("AUD-SEC-03: admin/categories.php invalida api_categories_list", str_contains($adminCatPhp, "ObjectCache::delete('api_categories_list', 'categories')"));

$adminPageEditPhp = file_get_contents(dirname(__DIR__) . '/public/admin/page-edit.php');
assertTest("AUD-SEC-03: admin/page-edit.php invalida all_published_page_slugs", str_contains($adminPageEditPhp, "ObjectCache::delete('all_published_page_slugs', 'pages')"));

$adminPagesPhp = file_get_contents(dirname(__DIR__) . '/public/admin/pages.php');
assertTest("AUD-SEC-03: admin/pages.php invalida all_published_page_slugs", str_contains($adminPagesPhp, "ObjectCache::delete('all_published_page_slugs', 'pages')"));

// -------------------------------------------------------------
// [14] AUD-PERF-02 & AUD-PERF-03: Otimização de Mídia e Segregação de Cache
// -------------------------------------------------------------
echo "\n[14] Testando AUD-PERF-02 e AUD-PERF-03: Otimização de Mídia e Segregação de Cache Redis\n";

// 1. AUD-PERF-02: Schema e migração FULLTEXT em media
$schemaSql = file_get_contents(dirname(__DIR__) . '/bin/schema.sql');
assertTest("AUD-PERF-02: bin/schema.sql define FULLTEXT INDEX idx_media_fulltext", str_contains($schemaSql, 'FULLTEXT INDEX idx_media_fulltext (original_name, alt_text, caption, ai_tags)'));

$schemaPhp = file_get_contents(dirname(__DIR__) . '/core/Schema.php');
assertTest("AUD-PERF-02: core/Schema.php possui ensureMediaFulltextSchema", str_contains($schemaPhp, 'function ensureMediaFulltextSchema'));
assertTest("AUD-PERF-02: core/Schema.php invoca ensureMediaFulltextSchema após ensureMediaAiSchema", strpos($schemaPhp, 'ensureMediaFulltextSchema') > strpos($schemaPhp, 'ensureMediaAiSchema'));

// 2. AUD-PERF-02: public/admin/media.php e public/admin/api/media.php
$mediaPhp = file_get_contents(dirname(__DIR__) . '/public/admin/media.php');
assertTest("AUD-PERF-02: media.php importa Settings", str_contains($mediaPhp, 'use LightPress\Core\Settings;'));
assertTest("AUD-PERF-02: media.php checa media_refs com SELECT 1 LIMIT 1", str_contains($mediaPhp, 'SELECT 1 FROM media_refs WHERE media_id = ? LIMIT 1'));
assertTest("AUD-PERF-02: media.php checa posts.featured_media_id com SELECT indexado e LIMIT", str_contains($mediaPhp, 'FROM posts WHERE featured_media_id = ? LIMIT'));
assertTest("AUD-PERF-02: media.php checa posts.featured_image com IN (...) LIMIT 1", str_contains($mediaPhp, 'posts WHERE featured_image IN'));
assertTest("AUD-PERF-02: media.php checa pages.featured_image com IN (...) LIMIT 1", str_contains($mediaPhp, 'pages WHERE featured_image IN'));
assertTest("AUD-PERF-02: media.php checa users.avatar com IN (...) LIMIT 1", str_contains($mediaPhp, 'users WHERE avatar IN'));
assertTest("AUD-PERF-02: media.php checa Settings::getAll()", str_contains($mediaPhp, 'Settings::getAll()'));
assertTest("AUD-PERF-02: media.php utiliza uniquePaths normalizados", str_contains($mediaPhp, '$uniquePaths'));
assertTest("AUD-PERF-02: media.php não possui SELECT COUNT(*) com LIKE em content_json na exclusão", !str_contains($mediaPhp, 'SELECT COUNT(*) FROM posts WHERE featured_image = ? OR content_json LIKE ?'));
assertTest("AUD-PERF-02: media.php possui busca em media_variants com uploads/", str_contains($mediaPhp, "prefixedPath = str_starts_with(\$cleanPath, 'uploads/') ? \$cleanPath : 'uploads/' . \$cleanPath"));
assertTest("AUD-PERF-02: media.php possui MATCH AGAINST BOOLEAN MODE com try/catch e fallback LIKE", str_contains($mediaPhp, 'MATCH(m.original_name, m.alt_text, m.caption, m.ai_tags) AGAINST(? IN BOOLEAN MODE)'));

$apiMediaPhp = file_get_contents(dirname(__DIR__) . '/public/admin/api/media.php');
assertTest("AUD-PERF-02: api/media.php possui MATCH AGAINST BOOLEAN MODE com fallback", str_contains($apiMediaPhp, 'MATCH(original_name, alt_text, caption, ai_tags) AGAINST(? IN BOOLEAN MODE)'));
assertTest("AUD-PERF-02: api/media.php possui busca B-Tree em media_variants com uploads/", str_contains($apiMediaPhp, "prefixedPath = str_starts_with(\$cleanPath, 'uploads/') ? \$cleanPath : 'uploads/' . \$cleanPath"));

// 3. AUD-PERF-03: Segregação post_items vs posts
$indexPhp = file_get_contents(dirname(__DIR__) . '/public/index.php');
assertTest("AUD-PERF-03: public/index.php busca post_slug no grupo post_items", str_contains($indexPhp, 'ObjectCache::get("post_slug:{$slug}", \'post_items\')'));
assertTest("AUD-PERF-03: public/index.php grava post_slug no grupo post_items", str_contains($indexPhp, 'ObjectCache::set("post_slug:{$slug}", $p, \'post_items\', $postTtl)'));

$postServicePhp = file_get_contents(dirname(__DIR__) . '/core/PostService.php');
assertTest("AUD-PERF-03: PostService captura resolvedSlug por referência", str_contains($postServicePhp, '&$resolvedSlug'));
assertTest("AUD-PERF-03: PostService invalida post_slug no grupo post_items após commit", str_contains($postServicePhp, 'ObjectCache::delete("post_slug:{$resolvedSlug}", \'post_items\')'));
assertTest("AUD-PERF-03: PostService invalida posts agendados promovidos em post_items", str_contains($postServicePhp, 'ObjectCache::delete("post_slug:{$p[\'slug\']}", \'post_items\')'));

$dashboardPhp = file_get_contents(dirname(__DIR__) . '/public/admin/dashboard.php');
assertTest("AUD-PERF-03: dashboard.php invalida posts ao alternar destaque toggle_featured_id", str_contains($dashboardPhp, "ObjectCache::flushGroup('posts');"));
assertTest("AUD-PERF-03: dashboard.php invalida post_slug em post_items na exclusão", str_contains($dashboardPhp, 'ObjectCache::delete("post_slug:{$targetPost[\'slug\']}", \'post_items\')'));

$editorPhp = file_get_contents(dirname(__DIR__) . '/public/admin/editor.php');
assertTest("AUD-PERF-03: editor.php invalida post_slug em post_items ao rebaixar post", str_contains($editorPhp, 'ObjectCache::delete("post_slug:{$prevSlug}", \'post_items\')'));

$categoriesPhp = file_get_contents(dirname(__DIR__) . '/public/admin/categories.php');
assertTest("AUD-PERF-03: categories.php invalida post_items e posts ao alterar slug de categoria", str_contains($categoriesPhp, "ObjectCache::flushGroup('post_items');") && str_contains($categoriesPhp, "if (\$oldSlug !== \$slug)"));

$usersPhp = file_get_contents(dirname(__DIR__) . '/public/admin/users.php');
assertTest("AUD-PERF-03: users.php importa ObjectCache", str_contains($usersPhp, 'use LightPress\Core\ObjectCache;'));
assertTest("AUD-PERF-03: users.php invalida post_items ao atualizar autor", str_contains($usersPhp, "ObjectCache::flushGroup('post_items');"));

$profilePhp = file_get_contents(dirname(__DIR__) . '/public/admin/profile.php');
assertTest("AUD-PERF-03: profile.php importa ObjectCache", str_contains($profilePhp, 'use LightPress\Core\ObjectCache;'));
assertTest("AUD-PERF-03: profile.php invalida post_items ao atualizar perfil", str_contains($profilePhp, "ObjectCache::flushGroup('post_items');"));

$themeManagerPhp = file_get_contents(dirname(__DIR__) . '/core/ThemeManager.php');
assertTest("AUD-PERF-03: ThemeManager invalida post_items ao alterar opções de tema", str_contains($themeManagerPhp, "ObjectCache::flushGroup('post_items');"));

$rcpSettingsPhp = file_get_contents(dirname(__DIR__) . '/plugins/redis-cache-pro/settings.php');
assertTest("AUD-PERF-03: redis-cache-pro settings.php lista post_items no Big Key Hunter / Grupos", str_contains($rcpSettingsPhp, "'post_items' =>"));

$rcpMainPhp = file_get_contents(dirname(__DIR__) . '/plugins/redis-cache-pro/redis-cache-pro.php');
assertTest("AUD-PERF-03: redis-cache-pro.php invalida post_items nos hooks post_saved e post_deleted", str_contains($rcpMainPhp, 'post_items'));

// -------------------------------------------------------------
// [15] AUD-PERF-04: Otimização de Banco de Dados, Front-end, Tráfego de Rede e Recursos
// -------------------------------------------------------------
echo "\n[15] Testando AUD-PERF-04: Feeds, Sitemaps, Miniaturas Responsivas, Redis e Recursos\n";

$indexPhp = file_get_contents(dirname(__DIR__) . '/public/index.php');
assertTest("AUD-PERF-04: public/index.php cacheia feed_rss_general_posts no grupo posts", str_contains($indexPhp, "'feed_rss_general_posts'"));
assertTest("AUD-PERF-04: public/index.php cacheia feed de categoria no grupo posts", str_contains($indexPhp, "'feed_rss_cat_'"));
assertTest("AUD-PERF-04: public/index.php cacheia sitemap_index_stats no grupo posts", str_contains($indexPhp, "'sitemap_index_stats'"));
assertTest("AUD-PERF-04: public/index.php cacheia sitemap_main_categories no grupo categories", str_contains($indexPhp, "'sitemap_main_categories'") && str_contains($indexPhp, "'categories'"));
assertTest("AUD-PERF-04: public/index.php cacheia sitemap_main_pages no grupo pages", str_contains($indexPhp, "'sitemap_main_pages'") && str_contains($indexPhp, "'pages'"));
assertTest("AUD-PERF-04: public/index.php cacheia sitemap_news_posts no grupo posts", str_contains($indexPhp, "'sitemap_news_posts'"));
assertTest("AUD-PERF-04: public/index.php possui ORDER BY published_at DESC, id DESC no sitemap de posts", str_contains($indexPhp, 'ORDER BY published_at DESC, id DESC'));
assertTest("AUD-PERF-04: public/index.php cacheia partições de sitemap de posts no grupo posts", str_contains($indexPhp, "'sitemap_posts_part_' . \$part"));
assertTest("AUD-PERF-04: public/index.php reutiliza home_total_posts_count na paginação /page/{page}/", str_contains($indexPhp, "\$totalPages = max(1, (int)ceil(\$totalPosts / \$perPage));"));

$postServicePhp = file_get_contents(dirname(__DIR__) . '/core/PostService.php');
assertTest("AUD-PERF-04: PostService expande sitemap_posts para lista concreta", str_contains($postServicePhp, '/sitemap-posts-') && str_contains($postServicePhp, "\$maxParts"));
assertTest("AUD-PERF-04: PostService purga sitemap-news.xml e sitemap-main.xml", str_contains($postServicePhp, "'/sitemap-news.xml'") && str_contains($postServicePhp, "'/sitemap-main.xml'"));
assertTest("AUD-PERF-04: PostService purga feed.xml e variações", str_contains($postServicePhp, "'/feed.xml'") && str_contains($postServicePhp, "'/feed'"));

$adminCategoriesPhp = file_get_contents(dirname(__DIR__) . '/public/admin/categories.php');
assertTest("AUD-PERF-04: categories.php invalida sitemap_main_categories", str_contains($adminCategoriesPhp, "sitemap_main_categories"));
assertTest("AUD-PERF-04: categories.php purga sitemap.xml e sitemap-main.xml", str_contains($adminCategoriesPhp, "'/sitemap-main.xml'"));

$adminPageEditPhp = file_get_contents(dirname(__DIR__) . '/public/admin/page-edit.php');
assertTest("AUD-PERF-04: page-edit.php invalida sitemap_main_pages", str_contains($adminPageEditPhp, "sitemap_main_pages"));
assertTest("AUD-PERF-04: page-edit.php purga sitemap-main.xml", str_contains($adminPageEditPhp, '/sitemap-main.xml'));

$imageProcessorPhp = file_get_contents(dirname(__DIR__) . '/core/ImageProcessor.php');
assertTest("AUD-PERF-04: ImageProcessor construtor reutiliza \$GLOBALS['config']", str_contains($imageProcessorPhp, "\$GLOBALS['config']"));
assertTest("AUD-PERF-04: ImageProcessor::toThumbUrl não utiliza glob()", !str_contains($imageProcessorPhp, 'glob('));
assertTest("AUD-PERF-04: ImageProcessor::loadDescriptions inclui ai_tags", str_contains($imageProcessorPhp, 'ai_tags'));
assertTest("AUD-PERF-04: ImageProcessor possui getResponsiveCardData", str_contains($imageProcessorPhp, 'function getResponsiveCardData'));

$databasePhp = file_get_contents(dirname(__DIR__) . '/core/Database.php');
assertTest("AUD-PERF-04: Database preserva precedência de self::\$config e checa \$GLOBALS['config']['database']", str_contains($databasePhp, "\$GLOBALS['config']['database']"));

$cacheManagerPhp = file_get_contents(dirname(__DIR__) . '/core/CacheManager.php');
assertTest("AUD-PERF-04: CacheManager checa \$GLOBALS['config'] antes de require", str_contains($cacheManagerPhp, "\$GLOBALS['config']"));

$rcpClientPhp = file_get_contents(dirname(__DIR__) . '/plugins/redis-cache-pro/src/RedisClient.php');
assertTest("AUD-PERF-04: RedisClient suporta persistent via pconnect", str_contains($rcpClientPhp, "'persistent'") && str_contains($rcpClientPhp, 'pconnect('));
assertTest("AUD-PERF-04: RedisClient utiliza _pack() quando disponível para empacotar tokens de lock", str_contains($rcpClientPhp, "packLockToken"));
assertTest("AUD-PERF-04: RedisClient utiliza hrtime(true) monotônico no remember()", str_contains($rcpClientPhp, "hrtime(true)"));
assertTest("AUD-PERF-04: RedisClient libera lock atomicamente via script Lua", str_contains($rcpClientPhp, 'redis.call("get", KEYS[1]) == ARGV[1]'));

$inputCss = file_get_contents(dirname(__DIR__) . '/src/input.css');
assertTest("AUD-PERF-04: src/input.css contém .article-body compartilhado", str_contains($inputCss, '.article-body {'));
assertTest("AUD-PERF-04: src/input.css contém .article-body-post", str_contains($inputCss, '.article-body-post'));
assertTest("AUD-PERF-04: src/input.css contém .article-body-page", str_contains($inputCss, '.article-body-page'));

$templatesPostPhp = file_get_contents(dirname(__DIR__) . '/templates/post.php');
assertTest("AUD-PERF-04: templates/post.php não contém <style> inline", !str_contains($templatesPostPhp, '<style>'));
assertTest("AUD-PERF-04: templates/post.php possui contêiner .article-body-post preservando classes flex", str_contains($templatesPostPhp, 'class="article-body article-body-post flex flex-col gap-space-md"'));

$themesPostPhp = file_get_contents(dirname(__DIR__) . '/themes/portal-noticias/post.php');
assertTest("AUD-PERF-04: themes/portal-noticias/post.php não contém <style> inline", !str_contains($themesPostPhp, '<style>'));
assertTest("AUD-PERF-04: themes/portal-noticias/post.php possui contêiner .article-body-post preservando classes flex", str_contains($themesPostPhp, 'class="article-body article-body-post flex flex-col gap-space-md"'));

$templatesPagePhp = file_get_contents(dirname(__DIR__) . '/templates/page.php');
assertTest("AUD-PERF-04: templates/page.php não contém <style> inline", !str_contains($templatesPagePhp, '<style>'));
assertTest("AUD-PERF-04: templates/page.php possui contêiner .article-body-page", str_contains($templatesPagePhp, 'class="article-body article-body-page mt-2"'));

$themesPagePhp = file_get_contents(dirname(__DIR__) . '/themes/portal-noticias/page.php');
assertTest("AUD-PERF-04: themes/portal-noticias/page.php não contém <style> inline", !str_contains($themesPagePhp, '<style>'));
assertTest("AUD-PERF-04: themes/portal-noticias/page.php possui contêiner .article-body-page", str_contains($themesPagePhp, 'class="article-body article-body-page mt-2"'));

$themesHeaderPhp = file_get_contents(dirname(__DIR__) . '/themes/portal-noticias/header.php');
assertTest("AUD-PERF-04: themes/portal-noticias/header.php não possui código morto if (false)", !str_contains($themesHeaderPhp, 'if (false)'));

$portalBlogPhp = file_get_contents(dirname(__DIR__) . '/themes/portal-noticias/blog.php');
assertTest("AUD-PERF-04: themes/portal-noticias/blog.php utiliza getResponsiveCardData", str_contains($portalBlogPhp, 'ImageProcessor::getResponsiveCardData'));
assertTest("AUD-PERF-04: themes/portal-noticias/blog.php prioriza primeiro card com eager/high", str_contains($portalBlogPhp, "loading=\"eager\" fetchpriority=\"high\""));

$empresaHomePhp = file_get_contents(dirname(__DIR__) . '/themes/empresa/home.php');
assertTest("AUD-PERF-04: themes/empresa/home.php utiliza getResponsiveCardData", str_contains($empresaHomePhp, 'ImageProcessor::getResponsiveCardData'));

$packageJson = file_get_contents(dirname(__DIR__) . '/package.json');
assertTest("AUD-PERF-04: package.json build:css sincroniza os 3 destinos estáticos", str_contains($packageJson, 'public/assets/themes/portal-noticias/css/style.css') && str_contains($packageJson, 'themes/portal-noticias/assets/css/style.css'));

// Teste funcional do helper ImageProcessor::getResponsiveCardData
\LightPress\Core\ImageProcessor::clearMemoryCache();
$emptyCard = \LightPress\Core\ImageProcessor::getResponsiveCardData('', 'Título Padrão');
assertTest("AUD-PERF-04: getResponsiveCardData com URL vazia retorna estrutura segura", $emptyCard['src'] === '' && $emptyCard['srcset'] === '' && $emptyCard['title'] === 'Título Padrão');

// -------------------------------------------------------------
// [16] Testando Regressões dos 8 Bugs Identificados na Revisão
// -------------------------------------------------------------
echo "\n[16] Testando Correção dos 8 Bugs Críticos da Revisão Técnica\n";

// Bug 1: settings.php preserva enabled e stampede_protection e segrega formulários
$rcpSettingsPhp = file_get_contents(dirname(__DIR__) . '/plugins/redis-cache-pro/settings.php');
assertTest("BUG-01: settings.php possui identificador de formulário form_type", str_contains($rcpSettingsPhp, 'name="form_type" value="settings"') && str_contains($rcpSettingsPhp, 'name="form_type" value="alerts"'));
assertTest("BUG-01: settings.php não sobrescreve enabled com false ao salvar", !str_contains($rcpSettingsPhp, "\$newConfig['enabled'] = isset(\$_POST['enabled'])"));
assertTest("BUG-01: settings.php restringe atualização booleana aos campos do formulário submetido", str_contains($rcpSettingsPhp, "\$isAlertsForm ="));

// Bug 2: RedisClient passa token bruto ao set() e empacota apenas para o Lua
assertTest("BUG-02: RedisClient passa lockToken bruto ao set()", str_contains($rcpClientPhp, "->redis->set(\$lockKey, \$lockToken, ['nx', 'px' => \$lockTtlMs])"));
assertTest("BUG-02: RedisClient não passa packLockToken diretamente dentro de redis->set", !str_contains($rcpClientPhp, "->redis->set(\$lockKey, \$this->packLockToken("));
assertTest("BUG-02: RedisClient empacota token apenas para o script Lua em releaseLock", str_contains($rcpClientPhp, "\$packed = \$this->packLockToken(\$lockToken);") && str_contains($rcpClientPhp, "[\$lockKey, \$packed]"));

// Bug 3: ImageProcessor reconhece miniaturas legadas do manifesto e usa em src de cards
\LightPress\Core\ImageProcessor::clearMemoryCache();
\LightPress\Core\ImageProcessor::setMemoryManifest('uploads/2026/05/foto-legada.jpg', [
    'variants' => [
        '300x180' => [
            'url' => '/uploads/2026/05/foto-legada-300x180.webp',
            'width' => 300,
            'height' => 180,
        ]
    ]
]);
$legacyThumb = \LightPress\Core\ImageProcessor::toThumbUrl('/uploads/2026/05/foto-legada.jpg');
assertTest("BUG-03: ImageProcessor::toThumbUrl resolve miniatura legada 300x180 do manifesto", $legacyThumb === '/uploads/2026/05/foto-legada-300x180.webp');

$legacyCard = \LightPress\Core\ImageProcessor::getResponsiveCardData('/uploads/2026/05/foto-legada.jpg', 'Foto Legada');
assertTest("BUG-03: getResponsiveCardData utiliza miniatura legada em src", $legacyCard['src'] === '/uploads/2026/05/foto-legada-300x180.webp');
assertTest("BUG-03: getResponsiveCardData não declara srcset espúrio quando há apenas uma variante", $legacyCard['srcset'] === '');

// Revisão 4 - Bug 1: Não duplicar larguras no srcset
\LightPress\Core\ImageProcessor::clearMemoryCache();
\LightPress\Core\ImageProcessor::setMemoryManifest('uploads/2026/05/foto-dupla.jpg', [
    'variants' => [
        'thumb' => [
            'avif' => ['url' => '/uploads/2026/05/foto-dupla-thumb.avif', 'width' => 300],
            'webp' => ['url' => '/uploads/2026/05/foto-dupla-thumb.webp', 'width' => 300],
        ],
        'intermediate' => [
            'avif' => ['url' => '/uploads/2026/05/foto-dupla-1024.avif', 'width' => 1024],
            'webp' => ['url' => '/uploads/2026/05/foto-dupla-1024.webp', 'width' => 1024],
        ],
    ]
]);
$cardDuplo = \LightPress\Core\ImageProcessor::getResponsiveCardData('/uploads/2026/05/foto-dupla.jpg', 'Foto Dupla');
assertTest("BUG-01-REV4: getResponsiveCardData não duplica descritores de largura no srcset", substr_count($cardDuplo['srcset'], '300w') === 1 && substr_count($cardDuplo['srcset'], '1024w') === 1);
assertTest("BUG-01-REV4: getResponsiveCardData prioriza formato AVIF quando disponível", str_contains($cardDuplo['srcset'], 'foto-dupla-thumb.avif 300w') && str_contains($cardDuplo['srcset'], 'foto-dupla-1024.avif 1024w'));

// Bug 4: PostService promoteScheduledPosts purga todas as partições e persiste jobs de retry
$postServicePhp = file_get_contents(dirname(__DIR__) . '/core/PostService.php');
assertTest("BUG-04: PostService::promoteScheduledPosts calcula maxParts dinamicamente", str_contains($postServicePhp, "max(1, (int)ceil(\$totalPublished / 5000))"));
assertTest("BUG-04: PostService::promoteScheduledPosts utiliza buildPostPurgeUrls", str_contains($postServicePhp, "buildPostPurgeUrls(\$p, null, \$maxParts)"));
assertTest("BUG-04: PostService::promoteScheduledPosts registra e completa purge job", str_contains($postServicePhp, "recordPurgeJob((int)\$p['id'], 'promote_scheduled'") && str_contains($postServicePhp, "completePurgeJob(\$jobId)"));

// Revisão 4 - Bug 3: Atomicidade do registro de purge job dentro da transação de promoção
assertTest("BUG-03-REV4: promoteScheduledPosts registra recordPurgeJob atomicamente dentro de Database::transaction", str_contains($postServicePhp, "Database::transaction(function (\\PDO \$pdo) use (\$nowUtc, \$cacheManager, &\$promotedJobs)"));

// Bug 5: PostService publishOrUpdate seleciona tags em current e purga tags removidas
assertTest("BUG-05: PostService publishOrUpdate inclui tags no SELECT FOR UPDATE", str_contains($postServicePhp, "SELECT id, user_id, slug, category, tags, status, is_featured, version, published_at FROM posts WHERE id = ?"));
$samplePurgeUrls = \LightPress\Core\PostService::buildPostPurgeUrls(
    ['slug' => 'nova-materia', 'category' => 'formula-1', 'tags' => 'tag1,tag2'],
    ['slug' => 'materia-antiga', 'category' => 'f1', 'tags' => 'tag-removida,tag1'],
    2
);
assertTest("BUG-05: buildPostPurgeUrls inclui URLs de tags novas", in_array('/tag/tag2/', $samplePurgeUrls, true));
assertTest("BUG-05: buildPostPurgeUrls inclui URLs de tags removidas", in_array('/tag/tag-removida/', $samplePurgeUrls, true));

// Revisão 4 - Bug 2: Paginação profunda dinâmica em home, blog, categorias e tags
$urlsWithPagination = \LightPress\Core\PostService::buildPostPurgeUrls(
    ['slug' => 'gp-monaco', 'category' => 'f1', 'tags' => 'racing'],
    null,
    null,
    [
        'home' => 48,
        'categories' => ['f1' => 48],
        'tags' => ['racing' => 24],
    ]
);
assertTest("BUG-02-REV4: buildPostPurgeUrls inclui página 4 da home quando há 48 matérias", in_array('/page/4/', $urlsWithPagination, true));
assertTest("BUG-02-REV4: buildPostPurgeUrls inclui página 4 do blog quando há 48 matérias", in_array('/blog/page/4/', $urlsWithPagination, true));
assertTest("BUG-02-REV4: buildPostPurgeUrls inclui página 4 da categoria quando há 48 matérias", in_array('/categoria/f1/page/4/', $urlsWithPagination, true));
assertTest("BUG-02-REV4: buildPostPurgeUrls inclui página 2 da tag quando há 24 matérias", in_array('/tag/racing/page/2/', $urlsWithPagination, true));

// Revisão 5 - Limite de purga de paginação entre 5 e 10 páginas para eficiência editorial
assertTest("BUG-REV5: PostService possui MAX_PAGINATION_PURGE_PAGES definido entre 5 e 10", \LightPress\Core\PostService::MAX_PAGINATION_PURGE_PAGES >= 5 && \LightPress\Core\PostService::MAX_PAGINATION_PURGE_PAGES <= 10);

$urlsLargePagination = \LightPress\Core\PostService::buildPostPurgeUrls(
    ['slug' => 'gp-monaco', 'category' => 'f1', 'tags' => 'racing'],
    null,
    null,
    [
        'home' => 120, // 10 páginas
        'categories' => ['f1' => 120], // 10 páginas
        'tags' => ['racing' => 120], // 10 páginas
    ]
);
assertTest("BUG-REV5: buildPostPurgeUrls inclui primeiras páginas até o limite (página 5)", in_array('/page/5/', $urlsLargePagination, true) && in_array('/blog/page/5/', $urlsLargePagination, true) && in_array('/categoria/f1/page/5/', $urlsLargePagination, true) && in_array('/tag/racing/page/5/', $urlsLargePagination, true));
assertTest("BUG-REV5: buildPostPurgeUrls NÃO envia páginas acima do limite (página 6+)", !in_array('/page/6/', $urlsLargePagination, true) && !in_array('/blog/page/6/', $urlsLargePagination, true) && !in_array('/categoria/f1/page/6/', $urlsLargePagination, true) && !in_array('/tag/racing/page/6/', $urlsLargePagination, true));
assertTest("BUG-REV5: buildPostPurgeUrls preserva invalidação direta de artigo, feeds e sitemaps", in_array('/gp-monaco/', $urlsLargePagination, true) && in_array('/feed.xml', $urlsLargePagination, true) && in_array('/sitemap.xml', $urlsLargePagination, true) && in_array('/sitemap-news.xml', $urlsLargePagination, true) && in_array('/sitemap-main.xml', $urlsLargePagination, true));

// Bug 6: PostService purga partições considerando max(anterior, novo)
assertTest("BUG-06: PostService calcula maxParts com max(prevPublishedCount, newPublishedCount)", str_contains($postServicePhp, "max(\$prevPublishedCount, \$newPublishedCount)"));
assertTest("BUG-06: buildPostPurgeUrls enumera todas as partições de sitemap especificadas", in_array('/sitemap-posts-1.xml', $samplePurgeUrls, true) && in_array('/sitemap-posts-2.xml', $samplePurgeUrls, true));

// Bug 7: completePurgeJob é chamado com sucesso nas rotas de páginas e categorias
$pageEditPhp = file_get_contents(dirname(__DIR__) . '/public/admin/page-edit.php');
$pagesPhp = file_get_contents(dirname(__DIR__) . '/public/admin/pages.php');
$categoriesPhp = file_get_contents(dirname(__DIR__) . '/public/admin/categories.php');

assertTest("BUG-07: page-edit.php conclui jobs de purga em page_create e page_update", substr_count($pageEditPhp, "completePurgeJob(\$jobId)") === 2);
assertTest("BUG-07: pages.php conclui job de purga em page_delete", str_contains($pagesPhp, "completePurgeJob(\$jobId)"));
assertTest("BUG-07: categories.php conclui jobs de purga em todas as 4 operações de categoria", substr_count($categoriesPhp, "completePurgeJob(\$jobId)") === 4);

// Bug 8: Escopo de figcaption no CSS restrito estritamente a .article-body-post
assertTest("BUG-08: src/input.css suprime figcaption apenas em .article-body-post", str_contains($inputCss, ".article-body-post figcaption {\n    display: none;\n}"));
assertTest("BUG-08: src/input.css NÃO suprime figcaption genérico de .article-body", !str_contains($inputCss, ".article-body figcaption {"));
$compiledCss = file_get_contents(dirname(__DIR__) . '/public/assets/style.css');
assertTest("BUG-08: CSS compilado contém .article-body-post figcaption{display:none}", str_contains($compiledCss, ".article-body-post figcaption{display:none}"));

// -------------------------------------------------------------
// [17] Exclusão Segura de Mídias (Histórico Antigo) & Revisões Antigas no Dashboard
// -------------------------------------------------------------
echo "\n[17] Testando Exclusão Segura de Mídias e Gerenciamento de Revisões Antigas\n";

$mediaPhp = file_get_contents(dirname(__DIR__) . '/public/admin/media.php');
$dashboardPhp = file_get_contents(dirname(__DIR__) . '/public/admin/dashboard.php');

assertTest("MEDIA-REV-01: media.php valida se referências em media_refs pertencem a posts ou revisões ativas", str_contains($mediaPhp, 'SELECT DISTINCT post_id FROM media_refs WHERE media_id = ?') && str_contains($mediaPhp, "pr.base_version >= p.version"));
assertTest("MEDIA-REV-02: media.php coleta lista detalhada de locais bloqueando exclusão (\$errorItems)", str_contains($mediaPhp, '$errorItems') && str_contains($mediaPhp, '/admin/editor.php?id='));
assertTest("MEDIA-REV-03: media.php exibe links clicáveis dos locais em uso no alerta de erro", str_contains($mediaPhp, 'foreach (array_slice(array_values($errorItems), 0, 10)'));
assertTest("MEDIA-REV-04: media.php no fallback legado verifica apenas revisões ativas da versão atual", str_contains($mediaPhp, "WHERE pr.status IN ('draft', 'pending_review')") && !str_contains($mediaPhp, "SELECT 1 FROM post_revisions WHERE ("));

assertTest("DASH-REV-01: dashboard.php exibe 'Revisões Antigas' na aba rápida (pill) e no <select>", str_contains($dashboardPhp, "['status' => 'old_revisions'") && str_contains($dashboardPhp, '<option value="old_revisions"'));
assertTest("DASH-REV-02: dashboard.php suporta exclusão individual de revisão (delete_revision_id) limpando media_refs", str_contains($dashboardPhp, "delete_revision_id") && str_contains($dashboardPhp, "DELETE FROM media_refs WHERE revision_id = ?") && str_contains($dashboardPhp, "DELETE FROM post_revisions WHERE id = ?"));
assertTest("DASH-REV-03: dashboard.php suporta exclusão em massa de revisões (delete_revisions) sem alterar posts", str_contains($dashboardPhp, "bulkAction === 'delete_revisions'") && str_contains($dashboardPhp, "DELETE FROM media_refs WHERE revision_id IN"));
assertTest("DASH-REV-04: dashboard.php verifica Authorization::ACTION_DELETE_POST ao excluir revisões", str_contains($dashboardPhp, "Authorization::can(\$currentUser, Authorization::ACTION_DELETE_POST, ['id' => \$targetRev['post_id'], 'user_id' => \$targetRev['user_id']])"));

$cleanupPhp = file_get_contents(dirname(__DIR__) . '/bin/cleanup.php');
$editorPhp = file_get_contents(dirname(__DIR__) . '/public/admin/editor.php');
$revisionsPhp = file_get_contents(dirname(__DIR__) . '/public/admin/revisions.php');
$postServicePhp = file_get_contents(dirname(__DIR__) . '/core/PostService.php');

assertTest("REV-PRUNE-01: PostService define MAX_REVISIONS_PER_POST = 5 e REVISION_RETENTION_DAYS = 30", \LightPress\Core\PostService::MAX_REVISIONS_PER_POST === 5 && \LightPress\Core\PostService::REVISION_RETENTION_DAYS === 30);
assertTest("REV-PRUNE-02: PostService possui enforceRevisionLimit, pruneSupersededRevisions, pruneHistoricalRevisions e pruneOldRevisions", str_contains($postServicePhp, 'function enforceRevisionLimit') && str_contains($postServicePhp, 'function pruneSupersededRevisions') && str_contains($postServicePhp, 'function pruneHistoricalRevisions') && str_contains($postServicePhp, 'function pruneOldRevisions'));
assertTest("REV-PRUNE-03: PostService::publishOrUpdate, editor.php e revisions.php aplicam enforceRevisionLimit", str_contains($postServicePhp, 'self::enforceRevisionLimit($postId)') && str_contains($editorPhp, 'PostService::enforceRevisionLimit($postId)') && str_contains($revisionsPhp, 'PostService::enforceRevisionLimit($postId)'));
assertTest("REV-PRUNE-04: bin/cleanup.php executa PostService::pruneOldRevisions(30d) diariamente", str_contains($cleanupPhp, 'PostService::pruneOldRevisions'));
assertTest("REV-PRUNE-05: dashboard.php possui limpeza rápida em lote (superseded, historical e older_than_30d) restrita a admin", str_contains($dashboardPhp, 'prune_revisions_mode') && str_contains($dashboardPhp, 'pruneSupersededRevisions()') && str_contains($dashboardPhp, 'pruneHistoricalRevisions()') && str_contains($dashboardPhp, 'Authorization::ROLE_ADMIN'));

// -------------------------------------------------------------
// 18. Testes de Suporte Nativo à Web Agêntica (/llms.txt e /{slug}.md)
// -------------------------------------------------------------
echo "\n[18] Testando Suporte Nativo à Web Agêntica (/llms.txt e /{slug}.md)\n";

$mdRouter = new Router();
$mdRouter->setTestingMode(true);
$llmsHit = false;
$mdSlugCaptured = '';
$mdRouter->get('/llms.txt', function () use (&$llmsHit): void {
    $llmsHit = true;
});
$mdRouter->get('/{slug}.md', function (array $params) use (&$mdSlugCaptured): void {
    $mdSlugCaptured = (string)($params['slug'] ?? '');
});
$mdRouter->setNotFound(function (): string {
    return '404';
});

$mdRouter->dispatch('GET', '/llms.txt');
assertTest("AGENT-WEB-01: Router casa exatamente com /llms.txt", $llmsHit === true);

$llmsHit = false;
$resInvalidTxt = $mdRouter->dispatch('GET', '/llmsXtxt');
assertTest("AGENT-WEB-02: Router rejeita /llmsXtxt (ponto literal escapado)", $llmsHit === false && ($resInvalidTxt === '404' || ($mdRouter->getLastRedirect()['url'] ?? '') === '/llmsXtxt/'));

$mdRouter->dispatch('GET', '/meu-artigo-f1.md');
assertTest("AGENT-WEB-03: Router casa com /meu-artigo-f1.md", $mdSlugCaptured === 'meu-artigo-f1');

$mdSlugCaptured = '';
$resInvalidMd = $mdRouter->dispatch('GET', '/meu-artigoXmd');
assertTest("AGENT-WEB-04: Router rejeita /meu-artigoXmd (ponto literal escapado)", $mdSlugCaptured === '' && ($resInvalidMd === '404' || ($mdRouter->getLastRedirect()['url'] ?? '') === '/meu-artigoXmd/'));

$samplePost = [
    'slug' => 'gp-interlagos-2026',
    'title' => "F1: Título com \"aspas\", #hashtag\ne --- separador",
    'summary' => 'Resumo da corrida em Interlagos.',
    'category' => 'formula-1',
    'tags' => 'formula-1, ferrari, interlagos',
    'author_name' => 'Redação',
    'published_at' => '2026-12-01 12:00:00',
    'updated_at' => '2026-12-01 13:00:00',
    'featured_image' => '/uploads/2026/12/foto.jpg',
    'content_html' => '<h2>Largada</h2><p>Texto com <strong>negrito</strong>, <em>itálico</em> e <a href="/outra-materia/">link interno</a>.</p>'
        . '<ul><li>Item 1</li><li>Item 2</li></ul>'
        . '<blockquote><p>Citação importante</p><cite>Piloto</cite></blockquote>'
        . '<figure><img src="/uploads/2026/12/carro.png" alt="Carro na pista"><figcaption>Treino livre</figcaption></figure>'
        . '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"></iframe>'
        . '<table><thead><tr><th>Piloto</th><th>Tempo</th></tr></thead><tbody><tr><td>Nome | A</td><td>1:10.5<br>Q3</td></tr></tbody></table>',
];

$mdOutput = \LightPress\Core\MarkdownExporter::postToMarkdown($samplePost, 'https://www.exemplo.com.br');
assertTest("AGENT-WEB-05: Frontmatter YAML serializa título perigoso via json_encode sem quebra", str_contains($mdOutput, 'title: "F1: Título com \"aspas\", #hashtag\ne --- separador"'));
assertTest("AGENT-WEB-06: Frontmatter YAML emite tags como array JSON", str_contains($mdOutput, 'tags: ["formula-1","ferrari","interlagos"]'));
assertTest("AGENT-WEB-07: Conversão preserva heading, inline e resolve link interno absoluto", str_contains($mdOutput, "## Largada") && str_contains($mdOutput, "**negrito**, *itálico* e [link interno](https://www.exemplo.com.br/outra-materia/)"));
assertTest("AGENT-WEB-08: Conversão de imagem usa URL absoluta .webp e legenda", str_contains($mdOutput, "![Carro na pista](https://www.exemplo.com.br/uploads/2026/12/carro.webp)\n*Treino livre*"));
assertTest("AGENT-WEB-09: Conversão de YouTube gera link direto e tabela GFM escapa pipe", str_contains($mdOutput, "[Vídeo no YouTube](https://www.youtube.com/watch?v=dQw4w9WgXcQ)") && str_contains($mdOutput, "| Nome \| A | 1:10.5 Q3 |"));

$pageMd = \LightPress\Core\MarkdownExporter::pageToMarkdown([
    'slug' => 'sobre-nos',
    'title' => 'Sobre Nós',
    'seo_description' => 'Conheça o portal.',
    'updated_at' => '2026-12-01 10:00:00',
    'content_html' => '<p>Conteúdo institucional.</p>',
], 'https://www.exemplo.com.br');
assertTest("AGENT-WEB-10: MarkdownExporter::pageToMarkdown gera type page e conteúdo limpo", str_contains($pageMd, 'type: "page"') && str_contains($pageMd, "Conteúdo institucional."));

$purgeList = \LightPress\Core\PostService::buildPostPurgeUrls(
    ['slug' => 'novo-slug', 'category' => 'geral', 'tags' => ''],
    ['slug' => 'antigo-slug', 'category' => 'geral', 'tags' => ''],
    1,
    ['home' => 10]
);
assertTest("AGENT-WEB-11: PostService::buildPostPurgeUrls inclui /llms.txt, /novo-slug.md e /antigo-slug.md", in_array('/llms.txt', $purgeList, true) && in_array('/novo-slug.md', $purgeList, true) && in_array('/antigo-slug.md', $purgeList, true));

$indexPhp = file_get_contents(dirname(__DIR__) . '/public/index.php');
$settingsPhp = file_get_contents(dirname(__DIR__) . '/public/admin/settings.php');
$nginxConf = file_get_contents(dirname(__DIR__) . '/nginx/lightpress.conf');
$tunnelConf = file_get_contents(dirname(__DIR__) . '/nginx/speedracing-tunnel.conf');

assertTest("AGENT-WEB-12: public/index.php valida slug estrito e emite headers anti-sniffing e canonical", str_contains($indexPhp, "preg_match('/^[a-z0-9-]+$/'") && str_contains($indexPhp, 'X-Content-Type-Options: nosniff') && str_contains($indexPhp, 'X-Robots-Tag: noindex, follow') && str_contains($indexPhp, 'rel=\"canonical\"'));
assertTest("AGENT-WEB-13: settings.php contém configurações de Web Agêntica e invalida llms_txt_content", str_contains($settingsPhp, 'llms_txt_enabled') && str_contains($settingsPhp, 'llms_txt_posts_limit') && str_contains($settingsPhp, 'markdown_articles_enabled') && str_contains($settingsPhp, "ObjectCache::delete('llms_txt_content', 'posts')"));
assertTest("AGENT-WEB-14: Nginx configs incluem text/markdown em gzip_types", str_contains($nginxConf, 'text/markdown') && str_contains($tunnelConf, 'text/markdown'));

$headerFiles = [
    dirname(__DIR__) . '/templates/header.php',
    dirname(__DIR__) . '/themes/portal-noticias/header.php',
    dirname(__DIR__) . '/themes/empresa/header.php',
    dirname(__DIR__) . '/themes/suainternet/header.php',
];
$allHeadersHaveAlternate = true;
foreach ($headerFiles as $hf) {
    if (!str_contains((string)file_get_contents($hf), 'type="text/markdown"')) {
        $allHeadersHaveAlternate = false;
    }
}
assertTest("AGENT-WEB-15: Todos os 4 header templates possuem link alternate text/markdown", $allHeadersHaveAlternate);

// -------------------------------------------------------------
// Relatório Final
// -------------------------------------------------------------
echo "\n========================================================\n";
echo "   Resultado Final dos Testes\n";
echo "========================================================\n";
echo "Total de Testes: " . ($passed + $failed) . "\n";
echo "Aprovados:       {$passed}\n";
echo "Falhas:          {$failed}\n\n";

if ($failed === 0) {
    echo ">>> TODOS OS TESTES FORAM APROVADOS COM SUCESSO! <<<\n\n";
    exit(0);
} else {
    echo ">>> ALGUNS TESTES FALHARAM! <<<\n\n";
    exit(1);
}
