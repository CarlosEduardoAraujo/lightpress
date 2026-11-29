<?php
declare(strict_types=1);

namespace LightPress\Plugin\ContatosNewsletter;

use LightPress\Core\Database;
use LightPress\Core\Security;
use RuntimeException;

/**
 * Serviço central de captura e gestão de Contatos e Newsletter.
 * Compatível com MySQL/MariaDB e SQLite.
 */
final class LeadsService
{
    private static bool $schemaChecked = false;

    /**
     * Garante a criação idempotente das tabelas `contatos` e `newsletter`.
     */
    public static function ensureTablesSchema(bool $force = false): void
    {
        if (self::$schemaChecked && !$force) {
            return;
        }

        $driver = Database::getDriver();
        $pdo = Database::getConnection();

        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS contatos (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    nome TEXT NOT NULL,
                    empresa TEXT NOT NULL DEFAULT '',
                    telefone TEXT NOT NULL DEFAULT '',
                    email TEXT NOT NULL DEFAULT '',
                    servico TEXT NOT NULL DEFAULT '',
                    mensagem TEXT NOT NULL,
                    aceite_novidades INTEGER NOT NULL DEFAULT 1,
                    respondida INTEGER NOT NULL DEFAULT 0,
                    horario_resposta TEXT NULL,
                    anotacoes TEXT NULL,
                    created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_contatos_created ON contatos (created_at DESC)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_contatos_respondida ON contatos (respondida, created_at DESC)");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS newsletter (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    email TEXT NOT NULL UNIQUE,
                    origem TEXT NOT NULL DEFAULT '',
                    status TEXT NOT NULL DEFAULT 'active',
                    created_at TEXT NOT NULL DEFAULT (DATETIME('now'))
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_newsletter_created ON newsletter (created_at DESC)");
        } else {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `contatos` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `nome` VARCHAR(255) NOT NULL,
                    `empresa` VARCHAR(255) NOT NULL DEFAULT '',
                    `telefone` VARCHAR(50) NOT NULL DEFAULT '',
                    `email` VARCHAR(255) NOT NULL DEFAULT '',
                    `servico` VARCHAR(150) NOT NULL DEFAULT '',
                    `mensagem` TEXT NOT NULL,
                    `aceite_novidades` TINYINT(1) NOT NULL DEFAULT 1,
                    `respondida` TINYINT(1) NOT NULL DEFAULT 0,
                    `horario_resposta` TIME NULL,
                    `anotacoes` TEXT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_contatos_created` (`created_at` DESC),
                    INDEX `idx_contatos_respondida` (`respondida`, `created_at` DESC)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `newsletter` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `email` VARCHAR(255) NOT NULL UNIQUE,
                    `origem` VARCHAR(100) NOT NULL DEFAULT '',
                    `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_newsletter_created` (`created_at` DESC)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        self::$schemaChecked = true;
    }

    /**
     * Processa e valida um envio de formulário de contato ou diagnóstico.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, message: string}
     */
    public static function submitContact(array $input, ?string $clientIp = null, bool $bypassRateLimit = false): array
    {
        self::ensureTablesSchema();

        $ip = $clientIp ?? Security::getClientIp();
        if (!$bypassRateLimit && Security::checkLoginRateLimit($ip, 10, 60, 'leads_contact') !== null) {
            throw new RuntimeException('Muitas solicitações em pouco tempo. Aguarde um minuto e tente novamente.', 429);
        }

        // Anti-spam 1: Honeypot
        $honeypotA = trim((string)($input['website'] ?? ''));
        $honeypotB = trim((string)($input['empresa_extra'] ?? ''));
        if ($honeypotA !== '' || $honeypotB !== '') {
            throw new RuntimeException('Spam detectado.', 400);
        }

        // Anti-spam 2: Tempo mínimo de preenchimento (3 segundos)
        $rawLoadTime = $input['form_load_time'] ?? $input['bot_form_load_time'] ?? $input['cwv_form_load_time'] ?? $input['stl_form_load_time'] ?? null;
        if ($rawLoadTime === null || !is_numeric((string)$rawLoadTime)) {
            throw new RuntimeException('Validação temporal ausente. Recarregue a página e tente novamente.', 400);
        }
        $loadTime = (int)$rawLoadTime;
        $now = time();
        if ($loadTime > ($now + 60) || ($now - $loadTime) < 3) {
            throw new RuntimeException('Por favor, aguarde alguns segundos antes de enviar.', 400);
        }

        $nome = self::cleanText($input['nome'] ?? '', 255);
        $empresa = self::cleanText($input['empresa'] ?? ($input['empresa_ou_canal'] ?? ($input['empresa_ou_projeto'] ?? ($input['site_url'] ?? ''))), 255);
        $telefone = self::cleanText($input['telefone'] ?? '', 50);
        $email = trim((string)($input['email'] ?? ''));
        $contato = self::cleanText($input['contato'] ?? '', 255);
        $servico = self::cleanText($input['servico'] ?? '', 150);
        $mensagem = self::cleanMultilineText($input['mensagem'] ?? '', 10000);
        $objetivo = self::cleanText($input['objetivo'] ?? '', 500);
        $aceite = !empty($input['aceite_novidades']) ? 1 : 0;

        // Suporte a formulários que usam campo único "contato" (WhatsApp ou E-mail)
        if ($contato !== '') {
            if (filter_var($contato, FILTER_VALIDATE_EMAIL)) {
                if ($email === '') {
                    $email = $contato;
                }
            } elseif ($telefone === '') {
                $telefone = mb_substr($contato, 0, 50, 'UTF-8');
            }
        }

        if ($nome === '') {
            throw new RuntimeException('Por favor, informe seu nome.', 422);
        }

        if ($email === '' && $telefone === '') {
            throw new RuntimeException('Por favor, informe um e-mail ou telefone/WhatsApp válido para retorno.', 422);
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Por favor, informe um endereço de e-mail válido.', 422);
        }

        if ($mensagem === '') {
            // Formulários de diagnóstico constroem o corpo da mensagem se vier apenas objetivo/empresa
            if ($contato !== '' || $empresa !== '' || $objetivo !== '') {
                $parts = [];
                if ($servico !== '') {
                    $parts[] = "Solicitação: {$servico}";
                }
                if ($empresa !== '') {
                    $parts[] = "Projeto / Site / Empresa: {$empresa}";
                }
                if ($contato !== '') {
                    $parts[] = "Contato informado: {$contato}";
                }
                if ($objetivo !== '') {
                    $parts[] = "Objetivo / Desafio: {$objetivo}";
                }
                $mensagem = implode("\n", $parts);
            } else {
                throw new RuntimeException('Por favor, escreva sua mensagem antes de enviar.', 422);
            }
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        Database::query(
            "INSERT INTO contatos (nome, empresa, telefone, email, servico, mensagem, aceite_novidades, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $nome,
                $empresa,
                $telefone,
                mb_substr($email, 0, 255, 'UTF-8'),
                $servico,
                $mensagem,
                $aceite,
                $nowUtc,
            ]
        );
        $newId = (int)Database::lastInsertId();

        if (!$bypassRateLimit) {
            Security::recordLoginFailure($ip, 10, 60, 'leads_contact');
        }

        return [
            'id' => $newId,
            'message' => 'Recebemos sua mensagem! Nossa equipe entrará em contato em breve.',
        ];
    }

    /**
     * Processa e persiste inscrição de Newsletter de forma idempotente.
     *
     * @param array<string, mixed> $input
     * @return array{subscribed: bool, already_exists: bool, message: string}
     */
    public static function subscribeNewsletter(array $input, ?string $clientIp = null, bool $bypassRateLimit = false): array
    {
        self::ensureTablesSchema();

        $ip = $clientIp ?? Security::getClientIp();
        if (!$bypassRateLimit && Security::checkLoginRateLimit($ip, 10, 60, 'leads_newsletter') !== null) {
            throw new RuntimeException('Muitas tentativas em pouco tempo. Aguarde um minuto e tente novamente.', 429);
        }

        // Anti-spam Honeypot
        $honeypot = trim((string)($input['website'] ?? ($input['hp_field'] ?? '')));
        if ($honeypot !== '') {
            throw new RuntimeException('Spam detectado.', 400);
        }

        $email = strtolower(trim((string)($input['email'] ?? '')));
        if ($email === '' || mb_strlen($email, 'UTF-8') > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Por favor, informe um e-mail válido.', 422);
        }

        $origem = self::cleanText($input['origem'] ?? 'site', 100);
        if ($origem === '') {
            $origem = 'site';
        }

        $existing = Database::fetchOne("SELECT id FROM newsletter WHERE email = ? LIMIT 1", [$email]);
        $alreadyExists = $existing !== null;

        if (!$alreadyExists) {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $sql = Database::getDriver() === 'sqlite'
                ? "INSERT OR IGNORE INTO newsletter (email, origem, status, created_at) VALUES (?, ?, 'active', ?)"
                : "INSERT IGNORE INTO newsletter (email, origem, status, created_at) VALUES (?, ?, 'active', ?)";
            Database::query($sql, [$email, $origem, $nowUtc]);
        }

        if (!$bypassRateLimit) {
            Security::recordLoginFailure($ip, 10, 60, 'leads_newsletter');
        }

        return [
            'subscribed' => true,
            'already_exists' => $alreadyExists,
            'message' => $alreadyExists
                ? 'Este e-mail já está inscrito em nossa newsletter!'
                : 'Inscrição confirmada! Você receberá nossas novidades por e-mail.',
        ];
    }

    /**
     * Neutraliza fórmulas em células CSV (CWE-1236).
     */
    public static function sanitizeCsvCell(string $value): string
    {
        $clean = str_replace(["\r", "\n"], ' ', $value);
        if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@', "\t"], true)) {
            return "'" . $clean;
        }
        return $clean;
    }

    /**
     * Reseta flag de schema em memória (usado na suíte de testes ao trocar conexão).
     */
    public static function resetCache(): void
    {
        self::$schemaChecked = false;
    }

    private static function cleanText(mixed $val, int $maxLen): string
    {
        if (!is_string($val)) {
            return '';
        }
        $clean = trim(strip_tags($val));
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }

    private static function cleanMultilineText(mixed $val, int $maxLen): string
    {
        if (!is_string($val)) {
            return '';
        }
        $clean = trim(strip_tags($val));
        $clean = str_replace("\r\n", "\n", $clean);
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
}
