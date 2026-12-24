<?php
declare(strict_types=1);

/**
 * Plugin Name: IndexNow Nativo
 * Description: Notificação instantânea em lote para Bing, Yandex, DuckDuckGo e buscadores compatíveis via protocolo IndexNow.
 * Version: 1.0.0
 * Author: LightPress
 */

use LightPress\Core\Hook;
use LightPress\Core\PluginManager;
use LightPress\Core\Router;
use LightPress\Core\Settings;
use LightPress\Plugin\IndexNow\IndexNowService;

require_once __DIR__ . '/src/IndexNowService.php';

PluginManager::registerActivationHook('indexnow', static function (): void {
    $key = IndexNowService::getKey();
    if (!IndexNowService::isValidKey($key)) {
        $key = IndexNowService::generateKey();
        Settings::set('indexnow_key', $key);
    }
    if (Settings::get('indexnow_enabled', '') === '') {
        Settings::set('indexnow_enabled', '1');
    }
    IndexNowService::purgeKeyCache($key);
});

Hook::addAction('register_routes', static function (Router $router): void {
    if (!IndexNowService::isEnabled()) {
        return;
    }

    $key = IndexNowService::getKey();
    if (!IndexNowService::isValidKey($key)) {
        return;
    }

    $router->get('/' . $key . '.txt', static function () use ($key): void {
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Accel-Expires: 3600');
            header('Cache-Control: public, max-age=3600');
        }
        echo $key;
    });
});

Hook::addAction('post_published', static function (int $postId, array $data, ?array $current = null, bool $isFirstPublish = true): void {
    IndexNowService::enqueuePostPublished($data, $current);
}, 20);

Hook::addAction('post_unpublished', static function (int $postId, array $current, ?array $data = null): void {
    IndexNowService::enqueuePostUnpublished($current);
}, 20);

Hook::addAction('post_deleted', static function (int $postId, array $targetPost): void {
    IndexNowService::enqueuePostDeleted($targetPost);
}, 20);

Hook::addAction('page_published', static function (int $pageId, array $data, ?array $current = null, bool $isFirstPublish = true): void {
    IndexNowService::enqueuePostPublished($data, $current);
}, 20);

Hook::addAction('page_unpublished', static function (int $pageId, array $current, ?array $data = null): void {
    IndexNowService::enqueuePostUnpublished($current);
}, 20);

Hook::addAction('page_deleted', static function (int $pageId, array $targetPage): void {
    IndexNowService::enqueuePostDeleted($targetPage);
}, 20);
