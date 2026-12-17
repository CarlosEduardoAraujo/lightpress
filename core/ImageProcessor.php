<?php
declare(strict_types=1);

namespace LightPress\Core;

use RuntimeException;
use Throwable;

/**
 * Pipeline de Processamento e Otimização de Mídia (PHP GD Nativo)
 * 
 * Executa conversão determinística para WebP obrigatório e AVIF condicional,
 * re-encoding para eliminação de metadados perigosos, padronização em 3 resoluções
 * e manifesto de variantes validado.
 */
class ImageProcessor
{
    /**
     * Cache estático em memória RAM para o ciclo de vida da requisição atual.
     * @var array<string, string>
     */
    private static array $memoryDescCache = [];

    /** @var array<string, string> */
    private static array $memoryThumbCache = [];

    /** @var array<string, string> */
    private static array $memoryIntermediateCache = [];

    /** @var array<string, array> */
    private static array $memoryManifestCache = [];

    /** @var array<string, array{src: string, srcset: string, sizes: string, alt: string, title: string}> */
    private static array $memoryCardCache = [];

    /** @var array<string, bool> */
    private static array $memoryAvifExistsCache = [];

    private string $uploadDir;
    private string $stagingDir;
    private int $maxFileSize;
    private int $maxPixels;
    private int $maxDimension;
    private int $webpQuality;
    private int $avifQuality;
    private int $avifSpeed;

    public function __construct(?array $config = null)
    {
        if ($config === null) {
            $config = (!empty($GLOBALS['config']) && is_array($GLOBALS['config']))
                ? $GLOBALS['config']
                : (file_exists(dirname(__DIR__) . '/config.php') ? require dirname(__DIR__) . '/config.php' : []);
        }

        $media = $config['media'] ?? [];
        $this->uploadDir = rtrim($media['upload_dir'] ?? dirname(__DIR__) . '/public/uploads', '/\\');
        $this->stagingDir = rtrim($media['staging_dir'] ?? dirname(__DIR__) . '/storage/staging', '/\\');
        $this->maxFileSize = (int)($media['max_file_size'] ?? 8 * 1024 * 1024);
        $this->maxPixels = (int)($media['max_pixels'] ?? 12_000_000);
        $this->maxDimension = (int)($media['max_dimension'] ?? 8_000);
        $this->webpQuality = (int)($media['webp_quality'] ?? 82);
        $this->avifQuality = (int)($media['avif_quality'] ?? 75);
        $this->avifSpeed = (int)($media['avif_speed'] ?? 6);
    }

    /**
     * Converte uma URL de imagem para a variante AVIF de máxima compressão web.
     */
    public static function toAvifUrl(string $url): string
    {
        if (empty($url)) {
            return '';
        }
        if (str_ends_with($url, '.webp')) {
            return substr($url, 0, -5) . '.avif';
        }
        if (str_ends_with($url, '.jpg') || str_ends_with($url, '.png') || str_ends_with($url, '.jpeg')) {
            return preg_replace('~\.(jpe?g|png)$~i', '.avif', $url) ?? $url;
        }
        return $url;
    }

    /**
     * Converte uma URL de imagem para a variante WebP (compatibilidade garantida com redes sociais/Open Graph).
     */
    public static function toWebpUrl(string $url): string
    {
        if (empty($url)) {
            return '';
        }
        if (str_ends_with($url, '.avif')) {
            return substr($url, 0, -5) . '.webp';
        }
        if (str_ends_with($url, '.jpg') || str_ends_with($url, '.png') || str_ends_with($url, '.jpeg') || str_ends_with($url, '.ico')) {
            return preg_replace('~\.(jpe?g|png|ico)$~i', '.webp', $url) ?? $url;
        }
        return $url;
    }

