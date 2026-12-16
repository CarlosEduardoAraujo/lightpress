<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/../core/bootstrap.php';

use LightPress\Core\Hook;
use LightPress\Core\SafeHttpClient;
use LightPress\Core\Settings;
use LightPress\Core\WebSubService;

$GLOBALS['lightpress_testing'] = true;

function assertTrue(bool $cond, string $message): void
{
    if (!$cond) {
        fwrite(STDERR, "  [FAIL] {$message}\n");
        exit(1);
    }
    echo "  [PASS] {$message}\n";
}

echo "========================================================\n";
echo "   Testes Unitários: WebSub (PubSubHubbub) Nativo\n";
echo "========================================================\n\n";

$prevEnabled = Settings::get('websub_enabled', '');
$prevHub = Settings::get('websub_hub_url', '');
$prevOrigin = $GLOBALS['config']['app']['canonical_origin'] ?? null;
$tempStatusFile = sys_get_temp_dir() . '/lp_websub_status_' . getmypid() . '.json';
WebSubService::setStatusFileOverride($tempStatusFile);
SafeHttpClient::setDnsMock([
    'pubsubhubbub.appspot.com' => ['142.250.79.145'],
]);

try {
    // 1. Filtro de host público vs local/privado
    assertTrue(!WebSubService::isPublicHost('http://localhost:8080'), 'Bloqueia host localhost.');
    assertTrue(!WebSubService::isPublicHost('http://127.0.0.1'), 'Bloqueia loopback 127.0.0.1.');
    assertTrue(!WebSubService::isPublicHost('https://portal.local'), 'Bloqueia sufixo .local.');
    assertTrue(!WebSubService::isPublicHost('http://192.168.1.50'), 'Bloqueia IP privado RFC1918.');
    assertTrue(WebSubService::isPublicHost('https://www.speedracing.com.br'), 'Aceita domínio público válido.');
    assertTrue(WebSubService::isPublicHost('https://suainternet.com'), 'Aceita segundo domínio público válido.');

    // 2. Validação do Hub URL contra SSRF
    assertTrue(WebSubService::isValidHubUrl('https://pubsubhubbub.appspot.com/'), 'Aceita Hub oficial do Google.');
    assertTrue(!WebSubService::isValidHubUrl('http://127.0.0.1:8080/hub'), 'Rejeita Hub em loopback.');
    assertTrue(!WebSubService::isValidHubUrl('http://169.254.169.254/latest/meta-data/'), 'Rejeita Hub em IP de metadata.');

    // 3. Configuração em memória
    Settings::set('websub_enabled', '1');
    Settings::set('websub_hub_url', WebSubService::DEFAULT_HUB_URL);
    $GLOBALS['config']['app']['canonical_origin'] = 'https://www.speedracing.com.br';

    // 4. Enfileiramento via hook post_published
    WebSubService::resetQueue();

    // Scheduled / draft devem ser ignorados
    Hook::doAction('post_published', 301, ['slug' => 'agendado', 'status' => 'scheduled', 'category' => 'f1'], ['status' => 'draft'], false);
    Hook::doAction('post_published', 302, ['slug' => 'rascunho', 'status' => 'draft', 'category' => 'f1'], ['status' => 'draft'], false);
    assertTrue(WebSubService::getQueuedFeedUrls() === [], 'Ignora posts não publicados (scheduled/draft).');

    // Edição menor (is_significant_update = false) sem troca de slug/categoria deve ser ignorada
    Hook::doAction(
        'post_published',
        303,
        ['slug' => 'mesmo-slug', 'status' => 'published', 'category' => 'formula-1', 'is_significant_update' => false],
        ['slug' => 'mesmo-slug', 'status' => 'published', 'category' => 'formula-1'],
        false
    );
    assertTrue(WebSubService::getQueuedFeedUrls() === [], 'Ignora atualização menor sem troca de slug ou categoria.');

    // Publicação real e troca de categoria devem enfileirar feed geral + feeds das categorias sem duplicidade
    Hook::doAction(
        'post_published',
        304,
        ['slug' => 'gp-interlagos', 'status' => 'published', 'category' => 'formula-1'],
        ['slug' => 'gp-interlagos', 'status' => 'draft', 'category' => 'geral'],
        true
    );
    Hook::doAction(
        'post_published',
        305,
        ['slug' => 'stock-curitiba', 'status' => 'published', 'category' => 'stockcar'],
        ['slug' => 'stock-curitiba', 'status' => 'published', 'category' => 'formula-1'],
        false
    );

    $queued = WebSubService::getQueuedFeedUrls();
    $expected = [
        'https://www.speedracing.com.br/feed.xml',
        'https://www.speedracing.com.br/categoria/formula-1/feed.xml',
        'https://www.speedracing.com.br/categoria/stockcar/feed.xml',
    ];
    assertTrue($queued === $expected, 'Enfileira e deduplica feed principal e feeds das categorias afetadas.');

    // 5. Flush com transporte mockado validando payload x-www-form-urlencoded e HTTP 204
    $capturedEndpoint = '';
    $capturedBody = '';
    $capturedHeaders = [];
    WebSubService::setHttpTransport(static function (string $endpoint, string $body, array $headers) use (&$capturedEndpoint, &$capturedBody, &$capturedHeaders): array {
        $capturedEndpoint = $endpoint;
        $capturedBody = $body;
        $capturedHeaders = $headers;
        return ['ok' => true, 'status' => 204, 'body' => '', 'error' => ''];
    });

    $flushRes = WebSubService::flushQueue(true);
    assertTrue(!empty($flushRes['ok']) && ($flushRes['status'] ?? 0) === 204, 'Flush retorna sucesso HTTP 204 No Content via transport.');
    assertTrue($capturedEndpoint === WebSubService::DEFAULT_HUB_URL, 'Dispara para o Hub oficial pubsubhubbub.appspot.com.');
    assertTrue(in_array('Content-Type: application/x-www-form-urlencoded', $capturedHeaders, true), 'Envia Content-Type application/x-www-form-urlencoded.');

    $expectedBody = 'hub.mode=publish'
        . '&hub.url=' . rawurlencode('https://www.speedracing.com.br/feed.xml')
        . '&hub.url=' . rawurlencode('https://www.speedracing.com.br/categoria/formula-1/feed.xml')
        . '&hub.url=' . rawurlencode('https://www.speedracing.com.br/categoria/stockcar/feed.xml');
    assertTrue($capturedBody === $expectedBody, 'Body form-urlencoded contém hub.mode=publish e todas as hub.url.');

    $statusData = WebSubService::readStatus();
    assertTrue(
        is_array($statusData) && ($statusData['status'] ?? 0) === 204 && ($statusData['count'] ?? 0) === 3,
        'Status persistido corretamente em websub-status.json.'
    );

    echo "\nTodos os testes do WebSub passaram!\n";
} finally {
    WebSubService::setHttpTransport(null);
    WebSubService::resetQueue();
    WebSubService::setStatusFileOverride(null);
    SafeHttpClient::setDnsMock(null);
    @unlink($tempStatusFile);
    if ($prevOrigin === null) {
        unset($GLOBALS['config']['app']['canonical_origin']);
    } else {
        $GLOBALS['config']['app']['canonical_origin'] = $prevOrigin;
    }
    Settings::set('websub_enabled', $prevEnabled);
    Settings::set('websub_hub_url', $prevHub);
}
