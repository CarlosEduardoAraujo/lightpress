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
    assertAffiliateTest('Ordem preservada na vitrine ativa', $reloadedFrontend['items'][0]['id'] === 'aff_item_1' && $reloadedFrontend['items'][1]['id'] === 'aff_item_2');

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
