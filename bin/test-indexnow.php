<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../plugins/indexnow/indexnow.php';

use LightPress\Core\Hook;
use LightPress\Core\Router;
use LightPress\Core\Settings;
use LightPress\Plugin\IndexNow\IndexNowService;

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
echo "   Testes Unitários: IndexNow Nativo\n";
echo "========================================================\n\n";

$prevEnabled = Settings::get('indexnow_enabled', '');
$prevKey = Settings::get('indexnow_key', '');
$prevOrigin = $GLOBALS['config']['app']['canonical_origin'] ?? null;
$tempStatusFile = sys_get_temp_dir() . '/lp_indexnow_status_' . getmypid() . '.json';
IndexNowService::setStatusFileOverride($tempStatusFile);

try {
    // 1. Geração e validação de chave
    $generatedKey = IndexNowService::generateKey();
    assertTrue(strlen($generatedKey) === 32 && IndexNowService::isValidKey($generatedKey), 'Gera chave hexadecimal válida de 32 caracteres.');
    assertTrue(!IndexNowService::isValidKey('abc'), 'Rejeita chave menor que 8 caracteres.');
    assertTrue(!IndexNowService::isValidKey('chave_invalida!@#'), 'Rejeita chave com caracteres fora do padrão IndexNow.');

    // 2. Filtro de host público vs local/privado
    assertTrue(!IndexNowService::isPublicHost('http://localhost:8080'), 'Bloqueia host localhost.');
    assertTrue(!IndexNowService::isPublicHost('http://127.0.0.1'), 'Bloqueia loopback 127.0.0.1.');
    assertTrue(!IndexNowService::isPublicHost('https://portal.local'), 'Bloqueia sufixo .local.');
    assertTrue(!IndexNowService::isPublicHost('http://192.168.1.50'), 'Bloqueia IP privado RFC1918.');
    assertTrue(IndexNowService::isPublicHost('https://www.speedracing.com.br'), 'Aceita domínio público válido.');

    // 3. Configura ambiente de teste em memória/settings
    Settings::set('indexnow_enabled', '1');
    Settings::set('indexnow_key', $generatedKey);
    $GLOBALS['config']['app']['canonical_origin'] = 'https://www.speedracing.com.br';

    // 4. Rota dinâmica /{key}.txt no Router em modo de teste
    $router = new Router();
    $router->setTestingMode(true);
    Hook::doAction('register_routes', $router);

    ob_start();
    $router->dispatch('GET', '/' . $generatedKey . '.txt');
    $routeBody = (string)ob_get_clean();
    assertTrue($routeBody === $generatedKey, 'Rota dinâmica /{key}.txt responde exatamente a chave configurada.');
    assertTrue($router->getLastRedirect() === null, 'Rota /{key}.txt não sofre redirecionamento 301.');

    // 5. Enfileiramento via hooks (post_published, rename slug, scheduled, post_unpublished, post_deleted)
    IndexNowService::resetQueue();

    // Scheduled não deve ser enfileirado
    Hook::doAction('post_published', 101, ['slug' => 'post-agendado', 'status' => 'scheduled'], ['status' => 'draft'], false);
    assertTrue(IndexNowService::getQueuedUrls() === [], 'Ignora post com status scheduled no hook post_published.');

    // Publicação com renomeação de slug de post já publicado deve enfileirar novo e antigo slug
    Hook::doAction(
        'post_published',
        102,
        ['slug' => 'novo-slug', 'status' => 'published'],
        ['slug' => 'antigo-slug', 'status' => 'published'],
        false
    );

    // Despublicação de rascunho deve ser ignorada; de publicado deve ser enfileirada
    Hook::doAction('post_unpublished', 103, ['slug' => 'ja-era-draft', 'status' => 'draft'], ['status' => 'draft']);
    Hook::doAction('post_unpublished', 104, ['slug' => 'despublicado', 'status' => 'published'], ['status' => 'draft']);

    // Exclusão de rascunho deve ser ignorada; de publicado deve ser enfileirada
    Hook::doAction('post_deleted', 105, ['slug' => 'rascunho-excluido', 'status' => 'draft']);
    Hook::doAction('post_deleted', 106, ['slug' => 'excluido-publicado', 'status' => 'published']);

    $queued = IndexNowService::getQueuedUrls();
    $expected = [
        'https://www.speedracing.com.br/novo-slug/',
        'https://www.speedracing.com.br/antigo-slug/',
        'https://www.speedracing.com.br/despublicado/',
        'https://www.speedracing.com.br/excluido-publicado/',
    ];
    assertTrue($queued === $expected, 'Enfileira em lote apenas URLs válidas (publicação, renomeação, despublicação e exclusão).');

    // 6. Flush com transport mockado validando payload completo com keyLocation e escrita de status JSON
    $capturedEndpoint = '';
    $capturedPayload = [];
    IndexNowService::setHttpTransport(static function (string $endpoint, array $payload) use (&$capturedEndpoint, &$capturedPayload): array {
        $capturedEndpoint = $endpoint;
        $capturedPayload = $payload;
        return ['ok' => true, 'status' => 202, 'body' => '', 'error' => ''];
    });

    $flushRes = IndexNowService::flushQueue(true);
    assertTrue(!empty($flushRes['ok']) && ($flushRes['status'] ?? 0) === 202, 'Flush em lote retorna sucesso HTTP 202 via transport.');
    assertTrue($capturedEndpoint === IndexNowService::ENDPOINT, 'Dispara para o endpoint oficial api.indexnow.org.');
    assertTrue(($capturedPayload['host'] ?? '') === 'www.speedracing.com.br', 'Payload inclui host correto.');
    assertTrue(($capturedPayload['key'] ?? '') === $generatedKey, 'Payload inclui key correta.');
    assertTrue(($capturedPayload['keyLocation'] ?? '') === 'https://www.speedracing.com.br/' . $generatedKey . '.txt', 'Payload inclui keyLocation completo.');
    assertTrue(($capturedPayload['urlList'] ?? []) === $expected, 'Payload inclui urlList em lote.');

    $statusData = IndexNowService::readStatus();
    assertTrue(is_array($statusData) && ($statusData['status'] ?? 0) === 202 && ($statusData['count'] ?? 0) === 4, 'Status persistido corretamente em arquivo JSON fora do Redis.');

    echo "\nTodos os testes do IndexNow passaram!\n";
} finally {
    IndexNowService::setHttpTransport(null);
    IndexNowService::resetQueue();
    IndexNowService::setStatusFileOverride(null);
    @unlink($tempStatusFile);
    if ($prevOrigin === null) {
        unset($GLOBALS['config']['app']['canonical_origin']);
    } else {
        $GLOBALS['config']['app']['canonical_origin'] = $prevOrigin;
    }
    Settings::set('indexnow_enabled', $prevEnabled);
    Settings::set('indexnow_key', $prevKey);
}
