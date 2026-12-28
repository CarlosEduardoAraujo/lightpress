<?php
declare(strict_types=1);

namespace LightPress\Core;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Throwable;

/**
 * Serviço Seguro de Extração de Metadados e Importação Local de Imagens a partir de Links.
 *
 * Utilizado pela seção de Publicidade & Afiliados para capturar automaticamente a imagem
 * principal (Open Graph, Twitter Card, Schema.org Product ou DOM de e-commerce) e o título
 * sugerido a partir de um link externo (incluindo encurtadores com redirecionamento),
 * revalidando cada salto via SafeHttpClient (anti-SSRF) e otimizando localmente em WebP/AVIF.
 */
final class LinkPreviewService
{
    public const MAX_REDIRECTS = 5;
    public const MAX_HTML_BYTES = 1048576;      // 1 MiB de leitura máxima de HTML
    public const MAX_HTML_STREAM = 2097152;     // Corta conexão HTML acima de 2 MiB
    public const MAX_IMAGE_BYTES = 8388608;     // 8 MiB (alinhado ao ImageProcessor)

    /**
     * Transporte HTTP injetável para testes unitários determinísticos sem acesso externo.
     * Assinatura: fn(string $url, int $maxBytes, bool $failOnOverflow, string $accept): array{ok: bool, status: int, body: string, headers: array<string, string>, content_type: string, error: string}
     *
     * @var callable|null
     */
    private static $httpTransport = null;

    /**
     * Injeta ou limpa o transporte HTTP customizado (exclusivo para suíte de testes).
     */
    public static function setHttpTransport(?callable $transport): void
    {
        self::$httpTransport = $transport;
    }

    /**
     * Captura metadados de um link externo, baixa sua imagem representativa e a processa
     * localmente na Biblioteca de Mídias (WebP/AVIF).
     *
     * @param string $rawUrl URL original informada pelo usuário (ex.: link de afiliado)
     * @param int $userId ID do usuário autenticado responsável pela importação na tabela media
     * @param array<string, mixed>|null $config Configuração global opcional
     * @return array{ok: bool, image_url: string, thumb_url: string, media_id: string, title: string, final_url: string, error: string}
     */
    public static function fetchAndImportImage(string $rawUrl, int $userId, ?array $config = null): array
    {
        $cleanUrl = BlockCompiler::sanitizeUrl(trim($rawUrl));
        $cleanUrl = htmlspecialchars_decode($cleanUrl, ENT_QUOTES | ENT_SUBSTITUTE);

        if ($cleanUrl === '' || (!str_starts_with(strtolower($cleanUrl), 'https://') && !str_starts_with(strtolower($cleanUrl), 'http://'))) {
            return self::errorResult('Informe um link externo válido iniciando com https:// ou http://.');
        }

        // 1. Buscar página de destino seguindo redirecionamentos de forma segura salto a salto
        $pageRes = self::fetchWithSafeRedirects(
            $cleanUrl,
            self::MAX_HTML_BYTES,
            false,
            'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,image/*;q=0.8,*/*;q=0.5'
        );

        if (!$pageRes['ok']) {
            return self::errorResult($pageRes['error'] !== '' ? $pageRes['error'] : 'Não foi possível acessar o link informado.');
        }

        $finalUrl = $pageRes['final_url'];
        $contentType = strtolower($pageRes['content_type']);

        // Caso especial: o próprio link já aponta diretamente para um arquivo de imagem
        if (str_starts_with($contentType, 'image/')) {
            $directImgRes = $pageRes;
            if (strlen($directImgRes['body']) >= self::MAX_HTML_BYTES) {
                // Rebaixar com limite completo de imagem (8 MiB) caso tenha sido truncado em 1 MiB
                $directImgRes = self::fetchWithSafeRedirects(
                    $finalUrl,
                    self::MAX_IMAGE_BYTES,
                    true,
                    'image/avif,image/webp,image/apng,image/png,image/jpeg,image/*;q=0.9,*/*;q=0.5'
                );
                if (!$directImgRes['ok']) {
                    return self::errorResult($directImgRes['error']);
                }
            }

            $imported = self::processDownloadedImageBytes($directImgRes['body'], $finalUrl, '', $userId, $config);
            if (!$imported['ok']) {
                return self::errorResult($imported['error']);
            }

            return [
                'ok'        => true,
                'image_url' => $imported['image_url'],
                'thumb_url' => $imported['thumb_url'],
                'media_id'  => $imported['media_id'],
                'title'     => '',
                'final_url' => $finalUrl,
                'error'     => '',
            ];
        }

        // 2. Extrair URL da imagem e título sugerido do HTML
        $meta = self::extractMetadataFromHtml($pageRes['body'], $finalUrl, $pageRes['content_type']);
        if ($meta['image_url'] === '') {
            return self::errorResult(
                'Não encontramos uma imagem pública neste link (o site pode exigir verificação ou não possui imagem Open Graph). Escolha ou envie uma imagem manualmente.'
            );
        }

        // 3. Baixar binário da imagem descoberta com validação anti-SSRF
        $imgRes = self::fetchWithSafeRedirects(
            $meta['image_url'],
            self::MAX_IMAGE_BYTES,
            true,
            'image/avif,image/webp,image/apng,image/png,image/jpeg,image/*;q=0.9,*/*;q=0.5'
        );

        if (!$imgRes['ok'] || $imgRes['body'] === '') {
            return self::errorResult(
                $imgRes['error'] !== ''
                    ? $imgRes['error']
                    : 'A imagem indicada pela página não pôde ser baixada automaticamente. Escolha ou envie uma imagem manualmente.'
            );
        }

        // 4. Processar imagem no pipeline local (WebP/AVIF + catálogo media)
        $imported = self::processDownloadedImageBytes($imgRes['body'], $meta['image_url'], $meta['title'], $userId, $config);
        if (!$imported['ok']) {
            return self::errorResult($imported['error']);
        }

        return [
            'ok'        => true,
            'image_url' => $imported['image_url'],
            'thumb_url' => $imported['thumb_url'],
            'media_id'  => $imported['media_id'],
            'title'     => $meta['title'],
            'final_url' => $finalUrl,
            'error'     => '',
        ];
    }

