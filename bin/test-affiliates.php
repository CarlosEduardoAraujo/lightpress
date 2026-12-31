<?php
declare(strict_types=1);

/**
 * Suíte de Testes Integrados - Seção de Afiliados, Extração Segura de Links e Renderização
 * Execução: php bin/test-affiliates.php
 */

$config = require __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\AffiliateManager;
use LightPress\Core\Database;
use LightPress\Core\LinkPreviewService;
use LightPress\Core\ObjectCache;
use LightPress\Core\SafeHttpClient;
use LightPress\Core\Schema;
use LightPress\Core\Settings;
use LightPress\Core\ThemeManager;

echo "========================================================\n";
echo "   Testes: Publicidade & Vitrine de Afiliados           \n";
echo "========================================================\n\n";

$passed = 0;
$failed = 0;

function assertAffiliateTest(string $desc, bool $cond, string $detail = ''): void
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

function removeTempDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $entries = scandir($dir) ?: [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_dir($path)) {
            removeTempDirRecursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$token = bin2hex(random_bytes(4));
$tmpDb = dirname(__DIR__) . '/storage/test_affiliates_' . $token . '.sqlite';
$tmpUploadDir = sys_get_temp_dir() . '/lp_aff_uploads_' . $token;
$tmpStagingDir = sys_get_temp_dir() . '/lp_aff_staging_' . $token;
@mkdir($tmpUploadDir, 0775, true);
@mkdir($tmpStagingDir, 0775, true);

try {
    Database::init([
        'driver'      => 'sqlite',
        'sqlite_path' => $tmpDb,
    ]);
    $pdo = Database::getConnection();
    Schema::install($pdo, 'sqlite');

    // Criar usuário admin para FK de media.user_id
    Database::query(
        "INSERT INTO users (username, email, password_hash, name, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)",
        ['admin_aff', 'admin_aff@speedracing.test', password_hash('TesteForte123!', PASSWORD_DEFAULT), 'Admin Teste']
    );
    $adminId = (int)Database::lastInsertId();

    ObjectCache::flush();
    Settings::flushCache();
    AffiliateManager::reset();
    ThemeManager::reset();

    $testConfig = $config;
    $testConfig['media']['upload_dir'] = $tmpUploadDir;
    $testConfig['media']['staging_dir'] = $tmpStagingDir;
    $testConfig['cache']['enabled'] = false;
    $GLOBALS['config'] = $testConfig;

    // -------------------------------------------------------------
    // 1. Testes de AffiliateManager (Sanitização, Ordem e Estados)
    // -------------------------------------------------------------
    echo "[1] Testando AffiliateManager (core/AffiliateManager.php)\n";

    $initialFrontend = AffiliateManager::getActiveFrontendData();
    assertAffiliateTest('Vitrine vazia inicialmente não deve renderizar no site', $initialFrontend['should_render'] === false);

    $saved = AffiliateManager::saveConfig([
        'enabled'       => '1',
        'section_label' => '<b>Publicidade</b>',
        'section_badge' => 'Ofertas VIP',
        'section_title' => 'Equipamentos SimRacing <script>alert(1)</script>',
        'default_cta'   => 'Ver na Loja',
        'items'         => [
            [
                'id'        => 'aff_item_1',
                'url'       => 'https://loja.exemplo.com/volante?ref=sr',
                'image'     => '/uploads/2026/12/volante.avif',
                'media_id'  => 'aabbccddeeff00112233445566778899',
                'title'     => 'Volante Direct Drive <strong>Pro</strong>',
                'cta_text'  => 'Comprar com Desconto',
                'is_active' => '1',
            ],
            [
                'id'        => 'aff_item_paused',
                'url'       => 'https://loja.exemplo.com/luva',
                'image'     => '/uploads/2026/12/luva.avif',
                'title'     => 'Luva Kart Pausada',
                'cta_text'  => '',
                'is_active' => '0',
            ],
            [
                'id'        => 'aff_item_2',
                'url'       => 'https://loja.exemplo.com/livro',
                'image'     => '/uploads/2026/12/livro.webp',
                'title'     => '', // Sem título (opcional)
                'cta_text'  => '',
                'is_active' => '1',
            ],
            [
                'id'        => 'aff_xss',
                'url'       => 'javascript:alert(document.cookie)',
                'image'     => 'data:image/svg+xml;base64,PHN2Zz4=',
                'title'     => 'Payload Malicioso',
                'is_active' => '1',
            ],
        ],
    ]);

    assertAffiliateTest('Tags HTML removidas do título da seção e dos itens', !str_contains($saved['section_title'], '<script>') && $saved['items'][0]['title'] === 'Volante Direct Drive Pro');
    assertAffiliateTest('Item com javascript: e data: totalmente descartado', count($saved['items']) === 3);

    AffiliateManager::reset();
    $reloadedFrontend = AffiliateManager::getActiveFrontendData();
    assertAffiliateTest('Persistência no banco e filtragem apenas de itens ativos (2 de 3)', $reloadedFrontend['should_render'] === true && count($reloadedFrontend['items']) === 2);
    $reloadedIds = array_column($reloadedFrontend['items'], 'id');
    sort($reloadedIds);
    assertAffiliateTest(
        'Ambos os itens ativos retornados na vitrine (com categories retrocompatível [])',
        $reloadedIds === ['aff_item_1', 'aff_item_2'] && $reloadedFrontend['items'][0]['categories'] === []
    );

    // -------------------------------------------------------------
    // 2. Testes de Extração HTML e URLs Relativas (LinkPreviewService)
    // -------------------------------------------------------------
    echo "\n[2] Testando Extração de Metadados e Resolução de URLs (core/LinkPreviewService.php)\n";

    assertAffiliateTest(
        'Resolução de URL relativa a diretório',
        LinkPreviewService::resolveRelativeUrl('../img/capa.jpg?v=2', 'https://loja.com.br/produtos/livros/item.html') === 'https://loja.com.br/produtos/img/capa.jpg?v=2'
    );
    assertAffiliateTest(
        'Resolução de URL protocol-relative //cdn...',
        LinkPreviewService::resolveRelativeUrl('//cdn.loja.com.br/foto.webp', 'https://loja.com.br/p/1') === 'https://cdn.loja.com.br/foto.webp'
    );
    assertAffiliateTest(
        'Bloqueio de esquema perigoso javascript: em resolveRelativeUrl',
        LinkPreviewService::resolveRelativeUrl('javascript:alert(1)', 'https://loja.com.br/') === ''
    );

    // Teste JSON-LD Product (quando og:image não existe)
    $jsonLdHtml = '<!DOCTYPE html><html><head><title>Loja Teste</title>
        <script type="application/ld+json">
        {"@context":"https://schema.org","@type":"Product","name":"Capacete Bell Racing FIA","image":["/fotos/capacete-bell.jpg"]}
        </script></head><body></body></html>';
    $metaJsonLd = LinkPreviewService::extractMetadataFromHtml($jsonLdHtml, 'https://loja.exemplo.com.br/item/99');
    assertAffiliateTest(
        'Extração via JSON-LD Schema.org Product com URL relativa',
        $metaJsonLd['image_url'] === 'https://loja.exemplo.com.br/fotos/capacete-bell.jpg' && $metaJsonLd['title'] === 'Capacete Bell Racing FIA'
    );

    // Teste seletor Amazon (#landingImage com data-a-dynamic-image + #productTitle)
    $amazonLikeHtml = '<!DOCTYPE html><html><head><title>Amazon.com.br</title></head><body>
        <span id="productTitle">   Pedaleira Load Cell SimRacing   </span>
        <img id="landingImage" data-a-dynamic-image="{&quot;https://m.media-test.com/img-300.jpg&quot;:[300,300],&quot;https://m.media-test.com/img-1200.jpg&quot;:[1200,1200]}" src="https://m.media-test.com/img-300.jpg">
    </body></html>';
    $metaAmazon = LinkPreviewService::extractMetadataFromHtml($amazonLikeHtml, 'https://www.amazon.com.br/dp/B000TEST');
    assertAffiliateTest(
        'Extração de maior resolução em #landingImage e título em #productTitle',
        $metaAmazon['image_url'] === 'https://m.media-test.com/img-1200.jpg' && $metaAmazon['title'] === 'Pedaleira Load Cell SimRacing'
    );

    // -------------------------------------------------------------
    // 3. Testes E2E de Redirecionamento, Anti-SSRF e Pipeline WebP/AVIF
    // -------------------------------------------------------------
    echo "\n[3] Testando Captura Completa com Redirecionamento, Anti-SSRF e ImageProcessor\n";

    // Gerar um PNG válido em memória via GD para simular resposta da CDN remota
    $gd = imagecreatetruecolor(640, 480);
    $bg = imagecolorallocate($gd, 20, 24, 32);
    $red = imagecolorallocate($gd, 225, 6, 0);
    imagefilledrectangle($gd, 0, 0, 640, 480, (int)$bg);
    imagefilledrectangle($gd, 40, 180, 600, 300, (int)$red);
    ob_start();
    imagepng($gd);
    $samplePngBytes = (string)ob_get_clean();
    unset($gd);

    // Gerar um GIF estático válido em memória para testar conversão automática GIF -> PNG -> WebP/AVIF
    $gdGif = imagecreatetruecolor(320, 240);
    $bgGif = imagecolorallocate($gdGif, 240, 240, 240);
    imagefilledrectangle($gdGif, 0, 0, 320, 240, (int)$bgGif);
    ob_start();
    imagegif($gdGif);
    $sampleGifBytes = (string)ob_get_clean();
    unset($gdGif);

    SafeHttpClient::setDnsMock([
        'curto.afiliado.test' => ['93.184.216.34'],
        'loja.parceira.test'  => ['93.184.216.34'],
        'cdn.parceira.test'   => ['93.184.216.34'],
        'ssrf-redirect.test'  => ['93.184.216.34'],
        'internal-meta.test'  => ['169.254.169.254'],
    ]);

    LinkPreviewService::setHttpTransport(static function (string $url) use ($samplePngBytes, $sampleGifBytes): array {
        if ($url === 'https://curto.afiliado.test/oferta1') {
            return [
                'ok'           => false,
                'status'       => 302,
                'body'         => '',
                'headers'      => ['Location' => 'https://loja.parceira.test/p/miniatura-f1'],
                'content_type' => 'text/html',
                'error'        => '',
            ];
        }
        if ($url === 'https://loja.parceira.test/p/miniatura-f1') {
            return [
                'ok'           => true,
                'status'       => 200,
                'body'         => '<html><head>
                    <meta property="og:title" content="Miniatura Fórmula 1 Escala 1:18 Oficial">
                    <meta property="og:image" content="https://cdn.parceira.test/imagens/miniatura-f1.png">
                </head><body></body></html>',
                'headers'      => ['Content-Type' => 'text/html; charset=UTF-8'],
                'content_type' => 'text/html; charset=UTF-8',
                'error'        => '',
            ];
        }
        if ($url === 'https://cdn.parceira.test/imagens/miniatura-f1.png') {
            return [
                'ok'           => true,
                'status'       => 200,
                'body'         => $samplePngBytes,
                'headers'      => ['Content-Type' => 'image/png'],
                'content_type' => 'image/png',
                'error'        => '',
            ];
        }
        if ($url === 'https://cdn.parceira.test/imagens/banner-anim.gif') {
            return [
                'ok'           => true,
                'status'       => 200,
                'body'         => $sampleGifBytes,
                'headers'      => ['Content-Type' => 'image/gif'],
                'content_type' => 'image/gif',
                'error'        => '',
            ];
        }
        if ($url === 'https://ssrf-redirect.test/armadilha') {
            return [
                'ok'           => false,
                'status'       => 302,
                'body'         => '',
                'headers'      => ['Location' => 'http://internal-meta.test/latest/meta-data/'],
                'content_type' => 'text/html',
                'error'        => '',
            ];
        }
        return ['ok' => false, 'status' => 404, 'body' => '', 'headers' => [], 'content_type' => 'text/plain', 'error' => 'Not found'];
    });

    $importRes = LinkPreviewService::fetchAndImportImage('https://curto.afiliado.test/oferta1', $adminId, $testConfig);
    assertAffiliateTest('Captura E2E segue redirecionamento 302 e importa imagem', $importRes['ok'] === true, $importRes['error']);
    assertAffiliateTest('Título Open Graph extraído corretamente', $importRes['title'] === 'Miniatura Fórmula 1 Escala 1:18 Oficial');
    assertAffiliateTest(
        'Imagem convertida para WebP ou AVIF local em /uploads/',
        str_starts_with($importRes['image_url'], '/uploads/') && (str_ends_with($importRes['image_url'], '.avif') || str_ends_with($importRes['image_url'], '.webp'))
    );
    $mediaRow = Database::fetchOne('SELECT id, alt_text FROM media WHERE id = ?', [$importRes['media_id']]);
    assertAffiliateTest('Registro gravado na tabela media com alt_text do produto', is_array($mediaRow) && $mediaRow['alt_text'] === 'Miniatura Fórmula 1 Escala 1:18 Oficial');

    // Teste GIF direto
    $gifRes = LinkPreviewService::fetchAndImportImage('https://cdn.parceira.test/imagens/banner-anim.gif', $adminId, $testConfig);
    assertAffiliateTest('Link direto para imagem GIF convertido localmente para WebP/AVIF', $gifRes['ok'] === true && str_starts_with($gifRes['image_url'], '/uploads/'));

    // Testes Anti-SSRF
    $ssrfDirect = LinkPreviewService::fetchAndImportImage('http://127.0.0.1:8080/secret.png', $adminId, $testConfig);
    assertAffiliateTest('Bloqueio anti-SSRF direto para loopback 127.0.0.1', $ssrfDirect['ok'] === false && str_contains($ssrfDirect['error'], 'segurança'));

    $ssrfHop = LinkPreviewService::fetchAndImportImage('https://ssrf-redirect.test/armadilha', $adminId, $testConfig);
    assertAffiliateTest('Bloqueio anti-SSRF no 2º salto de redirecionamento 302 para 169.254.169.254', $ssrfHop['ok'] === false && str_contains($ssrfHop['error'], 'segurança'));

    // -------------------------------------------------------------
    // 4. Teste de Renderização do Partial partner-banners.php
    // -------------------------------------------------------------
    echo "\n[4] Testando Renderização no Tema Portal de Notícias (partner-banners.php)\n";

    AffiliateManager::saveConfig([
        'enabled'       => true,
        'section_label' => 'Publicidade',
        'section_badge' => 'Afiliados',
        'section_title' => 'Ofertas & Recomendados',
        'default_cta'   => 'Ver Oferta',
        'items'         => [
            [
                'id'        => 'aff_f1_mini',
                'url'       => 'https://curto.afiliado.test/oferta1',
                'image'     => $importRes['image_url'],
                'media_id'  => $importRes['media_id'],
                'title'     => $importRes['title'],
                'cta_text'  => 'Garantir Oferta',
                'is_active' => true,
            ],
            [
                'id'        => 'aff_sem_titulo',
                'url'       => 'https://loja.parceira.test/banner-limpo',
                'image'     => $gifRes['image_url'],
                'media_id'  => $gifRes['media_id'],
                'title'     => '',
                'cta_text'  => '',
                'is_active' => true,
            ],
        ],
    ]);

    ob_start();
    require dirname(__DIR__) . '/themes/portal-noticias/partials/partner-banners.php';
    $renderedHtml = (string)ob_get_clean();

    $posPartner = strpos($renderedHtml, 'Parceiro Oficial');
    $posAffiliates = strpos($renderedHtml, 'Ofertas &amp; Recomendados');

    assertAffiliateTest(
        'Seção de Afiliados renderizada logo abaixo do banner de Parceiro Oficial',
        $posPartner !== false && $posAffiliates !== false && $posAffiliates > $posPartner
    );
    assertAffiliateTest(
        'Links de afiliados abrem em nova guia com target="_blank" e rel="noopener noreferrer nofollow sponsored"',
        str_contains($renderedHtml, 'href="https://curto.afiliado.test/oferta1"')
        && str_contains($renderedHtml, 'target="_blank"')
        && str_contains($renderedHtml, 'rel="noopener noreferrer nofollow sponsored"')
    );
    assertAffiliateTest(
        'Card exibe título opcional e CTA customizado + fallback para CTA padrão quando vazio',
        str_contains($renderedHtml, 'Miniatura Fórmula 1 Escala 1:18 Oficial')
        && str_contains($renderedHtml, 'Garantir Oferta')
        && str_contains($renderedHtml, 'Ver Oferta')
    );

    // -------------------------------------------------------------
    // 5. Testes de Categorização Múltipla, 100 Produtos e Seleção (máx. 2)
    // -------------------------------------------------------------
    echo "\n[5] Testando Categorização Múltipla, Catálogo de 100 Produtos e Priorização\n";

    // Construir catálogo com 100 produtos ativos de diversas categorias
    $bulkItems = [];
    for ($i = 1; $i <= 94; $i++) {
        $cat = ($i % 2 === 0) ? 'stockcar' : 'endurance';
        $bulkItems[] = [
            'id'         => sprintf('aff_bulk_%03d', $i),
            'url'        => "https://loja.exemplo.com/prod-{$i}",
            'image'      => "/uploads/2026/12/prod-{$i}.webp",
            'title'      => "Produto Bulk {$i}",
            'categories' => [$cat],
            'is_active'  => true,
        ];
    }
    // 3 produtos na categoria formula-1 (um deles também em simracing)
    $bulkItems[] = [
        'id'         => 'aff_f1_a',
        'url'        => 'https://loja.exemplo.com/f1-bone',
        'image'      => '/uploads/2026/12/f1-bone.webp',
        'title'      => 'Boné F1 Oficial',
        'categories' => ['formula-1'],
        'is_active'  => true,
    ];
    $bulkItems[] = [
        'id'         => 'aff_f1_b',
        'url'        => 'https://loja.exemplo.com/f1-volante',
        'image'      => '/uploads/2026/12/f1-volante.webp',
        'title'      => 'Volante F1 SimRacing',
        'categories' => ['formula-1', 'simracing'],
        'is_active'  => true,
    ];
    $bulkItems[] = [
        'id'         => 'aff_f1_c',
        'url'        => 'https://loja.exemplo.com/f1-miniatura',
        'image'      => '/uploads/2026/12/f1-miniatura.webp',
        'title'      => 'Miniatura F1 1:18',
        'categories' => ['formula-1'],
        'is_active'  => true,
    ];
    // 1 produto pausado em indycar (não deve aparecer)
    $bulkItems[] = [
        'id'         => 'aff_indy_paused',
        'url'        => 'https://loja.exemplo.com/indy-pausado',
        'image'      => '/uploads/2026/12/indy-pausado.webp',
        'title'      => 'Camisa Indy Pausada',
        'categories' => ['indycar'],
        'is_active'  => false,
    ];
    // 1 produto ativo único na categoria nascar (para testar 1 da categoria + 1 aleatório)
    $bulkItems[] = [
        'id'         => 'aff_nascar_only',
        'url'        => 'https://loja.exemplo.com/nascar-unico',
        'image'      => '/uploads/2026/12/nascar-unico.webp',
        'title'      => 'Boné NASCAR Único',
        'categories' => ['nascar'],
        'is_active'  => true,
    ];
    // 1 produto sem categoria (geral)
    $bulkItems[] = [
        'id'         => 'aff_geral_1',
        'url'        => 'https://loja.exemplo.com/geral-1',
        'image'      => '/uploads/2026/12/geral-1.webp',
        'title'      => 'Livro Automobilismo Geral',
        'categories' => [],
        'is_active'  => true,
    ];

    $savedBulk = AffiliateManager::saveConfig([
        'enabled'       => true,
        'section_label' => 'Publicidade',
        'section_badge' => 'Afiliados',
        'section_title' => 'Ofertas & Recomendados',
        'default_cta'   => 'Ver Oferta',
        'items'         => $bulkItems,
    ]);
    assertAffiliateTest(
        'Catálogo de 100 produtos persistido integralmente sem truncamento',
        count($savedBulk['items']) === 100 && AffiliateManager::MAX_ITEMS >= 500
    );

    // Categoria com 3 ativos (formula-1): deve retornar exatamente 2 e ambos de formula-1
    $pickF1 = AffiliateManager::getActiveFrontendData('formula-1');
    $pickF1AllMatch = count($pickF1['items']) === 2
        && in_array('formula-1', $pickF1['items'][0]['categories'], true)
        && in_array('formula-1', $pickF1['items'][1]['categories'], true)
        && $pickF1['items'][0]['id'] !== $pickF1['items'][1]['id'];
    assertAffiliateTest('Categoria com 3 produtos ativos exibe exatamente 2 da categoria sem repetir', $pickF1AllMatch);

    // Categoria com 1 ativo (nascar): deve trazer o 1 de nascar + 1 aleatório diferente
    $pickNascar = AffiliateManager::getActiveFrontendData('nascar');
    $nascarIds = array_column($pickNascar['items'], 'id');
    assertAffiliateTest(
        'Categoria com 1 produto ativo exibe o da categoria + 1 aleatório diferente',
        count($pickNascar['items']) === 2
        && in_array('aff_nascar_only', $nascarIds, true)
        && $nascarIds[0] !== $nascarIds[1]
    );

    // Multi-categoria (simracing): deve incluir aff_f1_b + 1 aleatório diferente
    $pickSim = AffiliateManager::getActiveFrontendData('simracing');
    $simIds = array_column($pickSim['items'], 'id');
    assertAffiliateTest(
        'Produto multi-categoria aparece também na segunda categoria (simracing)',
        count($pickSim['items']) === 2 && in_array('aff_f1_b', $simIds, true) && $simIds[0] !== $simIds[1]
    );

    // Categoria sem produtos ativos (indycar tem apenas 1 pausado): deve trazer 2 aleatórios ativos
    $pickIndy = AffiliateManager::getActiveFrontendData('indycar');
    $indyIds = array_column($pickIndy['items'], 'id');
    assertAffiliateTest(
        'Categoria sem produtos ativos exibe 2 produtos aleatórios ativos (ignora pausado)',
        count($pickIndy['items']) === 2
        && !in_array('aff_indy_paused', $indyIds, true)
        && $indyIds[0] !== $indyIds[1]
    );

    // Home (sem categoria): retorna 2 aleatórios ativos dentre os 99 ativos
    $pickHome = AffiliateManager::getActiveFrontendData('');
    assertAffiliateTest(
        'Página sem categoria (Home) exibe exatamente 2 produtos aleatórios ativos',
        $pickHome['total_active'] === 99 && count($pickHome['items']) === 2 && $pickHome['items'][0]['id'] !== $pickHome['items'][1]['id']
    );

    // Partial com contexto de categoria ($affiliateCategorySlug = 'formula-1')
    $affiliateCategorySlug = 'formula-1';
    ob_start();
    require dirname(__DIR__) . '/themes/portal-noticias/partials/partner-banners.php';
    $renderedF1Html = (string)ob_get_clean();
    $f1LinksFound = 0;
    foreach (['f1-bone', 'f1-volante', 'f1-miniatura'] as $slugPart) {
        if (str_contains($renderedF1Html, "https://loja.exemplo.com/{$slugPart}")) {
            $f1LinksFound++;
        }
    }
    assertAffiliateTest(
        'Partial partner-banners.php prioriza e renderiza exatamente 2 produtos da categoria formula-1 e limpa contexto',
        $f1LinksFound === 2
        && substr_count($renderedF1Html, 'rel="noopener noreferrer nofollow sponsored"') >= 2
        && !isset($affiliateCategorySlug)
    );

    // Teste de sincronização ao renomear e excluir categoria
    $renamedCount = AffiliateManager::renameCategorySlug('formula-1', 'f1-mundial');
    $cfgAfterRename = AffiliateManager::getConfig();
    $foundOld = false;
    $foundNew = 0;
    foreach ($cfgAfterRename['items'] as $it) {
        if (in_array('formula-1', $it['categories'], true)) {
            $foundOld = true;
        }
        if (in_array('f1-mundial', $it['categories'], true)) {
            $foundNew++;
        }
    }
    assertAffiliateTest(
        'renameCategorySlug atualiza os 3 produtos de formula-1 para f1-mundial',
        $renamedCount === 3 && !$foundOld && $foundNew === 3
    );

    $removedCount = AffiliateManager::removeCategorySlug('f1-mundial');
    $cfgAfterRemove = AffiliateManager::getConfig();
    $stillHasRemoved = false;
    $simPreserved = false;
    foreach ($cfgAfterRemove['items'] as $it) {
        if (in_array('f1-mundial', $it['categories'], true)) {
            $stillHasRemoved = true;
        }
        if ($it['id'] === 'aff_f1_b' && $it['categories'] === ['simracing']) {
            $simPreserved = true;
        }
    }
    assertAffiliateTest(
        'removeCategorySlug remove slug excluído preservando demais categorias do produto multi-categoria',
        $removedCount === 3 && !$stillHasRemoved && $simPreserved
    );

    // Caso de borda: catálogo com apenas 1 produto ativo total
    AffiliateManager::saveConfig([
        'enabled' => true,
        'items'   => [
            [
                'id'         => 'aff_single',
                'url'        => 'https://loja.exemplo.com/unico',
                'image'      => '/uploads/2026/12/unico.webp',
                'title'      => 'Produto Único',
                'categories' => ['formula-1'],
                'is_active'  => true,
            ],
        ],
    ]);
    $pickSingle = AffiliateManager::getActiveFrontendData('outra-categoria');
    assertAffiliateTest(
        'Catálogo com apenas 1 produto ativo exibe 1 sem duplicar ou falhar',
        count($pickSingle['items']) === 1 && $pickSingle['items'][0]['id'] === 'aff_single'
    );
} finally {
    LinkPreviewService::setHttpTransport(null);
    SafeHttpClient::setDnsMock(null);
    if (is_file($tmpDb)) {
        @unlink($tmpDb);
    }
    if (is_file($tmpDb . '-wal')) {
        @unlink($tmpDb . '-wal');
    }
    if (is_file($tmpDb . '-shm')) {
        @unlink($tmpDb . '-shm');
    }
    removeTempDirRecursive($tmpUploadDir);
    removeTempDirRecursive($tmpStagingDir);
}

echo "\n========================================================\n";
echo "Resultado: {$passed} passaram, {$failed} falharam.\n";
echo "========================================================\n";

exit($failed > 0 ? 1 : 0);
