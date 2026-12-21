#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * LightPress CLI — Auditoria Somente-Leitura do Acervo Histórico (Crawl Budget & Poda Segura)
 *
 * Uso:
 *   php bin/audit-archive-prune.php
 *   php bin/audit-archive-prune.php --export-csv=storage/logs/thin-archive.csv --before-year=2023 --max-words=250
 *
 * Este script executa exclusivamente consultas SELECT (nunca altera ou exclui dados).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Acesso negado: execute este script exclusivamente via CLI.\n");
}

$config = require dirname(__DIR__) . '/core/bootstrap.php';

use LightPress\Core\Database;

// Parse de argumentos CLI simples
$exportCsv = null;
$beforeYear = 2023;
$maxWords = 250;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--export-csv=')) {
        $exportCsv = trim(substr($arg, strlen('--export-csv=')));
    } elseif (str_starts_with($arg, '--before-year=')) {
        $beforeYear = max(2000, min((int)date('Y'), (int)substr($arg, strlen('--before-year='))));
    } elseif (str_starts_with($arg, '--max-words=')) {
        $maxWords = max(50, min(2000, (int)substr($arg, strlen('--max-words='))));
    }
}

$nowUtc = gmdate('Y-m-d H:i:s');
$totalPublished = (int)Database::fetchValue(
    "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?",
    [$nowUtc]
);

echo "========================================================================\n";
echo " LightPress — Auditoria Somente-Leitura do Acervo (" . gmdate('Y-m-d H:i:s') . " UTC)\n";
echo "========================================================================\n";
echo sprintf("Total de artigos publicados: %s\n\n", number_format($totalPublished, 0, ',', '.'));

// 1. Simulação do Sitemap Curado (12, 24, 36, 60 meses)
echo "--- 1. Simulacao de Sitemap Curado (published_at OU updated_at na janela) ---\n";
foreach ([12, 24, 36, 60] as $months) {
    $cutoffUtc = gmdate('Y-m-d H:i:s', (int)strtotime("-{$months} months"));
    $count = (int)Database::fetchValue(
        "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ? AND (published_at >= ? OR updated_at >= ?)",
        [$nowUtc, $cutoffUtc, $cutoffUtc]
    );
    $pct = $totalPublished > 0 ? ($count / $totalPublished * 100.0) : 0.0;
    $parts = max(1, (int)ceil($count / 5000));
    echo sprintf(
        "  Janela %2d meses (desde %s): %7s URLs (%5.1f%%) -> %d arquivo(s) sitemap-posts\n",
        $months,
        substr($cutoffUtc, 0, 10),
        number_format($count, 0, ',', '.'),
        $pct,
        $parts
    );
}
echo "\n";

// 2. Distribuição por Ano (compatível com MySQL/MariaDB e SQLite via SUBSTR)
echo "--- 2. Distribuicao por Ano (Publicados / Sem Imagem / HTML < 1.6KB ~ thin) ---\n";
echo sprintf("  %-6s | %9s | %10s | %12s\n", 'Ano', 'Posts', 'Sem Imagem', 'HTML < 1.6KB');
echo "  -------+-----------+------------+-------------\n";

$yearRows = Database::fetchAll(
    "SELECT SUBSTR(published_at, 1, 4) AS pub_year,
            COUNT(*) AS total,
            SUM(CASE WHEN featured_image IS NULL OR featured_image = '' THEN 1 ELSE 0 END) AS no_img,
            SUM(CASE WHEN LENGTH(content_html) < 1600 THEN 1 ELSE 0 END) AS thin_approx
     FROM posts
     WHERE status = 'published' AND published_at <= ?
     GROUP BY SUBSTR(published_at, 1, 4)
     ORDER BY pub_year DESC",
    [$nowUtc]
);

foreach ($yearRows as $r) {
    echo sprintf(
        "  %-6s | %9s | %10s | %12s\n",
        (string)($r['pub_year'] ?? '????'),
        number_format((int)$r['total'], 0, ',', '.'),
        number_format((int)$r['no_img'], 0, ',', '.'),
        number_format((int)$r['thin_approx'], 0, ',', '.')
    );
}
echo "\n";

// 3. Top 20 Categorias (Volume Total vs Últimos 24 Meses)
$cutoff24 = gmdate('Y-m-d H:i:s', (int)strtotime('-24 months'));
echo "--- 3. Top 20 Categorias (Total Historico vs Ultimos 24 Meses) ---\n";
echo sprintf("  %-26s | %9s | %11s\n", 'Categoria (slug)', 'Total', 'Ultimos 24m');
echo "  ---------------------------+-----------+------------\n";

$catRows = Database::fetchAll(
    "SELECT category,
            COUNT(*) AS total,
            SUM(CASE WHEN published_at >= ? OR updated_at >= ? THEN 1 ELSE 0 END) AS recent_24m
     FROM posts
     WHERE status = 'published' AND published_at <= ?
     GROUP BY category
     ORDER BY total DESC
     LIMIT 20",
    [$cutoff24, $cutoff24, $nowUtc]
);

foreach ($catRows as $c) {
    echo sprintf(
        "  %-26s | %9s | %11s\n",
        (string)($c['category'] ?? 'geral'),
        number_format((int)$c['total'], 0, ',', '.'),
        number_format((int)$c['recent_24m'], 0, ',', '.')
    );
}
echo "\n";

// 4. Exportação opcional de candidatos a poda/noindex (em lotes de 500 linhas, baixa RAM)
if ($exportCsv !== null && $exportCsv !== '') {
    $targetPath = str_starts_with($exportCsv, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $exportCsv)
        ? $exportCsv
        : dirname(__DIR__) . '/' . ltrim($exportCsv, '/\\');

    $dir = dirname($targetPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = @fopen($targetPath, 'w');
    if ($fp === false) {
        fwrite(STDERR, "ERRO: Nao foi possivel abrir {$targetPath} para escrita.\n");
        exit(1);
    }

    fputcsv($fp, ['id', 'slug', 'category', 'published_at', 'updated_at', 'words', 'has_image', 'views']);
    $cutoffYearDate = sprintf('%04d-01-01 00:00:00', $beforeYear);
    $lastId = 0;
    $batchSize = 500;
    $exported = 0;

    while (true) {
        $batch = Database::fetchAll(
            "SELECT p.id, p.slug, p.category, p.published_at, p.updated_at, p.featured_image, p.content_html, COALESCE(ps.views, 0) AS views
             FROM posts p
             LEFT JOIN post_stats ps ON ps.post_id = p.id
             WHERE p.status = 'published'
               AND p.published_at < ?
               AND p.id > ?
             ORDER BY p.id ASC
             LIMIT ?",
            [$cutoffYearDate, $lastId, $batchSize]
        );

        if (empty($batch)) {
            break;
        }

        foreach ($batch as $row) {
            $lastId = (int)$row['id'];
            $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($row['content_html'] ?? ''))) ?? '');
            $words = $plain === '' ? 0 : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);
            if ($words <= $maxWords) {
                fputcsv($fp, [
                    $lastId,
                    (string)$row['slug'],
                    (string)$row['category'],
                    (string)$row['published_at'],
                    (string)$row['updated_at'],
                    $words,
                    !empty($row['featured_image']) ? '1' : '0',
                    (int)$row['views'],
                ]);
                $exported++;
            }
        }
    }

    fclose($fp);
    echo sprintf(
        "CSV exportado com sucesso: %s (%s artigos anteriores a %d com <= %d palavras)\n",
        $targetPath,
        number_format($exported, 0, ',', '.'),
        $beforeYear,
        $maxWords
    );
}
