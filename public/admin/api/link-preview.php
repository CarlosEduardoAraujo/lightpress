<?php
declare(strict_types=1);

/**
 * Endpoint Interno do Painel Administrativo - Captura Automática de Imagem e Título de Link
 *
 * Recebe POST autenticado (admin / editor) com CSRF e URL de afiliado,
 * extrai metadados com blindagem anti-SSRF e importa a imagem otimizada em WebP/AVIF.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$config = require dirname(__DIR__, 3) . '/core/bootstrap.php';

use LightPress\Core\LinkPreviewService;
use LightPress\Core\Security;

$currentUser = Security::requireAuth(null, ['admin', 'editor'], $config);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método HTTP não permitido. Utilize POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrfToken = (string)($_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!Security::verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token de segurança CSRF inválido ou expirado. Recarregue a página.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawUrl = trim((string)($_POST['url'] ?? ''));
if ($rawUrl === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Informe o link de afiliado antes de buscar a imagem.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Auto-prefixar https:// caso o cliente cole "amzn.to/..." sem esquema
if (!preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $rawUrl) && !str_starts_with($rawUrl, '/')) {
    $rawUrl = 'https://' . $rawUrl;
}

$userId = (int)($currentUser['id'] ?? 1);
$result = LinkPreviewService::fetchAndImportImage($rawUrl, $userId, $config);

if (!$result['ok']) {
    http_response_code(422);
    echo json_encode([
        'ok'    => false,
        'error' => $result['error'] !== '' ? $result['error'] : 'Não foi possível extrair a imagem automaticamente deste link.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok'             => true,
    'normalized_url' => $rawUrl,
    'image_url'      => $result['image_url'],
    'thumb_url'      => $result['thumb_url'],
    'media_id'       => $result['media_id'],
    'title'          => $result['title'],
    'final_url'      => $result['final_url'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