    /**
     * Extrai a melhor URL de imagem absoluta e o título a partir de um documento HTML.
     *
     * @return array{image_url: string, title: string, meta_refresh_url: string}
     */
    public static function extractMetadataFromHtml(string $html, string $baseUrl, string $contentTypeHeader = ''): array
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return ['image_url' => '', 'title' => '', 'meta_refresh_url' => ''];
        }

        $utf8Html = self::normalizeHtmlToUtf8($trimmed, $contentTypeHeader);

        $dom = new DOMDocument();
        $prevErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $utf8Html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        $xpath = new DOMXPath($dom);

        // Detectar eventual meta http-equiv="refresh" usado por alguns gateways de afiliados
        $metaRefreshUrl = '';
        $refreshNodes = $xpath->query('//meta[translate(@http-equiv, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="refresh"]/@content');
        if ($refreshNodes !== false && $refreshNodes->length > 0) {
            $refreshContent = trim((string)$refreshNodes->item(0)?->nodeValue);
            if (preg_match('/url\s*=\s*[\'"]?([^\'";\s>]+)/i', $refreshContent, $m)) {
                $metaRefreshUrl = self::resolveRelativeUrl($m[1], $baseUrl);
            }
        }

        $metaMap = [];
        $metaNodes = $xpath->query('//meta');
        if ($metaNodes !== false) {
            foreach ($metaNodes as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }
                $content = trim($node->getAttribute('content'));
                if ($content === '') {
                    continue;
                }
                foreach (['property', 'name', 'itemprop'] as $attrName) {
                    $key = strtolower(trim($node->getAttribute($attrName)));
                    if ($key !== '' && !isset($metaMap[$key])) {
                        $metaMap[$key] = $content;
                    }
                }
            }
        }

        // Extrair dados estruturados JSON-LD (Schema.org Product / Offer / WebPage / Article)
        $jsonLdData = self::extractJsonLdMetadata($xpath);

        // Ordem de prioridade para Imagem
        $rawImageCandidates = [
            $metaMap['og:image:secure_url'] ?? '',
            $metaMap['og:image:url'] ?? '',
            $metaMap['og:image'] ?? '',
            $metaMap['twitter:image:src'] ?? '',
            $metaMap['twitter:image'] ?? '',
            $jsonLdData['image'],
            $metaMap['image'] ?? '',
        ];

        // <link rel="image_src" href="...">
        $linkImgNodes = $xpath->query('//link[translate(@rel, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="image_src"]/@href');
        if ($linkImgNodes !== false && $linkImgNodes->length > 0) {
            $rawImageCandidates[] = trim((string)$linkImgNodes->item(0)?->nodeValue);
        }

        // Fallbacks de DOM de E-commerce (Amazon #landingImage, itemprop="image", imagem principal de produto)
        $domEcommerceCandidates = self::extractEcommerceDomImageCandidates($xpath);
        foreach ($domEcommerceCandidates as $cand) {
            $rawImageCandidates[] = $cand;
        }

        $resolvedImage = '';
        foreach ($rawImageCandidates as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $abs = self::resolveRelativeUrl($candidate, $baseUrl);
            if ($abs !== '' && !self::isLikelyDecorativeOrTrackingUrl($abs)) {
                $resolvedImage = $abs;
                break;
            }
        }

        // Ordem de prioridade para Título
        $domProductTitle = '';
        $prodTitleNodes = $xpath->query('//*[@id="productTitle"] | //h1[1]');
        if ($prodTitleNodes !== false && $prodTitleNodes->length > 0) {
            $domProductTitle = trim((string)$prodTitleNodes->item(0)?->textContent);
        }

        $docTitle = '';
        $titleNodes = $xpath->query('//title[1]');
        if ($titleNodes !== false && $titleNodes->length > 0) {
            $docTitle = trim((string)$titleNodes->item(0)?->textContent);
        }

        $rawTitleCandidates = [
            $metaMap['og:title'] ?? '',
            $metaMap['twitter:title'] ?? '',
            $jsonLdData['title'],
            $domProductTitle,
            $docTitle,
        ];

        $cleanTitle = '';
        foreach ($rawTitleCandidates as $tCand) {
            $sanitized = self::cleanExtractedTitle($tCand);
            if ($sanitized !== '') {
                $cleanTitle = $sanitized;
                break;
            }
        }

        return [
            'image_url'        => $resolvedImage,
            'title'            => $cleanTitle,
            'meta_refresh_url' => $metaRefreshUrl,
        ];
    }

    /**
     * Resolve uma URL potencialmente relativa em relação à URL base da página.
     */
    public static function resolveRelativeUrl(string $candidate, string $baseUrl): string
    {
        $candidate = html_entity_decode(trim($candidate), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($candidate === '') {
            return '';
        }

        // Rejeitar caracteres de controle e esquemas não-HTTP (data:, javascript:, blob:, etc.)
        if (preg_match('/[\x00-\x1f\x7f]/', $candidate)) {
            return '';
        }
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*:/', $candidate)) {
            if (!str_starts_with(strtolower($candidate), 'https://') && !str_starts_with(strtolower($candidate), 'http://')) {
                return '';
            }
            return self::normalizeHttpUrl($candidate);
        }

        $baseParts = parse_url($baseUrl);
        if ($baseParts === false || empty($baseParts['scheme']) || empty($baseParts['host'])) {
            return '';
        }

        $scheme = strtolower($baseParts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }

        // URL protocol-relative (//cdn.loja.com.br/foto.jpg)
        if (str_starts_with($candidate, '//')) {
            return self::normalizeHttpUrl($scheme . ':' . $candidate);
        }

        $authority = $scheme . '://' . $baseParts['host'];
        if (!empty($baseParts['port'])) {
            $authority .= ':' . (int)$baseParts['port'];
        }

        // Caminho absoluto na raiz (/uploads/foto.jpg)
        if (str_starts_with($candidate, '/')) {
            return self::normalizeHttpUrl($authority . $candidate);
        }

        // Caminho relativo ao diretório atual
        $basePath = $baseParts['path'] ?? '/';
        $dir = preg_replace('#/[^/]*$#', '/', $basePath) ?? '/';
        $combinedPath = $dir . $candidate;

        // Separar query/fragment antes de normalizar ./ e ../
        $queryPart = '';
        $qPos = strpos($combinedPath, '?');
        $hPos = strpos($combinedPath, '#');
        if ($hPos !== false && ($qPos === false || $hPos < $qPos)) {
            $combinedPath = substr($combinedPath, 0, $hPos);
        } elseif ($qPos !== false) {
            $rawQuery = substr($combinedPath, $qPos);
            $hashInQuery = strpos($rawQuery, '#');
            $queryPart = $hashInQuery !== false ? substr($rawQuery, 0, $hashInQuery) : $rawQuery;
            $combinedPath = substr($combinedPath, 0, $qPos);
        }

        $segments = explode('/', $combinedPath);
        $resolvedSegments = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($resolvedSegments);
            } else {
                $resolvedSegments[] = $seg;
            }
        }

        return self::normalizeHttpUrl($authority . '/' . implode('/', $resolvedSegments) . $queryPart);
    }

    /**
     * Executa GET HTTP seguindo redirecionamentos manualmente salto a salto,
     * validando cada destino contra SSRF via SafeHttpClient::PROFILE_STRICT_PUBLIC.
     *
     * @return array{ok: bool, status: int, body: string, content_type: string, final_url: string, error: string}
     */
    private static function fetchWithSafeRedirects(
        string $startUrl,
        int $maxBytes,
        bool $failOnOverflow,
        string $acceptHeader
    ): array {
        $currentUrl = $startUrl;
        $visited = [];

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (isset($visited[$currentUrl])) {
                return [
                    'ok'           => false,
                    'status'       => 0,
                    'body'         => '',
                    'content_type' => '',
                    'final_url'    => $currentUrl,
                    'error'        => 'Loop de redirecionamento detectado no link informado.',
                ];
            }
            $visited[$currentUrl] = true;

            $res = self::performSingleGet($currentUrl, $maxBytes, $failOnOverflow, $acceptHeader);
            $status = $res['status'];

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = trim($res['headers']['location'] ?? '');
                if ($location === '') {
                    return [
                        'ok'           => false,
                        'status'       => $status,
                        'body'         => '',
                        'content_type' => '',
                        'final_url'    => $currentUrl,
                        'error'        => 'Redirecionamento incompleto retornado pelo servidor de destino.',
                    ];
                }

                $nextUrl = self::resolveRelativeUrl($location, $currentUrl);
                if ($nextUrl === '') {
                    return [
                        'ok'           => false,
                        'status'       => $status,
                        'body'         => '',
                        'content_type' => '',
                        'final_url'    => $currentUrl,
                        'error'        => 'URL de redirecionamento inválida ou não suportada.',
                    ];
                }

                if ($hop === self::MAX_REDIRECTS) {
                    return [
                        'ok'           => false,
                        'status'       => $status,
                        'body'         => '',
                        'content_type' => '',
                        'final_url'    => $currentUrl,
                        'error'        => 'O link excedeu o número máximo de redirecionamentos permitidos.',
                    ];
                }

                $currentUrl = $nextUrl;
                continue;
            }

            if (!$res['ok']) {
                $friendlyErr = $res['error'];
                if ($friendlyErr === '') {
                    if ($status === 403 || $status === 429 || $status === 503) {
                        $friendlyErr = "O site de destino bloqueou a leitura automática (HTTP {$status}). Escolha ou envie a imagem manualmente.";
                    } elseif ($status >= 400) {
                        $friendlyErr = "O link retornou erro HTTP {$status}. Verifique se o endereço está correto.";
                    } else {
                        $friendlyErr = 'Falha de comunicação ao consultar o link informado.';
                    }
                }

                return [
                    'ok'           => false,
                    'status'       => $status,
                    'body'         => '',
                    'content_type' => $res['content_type'],
                    'final_url'    => $currentUrl,
                    'error'        => $friendlyErr,
                ];
            }

            // Suporte a 1 salto de meta-refresh quando a página intermediária não tem og:image
            if (!$failOnOverflow && $hop < self::MAX_REDIRECTS && str_contains(strtolower($res['content_type']), 'html')) {
                if (stripos($res['body'], 'http-equiv') !== false && stripos($res['body'], 'og:image') === false) {
                    $probeMeta = self::extractMetadataFromHtml($res['body'], $currentUrl, $res['content_type']);
                    if ($probeMeta['image_url'] === '' && $probeMeta['meta_refresh_url'] !== '' && !isset($visited[$probeMeta['meta_refresh_url']])) {
                        $currentUrl = $probeMeta['meta_refresh_url'];
                        continue;
                    }
                }
            }

            return [
                'ok'           => true,
                'status'       => $status,
                'body'         => $res['body'],
                'content_type' => $res['content_type'],
                'final_url'    => $currentUrl,
                'error'        => '',
            ];
        }

        return [
            'ok'           => false,
            'status'       => 0,
            'body'         => '',
            'content_type' => '',
            'final_url'    => $currentUrl,
            'error'        => 'Não foi possível concluir a resolução do link.',
        ];
    }

    /**
     * Executa uma única requisição GET auditada pelo SafeHttpClient::PROFILE_STRICT_PUBLIC.
     *
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, content_type: string, error: string}
     */
    private static function performSingleGet(
        string $url,
        int $maxBytes,
        bool $failOnOverflow,
        string $acceptHeader
    ): array {
        // Portão obrigatório anti-SSRF antes de qualquer transporte (inclusive em testes com mock)
        $safeTarget = SafeHttpClient::resolveSafeTarget($url, SafeHttpClient::PROFILE_STRICT_PUBLIC);
        if ($safeTarget === null) {
            return [
                'ok'           => false,
                'status'       => 0,
                'body'         => '',
                'headers'      => [],
                'content_type' => '',
                'error'        => 'Link bloqueado pelas políticas defensivas de segurança (SSRF / endereço privado).',
            ];
        }

        if (self::$httpTransport !== null) {
            $transport = self::$httpTransport;
            /** @var array{ok?: bool, status?: int, body?: string, headers?: array<string, string>, content_type?: string, error?: string} $mockRes */
            $mockRes = $transport($url, $maxBytes, $failOnOverflow, $acceptHeader);
            $headers = [];
            foreach (($mockRes['headers'] ?? []) as $hk => $hv) {
                $headers[strtolower((string)$hk)] = (string)$hv;
            }
            $body = (string)($mockRes['body'] ?? '');
            if ($failOnOverflow && strlen($body) > $maxBytes) {
                return [
                    'ok'           => false,
                    'status'       => 413,
                    'body'         => '',
                    'headers'      => $headers,
                    'content_type' => (string)($mockRes['content_type'] ?? ($headers['content-type'] ?? '')),
                    'error'        => 'A imagem remota excede o limite máximo permitido de 8 MiB.',
                ];
            }
            if (!$failOnOverflow && strlen($body) > $maxBytes) {
                $body = substr($body, 0, $maxBytes);
            }
            return [
                'ok'           => (bool)($mockRes['ok'] ?? false),
                'status'       => (int)($mockRes['status'] ?? 0),
                'body'         => $body,
                'headers'      => $headers,
                'content_type' => (string)($mockRes['content_type'] ?? ($headers['content-type'] ?? '')),
                'error'        => (string)($mockRes['error'] ?? ''),
            ];
        }

        $headers = [];
        $buffer = '';
        $totalReceived = 0;
        $overflowed = false;

        $curlOpts = [
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_ENCODING       => '', // Aceita gzip/deflate/br transparentemente
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: ' . $acceptHeader,
                'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control: no-cache',
            ],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$headers): int {
                $len = strlen($headerLine);
                if (str_starts_with(strtoupper($headerLine), 'HTTP/')) {
                    // Reiniciar cabeçalhos a cada bloco de status HTTP
                    $headers = [];
                    return $len;
                }
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $name = strtolower(trim($parts[0]));
                    $val = trim($parts[1]);
                    if ($name !== '') {
                        $headers[$name] = $val;
                    }
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$buffer, &$totalReceived, &$overflowed, $maxBytes, $failOnOverflow): int {
                $chunkLen = strlen($chunk);
                $totalReceived += $chunkLen;

                if ($failOnOverflow) {
                    if ($totalReceived > $maxBytes) {
                        $overflowed = true;
                        return 0; // Aborta download de imagem gigante imediatamente
                    }
                    $buffer .= $chunk;
                    return $chunkLen;
                }

                // Modo HTML: armazena até $maxBytes e encerra cedo se passar de MAX_HTML_STREAM
                $remaining = $maxBytes - strlen($buffer);
                if ($remaining > 0) {
                    $buffer .= substr($chunk, 0, $remaining);
                }
                if ($totalReceived >= self::MAX_HTML_STREAM || ($remaining <= 0 && stripos($buffer, '</head>') !== false)) {
                    return 0;
                }

                return $chunkLen;
            },
        ];

        $rawRes = SafeHttpClient::request($url, $curlOpts, SafeHttpClient::PROFILE_STRICT_PUBLIC);
        $status = (int)$rawRes['status'];
        $contentType = (string)($headers['content-type'] ?? ($rawRes['info']['content_type'] ?? ''));

        // Se o SafeHttpClient abortou por violação de IP pós-conexão (status === 0 e mensagem de segurança)
        if ($status === 0 && str_contains($rawRes['error'], 'políticas')) {
            return [
                'ok'           => false,
                'status'       => 0,
                'body'         => '',
                'headers'      => [],
                'content_type' => '',
                'error'        => $rawRes['error'],
            ];
        }

        if ($overflowed) {
            return [
                'ok'           => false,
                'status'       => 413,
                'body'         => '',
                'headers'      => $headers,
                'content_type' => $contentType,
                'error'        => 'A imagem remota excede o limite máximo permitido de 8 MiB.',
            ];
        }

        $isSuccessStatus = ($status >= 200 && $status < 300);
        $isOk = $isSuccessStatus && ($buffer !== '' || !$failOnOverflow);

        return [
            'ok'           => $isOk,
            'status'       => $status,
            'body'         => $buffer,
            'headers'      => $headers,
            'content_type' => $contentType,
            'error'        => $isOk ? '' : ($status === 0 ? $rawRes['error'] : ''),
        ];
    }

    /**
     * Grava os bytes da imagem baixada em arquivo temporário, converte GIF estático se necessário,
     * executa o ImageProcessor::processUpload() e registra a mídia no banco de dados.
     *
     * @param array<string, mixed>|null $config
     * @return array{ok: bool, image_url: string, thumb_url: string, media_id: string, error: string}
     */
    private static function processDownloadedImageBytes(
        string $bytes,
        string $imageSourceUrl,
        string $extractedTitle,
        int $userId,
        ?array $config = null
    ): array {
        if ($bytes === '') {
            return ['ok' => false, 'image_url' => '', 'thumb_url' => '', 'media_id' => '', 'error' => 'Arquivo de imagem remoto vazio.'];
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'lp_aff_img_');
        if ($tmpFile === false) {
            return ['ok' => false, 'image_url' => '', 'thumb_url' => '', 'media_id' => '', 'error' => 'Falha ao criar arquivo temporário para processar a imagem.'];
        }

        try {
            if (@file_put_contents($tmpFile, $bytes) === false) {
                return ['ok' => false, 'image_url' => '', 'thumb_url' => '', 'media_id' => '', 'error' => 'Falha ao gravar imagem temporária em disco.'];
            }

            // Se a loja retornar um GIF estático, converte o primeiro quadro para PNG antes do ImageProcessor
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detectedMime = $finfo !== false ? (string)finfo_file($finfo, $tmpFile) : '';
            unset($finfo);

            if ($detectedMime === 'image/gif' && function_exists('imagecreatefromgif')) {
                $gifImg = @imagecreatefromgif($tmpFile);
                if ($gifImg !== false) {
                    @imagepalettetotruecolor($gifImg);
                    @imagealphablending($gifImg, true);
                    @imagesavealpha($gifImg, true);
                    @imagepng($gifImg, $tmpFile, 6);
                    unset($gifImg);
                }
            }

            $suggestedName = self::deriveOriginalFilename($imageSourceUrl, $extractedTitle);
            $processor = new ImageProcessor($config);
            $manifest = $processor->processUpload($tmpFile, $suggestedName);

            $mediaId = (string)$manifest['media_id'];
            $origName = (string)$manifest['original_name'];
            $realMime = (string)($manifest['mime_type'] ?? 'image/webp');
            $finalSize = (int)(@filesize($tmpFile) ?: strlen($bytes));
            $variants = is_array($manifest['variants'] ?? null) ? $manifest['variants'] : [];
            $variantsJson = json_encode($variants, JSON_THROW_ON_ERROR);
            $altText = $extractedTitle !== '' ? mb_substr($extractedTitle, 0, 255) : null;

            Database::query(
                "INSERT INTO media (id, user_id, original_name, mime_type, file_size, variants_manifest, is_finalized, alt_text)
                 VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
                [$mediaId, max(1, $userId), $origName, $realMime, $finalSize, $variantsJson, $altText]
            );

            ImageProcessor::registerVariants($mediaId, $variants);

            $imageUrl = (string)(
                $variants['intermediate']['avif']['url']
                ?? $variants['intermediate']['webp']['url']
                ?? $variants['full']['avif']['url']
                ?? $variants['full']['webp']['url']
                ?? ''
            );
            $thumbUrl = (string)(
                $variants['thumb']['avif']['url']
                ?? $variants['thumb']['webp']['url']
                ?? $imageUrl
            );

            if ($imageUrl === '') {
                return ['ok' => false, 'image_url' => '', 'thumb_url' => '', 'media_id' => '', 'error' => 'Falha ao gerar variante otimizada da imagem.'];
            }

            return [
                'ok'        => true,
                'image_url' => $imageUrl,
                'thumb_url' => $thumbUrl,
                'media_id'  => $mediaId,
                'error'     => '',
            ];
        } catch (Throwable $e) {
            error_log('[LinkPreviewService] Erro ao importar imagem de afiliado: ' . $e->getMessage());
            $msg = ($e instanceof RuntimeException && !($e instanceof \PDOException))
                ? $e->getMessage()
                : 'Não foi possível processar a imagem obtida deste link. Escolha ou envie uma imagem manualmente.';
            return ['ok' => false, 'image_url' => '', 'thumb_url' => '', 'media_id' => '', 'error' => $msg];
        } finally {
            if (is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }
    }

    /**
     * Extrai imagem e título de blocos JSON-LD Schema.org (priorizando Product).
     *
     * @return array{image: string, title: string}
     */
    private static function extractJsonLdMetadata(DOMXPath $xpath): array
    {
        $scripts = $xpath->query('//script[translate(@type, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="application/ld+json"]');
        if ($scripts === false || $scripts->length === 0) {
            return ['image' => '', 'title' => ''];
        }

        $productImage = '';
        $productTitle = '';
        $fallbackImage = '';
        $fallbackTitle = '';

        foreach ($scripts as $script) {
            $rawJson = trim((string)$script->textContent);
            if ($rawJson === '') {
                continue;
            }
            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) {
                continue;
            }

            $entities = self::flattenJsonLdEntities($decoded);
            foreach ($entities as $entity) {
                $rawType = $entity['@type'] ?? '';
                $types = is_array($rawType) ? array_map('strval', $rawType) : [(string)$rawType];
                $isProduct = false;
                foreach ($types as $t) {
                    if (stripos($t, 'Product') !== false) {
                        $isProduct = true;
                        break;
                    }
                }

                $img = self::extractImageFromJsonLdField($entity['image'] ?? ($entity['thumbnailUrl'] ?? null));
                $title = '';
                if (!empty($entity['name']) && is_string($entity['name'])) {
                    $title = $entity['name'];
                } elseif (!empty($entity['headline']) && is_string($entity['headline'])) {
                    $title = $entity['headline'];
                }

                if ($isProduct) {
                    if ($productImage === '' && $img !== '') {
                        $productImage = $img;
                    }
                    if ($productTitle === '' && $title !== '') {
                        $productTitle = $title;
                    }
                } else {
                    if ($fallbackImage === '' && $img !== '') {
                        $fallbackImage = $img;
                    }
                    if ($fallbackTitle === '' && $title !== '') {
                        $fallbackTitle = $title;
                    }
                }
            }
        }

        return [
            'image' => $productImage !== '' ? $productImage : $fallbackImage,
            'title' => $productTitle !== '' ? $productTitle : $fallbackTitle,
        ];
    }

    /**
     * @param array<int|string, mixed> $node
     * @return list<array<string, mixed>>
     */
    private static function flattenJsonLdEntities(array $node): array
    {
        $result = [];
        if (array_is_list($node)) {
            foreach ($node as $item) {
                if (is_array($item)) {
                    foreach (self::flattenJsonLdEntities($item) as $sub) {
                        $result[] = $sub;
                    }
                }
            }
            return $result;
        }

        /** @var array<string, mixed> $assoc */
        $assoc = $node;
        if (isset($assoc['@graph']) && is_array($assoc['@graph'])) {
            foreach (self::flattenJsonLdEntities($assoc['@graph']) as $sub) {
                $result[] = $sub;
            }
        }
        $result[] = $assoc;

        return $result;
    }

    private static function extractImageFromJsonLdField(mixed $field): string
    {
        if (is_string($field)) {
            return trim($field);
        }
        if (is_array($field)) {
            if (isset($field['url']) && is_string($field['url'])) {
                return trim($field['url']);
            }
            if (isset($field['contentUrl']) && is_string($field['contentUrl'])) {
                return trim($field['contentUrl']);
            }
            foreach ($field as $sub) {
                $found = self::extractImageFromJsonLdField($sub);
                if ($found !== '') {
                    return $found;
                }
            }
        }
        return '';
    }

    /**
     * Seletores de fallback para páginas de produto em e-commerces que omitem og:image.
     *
     * @return list<string>
     */
    private static function extractEcommerceDomImageCandidates(DOMXPath $xpath): array
    {
        $candidates = [];

        // 1. Seletores conhecidos de vitrine de produto (Amazon, lojas virtuais, itemprop="image")
        $priorityImgs = $xpath->query('//img[@id="landingImage" or @id="imgBlkFront" or @id="main-image" or @itemprop="image"]');
        if ($priorityImgs !== false) {
            foreach ($priorityImgs as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }
                $hiRes = trim($node->getAttribute('data-old-hires'));
                if ($hiRes !== '') {
                    $candidates[] = $hiRes;
                }
                $dynJson = trim($node->getAttribute('data-a-dynamic-image'));
                if ($dynJson !== '') {
                    $dynMap = json_decode($dynJson, true);
                    if (is_array($dynMap) && !empty($dynMap)) {
                        $bestUrl = '';
                        $bestArea = -1;
                        foreach ($dynMap as $u => $dims) {
                            if (!is_string($u) || $u === '') {
                                continue;
                            }
                            $area = (is_array($dims) && isset($dims[0], $dims[1])) ? ((int)$dims[0] * (int)$dims[1]) : 0;
                            if ($area > $bestArea) {
                                $bestArea = $area;
                                $bestUrl = $u;
                            }
                        }
                        if ($bestUrl !== '') {
                            $candidates[] = $bestUrl;
                        }
                    }
                }
                foreach (['data-zoom-image', 'data-src', 'src'] as $attr) {
                    $val = trim($node->getAttribute($attr));
                    if ($val !== '' && !str_starts_with(strtolower($val), 'data:')) {
                        $candidates[] = $val;
                    }
                }
            }
        }

        // 2. Fallback: primeira imagem relevante dentro de <main>, <article> ou <body>
        $bodyImgs = $xpath->query('//main//img | //article//img | //body//img');
        if ($bodyImgs !== false) {
            $checked = 0;
            foreach ($bodyImgs as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }
                if (++$checked > 25) {
                    break;
                }
                $wAttr = (int)$node->getAttribute('width');
                $hAttr = (int)$node->getAttribute('height');
                if (($wAttr > 0 && $wAttr < 100) || ($hAttr > 0 && $hAttr < 100)) {
                    continue;
                }
                $src = trim($node->getAttribute('src'));
                if ($src === '' || str_starts_with(strtolower($src), 'data:')) {
                    $src = trim($node->getAttribute('data-src'));
                }
                if ($src !== '' && !str_starts_with(strtolower($src), 'data:')) {
                    $candidates[] = $src;
                }
            }
        }

        return $candidates;
    }

    private static function isLikelyDecorativeOrTrackingUrl(string $url): bool
    {
        $lower = strtolower($url);
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? ''));

        if (str_ends_with($path, '.svg') || str_ends_with($path, '.ico')) {
            return true;
        }

        foreach (['1x1', 'pixel', 'spacer', 'blank.gif', 'transparent.gif', '/favicon', 'sprite'] as $bad) {
            if (str_contains($lower, $bad)) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeHttpUrl(string $url): string
    {
        $url = str_replace(' ', '%20', trim($url));
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }
        return $url;
    }

    private static function normalizeHtmlToUtf8(string $html, string $contentTypeHeader): string
    {
        $charset = '';
        if (preg_match('/charset\s*=\s*([a-zA-Z0-9_\-]+)/i', $contentTypeHeader, $m)) {
            $charset = strtoupper($m[1]);
        } elseif (preg_match('/<meta[^>]+charset\s*=\s*[\'"]?([a-zA-Z0-9_\-]+)/i', substr($html, 0, 4096), $m)) {
            $charset = strtoupper($m[1]);
        }

        if ($charset !== '' && $charset !== 'UTF-8' && $charset !== 'UTF8') {
            try {
                $converted = @mb_convert_encoding($html, 'UTF-8', $charset);
                if ($converted !== '') {
                    return $converted;
                }
            } catch (Throwable) {
            }
        }

        if (!mb_check_encoding($html, 'UTF-8')) {
            $converted = @mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
            if ($converted !== '') {
                return $converted;
            }
        }

        return $html;
    }

    private static function cleanExtractedTitle(string $raw): string
    {
        $decoded = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', trim($decoded)) ?? '';
        if ($collapsed === '') {
            return '';
        }
        if (mb_strlen($collapsed) > 140) {
            $collapsed = rtrim(mb_substr($collapsed, 0, 137)) . '...';
        }
        return $collapsed;
    }

    private static function deriveOriginalFilename(string $imageUrl, string $title): string
    {
        if ($title !== '') {
            $slug = Security::slugify(mb_substr($title, 0, 70));
            if ($slug !== '') {
                return 'afiliado-' . $slug . '.webp';
            }
        }

        $path = (string)(parse_url($imageUrl, PHP_URL_PATH) ?? '');
        $base = pathinfo($path, PATHINFO_FILENAME);
        $slug = Security::slugify($base);
        if ($slug !== '' && strlen($slug) >= 3) {
            return 'afiliado-' . mb_substr($slug, 0, 60) . '.webp';
        }

        return 'afiliado-vitrine-' . gmdate('Ymd-His') . '.webp';
    }

    /**
     * @return array{ok: false, image_url: string, thumb_url: string, media_id: string, title: string, final_url: string, error: string}
     */
    private static function errorResult(string $message): array
    {
        return [
            'ok'        => false,
            'image_url' => '',
            'thumb_url' => '',
            'media_id'  => '',
            'title'     => '',
            'final_url' => '',
            'error'     => $message,
        ];
    }
}
