<?php
declare(strict_types=1);

namespace LightPress\Plugin\AiCopilot;

use RuntimeException;

/**
 * Gerador Editorial de Perguntas e Respostas (FAQ de Serviço) com IA.
 *
 * Produz exatamente 3 pares objetivos baseados estritamente no texto da matéria,
 * otimizados para Google AI Overviews e box "As pessoas também perguntam".
 */
final class FaqGenerator
{
    /**
     * Gera 3 FAQs objetivas em português a partir do título e conteúdo da notícia.
     *
     * @return array{ok: bool, faqs: list<array{question: string, answer: string}>}
     */
    public static function generate(string $title, string $contentText): array
    {
        $title = trim($title);
        $cleanBody = trim((string)preg_replace('/\s+/u', ' ', strip_tags($contentText)));

        if ($title === '' && mb_strlen($cleanBody) < 60) {
            throw new RuntimeException('Escreva ou cole o conteúdo da matéria antes de gerar FAQs com IA.', 400);
        }

        if (!AiClient::hasApiKey()) {
            throw new RuntimeException('Chave de API não configurada para o AI Copilot.', 400);
        }

        $excerpt = mb_substr($cleanBody, 0, 5000);

        $systemPrompt = implode("\n", [
            'Você é um editor sênior de SEO para portais de notícias no Google Search e Google Discover.',
            'Sua tarefa é extrair exatamente 3 perguntas e respostas objetivas de serviço (FAQ) baseadas ESTRITAMENTE nos fatos presentes no artigo.',
            'Regras obrigatórias:',
            '1. Nunca invente horários, datas, preços ou fatos que não estejam no texto.',
            '2. Perguntas curtas e diretas como um leitor buscaria no Google (ex: "Quando acontece...?", "Onde assistir...?", "O que muda...?").',
            '3. Respostas claras e diretas em 1 a 3 frases (máximo 280 caracteres cada).',
            '4. Retorne EXCLUSIVAMENTE JSON válido no formato: {"faqs": [{"question": "...", "answer": "..."}]}.',
        ]);

        $userPrompt = "TÍTULO DA MATÉRIA:\n{$title}\n\nTEXTO DA MATÉRIA:\n{$excerpt}";

        $raw = AiClient::chatJson($systemPrompt, $userPrompt, null, null, 'faq');
        $rawFaqs = $raw['faqs'] ?? [];
        if (!is_array($rawFaqs)) {
            $rawFaqs = [];
        }

        $faqs = [];
        foreach ($rawFaqs as $item) {
            if (!is_array($item)) {
                continue;
            }
            $q = trim(strip_tags((string)($item['question'] ?? '')));
            $a = trim(strip_tags((string)($item['answer'] ?? '')));
            if ($q !== '' && $a !== '') {
                $faqs[] = [
                    'question' => mb_substr($q, 0, 220),
                    'answer' => mb_substr($a, 0, 450),
                ];
            }
            if (count($faqs) >= 3) {
                break;
            }
        }

        if (empty($faqs)) {
            throw new RuntimeException('A IA não retornou perguntas e respostas válidas para este texto.', 502);
        }

        return [
            'ok' => true,
            'faqs' => $faqs,
        ];
    }
}