    /**
     * Verifica de forma segura se a variante AVIF de uma imagem realmente existe,
     * consultando cache estático em memória, ObjectCache (Redis/APCu), manifesto no banco
     * e arquivo físico em disco. Previne a armadilha de HTTP 404 no HTML5 <picture>.
     */
    public static function hasAvifVariant(string $url, ?string $mediaId = null): bool
    {
        if (empty($url)) {
            return false;
        }
        $avifUrl = self::toAvifUrl($url);
        if (empty($avifUrl)) {
            return false;
        }

        $staticKey = $avifUrl . '|' . ($mediaId ?? '');
        if (isset(self::$memoryAvifExistsCache[$staticKey])) {
            return self::$memoryAvifExistsCache[$staticKey];
        }

        // 1. Checar ObjectCache (Redis/APCu)
        $cacheKey = 'img_has_avif:' . md5($staticKey);
        $cached = ObjectCache::get($cacheKey, 'media');
        if ($cached === '1' || $cached === '0') {
            $exists = ($cached === '1');
            self::$memoryAvifExistsCache[$staticKey] = $exists;
            return $exists;
        }

        $exists = false;

        // 2. Checar no manifesto em banco de dados / memória
        $path = self::descriptionPath($url);
        if ($path !== '') {
            $manifest = self::getManifestForPath($path, $mediaId);
            if ($manifest !== null) {
                $variants = self::extractManifestVariants($manifest);
                foreach ($variants as $v) {
                    if (strtolower($v['format']) === 'avif' || str_ends_with(strtolower($v['url']), '.avif')) {
                        $exists = true;
                        break;
                    }
                }
            }
        }

        // 3. Se ainda não confirmado pelo manifesto, verificar arquivo físico em disco
        if (!$exists) {
            $parsedPath = parse_url($avifUrl, PHP_URL_PATH);
            if (is_string($parsedPath) && $parsedPath !== '') {
                $docRoot = (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : ($GLOBALS['config']['paths']['public'] ?? (dirname(__DIR__) . '/public'));
                $localPath = rtrim($docRoot, '/\\') . '/' . ltrim($parsedPath, '/\\');
                if (file_exists($localPath)) {
                    $exists = true;
                }
            }
        }

        ObjectCache::set($cacheKey, $exists ? '1' : '0', 'media', 86400);
        self::$memoryAvifExistsCache[$staticKey] = $exists;
        return $exists;
    }

    /**
     * Renderiza uma tag HTML <picture> defensiva com fallback garantido em WebP,
     * emitindo <source type="image/avif"> apenas quando a existência da variante AVIF
     * for comprovada (evitando a armadilha de 404 do HTML5 onde navegadores quebram a imagem).
     *
     * @param string $imageUrl URL base da imagem
     * @param string $alt Texto alternativo (alt)
     * @param array<string, scalar|null> $attrs Atributos adicionais da tag <img> (class, width, height, loading, etc.)
     * @param string|null $mediaId Identificador opcional da mídia para consulta no manifesto
     */
    public static function renderPicture(string $imageUrl, string $alt = '', array $attrs = [], ?string $mediaId = null): string
    {
        if (empty($imageUrl)) {
            return '';
        }

        $webpUrl = self::toWebpUrl($imageUrl);
        $avifUrl = self::toAvifUrl($imageUrl);

        if ($alt === '') {
            $alt = (string)($attrs['alt'] ?? '');
            if ($alt === '') {
                $alt = self::getImageDescription($imageUrl, null, $mediaId);
            }
        }

        $pictureClass = (string)($attrs['picture_class'] ?? '');
        $sizesAttr = (string)($attrs['sizes'] ?? '');
        unset($attrs['picture_class'], $attrs['sizes']);

        // Montar atributos para a tag <img>
        $imgAttrs = $attrs;
        $imgAttrs['src'] = $webpUrl;
        $imgAttrs['alt'] = $alt;

        $attrStrings = [];
        foreach ($imgAttrs as $k => $v) {
            if ($v === null || $v === false) {
                continue;
            }
            if ($v === true) {
                $attrStrings[] = Security::e((string)$k);
            } else {
                $attrStrings[] = Security::e((string)$k) . '="' . Security::e((string)$v) . '"';
            }
        }
        $imgTag = '<img ' . implode(' ', $attrStrings) . '>';

        // Coletar variantes por formato a partir do manifesto para <source> separados (AVIF / WebP)
        $variants = self::collectVariantsByWidth($imageUrl, $mediaId);
        $avifByWidth = $variants['avif'];
        $webpByWidth = $variants['webp'];

        $sourcesHtml = '';
        $effectiveSizes = $sizesAttr !== '' ? $sizesAttr : '(max-width: 1024px) 100vw, 1024px';

        $hasAvif = self::hasAvifVariant($imageUrl, $mediaId);
        if (count($avifByWidth) >= 2) {
            $sourcesHtml .= '<source srcset="' . self::formatSrcsetList($avifByWidth) . '" sizes="' . Security::e($effectiveSizes) . '" type="image/avif">';
        } elseif ($hasAvif && $avifUrl !== $webpUrl) {
            $sourcesHtml .= '<source srcset="' . Security::e($avifUrl) . '" type="image/avif">';
        }

        if (count($webpByWidth) >= 2) {
            $sourcesHtml .= '<source srcset="' . self::formatSrcsetList($webpByWidth) . '" sizes="' . Security::e($effectiveSizes) . '" type="image/webp">';
        }

        if ($sourcesHtml !== '') {
            $picClassAttr = ($pictureClass !== '') ? ' class="' . Security::e($pictureClass) . '"' : '';
            return '<picture' . $picClassAttr . '>' . $sourcesHtml . $imgTag . '</picture>';
        }

        return $imgTag;
    }

    /**
     * Renderiza a tag <link rel="preload" as="image"> alinhada ao <picture> de renderPicture(),
     * usando imagesrcset/imagesizes quando há variantes responsivas para evitar double-download
     * e avisos de preload não utilizado no console do navegador.
     */
    public static function renderHeroPreload(string $imageUrl, ?string $mediaId = null, string $sizes = ''): string
    {
        if (trim($imageUrl) === '') {
            return '';
        }

        $effectiveSizes = $sizes !== '' ? $sizes : '(max-width: 1024px) 100vw, 1024px';
        $variants = self::collectVariantsByWidth($imageUrl, $mediaId);
        $avifByWidth = $variants['avif'];
        $webpByWidth = $variants['webp'];
        $hasAvif = self::hasAvifVariant($imageUrl, $mediaId);
        $avifUrl = self::toAvifUrl($imageUrl);
        $webpUrl = self::toWebpUrl($imageUrl);

        if (count($avifByWidth) >= 2) {
            return '<link rel="preload" as="image" imagesrcset="' . self::formatSrcsetList($avifByWidth) . '" imagesizes="' . Security::e($effectiveSizes) . '" type="image/avif" fetchpriority="high">';
        }

        if ($hasAvif && $avifUrl !== $webpUrl) {
            return '<link rel="preload" as="image" href="' . Security::e($avifUrl) . '" type="image/avif" fetchpriority="high">';
        }

        if (count($webpByWidth) >= 2) {
            return '<link rel="preload" as="image" imagesrcset="' . self::formatSrcsetList($webpByWidth) . '" imagesizes="' . Security::e($effectiveSizes) . '" type="image/webp" fetchpriority="high">';
        }

        return '<link rel="preload" as="image" href="' . Security::e($webpUrl) . '" type="image/webp" fetchpriority="high">';
    }

    /**
     * Coleta URLs de variantes por largura e formato ('avif' e 'webp') a partir do manifesto.
     *
     * @return array{avif: array<int, string>, webp: array<int, string>}
     */
    private static function collectVariantsByWidth(string $imageUrl, ?string $mediaId = null): array
    {
        $avifByWidth = [];
        $webpByWidth = [];
        $manifest = self::getManifestForPath(self::descriptionPath($imageUrl), $mediaId);
        if ($manifest !== null) {
            foreach (self::extractManifestVariants($manifest) as $v) {
                $w = $v['width'];
                if ($w <= 0) {
                    continue;
                }
                $fmt = strtolower($v['format']);
                if ($fmt === 'avif' && !isset($avifByWidth[$w])) {
                    $avifByWidth[$w] = $v['url'];
                } elseif ($fmt === 'webp' && !isset($webpByWidth[$w])) {
                    $webpByWidth[$w] = $v['url'];
                }
            }
        }

        ksort($avifByWidth, SORT_NUMERIC);
        ksort($webpByWidth, SORT_NUMERIC);

        return ['avif' => $avifByWidth, 'webp' => $webpByWidth];
    }

    /**
     * Formata um mapa largura => URL em uma string srcset segura para HTML.
     *
     * @param array<int, string> $byWidth
     */
    private static function formatSrcsetList(array $byWidth): string
    {
        $parts = [];
        foreach ($byWidth as $w => $u) {
            $parts[] = Security::e($u) . " {$w}w";
        }
        return implode(', ', $parts);
    }

    /**
     * Obtém a URL da variante Thumbnail (-thumb.avif ou -thumb.webp, 300x169px) para listagens e painéis leves.
     * Suporta nativamente:
     * 1. Novas imagens com variante -thumb.avif
     * 2. Acervos legados do WordPress com sufixos proporcionais (-300x... ou -299x299)
     * 3. Fallback inteligente e transparente para a imagem original em AVIF
     *
     * @param string $url URL de qualquer variante da imagem
     * @param string $format 'avif' (padrão) ou 'webp'
     * @return string URL apontando diretamente para a melhor versão de miniatura disponível
     */
    public static function toThumbUrl(string $url, string $format = 'avif'): string
    {
        if (empty($url)) {
            return '';
        }

        $targetExt = ($format === 'webp') ? 'webp' : 'avif';

        // Se já tiver -thumb no nome, apenas ajusta a extensão
        if (str_contains($url, '-thumb.')) {
            return ($targetExt === 'webp') ? self::toWebpUrl($url) : self::toAvifUrl($url);
        }

        $staticKey = $url . '|' . $targetExt;
        if (isset(self::$memoryThumbCache[$staticKey])) {
            return self::$memoryThumbCache[$staticKey];
        }

        $cacheKey = 'img_thumb:' . md5($staticKey);
        $cached = ObjectCache::get($cacheKey, 'media');
        if ($cached !== false && is_string($cached)) {
            self::$memoryThumbCache[$staticKey] = $cached;
            return $cached;
        }

        // Gera candidato padrão SpeedPress: -thumb.avif
        $replaced = preg_replace('~-(1024|1920)\.(webp|avif|jpe?g|png)$~i', "-thumb.{$targetExt}", $url);
        if ($replaced === null || $replaced === $url) {
            $replaced = preg_replace('~\.(webp|avif|jpe?g|png)$~i', "-thumb.{$targetExt}", $url);
        }

        $candidate = $replaced ?? $url;

        // Verificar existência física no sistema de arquivos para compatibilidade híbrida
        $docRoot = (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : ($GLOBALS['config']['paths']['public'] ?? (dirname(__DIR__) . '/public'));
        $candidatePath = rtrim($docRoot, '/\\') . '/' . ltrim($candidate, '/\\');

        $resolved = '';
        if (file_exists($candidatePath)) {
            $resolved = $candidate;
        } else {
            // Substituir o scan de diretório por checagens determinísticas via file_exists()
            $dir = dirname($candidatePath);
            $pathInfo = pathinfo($candidatePath);
            $baseWithoutThumb = preg_replace('~-thumb$~', '', $pathInfo['filename']);
            $urlDir = dirname($candidate);

            // Testar variantes proporcionais/quadradas comuns do WordPress via checagem direta O(1)
            $legacyPatterns = [
                "-300x169.{$targetExt}",
                "-299x299.{$targetExt}",
                "-300x200.{$targetExt}",
                "-300x300.{$targetExt}",
            ];
            foreach ($legacyPatterns as $suffix) {
                $testPath = $dir . '/' . $baseWithoutThumb . $suffix;
                if (file_exists($testPath)) {
                    $resolved = $urlDir . '/' . $baseWithoutThumb . $suffix;
                    break;
                }
            }

            // Se não encontrou no disco, consulta o manifesto em memória ou no banco para obter variante registrada
            if ($resolved === '') {
                $path = self::descriptionPath($url);
                $manifest = self::getManifestForPath($path);
                $thumbCand = self::findThumbnailInManifest($manifest, $targetExt);
                if ($thumbCand !== null && !empty($thumbCand['url'])) {
                    $resolved = $thumbCand['url'];
                }
            }
        }

        // Fallback transparente: retorna a imagem original em AVIF
        if ($resolved === '') {
            $resolved = self::toAvifUrl($url);
        }

        ObjectCache::set($cacheKey, (string)$resolved, 'media', 86400);
        self::$memoryThumbCache[$staticKey] = (string)$resolved;
        return (string)$resolved;
    }

    /**
     * Obtém a URL da variante Intermediária / 1024px (-1024.avif ou -1024.webp) para destaques e hero.
     *
     * @param string $url URL de qualquer variante da imagem
     * @param string $format 'avif' (padrão) ou 'webp'
     * @return string URL apontando para a versão intermediária (1024px) ou fallback
     */
    public static function toIntermediateUrl(string $url, string $format = 'avif'): string
    {
        if (empty($url)) {
            return '';
        }

        $targetExt = ($format === 'webp') ? 'webp' : 'avif';

        if (str_contains($url, '-1024.')) {
            return ($targetExt === 'webp') ? self::toWebpUrl($url) : self::toAvifUrl($url);
        }

        $staticKey = $url . '|' . $targetExt;
        if (isset(self::$memoryIntermediateCache[$staticKey])) {
            return self::$memoryIntermediateCache[$staticKey];
        }

        $cacheKey = 'img_inter:' . md5($staticKey);
        $cached = ObjectCache::get($cacheKey, 'media');
        if ($cached !== false && is_string($cached)) {
            self::$memoryIntermediateCache[$staticKey] = $cached;
            return $cached;
        }

        $replaced = preg_replace('~-(thumb|1920)\.(webp|avif|jpe?g|png)$~i', "-1024.{$targetExt}", $url);
        if ($replaced === null || $replaced === $url) {
            $replaced = preg_replace('~\.(webp|avif|jpe?g|png)$~i', "-1024.{$targetExt}", $url);
        }

        $candidate = $replaced ?? $url;

        $docRoot = (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : ($GLOBALS['config']['paths']['public'] ?? (dirname(__DIR__) . '/public'));
        $candidatePath = rtrim($docRoot, '/\\') . '/' . ltrim($candidate, '/\\');

        $resolved = '';
        if (file_exists($candidatePath)) {
            $resolved = $candidate;
        } else {
            $path = self::descriptionPath($url);
            $manifest = self::getManifestForPath($path);
            $interCand = self::findIntermediateInManifest($manifest, $targetExt);
            if ($interCand !== null && !empty($interCand['url'])) {
                $resolved = $interCand['url'];
            }
        }

        if ($resolved === '') {
            $resolved = self::toAvifUrl($url);
        }

        ObjectCache::set($cacheKey, (string)$resolved, 'media', 86400);
        self::$memoryIntermediateCache[$staticKey] = (string)$resolved;
        return (string)$resolved;
    }

    /**
     * Limpa o cache estático em memória da requisição (útil para testes unitários).
     */
    public static function clearMemoryCache(): void
    {
        self::$memoryDescCache = [];
        self::$memoryThumbCache = [];
        self::$memoryIntermediateCache = [];
        self::$memoryManifestCache = [];
        self::$memoryCardCache = [];
        self::$memoryAvifExistsCache = [];
    }

    /** Resolve os metadados atuais; o segundo argumento preserva a API existente. */
    public static function getImageDescription(string $imageUrl, ?string $fallbackAlt = null, ?string $mediaId = null): string
    {
        $trimmedFallback = trim((string)$fallbackAlt);
        if ($trimmedFallback !== '') {
            return $trimmedFallback;
        }
        $path = self::descriptionPath($imageUrl);
        if ($path === '') {
            return '';
        }
        // O ID faz parte da chave para não reutilizar uma resolução sem vínculo confiável.
        $key = $path . '|' . ($mediaId ?? '');
        self::loadDescriptions([$key => ['path' => $path, 'id' => $mediaId ?? '']]);
        return self::$memoryDescCache[$key];
    }

    /**
     * Pré-carrega metadados e descrições em lote para eliminação de queries N+1 (AUD-PERF-04).
     * Suporta array de strings (URLs) e array de estruturas com pares ['url' => ..., 'id' => ...].
     *
     * @param array<int|string, string|array{url?: string, path?: string, id?: string|null, featured_image?: string, featured_media_id?: string|null}> $images
     */
    public static function preloadDescriptions(array $images): void
    {
        $requests = [];
        foreach ($images as $item) {
            $url = null;
            $mediaId = '';

            if (is_string($item)) {
                $url = $item;
            } elseif (is_array($item)) {
                $url = (string)($item['url'] ?? $item['path'] ?? $item['featured_image'] ?? '');
                $mediaId = (string)($item['id'] ?? $item['media_id'] ?? $item['featured_media_id'] ?? '');
            }

            if ($url !== null && ($path = self::descriptionPath($url)) !== '') {
                $requests[$path . '|' . $mediaId] = ['path' => $path, 'id' => $mediaId];
                // Registra também chave sem ID para garantir hit caso quem consulte não passe ID
                if ($mediaId !== '') {
                    $requests[$path . '|'] = ['path' => $path, 'id' => $mediaId];
                }
            }
        }

        if (empty($requests)) {
            return;
        }

        foreach (array_chunk($requests, 100, true) as $chunk) {
            self::loadDescriptions($chunk);
        }
    }

    /**
     * Retorna estrutura de dados para renderização otimizada de cards responsivos.
     * Inclui src da miniatura, srcset com variantes reais e larguras comprovadas,
     * tamanhos responsivos e descrição textual com fallback para o título.
     *
     * @return array{src: string, srcset: string, sizes: string, alt: string, title: string}
     */
    public static function getResponsiveCardData(string $imageUrl, string $title, ?string $mediaId = null): array
    {
        if (empty($imageUrl)) {
            return [
                'src' => '',
                'srcset' => '',
                'sizes' => '',
                'alt' => $title,
                'title' => $title,
            ];
        }

        $staticKey = $imageUrl . '|' . ($mediaId ?? '');
        if (isset(self::$memoryCardCache[$staticKey])) {
            $data = self::$memoryCardCache[$staticKey];
            $data['title'] = $title;
            if (empty($data['alt'])) {
                $data['alt'] = $title;
            }
            return $data;
        }

        $cacheKey = 'img_card_data_v2:' . md5($staticKey);
        $cached = ObjectCache::get($cacheKey, 'media');
        if (is_array($cached) && !empty($cached['src'])) {
            $normalizedCached = [
                'src' => (string)$cached['src'],
                'srcset' => (string)($cached['srcset'] ?? ''),
                'sizes' => (string)($cached['sizes'] ?? ''),
                'alt' => (string)($cached['alt'] ?? ''),
                'title' => $title,
            ];
            if ($normalizedCached['alt'] === '') {
                $normalizedCached['alt'] = $title;
            }
            self::$memoryCardCache[$staticKey] = $normalizedCached;
            return $normalizedCached;
        }

        $desc = self::getImageDescription($imageUrl, null, $mediaId);
        $alt = ($desc !== '') ? $desc : $title;

        $path = self::descriptionPath($imageUrl);
        $manifest = self::getManifestForPath($path, $mediaId);

        $thumbCand = self::findThumbnailInManifest($manifest, 'avif');
        $thumbUrl = ($thumbCand !== null && !empty($thumbCand['url'])) ? $thumbCand['url'] : self::toThumbUrl($imageUrl);

        $interCand = self::findIntermediateInManifest($manifest, 'avif');
        $interUrl = ($interCand !== null && !empty($interCand['url'])) ? $interCand['url'] : self::toIntermediateUrl($imageUrl);

        $avifByWidth = [];
        $webpByWidth = [];
        if ($manifest !== null) {
            $allVars = self::extractManifestVariants($manifest);
            foreach ($allVars as $v) {
                $w = $v['width'];
                if ($w > 0 && $w <= 1200) {
                    $fmt = strtolower($v['format']);
                    if ($fmt === 'avif' && !isset($avifByWidth[$w])) {
                        $avifByWidth[$w] = $v['url'];
                    } elseif ($fmt === 'webp' && !isset($webpByWidth[$w])) {
                        $webpByWidth[$w] = $v['url'];
                    }
                }
            }
        }

        if ($thumbCand !== null && !empty($thumbCand['width']) && $thumbCand['width'] > 0) {
            $w = (int)$thumbCand['width'];
            $fmt = strtolower($thumbCand['format']);
            if ($fmt === 'avif' && !isset($avifByWidth[$w])) {
                $avifByWidth[$w] = $thumbUrl;
            } elseif ($fmt === 'webp' && !isset($webpByWidth[$w])) {
                $webpByWidth[$w] = $thumbUrl;
            }
        }
        if ($interCand !== null && !empty($interCand['width']) && $interCand['width'] > 0 && $interUrl !== $thumbUrl) {
            $w = (int)$interCand['width'];
            $fmt = strtolower($interCand['format']);
            if ($fmt === 'avif' && !isset($avifByWidth[$w])) {
                $avifByWidth[$w] = $interUrl;
            } elseif ($fmt === 'webp' && !isset($webpByWidth[$w])) {
                $webpByWidth[$w] = $interUrl;
            }
        }

        // Seleciona apenas um formato homogêneo para o srcset (nunca mistura .avif com .webp no mesmo atributo)
        $variantsByWidth = [];
        if (count($avifByWidth) >= 2) {
            foreach ($avifByWidth as $w => $u) {
                $variantsByWidth[$w] = ['url' => $u, 'priority' => 3];
            }
        } elseif (count($webpByWidth) >= 2) {
            foreach ($webpByWidth as $w => $u) {
                $variantsByWidth[$w] = ['url' => $u, 'priority' => 2];
            }
        }

        // Se o manifesto não cobriu ao menos duas larguras distintas, inspeciona os arquivos físicos
        if (count($variantsByWidth) < 2 && !empty($thumbUrl)) {
            $docRoot = (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : ($GLOBALS['config']['paths']['public'] ?? (dirname(__DIR__) . '/public'));
            $thumbPath = rtrim($docRoot, '/\\') . '/' . ltrim($thumbUrl, '/\\');
            if (file_exists($thumbPath)) {
                $size = @getimagesize($thumbPath);
                if ($size && !empty($size[0])) {
                    $w = (int)$size[0];
                    if (!isset($variantsByWidth[$w])) {
                        $variantsByWidth[$w] = ['url' => $thumbUrl, 'priority' => 1];
                    }
                }
            }

            if (!empty($interUrl) && $interUrl !== $thumbUrl) {
                $interPath = rtrim($docRoot, '/\\') . '/' . ltrim($interUrl, '/\\');
                if (file_exists($interPath)) {
                    $size = @getimagesize($interPath);
                    if ($size && !empty($size[0])) {
                        $w = (int)$size[0];
                        if (!isset($variantsByWidth[$w])) {
                            $variantsByWidth[$w] = ['url' => $interUrl, 'priority' => 1];
                        }
                    }
                }
            }
        }

        // Só gera srcset se houver ao menos 2 larguras distintas comprovadas (garante descritores de largura únicos)
        $srcsetParts = [];
        if (count($variantsByWidth) >= 2) {
            ksort($variantsByWidth, SORT_NUMERIC);
            foreach ($variantsByWidth as $width => $entry) {
                $srcsetParts[] = "{$entry['url']} {$width}w";
            }
        }

        $srcsetString = implode(', ', $srcsetParts);
        $sizesString = !empty($srcsetString) ? '(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 380px' : '';

        $result = [
            'src' => $thumbUrl,
            'srcset' => $srcsetString,
            'sizes' => $sizesString,
            'alt' => $alt,
            'title' => $title,
        ];

        ObjectCache::set($cacheKey, $result, 'media', 86400);
        self::$memoryCardCache[$staticKey] = $result;

        return $result;
    }

    public static function setMemoryManifest(string $path, array $manifest): void
    {
        $cleanPath = ltrim((string)(parse_url($path, PHP_URL_PATH) ?? $path), '/');
        self::$memoryManifestCache[$cleanPath] = $manifest;
    }

    public static function getManifestForPath(string $path, ?string $mediaId = null): ?array
    {
        $cleanPath = ltrim((string)(parse_url($path, PHP_URL_PATH) ?? $path), '/');
        if (isset(self::$memoryManifestCache[$cleanPath])) {
            return self::$memoryManifestCache[$cleanPath];
        }
        if (!empty($mediaId) && isset(self::$memoryManifestCache[$mediaId])) {
            return self::$memoryManifestCache[$mediaId];
        }
        try {
            $manifestRow = Database::fetchOne(
                "SELECT m.variants_manifest 
                 FROM media_variants mv 
                 JOIN media m ON m.id = mv.media_id 
                 WHERE mv.url_path = ? LIMIT 1",
                [$cleanPath]
            );
            if (!empty($manifestRow['variants_manifest'])) {
                $decoded = json_decode((string)$manifestRow['variants_manifest'], true);
                if (is_array($decoded)) {
                    self::$memoryManifestCache[$cleanPath] = $decoded;
                    return $decoded;
                }
            }
        } catch (\Throwable) {}

        if (!empty($mediaId)) {
            try {
                $mRow = Database::fetchOne("SELECT variants_manifest FROM media WHERE id = ? LIMIT 1", [$mediaId]);
                if (!empty($mRow['variants_manifest'])) {
                    $decoded = json_decode((string)$mRow['variants_manifest'], true);
                    if (is_array($decoded)) {
                        self::$memoryManifestCache[$cleanPath] = $decoded;
                        return $decoded;
                    }
                }
            } catch (\Throwable) {}
        }
        return null;
    }

    /**
     * Extrai variantes normalizadas de um manifesto (seja estruturado por tipo ou por dimensões legadas).
     *
     * @return array<int, array{key: string, url: string, width: int, format: string}>
     */
    public static function extractManifestVariants(?array $manifest): array
    {
        if (empty($manifest)) {
            return [];
        }
        $rawList = (isset($manifest['variants']) && is_array($manifest['variants'])) 
            ? $manifest['variants'] 
            : $manifest;

        $extracted = [];
        foreach ($rawList as $key => $item) {
            $strKey = (string)$key;
            if (!is_array($item)) {
                if (is_string($item) && $item !== '') {
                    $extracted[] = [
                        'key' => $strKey,
                        'url' => '/' . ltrim($item, '/'),
                        'width' => 0,
                        'format' => strtolower(pathinfo($item, PATHINFO_EXTENSION)),
                    ];
                }
                continue;
            }
            if (!empty($item['url'])) {
                $extracted[] = [
                    'key' => $strKey,
                    'url' => '/' . ltrim((string)$item['url'], '/'),
                    'width' => (int)($item['width'] ?? 0),
                    'format' => strtolower(pathinfo((string)$item['url'], PATHINFO_EXTENSION)),
                ];
            }
            foreach (['avif', 'webp', 'jpg', 'jpeg', 'png'] as $fmt) {
                if (isset($item[$fmt]) && is_array($item[$fmt]) && !empty($item[$fmt]['url'])) {
                    $extracted[] = [
                        'key' => $strKey,
                        'url' => '/' . ltrim((string)$item[$fmt]['url'], '/'),
                        'width' => (int)($item[$fmt]['width'] ?? 0),
                        'format' => $fmt,
                    ];
                }
            }
        }
        return $extracted;
    }

    /**
     * Localiza a melhor miniatura no manifesto.
     */
    public static function findThumbnailInManifest(?array $manifest, string $preferredFormat = 'avif'): ?array
    {
        $variants = self::extractManifestVariants($manifest);
        if (empty($variants)) {
            return null;
        }

        $candidates = [];
        foreach ($variants as $v) {
            $isThumbKey = in_array(strtolower($v['key']), ['thumb', 'thumbnail'], true);
            $isThumbDim = ($v['width'] > 0 && $v['width'] <= 500);
            $hasThumbPattern = (bool)preg_match('~(-thumb|-\d+x\d+)\.~i', $v['url']);
            if ($isThumbKey || $isThumbDim || str_contains($v['key'], 'x') || $hasThumbPattern) {
                if ($v['width'] > 600) {
                    continue;
                }
                $candidates[] = $v;
            }
        }

        if (empty($candidates)) {
            foreach ($variants as $v) {
                if ($v['width'] > 0 && $v['width'] <= 600) {
                    $candidates[] = $v;
                }
            }
        }

        if (empty($candidates)) {
            return null;
        }

        foreach ($candidates as $cand) {
            if ($cand['format'] === $preferredFormat) {
                return $cand;
            }
        }

        if ($preferredFormat === 'avif') {
            foreach ($candidates as $cand) {
                if ($cand['format'] === 'webp') {
                    return $cand;
                }
            }
        }

        return $candidates[0];
    }

    /**
     * Localiza a melhor variante intermediária no manifesto.
     */
    public static function findIntermediateInManifest(?array $manifest, string $preferredFormat = 'avif'): ?array
    {
        $variants = self::extractManifestVariants($manifest);
        if (empty($variants)) {
            return null;
        }

        $candidates = [];
        foreach ($variants as $v) {
            $isInterKey = in_array(strtolower($v['key']), ['intermediate', 'medium', '1024'], true);
            $isInterDim = ($v['width'] >= 600 && $v['width'] <= 1400);
            if ($isInterKey || $isInterDim || str_contains($v['url'], '-1024')) {
                $candidates[] = $v;
            }
        }

        if (empty($candidates)) {
            return null;
        }

        foreach ($candidates as $cand) {
            if ($cand['format'] === $preferredFormat) {
                return $cand;
            }
        }

        if ($preferredFormat === 'avif') {
            foreach ($candidates as $cand) {
                if ($cand['format'] === 'webp') {
                    return $cand;
                }
            }
        }

        return $candidates[0];
    }

    private static function descriptionPath(string $url): string
    {
        return ltrim((string)(parse_url($url, PHP_URL_PATH) ?? $url), '/');
    }

    private static function descriptionStem(string $path): string
    {
        return (string)preg_replace('~-(1024|1920|thumb|\d+x\d+)$~i', '', pathinfo($path, PATHINFO_FILENAME));
    }

    private static function filenameDescription(string $path): string
    {
        $stem = self::descriptionStem($path);
        return $stem !== '' && !preg_match('/^(image|img|dsc|whatsapp|foto|\d+)$/i', $stem)
            ? trim(ucwords(str_replace(['-', '_'], ' ', $stem))) : '';
    }

    private static function mediaDescription(array $media): string
    {
        foreach (['alt_text', 'caption', 'ai_tags'] as $field) {
            $text = trim((string)($media[$field] ?? ''));
            if ($text !== '') {
                return $text;
            }
        }
        return self::filenameDescription((string)($media['original_name'] ?? ''));
    }

    /** Confirma pasta e nome base no manifesto antes de aceitar ID ou nome alternativo. */
    private static function manifestMatches(array $media, string $path): bool
    {
        $manifest = json_decode((string)($media['variants_manifest'] ?? ''), true);
        if (!is_array($manifest)) {
            return false;
        }
        $matches = false;
        array_walk_recursive($manifest, static function ($value) use ($path, &$matches): void {
            if (is_string($value) && str_contains($value, 'uploads/')) {
                $candidate = self::descriptionPath($value);
                if (dirname($candidate) === dirname($path)
                    && self::descriptionStem($candidate) === self::descriptionStem($path)) {
                    $matches = true;
                }
            }
        });
        return $matches;
    }

    private static function loadDescriptions(array $requests): void
    {
        $needed = [];
        foreach ($requests as $key => $request) {
            if (!array_key_exists($key, self::$memoryDescCache)) {
                $needed[$key] = $request;
            }
        }
        if (!$needed) {
            return;
        }

        // Mapear chaves de cache: cacheKey => logical key
        $cacheKeys = [];
        foreach ($needed as $key => $request) {
            $cacheKeys['media_desc:v2:' . md5($key)] = $key;
        }

        // Busca em lote no ObjectCache em um único comando atômico
        $cachedValues = ObjectCache::mGet(array_keys($cacheKeys), 'media');

        $pending = [];
        foreach ($needed as $key => $request) {
            $cacheKey = 'media_desc:v2:' . md5($key);
            $cached = $cachedValues[$cacheKey] ?? false;
            if (is_string($cached)) {
                self::$memoryDescCache[$key] = $cached;
            } else {
                $pending[$key] = $request;
            }
        }
        if (!$pending) {
            return;
        }
        $resolved = [];
        try {
            $paths = array_values(array_unique(array_column($pending, 'path')));
            $marks = implode(',', array_fill(0, count($paths), '?'));
            $rows = Database::fetchAll(
                "SELECT mv.url_path, m.id, m.alt_text, m.caption, m.ai_tags, m.original_name, m.variants_manifest
                 FROM media_variants mv JOIN media m ON m.id = mv.media_id
                 WHERE mv.url_path IN ({$marks})", $paths
            );
            $byPath = array_column($rows, null, 'url_path');

            // Estágio 1: Correspondência direta em media_variants (O(1))
            $stage2Requests = [];
            foreach ($pending as $key => $request) {
                $path = $request['path'];
                if (isset($byPath[$path])) {
                    $vm = $byPath[$path];
                    if (!empty($vm['variants_manifest'])) {
                        $manifest = json_decode((string)$vm['variants_manifest'], true);
                        if (is_array($manifest)) {
                            self::$memoryManifestCache[$path] = $manifest;
                        }
                    }
                    if ($request['id'] === '' || (string)$vm['id'] === (string)$request['id']) {
                        $resolved[$key] = self::mediaDescription($vm);
                        continue;
                    }
                }
                $stage2Requests[$key] = $request;
            }

            // Estágio 2: Busca por Chave Primária (PK lookup O(1) em media WHERE id IN (...))
            $stage3Requests = [];
            $stage2Ids = [];
            foreach ($stage2Requests as $request) {
                if ($request['id'] !== '') {
                    $stage2Ids[] = $request['id'];
                }
            }
            $stage2Ids = array_values(array_unique($stage2Ids));
            $mediaById = [];
            if (!empty($stage2Ids)) {
                $idMarks = implode(',', array_fill(0, count($stage2Ids), '?'));
                $idRows = Database::fetchAll(
                    "SELECT id, alt_text, caption, ai_tags, original_name, variants_manifest FROM media WHERE id IN ({$idMarks})",
                    $stage2Ids
                );
                $mediaById = array_column($idRows, null, 'id');
            }

            foreach ($stage2Requests as $key => $request) {
                $path = $request['path'];
                $reqId = $request['id'];

                if ($reqId !== '') {
                    $candidate = $mediaById[$reqId] ?? null;
                    if ($candidate !== null && self::manifestMatches($candidate, $path)) {
                        if (!empty($candidate['variants_manifest'])) {
                            $manifest = json_decode((string)$candidate['variants_manifest'], true);
                            if (is_array($manifest)) {
                                self::$memoryManifestCache[$path] = $manifest;
                            }
                        }
                        $resolved[$key] = self::mediaDescription($candidate);
                        continue;
                    }
                    if (isset($byPath[$path])) {
                        $resolved[$key] = self::mediaDescription($byPath[$path]);
                        continue;
                    }
                }

                $stage3Requests[$key] = $request;
            }

            // Estágio 3: Busca residual por original_name para itens verdadeiramente órfãos
            if (!empty($stage3Requests)) {
                $names = [];
                foreach ($stage3Requests as $request) {
                    $names[] = basename($request['path']);
                    foreach (['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'] as $extension) {
                        $names[] = self::descriptionStem($request['path']) . '.' . $extension;
                    }
                }
                $names = array_values(array_unique($names));
                $nameMarks = implode(',', array_fill(0, count($names), '?'));
                $candidates = Database::fetchAll(
                    "SELECT id, alt_text, caption, ai_tags, original_name, variants_manifest FROM media WHERE original_name IN ({$nameMarks})",
                    $names
                );

                foreach ($stage3Requests as $key => $request) {
                    $path = $request['path'];
                    $media = $byPath[$path] ?? null;
                    $matches = [];
                    foreach ($candidates as $candidate) {
                        if (self::manifestMatches($candidate, $path)) {
                            if ($request['id'] !== '' && (string)$candidate['id'] === (string)$request['id']) {
                                $media = $candidate;
                                $matches = [];
                                break;
                            }
                            $matches[$candidate['id']] = $candidate;
                        }
                    }
                    if (!$media && count($matches) === 1) {
                        $media = reset($matches);
                    }
                    if ($media) {
                        if (!empty($media['variants_manifest'])) {
                            $manifest = json_decode((string)$media['variants_manifest'], true);
                            if (is_array($manifest)) {
                                self::$memoryManifestCache[$path] = $manifest;
                            }
                        }
                        $resolved[$key] = self::mediaDescription($media);
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[ImageProcessor Description Error] ' . $e->getMessage());
        }
        $itemsToCache = [];
        foreach ($pending as $key => $request) {
            $description = $resolved[$key] ?? self::filenameDescription($request['path']);
            self::$memoryDescCache[$key] = $description;
            // Falhas e vínculos ausentes não podem envenenar o cache persistente.
            if (array_key_exists($key, $resolved)) {
                $itemsToCache['media_desc:v2:' . md5($key)] = $description;
            }
        }
        if (!empty($itemsToCache)) {
            ObjectCache::setMultiple($itemsToCache, 'media', 86400);
        }
    }

    /** Invalida metadados e agenda a purga das páginas canônicas que exibem a mídia. */
    public static function invalidateMediaMetadata(string $mediaId): void
    {
        self::clearMemoryCache();
        ObjectCache::flushGroup('media');
        try {
            $media = Database::fetchOne('SELECT variants_manifest FROM media WHERE id = ?', [$mediaId]);
            $paths = [];
            $manifest = json_decode((string)($media['variants_manifest'] ?? ''), true) ?? [];
            array_walk_recursive($manifest, static function ($value) use (&$paths): void {
                if (is_string($value) && str_contains($value, 'uploads/')) {
                    $path = self::descriptionPath($value);
                    $paths[] = '/' . $path;
                    $paths[] = $path;
                    $paths[] = $value;
                }
            });
            $paths = array_values(array_unique($paths));
            $params = [$mediaId, $mediaId];
            $condition = 'featured_media_id = ? OR id IN (SELECT post_id FROM media_refs WHERE media_id = ?)';
            if ($paths) {
                $condition .= ' OR featured_image IN (' . implode(',', array_fill(0, count($paths), '?')) . ')';
                $params = array_merge($params, $paths);
            }
            $posts = Database::fetchAll("SELECT slug, category, tags FROM posts WHERE {$condition}", $params);
            $urls = ['/', '/blog/'];
            $nowUtc = gmdate('Y-m-d H:i:s');
            $count = (int)Database::fetchValue("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ?", [$nowUtc]);
            // Limitar a purga de paginações às primeiras páginas (secundárias possuem TTL natural de 5 min)
            $maxPages = min(3, (int)ceil($count / 12));
            for ($page = 2; $page <= $maxPages; $page++) {
                $urls[] = '/page/' . $page . '/';
                $urls[] = '/blog/page/' . $page . '/';
            }
            foreach (array_unique(array_column($posts, 'category')) as $category) {
                // Outras notícias da categoria podem exibir a foto nos relacionados (limite aos mais recentes).
                $siblings = Database::fetchAll(
                    "SELECT slug FROM posts WHERE category = ? AND status = 'published' AND published_at <= ? ORDER BY published_at DESC LIMIT 8",
                    [$category, $nowUtc]
                );
                foreach ($siblings as $sibling) {
                    $urls[] = '/' . $sibling['slug'] . '/';
                }
                $urls[] = '/categoria/' . $category . '/';
                $catCount = (int)Database::fetchValue(
                    "SELECT COUNT(*) FROM posts WHERE category = ? AND status = 'published' AND published_at <= ?",
                    [$category, $nowUtc]
                );
                $maxCatPages = min(3, (int)ceil($catCount / 12));
                for ($page = 2; $page <= $maxCatPages; $page++) {
                    $urls[] = '/categoria/' . $category . '/page/' . $page . '/';
                }
            }
            $processedTags = [];
            foreach ($posts as $post) {
                $urls[] = '/' . $post['slug'] . '/';
                foreach (explode(',', (string)$post['tags']) as $tag) {
                    $slug = Security::slugify(trim($tag));
                    if ($slug !== '' && !isset($processedTags[$slug])) {
                        $processedTags[$slug] = true;
                        $urls[] = '/tag/' . $slug . '/';
                        $cleanTag = str_replace('-', ' ', $slug);
                        if (Database::getDriver() === 'sqlite') {
                            $tagWhere = "(',' || REPLACE(REPLACE(COALESCE(tags, ''), ', ', ','), ' ,', ',') || ',') LIKE ?";
                            $tagParams = ['%,' . Security::escapeLike($cleanTag) . ',%'];
                        } else {
                            $tagWhere = "FIND_IN_SET(?, REPLACE(COALESCE(tags, ''), ', ', ',')) > 0";
                            $tagParams = [$cleanTag];
                        }
                        $tagCount = (int)Database::fetchValue(
                            "SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= ? AND {$tagWhere}",
                            array_merge([$nowUtc], $tagParams)
                        );
                        $maxTagPages = min(3, (int)ceil($tagCount / 12));
                        for ($page = 2; $page <= $maxTagPages; $page++) {
                            $urls[] = '/tag/' . $slug . '/page/' . $page . '/';
                        }
                    }
                }
            }
            if ($paths) {
                $marks = implode(',', array_fill(0, count($paths), '?'));
                foreach (Database::fetchAll("SELECT slug FROM pages WHERE featured_image IN ({$marks})", $paths) as $page) {
                    $urls[] = '/' . $page['slug'] . '/';
                }
            }
            $cache = new CacheManager();
            $urls = array_values(array_unique($urls));
            $jobId = $cache->recordPurgeJob(null, 'media_metadata', $urls);
            // Lotes grandes ficam com o worker para não bloquear a edição da mídia.
            if (count($urls) <= 30) {
                $purgeResults = $cache->purgeUrls($urls);
                if ($jobId > 0 && (empty($purgeResults) || !in_array(false, $purgeResults, true))) {
                    $cache->completePurgeJob($jobId);
                }
            }
        } catch (\Throwable $e) {
            error_log('[ImageProcessor Metadata Purge Error] ' . $e->getMessage());
        }
    }

    /**
     * Processa um arquivo enviado via upload ($_FILES).
     *
     * @param string $tmpFilePath Caminho temporário do arquivo
     * @param string $originalName Nome original do arquivo enviado
     * @return array Manifesto de variantes geradas
     */
    public function processUpload(string $tmpFilePath, string $originalName): array
    {
        // 0. Elevar temporariamente os limites de execução e memória para manipulação de bitmaps pesados
        $currentLimit = ini_get('memory_limit');
        if ($currentLimit !== false && $currentLimit !== '-1') {
            $bytes = self::parseMemoryBytes((string)$currentLimit);
            if ($bytes < 512 * 1024 * 1024) {
                @ini_set('memory_limit', '512M');
            }
        }
        @set_time_limit(120);

        // 1. Verificação de existência e tamanho
        if (!file_exists($tmpFilePath) || filesize($tmpFilePath) <= 0) {
            throw new RuntimeException("Arquivo de upload vazio ou inválido.", 400);
        }

        $fileSize = filesize($tmpFilePath);
        if ($fileSize > $this->maxFileSize) {
            throw new RuntimeException("O arquivo excede o limite máximo permitido de 8 MiB.", 413);
        }

        // 2. Validação Real do MIME Type via finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new RuntimeException("Falha ao inicializar extensão fileinfo para validação de MIME.", 500);
        }
        $mime = finfo_file($finfo, $tmpFilePath);
        unset($finfo);

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
        if (!in_array($mime, $allowedMimes, true)) {
            throw new RuntimeException("Formato de imagem não suportado ({$mime}).", 415);
        }

        // 3. Inspeção de dimensões e pixels antes de alocar memória
        $imageInfo = @getimagesize($tmpFilePath);
        if (!$imageInfo) {
            throw new RuntimeException("Não foi possível decodificar os metadados da imagem.", 415);
        }

        $origWidth = (int)$imageInfo[0];
        $origHeight = (int)$imageInfo[1];

        if ($origWidth > $this->maxDimension || $origHeight > $this->maxDimension) {
            throw new RuntimeException("Dimensões da imagem excedem o limite de {$this->maxDimension}px por lado.", 413);
        }

        if (($origWidth * $origHeight) > $this->maxPixels) {
            throw new RuntimeException("Resolução da imagem excede o limite de 12 Megapixels.", 413);
        }

        // 4. Carregamento do recurso GD de acordo com o formato
        $source = $this->loadSourceImage($tmpFilePath, $mime);
        if (!$source) {
            throw new RuntimeException("Falha ao decodificar imagem para processamento.", 415);
        }

        // 5. Preparação de diretórios de destino: /public/uploads/{ano}/{mes}/
        $year = gmdate('Y');
        $month = gmdate('m');
        $relativeDir = "/uploads/{$year}/{$month}";
        $targetDir = "{$this->uploadDir}/{$year}/{$month}";

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
            @chmod($targetDir, 0775);
        }
        if (!is_dir($this->stagingDir)) {
            @mkdir($this->stagingDir, 0775, true);
            @chmod($this->stagingDir, 0775);
        }

        // Gerar identificador único de catálogo (media_id)
        $mediaId = bin2hex(random_bytes(16));

        // Gerar nome base semântico preservando o nome original do arquivo
        $pathInfo = pathinfo($originalName);
        $rawBaseName = $pathInfo['filename'] ?? 'imagem';
        $cleanSlug = Security::slugify($rawBaseName);
        if (empty($cleanSlug)) {
            $cleanSlug = 'imagem';
        }
        $cleanSlug = rtrim(mb_substr($cleanSlug, 0, 100), '-');

        // Nome base físico exclusivo por mídia combinando o slug semântico com token de entropia do media_id (CH-01)
        $shortToken = substr($mediaId, 0, 8);
        $fileBase = "{$cleanSlug}-{$shortToken}";
        $counter = 1;
        while (
            file_exists("{$targetDir}/{$fileBase}.webp") || 
            file_exists("{$targetDir}/{$fileBase}.avif") || 
            file_exists("{$targetDir}/{$fileBase}-1024.webp") || 
            file_exists("{$targetDir}/{$fileBase}-1024.avif") || 
            file_exists("{$targetDir}/{$fileBase}-thumb.webp") || 
            file_exists("{$targetDir}/{$fileBase}-thumb.avif") || 
            file_exists("{$targetDir}/{$fileBase}-1920.webp") || 
            file_exists("{$targetDir}/{$fileBase}-1920.avif") ||
            file_exists("{$targetDir}/{$fileBase}-16x9.webp") ||
            file_exists("{$targetDir}/{$fileBase}-4x3.webp") ||
            file_exists("{$targetDir}/{$fileBase}-1x1.webp")
        ) {
            $fileBase = "{$cleanSlug}-{$shortToken}-{$counter}";
            $counter++;
        }

        $canAvif = function_exists('imageavif');

        // Sanitizar nome original para prevenir injeção em metadados
        $sanitizedOriginalName = mb_substr(trim(strip_tags($originalName)), 0, 200);
        if ($sanitizedOriginalName === '') {
            $sanitizedOriginalName = 'imagem.jpg';
        }

        $manifest = [
            'media_id' => $mediaId,
            'original_name' => $sanitizedOriginalName,
            'original_width' => $origWidth,
            'original_height' => $origHeight,
            'mime_type' => $mime,
            'variants' => [],
        ];

        try {
            // Definição das 3 resoluções padronizadas
            // A imagem original/full não recebe sufixo de resolução (fica apenas o nome original)
            // As variantes intermediária e miniatura recebem -1024 e -thumb
            $specs = [
                'full' => ['max_w' => 1920, 'suffix' => '', 'crop' => false],
                'intermediate' => ['max_w' => 1024, 'suffix' => '1024', 'crop' => false],
                'thumb' => ['max_w' => 300, 'max_h' => 169, 'suffix' => 'thumb', 'crop' => true],
            ];

            foreach ($specs as $key => $spec) {
                // Redimensionar recurso GD
                $resized = $spec['crop']
                    ? $this->cropThumbnail($source, $origWidth, $origHeight, $spec['max_w'], $spec['max_h'])
                    : $this->scaleProportional($source, $origWidth, $origHeight, $spec['max_w']);

                $w = imagesx($resized);
                $h = imagesy($resized);

                $suffixPart = empty($spec['suffix']) ? '' : "-{$spec['suffix']}";

                // Geração do WebP Obrigatório com staging isolado por operação (evita concorrência)
                $webpFilename = "{$fileBase}{$suffixPart}.webp";
                $webpStaging = "{$this->stagingDir}/{$mediaId}_{$webpFilename}";
                $webpTarget = "{$targetDir}/{$webpFilename}";

                imagewebp($resized, $webpStaging, $this->webpQuality);

                if (file_exists($webpStaging) && filesize($webpStaging) > 0) {
                    $webpSize = filesize($webpStaging);
                    // Gravação atômica exclusiva via fopen('xb') para neutralizar TOCTOU e sobrescritas concorrentes
                    $targetFh = @fopen($webpTarget, 'xb');
                    if ($targetFh === false) {
                        @unlink($webpStaging);
                        throw new RuntimeException("Conflito de destino detectado ao salvar variante WebP ({$webpFilename}).", 409);
                    }
                    $stagingFh = fopen($webpStaging, 'rb');
                    if ($stagingFh === false) {
                        fclose($targetFh);
                        @unlink($webpTarget);
                        @unlink($webpStaging);
                        throw new RuntimeException("Falha ao abrir arquivo temporário WebP ({$webpFilename}).", 500);
                    }
                    stream_copy_to_stream($stagingFh, $targetFh);
                    fclose($stagingFh);
                    fclose($targetFh);
                    @unlink($webpStaging);
                    @chmod($webpTarget, 0664);
                    $manifest['variants'][$key]['webp'] = [
                        'url' => "{$relativeDir}/{$webpFilename}",
                        'width' => $w,
                        'height' => $h,
                        'mime' => 'image/webp',
                        'size' => $webpSize,
                    ];
                } else {
                    @unlink($webpStaging);
                    throw new RuntimeException("Falha ao gerar variante WebP ({$key}).", 500);
                }

                // Geração do AVIF Opcional com staging isolado por operação
                if ($canAvif) {
                    $avifFilename = "{$fileBase}{$suffixPart}.avif";
                    $avifStaging = "{$this->stagingDir}/{$mediaId}_{$avifFilename}";
                    $avifTarget = "{$targetDir}/{$avifFilename}";

                    try {
                        $avifSuccess = @imageavif($resized, $avifStaging, $this->avifQuality, $this->avifSpeed);

                        if ($avifSuccess && file_exists($avifStaging) && filesize($avifStaging) > 0) {
                            $avifSize = filesize($avifStaging);
                            // Gravação atômica exclusiva via fopen('xb') para neutralizar TOCTOU e sobrescritas concorrentes
                            $targetFh = @fopen($avifTarget, 'xb');
                            if ($targetFh === false) {
                                @unlink($avifStaging);
                                throw new RuntimeException("Conflito de destino detectado ao salvar variante AVIF ({$avifFilename}).", 409);
                            }
                            $stagingFh = fopen($avifStaging, 'rb');
                            if ($stagingFh === false) {
                                fclose($targetFh);
                                @unlink($avifTarget);
                                @unlink($avifStaging);
                                throw new RuntimeException("Falha ao abrir arquivo temporário AVIF ({$avifFilename}).", 500);
                            }
                            stream_copy_to_stream($stagingFh, $targetFh);
                            fclose($stagingFh);
                            fclose($targetFh);
                            @unlink($avifStaging);
                            @chmod($avifTarget, 0664);
                            $manifest['variants'][$key]['avif'] = [
                                'url' => "{$relativeDir}/{$avifFilename}",
                                'width' => $w,
                                'height' => $h,
                                'mime' => 'image/avif',
                                'size' => $avifSize,
                            ];
                        } else {
                            @unlink($avifStaging);
                        }
                    } catch (Throwable $avifErr) {
                        @unlink($avifStaging);
                        error_log("[LightPress AVIF Fallback] " . $avifErr->getMessage());
                    }
                }

                unset($resized);
            }

            // Recortes WebP de alta resolução para Google Discover / JSON-LD (16:9, 4:3 e 1:1) sem upscaling
            $discoverSpecs = [
                'discover_16x9' => ['ratio_w' => 16, 'ratio_h' => 9, 'max_w' => 1600, 'suffix' => '16x9'],
                'discover_4x3'  => ['ratio_w' => 4,  'ratio_h' => 3, 'max_w' => 1200, 'suffix' => '4x3'],
                'discover_1x1'  => ['ratio_w' => 1,  'ratio_h' => 1, 'max_w' => 1200, 'suffix' => '1x1'],
            ];

            foreach ($discoverSpecs as $dKey => $dSpec) {
                $cropped = $this->cropAspectWithoutUpscale(
                    $source,
                    $origWidth,
                    $origHeight,
                    $dSpec['ratio_w'],
                    $dSpec['ratio_h'],
                    $dSpec['max_w']
                );
                if ($cropped === null) {
                    continue;
                }

                $dw = imagesx($cropped);
                $dh = imagesy($cropped);
                $dFilename = "{$fileBase}-{$dSpec['suffix']}.webp";
                $dStaging = "{$this->stagingDir}/{$mediaId}_{$dFilename}";
                $dTarget = "{$targetDir}/{$dFilename}";

                imagewebp($cropped, $dStaging, $this->webpQuality);
                unset($cropped);

                if (file_exists($dStaging) && filesize($dStaging) > 0) {
                    $dSize = filesize($dStaging);
                    $targetFh = @fopen($dTarget, 'xb');
                    if ($targetFh !== false) {
                        $stagingFh = fopen($dStaging, 'rb');
                        if ($stagingFh !== false) {
                            stream_copy_to_stream($stagingFh, $targetFh);
                            fclose($stagingFh);
                            fclose($targetFh);
                            @unlink($dStaging);
                            @chmod($dTarget, 0664);
                            $manifest['variants'][$dKey]['webp'] = [
                                'url' => "{$relativeDir}/{$dFilename}",
                                'width' => $dw,
                                'height' => $dh,
                                'mime' => 'image/webp',
                                'size' => $dSize,
                            ];
                            continue;
                        }
                        fclose($targetFh);
                        @unlink($dTarget);
                    }
                }
                @unlink($dStaging);
            }

            unset($source);

            // Remover arquivo temporário de origem
            @unlink($tmpFilePath);

            return $manifest;

        } catch (Throwable $e) {
            unset($resized, $source);
            throw new RuntimeException("Erro durante a conversão das imagens: " . $e->getMessage(), 500, $e);
        }
    }

    /**
     * Converte string de memória no formato do php.ini (ex: '128M', '1G') em bytes inteiros.
     */
    private static function parseMemoryBytes(string $val): int
    {
        $val = trim($val);
        if ($val === '' || $val === '-1') {
            return PHP_INT_MAX;
        }
        $last = strtolower($val[strlen($val) - 1]);
        $num = (int)substr($val, 0, -1);
        return match ($last) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int)$val,
        };
    }

    /**
     * Carrega a imagem original com base no MIME type real.
     */
    private function loadSourceImage(string $path, string $mime): \GdImage|false|null
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
            'image/avif' => function_exists('imagecreatefromavif') ? @imagecreatefromavif($path) : null,
            default => null,
        };
    }

    /**
     * Redimensiona proporcionalmente sem ampliação.
     */
    private function scaleProportional(\GdImage $source, int $origW, int $origH, int $maxW): \GdImage
    {
        if ($origW <= $maxW) {
            $newW = $origW;
            $newH = $origH;
        } else {
            $newW = $maxW;
            $newH = (int)round(($origH * $maxW) / $origW);
        }

        $dest = imagecreatetruecolor(max(1, $newW), max(1, $newH));
        imagealphablending($dest, false);
        imagesavealpha($dest, true);

        imagecopyresampled($dest, $source, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        return $dest;
    }

    /**
     * Realiza corte centralizado fixo 16:9 sem distorção.
     */
    private function cropThumbnail(\GdImage $source, int $origW, int $origH, int $targetW, int $targetH): \GdImage
    {
        $dest = imagecreatetruecolor(max(1, $targetW), max(1, $targetH));
        imagealphablending($dest, false);
        imagesavealpha($dest, true);

        $srcRatio = $origW / $origH;
        $targetRatio = $targetW / $targetH;

        if ($srcRatio > $targetRatio) {
            $cropH = $origH;
            $cropW = (int)round($origH * $targetRatio);
            $cropX = (int)round(($origW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $origW;
            $cropH = (int)round($origW / $targetRatio);
            $cropX = 0;
            $cropY = (int)round(($origH - $cropH) / 2);
        }

        imagecopyresampled($dest, $source, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
        return $dest;
    }

    /**
     * Realiza corte centralizado na proporção exata sem jamais ampliar a imagem (no upscaling).
     * Retorna null se o recorte resultar em menos de 50.000 pixels (mínimo exigido pelo Google).
     */
    private function cropAspectWithoutUpscale(\GdImage $source, int $origW, int $origH, int $ratioW, int $ratioH, int $maxTargetW): ?\GdImage
    {
        if ($origW <= 0 || $origH <= 0 || $ratioW <= 0 || $ratioH <= 0 || $maxTargetW <= 0) {
            return null;
        }

        $targetRatio = $ratioW / $ratioH;
        $srcRatio = $origW / $origH;

        if ($srcRatio > $targetRatio) {
            $cropH = $origH;
            $cropW = (int)floor($origH * $targetRatio);
            $cropX = (int)floor(($origW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $origW;
            $cropH = (int)floor($origW / $targetRatio);
            $cropX = 0;
            $cropY = (int)floor(($origH - $cropH) / 2);
        }

        if ($cropW <= 0 || $cropH <= 0) {
            return null;
        }

        if ($cropW > $maxTargetW) {
            $outW = $maxTargetW;
            $outH = max(1, (int)round($maxTargetW / $targetRatio));
        } else {
            $outW = $cropW;
            $outH = $cropH;
        }

        // Requisito mínimo do Google Article Structured Data: >= 50.000 pixels
        if (($outW * $outH) < 50000) {
            return null;
        }

        $dest = imagecreatetruecolor($outW, $outH);
        imagealphablending($dest, false);
        imagesavealpha($dest, true);
        imagecopyresampled($dest, $source, 0, 0, $cropX, $cropY, $outW, $outH, $cropW, $cropH);

        return $dest;
    }

    /**
     * Retorna array de URLs absolutas em múltiplas proporções (16:9, 4:3 e 1:1) para Schema.org / Google Discover.
     * Faz fallback transparente para a URL WebP principal caso a mídia seja legada sem recortes.
     *
     * @return list<string>
     */
    public static function getSchemaImageUrls(string $imageUrl, ?string $mediaId = null, string $canonicalOrigin = ''): array
    {
        if ($imageUrl === '') {
            return [];
        }

        $origin = rtrim($canonicalOrigin, '/');
        $makeAbsolute = static function (string $u) use ($origin): string {
            if ($u === '') {
                return '';
            }
            if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://')) {
                return $u;
            }
            return $origin !== '' ? $origin . '/' . ltrim($u, '/') : '/' . ltrim($u, '/');
        };

        $path = self::descriptionPath($imageUrl);
        $manifest = $path !== '' ? self::getManifestForPath($path, $mediaId) : null;

        $urls = [];
        if (is_array($manifest)) {
            $rawVariants = (isset($manifest['variants']) && is_array($manifest['variants']))
                ? $manifest['variants']
                : $manifest;

            foreach (['discover_16x9', 'discover_4x3', 'discover_1x1'] as $k) {
                $cand = $rawVariants[$k]['webp']['url'] ?? '';
                if (is_string($cand) && $cand !== '') {
                    $abs = $makeAbsolute($cand);
                    if ($abs !== '' && !in_array($abs, $urls, true)) {
                        $urls[] = $abs;
                    }
                }
            }
        }

        if (empty($urls)) {
            $webpFallback = self::toWebpUrl($imageUrl);
            $absFallback = $makeAbsolute($webpFallback !== '' ? $webpFallback : $imageUrl);
            if ($absFallback !== '') {
                $urls[] = $absFallback;
            }
        }

        return $urls;
    }

    /**
     * Registra variantes geradas de uma mídia na tabela media_variants de forma idempotente.
     *
     * @param string $mediaId Identificador da mídia
     * @param array $variants Matriz de variantes com URLs
     */
    public static function registerVariants(string $mediaId, array $variants): void
    {
        if (empty($mediaId) || empty($variants)) {
            return;
        }

        $driver = Database::getDriver();
        $sql = ($driver === 'sqlite')
            ? "INSERT OR IGNORE INTO media_variants (media_id, url_path) VALUES (?, ?)"
            : "INSERT IGNORE INTO media_variants (media_id, url_path) VALUES (?, ?)";

        $urls = [];
        array_walk_recursive($variants, function ($val) use (&$urls) {
            if (is_string($val) && str_contains($val, 'uploads/')) {
                $parsed = parse_url($val, PHP_URL_PATH);
                $clean = ltrim(is_string($parsed) ? $parsed : $val, '/');
                if (!empty($clean)) {
                    $urls[$clean] = true;
                }
            }
        });

        foreach (array_keys($urls) as $path) {
            try {
                Database::query($sql, [$mediaId, $path]);
            } catch (\Throwable) {
                // Silencioso se a tabela ainda estiver em transição
            }
        }
    }

    /**
     * Sincroniza vínculos normalizados entre mídias e artigos/revisões na tabela media_refs.
     * Utiliza a tabela indexada media_variants para busca instantânea O(1) sem varredura LIKE.
     */
    public static function syncRefs(int $postId, ?int $revisionId, ?string $html, ?string $featuredImage = null): void
    {
        $text = ($html ?? '') . ' ' . ($featuredImage ?? '');
        if (empty(trim($text)) || $postId <= 0) {
            return;
        }

        if (preg_match_all('~/uploads/[a-zA-Z0-9_\-\./]+~', $text, $matches)) {
            $urls = array_unique($matches[0]);
            foreach ($urls as $url) {
                try {
                    $parsed = parse_url($url, PHP_URL_PATH);
                    $clean = ltrim(is_string($parsed) ? $parsed : $url, '/');
                    $mediaId = Database::fetchValue(
                        "SELECT media_id FROM media_variants WHERE url_path = ? LIMIT 1",
                        [$clean]
                    );

                    // Fallback rápido por nome de arquivo se a variante não estiver cadastrada
                    if (!$mediaId) {
                        $base = basename($clean);
                        $mediaId = Database::fetchValue(
                            "SELECT id FROM media WHERE original_name = ? LIMIT 1",
                            [$base]
                        );
                    }

                    if ($mediaId) {
                        $sql = (Database::getDriver() === 'sqlite')
                            ? "INSERT OR IGNORE INTO media_refs (media_id, post_id, revision_id) VALUES (?, ?, ?)"
                            : "INSERT IGNORE INTO media_refs (media_id, post_id, revision_id) VALUES (?, ?, ?)";
                        Database::query(
                            $sql,
                            [$mediaId, $postId, $revisionId]
                        );
                    }
                } catch (\Throwable) {
                    // Ignora caso a tabela ou chave já possua o vínculo
                }
            }
        }
    }
}
