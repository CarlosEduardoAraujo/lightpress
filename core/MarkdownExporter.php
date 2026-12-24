<?php
declare(strict_types=1);

namespace LightPress\Core;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Exportador Nativo para Web Agêntica (/llms.txt e /{slug}.md)
 *
 * Gera o manifesto estruturado /llms.txt (padrão llmstxt.org) e converte
 * artigos e páginas institucionais de HTML5 sanitizado para Markdown limpo
 * com frontmatter YAML seguro (YAML 1.2 / JSON subset).
 */
class MarkdownExporter
{
    /**
     * Gera o conteúdo completo do arquivo /llms.txt.
     *
     * @param array<string, mixed> $config
     */
    public static function generateLlmsTxt(array $config): string
    {
        $canonicalOrigin = rtrim((string)($config['app']['canonical_origin'] ?? 'http://localhost:8080'), '/');
        $siteTitle = trim((string)Settings::get('site_title', (string)($config['app']['name'] ?? 'LightPress')));
        if ($siteTitle === '') {
            $siteTitle = 'LightPress';
        }

        $siteDescription = trim((string)Settings::get('site_description', (string)($config['app']['description'] ?? '')));
        $llmsIntro = trim((string)Settings::get('llms_txt_intro', ''));
        $postsLimit = (int)Settings::get('llms_txt_posts_limit', '20');
        $postsLimit = max(5, min(50, $postsLimit));
        $mdEnabled = Settings::get('markdown_articles_enabled', '1') === '1';

        $lines = [];
        $lines[] = '# ' . self::cleanInlineText($siteTitle);
        $lines[] = '';

        if ($siteDescription !== '') {
            $lines[] = '> ' . self::cleanInlineText($siteDescription);
            $lines[] = '';
        }

        if ($llmsIntro !== '') {
            $lines[] = trim($llmsIntro);
            $lines[] = '';
        }

        // Categorias Principais (apenas ativas com ao menos 1 artigo publicado)
        $nowUtc = gmdate('Y-m-d H:i:s');
        $categories = Database::fetchAll(
            "SELECT c.slug, c.name
             FROM categories c
             WHERE c.is_active = 1
               AND EXISTS (
                   SELECT 1 FROM posts p
                   WHERE p.category = c.slug AND p.status = 'published' AND p.published_at <= ?
               )
             ORDER BY c.name ASC",
            [$nowUtc]
        );
        if (!empty($categories)) {
            $lines[] = '## Categorias Principais';
            foreach ($categories as $cat) {
                $catSlug = trim((string)($cat['slug'] ?? ''));
                $catName = self::cleanInlineText((string)($cat['name'] ?? $catSlug));
                if ($catSlug === '') {
                    continue;
                }
                $catUrl = "{$canonicalOrigin}/categoria/{$catSlug}/";
                $lines[] = "- [{$catName}]({$catUrl}): Notícias sobre {$catName}";
            }
            $lines[] = '';
        }

        // Artigos Recentes
        $recentPosts = Database::fetchAll(
            "SELECT slug, title, summary
             FROM posts
             WHERE status = 'published' AND published_at <= ?
             ORDER BY published_at DESC
             LIMIT ?",
            [$nowUtc, $postsLimit]
        );
        if (!empty($recentPosts)) {
            $lines[] = '## Artigos Recentes';
            foreach ($recentPosts as $post) {
                $slug = trim((string)($post['slug'] ?? ''));
                $title = self::cleanInlineText((string)($post['title'] ?? $slug));
                if ($slug === '') {
                    continue;
                }
                $suffix = $mdEnabled ? '.md' : '/';
                $postUrl = "{$canonicalOrigin}/{$slug}{$suffix}";
                $summary = self::cleanInlineText((string)($post['summary'] ?? ''));
                if ($summary !== '') {
                    if (mb_strlen($summary) > 160) {
                        $summary = rtrim(mb_substr($summary, 0, 157)) . '...';
                    }
                    $lines[] = "- [{$title}]({$postUrl}): {$summary}";
                } else {
                    $lines[] = "- [{$title}]({$postUrl})";
                }
            }
            $lines[] = '';
        }

        // Páginas Institucionais (com seo_description para contexto RAG/GEO)
        $pages = Database::fetchAll(
            "SELECT slug, title, seo_description FROM pages WHERE status = 'published' ORDER BY title ASC LIMIT 50"
        );
        if (!empty($pages)) {
            $lines[] = '## Páginas Institucionais';
            foreach ($pages as $page) {
                $slug = trim((string)($page['slug'] ?? ''));
                $title = self::cleanInlineText((string)($page['title'] ?? $slug));
                if ($slug === '') {
                    continue;
                }
                $suffix = $mdEnabled ? '.md' : '/';
                $pageUrl = "{$canonicalOrigin}/{$slug}{$suffix}";
                $pageDesc = self::cleanInlineText((string)($page['seo_description'] ?? ''));
                if ($pageDesc !== '') {
                    if (mb_strlen($pageDesc) > 160) {
                        $pageDesc = rtrim(mb_substr($pageDesc, 0, 157)) . '...';
                    }
                    $lines[] = "- [{$title}]({$pageUrl}): {$pageDesc}";
                } else {
                    $lines[] = "- [{$title}]({$pageUrl})";
                }
            }
            $lines[] = '';
        }

        // Feeds e Índices
        $lines[] = '## Feeds e Índices';
        $lines[] = "- [Sitemap XML]({$canonicalOrigin}/sitemap.xml)";
        $lines[] = "- [Feed RSS]({$canonicalOrigin}/feed.xml)";
        if (Settings::get('llms_full_txt_enabled', '1') === '1') {
            $lines[] = "- [Contexto Completo em Markdown (llms-full.txt)]({$canonicalOrigin}/llms-full.txt)";
        }
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Gera o conteúdo consolidado do arquivo /llms-full.txt para ingestão RAG/LLM.
     * Inclui identidade do site, páginas institucionais completas e artigos recentes em Markdown limpo.
     *
     * @param array<string, mixed> $config
     */
    public static function generateLlmsFullTxt(array $config): string
    {
        $origin = rtrim((string)($config['app']['canonical_origin'] ?? 'http://localhost:8080'), '/');
        $siteTitle = trim((string)Settings::get('site_title', (string)($config['app']['name'] ?? 'LightPress')));
        if ($siteTitle === '') {
            $siteTitle = 'LightPress';
        }
        $siteDescription = trim((string)Settings::get('site_description', (string)($config['app']['description'] ?? '')));
        $llmsIntro = trim((string)Settings::get('llms_txt_intro', ''));
        $nowUtc = gmdate('Y-m-d H:i:s');

        $sections = [];
        $header = '# ' . self::cleanInlineText($siteTitle) . " — Contexto Completo (llms-full.txt)\n";
        if ($siteDescription !== '') {
            $header .= "\n> " . self::cleanInlineText($siteDescription) . "\n";
        }
        if ($llmsIntro !== '') {
            $header .= "\n" . trim($llmsIntro) . "\n";
        }
        $header .= "\nURL canônica: {$origin}/\n";
        $sections[] = trim($header);

        // Páginas institucionais / serviços publicadas
        $pages = Database::fetchAll(
            "SELECT slug, title, seo_description, content_html, updated_at
             FROM pages
             WHERE status = 'published'
             ORDER BY title ASC
             LIMIT 25"
        );
        if (!empty($pages)) {
            $pageBlocks = ['## Páginas Institucionais e Serviços'];
            foreach ($pages as $pg) {
                $pgSlug = trim((string)($pg['slug'] ?? ''));
                $pgTitle = self::cleanInlineText((string)($pg['title'] ?? $pgSlug));
                if ($pgSlug === '') {
                    continue;
                }
                $pgDesc = self::cleanInlineText((string)($pg['seo_description'] ?? ''));
                $pgBody = self::htmlToMarkdown((string)($pg['content_html'] ?? ''), $origin);
                $block = "### {$pgTitle}\nURL: {$origin}/{$pgSlug}/\n";
                if ($pgDesc !== '') {
                    $block .= "\n> {$pgDesc}\n";
                }
                if ($pgBody !== '') {
                    $block .= "\n{$pgBody}\n";
                }
                $pageBlocks[] = trim($block);
            }
            $sections[] = implode("\n\n---\n\n", $pageBlocks);
        }

        // Artigos recentes (até 10 artigos para manter tamanho eficiente para RAG)
        $posts = Database::fetchAll(
            "SELECT p.slug, p.title, p.summary, p.category, p.tags, p.key_takeaways, p.content_html,
                    p.published_at, p.updated_at, u.name AS author_name, u.username AS author_username, u.job_title AS author_job_title
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY p.published_at DESC
             LIMIT 10",
            [$nowUtc]
        );
        if (!empty($posts)) {
            $postBlocks = ['## Artigos Recentes'];
            foreach ($posts as $post) {
                $pSlug = trim((string)($post['slug'] ?? ''));
                $pTitle = self::cleanInlineText((string)($post['title'] ?? $pSlug));
                if ($pSlug === '') {
                    continue;
                }
                $pMeta = "URL: {$origin}/{$pSlug}/";
                if (!empty($post['published_at'])) {
                    $pMeta .= ' | Publicado: ' . self::formatIsoDate((string)$post['published_at']);
                }
                if (!empty($post['author_name'])) {
                    $pMeta .= ' | Autor: ' . self::cleanInlineText((string)$post['author_name']);
                    if (!empty($post['author_job_title'])) {
                        $pMeta .= ' (' . self::cleanInlineText((string)$post['author_job_title']) . ')';
                    }
                }
                $block = "### {$pTitle}\n{$pMeta}\n";
                $pSummary = self::cleanInlineText((string)($post['summary'] ?? ''));
                if ($pSummary !== '') {
                    $block .= "\n> {$pSummary}\n";
                }
                $takeaways = PostService::parseKeyTakeaways($post['key_takeaways'] ?? null);
                if (!empty($takeaways)) {
                    $block .= "\n**Em resumo:**\n";
                    foreach ($takeaways as $tk) {
                        $block .= '- ' . self::cleanInlineText($tk) . "\n";
                    }
                }
                $pBody = self::htmlToMarkdown((string)($post['content_html'] ?? ''), $origin);
                if ($pBody !== '') {
                    $block .= "\n{$pBody}\n";
                }
                $postBlocks[] = trim($block);
            }
            $sections[] = implode("\n\n---\n\n", $postBlocks);
        }

        return implode("\n\n---\n\n", $sections) . "\n";
    }

    /**
     * Converte um artigo publicado em Markdown limpo com cabeçalho YAML Frontmatter.
     *
     * @param array<string, mixed> $post
     */
    public static function postToMarkdown(array $post, string $canonicalOrigin): string
    {
        $origin = rtrim($canonicalOrigin, '/');
        $slug = trim((string)($post['slug'] ?? ''));
        $title = trim((string)($post['title'] ?? ''));
        $summary = trim((string)($post['summary'] ?? ''));
        $category = trim((string)($post['category'] ?? ''));
        $author = trim((string)($post['author_name'] ?? ''));
        $publishedAt = self::formatIsoDate((string)($post['published_at'] ?? ''));
        $updatedAt = self::formatIsoDate((string)($post['updated_at'] ?? ''));
        $canonicalUrl = "{$origin}/{$slug}/";

        $featuredImage = '';
        $rawFeatured = trim((string)($post['featured_image'] ?? ''));
        if ($rawFeatured !== '') {
            $featuredImage = self::resolveAbsoluteUrl(ImageProcessor::toWebpUrl($rawFeatured), $origin);
        }

        $tags = [];
        $rawTags = trim((string)($post['tags'] ?? ''));
        if ($rawTags !== '') {
            foreach (explode(',', $rawTags) as $tag) {
                $cleanTag = trim($tag);
                if ($cleanTag !== '') {
                    $tags[] = $cleanTag;
                }
            }
        }

        $frontmatter = [
            'title' => $title,
            'slug' => $slug,
            'url' => $canonicalUrl,
            'type' => 'article',
        ];
        if ($category !== '') {
            $frontmatter['category'] = $category;
        }
        if (!empty($tags)) {
            $frontmatter['tags'] = $tags;
        }
        if ($author !== '') {
            $frontmatter['author'] = $author;
        }
        $authorJobTitle = trim((string)($post['author_job_title'] ?? ''));
        if ($authorJobTitle !== '') {
            $frontmatter['author_job_title'] = $authorJobTitle;
        }
        $authorUsername = trim((string)($post['author_username'] ?? ''));
        if ($authorUsername !== '') {
            $frontmatter['author_url'] = "{$origin}/autor/" . rawurlencode($authorUsername) . '/';
        }
        if ($publishedAt !== '') {
            $frontmatter['published_at'] = $publishedAt;
        }
        if ($updatedAt !== '') {
            $frontmatter['updated_at'] = $updatedAt;
        }
        if ($summary !== '') {
            $frontmatter['summary'] = $summary;
        }
        if ($featuredImage !== '') {
            $frontmatter['featured_image'] = $featuredImage;
        }
        $contentHtmlRaw = (string)($post['content_html'] ?? '');
        $plainForCount = trim((string)preg_replace('/\s+/u', ' ', strip_tags($contentHtmlRaw)));
        if ($plainForCount !== '') {
            $wordCount = count(preg_split('/\s+/u', $plainForCount, -1, PREG_SPLIT_NO_EMPTY) ?: []);
            if ($wordCount > 0) {
                $frontmatter['word_count'] = $wordCount;
            }
        }
        $citations = Seo::extractCitationsFromHtml($contentHtmlRaw, $origin);
        if (!empty($citations)) {
            $frontmatter['citations'] = $citations;
        }

        $output = self::buildFrontmatter($frontmatter);
        $output .= "\n# " . self::cleanInlineText($title) . "\n\n";

        if ($summary !== '') {
            $output .= '> ' . self::cleanInlineText($summary) . "\n\n";
        }

        $takeaways = PostService::parseKeyTakeaways($post['key_takeaways'] ?? null);
        if (!empty($takeaways)) {
            $output .= "## Em Resumo\n\n";
            foreach ($takeaways as $tk) {
                $output .= '- ' . self::cleanInlineText($tk) . "\n";
            }
            $output .= "\n";
        }

        $body = self::htmlToMarkdown((string)($post['content_html'] ?? ''), $origin);
        if ($body !== '') {
            $output .= $body . "\n";
        }

        return $output;
    }

    /**
     * Converte uma página institucional publicada em Markdown limpo com cabeçalho YAML Frontmatter.
     *
     * @param array<string, mixed> $page
     */
    public static function pageToMarkdown(array $page, string $canonicalOrigin): string
    {
        $origin = rtrim($canonicalOrigin, '/');
        $slug = trim((string)($page['slug'] ?? ''));
        $title = trim((string)($page['title'] ?? ''));
        $description = trim((string)($page['seo_description'] ?? ''));
        $updatedAt = self::formatIsoDate((string)($page['updated_at'] ?? ''));
        $canonicalUrl = "{$origin}/{$slug}/";

        $frontmatter = [
            'title' => $title,
            'slug' => $slug,
            'url' => $canonicalUrl,
            'type' => 'page',
        ];
        if ($updatedAt !== '') {
            $frontmatter['updated_at'] = $updatedAt;
        }
        if ($description !== '') {
            $frontmatter['description'] = $description;
        }

        $output = self::buildFrontmatter($frontmatter);
        $output .= "\n# " . self::cleanInlineText($title) . "\n\n";

        $body = self::htmlToMarkdown((string)($page['content_html'] ?? ''), $origin);
        if ($body !== '') {
            $output .= $body . "\n";
        }

        return $output;
    }

    /**
     * Converte HTML5 sanitizado em Markdown limpo via DOMDocument.
     */
    public static function htmlToMarkdown(string $html, string $canonicalOrigin): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $origin = rtrim($canonicalOrigin, '/');
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="lp-md-root">' . $trimmed . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $dom->getElementById('lp-md-root');
        if (!$root) {
            return '';
        }

        $blocks = [];
        foreach ($root->childNodes as $child) {
            $rendered = self::renderBlockNode($child, $origin);
            if ($rendered !== '') {
                $blocks[] = $rendered;
            }
        }

        $markdown = implode("\n\n", $blocks);
        $markdown = preg_replace("/\n{3,}/", "\n\n", $markdown) ?? $markdown;
        return trim($markdown);
    }

