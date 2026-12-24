<?php
declare(strict_types=1);

namespace LightPress\Plugin\AiCopilot;

use LightPress\Core\Settings;
use RuntimeException;

/**
 * Gerador Editorial de Pontos-Chave ("Em Resumo / O que você precisa saber") com IA.
 *
 * Produz exatamente 3 tópicos curtos, factuais e auto-contidos baseados estritamente no texto,
 * otimizados para Google AI Overviews, Discover, Featured Snippets e assistentes de voz (AEO/GEO).
 */
final class TakeawaysGenerator
{
    /**
     * Gera 3 bullets objetivos em português a partir do título e conteúdo do artigo.
     *
     * @return array{ok: bool, takeaways: list<string>}
     */
    public static function generate(string $title, string $contentText): array
    {
        $title = trim($title);
        $cleanBody = trim((string)preg_replace('/\s+/u', ' ', strip_tags($contentText)));

        if ($title === '' && mb_strlen($cleanBody) < 60) {
            throw new RuntimeException('Escreva ou cole o conteúdo da matéria antes de gerar o resumo com IA.', 400);
        }

        if (!AiClient::hasApiKey()) {
            throw new RuntimeException('Chave de API não configurada para o AI Copilot.', 400);
        }

        $excerpt = mb_substr($cleanBody, 0, 5000);
        $siteTitle = trim((string)Settings::get('site_title', 'LightPress'));
        $siteDesc = trim((string)Settings::get('site_description', ''));
        $siteContext = $siteDesc !== '' ? " para \"{$siteTitle}\" ({$siteDesc})" : " para \"{$siteTitle}\"";

        $systemPrompt = implode("\n", [
            "Você é um editor sênior especialista em AEO (AI Overviews / Featured Snippets) e GEO{$siteContext}.",
            'Sua tarefa é extrair exatamente 3 pontos-chave objetivos ("O que você precisa saber") baseados ESTRITAMENTE nos fatos presentes no artigo.',
            'Regras obrigatórias:',
            '1. Nunca invente números, datas, horários, preços ou fatos que não estejam no texto.',
            '2. Cada tópico deve ser uma frase curta, direta e auto-contida (máximo 150 caracteres cada).',
            '3. Priorize o fato principal, dados numéricos/datas concretas e o impacto prático para o leitor.',
            '4. Retorne EXCLUSIVAMENTE JSON válido no formato: {"takeaways": ["...", "...", "..."]}.',
        ]);

        $userPrompt = "TÍTULO:\n{$title}\n\nTEXTO:\n{$excerpt}";

        $raw = AiClient::chatJson($systemPrompt, $userPrompt, null, null, 'takeaways');
        $rawList = $raw['takeaways'] ?? [];
        if (!is_array($rawList)) {
            $rawList = [];
        }

        $takeaways = [];
        foreach ($rawList as $item) {
            if (!is_string($item)) {
                continue;
            }
            $clean = trim((string)preg_replace('/\s+/u', ' ', strip_tags($item)));
            $clean = ltrim($clean, "-*• \t");
            if ($clean !== '') {
                $takeaways[] = mb_substr($clean, 0, 180);
            }
            if (count($takeaways) >= 3) {
                break;
            }
        }

        if (empty($takeaways)) {
            throw new RuntimeException('A IA não retornou pontos-chave válidos para este texto.', 502);
        }

        return [
            'ok' => true,
            'takeaways' => $takeaways,
        ];
    }
}
