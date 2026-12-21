<?php
declare(strict_types=1);

namespace LightPress\Plugin\ApiPublisher;

/**
 * Parser de Markdown Semântico Leve (Zero-Dependency)
 * 
 * Converte Markdown jornalístico gerado por automações/IA (n8n, feeds) para HTML semântico limpo.
 * Segue a regra do LightPress: converte '#' e '##' para <h2> (pois o H1 da página é reservado ao título).
 * O resultado é posteriormente submetido ao BlockCompiler::sanitizeHtml() e BlockCompiler::htmlToBlocks().
 */
final class MarkdownParser
{
    /**
     * Converte texto Markdown para HTML semântico.
     */
    public static function parse(string $markdown): string
    {
        $text = trim($markdown);
        if ($text === '') {
            return '';
        }

        // Normalizar quebras de linha para Unix (\n)
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // 0. Extrair blocos de código cercados (```lang ... ```) ANTES de dividir por parágrafos
        // para preservar linhas em branco internas e impedir que regras inline corrompam o código.
        $codeBlockPlaceholders = [];
        $text = preg_replace_callback(
            '/^```([a-zA-Z0-9_+-]*)[ \t]*\n(.*?)\n```[ \t]*$/ms',
            static function (array $m) use (&$codeBlockPlaceholders): string {
                $lang = strtolower(trim($m[1]));
                $code = htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $classAttr = $lang !== '' ? ' class="language-' . $lang . '"' : '';
                $token = '%%LP_FENCED_CODE_' . count($codeBlockPlaceholders) . '%%';
                $codeBlockPlaceholders[$token] = "<pre><code{$classAttr}>{$code}</code></pre>";
                return "\n\n{$token}\n\n";
            },
            $text
        ) ?? $text;

        // Separar em blocos por linhas em branco consecutivas
        $rawBlocks = preg_split('/\n{2,}/', $text);
        if (!is_array($rawBlocks)) {
            $rawBlocks = [$text];
        }

        $htmlBlocks = [];

        foreach ($rawBlocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            // 0b. Restaurar bloco de código cercado intacto
            if (isset($codeBlockPlaceholders[$block])) {
                $htmlBlocks[] = $codeBlockPlaceholders[$block];
                continue;
            }

            // 1. Linha horizontal (--- ou ***)
            if (preg_match('/^(\-{3,}|\*{3,})$/', $block)) {
                $htmlBlocks[] = '<hr>';
                continue;
            }

            // 2. Cabeçalhos (# e ## -> h2, ### -> h3, #### -> h4)
            if (preg_match('/^(#{1,4})\s+(.+)$/m', $block, $matches)) {
                $level = strlen($matches[1]);
                $headingTag = match ($level) {
                    1, 2 => 'h2', // # e ## normalizados para h2 conforme regra editorial
                    3 => 'h3',
                    default => 'h4',
                };
                $headingContent = self::parseInline(trim($matches[2]));
                $htmlBlocks[] = "<{$headingTag}>{$headingContent}</{$headingTag}>";
                continue;
            }

            // 3. Citação (Blockquote: linhas começando com '>')
            if (str_starts_with($block, '>')) {
                $quoteLines = [];
                $lines = explode("\n", $block);
                foreach ($lines as $line) {
                    $quoteLines[] = trim(preg_replace('/^>\s?/', '', $line) ?? $line);
                }
                $quoteContent = self::parseInline(implode(' ', $quoteLines));
                $htmlBlocks[] = "<blockquote><p>{$quoteContent}</p></blockquote>";
                continue;
            }

            // 4. Lista Não Ordenada (* ou -)
            if (preg_match('/^[\*\-]\s+/m', $block)) {
                $items = [];
                $lines = explode("\n", $block);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (preg_match('/^[\*\-]\s+(.+)$/', $line, $liMatch)) {
                        $items[] = '<li>' . self::parseInline(trim($liMatch[1])) . '</li>';
                    }
                }
                if (!empty($items)) {
                    $htmlBlocks[] = '<ul>' . implode('', $items) . '</ul>';
                    continue;
                }
            }

            // 5. Lista Ordenada (1., 2., etc.)
            if (preg_match('/^\d+\.\s+/m', $block)) {
                $items = [];
                $lines = explode("\n", $block);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (preg_match('/^\d+\.\s+(.+)$/', $line, $liMatch)) {
                        $items[] = '<li>' . self::parseInline(trim($liMatch[1])) . '</li>';
                    }
                }
                if (!empty($items)) {
                    $htmlBlocks[] = '<ol>' . implode('', $items) . '</ol>';
                    continue;
                }
            }

            // 6. Tabela Markdown (GFM: cabeçalho + separador |---|)
            $tableHtml = self::parseTableBlock($block);
            if ($tableHtml !== null) {
                $htmlBlocks[] = $tableHtml;
                continue;
            }