    /**
     * Serializa metadados em YAML Frontmatter seguro utilizando json_encode (subconjunto válido de YAML 1.2).
     *
     * @param array<string, mixed> $data
     */
    private static function buildFrontmatter(array $data): string
    {
        $lines = ['---'];
        foreach ($data as $key => $value) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                $encoded = '""';
            }
            $lines[] = "{$key}: {$encoded}";
        }
        $lines[] = '---';
        return implode("\n", $lines) . "\n";
    }

    private static function renderBlockNode(DOMNode $node, string $origin): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = self::normalizeText($node->nodeValue ?? '');
            return trim($text);
        }

        if (!($node instanceof DOMElement)) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if (in_array($tag, ['script', 'style', 'noscript'], true)) {
            return '';
        }

        if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $level = (int)substr($tag, 1);
            $text = trim(self::renderInlineChildren($node, $origin));
            return $text !== '' ? str_repeat('#', $level) . ' ' . $text : '';
        }

        if ($tag === 'p') {
            if ($node->getElementsByTagName('details')->length > 0) {
                $parts = [];
                foreach ($node->childNodes as $child) {
                    $rendered = self::renderBlockNode($child, $origin);
                    if ($rendered !== '') {
                        $parts[] = $rendered;
                    }
                }
                return implode("\n\n", $parts);
            }
            $text = trim(self::renderInlineChildren($node, $origin));
            return $text;
        }

        if ($tag === 'hr') {
            return '---';
        }

        if ($tag === 'details') {
            $question = '';
            $answerParts = [];
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'summary') {
                    $question = trim(self::renderInlineChildren($child, $origin));
                    continue;
                }
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'div') {
                    foreach ($child->childNodes as $sub) {
                        $part = self::renderBlockNode($sub, $origin);
                        if ($part !== '') {
                            $answerParts[] = $part;
                        }
                    }
                    continue;
                }
                $part = self::renderBlockNode($child, $origin);
                if ($part !== '') {
                    $answerParts[] = $part;
                }
            }
            if ($question === '' && empty($answerParts)) {
                return '';
            }
            $out = $question !== '' ? "### {$question}\n\n" : '';
            $out .= implode("\n\n", $answerParts);
            return trim($out);
        }

        if ($tag === 'blockquote') {
            $innerParts = [];
            $citeText = '';
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'cite') {
                    $citeText = trim(self::renderInlineChildren($child, $origin));
                    continue;
                }
                $part = self::renderBlockNode($child, $origin);
                if ($part !== '') {
                    $innerParts[] = $part;
                }
            }
            $quoteBody = implode("\n\n", $innerParts);
            if ($quoteBody === '' && $citeText === '') {
                return '';
            }
            $quoteLines = array_map(
                static fn(string $line): string => $line === '' ? '>' : '> ' . $line,
                explode("\n", $quoteBody)
            );
            if ($citeText !== '') {
                $quoteLines[] = '> — *' . $citeText . '*';
            }
            return implode("\n", $quoteLines);
        }

        if ($tag === 'ul' || $tag === 'ol') {
            return self::renderList($node, $origin, $tag === 'ol', 0);
        }

        if ($tag === 'pre') {
            $lang = '';
            $codeEls = $node->getElementsByTagName('code');
            if ($codeEls->length > 0) {
                $codeEl = $codeEls->item(0);
                if ($codeEl instanceof DOMElement && preg_match('/\blanguage-([a-z0-9_+-]+)\b/i', $codeEl->getAttribute('class'), $lm)) {
                    $lang = strtolower($lm[1]);
                }
            }
            $code = trim((string)$node->textContent);
            return $code !== '' ? "```{$lang}\n{$code}\n```" : '';
        }

        if ($tag === 'figure') {
            return self::renderFigure($node, $origin);
        }

        if ($tag === 'picture') {
            return self::renderPictureOrImg($node, $origin);
        }

        if ($tag === 'img') {
            return self::renderImgElement($node, $origin);
        }

        if ($tag === 'iframe') {
            return self::renderIframe($node);
        }

        if ($tag === 'table') {
            return self::renderTable($node, $origin);
        }

        // Contêineres genéricos (div, section, article, etc.): renderiza filhos em bloco
        $parts = [];
        foreach ($node->childNodes as $child) {
            $rendered = self::renderBlockNode($child, $origin);
            if ($rendered !== '') {
                $parts[] = $rendered;
            }
        }
        return implode("\n\n", $parts);
    }

    private static function renderList(DOMElement $listNode, string $origin, bool $ordered, int $depth): string
    {
        $lines = [];
        $index = 1;
        $indent = str_repeat('  ', $depth);

        foreach ($listNode->childNodes as $child) {
            if (!($child instanceof DOMElement) || strtolower($child->tagName) !== 'li') {
                continue;
            }

            $inlineParts = [];
            $nestedLists = [];

            foreach ($child->childNodes as $liChild) {
                if ($liChild instanceof DOMElement) {
                    $subTag = strtolower($liChild->tagName);
                    if ($subTag === 'ul' || $subTag === 'ol') {
                        $nested = self::renderList($liChild, $origin, $subTag === 'ol', $depth + 1);
                        if ($nested !== '') {
                            $nestedLists[] = $nested;
                        }
                        continue;
                    }
                }
                $inlineParts[] = self::renderInlineNode($liChild, $origin);
            }

            $itemText = trim(implode('', $inlineParts));
            if ($itemText !== '') {
                $prefix = $ordered ? "{$index}. " : '- ';
                $lines[] = $indent . $prefix . $itemText;
                $index++;
            }

            foreach ($nestedLists as $nested) {
                $lines[] = $nested;
            }
        }

        return implode("\n", $lines);
    }

    private static function renderFigure(DOMElement $figure, string $origin): string
    {
        $mediaMd = '';
        $captionText = '';

        foreach ($figure->childNodes as $child) {
            if (!($child instanceof DOMElement)) {
                continue;
            }
            $childTag = strtolower($child->tagName);
            if ($childTag === 'figcaption') {
                $captionText = trim(self::renderInlineChildren($child, $origin));
            } elseif ($childTag === 'picture' || $childTag === 'img') {
                $mediaMd = self::renderPictureOrImg($child, $origin, $captionText);
            } elseif ($childTag === 'iframe') {
                $mediaMd = self::renderIframe($child);
            }
        }

        if ($mediaMd === '') {
            return $captionText !== '' ? "*{$captionText}*" : '';
        }

        if ($captionText !== '') {
            return $mediaMd . "\n*" . $captionText . '*';
        }

        return $mediaMd;
    }

    private static function renderPictureOrImg(DOMElement $node, string $origin, string $fallbackAlt = ''): string
    {
        if (strtolower($node->tagName) === 'img') {
            return self::renderImgElement($node, $origin, $fallbackAlt);
        }

        foreach ($node->getElementsByTagName('img') as $img) {
            return self::renderImgElement($img, $origin, $fallbackAlt);
        }

        return '';
    }

    private static function renderImgElement(DOMElement $img, string $origin, string $fallbackAlt = ''): string
    {
        $src = trim($img->getAttribute('src'));
        if ($src === '') {
            return '';
        }

        $webpSrc = ImageProcessor::toWebpUrl($src);
        $absUrl = self::resolveAbsoluteUrl($webpSrc, $origin);
        if ($absUrl === '') {
            return '';
        }

        $alt = trim($img->getAttribute('alt'));
        if ($alt === '') {
            $alt = trim(ImageProcessor::getImageDescription($src));
        }
        if ($alt === '') {
            $alt = $fallbackAlt;
        }
        $alt = str_replace(['[', ']', "\r", "\n"], ['(', ')', ' ', ' '], $alt);

        return "![{$alt}]({$absUrl})";
    }

    private static function renderIframe(DOMElement $iframe): string
    {
        $src = trim($iframe->getAttribute('src'));
        if ($src === '') {
            return '';
        }

        $ytId = BlockCompiler::extractYouTubeId($src);
        if ($ytId !== null) {
            return "[Vídeo no YouTube](https://www.youtube.com/watch?v={$ytId})";
        }

        return '';
    }

    private static function renderTable(DOMElement $table, string $origin): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            $isHeaderRow = false;
            foreach ($tr->childNodes as $cell) {
                if (!($cell instanceof DOMElement)) {
                    continue;
                }
                $cTag = strtolower($cell->tagName);
                if ($cTag !== 'th' && $cTag !== 'td') {
                    continue;
                }
                if ($cTag === 'th') {
                    $isHeaderRow = true;
                }
                $cellText = trim(self::renderInlineChildren($cell, $origin));
                // Escapa pipe interno e achata quebras de linha para não quebrar a tabela GFM
                $cellText = str_replace(["\r\n", "\r", "\n", '  \n'], ' ', $cellText);
                $cellText = preg_replace('/\s+/', ' ', $cellText) ?? $cellText;
                $cellText = str_replace('|', '\|', trim($cellText));
                $cells[] = $cellText;
            }
            if (!empty($cells)) {
                $rows[] = ['cells' => $cells, 'isHeader' => $isHeaderRow];
            }
        }

        if (empty($rows)) {
            return '';
        }

        $colCount = max(array_map(static fn(array $r): int => count($r['cells']), $rows));

        $lines = [];
        foreach ($rows as $idx => $row) {
            $padded = array_pad($row['cells'], $colCount, '');
            $lines[] = '| ' . implode(' | ', $padded) . ' |';
            if ($idx === 0) {
                $lines[] = '| ' . implode(' | ', array_fill(0, $colCount, '---')) . ' |';
            }
        }

        return implode("\n", $lines);
    }

    private static function renderInlineChildren(DOMNode $parent, string $origin): string
    {
        $out = '';
        foreach ($parent->childNodes as $child) {
            $out .= self::renderInlineNode($child, $origin);
        }
        return preg_replace('/[ \t]+/', ' ', $out) ?? $out;
    }

    private static function renderInlineNode(DOMNode $node, string $origin): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return self::normalizeText($node->nodeValue ?? '');
        }

        if (!($node instanceof DOMElement)) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if ($tag === 'br') {
            return "  \n";
        }

        if ($tag === 'img') {
            return self::renderImgElement($node, $origin);
        }

        if ($tag === 'details') {
            $block = self::renderBlockNode($node, $origin);
            return $block !== '' ? "\n\n{$block}\n\n" : '';
        }

        $inner = self::renderInlineChildren($node, $origin);

        return match ($tag) {
            'strong', 'b' => trim($inner) !== '' ? '**' . trim($inner) . '**' : '',
            'em', 'i' => trim($inner) !== '' ? '*' . trim($inner) . '*' : '',
            's', 'del', 'strike' => trim($inner) !== '' ? '~~' . trim($inner) . '~~' : '',
            'code' => trim($inner) !== '' ? '`' . str_replace('`', "'", trim($inner)) . '`' : '',
            'a' => self::renderLink($node, $inner, $origin),
            default => $inner,
        };
    }

    private static function renderLink(DOMElement $link, string $label, string $origin): string
    {
        $text = trim($label);
        $href = trim($link->getAttribute('href'));
        if ($text === '') {
            return '';
        }
        $absHref = self::resolveAbsoluteUrl($href, $origin);
        if ($absHref === '') {
            return $text;
        }
        return "[{$text}]({$absHref})";
    }

    private static function resolveAbsoluteUrl(string $url, string $origin): string
    {
        $clean = trim(htmlspecialchars_decode($url, ENT_QUOTES | ENT_SUBSTITUTE));
        if ($clean === '' || preg_match('/^(javascript|data|vbscript):/i', $clean)) {
            return '';
        }
        if (str_starts_with($clean, '//')) {
            return 'https:' . $clean;
        }
        if (str_starts_with($clean, '/')) {
            return $origin . $clean;
        }
        if (preg_match('#^https?://#i', $clean)) {
            return $clean;
        }
        return '';
    }

    private static function normalizeText(string $text): string
    {
        $text = str_replace("\xC2\xA0", ' ', $text);
        return str_replace(["\r\n", "\r", "\n", "\t"], ' ', $text);
    }

    private static function cleanInlineText(string $text): string
    {
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $plain = preg_replace('/\s+/', ' ', $plain) ?? $plain;
        return trim($plain);
    }

    private static function formatIsoDate(string $date): string
    {
        $trimmed = trim($date);
        if ($trimmed === '') {
            return '';
        }
        $ts = strtotime($trimmed);
        return $ts !== false ? date('c', $ts) : $trimmed;
    }
}
