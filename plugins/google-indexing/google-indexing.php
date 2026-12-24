<?php
declare(strict_types=1);

/**
 * Plugin Name: Google Indexing API
 * Description: Notificação automática e em lote para a Google Web Search Indexing API v3 via OAuth2 Service Account.
 * Version: 1.0.0
 * Author: LightPress
 */

use LightPress\Core\Hook;
use LightPress\Core\PluginManager;
use LightPress\Core\Settings;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingRepository;
use LightPress\Plugin\GoogleIndexing\GoogleIndexingService;

require_once __DIR__ . '/src/GoogleAuthClient.php';
require_once __DIR__ . '/src/GoogleIndexingRepository.php';
require_once __DIR__ . '/src/GoogleIndexingService.php';

PluginManager::registerActivationHook('google-indexing', static function (): void {
    GoogleIndexingRepository::ensureTableSchema(true);

    $defaults = [
        'google_indexing_enabled' => '0',
        'google_indexing_notify_publish' => '1',
        'google_indexing_notify_update' => '1',
        'google_indexing_notify_delete' => '1',
        'google_indexing_daily_limit' => '200',
    ];

    foreach ($defaults as $key => $defaultVal) {
        if (Settings::get($key, '') === '') {
            Settings::set($key, $defaultVal);
        }
    }
});

Hook::addAction('post_published', static function (int $postId, array $data, ?array $current = null, bool $isFirstPublish = true): void {
    GoogleIndexingService::enqueuePostPublished($data, $current, $isFirstPublish);
}, 20);

Hook::addAction('post_unpublished', static function (int $postId, array $current, ?array $data = null): void {
    GoogleIndexingService::enqueuePostUnpublished($current);
}, 20);

Hook::addAction('post_deleted', static function (int $postId, array $targetPost): void {
    GoogleIndexingService::enqueuePostDeleted($targetPost);
}, 20);

Hook::addAction('page_published', static function (int $pageId, array $data, ?array $current = null, bool $isFirstPublish = true): void {
    GoogleIndexingService::enqueuePostPublished($data, $current, $isFirstPublish);
}, 20);

Hook::addAction('page_unpublished', static function (int $pageId, array $current, ?array $data = null): void {
    GoogleIndexingService::enqueuePostUnpublished($current);
}, 20);

Hook::addAction('page_deleted', static function (int $pageId, array $targetPage): void {
    GoogleIndexingService::enqueuePostDeleted($targetPage);
}, 20);
