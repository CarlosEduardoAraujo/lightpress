<?php
declare(strict_types=1);

namespace LightPress\Plugin\GoogleIndexing;

use LightPress\Core\Database;
use Throwable;

/**
 * Repositório de logs e controle de cota diária do Google Indexing API.
 * Compatível com MySQL/MariaDB e SQLite.
 */
final class GoogleIndexingRepository
{
    public const DEFAULT_RETENTION_DAYS = 30;
    public const DEFAULT_MAX_ROWS = 1000;

    private static bool $schemaChecked = false;

    /**
     * Reseta a flag estática de verificação de schema (útil para testes unitários).
     */
    public static function resetSchemaCheck(): void
    {
        self::$schemaChecked = false;
    }

    /**
     * Garante a criação idempotente da tabela `plugin_google_indexing_logs`.
     */
    public static function ensureTableSchema(bool $force = false): void
    {
        if (self::$schemaChecked && !$force) {
            return;
        }

        $driver = Database::getDriver();
        $pdo = Database::getConnection();

        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS plugin_google_indexing_logs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    url TEXT NOT NULL,
                    action_type TEXT NOT NULL,
                    source TEXT NOT NULL DEFAULT 'auto',
                    http_status INTEGER NOT NULL DEFAULT 0,
                    is_success INTEGER NOT NULL DEFAULT 0,
                    error_message TEXT NULL,
                    notify_time TEXT NULL,
                    created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pgi_created ON plugin_google_indexing_logs (created_at DESC)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pgi_created_status ON plugin_google_indexing_logs (created_at, http_status)");
        } else {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `plugin_google_indexing_logs` (
                    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `url` VARCHAR(512) NOT NULL,
                    `action_type` VARCHAR(20) NOT NULL,
                    `source` VARCHAR(20) NOT NULL DEFAULT 'auto',
                    `http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                    `is_success` TINYINT(1) NOT NULL DEFAULT 0,
                    `error_message` TEXT NULL,
                    `notify_time` VARCHAR(40) NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_pgi_created` (`created_at` DESC),
                    INDEX `idx_pgi_created_status` (`created_at`, `http_status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        self::$schemaChecked = true;
    }

    /**
     * Registra um lote de resultados de notificação no histórico.
     *
     * @param list<array{
     *   url: string,
     *   action_type: string,
     *   source: string,
     *   http_status: int,
     *   is_success: bool,
     *   error_message?: ?string,
     *   notify_time?: ?string,
     *   created_at?: ?string
     * }> $entries
     */
    public static function recordEntries(array $entries, bool $autoPrune = true): void
    {
        if (empty($entries)) {
            return;
        }

        try {
            self::ensureTableSchema();
            $defaultCreatedAt = gmdate('Y-m-d H:i:s');

            foreach ($entries as $entry) {
                $url = mb_substr(trim($entry['url']), 0, 512, 'UTF-8');
                $actionType = mb_substr(trim($entry['action_type']), 0, 20, 'UTF-8');
                $source = mb_substr(trim($entry['source']), 0, 20, 'UTF-8');
                $httpStatus = max(0, min(65535, (int)$entry['http_status']));
                $isSuccess = !empty($entry['is_success']) ? 1 : 0;

                $rawErr = isset($entry['error_message']) ? trim((string)$entry['error_message']) : '';
                $errorMessage = $rawErr !== '' ? mb_substr($rawErr, 0, 1000, 'UTF-8') : null;

                $rawNotify = isset($entry['notify_time']) ? trim((string)$entry['notify_time']) : '';
                $notifyTime = $rawNotify !== '' ? mb_substr($rawNotify, 0, 40, 'UTF-8') : null;

                $createdAt = !empty($entry['created_at']) ? (string)$entry['created_at'] : $defaultCreatedAt;

                Database::query(
                    "INSERT INTO plugin_google_indexing_logs
                        (url, action_type, source, http_status, is_success, error_message, notify_time, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$url, $actionType, $source, $httpStatus, $isSuccess, $errorMessage, $notifyTime, $createdAt]
                );
            }

            if ($autoPrune) {
                self::pruneLogs();
            }
        } catch (Throwable $e) {
            error_log('[GoogleIndexing] Falha ao gravar histórico no banco: ' . $e->getMessage());
        }
    }

    /**
     * Conta quantas requisições efetivas à API de publicação foram consumidas no dia UTC especificado.
     */
    public static function countConsumedToday(?string $utcDate = null): int
    {
        try {
            self::ensureTableSchema();
            $date = $utcDate ?? gmdate('Y-m-d');
            $start = $date . ' 00:00:00';
            $end = $date . ' 23:59:59';

            return (int)Database::fetchValue(
                "SELECT COUNT(*) FROM plugin_google_indexing_logs
                 WHERE created_at >= ? AND created_at <= ? AND http_status > 0 AND http_status != 429",
                [$start, $end]
            );
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Retorna estatísticas consolidadas do dia UTC atual.
     *
     * @return array{consumed: int, total: int, success: int, failed: int, quota_exceeded: bool}
     */
    public static function getTodayStats(?string $utcDate = null): array
    {
        try {
            self::ensureTableSchema();
            $date = $utcDate ?? gmdate('Y-m-d');
            $start = $date . ' 00:00:00';
            $end = $date . ' 23:59:59';

            $row = Database::fetchOne(
                "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN http_status > 0 AND http_status != 429 THEN 1 ELSE 0 END) AS consumed,
                    SUM(CASE WHEN is_success = 1 THEN 1 ELSE 0 END) AS success_cnt,
                    SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) AS failed_cnt,
                    SUM(CASE WHEN http_status = 429 THEN 1 ELSE 0 END) AS quota_429_cnt
                 FROM plugin_google_indexing_logs
                 WHERE created_at >= ? AND created_at <= ?",
                [$start, $end]
            );

            return [
                'consumed' => (int)($row['consumed'] ?? 0),
                'total' => (int)($row['total'] ?? 0),
                'success' => (int)($row['success_cnt'] ?? 0),
                'failed' => (int)($row['failed_cnt'] ?? 0),
                'quota_exceeded' => ((int)($row['quota_429_cnt'] ?? 0)) > 0,
            ];
        } catch (Throwable) {
            return [
                'consumed' => 0,
                'total' => 0,
                'success' => 0,
                'failed' => 0,
                'quota_exceeded' => false,
            ];
        }
    }

    /**
     * Lista os registros mais recentes do histórico de envios.
     *
     * @return list<array<string, mixed>>
     */
    public static function getRecentLogs(int $limit = 50): array
    {
        $safeLimit = max(1, min(200, $limit));
        try {
            self::ensureTableSchema();
            $rows = Database::fetchAll(
                "SELECT id, url, action_type, source, http_status, is_success, error_message, notify_time, created_at
                 FROM plugin_google_indexing_logs
                 ORDER BY id DESC
                 LIMIT {$safeLimit}"
            );
            return array_values($rows);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Remove registros mais antigos que $retentionDays e mantém no máximo $maxRows registros recentes.
     */
    public static function pruneLogs(
        int $retentionDays = self::DEFAULT_RETENTION_DAYS,
        int $maxRows = self::DEFAULT_MAX_ROWS
    ): void {
        try {
            self::ensureTableSchema();

            if ($retentionDays > 0) {
                $cutoff = gmdate('Y-m-d H:i:s', time() - ($retentionDays * 86400));
                Database::query(
                    "DELETE FROM plugin_google_indexing_logs WHERE created_at < ?",
                    [$cutoff]
                );
            }

            if ($maxRows > 0) {
                $offset = $maxRows - 1;
                $cutoffId = Database::fetchValue(
                    "SELECT id FROM plugin_google_indexing_logs ORDER BY id DESC LIMIT 1 OFFSET {$offset}"
                );
                if ($cutoffId !== null && $cutoffId !== false && (int)$cutoffId > 0) {
                    Database::query(
                        "DELETE FROM plugin_google_indexing_logs WHERE id < ?",
                        [(int)$cutoffId]
                    );
                }
            }
        } catch (Throwable $e) {
            error_log('[GoogleIndexing] Falha ao podar histórico: ' . $e->getMessage());
        }
    }

    /**
     * Limpa todo o histórico registrado na tabela de logs.
     */
    public static function clearLogs(): void
    {
        try {
            self::ensureTableSchema();
            Database::query("DELETE FROM plugin_google_indexing_logs");
        } catch (Throwable $e) {
            error_log('[GoogleIndexing] Falha ao limpar histórico: ' . $e->getMessage());
        }
    }
}
