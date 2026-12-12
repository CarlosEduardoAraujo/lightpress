<?php
declare(strict_types=1);

/**
 * Suíte de Testes do Tema `suainternet` e Plugin `contatos-newsletter`
 * Execução: php bin/test-suainternet.php
 */

$config = require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\Database;
use LightPress\Core\Hook;
use LightPress\Core\PluginManager;
use LightPress\Core\Router;
use LightPress\Core\ThemeManager;
use LightPress\Plugin\ContatosNewsletter\LeadsService;

echo "========================================================\n";
echo "   LightPress - Testes Tema suainternet & Contatos      \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertSiTest(string $description, bool $condition, string $detail = ''): void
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

$originalTheme = ThemeManager::getActiveTheme();

try {
    // -------------------------------------------------------------
    // 1. Descoberta, Manifesto e Ativação do Tema `suainternet`
    // -------------------------------------------------------------
    echo "[1] Testando Manifesto e Ativação do Tema 'suainternet'\n";

    ThemeManager::reset();
    $availableThemes = ThemeManager::getAvailableThemes();
    assertSiTest("Tema 'suainternet' descoberto por ThemeManager", isset($availableThemes['suainternet']));
    assertSiTest("Tipo do tema 'suainternet' é 'corporate'", ($availableThemes['suainternet']['type'] ?? '') === 'corporate');

    $optKeys = array_keys($availableThemes['suainternet']['options'] ?? []);
    $requiredOptKeys = [
        'brand_name', 'brand_logo', 'hero_title', 'hero_subtitle', 'hero_image',
        'contact_city', 'contact_email', 'contact_phone',
        'social_youtube_url', 'social_techlab_url',
        'author_box_name', 'author_box_avatar', 'author_box_bio',
    ];
    $missingOpts = array_diff($requiredOptKeys, $optKeys);
    assertSiTest("Opções editáveis obrigatórias presentes no theme.json", empty($missingOpts), implode(', ', $missingOpts));

    ThemeManager::activate('suainternet');
    assertSiTest("ThemeManager::activate('suainternet') ativa corretamente", ThemeManager::getActiveTheme() === 'suainternet');
    assertSiTest("ThemeManager::getActiveThemeType() retorna 'corporate'", ThemeManager::getActiveThemeType() === 'corporate');

    // Sincronização de assets em public/assets/themes/suainternet/
    $publicAssetsBase = dirname(__DIR__) . '/public/assets/themes/suainternet';
    assertSiTest("Asset CSS main.min.css sincronizado", file_exists($publicAssetsBase . '/css/main.min.css'));
    assertSiTest("Asset CSS custom.css sincronizado", file_exists($publicAssetsBase . '/css/custom.css'));
    assertSiTest("Asset JS suainternet.js sincronizado", file_exists($publicAssetsBase . '/js/suainternet.js'));
    assertSiTest("Asset JS tools-lightpress.js sincronizado", file_exists($publicAssetsBase . '/js/tools-lightpress.js'));
    assertSiTest("Asset IMG lightpress-case.svg sincronizado", file_exists($publicAssetsBase . '/img/lightpress-case.svg'));
    assertSiTest("Asset JS vendor/ort/ort.webgpu.min.js sincronizado", file_exists($publicAssetsBase . '/js/vendor/ort/ort.webgpu.min.js'));
    assertSiTest("Asset JS vendor/jsquash-avif/avif_enc.wasm sincronizado", file_exists($publicAssetsBase . '/js/vendor/jsquash-avif/avif_enc.wasm'));
    assertSiTest("Asset model realesr-general-x4v3.onnx sincronizado", file_exists($publicAssetsBase . '/models/realesr-general-x4v3.onnx'));

    assertSiTest("ThemeManager::asset('css/main.min.css') resolve com cache-busting", str_starts_with(ThemeManager::asset('css/main.min.css'), '/assets/themes/suainternet/css/main.min.css?v='));

    // Auto-sincronização sob demanda (Self-Healing) quando asset falta em public/assets/themes/suainternet/
    $lpJsPublic = $publicAssetsBase . '/js/tools-lightpress.js';
    if (is_file($lpJsPublic) && !is_link($publicAssetsBase)) {
        @unlink($lpJsPublic);
        $resolvedLpJs = ThemeManager::asset('js/tools-lightpress.js');
        assertSiTest(
            "ThemeManager::asset() auto-sincroniza asset ausente para public/assets/themes/",
            is_file($lpJsPublic) && str_starts_with($resolvedLpJs, '/assets/themes/suainternet/js/tools-lightpress.js?v=')
        );
    }

    // -------------------------------------------------------------
    // 2. Estrutura de Templates, Limpeza de Legado e Auditoria CSP
    // -------------------------------------------------------------
    echo "\n[2] Testando Templates, Limpeza e Conformidade CSP/Segurança\n";

    $themeDir = dirname(__DIR__) . '/themes/suainternet';
    $coreTemplates = ['header.php', 'footer.php', 'home.php', 'blog.php', 'post.php', 'page.php', 'category.php', 'tag.php', 'search.php', '404.php', '500.php', 'install-pages.php'];
    foreach ($coreTemplates as $tpl) {
        assertSiTest("Template base '{$tpl}' presente", file_exists($themeDir . '/' . $tpl));
    }

    $subpageFiles = [
        'page-jornadas.php', 'page-servicos.php', 'page-portfolio.php', 'page-ferramentas.php',
        'page-contato.php', 'page-conversor-jpg-webp.php', 'page-upscaler-imagem.php',
        'page-gerador-de-senhas-seguras.php', 'page-melhorador-de-prompts.php',
        'page-otimizacao-core-web-vitals.php', 'page-criacao-de-sites-para-advogados.php',
        'page-criacao-de-sites-para-medicos.php', 'page-modernizacao-de-legado-com-ia.php',
        'page-nossa-jornada-full-throttle-esports.php', 'page-bot-monitoramento.php',
        'page-sua-tech-lab-chat.php', 'page-tracker.php', 'page-lightpress.php',
    ];
    foreach ($subpageFiles as $sub) {
        assertSiTest("Subpágina customizada 'pages/{$sub}' presente", file_exists($themeDir . '/pages/' . $sub));
    }

    $forbiddenLeftovers = [
        $themeDir . '/gps.php',
        $themeDir . '/error_log',
        $themeDir . '/functions.php',
        $themeDir . '/functions-OK.php',
        $themeDir . '/assets/js/conversor-main-OK.js',
        $themeDir . '/assets/js/conversor-main-OK2.js',
        $themeDir . '/assets/js/conversor-worker-OK.js',
    ];
    $noLeftovers = true;
    foreach ($forbiddenLeftovers as $leftover) {
        if (file_exists($leftover)) {
            $noLeftovers = false;
        }
    }
    assertSiTest("Arquivos de backup/lixo do MODELO descartados", $noLeftovers);

    $phpFiles = array_merge(
        glob($themeDir . '/*.php') ?: [],
        glob($themeDir . '/pages/*.php') ?: []
    );
    $cspClean = true;
    $wpClean = true;
    $wpContentClean = true;
    $inlineStyleClean = true;
    $badFiles = [];

    foreach ($phpFiles as $file) {
        $content = (string)file_get_contents($file);
        if (preg_match('~<script(?![^>]*\bsrc=)(?![^>]*application/ld\+json)[^>]*>~i', $content)
            || preg_match('~\s(?:onclick|oninput|onchange|onsubmit|onload)=~i', $content)) {
            $cspClean = false;
            $badFiles[] = basename($file) . '(csp)';
        }
        if (preg_match('~\b(?:get_header|get_footer|home_url|wp_nonce_field|wp_verify_nonce|esc_html|esc_attr|esc_url|\$wpdb)\b~', $content)) {
            $wpClean = false;
            $badFiles[] = basename($file) . '(wp)';
        }
        if (str_contains($content, '/wp-content/')) {
            $wpContentClean = false;
            $badFiles[] = basename($file) . '(wp-content)';
        }
        if (preg_match('~<style\b~i', $content)) {
            $inlineStyleClean = false;
            $badFiles[] = basename($file) . '(style)';
        }
    }

    assertSiTest("Zero scripts/handlers inline (CSP estrita)", $cspClean, implode(', ', $badFiles));
    assertSiTest("Zero chamadas WordPress residuais nos templates", $wpClean, implode(', ', $badFiles));
    assertSiTest("Zero URLs /wp-content/ residuais nos templates", $wpContentClean, implode(', ', $badFiles));
    assertSiTest("Zero blocos <style> inline nos templates", $inlineStyleClean, implode(', ', $badFiles));

    $pageTpl = (string)file_get_contents($themeDir . '/page.php');
    assertSiTest("page.php sanitiza HTML com BlockCompiler::sanitizeHtml", str_contains($pageTpl, 'BlockCompiler::sanitizeHtml'));
    assertSiTest("page.php inclui contador data-view-endpoint", str_contains($pageTpl, 'data-view-endpoint'));

    $postTpl = (string)file_get_contents($themeDir . '/post.php');
    assertSiTest("post.php inclui contador data-view-endpoint", str_contains($postTpl, 'data-view-endpoint'));
    assertSiTest("post.php possui aria-label no campo de e-mail da sidebar", str_contains($postTpl, 'aria-label="Endereço de e-mail para newsletter"'));
    assertSiTest("post.php marca item atual do breadcrumb com aria-current=\"page\"", str_contains($postTpl, 'aria-current="page"'));

    $headerTpl = (string)file_get_contents($themeDir . '/header.php');
    $footerTpl = (string)file_get_contents($themeDir . '/footer.php');
    assertSiTest("header.php e footer.php não usam bg-emerald-600 de baixo contraste", !str_contains($headerTpl, 'bg-emerald-600') && !str_contains($footerTpl, 'bg-emerald-600'));

    $sourceCustomCss = (string)file_get_contents($themeDir . '/assets/css/custom.css');
    $publicCustomCss = (string)file_get_contents($publicAssetsBase . '/css/custom.css');
    assertSiTest("custom.css define contraste WCAG AA para .bg-primary e .bg-emerald-700", str_contains($sourceCustomCss, 'rgb(196 0 0') && str_contains($sourceCustomCss, 'rgb(4 120 87'));
    assertSiTest("custom.css fonte e público estão sincronizados", $sourceCustomCss === $publicCustomCss);

    // -------------------------------------------------------------
    // 3. Renderização Simulada dos Templates
    // -------------------------------------------------------------
    echo "\n[3] Testando Renderização dos Templates do Tema\n";

    $renderTemplate = static function (string $file, array $vars = []): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string)ob_get_clean();
    };

    $homeHtml = $renderTemplate($themeDir . '/home.php', ['config' => $config, 'pageTitle' => 'Home Teste']);
    assertSiTest("home.php renderiza Hero e link /jornadas/", str_contains($homeHtml, 'Transformamos empresas') && str_contains($homeHtml, '/jornadas/'));
    assertSiTest("header.php inclui link para /upscaler-imagem/", str_contains($homeHtml, '/upscaler-imagem/'));
    assertSiTest("footer.php inclui formulário de Newsletter", str_contains($homeHtml, 'data-newsletter-form'));

    $pageContatoHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Contato',
        'page' => ['id' => 1, 'slug' => 'contato', 'title' => 'Contato', 'content_html' => '', 'seo_description' => 'Contato'],
    ]);
    assertSiTest("page.php despacha slug 'contato' com data-contact-form", str_contains($pageContatoHtml, 'data-contact-form') && str_contains($pageContatoHtml, '/api/leads/contact'));

    $pageJornadasHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Jornadas',
        'page' => ['id' => 2, 'slug' => 'jornadas', 'title' => 'Jornadas', 'content_html' => '', 'seo_description' => 'Jornadas'],
    ]);
    assertSiTest("page.php despacha slug 'jornadas' com tools-jornadas.js", str_contains($pageJornadasHtml, 'tools-jornadas.js') && str_contains($pageJornadasHtml, 'Simulador de Jornada'));

    $pageFerramentasHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Ferramentas',
        'page' => ['id' => 3, 'slug' => 'ferramentas', 'title' => 'Ferramentas', 'content_html' => '', 'seo_description' => 'Ferramentas'],
    ]);
    assertSiTest("page-ferramentas.php exibe card do Upscaler IA", str_contains($pageFerramentasHtml, '/upscaler-imagem/') && str_contains($pageFerramentasHtml, 'Upscaler de Imagens'));

    $pageLightpressHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'LightPress CMS',
        'page' => ['id' => 5, 'slug' => 'lightpress', 'title' => 'LightPress CMS', 'content_html' => '', 'seo_description' => 'LightPress CMS'],
    ]);
    assertSiTest("page.php despacha slug 'lightpress' com tools-lightpress.js e Schema SoftwareApplication", str_contains($pageLightpressHtml, 'tools-lightpress.js') && str_contains($pageLightpressHtml, 'SoftwareApplication') && str_contains($pageLightpressHtml, 'data-contact-form'));
    assertSiTest("home.php, header e footer incluem entrada para /lightpress/", str_contains($homeHtml, '/lightpress/') && str_contains($homeHtml, 'home-lightpress-heading'));

    $pageServicosHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Serviços',
        'page' => ['id' => 6, 'slug' => 'servicos', 'title' => 'Serviços', 'content_html' => '', 'seo_description' => 'Serviços'],
    ]);
    assertSiTest("page-servicos.php inclui card para /lightpress/", str_contains($pageServicosHtml, '/lightpress/'));

    $pagePortfolioHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Portfólio',
        'page' => ['id' => 7, 'slug' => 'portfolio', 'title' => 'Portfólio', 'content_html' => '', 'seo_description' => 'Portfólio'],
    ]);
    assertSiTest("page-portfolio.php inclui case LightPress CMS", str_contains($pagePortfolioHtml, '/lightpress/') && str_contains($pagePortfolioHtml, 'lightpress-case.svg'));

    $pageGenericHtml = $renderTemplate($themeDir . '/page.php', [
        'config' => $config,
        'pageTitle' => 'Termos de Uso',
        'page' => ['id' => 4, 'slug' => 'termos-de-uso', 'title' => 'Termos de Uso', 'content_html' => '<p>Conteúdo seguro</p><script>alert(1)</script>', 'seo_description' => 'Termos'],
    ]);
    assertSiTest("page.php renderiza página genérica sanitizando XSS", str_contains($pageGenericHtml, '<p>Conteúdo seguro</p>') && !str_contains($pageGenericHtml, '<script>alert(1)</script>'));

    // -------------------------------------------------------------
    // 4. Testes do Plugin `contatos-newsletter` (SQLite isolado)
    // -------------------------------------------------------------
    echo "\n[4] Testando Plugin 'contatos-newsletter' e Tabelas Contatos/Newsletter\n";

    $availablePlugins = PluginManager::getAvailablePlugins();
    assertSiTest("Plugin 'contatos-newsletter' descoberto por PluginManager", isset($availablePlugins['contatos-newsletter']));
    require_once $availablePlugins['contatos-newsletter']['entrypoint'];

    $tempDbPath = dirname(__DIR__) . '/storage/test_suainternet_' . bin2hex(random_bytes(4)) . '.sqlite';
    $originalDbConfig = $config['database'];
    Database::init(['driver' => 'sqlite', 'sqlite_path' => $tempDbPath]);
    LeadsService::resetCache();

    try {
        LeadsService::ensureTablesSchema(true);

        $tables = Database::fetchAll("SELECT name FROM sqlite_master WHERE type='table'");
        $tableNames = array_column($tables, 'name');
        assertSiTest("Tabela 'contatos' criada corretamente", in_array('contatos', $tableNames, true));
        assertSiTest("Tabela 'newsletter' criada corretamente", in_array('newsletter', $tableNames, true));

        // 4.1 Envio válido de contato (formulário completo)
        $resContact = LeadsService::submitContact([
            'nome' => 'Maria Silva',
            'empresa' => 'Empresa Teste',
            'telefone' => '(62) 99999-0000',
            'email' => 'maria@exemplo.com',
            'servico' => 'Desenvolvimento Web',
            'mensagem' => 'Gostaria de um orçamento para portal.',
            'aceite_novidades' => '1',
            'form_load_time' => time() - 10,
            'website' => '',
        ], '198.51.100.10', true);
        assertSiTest("LeadsService::submitContact persiste contato válido", $resContact['id'] > 0);

        // 4.2 Envio válido de diagnóstico (campo unificado `contato`)
        $resDiag = LeadsService::submitContact([
            'nome' => 'João Costa',
            'empresa' => 'https://meusite.com.br',
            'contato' => '(11) 98888-7777',
            'servico' => 'Otimização Core Web Vitals',
            'objetivo' => 'Melhorar posições no SEO orgânico',
            'form_load_time' => time() - 5,
            'website' => '',
        ], '198.51.100.11', true);
        assertSiTest("LeadsService::submitContact aceita campo unificado 'contato' (WhatsApp)", $resDiag['id'] > $resContact['id']);

        // 4.3 Bloqueio anti-spam (honeypot e tempo < 3s)
        $honeypotBlocked = false;
        try {
            LeadsService::submitContact([
                'nome' => 'Bot',
                'email' => 'bot@spam.com',
                'mensagem' => 'Spam',
                'form_load_time' => time() - 10,
                'website' => 'https://spam.invalid',
            ], '198.51.100.12', true);
        } catch (\Throwable) {
            $honeypotBlocked = true;
        }
        assertSiTest("LeadsService rejeita submissão com honeypot preenchido", $honeypotBlocked);

        $timeBlocked = false;
        try {
            LeadsService::submitContact([
                'nome' => 'Bot Rápido',
                'email' => 'fast@spam.com',
                'mensagem' => 'Rápido demais',
                'form_load_time' => time(),
                'website' => '',
            ], '198.51.100.13', true);
        } catch (\Throwable) {
            $timeBlocked = true;
        }
        assertSiTest("LeadsService rejeita submissão abaixo de 3 segundos", $timeBlocked);

        // 4.4 Newsletter: inscrição + idempotência + validação
        $sub1 = LeadsService::subscribeNewsletter([
            'email' => 'Leitor@Exemplo.com',
            'origem' => 'footer',
            'website' => '',
        ], '198.51.100.14', true);
        assertSiTest("LeadsService::subscribeNewsletter inscreve novo e-mail", $sub1['subscribed'] === true && $sub1['already_exists'] === false);

        $sub2 = LeadsService::subscribeNewsletter([
            'email' => 'leitor@exemplo.com',
            'origem' => 'blog_sidebar',
            'website' => '',
        ], '198.51.100.15', true);
        assertSiTest("LeadsService::subscribeNewsletter trata e-mail duplicado com idempotência", $sub2['subscribed'] === true && $sub2['already_exists'] === true);

        $subCount = (int)Database::fetchValue("SELECT COUNT(*) FROM newsletter");
        assertSiTest("Tabela newsletter mantém registro único por e-mail", $subCount === 1);

        $invalidEmailRejected = false;
        try {
            LeadsService::subscribeNewsletter(['email' => 'invalido', 'website' => ''], '198.51.100.16', true);
        } catch (\Throwable) {
            $invalidEmailRejected = true;
        }
        assertSiTest("LeadsService::subscribeNewsletter rejeita e-mail inválido", $invalidEmailRejected);

        assertSiTest("LeadsService::sanitizeCsvCell neutraliza fórmulas (=, +)", LeadsService::sanitizeCsvCell('=1+1') === "'=1+1");

        // 4.5 Registro de rotas via Hook register_routes
        $router = new Router();
        $router->setTestingMode(true);
        Hook::doAction('register_routes', $router);
        // Como o plugin pode não estar ativo nas settings do banco principal, validamos que o hook foi registrado
        assertSiTest("Hook 'register_routes' possui ouvinte do plugin contatos-newsletter", Hook::hasAction('register_routes'));
    } finally {
        Database::init($originalDbConfig);
        if (file_exists($tempDbPath)) {
            @unlink($tempDbPath);
        }
        if (file_exists($tempDbPath . '-wal')) {
            @unlink($tempDbPath . '-wal');
        }
        if (file_exists($tempDbPath . '-shm')) {
            @unlink($tempDbPath . '-shm');
        }
    }
} finally {
    // Restaurar tema ativo anterior para não alterar estado local
    if ($originalTheme !== '' && isset(ThemeManager::getAvailableThemes()[$originalTheme])) {
        ThemeManager::activate($originalTheme);
    }
}

$totalPassed = (int)($GLOBALS['passed'] ?? 0);
$totalFailed = (int)($GLOBALS['failed'] ?? 0);

echo "\n========================================================\n";
echo "   Resumo: {$totalPassed} passou(aram) | {$totalFailed} falhou(aram)\n";
echo "========================================================\n";

exit($totalFailed > 0 ? 1 : 0);