            // 7. Parágrafo padrão
            // Se houver quebras de linha simples internas dentro do parágrafo, transforma em espaço ou <br>
            $lines = explode("\n", $block);
            $paragraphContent = self::parseInline(implode(' ', array_map('trim', $lines)));
            $htmlBlocks[] = "<p>{$paragraphContent}</p>";
        }

        return implode("\n", $htmlBlocks);
    }

    /**
     * Converte um bloco de tabela Markdown GFM em HTML semântico (<table>, <thead>, <tbody>).
     * Retorna null caso o bloco não seja uma tabela válida.
     */
    private static function parseTableBlock(string $block): ?string
    {
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $block)),
            static fn(string $line): bool => $line !== ''
        ));

        if (count($lines) < 2) {
            return null;
        }

        $headerLine = $lines[0];
        $separatorLine = $lines[1];

        if (!str_contains($headerLine, '|')) {
            return null;
        }

        // Valida linha separadora GFM (ex: | --- | :---: | ---: | ou --- | ---)
        if (!preg_match('/^\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)+\|?$/', $separatorLine)) {
            return null;
        }

        $splitRow = static function (string $row): array {
            $trimmed = trim($row);
            if (str_starts_with($trimmed, '|')) {
                $trimmed = substr($trimmed, 1);
            }
            if (str_ends_with($trimmed, '|') && !str_ends_with($trimmed, '\|')) {
                $trimmed = substr($trimmed, 0, -1);
            }
            $cells = preg_split('/(?<!\\\\)\|/', $trimmed);
            if (!is_array($cells)) {
                return [];
            }
            return array_map(
                static fn(string $cell): string => str_replace('\|', '|', trim($cell)),
                $cells
            );
        };

        $headers = $splitRow($headerLine);
        if (empty($headers)) {
            return null;
        }

        $colCount = count($headers);
        $theadCells = [];
        foreach ($headers as $cell) {
            $theadCells[] = '<th scope="col">' . self::parseInline($cell) . '</th>';
        }

        $tbodyRows = [];
        for ($i = 2; $i < count($lines); $i++) {
            $rowCells = $splitRow($lines[$i]);
            if (empty($rowCells)) {
                continue;
            }
            $tdHtml = [];
            for ($c = 0; $c < $colCount; $c++) {
                $value = $rowCells[$c] ?? '';
                $tdHtml[] = '<td>' . self::parseInline($value) . '</td>';
            }
            $tbodyRows[] = '<tr>' . implode('', $tdHtml) . '</tr>';
        }

        $html = '<table><thead><tr>' . implode('', $theadCells) . '</tr></thead>';
        if (!empty($tbodyRows)) {
            $html .= '<tbody>' . implode('', $tbodyRows) . '</tbody>';
        }
        $html .= '</table>';

        return $html;
    }

    /**
     * Processa elementos inline: código inline (`...`), links, negrito e itálico.
     * Código inline é isolado via placeholders ANTES das regras de ênfase para impedir
     * que underscores em identificadores (ex.: `disable_spend_logs`) virem <em>.
     */
    public static function parseInline(string $text): string
    {
        $codePlaceholders = [];
        $linkPlaceholders = [];

        // 1. Código inline (`...`) — sempre processado ANTES de links, negrito e itálico
        $text = preg_replace_callback('/`([^`\n]+)`/', static function (array $m) use (&$codePlaceholders): string {
            $escaped = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $token = '%%LP_INLINE_CODE_' . count($codePlaceholders) . '%%';
            $codePlaceholders[$token] = "<code>{$escaped}</code>";
            return $token;
        }, $text) ?? $text;

        // 2. Links: [texto](url) — protegidos em placeholder para que URLs com '_' ou '*' não sofram ênfase
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', static function (array $m) use (&$linkPlaceholders): string {
            $linkText = self::parseEmphasis($m[1]);
            $url = trim($m[2]);
            // Sanitização básica de esquema de URL no inline (http, https ou relativo)
            if (!preg_match('/^(https?:\/\/|\/|#)/i', $url)) {
                $url = 'https://' . $url;
            }
            $cleanUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $token = '%%LP_INLINE_LINK_' . count($linkPlaceholders) . '%%';
            $linkPlaceholders[$token] = "<a href=\"{$cleanUrl}\">{$linkText}</a>";
            return $token;
        }, $text) ?? $text;

        // 3. Negrito e Itálico
        $text = self::parseEmphasis($text);

        // 4. Restaurar links e código inline
        if (!empty($linkPlaceholders)) {
            $text = strtr($text, $linkPlaceholders);
        }
        if (!empty($codePlaceholders)) {
            $text = strtr($text, $codePlaceholders);
        }

        return $text;
    }

    /**
     * Aplica regras de negrito (** / __) e itálico (* / _) respeitando fronteiras de palavra
     * para underscores, evitando corromper identificadores snake_case (ex.: proxy_admin, custom_code).
     */
    private static function parseEmphasis(string $text): string
    {
        // Negrito: **texto** ou __texto__
        $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<![\p{L}\p{N}_])__(?=\S)(.+?)(?<=\S)__(?![\p{L}\p{N}_])/su', '<strong>$1</strong>', $text) ?? $text;

        // Itálico: *texto* ou _texto_ (sem cruzar identificadores alfanuméricos com underscore)
        $text = preg_replace('/(?<!\*)\*(?!\*)(?=\S)(.+?)(?<=\S)(?<!\*)\*(?!\*)/s', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/(?<![\p{L}\p{N}_])_(?!_)(?=\S)(.+?)(?<=\S)(?<!_)_(?![\p{L}\p{N}_])/su', '<em>$1</em>', $text) ?? $text;

        return $text;
    }
}
