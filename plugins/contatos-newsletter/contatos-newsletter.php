<?php
declare(strict_types=1);

/**
 * Plugin Name: Contatos & Newsletter
 * Description: Captura segura de formulários de contato, diagnósticos e inscrições de newsletter em banco de dados.
 * Version: 1.0.0
 * Author: SuaInternet / LightPress
 */

use LightPress\Core\Hook;
use LightPress\Core\PluginManager;
use LightPress\Core\Router;
use LightPress\Core\Security;
use LightPress\Plugin\ContatosNewsletter\LeadsService;

require_once __DIR__ . '/src/LeadsService.php';

// 1. Criação das tabelas `contatos` e `newsletter` na ativação do plugin
PluginManager::registerActivationHook('contatos-newsletter', function (): void {
    LeadsService::ensureTablesSchema(true);
});

// 2. Registro dinâmico das rotas públicas de API no Roteador Central
Hook::addAction('register_routes', function (Router $router): void {
    $readPayload = static function (): array {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        return $_POST;
    };

    $sendJson = static function (int $statusCode, array $payload): void {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };

    $contactHandler = static function () use ($readPayload, $sendJson): void {
        if (!PluginManager::isActive('contatos-newsletter')) {
            $sendJson(404, ['ok' => false, 'error' => 'Serviço de contato indisponível.']);
            return;
        }

        $canonicalOrigin = rtrim((string)($GLOBALS['config']['app']['canonical_origin'] ?? ''), '/');
        if ($canonicalOrigin !== '' && !empty($_SERVER['HTTP_HOST']) && !Security::validatePublicOrigin($canonicalOrigin)) {
            $sendJson(403, ['ok' => false, 'error' => 'Origem da requisição não autorizada.']);
            return;
        }

        try {
            $result = LeadsService::submitContact($readPayload());
            $sendJson(200, ['ok' => true, 'id' => $result['id'], 'message' => $result['message']]);
        } catch (\Throwable $e) {
            $code = (int)$e->getCode();
            $httpStatus = ($code >= 400 && $code < 500) ? $code : 400;
            $sendJson($httpStatus, ['ok' => false, 'error' => $e->getMessage()]);
        }
    };

    $newsletterHandler = static function () use ($readPayload, $sendJson): void {
        if (!PluginManager::isActive('contatos-newsletter')) {
            $sendJson(404, ['ok' => false, 'error' => 'Serviço de newsletter indisponível.']);
            return;
        }

        $canonicalOrigin = rtrim((string)($GLOBALS['config']['app']['canonical_origin'] ?? ''), '/');
        if ($canonicalOrigin !== '' && !empty($_SERVER['HTTP_HOST']) && !Security::validatePublicOrigin($canonicalOrigin)) {
            $sendJson(403, ['ok' => false, 'error' => 'Origem da requisição não autorizada.']);
            return;
        }

        try {
            $result = LeadsService::subscribeNewsletter($readPayload());
            $sendJson(200, [
                'ok' => true,
                'already_exists' => $result['already_exists'],
                'message' => $result['message'],
            ]);
        } catch (\Throwable $e) {
            $code = (int)$e->getCode();
            $httpStatus = ($code >= 400 && $code < 500) ? $code : 400;
            $sendJson($httpStatus, ['ok' => false, 'error' => $e->getMessage()]);
        }
    };

    $router->post('/api/leads/contact', $contactHandler);
    $router->post('/api/leads/contact/', $contactHandler);
    $router->post('/api/leads/newsletter', $newsletterHandler);
    $router->post('/api/leads/newsletter/', $newsletterHandler);
});
