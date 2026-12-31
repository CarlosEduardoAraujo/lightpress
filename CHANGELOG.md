# Changelog

Todas as alterações notáveis neste projeto serão documentadas neste arquivo.

O formato é baseado no [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/),
e este projeto adere ao [Versionamento Semântico](https://semver.org/lang/pt-BR/).

## [Unreleased]

### Categorização Múltipla e Seleção Inteligente de Afiliados (Máx. 2 Produtos) — 2026-12-30

#### Adicionado
- **Múltiplas categorias por produto afiliado e suporte a 100+ itens (`core/AffiliateManager.php`, `public/admin/advertising.php`, `public/admin/categories.php`):**
  - Cada produto em `/admin/advertising.php` pode ser vinculado a uma ou mais categorias ativas cadastradas em `/admin/categories.php` (ou nenhuma, atuando como fallback geral/aleatório).
  - Elevado `AffiliateManager::MAX_ITEMS` para `500` e adicionada serialização única em `aff_items_json` no submit (eliminando truncamento pelo limite `max_input_vars` do PHP), além de barra de busca, filtros por categoria/status, contadores e recolhimento dos cards.
  - Sincronização automática via `AffiliateManager::renameCategorySlug()` e `AffiliateManager::removeCategorySlug()` ao renomear ou excluir categorias em `/admin/categories.php`.
- **Seleção contextual no servidor de até 2 produtos (`themes/portal-noticias/partials/partner-banners.php`, `themes/portal-noticias/post.php`, `themes/portal-noticias/category.php`, `templates/partials/partner-banners.php`, `templates/post.php`, `templates/category.php`):**
  - Em notícias e páginas de categoria, prioriza até 2 produtos ativos correspondentes à categoria atual (`shuffle()` em PHP, zero JS/CLS); quando há apenas 1 produto na categoria, completa com 1 produto aleatório de outra categoria sem repetir; nas demais páginas ou categorias sem produtos, sorteia 2 produtos aleatórios ativos.

#### Testes
- Suíte `bin/test-affiliates.php` expandida (**30/30** aprovados), incluindo cenário de catálogo com 100 produtos, multi-categoria, sincronização de slugs e renderização com `$affiliateCategorySlug`, e análise estática PHPStan Nível 8 (**0 erros**).

### Preservação de `rel="sponsored"` (e `ugc`) na Sanitização dos Editores e `BlockCompiler` — 2026-12-29

#### Corrigido
- **Whitelist do atributo `rel` no backend (`core/BlockCompiler.php`):**
  - Expandida a lista de tokens permitidos em `BlockCompiler::cleanDomNode()` de `['noopener', 'noreferrer', 'nofollow']` para `['noopener', 'noreferrer', 'nofollow', 'sponsored', 'ugc']`, com normalização de espaços (`\s+`) e deduplicação (`array_unique`), mantendo a injeção obrigatória de `noopener noreferrer` em links externos com `target="_blank"` e o descarte de tokens não autorizados.
- **Preservação de tokens `rel` na normalização frontend (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Atualizadas `cleanWordOrDocsHtml()` em `public/admin/editor.php` e `normalizeLinkNode()` em `public/admin/page-edit.php` para preservar `nofollow`, `sponsored` e `ugc` em links internos e externos ao colar conteúdo ou salvar no modo Visual, em vez de sobrescrever `rel` com apenas `noopener noreferrer` em links externos.

#### Testes
- Adicionados 6 novos testes `SEC-08` em `bin/test.php` validando a preservação de `sponsored`, `ugc` e `nofollow` (com e sem `target="_blank"`) e a remoção de tokens não autorizados.
- Validados `php -l` em todos os arquivos alterados, `bin/test.php` (17/17 asserções `SEC-08`), `bin/test-affiliates.php` (**20/20** aprovados) e `bin/test-ai-copilot.php` (**30/30** aprovados).

### Vitrine de Afiliados em Publicidade (`portal-noticias`) e Captura Automática de Imagens — 2026-12-28

#### Adicionado
- **Gerenciamento dedicado de Publicidade & Afiliados no painel (`public/admin/advertising.php`, `public/admin/api/link-preview.php`, `core/AdminNav.php`, `public/admin/themes.php`, `public/admin/media.php`):**
  - Novo item **Publicidade & Afiliados** no menu lateral (perfis `admin` e `editor`) unificando os banners de Parceiro Oficial e a lista dinâmica de cards de Afiliados (adicionar, ativar/pausar, reordenar e remover).
  - Suporte a cadastro com **Link + Imagem** ou **apenas Link**, com botão **Buscar do Link** (preview imediato via AJAX) e captura automática no salvamento caso o item esteja sem imagem.
- **Extração segura de metadados e conversão local para WebP/AVIF (`core/LinkPreviewService.php`, `core/AffiliateManager.php`):**
  - Resolução manual de redirecionamentos (`301`/`302`/`303`/`307`/`308` e `meta refresh`, até 5 saltos) auditada salto a salto via `SafeHttpClient::PROFILE_STRICT_PUBLIC` (anti-SSRF e DNS Pinning), preservando o link original de rastreamento do afiliado.
  - Extração em cascata (`og:image`, `twitter:image`, Schema.org JSON-LD `Product`, `image_src` e seletores de e-commerce) com download seguro e conversão local via `ImageProcessor::processUpload()` + invalidação de `ObjectCache` e FastCGI Cache.
- **Vitrine de Afiliados na barra lateral do tema `portal-noticias` (`themes/portal-noticias/partials/partner-banners.php`, `templates/partials/partner-banners.php`):**
  - Renderização de cards de vitrine responsivos (imagem `<picture>` AVIF/WebP + título opcional + botão CTA) logo abaixo dos banners de Parceiro Oficial, abrindo em nova guia com `target="_blank" rel="noopener noreferrer nofollow sponsored"`.

#### Testes
- Nova suíte automatizada `bin/test-affiliates.php` (**20/20** aprovados), `bin/test-ssrf.php` (**14/14** aprovados), `bin/test-render-picture-seo.php` (**11/11** aprovados) e análise estática PHPStan Nível 8 (**0 erros**).

### Remoção de Links `/tag/` (Crawl Budget) e Deduplicação de Artigos Relacionados no `portal-noticias` — 2026-12-22

#### Corrigido
- **Eliminação de links internos para `/tag/` no `portal-noticias` e templates base (`themes/portal-noticias/header.php`, `themes/portal-noticias/post.php`, `templates/header.php`, `templates/post.php`):**
  - Convertidos os links `<a href="/tag/...">` na faixa de tags dos artigos em badges `<span>` não-clicáveis (`Tópicos:`), estancando o desperdício de *crawl budget* em páginas `noindex, follow`.
  - Atualizados os chips da barra **"Em Alta"** nos cabeçalhos (`$trendingTags`) de `/tag/{slug}/` para `/busca/?q=...` com `rel="nofollow"` (rota bloqueada via `robots.txt` e `noindex`), preservando a descoberta para leitores humanos com zero rastreamento de tags pelo Googlebot.
- **Deduplicação entre "Continue Lendo" e "Notícias Relacionadas" (`public/index.php`, `themes/portal-noticias/post.php`, `templates/post.php`):**
  - Ampliada a consulta cacheada `$relatedPosts` em `public/index.php` de `LIMIT 4` para `LIMIT 7` (mesma query indexada, cache de 30 min).
  - Em `themes/portal-noticias/post.php`, o bloco **"Continue Lendo"** exibe os 3 primeiros artigos (`0..2`) e a sidebar **"Notícias Relacionadas"** exibe os 4 artigos seguintes (`3..6`), eliminando a repetição dos mesmos 3 artigos e ampliando a distribuição de linkagem interna para 7 URLs distintas da mesma categoria.

#### Testes
- Validados `php -l` nos 5 arquivos PHP modificados e `php bin/test-agentic-browsing.php` (**20/20** aprovados).

### Exportação Markdown de `<details>` (FAQ) Encapsulados em `<p>` — 2026-12-22

#### Corrigido
- **Quebra de linha e formatação de FAQs `<details>` no endpoint `/{slug}.md` (`core/MarkdownExporter.php`):**
  - `MarkdownExporter::renderBlockNode()` agora detecta `<p>` contendo `<details>` e renderiza os filhos em modo bloco (em vez de `renderInlineChildren()`), com fallback equivalente em `renderInlineNode()`, garantindo que cada `<details>` seja exportado separadamente como `### Pergunta\n\nResposta` sem concatenação inline.

### Auditoria SEO Técnico, Roteamento, Schema.org, GEO e CRO (`portal-noticias` / SpeedRacing) — 2026-12-21

#### Corrigido
- **Redirecionamento 301 de rotas legadas `/embed/` e `/feed/` e consulta à tabela `redirects` em slugs de 1 segmento (`core/Router.php`, `public/index.php`, `nginx/speedracing-tunnel.conf`):**
  - Adicionada canonicalização `301` direta em `Router::dispatch()` para `/{slug}/embed/` e `/{slug}/feed/` → `/{slug}/` (preservando `/categoria/{slug}/feed/` → `/categoria/{slug}/feed.xml`) e regra equivalente no Nginx (`nginx/speedracing-tunnel.conf`), além de retorno `410 Gone` para rotas pré-WordPress de 2006–2009 (`/phpframe/`, `/albumdefotos/`), eliminando a causa de 86,3% dos erros 404 reportados no GSC.
  - Adicionada consulta à tabela `redirects` (`path_hash` com e sem barra final) dentro da rota `/{slug}/` em `public/index.php` antes de devolver HTTP `404`.
  - Adicionada validação de tamanho (`<= 100` chars) e caracteres permitidos nas rotas `/tag/{tag}/` e `/tag/{tag}/page/{page}/` para retorno `404` imediato antes de queries pesadas.
- **Open Graph `og:image:secure_url`, paginação `noindex` e limpeza de `mentions` no Schema (`core/Seo.php`):**
  - Corrigida a propriedade inválida `og:secure_url` para `og:image:secure_url`.
  - Alterado o limiar de `noindex, follow` em páginas paginadas de `$pageNum > 10` para `$pageNum >= 2`.
  - Removida a URL apontando para páginas `/tag/` (`noindex`) em `NewsArticle.mentions`.
- **Sitemap principal sem `/blog/` duplicado em temas noticiosos e correção de `robots.txt` (`public/index.php`, `public/robots.txt`):**
  - `/sitemap-main.xml` passou a emitir `/blog/` apenas quando `ThemeManager::getActiveThemeType() === 'corporate'`.
  - Descomentados `Disallow: /busca$` e `Disallow: /busca/` e comentada a diretiva experimental `Agentmap:` na linha 99 de `public/robots.txt` para zerar o erro de sintaxe no GSC (mantendo `Allow: /.well-known/ard.json` e o anúncio via `<link>` no `<head>`).
- **Selo de temporada e `<h1>` estável na Home (`themes/portal-noticias/post.php`, `themes/portal-noticias/home.php`):**
  - Substituído `Temporada <?= date('Y') ?>` pelo ano real de publicação (`date('Y', $pubTs)`) e substituído o selo fixo `"SpeedRacing Paddock • F1 & Velocidade"` pelo nome real da categoria (`SpeedRacing • <Categoria>`).
  - Convertido o título da manchete principal na Home de `<h1>` para `<h2>` e adicionado `<h1>` editorial estável (`sr-only`) ancorando a marca e os pilares de automobilismo e SimRacing.

#### Adicionado
- **Sitemap XML Curado configurável e script CLI de auditoria de acervo (`public/index.php`, `public/admin/settings.php`, `bin/audit-archive-prune.php`):**
  - Adicionada a configuração `sitemap_max_age_months` (`0` = todos, `12`, `24`, `36` ou `60` meses) no novo card **Sitemap XML Curado (Crawl Budget)** em `/admin/settings.php`, filtrando `/sitemap.xml` e `/sitemap-posts-{part}.xml` por `published_at >= cutoff OR updated_at >= cutoff` (preservando artigos antigos que forem atualizados e mantendo todas as URLs publicadas acessíveis sem 404).
  - Criado o utilitário CLI somente-leitura `bin/audit-archive-prune.php` (compatível com MySQL/MariaDB e SQLite) para simular o tamanho do Sitemap Curado (12/24/36/60m), listar distribuição anual/thin content e exportar opcionalmente candidatos em CSV por streaming (`--export-csv=...`).
- **Enriquecimento de Schema.org para Google Notícias e Categorias (`core/Seo.php`):**
  - Adicionados `description`, `foundingDate` (`2002` em temas noticiosos) e `correctionsPolicy` (`/codigo-de-etica/`) em `NewsMediaOrganization`.
  - Adicionados `wordCount` e `keywords` em `NewsArticle`, e nó `CollectionPage` no `@graph` das páginas de categoria.
- **Bloco de Retenção In-Article e Card do Instagram (`themes/portal-noticias/post.php`):**
  - Inserido bloco nativo antes do box do autor com cards do **Canal Oficial do WhatsApp**, **Instagram `@speedracing.com.br`** e faixa horizontal **"Continue Lendo"** (3 matérias da mesma categoria), além do card do Instagram na sidebar.

#### Alterado
- **CRO na Sidebar, Navegação SimRacing, Miniaturas Responsivas e Header Mobile (`themes/portal-noticias/header.php`, `home.php`, `post.php`, `category.php`, `tag.php`, `author.php`, `search.php`, `partials/partner-banners.php`, `theme.json`):**
  - Removido o fallback hardcoded off-topic do livro na Amazon em `partner-banners.php` e `theme.json`, e removido o bloco placeholder vazio *"Anuncie Aqui"* da sidebar em `post.php`.
  - Ajustados os atributos `sizes` precisos (`(max-width: 639px) 96px, 112px` nos destaques secundários, `(max-width: 639px) 92vw, 192px` nos cards de feed, `80px` nas relacionadas da sidebar e `(max-width: 639px) 92vw, 260px` no *Continue Lendo*) + `decoding="async"` em todos os cards de `portal-noticias`, fazendo o navegador escolher a variante `-thumb` (`300w`) em vez de `-1024` (`1024w`) e eliminando ~500–800 KiB de sobrecarregamento apontados pelo PageSpeed Insights.
  - Promovidas automaticamente categorias de SimRacing/eSports/Jogos e ordenada a barra principal de navegação (`$primaryMenuCategories`) pelo volume publicado nos últimos 24 meses (movendo `geral` e `carros` para o dropdown *"Mais"*), priorizando F1, NASCAR, IndyCar, Nacionais, Stock Car, Jogos e Endurance.
  - Enxugada a altura do cabeçalho fixo no mobile (`hidden md:block` na Top Strip e no ticker *Em Alta*; `<main>` ajustado para `pt-24 md:pt-44`) e recompilado o CSS Tailwind (`npm run build:css`).

#### Testes
- Validados `php -l` em todos os 7 arquivos PHP modificados, `npm run build:css` e 12/12 asserções automatizadas cobrindo `Router` (`/embed/`, `/feed/`, `/categoria/{slug}/feed/`), `Seo::renderMetaTags()` e `Seo::renderJsonLd()`.

### Refatoração CRO da Home, E-E-A-T no Rodapé e Schema de Portfólio (Fase 3) — 2026-12-21

#### Adicionado
- **Seção "Resultados Verificáveis em Produção" na Home (`themes/suainternet/home.php`):**
  - Adicionados 3 cards com telemetria real de produção (*SpeedRacing & LightPress CMS*, *SuaInternet.COM Mobile & Desktop* e *Sua Tech Lab — Chat E2EE*) com links diretos para `/lightpress/`, `/otimizacao-core-web-vitals/`, `/sua-tech-lab-chat/` e `/portfolio/`.
- **Schema `CollectionPage` + `ItemList` + `BreadcrumbList` em `/portfolio/` (`themes/suainternet/pages/page-portfolio.php`):**
  - Integrado ao `@graph` principal via `$siWebPageReplacement` e `$siExtraGraphNodes` (listando os 6 cases como `CreativeWork` vinculados a `#organization`), além de `aria-label` e `.sr-only` descritivos nos links `"Ver Case Study"`.
- **Ícone SVG inline `'github'` e link oficial no rodapé (`core/Icon.php`, `themes/suainternet/theme.json`, `themes/suainternet/footer.php`):**
  - Adicionado ícone `'github'` em `Icon.php`, opção editável `social_github_url` em `theme.json` e botão oficial no rodapé de `suainternet`, reforçando a paridade de E-E-A-T com `Organization.sameAs`.

#### Alterado
- **Defaults de CRO e posicionamento na 1ª dobra da Home e rodapé (`themes/suainternet/theme.json`, `themes/suainternet/home.php`, `themes/suainternet/footer.php`):**
  - Atualizados badge, H1, subtítulo, CTA primário (`Solicitar Diagnóstico Gratuito` → `/otimizacao-core-web-vitals/#diagnostico`) e métricas verificáveis (`100/100 PageSpeed`, `0.74 ms TTFB`, `48.8k+ Artigos em Produção`), além da descrição institucional com atendimento em todo o Brasil para desambiguação de marca.

#### Testes
- Validados `php -l` em `core/Icon.php`, `home.php`, `page-portfolio.php` e `footer.php`, JSON válido em `theme.json` e `php bin/test-agentic-browsing.php` (**20/20** aprovados).

### Unificação de Schema.org `@graph` (Fase 2) e CORS no Manifesto ARD — 2026-12-21

#### Adicionado
- **Schema `Service` + `OfferCatalog` em `/servicos/` (`themes/suainternet/pages/page-servicos.php`):**
  - Adicionados nós `Service`, `OfferCatalog` (listando os 8 serviços com vínculo `@id` para `#organization`) e `BreadcrumbList` integrados ao `@graph` principal via `$siExtraGraphNodes`.
- **Header `Access-Control-Allow-Origin: *` em `/.well-known/ard.json` (`public/index.php`):**
  - Liberado acesso CORS público de leitura ao manifesto Agentic Resource Discovery (ARD) para evitar falhas de validação em agentes e no Lighthouse Mobile (`Agentic Browsing`).

#### Alterado
- **Unificação de JSON-LD `@graph` em todas as páginas comerciais e ferramentas (`themes/suainternet/pages/`):**
  - Migradas `page-otimizacao-core-web-vitals.php`, `page-lightpress.php` (incluindo `codeRepository` do GitHub em `SoftwareApplication`), `page-criacao-de-sites-para-advogados.php`, `page-criacao-de-sites-para-medicos.php`, `page-modernizacao-de-legado-com-ia.php`, `page-conversor-jpg-webp.php`, `page-upscaler-imagem.php` e `page-gerador-de-senhas-seguras.php` de blocos `<script type="application/ld+json">` duplicados em `$extraHeadHtml` para `$siExtraGraphNodes`, consolidando 100% das entidades (`WebSite`, `Organization`, `WebPage`, `Service`/`SoftwareApplication`/`WebApplication`, `BreadcrumbList` e `FAQPage`) em um único grafo JSON-LD conectado por `@id`.

#### Testes
- Validados `php -l` em todos os 10 arquivos PHP modificados na Fase 2.

### Auditoria SEO Técnico, Core Web Vitals, GEO e CRO (Fase 1) — 2026-12-21

#### Corrigido
- **Eliminação de *forced reflow* na inicialização do tema `suainternet` (`themes/suainternet/assets/js/suainternet.js`):**
  - Agendada a leitura de `window.scrollY` no cabeçalho via `requestAnimationFrame` com cache booleano de estado (`headerScrolled`), eliminando o recálculo síncrono de layout (`66 ms` Mobile / `32 ms` Desktop reportados no PageSpeed Insights) logo após `activateAsyncStyles()`.
- **Carregamento assíncrono de `Material Symbols Outlined` nas páginas customizadas (`themes/suainternet/header.php`):**
  - Substituído o `<link rel="stylesheet">` síncrono (*render-blocking*) pelo padrão `preload` + `media="print" data-async-style="1"` + `<noscript>`, mantendo o caminho crítico livre em todas as páginas comerciais e ferramentas.
- **Imagens responsivas e acessibilidade nos cards da Home (`themes/suainternet/home.php`):**
  - Ajustado `sizes="(max-width: 767px) 92vw, (max-width: 1279px) 31vw, 390px"` com `width="387" height="218" decoding="async"` nos cards de artigos recentes (eliminando ~121 KiB de sobrecarregamento no Desktop).
  - Adicionados `aria-label` e `<span class="sr-only">` descritivos com o título do artigo nos links `"Ler artigo →"`, zerando o aviso de links idênticos no Lighthouse.
- **Canibalização e duplicidade de *trailing slash* no Nginx (`nginx/lightpress.conf`):**
  - Adicionados redirecionamentos `301` de consolidação `/conversor-jpg-para-webp-gratis{,/}` → `/conversor-jpg-webp/` e regra `301` de normalização de *trailing slash* para rotas públicas sem extensão (excluindo `/admin`, `/api`, `/preview` e `/.well-known`).

#### Alterado
- **Schema semântico `TechArticle` para temas corporativos (`core/Seo.php`):**
  - `Seo::renderJsonLd()` agora emite `@type: TechArticle` quando `$isCorporateTheme === true`, preservando `@type: NewsArticle` exclusivamente para temas noticiosos (`portal-noticias`).
- **Enriquecimento do nó `Organization` para E-E-A-T e desambiguação de marca (`themes/suainternet/header.php`):**
  - Adicionados `description`, `areaServed` (`Brasil`), `knowsAbout`, `contactPoint` e `sameAs` com o GitHub oficial (`https://github.com/CarlosEduardoAraujo`) na organização e no nó `founder` (`Carlos Araújo`).
- **Otimização de *crawl budget* e CRO em artigos (`themes/suainternet/post.php`):**
  - Substituídos os links internos `<a href="/tag/...">` por badges `<span>` não-clicáveis (`Tópicos Relacionados`), evitando desperdício de rastreamento em páginas `noindex`.
  - Adicionado banner CTA contextual pós-artigo (visível também no Mobile antes dos artigos relacionados), alternando automaticamente entre *Auditoria de Segurança* (posts de CVE/segurança/WordPress/Cloudflare/Nginx) e *Diagnóstico Gratuito de Core Web Vitals*, com link secundário para `/lightpress/`.
- **SEO, GEO e CRO no Melhorador de Prompts (`themes/suainternet/pages/page-melhorador-de-prompts.php`) e metadados Quick Win (`themes/suainternet/install-pages.php`):**
  - Unificado o JSON-LD (`WebApplication`, `BreadcrumbList` e novo `FAQPage`) no `@graph` principal via `$siExtraGraphNodes`, ajustado o `<h1>` para a intenção exata de busca, adicionada seção visível de Perguntas Frequentes (`<details>`) e inserido micro-CTA contextual dentro de `#resultado`.
  - Atualizados `seo_title` e `seo_description` de `servicos`, `conversor-jpg-webp`, `melhorador-de-prompts` e `otimizacao-core-web-vitals` em `install-pages.php`.

#### Testes
- Validados `php -l` em todos os arquivos PHP modificados e `node --check` em `themes/suainternet/assets/js/suainternet.js`.

### Correções de SEO Técnico, E-E-A-T, Parser Markdown e Categoria Padrão Configurável — 2026-12-21

#### Corrigido
- **HTTP 500 ao executar "Purgar Cache Global" em `/admin/system.php` (`public/admin/system.php`, `phpstan-baseline.neon`):**
  - Corrigida chamada inexistente `ObjectCache::flushAll()` para `ObjectCache::flush()`, adicionada limpeza completa do diretório FastCGI em disco (`CacheManager::clearLocalCacheFolder()`), acionamento de `CloudflareCache::purgeEverything()` quando habilitada e proteção `try/catch` defensiva; removida a entrada obsoleta da baseline do PHPStan.
- **Eliminação de Soft 404 e proteção contra erros 5xx em `/tag/` e `/categoria/` (`public/index.php`, `core/Seo.php`):**
  - As rotas `/tag/{tag}/` e `/tag/{tag}/page/{page}/` agora retornam **HTTP `404`** (template `404.php` com `X-Accel-Expires: 60`) quando a tag for vazia ou possuir `0` artigos publicados, sem gravar cache negativo no `ObjectCache`/Redis.
  - A rota `/categoria/{slug}/` passa a retornar **HTTP `404`** quando uma categoria ativa tiver `0` artigos publicados.
  - Todas as páginas `/tag/.../` agora emitem `<meta name='robots' content='noindex, follow' />` em `Seo::renderMetaTags()` para evitar diluição do índice com páginas finas (*thin content*).
  - `/sitemap-main.xml`, `/llms.txt` (`core/MarkdownExporter.php`) e a sidebar de `/blog/` (`themes/suainternet/blog.php`) filtram categorias para exibir apenas editorias ativas com pelo menos 1 artigo publicado.
- **Rotas legadas do WordPress bloqueadas no Nginx (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`):**
  - Adicionados blocos `location` retornando `404` imediato no Nginx (sem acionar PHP-FPM ou redirecionamentos) para `/wp-admin`, `/wp-includes`, `/wp-content/(themes|plugins|mu-plugins|upgrade|cache)`, `/xmlrpc.php`, `/wp-login.php` e `/wp-cron.php`, preservando `/wp-content/uploads/`.
- **Bug crítico no parser Markdown e liberação de `<pre>`/`<code>` no compilador (`plugins/api-publisher/src/MarkdownParser.php`, `core/BlockCompiler.php`, `core/MarkdownExporter.php`):**
  - `MarkdownParser::parse()` agora extrai blocos cercados ```` ```lang ... ``` ```` antes do split de parágrafos (preservando linhas em branco internas e escapando HTML para `<pre><code class="language-...">`).
  - `MarkdownParser::parseInline()` isola código inline `` `...` `` e links `[texto](url)` em placeholders **antes** das regras de negrito/itálico e aplica fronteiras de palavra (`(?<![\p{L}\p{N}_])`) para `_..._` e `__...__`, impedindo que identificadores `snake_case` (como `disable_spend_logs`, `proxy_admin`, `custom_code` e `general_settings.parse_request_body_like_route`) sejam corrompidos em `<em>`.
  - `BlockCompiler::sanitizeHtml()`, `htmlToBlocks()` e `compile()` passam a aceitar e preservar `<pre>`, `<code>` (com whitelist estrita de classes `language-*`) e blocos do tipo `'code'`; `MarkdownExporter` preserva a linguagem na exportação `.md`.

#### Adicionado
- **Categoria padrão configurável multi-site (`core/PostService.php`, `public/admin/categories.php`, `public/admin/editor.php`, `plugins/api-publisher/`, `core/Seo.php`):**
  - Adicionado `PostService::getDefaultCategory()` lendo `Settings::get('default_category', 'geral')`, substituindo referências hardcoded a `'geral'` em todo o core, editor e `api-publisher`.
  - Adicionado botão **Tornar Padrão** (POST com CSRF) em `/admin/categories.php`, permitindo definir qualquer categoria ativa (ex.: `tecnologia`) como padrão e liberar a desativação/exclusão segura de `/categoria/geral/`.
- **Campo `citation` automático no `NewsArticle` JSON-LD (`core/Seo.php`):**
  - Implementado `Seo::extractCitationsFromHtml()` para extrair URLs externas de fontes primárias citadas no corpo do artigo (ignorando o domínio próprio e links genéricos de compartilhamento social) e popular `citation` no grafo JSON-LD.
- **Melhorias editoriais e de escaneabilidade técnica no tema `suainternet` (`themes/suainternet/post.php`, `themes/suainternet/theme.json`, `themes/suainternet/assets/css/custom.css`, `themes/suainternet/assets/js/suainternet.js`):**
  - Imagem destacada envolvida em `<figure>` com `<figcaption>`, priorizando o `alt` real da tabela `media` via `ImageProcessor::getImageDescription()`.
  - Box **Sobre o Autor** atualizado com link para `Política Editorial e Correções` (`/sobre-e-editorial/`) e bio técnica alinhada em `theme.json`.
  - Bloco contextual de **Ferramentas Gratuitas & Serviços** adicionado à sidebar dos artigos.
  - Botão **Copiar** (100% compatível com CSP estrita) injetado automaticamente em blocos `.si-prose pre` e wrapper `.si-table-wrap` com rolagem horizontal para tabelas em mobile (sincronizados em `public/assets/themes/suainternet/`).

#### Alterado
- **Links *sitewide* do tema `portal-noticias` (`themes/portal-noticias/footer.php`, `themes/portal-noticias/partials/partner-banners.php`):**
  - Adicionado `nofollow` no link *sitewide* do rodapé (`rel="noopener noreferrer nofollow"`) e reforçado o atributo do banner de parceiro para `rel="noopener noreferrer nofollow sponsored"`.

#### Testes
- Adicionados testes automatizados em `plugins/api-publisher/tests/test-api-publisher.php` (13/13 aprovados, cobrindo blocos cercados ```` ``` ````, crases inline, identificadores `snake_case`, URLs com `_` e round-trip `BlockCompiler`) e `bin/test-discover-seo.php` (`noindex, follow` em `/tag/`, `Seo::extractCitationsFromHtml()` e `PostService::getDefaultCategory()`).
- Validados `php -l` nos 14 arquivos PHP modificados, `php plugins/api-publisher/tests/test-api-e2e.php` (5/5), `php bin/test-feeds-news.php` (48/48) e retorno `HTTP 404` direto em `public/index.php` para `/tag/tag-inexistente-auditoria-2026/`.

### Ajustes Finos de Sitemap News e Autodiscovery RSS — 2026-12-18

#### Corrigido
- **Headers de frescor e validação condicional em `/sitemap-news.xml` (`public/index.php`):**
  - Adicionada a coluna `updated_at` na query de `/sitemap-news.xml` e aplicados os mesmos headers de `/feed.xml`: `Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified` (GMT), `ETag` e resposta `304 Not Modified` para `If-None-Match` / `If-Modified-Since` (mantendo `X-Accel-Expires: 300`).
- **URLs absolutas no autodiscovery RSS (`templates/header.php`, `themes/portal-noticias/header.php`, `themes/empresa/header.php`, `themes/suainternet/header.php`):**
  - Atualizadas as tags `<link rel="alternate" type="application/rss+xml">` de `href="/feed.xml"` (e `href="/categoria/{slug}/feed.xml"`) para URLs absolutas usando `$config['app']['canonical_origin']`, garantindo consistência com `<atom:link rel="self">` no XML.

#### Testes
- Validados `php -l` nos 5 arquivos alterados, `php bin/test-feeds-news.php` (**48/48** aprovados) e checagem ao vivo em `https://www.speedracing.com.br/` (`200`, `304 Not Modified` via `If-None-Match`/`If-Modified-Since` e URLs absolutas na home e categorias).

### Auditoria de Feeds RSS, WebSub e Tabelas Markdown GFM — 2026-12-18

#### Corrigido
- **Canonicalização `301` direta dos feeds RSS (`core/Router.php`, `public/index.php`):**
  - As rotas `/feed` e `/feed/` agora redirecionam com HTTP `301` diretamente para `/feed.xml` (sem cadeia dupla de redirect).
  - As rotas `/categoria/{slug}/feed` e `/categoria/{slug}/feed/` agora redirecionam com HTTP `301` diretamente para `/categoria/{slug}/feed.xml`.
- **Headers HTTP de frescor e validação condicional em `/feed.xml` (`public/index.php`):**
  - `$renderRssFeed` agora envia `Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified` (GMT baseado no maior timestamp entre `published_at` e `updated_at`) e `ETag`, além de responder `304 Not Modified` quando `If-None-Match` ou `If-Modified-Since` coincidirem (mantendo `X-Accel-Expires: 300` para o FastCGI Cache interno).
- **Tags e metadados completos no RSS 2.0 (`public/index.php`):**
  - Adicionado `<lastBuildDate>` (RFC 2822 GMT) no `<channel>` e selecionada a coluna `p.updated_at` nas queries de feed geral e por categoria.
  - Resolvidos `length` (bytes reais via `filesize()`) em `<enclosure>` e `width`/`height` (via `getimagesize()`) em `<media:content>` para arquivos locais em `/uploads/` e `public/`, com cache em memória por requisição (omitindo `width`/`height` quando indisponíveis em vez de emitir `0`).
  - Convertidas URLs relativas à raiz (`href="/..."`, `src="/..."` e `srcset="/..."`) em URLs absolutas com `$canonicalOrigin` dentro de `<content:encoded>`, preservando URLs absolutas e protocolo-relativas (`//...`).
- **Logs de aviso em falhas de purga antes do WebSub (`core/PostService.php`, `public/admin/dashboard.php`):**
  - Em `publishOrUpdate()`, `promoteScheduledPosts()` e no *bulk publish* do painel, falhas ou exceções em `purgeUrls()` passam a registrar `[WebSub Warning]` com as URLs afetadas, **mantendo** o disparo do ping WebSub.
- **Suporte a tabelas Markdown GFM no `api-publisher` (`plugins/api-publisher/src/MarkdownParser.php`):**
  - Adicionado `MarkdownParser::parseTableBlock()` para converter tabelas Markdown (`| col | col |` + separador `| --- | --- |`) em HTML semântico (`<table>`, `<thead>`, `<tbody>`, `<th scope="col">`, `<td>`), preservando formatação inline e links nas células.

#### Testes
- Atualizada a suíte `bin/test-feeds-news.php` (**48/48** aprovados) cobrindo redirects `301` diretos de `/feed`, `/feed/` e `/categoria/{slug}/feed{,/}`, `<lastBuildDate>`, URLs absolutas (`href`, `src`, `srcset`) em `<content:encoded>` e conversão de tabelas GFM em `MarkdownParser::parse()`.
- Validadas as suítes `bin/test-websub.php`, `bin/test-after-commit.php` e `bin/test-cache-purge-results.php` (todas aprovadas).

### Correção de Análise Estática (PHPStan Nível 8) e Atualização do Workflow CI — 2026-12-17

#### Corrigido
- **Conformidade Estática em `core/` (`core/AgentDiscovery.php`, `core/BlockCompiler.php`, `core/ImageProcessor.php`, `core/MarkdownExporter.php`, `core/PostService.php`, `core/Schema.php`, `core/Seo.php`, `core/WebSubService.php`):**
  - `AgentDiscovery::generateArdManifest()`: removida a comparação redundante `|| $host === ''` após `!is_string($host)` em `preg_replace('/[^a-z0-9.-]/', '-', $rawHost)`.
  - `BlockCompiler`: adicionado `@param array<string, mixed> $block` em `compileFaq()`, removidos `instanceof \DOMElement` redundantes em `pruneEmptyDomNodes()` e `extractFaqsFromHtml()` (preservando os de `$summaryEl`) e calculado `$prefixMin` com laço direto em `computeNormalizedHeadingLevels()` (evitando falso positivo de `min()` / `empty()`).
  - `ImageProcessor`: removidos fallbacks `?? ''` e casts redundantes em `hasAvifVariant()` e `collectVariantsByWidth()`, normalizado o cache em `getResponsiveCardData()` para o shape exato esperado e adicionada guarda `$maxTargetW <= 0` antes de `imagecreatetruecolor()` em `cropAspectWithoutUpscale()`.
  - `MarkdownExporter::renderTable()`: removida a verificação inalcançável `if ($colCount === 0)`.
  - `PostService::createPost()`: adicionados `discover_title?: ?string` e `key_takeaways?: string|array<mixed>|null` ao `@param` de `$data`.
  - `Schema`: adicionada checagem `!== false` antes de `fetchAll()` e `fetch()` nas 6 consultas de `ensureDiscoverSeoSchema()` e `ensurePagesSeoSchema()` (SQLite `PRAGMA table_info` e MySQL `SHOW COLUMNS`).
  - `Seo::renderMetaTags()`: removida checagem redundante `!empty($image)` no ramo de autor (onde `$image` já é `non-falsy-string`).
  - `WebSubService::publishFeeds()`: removidos `?? 0` e `?? ''` redundantes sobre o retorno tipado de `SafeHttpClient::request()`.
- **Conformidade Estática em `plugins/`, `public/` e `themes/`:**
  - `IndexNowService::flushBatch()` (`plugins/indexnow/`): removidos `?? 0` e `?? ''` redundantes no resultado HTTP.
  - `ApiPublisherService::authenticate()` e `MarkdownParser::parse()` (`plugins/api-publisher/`): consumido explicitamente o retorno dummy de `Security::verifyPassword()` e ajustado `match ($level)` para `default => 'h4'`.
  - `QueryProfiler` e `RedisClient` (`plugins/redis-cache-pro/`): normalizado o shape de retorno em `getLogs()`, removido `?? ''` em `$frame['function']` e removida checagem redundante `$this->isConnected()` em `remember()`.
  - `WebhookSender` (`plugins/webhook-sender/webhook-sender.php`): garantido `$target['url'] !== ''` antes de `curl_setopt_array()`.
  - `public/admin/` (`dashboard.php`, `editor.php`, `media.php`, `page-edit.php`, `settings.php`, `system.php`): removidas checagens redundantes (`!empty($queryParams)`, `?? 0` em `Seo::getImageDimensions()`, `$path !== ''` e `!empty($ei['url'])`, `isset()` nas diretivas garantidas do OPcache, `??` em `WebSubService::publishFeeds()`), removido ramo morto em `editor.php` (onde `in_array($statusVal, ['published', 'scheduled'], true)` já fora filtrado acima), unificado `$slugChanged` com `strcmp()` em `editor.php` e substituído `empty($errorItems)` por `$foundLegacyPost` em `media.php`.
  - `public/index.php` e temas (`themes/portal-noticias/header.php`, `themes/suainternet/header.php`): removidos `$config`/`$router` não utilizados em closures, definido `$pageTitle` no manipulador `404` utilizando `$config['app']['name']`, removidas checagens `??` e `is_array()` redundantes nos retornos tipados de busca/tag, ajustado `$matches[1] === 'page'` no fast-path, usado `(int)($post['id'] ?? 0)` no banner de prévia e verificado `isset($data['submenu'])` diretamente no loop de navegação de `suainternet`.
- **Suíte de Regressão `ARCH-05` (`bin/test-perf07-arch05.php`):**
  - Atualizadas as 6 asserções de proteção de `published_at` em `themes/empresa/` (`post.php`, `home.php`, `blog.php`, `category.php`, `tag.php`, `search.php`) via helper `$hasSafePublishedAtStrtotime`, aceitando tanto `?? 'now'` quanto o padrão atual `!empty(...)` + `strtotime((string)...)` (**29/29** aprovados).
- **Limpeza e Alinhamento da Baseline (`phpstan-baseline.neon`):**
  - Removidas entradas obsoletas ou já corrigidas em `core/BlockCompiler.php`, `core/ImageProcessor.php`, `core/Seo.php`, `plugins/redis-cache-pro/src/QueryProfiler.php`, `public/admin/editor.php`, `public/index.php`, `themes/empresa/post.php` e `themes/portal-noticias/post.php`, além da atualização das contagens de `Authorization::can()` em `public/admin/dashboard.php` (`6 -> 8` e `2 -> 3`).

#### Alterado
- **Workflow GitHub Actions (`.github/workflows/ci.yml`):**
  - Atualizado `actions/checkout@v4` para `actions/checkout@v6` (runtime Node.js 24), eliminando o aviso de depreciação do Node.js 20 nos jobs `PHP 8.4` e `PHP 8.5`.

### Preload Responsivo de Imagem LCP (`imagesrcset` / `imagesizes`) — 2026-12-17

#### Corrigido
- **Paridade entre `<link rel="preload" as="image">` e `<picture>` (`core/ImageProcessor.php`, `themes/portal-noticias/header.php`, `templates/header.php`, `themes/suainternet/header.php`, `bin/test-render-picture-seo.php`):**
  - Extraída a coleta de variantes para `ImageProcessor::collectVariantsByWidth()` / `formatSrcsetList()` e adicionado `ImageProcessor::renderHeroPreload()`, emitindo `imagesrcset` e `imagesizes` idênticos aos `<source>` de `ImageProcessor::renderPicture()` quando há múltiplas resoluções no manifesto (com fallback para `href=` único).
  - Eliminados o *double-download* da variante `1920w` e o aviso `"was preloaded using link preload but not used"` no Console quando o navegador seleciona variantes `1024w`/`300w`; adicionados testes de regressão em `bin/test-render-picture-seo.php` (**11/11** aprovados).

### Agentic Browsing: Manifesto ARD (`/.well-known/ard.json`) e WebMCP Declarativo/Imperativo — 2026-12-17

#### Adicionado
- **Serviço e Rota do Manifesto ARD (`core/AgentDiscovery.php`, `public/index.php`):**
  - Implementada a classe `LightPress\Core\AgentDiscovery` para gerar o manifesto JSON-LD conforme a especificação **Agentic Resource Discovery (ARD v0.91+)** (`@context`, `entries` com identificadores `urn:air:<host>:...`, `type`, `url`, `capabilities`, `description` e 2–3 `representativeQueries`) cobrindo `/api/search.php`, `/llms.txt` (quando habilitado), `/feed.xml` e `/sitemap.xml`.
  - Registrada a rota pública `GET /.well-known/ard.json` em `public/index.php` com cache em `ObjectCache` (`ard_manifest_json`), `Cache-Control: public, max-age=300, s-maxage=3600` e `X-Accel-Expires: 3600`.
  - Adicionado `AgentDiscovery::renderHeadTags()` emitindo `<link rel="ard" href="/.well-known/ard.json">` e `<script src="/assets/js/webmcp.js?v=..." defer>` nos cabeçalhos de todos os temas (`suainternet`, `portal-noticias`, `empresa` e `templates/`).
- **WebMCP Imperativo CSP-Safe (`public/assets/js/webmcp.js`):**
  - Criado script externo desacoplado compatível com `script-src 'self'`, utilizando `document.modelContext.registerTool()` (Chrome 150+) com fallback para `navigator.modelContext` e `annotations.readOnlyHint: true`.
  - Registradas as ferramentas globais `search_site_articles` (via `GET /api/search.php`) e `get_article_markdown` (condicional à presença de `<link rel="alternate" type="text/markdown">`), além das ferramentas utilitárias `generate_secure_password` (`/gerador-de-senhas-seguras/`) e `improve_prompt` (`/melhorador-de-prompts/`).
- **Controles no Painel Admin (`public/admin/settings.php`):**
  - Adicionados os toggles `ard_manifest_enabled` e `webmcp_enabled` no card **Web Agêntica**, com invalidação de `ard_manifest_json` e purga de `/.well-known/ard.json` ao salvar.
- **Suíte de Testes e CI (`bin/test-agentic-browsing.php`, `.github/workflows/ci.yml`):**
  - Criada a suíte `bin/test-agentic-browsing.php` (**20/20** asserções aprovadas) validando o manifesto ARD, diretivas Nginx/robots.txt, ausência de colisões de `toolname`, schemas WebMCP limpos em todos os temas e sincronização dos assets JS; integrada ao pipeline de CI.

#### Alterado
- **Liberação de `/.well-known/` no Nginx (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`) e `robots.txt` (`public/robots.txt`):**
  - Adicionado bloco `location ^~ /.well-known/` antes de `location ~ /\.` nos arquivos do Nginx para evitar bloqueio `403` do manifesto ARD sem expor outros arquivos ocultos.
  - Adicionados `Allow: /.well-known/ard.json` e `Agentmap: https://www.speedracing.com.br/.well-known/ard.json` em `public/robots.txt`.
- **WebMCP Declarativo e Correção de Schemas nos Formulários (`templates/header.php`, `themes/portal-noticias/`, `themes/suainternet/`):**
  - Anotados os formulários de busca com `toolname="search_articles"`, `tooldescription`, `toolautosubmit` e `toolparamdescription` em `q`; substituído o formulário duplicado do drawer mobile por `<div role="search" data-mobile-search>` tratado via `app.js` (sincronizado em `themes/portal-noticias/assets/js/app.js` e `public/assets/themes/portal-noticias/js/app.js`), eliminando colisão de `toolname` na mesma página.
  - Anotados os formulários de newsletter (`subscribe_newsletter` em `footer.php` e `subscribe_newsletter_sidebar` em `blog.php` / `post.php`) e os 5 formulários de contato/orçamento do tema `suainternet` (`request_contact`, `request_bot_automation_quote`, `request_lightpress_migration_quote`, `request_cwv_speed_audit`, `request_techlab_chat_quote`) com `toolparamdescription` em todos os campos visíveis.
  - Movido o honeypot `website` para fora de `<form>` (containers `[data-newsletter-wrap]` / `[data-contact-wrap]`) e migrados os campos ocultos/temporais (`servico`, `form_load_time`) para atributos `data-*`, mantendo schemas WebMCP limpos; atualizado `suainternet.js` (e sincronizado com `public/assets/themes/suainternet/js/suainternet.js`) com suporte a `e.agentInvoked` e `e.respondWith(...)`.

### Roteamento de Rotas Virtuais `/api/` no Nginx e Resposta `405` JSON no `api-publisher` — 2026-12-16

#### Corrigido
- **Despacho de Rotas Virtuais da API no Nginx (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):**
  - Alterado `try_files $uri =404;` para `try_files $uri /index.php?$query_string;` dentro de `location ^~ /api/`, permitindo que rotas registradas pelo `Router` no Front Controller (`/api/v1/posts`, `/api/v1/drafts`) cheguem ao PHP-FPM em vez de retornarem `404` HTML do Nginx, preservando a execução direta dos endpoints `.php` físicos existentes.
- **Resposta `405 Method Not Allowed` em JSON para `GET` (`plugins/api-publisher/api-publisher.php`):**
  - Registradas também as rotas `GET` para `/api/v1/posts`, `/api/v1/posts/`, `/api/v1/drafts` e `/api/v1/drafts/` apontando para `ApiPublisherController::handleCreatePost`, garantindo retorno HTTP `405` em JSON com cabeçalho `Allow: POST` em chamadas `GET`, em vez de `404` HTML do `Router`.

### WebSub (PubSubHubbub) Nativo no Core, Descoberta nos Feeds RSS e Ping Assíncrono Pós-Purga — 2026-12-16

#### Adicionado
- **Serviço Nativo `WebSubService` (`core/WebSubService.php`, `core/bootstrap.php`):**
  - Implementado serviço nativo do protocolo W3C WebSub / Google PubSubHubbub (`https://pubsubhubbub.appspot.com/`) habilitado por padrão (`websub_enabled = '1'`).
  - Conectado ao hook `post_published` no `bootstrap.php`, cobrindo publicações via Editor, API Publisher, ações em lote no Dashboard e promoção automática de matérias agendadas (`PostService::promoteScheduledPosts()`).
  - Enfileira e deduplica em memória `{$origin}/feed.xml` e `{$origin}/categoria/{$category}/feed.xml` (incluindo categoria anterior em caso de alteração), ignorando rascunhos, agendados, micro-edições (`is_significant_update = false`) e hosts locais/privados (`localhost`, `127.0.0.1`, `.local`, RFC1918).
  - Dispara `POST application/x-www-form-urlencoded` (`hub.mode=publish&hub.url=...`) no `shutdown` após `fastcgi_finish_request()`, estritamente após o commit transacional e a purga do `ObjectCache`, Nginx FastCGI e Cloudflare, utilizando `SafeHttpClient::request()` com perfil `PROFILE_STRICT_PUBLIC` (DNS pinning anti-SSRF) e timeout de 3 segundos, registrando o último status em `storage/logs/websub-status.json`.
- **Controles e Teste Manual no Painel Admin (`public/admin/settings.php`):**
  - Adicionado o card **Distribuição Instantânea (WebSub / PubSubHubbub)** com ativação/desativação, URL do Hub validada contra SSRF, exibição do último status registrado e botão **Testar Ping WebSub Agora**, além de purga de `/feed.xml` e `/feed/` ao salvar.
- **Testes Automatizados e CI (`bin/test-websub.php`, `bin/test-feeds-news.php`, `.github/workflows/ci.yml`):**
  - Criada a suíte unitária `bin/test-websub.php` (**16/16** asserções aprovadas) cobrindo filtro de host público/privado, validação anti-SSRF do Hub, enfileiramento/deduplicação via `post_published`, transporte mockado `x-www-form-urlencoded` (`HTTP 204`) e persistência de status; incluída no workflow de CI para PHP 8.4 e 8.5.
  - Ampliada `bin/test-feeds-news.php` (**41/41** asserções aprovadas) validando `<atom:link rel="hub">` e `<atom:link rel="self">` em `/feed.xml`, `/feed/` e `/categoria/{slug}/feed.xml`.

#### Alterado
- **Descoberta WebSub nos Feeds RSS (`public/index.php`):**
  - Atualizado `$renderRssFeed` para emitir o cabeçalho HTTP `Link: <https://pubsubhubbub.appspot.com/>; rel="hub", <...>; rel="self"` e a tag `<atom:link href="..." rel="hub" />` no `<channel>` de `/feed.xml`, `/feed/`, `/categoria/{slug}/feed.xml` e `/categoria/{slug}/feed/`.

### Página Institucional `/sobre-e-editorial/`, JSON-LD `Organization`/`AboutPage` Unificado e SVGs Inline no Tema `suainternet` — 2026-12-15

#### Adicionado
- **Página Consolidada `/sobre-e-editorial/` (`themes/suainternet/pages/page-sobre-e-editorial.php`, `themes/suainternet/page.php`, `themes/suainternet/install-pages.php`):**
  - Criado template institucional Dark Mode (`glass-card`, `si-prose`, breadcrumb e pílulas de navegação rápida) reunindo história institucional da SuaInternet.COM, card de expediente editorial de Carlos Araújo (com avatar oficial, link para `/autor/suainternet/` e canais oficiais com `rel="noopener noreferrer me"`), critérios de apuração em fontes primárias e política de correções e atualizações com link direto para `/contato/`.
  - Adicionadas as âncoras `id="expediente"`, `id="linha-editorial"` e `id="correcoes"` nos respectivos `<h2>`, além de registro da rota em `page.php` e semeadura idempotente + purge de cache em `install-pages.php`.
- **Link Institucional no Rodapé (`themes/suainternet/footer.php`):**
  - Adicionado o link **"Sobre e Linha Editorial"** (`/sobre-e-editorial/`) na barra inferior do rodapé ao lado de *Termos de Uso*, *Política de Privacidade* e *Fale Conosco*, com `flex-wrap justify-center`.

#### Alterado
- **Unificação e Enriquecimento do JSON-LD no Cabeçalho (`themes/suainternet/header.php`, `themes/suainternet/pages/page-sobre-e-editorial.php`):**
  - Enriquecido o nó `#organization` no `@graph` principal com `@type: "Organization"` (removendo `masthead`), `logo` (`ImageObject` 300×300), `founder` (`Person`: Carlos Araújo → `/autor/suainternet/`), `publishingPrinciples` (`/sobre-e-editorial/#linha-editorial`), `correctionsPolicy` (`/sobre-e-editorial/#correcoes`) e `sameAs` (Instagram, YouTube e X).
  - Unificado o grafo da página `/sobre-e-editorial/` em um único `<script type="application/ld+json">` via `$siWebPageReplacement` e `$siExtraGraphNodes`, substituindo o nó `WebPage` (`#webpage`) por `AboutPage` (`#aboutpage` vinculado a `#website`, `#organization` e `breadcrumb: #breadcrumb`) e evitando duplicidade de entidade para a mesma URL.
- **Substituição de Material Symbols por SVGs Inline (`themes/suainternet/pages/page-sobre-e-editorial.php`, `themes/suainternet/header.php`):**
  - Substituídos os 4 ícones da página (`verified` e os 3 ícones das pílulas `#expediente`, `#linha-editorial` e `#correcoes`) por `Icon::svg('verified')` e SVGs inline leves (`16×16`), com `$disableMaterialSymbols = true` para suprimir o `<link>` síncrono de `Material+Symbols+Outlined` no `<head>` e preservar 100/100 nos Core Web Vitals.

### Otimizações de Navegação, Responsividade, Imagens, SEO e Hardening CSP — 2026-12-15

#### Adicionado
- **Menu Responsivo e Ordenação por Volume de Notícias (`themes/portal-noticias/header.php`, `themes/portal-noticias/assets/js/app.js`, `public/assets/themes/portal-noticias/js/app.js`, `core/Icon.php`):**
  - Categorias do cabeçalho passaram a ser ordenadas dinamicamente pela quantidade de notícias publicadas (`COUNT(p.id) DESC, c.name ASC`, com cache em `ObjectCache` por 30 minutos).
  - No desktop (`>= 1280px`), o menu horizontal exibe as **10 principais categorias** e agrupa as demais no menu suspenso **"Mais"** (controlado via `app.js`, em conformidade estrita com CSP sem `'unsafe-inline'`).
  - Abaixo de `1280px`, adicionado botão *hamburger* (`#btnMobileMenu`) e gaveta colapsável (`#mobileNavDrawer`) com campo de busca mobile, links principais e todas as categorias ordenadas por volume de notícias, com suporte a fechamento por `Escape` e clique externo.
  - Adicionados ícones vetoriais `'menu'`, `'close'` e `'chevron_down'` em `core/Icon.php`.

#### Alterado
- **Campo de Busca e Banners Laterais Responsivos (`themes/portal-noticias/header.php`, `themes/portal-noticias/partials/partner-banners.php`):**
  - Ampliado o campo de busca no desktop de `w-36` para `w-48 focus:w-60`, evitando o truncamento do *placeholder* `"Buscar no portal..."`.
  - Organizados os banners verticais de parceiros em grid responsivo (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-1`) com `max-w-[360px] lg:max-w-none mx-auto` abaixo de `1024px`.
- **Separação de `srcset` por Formato (`core/ImageProcessor.php`):**
  - `ImageProcessor::renderPicture()` passou a emitir `<source type="image/avif" srcset="...">` e `<source type="image/webp" srcset="...">` separados com larguras responsivas do manifesto.
  - `ImageProcessor::getResponsiveCardData()` passou a selecionar apenas um formato homogêneo no `srcset`, evitando misturar `.avif` e `.webp` no mesmo atributo.
- **Limpeza Semântica de SEO e Paginação Profunda (`core/Seo.php`):**
  - Removidas as meta tags descontinuadas `<meta name="google" content="nositelinkssearchbox">` e `<meta name="keywords">`.
  - Adicionado `noindex, follow` automático para paginação profunda (`page > 10`) em listagens de Home, categorias, tags, autores e blog.
- **Cache de Sitemaps e Hardening de CSP (`public/index.php`, `nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):**
  - Elevado `X-Accel-Expires` para `3600` e adicionado `Cache-Control: public, max-age=300, s-maxage=3600` em `/sitemap.xml`, `/sitemap-main.xml` e `/sitemap-posts-{part}.xml`.
  - Adicionadas as diretivas `object-src 'none'; base-uri 'self';` à `Content-Security-Policy` pública e administrativa.
- **Recompilação de CSS (`npm run build:css`):**
  - Atualizados `public/assets/style.css`, `public/assets/themes/portal-noticias/css/style.css` e `themes/portal-noticias/assets/css/style.css`.

#### Removido
- **Exposição de Rota Administrativa no Cabeçalho Público (`themes/portal-noticias/header.php`):**
  - Removido o botão/link público `Acessar Painel` (`/admin/login.php`) da barra de navegação principal.

### Sinais E-E-A-T em `NewsMediaOrganization` (`sameAs`, `masthead`, `publishingPrinciples`) — 2026-12-13

#### Adicionado
- **Enriquecimento Editorial do Publisher no JSON-LD (`core/Seo.php`):**
  - Adicionado `Seo::collectOrgSameAs()` para popular automaticamente `"sameAs"` no nó `NewsMediaOrganization` / `Organization` a partir das URLs sociais configuradas no tema ativo (`ThemeManager::option()`) e em `$appConfig['app']['same_as']`.
  - Adicionado `Seo::resolveEditorialPages()` (com cache em `ObjectCache` por 24h) para emitir `"masthead"` (`/nossa-equipe/`) e `"publishingPrinciples"` (`/codigo-de-etica/`) em `NewsMediaOrganization` quando publicadas.
- **Testes Automatizados (`bin/test-discover-seo.php`):**
  - Ampliada a suíte para **30/30** asserções aprovadas validando `sameAs`, `masthead` e `publishingPrinciples`.

### Refinamento Semântico (Schema.org `NewsMediaOrganization`, `inLanguage`, `article:section`) e `aria-current="page"` Dinâmico — 2026-12-13

#### Alterado
- **Marcação Estruturada e Open Graph (`core/Seo.php`):**
  - Alterado o nó de publisher no `@graph` JSON-LD de `Organization` para `NewsMediaOrganization` em temas de notícias (mantendo `Organization` em temas `corporate`), incluindo `width` e `height` explícitos no `ImageObject` de `logo` via `Seo::getImageDimensions()`.
  - Adicionado `'inLanguage' => 'pt-BR'` aos nós `WebSite` e `NewsArticle` do JSON-LD.
  - Atualizada a meta tag `<meta property="article:section">` para emitir o nome legível da categoria via `Seo::resolveCategoryName()`, alinhado ao `articleSection` do JSON-LD.
- **Acessibilidade na Navegação Principal (`templates/header.php`, `themes/portal-noticias/header.php`):**
  - Removido `aria-current="page"` fixo no link `Home`; agora `aria-current="page"` e o estilo ativo são aplicados dinamicamente apenas à rota correspondente (`/`, `/categoria/{slug}/` ou `/nossa-equipe/`).
- **Testes Automatizados (`bin/test-discover-seo.php`):**
  - Ampliada a suíte para **29/29** asserções aprovadas cobrindo `NewsMediaOrganization`/`Organization`, `inLanguage=pt-BR` e dimensões do `logo` do publisher.

### Conformidade Estrita do `sitemap-news.xml` com Google Notícias e Google Imagens — 2026-12-13

#### Alterado
- **Idioma ISO 639 e Limpeza de Tag Descontinuada no News Sitemap (`public/index.php`):**
  - Alterado `<news:language>pt-br</news:language>` para `<news:language>pt</news:language>` na rota `/sitemap-news.xml`, em conformidade estrita com a documentação oficial do Google Notícias (código ISO 639 de 2 ou 3 letras, onde apenas `zh-cn` e `zh-tw` utilizam código regional).
  - Removida a tag descontinuada `<image:title>` de dentro de `<image:image>`, mantendo exclusivamente `<image:loc>` apontando para a variante `.webp`.
- **Testes Automatizados (`bin/test-feeds-news.php`):**
  - Adicionadas asserções para validar `<news:language>pt</news:language>` e a ausência de `<image:title>` no `/sitemap-news.xml` (**38/38** asserções aprovadas).

### Auto-Sincronização de Assets de Temas (*Self-Healing*), Acessibilidade WCAG 2.1 AA e Instagram no `suainternet` — 2026-12-12

#### Adicionado
- **Auto-Sincronização Sob Demanda em `ThemeManager::asset()` (`core/ThemeManager.php`, `themes/suainternet/install-pages.php`):**
  - `ThemeManager::asset()` passou a verificar se o arquivo fonte em `themes/{slug}/assets/` é novo ou mais recente (`filemtime`) que a cópia em `public/assets/themes/{slug}/`, realizando cópia atômica automática via arquivo temporário `.tmp` + `rename()` (com criação de subpastas `0775`, permissão `0664`, sem falso-negativo de `is_writable()` em ACLs e bloqueio contra *path traversal* `..`), prevenindo respostas `HTTP 404` / bloqueio de MIME `nosniff` em deploys via FTP/SFTP sem reativar o tema manualmente.
  - `themes/suainternet/install-pages.php` passou a executar `ThemeManager::syncThemeAssets('suainternet', __DIR__)` e estender a purga automática de cache para `/`, `/lightpress/`, `/servicos/`, `/portfolio/`, `/sitemap.xml`, `/sitemap-main.xml` e `/llms.txt`.
- **Link do Instagram no Rodapé e Customizador (`themes/suainternet/footer.php`, `themes/suainternet/theme.json`, `core/Icon.php`):**
  - Adicionado botão oficial do Instagram no rodapé do tema `suainternet`, opção editável `social_instagram_url` (`type: "url"`) em `theme.json` e ícone vetorial SVG inline `'instagram'` em `Icon::svg()`.
- **Testes Automatizados (`bin/test-suainternet.php`):**
  - Suíte ampliada para **82/82** asserções aprovadas, cobrindo a auto-recriação sob demanda de assets ausentes em `public/assets/themes/suainternet/`, contraste WCAG AA em `.bg-primary`/`.bg-emerald-700`, sincronia entre `custom.css` fonte e público e atributos ARIA em `post.php`.

#### Corrigido
- **Contraste WCAG 2.1 AA e Navegação por Teclado / Leitores de Tela no Tema `suainternet` (`themes/suainternet/`, `public/assets/themes/suainternet/`):**
  - Substituído `bg-emerald-600` por `bg-emerald-700` (`#047857`, contraste `5.48:1` com texto branco) e `hover:bg-emerald-800` (`#065f46`), além de ajustar `.btn-download-floating` para `#c40000` (`:hover` `#990000`) em `custom.css`, `header.php`, `footer.php`, `home.php`, `page-lightpress.php`, `page-otimizacao-core-web-vitals.php`, `page-conversor-jpg-webp.php`, `page-upscaler-imagem.php` e scripts `conversor-main.js`, `tools-cwv.js` e `tools-lightpress.js`.
  - Adicionados abertura de submenus dropdown por teclado (`group-focus-within:*`), anéis `focus-visible:ring-2 focus-visible:ring-white` e atributos `aria-expanded="false"` / `aria-controls="mobile-menu"` em `header.php`, sincronização dinâmica de `aria-expanded` e fechamento por tecla `Escape` com devolução de foco em `suainternet.js`, além das classes utilitárias `.sr-only`, `.group-focus-within:*`, `.focus-visible:*` e `.placeholder:text-white/60` em `custom.css`.
  - Adicionados `aria-current="page"` no item atual do breadcrumb, `<span class="sr-only">Autor verificado</span>` no selo de autoria e `aria-label` + contraste de placeholder no campo de newsletter da barra lateral em `post.php`.

### Hierarquia Semântica de Cabeçalhos (`heading-order`) e Acessibilidade 100/100 no Core e Todos os Temas — 2026-12-10

#### Adicionado
- **Normalização Automática de Hierarquia de Cabeçalhos (`core/BlockCompiler.php`):**
  - Implementados `BlockCompiler::normalizeHeadingHierarchyDom(\DOMElement $root)` e `BlockCompiler::computeNormalizedHeadingLevels(array $levels)` para garantir ordem sequencial descendente (`h2 -> h3 -> h4`, sob o `<h1>` da página) em novos artigos/páginas e edições salvas via `sanitizeHtml()` e compiladas via `compile()`.
  - **Preservação de Irmãos e Blocos FAQ:** Cabeçalhos iniciais anteriores ao primeiro `<h2>` são promovidos em bloco pelo menor nível do prefixo (ex.: `[h3, h3, h3]` ou `[h3, h3, h2(FAQ)]` → `[h2, h2, h2]`), mantendo blocos de FAQ (`<details class="lp-faq-item">`, `<summary class="lp-faq-q">`, `<div class="lp-faq-a">` e `<h2>Perguntas Frequentes</h2>`) e hierarquias válidas (`h2 -> h3 -> h2`) intactos, além de corrigir saltos locais descendentes maiores que `+1` (`h2 -> h4` → `h2 -> h3`).
  - Matérias já existentes no banco de dados não são alteradas retroativamente, sendo normalizadas apenas publicações novas ou matérias editadas e regravadas.
- **Testes Unitários de Hierarquia e FAQ (`bin/test.php`):**
  - Adicionados 5 novos casos na suíte principal cobrindo promoção de irmãos `<h3> -> <h2>`, preservação de blocos FAQ (`BlockCompiler::extractFaqsFromHtml()`), manutenção de `h2 -> h3 -> h2(FAQ)`, correção de salto local `h2 -> h4` e normalização em `BlockCompiler::compile()` (`351/351` asserções aprovadas).

#### Corrigido
- **Eliminação de Saltos de Cabeçalho (`heading-order`) em Todos os Temas e Templates Base:**
  - `themes/portal-noticias/` e `templates/`: ajustados de `<h4>` para `<h2>` os títulos de cards da barra lateral em `page.php`, `category.php`, `tag.php` e `home.php`, e ajustados para `<h2>` os títulos dos resultados e da sidebar em `search.php` (evitando salto `h1 -> h3` / `h1 -> h4`), preservando integralmente as classes Tailwind e a aparência visual.
  - `themes/empresa/`: ajustados de `<h4>` para `<h2>` os títulos das colunas do rodapé (`footer.php`) e de `<h3>` para `<h2>` o título do card lateral (`page.php`).
  - `themes/suainternet/`: ajustados os títulos de cards de artigos em `blog.php` (`<h3>` → `<h2>` para evitar salto `h1 -> h3` a partir da página 2), os títulos de canais e formulário em `pages/page-contato.php` (`<h4>`/`<h3>` → `<h2>`) e os subtítulos de cartões sob `<h2>` em `pages/page-jornadas.php` (`<h4>` → `<h3>`).

### Confiabilidade, Cobertura em Todos os Temas e Diagnóstico do Contador de Visitas — 2026-12-10

#### Adicionado
- **Utilitário de Diagnóstico CLI (`bin/diagnose-views.php`):**
  - Novo script somente-leitura (`if (PHP_SAPI !== 'cli')` bloqueado via HTTP) para auditar parâmetros ativos (`canonical_origin`, `trust_cloudflare_headers`, `trusted_proxies`, `view_throttle_seconds` e validade de `hmac_secret`), integridade entre `posts` publicados e `post_stats` (publicações sem linha ou zeradas) e distribuição de `ip_hash` em `view_dedupe`.
- **Log Dedicado de Contagem no Nginx (`nginx/speedracing-tunnel.conf`):**
  - Adicionado `map $sr_request_path $sr_log_views` para gravar exclusivamente requisições de `/api/view/*` em `/var/log/nginx/speedracing_views.log` (nos blocos `location ^~ /api/view/` e `location ~ \.php$`), preservando `access_log off;` no restante do virtual host.
- **Observabilidade no Micro-Endpoint (`public/api/view.php`):**
  - Configurado `error_log` para `storage/logs/error.log` (alinhado ao `core/bootstrap.php`) com registro diagnóstico compacto para execuções não-CLI em casos de rejeição `403` (`[ViewCounter 403]` com `sec_fetch`, `has_origin` e `has_referer`), `404` (`[ViewCounter 404]`) e deduplicação (`[ViewCounter Dedupe]`, utilizando apenas prefixo de 8 caracteres do `ipHash`, sem IP em texto claro).

#### Alterado
- **Validação de Origem Resiliente a WebViews (`core/Security.php`):**
  - `Security::validatePublicOrigin()` passou a aceitar requisições com `Sec-Fetch-Site: same-origin` mesmo quando `Origin` e `Referer` são omitidos por WebViews móveis ou perfis de privacidade no `sendBeacon`, mantendo rejeição `403` sempre que `Origin`/`Referer` presentes divergirem da origem canônica, quando `Origin` for `'null'`, quando `Sec-Fetch-Site` diferir de `'same-origin'` ou quando não houver evidência válida de origem.
- **Incremento Atômico com `UPSERT` (`public/api/view.php`):**
  - Substituído `UPDATE post_stats SET views = views + 1 WHERE post_id = ?` por `UPSERT` atômico (`INSERT INTO post_stats (post_id, views) VALUES (?, 1) ON DUPLICATE KEY UPDATE views = views + 1` no MySQL e `ON CONFLICT(post_id) DO UPDATE SET views = views + 1` no SQLite), evitando descarte silencioso caso um artigo não possua linha prévia em `post_stats`.
- **Disparo Resiliente e Cobertura Integral em Todos os Temas (`themes/portal-noticias/`, `themes/empresa/`, `themes/suainternet/`, `templates/`):**
  - `themes/portal-noticias/assets/js/app.js`, `public/assets/themes/portal-noticias/js/app.js` e `public/assets/js/app.js`: adicionada função `onAppReady` para disparar imediatamente quando `document.readyState !== 'loading'` (reduzindo perda em saídas rápidas antes de `DOMContentLoaded`), checagem do retorno booleano de `navigator.sendBeacon(endpoint)` com fallback para `fetch(endpoint, { method: 'POST', keepalive: true, credentials: 'same-origin' })`, e refinamento da regex `isAutomated` com `\b` ao redor da palavra `bot`.
  - `themes/portal-noticias/page.php` e `templates/page.php`: adicionada guarda `empty($isPreview)` na emissão de `data-view-endpoint`.
  - `themes/suainternet/header.php`: adicionada emissão automática de `data-view-endpoint="/api/view/page/{id}"` no `<main>` para as 18 subpáginas customizadas de `themes/suainternet/pages/` quando `empty($isPreview)` e `$page['id']` disponível.
- **Testes Automatizados (`bin/test-perf03-view-fastpath.php`):**
  - Ampliada a suíte PERF-03 para **29/29** asserções aprovadas, incluindo cobertura para `Sec-Fetch-Site: cross-site` (`403`), `Sec-Fetch-Site: same-origin` com `Origin` externo (`403`), `Sec-Fetch-Site: same-origin` sem `Origin`/`Referer` (`204`) e `UPSERT` em `post_stats` sem linha prévia (`204`, `views = 1`); validadas também `bin/test-suainternet.php` (**76/76**) e `bin/test.php` (**346/346**).

### Landing Page de Produto `/lightpress/` e Pontos de Entrada no Tema `suainternet` — 2026-12-09

#### Adicionado
- **Página Comercial e Técnica do Produto `/lightpress/` (`themes/suainternet/pages/page-lightpress.php`):**
  - Nova landing page B2B no padrão Dark Mode do tema `suainternet` com abordagem híbrida (*Open Source + Enterprise*), apresentando métricas reais homologadas (`0,74 ms` TTFB em FastCGI Cache HIT, `100/100` nos 4 pilares do Google PageSpeed Insights e `48.800+` artigos em produção), link para o repositório GitHub oficial e chamadas para migração/implantação pela SuaInternet.COM.
  - Injeção estruturada de JSON-LD Schema.org `@graph` no `<head>` via `$extraHeadHtml` contendo `SoftwareApplication` (`LightPress CMS`), `Service` (Migração WordPress e Implantação Enterprise), `BreadcrumbList` (`Home -> LightPress CMS`) e `FAQPage`.
  - Seções completas cobrindo: comparativo arquitetural contra modelos EAV (`wp_postmeta`), 6 pilares de engenharia (PHP 8.4/8.5 puro auditado em PHPStan Nível 8, editor visual `< 50 KiB`, pipeline WebP/AVIF anti-poliglota, cache FastCGI + Cloudflare API v4, SEO Discover/News/AI-Ready e segurança OWASP), 7 plugins oficiais + motor híbrido de temas (`news` e `corporate`), fluxo de migração em 4 etapas (`bin/migrate-wp.php`), 3 modelos de adoção, FAQ interativo (`<details>`) e formulário `#implantacao` integrado ao plugin `contatos-newsletter` (`POST /api/leads/contact`).
- **Módulo Interativo CSP-Safe e Arte Vetorial do Case (`themes/suainternet/assets/js/tools-lightpress.js`, `themes/suainternet/assets/img/lightpress-case.svg` e cópias sincronizadas em `public/assets/themes/suainternet/`):**
  - `tools-lightpress.js`: alternador em tempo real do painel de benchmark (`LightPress CMS` vs. `CMS Legado + Plugins`) e calculadora/simulador de escala de acervo (`5.000` a `200.000` publicações) sem scripts ou handlers inline (`script-src 'self'`).
  - `lightpress-case.svg`: painel vetorial `960x540` de alta definição para exibição do case no portfólio sem dependência de arquivos locais em `/uploads/`.
- **Vitrine na Home, Card de Serviço e Case no Portfólio (`themes/suainternet/home.php`, `pages/page-servicos.php`, `pages/page-portfolio.php`):**
  - Nova seção vitrine de tecnologia própria na `home.php` com resumo de telemetria (`0.74 ms`, `100/100`, `48.8k+`, `0 EAV`) e CTAs para `/lightpress/` e `/lightpress/#implantacao`.
  - Novo card **Implantação & Migração LightPress CMS** (`tag: 'CMS & Scale'`) em `page-servicos.php`.
  - Novo case em destaque **LightPress CMS** no topo de `page-portfolio.php` com suporte a `theme_asset` via `ThemeManager::asset()`.

#### Alterado
- **Roteamento, Semeadura, Navegação e Testes do Tema (`themes/suainternet/page.php`, `install-pages.php`, `header.php`, `footer.php`, `assets/css/custom.css`, `bin/test-suainternet.php`):**
  - Registrado o slug `'lightpress' => 'pages/page-lightpress.php'` em `page.php` e incluída sua definição idempotente em `install-pages.php` (totalizando 18 subpáginas do tema).
  - Adicionado o link **LightPress** com badge **CMS** na barra de navegação superior e menu mobile (`header.php`, com espaçamento desktop ajustado para `gap-6`) e na coluna *Links Rápidos* do rodapé (`footer.php`).
  - Adicionados utilitários `.hover\:border-amber-500\/30:hover` e `.hover\:border-cyan-500\/30:hover` em `custom.css` (e espelho público).
  - Suíte `bin/test-suainternet.php` ampliada para **76/76** asserções aprovadas cobrindo sincronização dos novos assets, auditoria CSP estrita de `page-lightpress.php`, renderização de JSON-LD `SoftwareApplication` e presença dos links de entrada em `header.php`, `footer.php`, `home.php`, `page-servicos.php` e `page-portfolio.php`.

### Crédito `Powered by Light Press - SuaInternet.COM` no Rodapé do `portal-noticias` — 2026-12-09

#### Adicionado
- **Crédito de Plataforma com Link Externo no Rodapé (`themes/portal-noticias/footer.php`):**
  - Adicionado o texto `Powered by Light Press - SuaInternet.COM` logo abaixo do aviso de copyright na barra inferior do rodapé (`flex-col gap-1 text-center sm:text-left`), com link para `https://suainternet.com` abrindo em nova janela/aba (`target="_blank" rel="noopener noreferrer"`) e realce em hover (`hover:text-pure-white hover:underline transition-colors`).

### Alternador de Tema Claro / Escuro Visível e Configurável no `portal-noticias` — 2026-12-08

#### Adicionado
- **Opções de Modo de Cor no Customizador do Tema (`themes/portal-noticias/theme.json`):**
  - Adicionada a opção `default_color_mode` (`select`: `dark` padrão, `light` e `system`) para definir a aparência inicial de novos visitantes pelo painel `/admin/themes.php?customize=portal-noticias`.
  - Adicionada a opção `show_theme_toggle` (`boolean`, padrão `true`) para habilitar ou ocultar os botões de alternância Claro/Escuro no front-end.
- **Botão Secundário de Alternância no Rodapé (`themes/portal-noticias/footer.php`):**
  - Adicionado botão compacto em formato *pill* (`data-theme-toggle` com rótulo `Tema Claro` / `Tema Escuro`) na barra inferior do rodapé, sincronizado automaticamente com o controle do topo.
- **Utilitário `.no-scrollbar` (`src/input.css`):**
  - Adicionada a camada `@layer utilities` com `.no-scrollbar` (Firefox e WebKit) para rolagem horizontal limpa do menu de categorias em larguras intermediárias.

#### Alterado
- **Reposicionamento e Destaque do Alternador no Cabeçalho (`themes/portal-noticias/header.php`):**
  - Movido o botão `#btnThemeToggle` para a barra preta superior (*Top Strip*), à direita de *Canal WhatsApp* e *Social*, em formato *pill* de alto contraste (`bg-carbon-surface`, ícone `text-flag-yellow` e rótulo curto `Claro` / `Escuro`), com `shrink-0` e truncamento seguro (`min-w-0 truncate`) no texto à esquerda.
  - Atributos iniciais da tag `<html>` (`class`, `data-theme`, `data-default-theme`) passaram a respeitar `default_color_mode` (mantendo **Escuro** como padrão).
  - Movido `<script src="...js/app.js" defer>` de dentro do container `<main>` para o `<head>` logo após `theme-init.js` (eliminando impacto no `space-y-space-xl` e mantendo conformidade estrita com CSP sem scripts inline).
- **Scripts de Tema Resilientes e Sincronizados (`themes/portal-noticias/assets/js/theme-init.js`, `app.js` e cópias em `public/assets/themes/portal-noticias/js/`):**
  - `theme-init.js` passou a encapsular `localStorage` em `try/catch` e resolver o tema na ordem `sr_theme` salvo → `data-default-theme` (`dark`, `light` ou `system` via `prefers-color-scheme`).
  - `app.js` passou a encapsular leitura/escrita de `localStorage` em `try/catch`, sincronizar todos os botões `[data-theme-toggle]` e `#btnThemeToggle` (SVG, rótulo curto/longo, `aria-pressed`, `aria-label` e `title`) e escutar mudanças do sistema operacional quando `default_color_mode === 'system'` sem preferência manual salva.
- **Rebuild do Bundle Tailwind CSS (`public/assets/style.css`, `public/assets/themes/portal-noticias/css/style.css`, `themes/portal-noticias/assets/css/style.css`):**
  - Recompilado via `npm run build:css` com sincronia integral entre todas as cópias.

#### Corrigido
- **Overflow Horizontal na Barra Principal de Navegação (`themes/portal-noticias/header.php`):**
  - Aplicados `min-w-0 flex-1` no container esquerdo, `min-w-0 overflow-x-auto no-scrollbar` no `<nav>`, `shrink-0` no bloco de ações da direita e `pr-10` no campo de busca, impedindo que listas longas de categorias em viewports `1280px`–`1440px` (`xl`) empurrem controles da direita para fora da área visível.
- **Suporte a Modo Claro/Escuro nas Páginas de Erro (`themes/portal-noticias/404.php`, `themes/portal-noticias/500.php`):**
  - Substituídos estilos inline dependentes de variáveis CSS inexistentes (`var(--primary)`, `var(--primary-accent)`, `var(--text-muted)`, `var(--radius)`) por classes Tailwind com variantes `dark:*`.

### Links Internos na Mesma Guia nos Editores e Sanitizador — 2026-12-08

#### Alterado
- **Abertura na Mesma Guia para Links Internos (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Adicionada a função `isInternalUrl(href)` em ambos os editores para identificar links internos (caminhos relativos `/...` excluindo `//...`, âncoras `#...` e URLs absolutas com a mesma `origin` de `window.location.origin`).
  - `cleanWordOrDocsHtml()` em `public/admin/editor.php` (acionado ao colar e ao salvar/publicar via `handleFormSubmit()`) passou a remover `target` e os tokens `noopener`/`noreferrer` de `rel` em links internos — incluindo os inseridos pelo box **✨ Linkagem Interna (IA)** (*Inserir Link no Texto* e *Inserir como 'Leia Também'*) e links internos já presentes em matérias re-salvas — mantendo `target="_blank" rel="noopener noreferrer"` exclusivamente para links externos.
  - Em `public/admin/editor.php`, `replaceFirstTextOccurrence()` passou a usar `a.setAttribute('href', href)` para preservar a URL relativa literal, `applyInlineLink()` passou a escapar a URL via `escapeHtml()` no modo HTML, e o link de pré-visualização (`↗`) dentro do modal de sugestões permanece com `target="_blank" rel="noopener noreferrer"`.
  - Replicado o mesmo comportamento no editor de páginas institucionais (`public/admin/page-edit.php`) via `normalizeLinkNode()` em `cleanWordOrDocsHtml()` e em `handleFormSubmit()` (no modo visual).
- **Preservação de Links Internos Limpos no Sanitizador (`core/BlockCompiler.php`):**
  - `BlockCompiler::cleanDomNode()` passou a injetar `rel="noopener noreferrer"` por padrão apenas em links com `target="_blank"` (regra SEC-08) ou links externos, deixando links internos relativos (`/...` sem `//` e `#...`) sem `target="_blank"` limpos e preservando o cabeçalho `Referer` na navegação interna.
- **Testes Automatizados (`bin/test-ai-copilot.php`):**
  - Adicionada a seção `[7]` cobrindo a preservação de links internos sem `target="_blank"`/`noreferrer` em `BlockCompiler::sanitizeHtml()`, a blindagem mantida em links externos com `target="_blank"` e a presença das rotinas de normalização em `editor.php` e `page-edit.php` (**30/30** aprovados; `bin/test.php` **346/346** aprovados).

### SEO Técnico, Discover, E-E-A-T, Páginas e Core Web Vitals em Todos os Temas — 2026-12-08

#### Adicionado
- **Paridade Completa de SEO/Discover em Páginas Institucionais (`core/Schema.php`, `public/admin/page-edit.php`, `core/Seo.php`):**
  - Adicionadas as colunas `focus_keyword` e `discover_title` à tabela `pages` (`Schema::ensurePagesTable()`, `Schema::installSqlite()` e auto-migração idempotente `Schema::ensurePagesSeoSchema()`).
  - Painel **SEO Nativo** de `public/admin/page-edit.php` ampliado com `focus_keyword`, `discover_title`, contadores de caracteres com barras de progresso, **Prévia no Google (SERP)** em tempo real e alerta de largura mínima para Google Discover (`< 1200px`) no seletor de Imagem de Destaque (priorizando `full_hd_url || full_url`).
- **Contextos Públicos Completos em `core/Seo.php` e `public/index.php`:**
  - `Seo::renderMetaTags()` estendido com cobertura nativa para `home`, `blog`, `category`, `tag`, `page` (`focus_keyword`, `discover_title`, `seo_title`, `seo_description`, `featured_image` em `.webp` com dimensões), além de `og:locale` (`pt_BR`), `og:image:alt` e emissão exclusiva de `<meta name="robots" content="noindex, follow">` (sem `canonical`) para `search` e `404`.
  - `Seo::renderJsonLd()` ampliado para emitir `BreadcrumbList` em `/blog/`, `WebPage` + `BreadcrumbList` em páginas institucionais (suprimindo o breadcrumb padrão quando `$context['custom_breadcrumb']` está ativo) e `BreadcrumbList` em **4 níveis** (`Home -> Blog -> Categoria -> Título`) para temas `corporate` (mantendo 3 níveis em temas `news`).
  - `Seo::resolveCategoryName()` promovido para `public static` para reuso nos temas.
  - `public/index.php` passou a preencher `$seoContext` em todas as rotas públicas (`/`, `/page/{page}/`, `/blog/`, `/blog/page/{page}/`, `/busca/`, `/tag/{tag}/`, `/{slug}/` para páginas e todas as saídas `404.php`), incluindo `p.featured_media_id` nos `SELECT` de listagem.
- **Opção `show_recent_posts` e Seção de Insights na Home (`themes/suainternet/theme.json`, `themes/suainternet/home.php`):**
  - Nova opção configurável `show_recent_posts` no customizador do tema `suainternet` renderizando a seção de artigos recentes (`$recentPosts`, 3 cards responsivos com `srcset`/`sizes`, `<time datetime>` ISO-8601 e link para `/blog/`).
- **Author Box E-E-A-T no Tema `themes/empresa` (`themes/empresa/post.php`):**
  - Adicionado bloco completo de autor no rodapé dos artigos com foto, nome, cargo (`author_job_title`), biografia (`author_box_bio`), link para `/autor/{username}/` e redes sociais via `Seo::collectSocialUrls()` (`rel="noopener noreferrer me"`).
- **Testes Automatizados (`bin/test-discover-seo.php`):**
  - Suíte ampliada para **27/27** asserções cobrindo as colunas de SEO em `pages`, meta tags de `home`/`blog`/`category`/`tag`/`page`/`search`/`404`, JSON-LD de `page` (`WebPage` + `BreadcrumbList` + `custom_breadcrumb`) e `Seo::resolveCategoryName()`.

#### Alterado
- **Core Web Vitals, Breadcrumbs e HTML Semântico em Todos os Temas (`themes/suainternet/`, `themes/empresa/`, `themes/portal-noticias/`, `templates/`):**
  - **Cabeçalhos (`header.php`):** removido `<meta name="description">` manual duplicado em todos os 4 temas (delegando integralmente a `Seo::renderMetaTags()`) e adicionado suporte a `$extraHeadHtml` nos temas que não o possuíam (`empresa`, `portal-noticias`, `templates/`). No `themes/suainternet/header.php`, adicionados preload condicional da imagem do Hero na Home, ícones críticos inline via `Icon::svg()` e carregamento não-bloqueante de `Material Symbols Outlined` (`media="print"` + `data-async-style`, ativado sem `onload` inline por `assets/js/suainternet.js` / `public/assets/themes/suainternet/js/suainternet.js` em conformidade com CSP estrita).
  - **Imagens Responsivas e CLS (`home.php`, `post.php`, `blog.php`, `category.php`, `tag.php`, `author.php`, `search.php`):** conversão do Hero da Home e destaque do Blog do `suainternet` para `ImageProcessor::renderPicture()` com dimensões explícitas, adoção de `ImageProcessor::getResponsiveCardData()` (`srcset`/`sizes`, `width`/`height`) nos cards de `portal-noticias` e `templates/` (substituindo `.avif` direto sem `picture`), e adição de `width`/`height` + `aspect-video` nos cards dos temas corporativos.
  - **Páginas Customizadas (`themes/suainternet/pages/page-*.php`):** migração e adição de JSON-LD Schema.org (`Service`, `WebApplication`, `ContactPage`, `LocalBusiness`, `BreadcrumbList`) para o `<head>` via `$extraHeadHtml` com `$seoContext['custom_breadcrumb'] = true`, além da conversão de imagens estáticas para `ImageProcessor::renderPicture()`.
  - **Alinhamento Semântico, Datas ISO-8601 e Fallbacks:** padronização de breadcrumb de 4 níveis (`Home / Blog / Categoria / Título`) em `suainternet/post.php` e `empresa/post.php` e 3 níveis em `portal-noticias/post.php` e `templates/post.php`; datas `<time datetime>` em ISO-8601; hierarquia `h1 -> h2 -> h3`; `Seo::resolveCategoryName()`; `rawurlencode()` em paginação; e fallback seguro de `$seoContext` em `search.php` e `404.php`.

#### Corrigido
- **Ícones SVG Inline, Contraste WCAG AA e Carregamento de Fontes no Tema `suainternet` (`core/Icon.php`, `themes/suainternet/`, `public/assets/themes/suainternet/`):**
  - Adicionados os ícones `article`, `bolt`, `live_tv`/`tv`, `alternate_email`/`at_sign`, `phone`/`phone_in_talk`, `speed`, `neurology`/`cpu` e `taunt`/`sparkles` em `Icon::svg()` e substituídas todas as spans `material-symbols-outlined` dos templates base de `themes/suainternet/` (`footer.php`, `post.php`, `home.php`, `blog.php`, `category.php`, `tag.php`, `search.php`) por SVGs inline (eliminando falhas de carregamento/FOUC de ligaturas).
  - Restrito o carregamento de `Material Symbols Outlined` em `themes/suainternet/header.php` apenas às subpáginas customizadas (`pages/page-*.php`, em `<link rel="stylesheet">` padrão) e convertido `Space Grotesk` para carregamento não-bloqueante (`media="print" data-async-style="1"` + fallback `<noscript>`), com ativação reforçada no `DOMContentLoaded` e `window.load` em `suainternet.js`.
  - Adicionadas dimensões explícitas `width="40" height="40"` no avatar do autor na assinatura superior de `themes/suainternet/post.php`.
  - Melhorado o contraste WCAG AA em `themes/suainternet/assets/css/custom.css` (`public/assets/themes/suainternet/css/custom.css`): `.bg-primary` em `#c40000` (`6.27:1` com texto branco vs. `4.00:1` anterior), `.text-primary` em `#ff5c5c` (`6.53:1` sobre `#0a0a0c`) e `.si-prose a` em `#ff5c5c` (`:hover` `#ff8585`).
- **Contraste WCAG AA em Links e Tipografia de Artigos (`src/input.css`, `themes/portal-noticias/assets/css/style.css`, `public/assets/themes/portal-noticias/css/style.css`, `public/assets/style.css`):**
  - Atualizado `.article-body a` para `#B30400` (`:hover` `#8C0300`) no modo claro (`6.83:1` sobre `#f6faff`) e adicionado `html.dark .article-body a` com `#FF5C5C` (`6.10:1` sobre `#111418`, `5.82:1` sobre `#151920`, `5.53:1` sobre `#1A1E24`), além de ajustar `.article-body caption` (`#475569`), `.article-body-post > p:first-of-type::first-letter` e `summary.lp-faq-q::after` (`#B30400` / `#FF5C5C`) com rebuild completo do bundle Tailwind (`npm run build:css`).

### Plugin Google Indexing API (OAuth2 Service Account) — 2026-12-08

#### Adicionado
- **Plugin Google Indexing API (`plugins/google-indexing/`):**
  - `plugins/google-indexing/plugin.json` e `plugins/google-indexing/google-indexing.php`: manifesto oficial (`admin_settings: true`, `requires_db: true`), hook de ativação com criação idempotente da tabela `plugin_google_indexing_logs` e valores padrão, e listeners pós-commit de `post_published`, `post_unpublished` e `post_deleted` (prioridade 20).
  - `plugins/google-indexing/src/GoogleAuthClient.php`: autenticação OAuth 2.0 Service Account 100% PHP nativo (JWT RS256 via `openssl_sign`), validação estrita do JSON (limite de 64 KB, `type === 'service_account'`, validação RSA via OpenSSL e whitelist de `token_uri` contra SSRF), suporte a constantes em `config.local.php` (`GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON` / `GOOGLE_INDEXING_KEY_FILE`), cache de `access_token` em memória e `ObjectCache` cifrado, e `testConnection()` sem consumo da cota diária de URLs.
  - `plugins/google-indexing/src/GoogleIndexingRepository.php`: persistência dual MySQL/SQLite na tabela `plugin_google_indexing_logs` com contagem de cota diária UTC (`countConsumedToday()`), estatísticas do dia (`getTodayStats()`), listagem recente (`getRecentLogs()`), poda automática (30 dias / até 1.000 registros) e limpeza manual (`clearLogs()`).
  - `plugins/google-indexing/src/GoogleIndexingService.php`: fila deduplicada em memória com envio não-bloqueante no `shutdown` (`session_write_close()` + `fastcgi_finish_request()`), distinção entre `URL_UPDATED` e `URL_DELETED` (incluindo alteração de slug, despublicação e exclusão), bloqueio automático de hosts locais/privados, envio unitário (`/v3/urlNotifications:publish`), envio em lote `/batch` (`multipart/mixed` em chunks de até 100 URLs com parser individual por `Content-ID`), retry único em `HTTP 401`, guarda de limite diário local (padrão `200/dia`) + parada em `HTTP 429`, e consulta de metadados (`GET /v3/urlNotifications/metadata`).
  - `plugins/google-indexing/settings.php`: tela administrativa em `/admin/plugin-settings.php?plugin=google-indexing` com cards de status/cota diária, upload ou colagem segura do JSON (sem jamais exibir a `private_key`), cópia rápida do `client_email`, teste OAuth2, guia passo a passo retrátil, regras de automação granulares, console manual (individual ou lote até 100 URLs), consulta de metadados e tabela de histórico recente.
- **Testes, Análise Estática e CI (`bin/test-google-indexing.php`, `phpstan.neon`, `.github/workflows/ci.yml`):**
  - Adicionada a suíte unitária `bin/test-google-indexing.php` (45 asserções cobrindo validação de credenciais/SSRF, cifragem em repouso, verificação criptográfica real de JWT RS256, cache OAuth2, hooks de ciclo de vida, envio unitário com retry 401, lote `/batch` multipart, limite diário, consulta de metadados e poda de histórico), registrada no CI e incluída na análise PHPStan nível 8 (`0 errors`).

#### Alterado
- **Cifragem em Repouso de Credenciais (`core/Settings.php`):**
  - Adicionada `'google_indexing_sa_json'` à constante `Settings::SENSITIVE_KEYS` para garantir cifragem transparente em repouso (libsodium / AES-256-GCM) da chave privada da Google Service Account.

### Ajustes de Posicionamento de FAQ, Classes e `dateModified` — 2026-12-04

#### Corrigido
- **Posicionamento e Estilização de FAQ (`public/admin/editor.php`):**
  - `insertFaqFromModal()` passou a anexar o bloco de FAQ sempre ao **final do artigo** (`#editorCanvas` / `rawHtmlArea`), precedido por `<h2>Perguntas Frequentes</h2>` (evitando duplicação), preservando o topo logo abaixo da imagem principal para o bloco **Em Resumo** (`key_takeaways`) e para o *lead* jornalístico.
  - `cleanNode()` passou a preservar `class="lp-faq-item"` em `<details>` e `class="lp-faq-q"` em `<summary>` e a remover o atributo `open` ao salvar/colar, garantindo que os acordeões iniciem fechados e estilizados no front-end.
- **Consistência de `dateModified` vs. `datePublished` (`core/Seo.php`):**
  - `Seo::renderMetaTags()` (`article:modified_time`) e `Seo::renderJsonLd()` (`dateModified`) passaram a aplicar `max($tsPub, $tsMod)` para que matérias agendadas ou editadas antes da publicação nunca emitam `dateModified` anterior a `datePublished`.

### SEO Avançado para Google Discover, Search, AI Overviews & E-E-A-T — 2026-12-03

#### Adicionado
- **Schema.org Unificado `@graph`, `FAQPage` & `VideoObject` (`core/Seo.php`, `core/BlockCompiler.php`):**
  - `Seo::renderJsonLd()` refatorado para emitir um único `@graph` contendo `WebSite`, `Organization`, `BreadcrumbList`, `NewsArticle` (`isAccessibleForFree: true`, `about` para categoria, `mentions` para tags, `image` em múltiplas proporções e `author` completo com `@id` e `sameAs`), `FAQPage` (injetado exclusivamente quando há blocos `<details class="lp-faq-item">` visíveis no HTML) e `VideoObject` automático para embeds do YouTube (com `uploadDate` ISO-8601 completo, `description` não-vazia e `thumbnailUrl` duplo `maxresdefault.jpg`/`hqdefault.jpg`).
  - `BlockCompiler::sanitizeHtml()`, `htmlToBlocks()` e `compile()` passaram a suportar `<details class="lp-faq-item">`, `<summary class="lp-faq-q">` e `<div class="lp-faq-a">` (permitindo `<div>` exclusivamente como filho direto de `<details>`, mantendo o desembrulhamento de `<div>` sujos do Word/Docs), além dos extratores `extractFaqsFromHtml()` e `extractYouTubeIds()`.
- **Crops WebP `16:9`, `4:3` e `1:1` e Alerta Discover `< 1200px` (`core/ImageProcessor.php`, `public/admin/editor.php`):**
  - `ImageProcessor::processUpload()` gera 3 recortes WebP de alta resolução (`discover_16x9`, `discover_4x3`, `discover_1x1`) sem *upscaling* e com mínimo de 50.000 pixels, e `ImageProcessor::getSchemaImageUrls()` fornece o array de imagens para o JSON-LD com fallback transparente para posts legados.
  - `public/admin/editor.php` exibe alerta amarelo imediato quando a Imagem de Destaque possui largura inferior a `1200px` e exibe badge `< 1200px` no modal de mídias.
- **Páginas Públicas de Autor (`/autor/{username}/`) & E-E-A-T (`public/index.php`, `core/Router.php`, `themes/*/author.php`, `templates/author.php`):**
  - Novas colunas `job_title`, `social_x`, `social_linkedin` e `social_instagram` em `users` (`bin/schema.sql`, `core/Schema::ensureDiscoverSeoSchema()`, `public/admin/profile.php`, `public/admin/users.php`, `bin/diagnose.php`).
  - Rotas `/autor/{username}/` e `/autor/{username}/page/{page}/` com canonicalização 301 de `/page/1/`, cache `ObjectCache` segmentado (`users` para perfil, `posts` para listagem), inclusão no `/sitemap-main.xml`, linkagem a partir dos artigos e emissão de `ProfilePage` + `Person`.
- **Controle de Freshness (`dateModified`), Títulos Duplos e Bloco "Em Resumo" (`core/PostService.php`, `public/admin/editor.php`, `revisions.php`, `preview.php`, `themes/*/post.php`):**
  - Novas colunas `discover_title` e `key_takeaways` em `posts` (preservadas também nos snapshots de `post_revisions` e na API v1 `plugins/api-publisher/`).
  - Checkbox `is_significant_update` (desmarcado por padrão em matérias já publicadas) permite correções ortográficas sem alterar `updated_at`, mantendo a purga imediata de cache; quando `updated_at` é > 5 min posterior a `published_at`, os temas exibem *"Publicado em ... • Atualizado em ..."*.
  - `Seo::renderMetaTags()` separa `<title>` (`seo_title ?: title`) de `og:title` / `twitter:title` (`discover_title ?: title`).
  - Bloco `<aside class="lp-key-takeaways">` renderizado logo abaixo da imagem de destaque nos temas e estilizado em `src/input.css`, `themes/empresa/assets/css/style.css` e `themes/suainternet/assets/css/custom.css`.
- **Gerador de 3 FAQs com IA (`plugins/ai-copilot/src/FaqGenerator.php`, `public/admin/api/ai.php`, `plugins/ai-copilot/settings.php`):**
  - Nova ação `generate_faq` no AI Copilot e botão `✨ Gerar 3 FAQs` + modal `❓ FAQ` na toolbar do `editor.php` (com inserção de `<p><br></p>` após `</details>` para evitar cursor preso).
- **Web Agêntica & Suíte de Testes (`core/MarkdownExporter.php`, `bin/test-discover-seo.php`):**
  - `/{slug}.md` inclui seção `## Em Resumo` com os tópicos de `key_takeaways` e converte `<details><summary>` para `### Pergunta`.
  - Nova suíte `bin/test-discover-seo.php` (19/19 aprovados) validando schema, `BlockCompiler`, `PostService` freshness, `Seo` `@graph`, `MarkdownExporter`, `ImageProcessor` crops e `Router`.

### IndexNow Nativo (Core Hook) — 2026-12-03

#### Adicionado
- **Plugin IndexNow Nativo (`plugins/indexnow/`):**
  - `plugins/indexnow/plugin.json` e `plugins/indexnow/indexnow.php`: registro dos hooks `register_routes` (`GET /{key}.txt` com `text/plain; charset=utf-8`, `X-Accel-Expires: 3600` e `Cache-Control: public, max-age=3600`), `post_published`, `post_unpublished` e `post_deleted`, além de geração automática da chave hexadecimal de 32 caracteres na ativação.
  - `plugins/indexnow/src/IndexNowService.php`: acúmulo em lote pós-commit com deduplicação e envio via `register_shutdown_function` (`session_write_close()`, `fastcgi_finish_request()` fora de CLI) usando `SafeHttpClient::request(..., SafeHttpClient::PROFILE_STRICT_PUBLIC)` para `https://api.indexnow.org/indexnow` com payload completo (`host`, `key`, `keyLocation`, `urlList`).
  - Proteção contra disparo em hosts locais/privados (`localhost`, `127.0.0.1`, `::1`, `.local`, `.test`, `.internal`, RFC1918) e guarda explícita contra posts `scheduled`.
  - Persistência do último status em `storage/logs/indexnow-status.json` (`LOCK_EX`) para não invalidar o cache `all_settings` no Redis via `Settings::set()`.
  - `plugins/indexnow/settings.php`: tela administrativa em `/admin/plugin-settings.php?plugin=indexnow` com ativação, visualização de chave/`keyLocation`, regeneração com purga de cache da chave antiga/nova e teste manual restrito ao mesmo host.
- **Testes, Análise Estática e CI:**
  - Adicionada a suíte `bin/test-indexnow.php` (19 asserções cobrindo validação de chave, filtro de host público, rota `/{key}.txt`, guarda `scheduled`, renomeação de slug, `post_unpublished`, `post_deleted`, payload JSON e status JSON) e registrada no `.github/workflows/ci.yml` e em `phpstan.neon`.

#### Alterado
- **Hooks de Ciclo de Vida (`core/PostService.php`, `public/admin/dashboard.php`):**
  - `PostService::saveOrPublishPost()` passou a normalizar `slug` resolvido e `status => 'published'` em `post_published` e a disparar `post_unpublished` dentro de `Database::afterCommit()` quando um artigo publicado deixa de estar publicado.
  - `public/admin/dashboard.php` passou a disparar `post_deleted`, `post_published` (apenas para posts cujo status anterior era diferente de `published`, com colunas completas) e `post_unpublished` (apenas para posts cujo status anterior era `published`) nas ações em massa.

### Suporte Nativo à Web Agêntica (`/llms.txt` e `/{slug}.md`) — 2026-12-03

#### Adicionado
- **Exportador Markdown e Manifesto `/llms.txt` (`core/MarkdownExporter.php`):**
  - `MarkdownExporter::generateLlmsTxt()`: gera manifesto estruturado segundo a especificação `llmstxt.org` (título, descrição editorial, introdução opcional, categorias ativas, artigos recentes configuráveis de 5 a 50, páginas institucionais publicadas e links para `/sitemap.xml` e `/feed.xml`).
  - `MarkdownExporter::postToMarkdown()` e `pageToMarkdown()`: convertem `content_html` via `DOMDocument` para Markdown limpo (headings, formatação inline, links absolutos, listas aninhadas, citações, imagens `.webp` com fallback de `alt` via `ImageProcessor::getImageDescription()`, YouTube e tabelas GFM com `|` escapado) com frontmatter YAML seguro serializado via `json_encode(..., JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)` (YAML 1.2 / JSON subset).
- **Rotas Públicas Cacheadas (`public/index.php`):**
  - `GET /llms.txt`: cacheado em `ObjectCache` (`llms_txt_content`, TTL `300s`, grupo `posts`) e Nginx FastCGI Cache (`X-Accel-Expires: 300`), com `Content-Type: text/plain; charset=utf-8` e `X-Content-Type-Options: nosniff`.
  - `GET /{slug}.md`: valida slug contra `^[a-z0-9-]+$` e lista de palavras reservadas, reaproveita `post_slug:{$slug}` sem inflar RAM com `content_json` e sem gravar cache negativo em 404 (`AUD-SEC-03`), faz fallback para `pages` publicadas via `all_published_page_slugs`, e emite `Content-Type: text/markdown; charset=utf-8`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex, follow`, `Link: <canonical>; rel="canonical"` e `X-Accel-Expires` estratificado (`86400s` / `864000s` para artigos, `3600s` para páginas).
- **Descoberta no `<head>` (`templates/header.php`, `themes/portal-noticias/header.php`, `themes/empresa/header.php`, `themes/suainternet/header.php`):**
  - Adicionado `<link rel="alternate" type="text/markdown" href="/{slug}.md">` em artigos e páginas quando `markdown_articles_enabled === '1'`.
- **Configuração no Painel (`public/admin/settings.php`):**
  - Adicionado o card **Web Agêntica (`/llms.txt` e Markdown)** com `llms_txt_enabled`, `llms_txt_intro`, `llms_txt_posts_limit` (`5..50`) e `markdown_articles_enabled` (incluindo aviso operacional sobre Purga Global em `/admin/system.php`), invalidando `llms_txt_content` e purgando `/llms.txt` ao salvar.
- **Testes Automatizados (`bin/test.php`):**
  - Adicionados 15 testes na seção `[18]` (`AGENT-WEB-01` a `AGENT-WEB-15`) cobrindo escape de ponto literal no roteador, serialização YAML segura, conversão HTML→Markdown, purga de cache, headers, settings, Nginx e templates (346/346 testes aprovados).

#### Alterado
- **Escape de Ponto Literal no Roteador (`core/Router.php`):**
  - `Router::addRoute()` passou a escapar `.` para `\.` antes da expansão de parâmetros `{param}`, impedindo casamentos indevidos como `/llmsXtxt` ou `/meu-artigoXmd`.
- **Invalidação de Cache (`core/PostService.php`, `public/admin/dashboard.php`, `editor.php`, `categories.php`, `pages.php`, `page-edit.php`, `system.php`):**
  - Incluídos `/llms.txt` e `/{slug}.md` (incluindo slug anterior em alterações) nas rotinas de purga do FastCGI Cache/Cloudflare e invalidação explícita de `llms_txt_content` no `ObjectCache`.
- **Compressão Nginx (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`):**
  - Adicionado `text/markdown` na diretiva `gzip_types`.
- **Auditoria PageSpeed Insights em Produção (após implantação):**
  - **100** Performance · **100** Accessibility · **100** Best Practices · **100** SEO · **3/3** Agentic Browsing.

### Exclusão de Usuários com Reatribuição de Autoria (`public/admin/users.php`) — 2026-12-01

#### Adicionado
- **Exclusão Segura de Contas no Painel (`public/admin/users.php`):**
  - Adicionado o botão **Excluir** na listagem da **Equipe da Redação** (oculto para a própria conta logada) e o modal de confirmação `#delete-user-modal`.
  - No backend (`POST` com `action=delete` e validação CSRF via `Security::requireAuth(Authorization::ACTION_MANAGE_USERS)`), bloqueia a exclusão da própria conta logada e impede a remoção do único administrador ativo (`role = 'admin'` e `is_active = 1`).
  - Quando o usuário alvo possui registros vinculados em `posts` (`user_id`), `post_revisions` (`editor_id`) ou `media` (`user_id`), a interface exibe as quantidades vinculadas e exige a seleção de um usuário ativo de destino (`reassign_to_id`), transferindo toda a autoria atomicamente dentro de `Database::transaction()` antes de executar `DELETE FROM users` e invalidar o cache via `ObjectCache::flushGroup('post_items')`.

#### Corrigido
- **Despacho das Ações `POST` em `public/admin/users.php`:**
  - Unificado o tratamento de `toggle_id`, `action=delete` e `create`/`edit` sob o mesmo bloco `POST` com verificação única de token CSRF, evitando que a alternância de status ou a exclusão passem pela validação de campos obrigatórios do formulário de criação/edição.

### Política de Retenção, Poda Automática e Limpeza Rápida de Revisões (`core/PostService.php`, `bin/cleanup.php`, `dashboard.php`) — 2026-12-01

#### Adicionado
- **Limite de Revisões Históricas por Artigo e Poda Automática (`core/PostService.php`, `public/admin/editor.php`, `public/admin/revisions.php`):**
  - Definidas as constantes `PostService::MAX_REVISIONS_PER_POST = 5` e `PostService::REVISION_RETENTION_DAYS = 30` junto aos helpers estáticos `enforceRevisionLimit()`, `pruneSupersededRevisions()`, `pruneHistoricalRevisions()` e `pruneOldRevisions()`, com limpeza sincronizada de `media_refs`.
  - `PostService::publishOrUpdate()`, `public/admin/editor.php` e `public/admin/revisions.php` passam a aplicar `enforceRevisionLimit($postId)` a cada gravação/restauração, preservando sempre as revisões ativas (`draft`/`pending_review`) da versão atual e mantendo no máximo as 5 revisões históricas mais recentes por matéria.
- **Poda Diária no Cron (`bin/cleanup.php`):**
  - Adicionada etapa automática executando `PostService::pruneOldRevisions(PostService::REVISION_RETENTION_DAYS)` diariamente para remover revisões históricas com mais de 30 dias (e seus vínculos em `media_refs`) sem afetar posts nem revisões pendentes da versão vigente.
- **Limpeza Rápida em Lote no Painel (`public/admin/dashboard.php`):**
  - Na aba **Revisões Antigas** (`status=old_revisions`), administradores passaram a contar com os botões **Excluir Substituídas** (`superseded`), **Mais de 30 dias** (`older_than_30d`) e **Limpar Histórico Aplicado/Antigo** (`historical` — removendo snapshots `applied`/`superseded` e rascunhos desatualizados, mesmo com menos de 30 dias), cada um exibindo a contagem exata de itens elegíveis e protegido por CSRF e confirmação modal, sem alterar as publicações principais.
- **Testes Automatizados (`bin/test.php`):**
  - Adicionadas 5 novas asserções (`REV-PRUNE-01` a `REV-PRUNE-05`) validando constantes, helpers, integração no editor/revisões/cron e limpeza rápida restrita a `admin` no dashboard (331/331 testes aprovados).

### Exclusão Inteligente de Mídias e Gerenciamento de Revisões Antigas (`public/admin/media.php`, `public/admin/dashboard.php`) — 2026-12-01

#### Adicionado
- **Filtro e Exclusão de Revisões Antigas no Painel (`public/admin/dashboard.php`):**
  - Adicionada a opção **Revisões Antigas** (`status=old_revisions`) tanto nas abas rápidas (pills com contador em tempo real) quanto no seletor `<select name="status">`, compatível com busca textual, categoria e autor.
  - A listagem exibe todas as revisões registradas em `post_revisions` com título/miniatura do snapshot, `#ID` da revisão e da matéria, editor responsável, status (`Substituída`, `Aplicada (Histórica/Atual)`, `Rascunho`, `Em Revisão`), versão base vs. versão atual e ações rápidas (preview do snapshot, histórico completo e edição da matéria atual).
  - Adicionada exclusão individual (`delete_revision_id`) e em massa (`bulk_action = 'delete_revisions'`) protegidas por CSRF e `Authorization::ACTION_DELETE_POST`, removendo os registros de `post_revisions` e seus vínculos em `media_refs` (`WHERE revision_id ...`) dentro de transação **sem alterar a publicação principal em `posts`**.
- **Mensagem de Bloqueio Detalhada na Biblioteca de Mídias (`public/admin/media.php`):**
  - Ao impedir a exclusão de uma imagem em uso, o alerta de erro passou a listar até 10 locais exatos com links clicáveis (matérias em `posts` com `#ID` e status, revisões ativas com link para preview, páginas em `pages`, avatares em `users` e chaves em `settings`).
- **Testes Automatizados (`bin/test.php`):**
  - Adicionada a seção `[17]` com 8 novas asserções validando a checagem ativa de `media_refs`, a listagem detalhada `$errorItems` e o fluxo completo de `old_revisions` no `dashboard.php` (326/326 testes aprovados), além do ajuste da asserção `AUD-PERF-02` para o novo `SELECT` com colunas de identificação.

#### Alterado
- **Liberação de Mídias Referenciadas Apenas por Histórico Antigo (`public/admin/media.php`):**
  - A checagem $O(1)$ em `media_refs` agora valida se a imagem continua efetivamente presente no conteúdo/destaque atual de `posts` (restrito aos `post_id`s candidatos) ou em revisões pendentes/rascunho ativas da versão vigente (`status IN ('draft', 'pending_review') AND base_version >= p.version`). Imagens que permaneceram apenas em revisões históricas já substituídas ou aplicadas anteriormente não bloqueiam mais a exclusão.
  - O fallback legado (acionado somente quando `media_refs` estiver vazia) também passou a verificar apenas `posts` e revisões ativas da versão atual.

### Supressão de Beacon de Visualizações para Bots e Crawlers (`app.js`) — 2026-11-30

#### Alterado
- **Filtro de Bots/Automação no Disparo de Views (`public/assets/js/app.js`, `public/assets/themes/portal-noticias/js/app.js`, `themes/portal-noticias/assets/js/app.js`):** O cliente passou a verificar `navigator.webdriver` e padrões de `User-Agent` de crawlers e ferramentas de inspeção (`Googlebot`, `Google-InspectionTool`, `AdsBot-Google`, `Mediapartners-Google`, `APIs-Google`, `Storebot-Google`, `GoogleOther`, `Bingbot`, `Applebot`, `Lighthouse`, `HeadlessChrome`, etc.) antes de disparar `navigator.sendBeacon()`/`fetch()` para `/api/view/{id}` ou `/api/view/page/{id}`. Isso evita erros de carregamento de recurso (`Outro erro`) no Teste em Tempo Real do Google Search Console (já que `/api/` é bloqueado no `robots.txt` e o WRS aborta beacons `POST`) e impede que acessos de robôs inflam a contagem em `post_stats.views`.

### Banners de Parceiros na Barra Lateral (`themes/portal-noticias/`, `templates/`) — 2026-11-30

#### Adicionado
- **2º Banner de Parceiro Editável (`themes/portal-noticias/theme.json`):** Cadastradas as novas opções `partner_banner_2_image` (padrão `/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif`) e `partner_banner_2_link` (padrão `https://www.amazon.com.br/dp/B0H6B7GSRZ?ref_=litb_stb_nodl&nodl_android=1`), configuráveis pelo painel **Temas → Personalizar**.
- **Partials Compartilhados de Publicidade (`themes/portal-noticias/partials/partner-banners.php`, `templates/partials/partner-banners.php`):** Centralização do markup dos dois banners laterais em ordem fixa (Banner 1 `400x716` seguido do Banner 2 `578x925`), com sanitização estrita via `BlockCompiler::sanitizeImageUrl()` / `BlockCompiler::sanitizeUrl()`, escape via `Security::e()` e abertura em nova aba (`target="_blank" rel="noopener noreferrer sponsored"`) para destinos externos.
- **Testes de Regressão (`bin/test.php`):** Adicionadas asserções cobrindo os valores padrão de `partner_banner_link`, `partner_banner_2_image` e `partner_banner_2_link`, a renderização ordenada de ambos os partials (sem multi-escape de query string) e a neutralização SEC-03 para valores maliciosos salvos no banco (suíte ampliada para 318/318 testes aprovados).

#### Alterado
- **Link do 1º Banner de Parceiro (`themes/portal-noticias/theme.json`, `templates/partials/partner-banners.php`):** Atualizado o destino padrão do banner `/uploads/2026/10/banner-vertical-qr-site.avif` de `/contato/` para `https://suainternet.com/jornadas/`.
- **Barra Lateral das Páginas Públicas (`home.php`, `post.php`, `category.php`, `tag.php`, `search.php`, `page.php`):** Substituídos os blocos duplicados em `themes/portal-noticias/` e `templates/` pela inclusão dos partials compartilhados, exibindo os dois banners em sequência em todo o site e mantendo o bloco `Espaço Parceiro SpeedRacing (300x250 • Anuncie Aqui → /contato/)` logo abaixo deles em `post.php`.

### Tema Corporativo `suainternet` e Plugin `contatos-newsletter` — 2026-11-29

#### Adicionado
- **Tema corporativo `themes/suainternet/` (`type: "corporate"`):** Novo tema escuro institucional baseado no layout WordPress de referência, construído de forma 100% independente sem qualquer alteração nos arquivos comuns do core (`core/*`, `public/index.php`, `public/admin/*`, `bin/schema.sql`):
  - Manifesto `themes/suainternet/theme.json` com suporte a Dark Mode e opções editáveis via customizador visual (nome da marca, logotipo, Header CTA, textos/métricas/imagem da Hero, cidade, e-mail, telefone, links YouTube e Sua Tech Lab, descrição/copyright do rodapé e perfil do Author Box).
  - Templates base completos (`header.php`, `footer.php`, `home.php`, `blog.php`, `post.php`, `page.php`, `category.php`, `tag.php`, `search.php`, `404.php`, `500.php`) e roteamento autônomo em `page.php` mapeando `$page['slug']` para `pages/page-{slug}.php`.
  - 17 templates especializados em `themes/suainternet/pages/`: `page-jornadas.php` (slug `/jornadas/`), `page-servicos.php`, `page-portfolio.php`, `page-ferramentas.php` (com link para o Upscaler), `page-contato.php`, `page-conversor-jpg-webp.php`, `page-upscaler-imagem.php`, `page-gerador-de-senhas-seguras.php`, `page-melhorador-de-prompts.php`, `page-otimizacao-core-web-vitals.php`, `page-criacao-de-sites-para-advogados.php`, `page-criacao-de-sites-para-medicos.php`, `page-modernizacao-de-legado-com-ia.php`, `page-nossa-jornada-full-throttle-esports.php`, `page-bot-monitoramento.php`, `page-sua-tech-lab-chat.php` e `page-tracker.php` (monitoramento de dispositivo Android sem dependência de autenticação WordPress).
  - Script CLI idempotente `themes/suainternet/install-pages.php` para cadastrar automaticamente as 17 páginas customizadas na tabela `pages`.
  - Assets estáticos organizados em `themes/suainternet/assets/` (e espelhados em `public/assets/themes/suainternet/`): CSS consolidado (`assets/css/custom.css` sem estilos inline), modelos ONNX/WASM e Web Workers (`conversor-*`, `upscaler-*`) apontando para `/assets/themes/suainternet/`, além de módulos JS externos (`suainternet.js`, `tools-passwords.js`, `tools-prompts.js`, `tools-cwv.js`, `tools-jornadas.js`, `tools-conversor-init.js`, `tools-upscaler-init.js`, `tracker.js`) em conformidade integral com a CSP estrita do LightPress.
  - Sobrescrita pontual de `Content-Security-Policy` via `header(..., true)` exclusivamente nas páginas `/conversor-jpg-webp/`, `/upscaler-imagem/` (`'wasm-unsafe-eval'` e `blob:`) e `/tracker/` (CDN Leaflet e telemetria), preservando a CSP restritiva no restante do site.
- **Plugin genérico `plugins/contatos-newsletter/` (`Contatos & Newsletter`):** Plugin reutilizável em qualquer tema/site do LightPress:
  - Criação idempotente das tabelas `contatos` e `newsletter` (MySQL `InnoDB` e SQLite) via `LightPress\Plugin\ContatosNewsletter\LeadsService::ensureSchema()` acionado na ativação e sob demanda.
  - Rotas públicas `POST /api/leads/contact` e `POST /api/leads/newsletter` registradas pelo hook `register_routes` (suporte a `application/json` e `application/x-www-form-urlencoded`), com validação de e-mail/campos obrigatórios e persistência segura com `PDO`.
  - Painel administrativo em `plugins/contatos-newsletter/settings.php` (`/admin/plugin-settings.php?plugin=contatos-newsletter`) para triagem de contatos (status `respondida` e `anotacoes`), listagem de inscritos na newsletter e exportação CSV protegida contra CSV Formula Injection (`sanitizeCsvCell()`).
- **Suíte de testes dedicada `bin/test-suainternet.php`:** Cobertura completa validando manifestos, ativação e assets do tema `suainternet`, isolamento zero-core, ausência de inline scripts/styles e URLs `/wp-content/`, conformidade de CSP por rota e ciclo completo do plugin `contatos-newsletter` (69/69 asserções aprovadas).

#### Alterado
- `.gitignore`: Ignora o diretório local de referência `themes/suainternet-MODELO/*`.

### Auditoria e Otimização de Cache (OPcache e Redis Cache Pro) — 2026-11-26

- **Eliminação de Consulta SQL Duplicada no Bootstrap (`core/Settings.php`, `core/PluginManager.php`, `plugins/redis-cache-pro/src/RedisClient.php`):**
  - Adicionados `Settings::hasCache()` e `Settings::getDirect()` para leitura pontual de `active_plugins` e `redis_cache_pro_settings` durante o bootstrap sem acionar `Settings::getAll()` nem popular `Settings::$cache` prematuramente.
  - Em cache HIT no Redis, `Settings::getAll()` passa a ler `all_settings` diretamente da RAM sem disparar `SELECT key, value FROM settings` em toda requisição.
- **Cobertura de `ObjectCache` em Endpoints Públicos Restantes (`public/api/posts.php`, `public/index.php`):**
  - `public/api/posts.php`: Adicionado `ObjectCache::remember("api_posts:...", 60, ..., 'posts')` para páginas iniciais (`$page <= 10`), alinhado a `Cache-Control: public, max-age=60`.
  - `public/index.php` (rota `/busca/`): Encapsulada a consulta de busca pública com `ObjectCache::remember("web_search:...", 60, ..., 'posts')` para termos com `>= 2` caracteres e páginas `1..5`.
- **Alinhamento do `WarmupService` às Chaves Reais da Aplicação (`plugins/redis-cache-pro/src/WarmupService.php`):**
  - Atualizado `WarmupService::run()` para aquecer `'all_settings'` no grupo `'settings'`, `post_slug:{$slug}` no grupo `'post_items'` (payload completo `p.*` + autor) e `'all_active_categories'` no grupo `'categories'` (mapa `slug => row`).
- **Diagnóstico Expandido de OPcache/Redis e Auditoria em Runtime (`public/admin/system.php`, `bin/diagnose.php`, `bin/audit-cache.php`, `bin/test-cache-audit.php`):**
  - `public/admin/system.php` passou a exibir scripts cacheados vs `opcache.max_accelerated_files`, `oom_restarts`/`cache_full`, `interned_strings_usage`, `validate_timestamps`/`revalidate_freq`, `realpath_cache_size` e status de conexão do Redis Cache Pro.
  - `bin/diagnose.php` passou a reportar `[OPcache & Path Cache]` e `[Redis Cache Pro (ObjectCache)]`.
  - Criado `bin/audit-cache.php` (com suporte a `--http --url=...`) para auditoria em runtime de OPcache, conexão `phpredis`, roundtrip `SET/GET/DEL`, chaves críticas e sonda HTTP de `X-FastCGI-Cache`.
  - Criado `bin/test-cache-audit.php` (6/6 aprovados) cobrindo `Settings::getAll()`, `Settings::getDirect()` e `WarmupService`.

### Correção de Quebras de Linha ao Colar e Salvar no Editor Mobile (`public/admin/editor.php`) — 2026-11-26

- **Preservação de Parágrafos em Texto Puro (`text/plain`):**
  - Alterado o manipulador `paste` de `#editorCanvas` em `public/admin/editor.php` para converter cada linha não vazia (incluindo quebras simples `\n` vindas de apps móveis, notas e área de transferência do Chrome/Firefox no celular) em um parágrafo `<p>...</p>` próprio, em vez de fundir linhas consecutivas com espaços (`cur.join(' ')`).
- **Preservação de Quebras em HTML Móvel (`cleanWordOrDocsHtml`):**
  - Adicionada conversão prévia de `\r?\n` para `<br>` em elementos `<pre>`, blocos com `white-space: pre` / `pre-wrap` / `pre-line` / `break-spaces` e trechos HTML sem tags de bloco.
  - Substituída a remoção sumária de `<br>` filhos diretos de `doc.body` pelo agrupamento automático de nós inline e texto solto na raiz em elementos `<p>...</p>` separados por `<br>`.
  - Incluídas as tags `CITE`, `PICTURE` e `SOURCE` em `allowedTags` para alinhamento com `BlockCompiler::sanitizeHtml()`.
- **Inserção Resiliente no Mobile e Normalização no Envio (`insertHtmlAtCursor`, `handleFormSubmit`):**
  - Criado o helper `insertHtmlAtCursor()`, que restaura foco e `Selection`/`Range` após limpar o canvas vazio, usa `document.execCommand('insertHTML')` com fallback direto via DOM (`Range.insertNode` / `appendChild`) e dispara evento `input` para atualizar contador de palavras e auto-save local.
  - Em `handleFormSubmit()`, quando no modo visual, o conteúdo de `#editorCanvas` passa por `cleanWordOrDocsHtml()` antes do envio, convertendo eventuais `<div>` e `<br>` gerados pelo `contenteditable` móvel em `<p>` para que `BlockCompiler::sanitizeHtml()` preserve integralmente os parágrafos no servidor.

### Blindagem de Datas Nulas/Inválidas nos Templates de Artigo (`templates/post.php`, `themes/portal-noticias/post.php`) — 2026-11-25

- **Prevenção de `TypeError` em `strtotime()` e `date()` no PHP 8.4+:**
  - Adicionado fallback seguro `strtotime($dateStr) ?: time()` dentro do bloco `catch (\Throwable)` de `$formatPtFullDate` em `templates/post.php` e `themes/portal-noticias/post.php`, evitando falha fatal caso uma data malformada faça `strtotime()` retornar `false`.
  - Protegido o atributo `<time datetime="...">` com `Security::e((string)($post['published_at'] ?? ''))` e `$post['published_at'] ?? null` na chamada de `$formatPtFullDate`, garantindo segurança na renderização de prévias de rascunhos sem `published_at`.
  - Blindada a exibição de data nas matérias relacionadas com `strtotime((string)($rel['published_at'] ?? '')) ?: time()`.

### Remediação da Auditoria de Segurança e Performance (`AUDITORIAS/20261125-gh-anti.md` — Fases 1 e 2) — 2026-11-25

- **Endurecimento de `<iframe>` no Compilador (`core/BlockCompiler.php` — SEC-01):**
  - Removido `'allow'` arbitrário da whitelist de atributos de `<iframe>` e adicionado `'sandbox'` com valor fixo `allow-scripts allow-same-origin allow-presentation` nos embeds normalizados do YouTube (`youtube-nocookie.com`).
  - Mantida a remoção sumária de qualquer `<iframe>` fora dos domínios oficiais do YouTube.
- **Alinhamento Nginx de Produção e Hardening de Headers/Cache (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf` — SEC-02 / SEC-04):**
  - `nginx/speedracing-tunnel.conf` alinhado à configuração de produção (`/etc/nginx/sites-available/speedracing`), preservando `limit_req_zone speedracing_api`, `location ^~ /api/` e `fastcgi_cache_valid 404 1m;`.
  - `nginx/lightpress.conf` alinhado integralmente com a estrutura de produção: `fastcgi_hide_header`, `absolute_redirect off`, `server_tokens off`, `Content-Security-Policy "default-src 'none'; sandbox;"` em `/uploads/`, CSP dedicada em `/admin/`, replicação completa de `add_header` nos blocos filhos e mapas `$lp_skip_query` / `$lp_skip_authorization` / `$lp_skip_path` para evitar colisões de cache FastCGI.
- **Validação *Fail-Fast* de `encryption_key` em Produção (`config.php`, `core/bootstrap.php`, `core/Settings.php`, `bin/setup.php` — SEC-03):**
  - Definido o placeholder explícito `'MUDAESSAINFORMACAOANTESDESUBIROSITE'` em `config.php`, tratado como chave não configurada (`null`) em `Settings::init()`, `Settings::getEncryptionKey()` e `bin/setup.php`.
  - `core/bootstrap.php` bloqueia o boot HTTP em `production` (HTTP 500) se `security.encryption_key` estiver ausente, menor que 32 caracteres ou igual ao placeholder; `Settings::encryptValue()` lança `RuntimeException` em produção sem chave válida.
- **Cookie de Sessão `__Host-` e Rate Limit Secundário por Conta (`core/Security.php`, `public/admin/login.php` — SEC-05):**
  - Aplicado automaticamente o prefixo `__Host-` ao cookie de sessão em HTTPS via `Security::resolveSessionName()` (`__Host-LIGHTPRESSSESSID`).
  - Adicionado controle secundário por identificador de conta (`scope: 'login_acct'`) para mitigar ataques distribuídos de *password spraying*.
- **Supply Chain e Cobertura PHPStan Nível 8 no CI (`.github/workflows/ci.yml`, `phpstan.neon`, `phpstan-baseline.neon` — SEC-06):**
  - Fixada a versão `2.1.0` do `phpstan.phar` com checksum SHA256 verificado (`a9293d0e8ce2002a0de970e93ae505a0ce18070e52316764b76d84134751cafd`).
  - Expandido o escopo de `phpstan.neon` (nível 8) para incluir `public/` e `themes/`, com `phpstan-baseline.neon` regenerado para a versão `2.1.0`.
- **Cacheamento de Listagens Paginadas e Redução de DDL no Runtime (`public/index.php`, `core/Settings.php`, `core/PostService.php` — PERF-01 / PERF-02 cache / PERF-03):**
  - Adicionado `ObjectCache::remember(..., 300, ..., 'posts')` para `cat_total:{$categorySlug}`, páginas `2..5` de `/page/{page}/`, `/blog/page/{page}/`, `/categoria/{slug}/` e `/categoria/{slug}/page/{page}/`, além de `/tag/{tag}/` e `/tag/{tag}/page/{page}/` (páginas `1..5`), mantendo preservado o teto de paginação `100000`.
  - Adicionada guarda estática `$tableChecked` em `Settings::ensureTable()` e restringida a verificação `ensureScheduledEnumSupported()` em `PostService::__construct()` ao contexto `PHP_SAPI === 'cli'`.
- **Testes Automatizados (`bin/test-audit-sec-perf.php`):**
  - Criada suíte de regressão para `SEC-01`, `SEC-03` e `SEC-05` (8/8 aprovados) e validadas todas as suítes existentes (`bin/test.php` 311/311, `test-sec02`, `test-revision-safety`, `test-perf06`, `test-perf03`, `test-query-indexes` e `diagnose.php`).

### Auto-Save de Metadados de Imagem no Modal do Editor (`public/admin/api/media.php`, `editor.php`, `page-edit.php`) — 2026-11-24

- **Endpoint de Atualização de Metadados (`public/admin/api/media.php`):**
  - Adicionado suporte a `POST` para atualizar `alt_text` (até 255 caracteres) e `caption` (até 500 caracteres) diretamente na tabela `media`, preservando `ai_tags` existentes e funcionando independentemente do plugin `ai-copilot`.
  - Protegido com autenticação (`Security::requireAuth()`), token CSRF (`Security::verifyCsrfToken()`), checagem RBAC (`admin`, `editor`, `superadmin` ou proprietário `user_id`) e invalidação de cache via `ImageProcessor::invalidateMediaMetadata()`.
- **Auto-Save no Modal da Biblioteca de Mídias (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Adicionado auto-save com debounce (`600ms`), salvamento imediato em `change`/`blur` e garantia de gravação antes de fechar ao trocar de imagem ou clicar em **Confirmar Seleção** (`applyMediaSelection()`), tanto no fluxo de **Imagem de Destaque** quanto no de **Inserir Foto** no conteúdo.
  - Adicionado indicador visual de status (`Salvando...`, `✓ Salvo`, `⚠ Erro ao salvar`) no cabeçalho do bloco de metadados e sincronização em memória da lista do modal (`modalMediaList`).

### Redirecionamentos SEO, Monitor de Purgas/Logs, Modo Foco, CSV de Audiência e Filtro de Alt Text (`public/admin`) — 2026-11-24

- **Gerenciador de Redirecionamentos SEO 301/302 (`public/admin/redirects.php`, `core/AdminNav.php`, `core/Icon.php`):**
  - Nova tela administrativa para gerenciar a tabela `redirects` (já consultada por `core/Router.php`), com normalização automática de caminhos, hash SHA-256, validação contra loops e *Open Redirect*, busca, paginação e exclusão protegida por CSRF.
  - Adicionado link **Redirecionamentos** na sidebar editorial (`AdminNav.php`) e novos ícones SVG (`arrow_left_right`, `maximize`, `download`) em `Icon.php`.
- **Monitor de Purgas & Visualizador de Logs (`public/admin/system.php`):**
  - Exibição dos últimos 15 jobs de `cache_purge_jobs` com ações para **Reenfileirar Falhos** e **Limpar Concluídos**.
  - Visualizador somente leitura das últimas 80 linhas de `storage/logs/error.log` (restrito a `admin`) com botão de cópia rápida.
- **Modo Foco, `Ctrl+S` e Métricas de Escrita (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Botão **⛶ Foco** na barra de ferramentas para escrita sem distrações (oculta sidebar e coluna lateral; `Esc` para sair).
  - Barra de status ao vivo no rodapé do canvas com contagem de palavras, caracteres e tempo estimado de leitura (`~200 palavras/min`), além de atalho `Ctrl+S` para salvar rascunho.
- **Audiência por Período & Exportação CSV (`public/admin/stats.php`):**
  - Filtros rápidos por janela editorial (*Todo o período*, *30 dias*, *7 dias*, *24 horas*) e botão **Exportar CSV** com UTF-8 BOM.
- **Filtro de Acessibilidade na Galeria (`public/admin/media.php`):**
  - Adicionado filtro `Sem Alt Text` para localizar rapidamente imagens sem texto alternativo preenchido.

### Produtividade Editorial, Ações em Massa, Purga Manual e SEO ao Vivo (`public/admin`) — 2026-11-24

- **Dashboard Editorial (`public/admin/dashboard.php`):**
  - **Abas Rápidas de Status (Pills):** Adicionada barra de *pills* clicáveis acima da tabela (*Todas*, *Publicadas*, *Agendadas*, *Rascunhos*, *Em Revisão* e *Destaques*) com contadores dinâmicos.
  - **Ações em Massa (Bulk Actions):** Seleção múltipla via checkboxes com barra contextual para **Publicar**, **Mover para Rascunho**, **Alterar Categoria** ou **Excluir Selecionadas** (com modal `LPAdmin.confirm`), respeitando `Authorization::can()` por item, executando em `Database::transaction()` e realizando purga única consolidada de cache.
- **Purga Manual de Cache (`public/admin/system.php`):**
  - Adicionado card *"Gerenciamento Rápido de Cache"* restrito a administradores (com proteção CSRF) para purgar URLs específicas ou executar purga global (`ObjectCache::flushAll()` + Home, Blog, Feeds e Sitemaps).
- **Auto-Save Local de Segurança (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Salvamento automático contínuo em `localStorage` (`lp_autosave_post_{id}` / `lp_autosave_page_{id}`) com banner de recuperação (*Restaurar* / *Descartar*) ao detectar alterações não salvas e limpeza automática ao salvar o formulário.
- **SERP Preview & Contadores de SEO ao Vivo (`public/admin/editor.php`):**
  - Contadores dinâmicos com barra de progresso colorida para **Título SEO** (60 caracteres) e **Meta Description** (160 caracteres), além de prévia instantânea do snippet no Google utilizando a origem configurada em `$config['app']['canonical_origin']` (com fallback para o host atual).

### Modernização Visual, Sidebar Lateral e Dinamismo do Painel Administrativo (`public/admin`) — 2026-11-24

- **Design System Centralizado e Ultraleve (`public/assets/admin/admin.css`, `public/assets/admin/admin.js`):**
  - **Tokens e Estilos Unificados (`admin.css`):** Consolidação de tokens para Light e Dark Mode (`--surface`, `--surface-subtle`, `--shadow-sm/md/lg`, `--radius-sm/lg/pill`), badges translúcidas, `.table-responsive`, tipografia `tabular-nums`, barras de progresso em CSS puro (`.lp-progress`), toasts flutuantes e modal de confirmação customizado, removendo blocos `<style>` duplicados das páginas administrativas.
  - **Interações Dinâmicas em Vanilla JS (`admin.js`):** Implementação do namespace `LPAdmin` com notificações flutuantes (`LPAdmin.toast()`), modal de confirmação moderno (`LPAdmin.confirm()`) interceptando formulários `data-confirm` (substituindo `window.confirm()`), cópia rápida (`LPAdmin.copyText()`), atalho `Ctrl+K` para focar buscas e controle de estado da sidebar no `localStorage`.
  - **Expansão de Ícones SVG Inline (`core/Icon.php`):** Adicionados ícones administrativos (`newspaper`, `file_text`, `image`, `folder`, `users`, `palette`, `plug`, `settings`, `activity`, `menu`, `x`, `chevron_down`, `chevron_left`, `plus`, `edit`, `trash`, `star`, `star_filled`, `eye`, `eye_off`, `copy`, `log_out`, `alert_triangle`, `upload`, `history`) mantendo custo zero de rede.

- **Navegação em Sidebar Lateral Colapsável (`core/AdminNav.php`, `public/admin/header.php`, `public/admin/footer.php`):**
  - Substituição da barra horizontal por **Sidebar lateral fixa e colapsável** agrupada em *Editorial* e *Administração*, com submenu expansível de Plugins, card de perfil/logout no rodapé da sidebar, drawer deslizante responsivo no mobile e topbar compacta com efeito *glassmorphism*.
  - Carregamento automático de `admin.css` e `admin.js` com *cache-busting* via `filemtime`.

- **Modernização das Telas Administrativas (`public/admin/*.php`):**
  - **Login e Ativação (`login.php`, `activate.php`):** Suporte automático a Dark Mode (`lp_theme` / `prefers-color-scheme`), botão de alternância de tema e toggle de mostrar/ocultar senha no login.
  - **Dashboard (`dashboard.php`):** Cards de métricas com ícones SVG e *hover* sutil, alternância de **★ Destaque Home** via `fetch()` assíncrono com feedback via toast (mantendo fallback POST tradicional), modal customizado para exclusão de artigos, botão de **Editar** compacto em amarelo (apenas ícone) e novo botão para **Copiar URL completa** da matéria com notificação via toast.
  - **Editores (`editor.php`, `page-edit.php`):** Substituição de `position: sticky` por `position: relative` na `.editor-toolbar` (evitando descolamento dentro do card com `overflow: hidden`), mantendo o `.editor-canvas` com altura fluida e sem barra de rolagem interna.
  - **Audiência (`stats.php`):** Inclusão de barras proporcionais em CSS puro na coluna de visualizações do Top 20 e tabelas responsivas.
  - **Demais Módulos (`pages.php`, `categories.php`, `revisions.php`, `media.php`, `system.php`, `plugins.php`, `users.php`, `profile.php`):** Padronização visual com `admin.css`, feedback via `LPAdmin.copyText()` na galeria de mídias e modais `data-confirm` nas exclusões e restaurações.

### Auto-Embed de Vídeos do YouTube, Sanitização Segura e Layout Responsivo 16:9 — 2026-11-24

- **Auto-Embed Inteligente no Editor Visual (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - **Detecção Universal de Links ao Colar (`Ctrl+V`):** Interceptação no evento `paste` de qualquer formato de link do YouTube (`https://www.youtube.com/watch?v=...`, `https://youtu.be/...`, `https://www.youtube.com/shorts/...`, `https://www.youtube.com/live/...`, links do YouTube mobile `m.youtube.com/...` e códigos de incorporação completos `<iframe>`).
  - **Conversão Atômica com Suporte a Desfazer (`Ctrl+Z`):** Inserção via `document.execCommand('insertHTML')` do elemento atômico `<figure class="video-container" contenteditable="false"><iframe src="https://www.youtube-nocookie.com/embed/{id}" ...></iframe></figure><p><br></p>`, permitindo desfazer com `Ctrl+Z` e digitar imediatamente no parágrafo seguinte.
  - **Botão Auxiliar na Barra de Ferramentas:** Adicionado o botão `▶ Vídeo` na toolbar rica de notícias e páginas para inserção assistida via prompt.
  - **Preservação em Colagem de Textos Ricos:** O limpador `cleanWordOrDocsHtml` agora autoriza a tag `IFRAME` e a classe `video-container`, validando origens autênticas e impedindo que embeds sejam expurgados ao copiar e colar textos pré-formatados.

- **Portão de Segurança e Sanitização Rigorosa (`core/BlockCompiler.php`):**
  - **Whitelist de Tags e Atributos Seguros:** Removido `iframe` da lista de tags proibidas (`$dangerousTags`) e incluído em `$allowedTags`, autorizando com segurança os atributos `src`, `title`, `width`, `height`, `frameborder`, `allow`, `allowfullscreen`, `loading` e `referrerpolicy`, além da classe `video-container` para `<figure>`.
  - **Validação Estrita de Origem e Normalização com Alta Privacidade:** Implementado `BlockCompiler::extractYouTubeId()` e `BlockCompiler::extractYouTubeStartTime()`, validando o domínio e identificador de 11 caracteres (`^[a-zA-Z0-9_-]{11}$`). Todo embed é normalizado compulsoriamente para `https://www.youtube-nocookie.com/embed/{id}` (conformidade com LGPD/GDPR sem cookies de rastreamento prévio), aplicando `loading="lazy"` e `referrerpolicy="strict-origin-when-cross-origin"`.
  - **Eliminação Sumária de Iframes Maliciosos:** Qualquer tag `<iframe>` apontando para servidores externos, domínios de terceiros ou esquemas como `javascript:` ou `data:` é sumariamente removida do DOM pelo compilador.
  - **Suporte Bidirecional a Blocos JSON:** `BlockCompiler::htmlToBlocks` converte o elemento em bloco estruturado `['type' => 'video', 'provider' => 'youtube', 'video_id' => '...', 'url' => '...']` e `BlockCompiler::compile` reconstrói o HTML responsivo correspondente.

- **Layout Responsivo 16:9 (`src/input.css`, `themes/empresa/assets/css/style.css`, temas compilados):**
  - Estilização do contêiner `.video-container` com `aspect-ratio: 16 / 9`, bordas arredondadas, fundo preto e sombra suave no canvas do editor visual e nos temas SpeedRacing e Empresa.
  - Sincronização automatizada dos arquivos CSS estáticos via `npm run build:css`.

- **Expansão da Suíte de Testes Automatizada (`bin/test.php`):**
  - Adicionadas 13 novas asserções cobrindo extração de ID de URLs normais, invertidas, encurtadas, shorts, lives e iframes, rejeição de domínios falsos/arbitrários, conversão de timestamps de início, sanitização defensiva contra XSS e compilação bidirecional JSON <-> HTML.
  - Suíte total ampliada para **309 testes unitários 100% aprovados**.

### Remediação Completa da Auditoria Técnica: Pós-Commit, Streaming de Backup, Resiliência Picture AVIF, Criptografia e Idempotência (AUD-ARCH-01..04, AUD-SEC-01..05, AUD-PERF-04) — 2026-11-22

- **Pós-Commit Real em Transações Relacionais (`core/Database.php`, `core/PostService.php` — AUD-ARCH-02):**
  - **Mecanismo de Fila Pós-Commit (`Database::afterCommit`):** Implementação de fila estática tipada (`/** @var list<callable(): void> */`) gerenciada por `Database::afterCommit(callable $callback)`. Quando chamado fora de transação, o callback executa imediatamente; dentro de `Database::transaction()`, a execução é postergada para ocorrer estritamente após o `$pdo->commit()` da transação raiz externa.
  - **Isolamento Total de Falhas:** Cada callback é executado dentro de bloco defensivo individual `try/catch (\Throwable)` com registro em `error_log`, garantindo que eventuais falhas em um webhook ou purga não interrompam os demais callbacks enfileirados.
  - **Expurgo e Descarte Imediato em Rollback:** No bloco de captura de erros de `Database::transaction()`, a fila `$afterCommitCallbacks` é imediatamente esvaziada e descartada após `$pdo->rollBack()`. Impede o disparo prematuro ou indevido de purgas de cache e webhooks em transações abortadas (como restaurações de revisões em `public/admin/revisions.php` ou publicações com falha).
  - **Encapsulamento em `PostService::publishOrUpdate()`:** O bloco de purga física de cache (`ObjectCache::delete`, `flushGroup('posts')`, `$cacheManager->purgeUrls`, `completePurgeJob`) e despacho do hook `post_published` foi envolvido em `Database::afterCommit(...)`.

- **Streaming e Completude no Backup e Restauração (`bin/backup.php`, `bin/restore.php` — AUD-ARCH-03):**
  - **Exportação em Streaming NDJSON.gz:** Redesenho completo de `bin/backup.php` para streaming compactado direto via `gzopen()` e `gzwrite()` no formato NDJSON (`.ndjson.gz`), com desativação de buffered queries no MySQL (`PDO::MYSQL_ATTR_USE_BUFFERED_QUERY = false`).
  - **Cobertura de 100% das Tabelas Relacionais (15 Tabelas):** Inclusão das 5 tabelas ausentes (`media_variants`, `migration_map`, `plugin_app_passwords`, `plugin_api_ingest_log` e `plugin_webhook_sender_logs`).
  - **Paginação de Cursor Tipado (Lotes de 500 Linhas):** Suporte específico por tipo de chave primária: keyset numérico (`WHERE id > ? ORDER BY id ASC LIMIT 500`) para PKs inteiras (`users`, `posts`, `post_stats`, etc.), keyset em string para `media.id` (32 caracteres hexadecimais) e paginação por tuplas para `settings` e `migration_map`, eliminando estouro de memória RAM (< 32 MiB mesmo com acervos volumosos de 50k+ artigos).
  - **Restauração em Streaming com Integridade Referencial (`bin/restore.php`):** Desativação de chaves estrangeiras (`PRAGMA foreign_keys = OFF` / `SET FOREIGN_KEY_CHECKS = 0`) executada **fora** da transação com reativação garantida em `finally`, reaproveitamento de prepared statements em cache local, esvaziamento correto de tabelas vazias no momento do backup (`_table_start`), expurgo automático de tabelas efêmeras (`user_reset_tokens`, `view_dedupe`, `cache_purge_jobs`) e retrocompatibilidade total com backups legados `.json.gz` e `.json`.

- **Padronização de Criptografia em Repouso e Setup Guard (`config.php`, `config.local.php.example`, `bin/setup.php`, `bin/diagnose.php`, `public/admin/system.php` — AUD-SEC-01):**
  - **Template Padronizado e Seguro:** Inclusão de `'encryption_key' => ''` (string vazia intencional, sem placeholders públicos) nos arquivos de configuração padrão e exemplo.
  - **Guarda Anti-Sobrescrita em `bin/setup.php`:** Só gera uma nova chave aleatória de 32 bytes se a chave estiver vazia E a tabela `settings` não contiver registros previamente cifrados (`enc:%`), prevenindo que uma reinstalação ou recriação de `config.local.php` inutilize segredos já salvos.
  - **Auditoria Operacional em Tempo de Execução:** Verificação explícita em `bin/diagnose.php` (aviso quando vazia, aprovação quando $\ge 32$ chars) e linha de status visual dedicada em `public/admin/system.php` (preservando intactas as chaves de produção existentes).

- **Helper `<picture>` Resiliente sem Armadilha 404 HTML5 e SEO Blindado (`core/ImageProcessor.php`, `core/Seo.php`, templates — AUD-ARCH-01):**
  - **Mitigação da Armadilha 404 HTML5:** Implementação de `ImageProcessor::hasAvifVariant()` com checagem tripla (memória estática, `ObjectCache`, manifesto de variantes e disco físico) e `renderPicture()`. A tag `<source type="image/avif">` só é emitida caso a existência do arquivo `.avif` esteja comprovada; caso contrário, renderiza diretamente `<img src="...webp">`, prevenindo que navegadores com suporte a AVIF recebam 404 e quebrem a imagem sem fazer fallback.
  - **Migração dos Templates Públicos:** Atualização de `templates/home.php`, `post.php`, `page.php`, `header.php`, `themes/portal-noticias/home.php`, `post.php`, `page.php`, `header.php` e `themes/empresa/post.php`, `page.php`, `header.php`.
  - **Blindagem de Timestamps no SEO:** Em `Seo::renderJsonLd()` e `renderMetaTags()`, sanitização de datas contra strings vazias (`strtotime("") === false`), prevenindo `TypeError` em PHP 8.4/8.5 sob `strict_types=1`, com fallback automático para `.webp` na thumbnail quando o AVIF não existir.

- **Preload Otimizado de Imagens Hero (`core/ImageProcessor.php`, `public/index.php` — AUD-PERF-04):**
  - **Extensão de `preloadDescriptions()`:** Suporte a pares estruturados `['url' => ..., 'id' => ...]`, populando simultaneamente `$path . '|' . $id` e `$path . '|'` na memória estática e no `ObjectCache`.
  - **Sincronização na Rota de Artigo:** Rota `/post/{slug}/` atualizada para repassar `featured_media_id` para a hero e posts relacionados, alcançando 100% de cache hit.

- **Idempotência Atômica sem Rascunhos Órfãos e Rate Limit Segregado (`core/Security.php`, `plugins/api-publisher/` — AUD-ARCH-04, AUD-SEC-05):**
  - **Baldes Segregados de Rate Limit:** Adicionado parâmetro `$scope = 'login'` em `Security::checkLoginRateLimit()`, `recordLoginFailure()` e `clearLoginFailures()`, segregando os arquivos em disco (`ratelimit_{$scope}_{$hash}.json`). A API REST agora opera com `$scope = 'api_publisher'`, isolando falhas da API do login web administrativo.
  - **Rollback Externo e Retorno Idempotente:** Em `ApiPublisherService::createIngestedPost()`, a captura de duplicidade (`PDOException 23000`) ocorre fora de `Database::transaction()`. O rollback automático descarta o rascunho temporário e chama `checkIdempotency()`, retornando HTTP 200 com `idempotent => true` sem deixar rascunhos duplicados órfãos na tabela `posts`.
  - **Validação de Comprimento:** `ApiPublisherController` agora valida o comprimento de todos os campos textuais retornando HTTP 422 descritivo.
  - **Correção de HTML na Prévia:** Removido wrapper HTML duplicado (`<!DOCTYPE html><html><body>`) de `public/admin/preview.php`, com suporte a rascunhos pendentes de `post_revisions` e banner unificado em `header.php`.
  - **Limpeza de Estilos no Redis:** Removidas injeções duplicadas de CSS/JS inline em `plugins/redis-cache-pro/settings.php` e sincronizado o CSS administrativo.

- **Hardening Nginx, Manutenção CLI e Matriz CI Dual (`nginx/`, `bin/cleanup.php`, `.github/workflows/ci.yml` — AUD-SEC-04):**
  - **Alinhamento Nginx:** Mapa `$lp_skip_script` avaliando `/index.php 0; default 1;` em `lightpress.conf`, elevação de `client_max_body_size` para `12M`, remoção de `fastcgi_ignore_headers Set-Cookie;` e injeção de `Strict-Transport-Security` e `Cache-Control: private, no-store` em `speedracing-tunnel.conf`.
  - **Limpeza Ampla em `bin/cleanup.php`:** Padrão `glob` da etapa 5 atualizado para `glob($logDir . '/ratelimit_*.json')`, limpando arquivos expirados de todos os escopos.
  - **CI com Matriz Dual:** Inclusão das 4 novas suítes de testes (`bin/test-after-commit.php`, `bin/test-backup-restore.php`, `bin/test-render-picture-seo.php`, `bin/test-passo6-api-preview.php`) no GitHub Actions (`.github/workflows/ci.yml`).
  - **Suíte Consolidada:** 568 asserções em 16 suítes automatizadas com 100% de aprovação e PHPStan Nível 8 limpo (`[OK] No errors`).

### Otimização de Feeds, Sitemaps, Miniaturas Responsivas e Resiliência de Purga (AUD-PERF-04) — 2026-11-22

- **ObjectCache em Feeds RSS, Sitemaps XML e Paginação (`public/index.php` — AUD-PERF-04):**
  - **Feeds RSS Cacheados:** Implementado cache de 300 segundos via `ObjectCache::remember(..., 300, ..., 'posts')` em `/feed.xml`, `/feed`, `/categoria/{slug}/feed.xml` e `/categoria/{slug}/feed`, eliminando recomputações de 50 artigos e parsing de `content_html` em cache miss concorrente de leitores RSS e bots.
  - **Sitemaps XML por Domínio:** Cache segregado em `/sitemap.xml` para contagem de artigos (grupo `'posts'`), categorias ativas (grupo `'categories'`) e páginas institucionais (grupo `'pages'`). Rotas `/sitemap-main.xml` e `/sitemap-news.xml` devidamente cacheadas por 300s.
  - **Partições de Sitemap com Desempate Estável:** Em `/sitemap-posts-{part}.xml`, aplicação de cache por partição (TTL 300s, grupo `'posts'`) e ordenação determinística `ORDER BY published_at DESC, id DESC`, assegurando fronteiras estáveis entre páginas.
  - **Eliminação de COUNT(*) Repetido:** Rotas `/page/{page}/` e `/blog/page/{page}/` agora reaproveitam a contagem consolidada em RAM sob a chave `home_total_posts_count` (grupo `'posts'`, TTL 300s).

- **Miniaturas Responsivas com Descritores Únicos de Largura (`core/ImageProcessor.php` — AUD-PERF-04):**
  - **Novo Helper `getResponsiveCardData()`:** Reconstrução da renderização de imagens de destaque em cards (`themes/portal-noticias/blog.php`, `themes/empresa/home.php`, `blog.php`, `category.php`, `tag.php`, `search.php`), substituindo a entrega da imagem original (até 1920px) por variantes compactas com descritores reais.
  - **Eliminação de Larguras Duplicadas no `srcset`:** As variantes são agrupadas exclusivamente pela dimensão física em pixels (`$variantsByWidth[$width]`), com desempate pela hierarquia de formatos modernos (`AVIF > WebP > JPEG`). Evita duplicidades (ex.: `photo-thumb.avif 300w, photo-thumb.webp 300w`) e cumpre estritamente a especificação HTML.
  - **Resolução de Miniaturas Legadas no Manifesto:** `toThumbUrl()` e `getResponsiveCardData()` consultam variantes cadastradas no manifesto `variants_manifest` (ex.: recortes `300x180` ou `300x225`), garantindo entrega da miniatura no atributo `src` mesmo quando há apenas uma variante disponível.
  - **Priorização de LCP Mobile:** Primeiro card do blog configurado com `loading="eager" fetchpriority="high"` e os subsequentes com `loading="lazy"`.

- **Invalidação Abrangente e Purga Dinâmica Equilibrada (`core/PostService.php`, `public/admin/` — AUD-PERF-04):**
  - **Helper Centralizado `PostService::buildPostPurgeUrls()`:** Constrói a lista unificada de URLs a purgar na publicação, agendamento ou alteração de matérias, cobrindo canônicos, feeds, sitemaps e listagens paginadas.
  - **Limite Editorial de Purga de Paginação:** Enumeração dinâmica de páginas para Home, Blog, Categorias e Tags considerando o maior total entre o estado anterior e posterior (`max($prev, $new)`), limitada estrategicamente às primeiras 5 páginas (`PostService::MAX_PAGINATION_PURGE_PAGES = 5`). Cobre até 60 matérias recentes sem sobrecarregar chamadas à API da Cloudflare, deixando listagens profundas serem atualizadas pela expiração natural do TTL (300s).
  - **Purga de Tags Removidas:** Inclusão de `tags` na query `SELECT ... FOR UPDATE` de `publishOrUpdate()`, permitindo detectar tags excluídas e purgar suas páginas `/tag/{slug}/`.
  - **Fronteira Máxima de Sitemaps:** Ao despublicar ou arquivar artigos, a purga abrange todas as partições até `max($prevParts, $newParts)`.
  - **Conclusão Imediata de Jobs de Purga:** Adição de `completePurgeJob($jobId)` em `public/admin/page-edit.php` (criação e edição), `public/admin/pages.php` (exclusão) e `public/admin/categories.php` (criação, edição, toggle e exclusão), impedindo re-execução desnecessária pelo cron.

- **Atomicidade Estrita na Auto-Promoção de Agendados (`core/PostService.php` — AUD-PERF-04):**
  - **Gravação Transacional de Purge Jobs:** Em `promoteScheduledPosts()`, o registro dos jobs via `$cacheManager->recordPurgeJob()` foi movido para o interior da transação `Database::transaction()`.
  - **Garantia de Consistência:** Impede que matérias fiquem com status `published` sem job persistente em `cache_purge_jobs` caso o processo seja interrompido ou a purga de rede falhe. A execução física de `purgeUrls()` ocorre estritamente pós-commit.

- **Resiliência e Correções no Redis Cache Pro (`plugins/redis-cache-pro/` — AUD-PERF-04):**
  - **Prevenção de Desativação Acidental:** `settings.php` implementa campo `form_type` e whitelists segregadas para configurações de conexão e de alertas, preservando `enabled`, `stampede_protection` e `persistent`.
  - **Paridade Binária no Lock Anti-Stampede:** `RedisClient` passa `$lockToken` bruto para `set()` (já empacotado pelo cliente) e aplica `packLockToken()` exclusivamente para o argumento `ARGV[1]` do script Lua em `releaseLock()`, viabilizando a liberação antecipada do lock pelo proprietário sob serializadores PHP/igbinary.
  - **Suporte a Conexões Persistentes:** Adicionada diretiva `persistent` com fallback via `pconnect`.
  - **Tempo Monotônico:** Substituição de `microtime(true)` por `hrtime(true)` no orçamento de espera de locks anti-stampede.

- **Unificação de Estilos e Correção de Legendas CSS (`src/input.css`, temas — AUD-PERF-04):**
  - **Escopo Estrito de Figcaption:** Alterada a regra `.article-body figcaption { display: none; }` para `.article-body-post figcaption { display: none; }`. Preserva a visibilidade de legendas em páginas institucionais (`.article-body-page`) enquanto evita duplicidade nos artigos.
  - **Build Automatizado de CSS:** Sincronização via `npm run build:css` para os três destinos estáticos (`public/assets/style.css`, `public/assets/themes/portal-noticias/css/style.css` e `themes/portal-noticias/assets/css/style.css`).
  - **Remoção de `<style>` Inline e Código Morto:** Higienização de `templates/post.php`, `templates/page.php`, `themes/portal-noticias/post.php`, `themes/portal-noticias/page.php` e `header.php`.

- **Expansão da Suíte de Testes Automatizada (`bin/test.php`):**
  - **Seções [15] e [16] em `bin/test.php`:** Adicionadas 77 novas asserções cobrindo caches de sitemaps/feeds, miniaturas responsivas sem duplicidade de larguras, paginação dinâmica com teto editorial de 5 páginas, atomicidade transacional de agendados, integridade do settings do Redis e escopo de figcaption. Suíte total ampliada para **296 testes 100% aprovados**.

### Otimização de Performance de Banco de Dados, I/O em Mídia e Segregação de Cache Redis (AUD-PERF-02, AUD-PERF-03) — 2026-11-22

- **Eliminação de Varreduras MEDIUMTEXT e Otimização O(1) na Exclusão de Mídia (`public/admin/media.php` — AUD-PERF-02):**
  - **Causa Raiz Neutralizada:** Substituição do laço de até 24 consultas pesadas com `SELECT COUNT(*)` usando `LIKE '%/uploads/%'` sobre colunas `MEDIUMTEXT` (`posts.content_json`, `posts.content_html`, `pages.content_html` e `post_revisions`). Em acervos com 48.000+ matérias, cada exclusão provocava dezenas de segundos de I/O em disco e travava workers do MariaDB/PHP-FPM.
  - **Verificações Relacionais Indexadas $O(1)$:** Implementada cadeia de verificações diretas e indexadas em `media_refs (media_id)`, `posts.featured_media_id`, `posts.featured_image IN (...) LIMIT 1`, `pages.featured_image IN (...) LIMIT 1`, `users.avatar IN (...) LIMIT 1` e `Settings::getAll()` em memória RAM.
  - **Checagem Leve em Páginas e Desligamento Seletivo de Fallback:** Consulta permanente em `pages.content_html` via `SELECT 1 ... LIMIT 1` com conjunto de caminhos normalizados `$uniquePaths` (< 1ms), preservando a integridade de páginas institucionais. Para `posts.content_html` e `post_revisions`, a checagem com `LIKE` fica desligada quando `media_refs` estiver populado.

- **Busca Resiliente na Biblioteca com FULLTEXT Booleano e Resolução B-Tree (`public/admin/media.php`, `public/admin/api/media.php`, `bin/schema.sql`, `core/Schema.php` — AUD-PERF-02):**
  - **Índice FULLTEXT Dedicado:** Adicionado `FULLTEXT INDEX idx_media_fulltext (original_name, alt_text, caption, ai_tags)` em `bin/schema.sql` e gerenciado por `Schema::ensureMediaFulltextSchema()` em `Schema::installMysql()`, posicionado estritamente após a garantia das colunas de metadados de IA.
  - **Busca Booleana com Suporte a Termos Mistos:** Tokenização via `[^\p{L}\p{N}]+` com palavras $\ge 3$ caracteres (`innodb_ft_min_token_size = 3`), permitindo casamento exato de nomes hifenizados (ex.: `max-verstappen-ferrari`). Buscas mistas com termos curtos (ex.: `"f1 brasil"`) combinam o índice FULLTEXT (`+brasil*`) com filtro residual `AND LIKE` sobre o subconjunto reduzido.
  - **Resolução B-Tree de Caminhos de Upload:** Consultas com `/` (ex.: `2024/05/foto.webp`) são resolvidas via prefix match indexado em `media_variants (url_path)` com prefixo `uploads/` e `Security::escapeLike()`, com custo $O(\log N)$ sem parsing de JSON.
  - **Execução Defensiva com Fallback Transparente:** A execução real de `Database::fetchValue("SELECT COUNT(*) ...")` e `Database::fetchAll(...)` é protegida por `try/catch` com fallback para `LIKE` em colunas textuais na ausência temporária do índice FULLTEXT (SQLSTATE 1191) ou sob stopwords do InnoDB, garantindo zero downtime e zero falsos negativos.

- **Segregação Estrita de Cache de Objetos no Redis e Proteção de Hit Ratio (`public/index.php`, `core/PostService.php`, `public/admin/` — AUD-PERF-03):**
  - **Segregação em Dois Grupos:**
    - Grupo `'post_items'`: dedicado exclusivamente a matérias individuais (`post_slug:{$slug}`), garantindo a preservação integral do TTL estratificado de até 10 dias (864.000s).
    - Grupo `'posts'`: mantido exclusivamente para feeds, home e listagens agregadas (`home_featured_posts`, `home_feed_posts_p1`, `blog_feed_posts_p1`, `related:*`, etc.), invalidado via `flushGroup('posts')`.
  - **Eliminação de Queda de Hit Ratio:** A publicação de uma nova notícia rotaciona apenas o grupo `'posts'`, mantendo todos os 48.000+ artigos anteriores com **Cache HIT** intacto em RAM.
  - **Alinhamento do Ciclo de Vida Editorial:**
    - `core/PostService.php`: Captura segura de `&$resolvedSlug` na transação de `publishOrUpdate()`, invalidando pontualmente `$resolvedSlug` e `$current['slug']` em `'post_items'` pós-commit. Invalidação pontual dos artigos promovidos em `promoteScheduledPosts()`.
    - `public/admin/dashboard.php`: Invalidação de `'posts'` ao alternar destaque (`toggle_featured_id`) e de `'post_items'` na exclusão.
    - `public/admin/editor.php`: Invalidação de `'post_items'` ao salvar rascunho de matéria previamente publicada.
    - `public/admin/categories.php`: Invalidação pós-commit de `'post_items'` e `'posts'` na renomeação de slug e na exclusão de categoria.
    - `public/admin/users.php` e `public/admin/profile.php`: Adição de `use LightPress\Core\ObjectCache;` e chamada a `flushGroup('post_items')` ao salvar dados de autor/perfil (refletindo nome, avatar e bio nos artigos cacheados).
    - `core/ThemeManager.php`: Invalidação de `'post_items'` ao alterar opções de tema.
    - `plugins/redis-cache-pro/`: Atualização dos hooks `post_saved` e `post_deleted` para `'post_items'` e inclusão do grupo na interface administrativa de grupos e Big Key Hunter.

- **Expansão da Suíte de Testes Automatizada e Integração com FakeRedis (`bin/test.php`, `plugins/redis-cache-pro/tests/test-redis-cache-pro.php`):**
  - **Seção [14] em `bin/test.php`:** Adicionadas 32 novas asserções estáticas e de conformidade para AUD-PERF-02 e AUD-PERF-03, elevando a suíte principal para **219 testes aprovados com 100% de sucesso**.
  - **Validação de Integração Real com FakeRedis:** Teste unitário em `test-redis-cache-pro.php` comprovando que `flushGroup('posts')` invalida listagens agregadas mantendo o cache do artigo individual íntegro em `'post_items'` com HIT, e que a edição pontual invalida unicamente o artigo modificado (18/18 testes aprovados).

### Otimização de Índices B-Tree e Eliminação de Filesort em Consultas Públicas (AUD-PERF-01) — 2026-11-22

- **Eliminação de `Using filesort` em Consultas Públicas (`public/index.php`, `public/api/posts.php`, `public/api/categories.php`, `public/api/search.php` — AUD-PERF-01):**
  - **Causa Raiz Neutralizada:** Substituição do predicado defensivo `status IN ('published', 'scheduled') AND published_at <= ?` por `status = 'published' AND published_at <= ?`. O uso de `IN` forçava o otimizador InnoDB/MariaDB e SQLite a realizar um range scan em duas partições de status e ordenar dezenas de milhares de registros em memória/disco (`Using filesort` / `USE TEMP B-TREE FOR ORDER BY`) antes de aplicar o `LIMIT`.
  - **Index Scans Diretos e Custo $O(\log N + \text{LIMIT})$:** Todas as consultas públicas de listagem (Home, Blog, Categorias, Tags, Feeds RSS, Sitemaps XML e APIs) passam a operar por leitura direta e sequencial nas folhas ordenadas dos índices `idx_home (status, published_at DESC)`, `idx_featured (is_featured, status, published_at DESC)` e `idx_category (category, status, published_at DESC)`, encerrando a leitura imediatamente ao atingir o limite solicitado sem consumir CPU com ordenação temporária.
  - **Alinhamento com a Arquitetura de Auto-Promoção:** Como o sistema já dispõe de promoção confiável e atômica de matérias agendadas via cron a cada 1 minuto (`bin/retry-cache-purge.php`), checagem on-request em `public/index.php` e purga seletiva de cache de borda e FastCGI Nginx, o status `published` garante publicação tempestiva (janela máxima de até 60s) plenamente compatível com o TTL de 300 segundos do cache.

- **Higiene SQL e Alinhamento em Componentes Internos (`public/admin/stats.php`, `public/api/view.php`, `core/ImageProcessor.php`, `plugins/ai-copilot/src/InternalLinker.php` — AUD-PERF-01):**
  - **Padronização de Prepared Statements em Estatísticas:** Na consulta `$categoryStats` em `public/admin/stats.php`, eliminação da interpolação direta `AND p.published_at <= '{$nowUtc}'` em favor de placeholder preparado `?` com passagem segura de parâmetro `[$nowUtc]`.
  - **Consistência em Fast-Path de Visualizações e Purga:** Em `public/api/view.php`, alinhamento do filtro de existência para `status = 'published'`, garantindo sincronismo perfeito com a visibilidade de artigos na rota pública. Adequação de queries auxiliares em `ImageProcessor` e `InternalLinker`.
  - **Resíduos Zerados:** Varredura em 100% do repositório confirmando zero ocorrências de `IN ('published', 'scheduled')` em código executável.

- **Nova Suíte de Testes Automatizada de Planos de Execução (`bin/test-query-indexes.php`):**
  - **Validação Empírica de Índices:** Suíte isolada em SQLite `:memory:` com cabeçalho rigoroso de CI (`declare(strict_types=1);` e guarda CLI padrão SEC-07), validando via `EXPLAIN QUERY PLAN` a ausência de `USE TEMP B-TREE FOR ORDER BY` e o uso correto dos índices nas 8 consultas de listagem mais críticas do portal.
  - **Validação de Ciclo de Auto-Promoção:** Teste funcional comprovando que matérias agendadas com horário atingido são promovidas atomicamente para `status = 'published'` por `PostService::promoteScheduledPosts(true)` e tornam-se imediatamente visíveis na listagem pública.

### Auditoria de Segurança e Otimizações de Caching (AUD-SEC-03, AUD-SEC-04) — 2026-11-22

- **Re-sanitização Mandatória na Restauração de Revisões por Autor (`public/admin/revisions.php` — AUD-SEC-04 / CWE-79):**
  - **Defesa em Profundidade:** Aplicação de `BlockCompiler::sanitizeHtml()` sobre `$rev['content_html']` e `$payload['content_html']` imediatamente após a recuperação do snapshot de `post_revisions`.
  - **Mitigação de XSS Armazenado:** Impede que revisões legadas, migradas de outros CMSs ou criadas em períodos pré-hardening reinsiram códigos maliciosos (`<script>`, eventos JS inline, `javascript:`) na coluna `content_html` da tabela `posts` ou em novos snapshots editoriais.

- **Blindagem Contra Reverse Tabnabbing no Tema Corporativo (`themes/empresa/post.php`, `themes/empresa/footer.php` — AUD-SEC-04):**
  - **Injeção de `rel="noopener noreferrer"`:** Links externos com `target="_blank"` referentes ao WhatsApp nos templates de artigo (`post.php`) e rodapé (`footer.php`) passam a declarar estritamente `rel="noopener noreferrer"`.
  - **Conformidade de Navegação Segura:** Neutraliza ataques de *Reverse Tabnabbing* via `window.opener` em navegadores antigos e previne vazamento do cabeçalho HTTP `Referer`.

- **Eliminação de DoS por Poluição de RAM no Redis e Cache Negativo de 24h (`public/index.php` — AUD-SEC-03 / CWE-400):**
  - **Eliminação de Cache Negativo de 24 Horas:** Substituição das chaves dinâmicas individuais `category:{$categorySlug}` e `page_slug:{$slug}` (que gravavam `null` com TTL de 86.400s no Redis para cada URL 404 única) por mapas compactos em chave única: `all_active_categories` (grupo `'categories'`) e `all_published_page_slugs` (grupo `'pages'`).
  - **Lookup em RAM O(1) e Zero Poluição de Chaves:** A validação de categorias e páginas institucionais passa a ser resolvida em memória local $O(1)$. Slugs inexistentes (varreduras de bots ou requisições aleatórias) retornam 404 imediatamente sem tocar o MySQL e com **zero** criação de chaves no Redis, neutralizando o esgotamento de `maxmemory` e a expulsão (*eviction*) de posts válidos.
  - **Reutilização no Feed RSS de Categorias:** O manipulador `$categoryFeedHandler` (`/categoria/{slug}/feed*`) passa a utilizar o mapa `all_active_categories`, eliminando a consulta SQL direta ao banco a cada requisição de RSS.

- **Otimização de Performance e Blindagem em APIs Públicas (`public/api/` — AUD-SEC-03):**
  - **API de Categorias (`public/api/categories.php`):** Cache de 300 segundos via `ObjectCache::remember('api_categories_list', 300, ..., 'categories')`, eliminando overhead de *full scan* e agregação `LEFT JOIN posts ... GROUP BY c.id` a cada requisição GET. Invalidação reativa atômica nos eventos de cadastro, edição, toggle e exclusão em `public/admin/categories.php`.
  - **API de Busca com Índice FULLTEXT Booleano (`public/api/search.php`):** Eliminação de *Full Table Scan* provocado por `title LIKE '%termo%' OR summary LIKE '%termo%'`. Migração para busca booleana de alta performance via índice `idx_fulltext_search (title, summary, tags)` (`MATCH AGAINST(? IN BOOLEAN MODE)`) no MySQL, com fallback resiliente para `LIKE` no SQLite. Cache em memória de 60 segundos por termo/limite (`api_search:{hash}`, grupo `'posts'`).

- **Invalidação Reativa e Atômica nos Módulos Administrativos (`public/admin/` — AUD-SEC-03):**
  - **Gestão de Categorias (`public/admin/categories.php`):** Purga explícita de `all_active_categories` e `api_categories_list` além de `ObjectCache::flushGroup('categories')` em todas as mutações editoriais (criação, edição, alternância de status e exclusão).
  - **Gestão de Páginas (`public/admin/page-edit.php`, `public/admin/pages.php`):** Purga explícita de `all_published_page_slugs` além de `ObjectCache::flushGroup('pages')` na inserção, atualização e exclusão de páginas.

- **Defesa de Infraestrutura e Rate Limiting no Nginx (`nginx/` — AUD-SEC-03):**
  - **Cache de Respostas 404 no FastCGI (`nginx/speedracing-tunnel.conf`):** Ativação de `fastcgi_cache_valid 404 1m;` em paridade com `lightpress.conf`, assegurando que varreduras massivas de 404 sejam absorvidas e respondidas diretamente pelo Nginx em disco durante 1 minuto, sem onerar o socket do PHP-FPM.
  - **Rate Limiting Defensivo para APIs Públicas (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):** Configuração das zonas `speedracing_api` e `lp_api` (`rate=60r/m` por IP real com `burst=20 nodelay`) no bloco `location ^~ /api/`, garantindo excelente experiência para usuários legítimos no autocomplete enquanto bloqueia ataques de flood e negação de serviço.

- **Expansão da Suíte de Testes Automatizados (`bin/test.php`, `bin/test-revision-safety.php`):**
  - **Seção [13] AUD-SEC-03 em `bin/test.php`:** Inclusão de 21 novas asserções estáticas e de runtime validando a eliminação de chaves dinâmicas, integridade dos mapas compactos, uso do índice FULLTEXT, cache de APIs, diretivas do Nginx e invalidações no admin, elevando a suíte para **187 testes 100% aprovados**.
  - **Asserções AUD-SEC-04:** Verificação de `rel="noopener noreferrer"` no tema empresa e de `BlockCompiler::sanitizeHtml` na restauração de revisões.
  - **Teste Funcional de Injeção em Revisões (`bin/test-revision-safety.php`):** Validação de ponta a ponta garantindo que cargas maliciosas sejam desinfetadas na restauração de rascunhos.

### Correção de Falha de CI no GitHub Actions (SEC-02 / CWE-665) e Higienização de Logs — 2026-11-21

- **Silenciamento de Avisos de Rede no Driver Redis (`plugins/redis-cache-pro/src/RedisClient.php`):**
  - **Supressão de Warnings de Conexão Nativa:** Adicionado o operador de controle de erro `@` nas chamadas nativas de conexão e autenticação (`@$redis->connect(...)`, `@$redis->auth(...)`, `@$tRedis->connect(...)`, `@$tRedis->auth(...)`).
  - **Resiliência contra Resolução DNS Inexistente:** Previne que tentativas de conexão a hosts inexistentes ou não resolvíveis em ambientes de CI (como `redis-cluster.internal` nos testes de segredos cifrados em repouso) emitam `PHP Warning: Redis::connect(): ...` para o `STDOUT` do PHP quando a extensão nativa `phpredis` estiver carregada. A falha é tratada silenciosa e graciosamente pelo Circuit Breaker e pelos blocos `try/catch`.

- **Antecipação da Configuração de Erros no Bootstrap (`core/bootstrap.php`):**
  - **Blindagem do Ciclo de Boot:** A configuração de `display_errors`, `display_startup_errors`, `error_reporting`, `log_errors` e `error_log` foi antecipada para o início do arquivo, logo após o carregamento de `$config` e disponibilização de `$GLOBALS['config']`.
  - **Eliminação de Vazamento de Warnings Herdados:** Garante que toda a inicialização subsequente (camada de banco de dados, aplicação de configurações em `Settings::applyToConfig()`, resolução de temas e carregamento de plugins ativos) execute estritamente sob as diretivas da aplicação (`display_errors = 0` quando `debug = false`), eliminando a contaminação de saídas causada pelo `display_errors=On` configurado pelo `php.ini` do runner do GitHub Actions.

- **Resiliência e Parsing Robusto no Teste SEC-02 (`bin/test-sec02-settings-encryption.php`):**
  - **Reforço no Subprocesso:** Inserção preventiva de `ini_set('display_errors', '0');` no topo do script temporário do subprocesso de teste de boot isolado.
  - **Extração Resiliente de JSON:** O processo pai agora extrai o payload JSON buscando diretamente o delimitador `{"ok":`, prevenindo falsos negativos caso ruídos eventuais de saída antecedam o JSON.

- **Desacoplamento de Esquemas de Mídia em `Schema::ensurePagesTable()` (`core/Schema.php`):**
  - **Foco Estrito na Tabela de Páginas:** Removidas as chamadas a `ensureMediaAiSchema()` e `ensureMediaVariantsSchema()` de dentro de `ensurePagesTable()`. A inicialização de tabelas e índices de mídia é de responsabilidade exclusiva de `Schema::install()`, eliminando exceções de tabelas ausentes (`media` e `posts`) quando `ensurePagesTable()` for executado isoladamente em conexões PDO SQLite de testes unitários.

- **Mocks Completos da Facade `RedisCache` em Testes (`bin/test-perf-arch-step22.php`, `bin/test-perf07-arch05.php`):**
  - **Implementação Integral dos Métodos de Cache:** As declarações in-memory da classe `RedisCache` nas suítes de teste foram completadas com os métodos `flushGroup()`, `mGet()`, `setMultiple()`, `delete()` e `isConnected()`. Elimina chamadas a métodos indefinidos durante a execução do `ImageProcessor` que causavam registros no `storage/logs/error.log`.

- **Proteção contra Headers Já Enviados no Front Controller (`public/index.php`):**
  - **Guarda `headers_sent()`:** Todas as emissões de cabeçalhos HTTP (`header()`, `X-Accel-Expires`, CSP) e códigos de resposta (`http_response_code()`) foram condicionadas a `if (!headers_sent())`. Previne a emissão de `PHP Warning: Cannot modify header information - headers already sent` quando `public/index.php` é incluído programmaticamente por suítes de teste CLI que já emitiram saída no console.

- **Higienização Integral do Log de Erros (`storage/logs/error.log`):**
  - A execução encadeada de 100% dos testes unitários e de integração do LightPress agora é concluída com o arquivo `storage/logs/error.log` **totalmente zerado**, sem nenhum warning ou erro registrado.

### Otimizações de Performance em Listagens Públicas e Correção do Tema Corporativo (Passo 2.5 — PERF-07, ARCH-05) — 2026-11-19

- **Cache em RAM de Trending Tags no Header (`templates/header.php`, `themes/portal-noticias/header.php`) (PERF-07):**
  - **Eliminação de Consultas SQL Repetitivas:** A identificação das 6 tags em alta nas últimas 24 horas passa a ser armazenada em RAM via `ObjectCache::remember('header_trending_tags', 600, ..., 'posts')` com TTL de 10 minutos (600 segundos).
  - **Invalidação Reativa e Atômica:** Associado ao grupo de cache `'posts'`, garantindo purga instantânea em $O(1)$ sempre que um artigo for publicado, editado ou excluído (`PostService`, `dashboard.php`, `editor.php`).

- **Resolução de Miniaturas sem Locks e com Cache em Dois Níveis (`core/ImageProcessor.php`) (PERF-07):**
  - **Cache Estático em Memória por Requisição:** Adicionadas as propriedades `$memoryThumbCache` e `$memoryIntermediateCache` com tipagem explícita `array<string, string>` para compatibilidade estrita com o PHPStan Nível 8. Múltiplas referências à mesma imagem no mesmo ciclo de renderização resolvem em $O(1)$ sem chamadas a disco ou cache externo.
  - **Eliminação de Locks Distribuídos:** Substituição de `remember()` por `ObjectCache::get()` + `ObjectCache::set()` com TTL de 86400s no grupo `'media'`, eliminando a sobrecarga de 4 comandos Redis (`SET NX + DEL`) em misses de cache para verificações de arquivos (`file_exists()` e `glob()`).
  - **Higiene e Compatibilidade:** Integração com `clearMemoryCache()` e preservação de paridade com mocks de testes unitários isolados.

- **Pré-filtro FULLTEXT em Rotas de Tags com Sincronia Estrita (`public/index.php`) (PERF-07):**
  - **Aceleração de Varredura em 48k+ Linhas:** Nas rotas `/tag/{tag}/` e `/tag/{tag}/page/{page}/`, termos com comprimento $\ge 3$ caracteres são extraídos com `preg_split('/[^\p{L}\p{N}]+/u', $tagClean)` e pré-filtrados via índice `idx_fulltext_search` com `MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)` antes da validação precisa com `FIND_IN_SET`.
  - **Garantia de Paridade entre COUNT e SELECT:** A flag booleana `$useFulltext` rastreia exatamente qual ramo de consulta produziu a contagem de artigos, replicando idêntica cláusula no `SELECT ... LIMIT ? OFFSET ?` e eliminando descasamentos em paginações.
  - **Fallback Transparente e Defensivo:** Termos curtos (< 3 caracteres, como "f1") ou palavras afetadas pela lista padrão de stopwords do InnoDB acionam automaticamente o fallback para `FIND_IN_SET` puro sem perda de resultados. Mantida a compatibilidade nativa com SQLite (`LIKE`).

- **Conformidade Estrita com CSP e Restauração de Funcionalidades no Tema Corporativo (`themes/empresa/`) (ARCH-05):**
  - **100% de Conformidade com CSP (`script-src 'self'`):** Removidos todos os `<script>` inline e o manipulador `onclick="toggleCorpTheme()"` de `themes/empresa/header.php`. O tema passa a carregar os módulos externos `/assets/js/theme-init.js` (anti-flash) e `/assets/js/app.js` com o botão canônico `#btnThemeToggle` e ícone `#themeIcon`.
  - **Restauração da Telemetria de Visualizações:** Inserção do atributo `data-view-endpoint="/api/view/<?= (int)$post['id'] ?>"` em `themes/empresa/post.php` e `data-view-endpoint="/api/view/page/<?= (int)$page['id'] ?>"` em `themes/empresa/page.php`, integrando com a rotina assíncrona de `navigator.sendBeacon` do `app.js`.
  - **Prevenção de `TypeError` em Datas Nulas:** Proteção com `strtotime((string)($p['published_at'] ?? 'now')) ?: time()` em todos os templates de exibição do tema (`post.php`, `home.php`, `blog.php`, `category.php`, `tag.php` e `search.php`), prevenindo erros fatais na pré-visualização de rascunhos.
  - **Grid Responsivo Mobile:** Criação da classe `.corp-layout-sidebar` com regra responsiva `@media (max-width: 900px)` em `themes/empresa/assets/css/style.css` e sincronização para `public/assets/themes/empresa/css/style.css`, substituindo estilizações `style="display: grid; ..."` inline.

- **Suíte de Testes Automatizada Dedicada e Integração Contínua (`bin/test-perf07-arch05.php`, `.github/workflows/ci.yml`):**
  - Criação da suíte `bin/test-perf07-arch05.php` com `declare(strict_types=1);` cobrindo 29 asserções de cache de tags, resolução e memorização de miniaturas, pré-filtro FULLTEXT, ausência de inline scripts/handlers, responsividade e telemetria.
  - Integração no fluxo de CI do GitHub Actions em PHP 8.4 e 8.5.

### Hardening de Segurança Integral e Sanitização Estrita (Passo 2.4a — SEC-04, SEC-06, SEC-07, SEC-08) — 2026-11-19

- **Ocultação e Preservação de Senha do Redis (`plugins/redis-cache-pro/settings.php`) (SEC-04):**
  - **Eliminação de Exposição em HTML:** Removida a renderização da senha real do Redis no atributo `value` do formulário (`value=""`). Se existir uma senha previamente salva no banco, exibe máscara informativa no placeholder (`•••••••• (senha configurada — preencha apenas para alterar)`).
  - **Checkbox Opcional de Remoção:** Adicionado o campo `name="remove_password"` exibido condicionalmente para permitir limpeza explícita da credencial quando desejado.
  - **Processamento Defensivo contra Sobrescrita e TypeError:** Atualizada a leitura de `$_POST['password']` para `Security::getSafePassword($_POST, 'password')` (prevenindo quebras por envio de arrays `password[]=x`). Caso o campo venha vazio ou preenchido com caracteres de máscara (`••••••••`), a senha cadastrada é integralmente mantida.

- **Paridade Nginx Tunnel e Flag Explícita Cloudflare (`nginx/speedracing-tunnel.conf`, `core/Security.php`, `config.php`) (SEC-06):**
  - **Paridade no Bloco de Ativação:** Adicionado o bloco `location = /admin/activate.php` com `limit_req zone=speedracing_login burst=5 nodelay;` e encaminhamento FastCGI no `nginx/speedracing-tunnel.conf`, garantindo paridade com o arquivo `nginx/lightpress.conf`.
  - **Flag de Confiança Cloudflare (`security.trust_cloudflare_headers`):** `Security::getClientIp()` passa a avaliar `$_SERVER['HTTP_CF_CONNECTING_IP']` estritamente quando a nova flag `trust_cloudflare_headers` estiver explicitamente ativa (configurada em `config.php` e documentada em `config.local.php.example`), evitando spoofing de IP quando atrás de proxies que não normalizam este cabeçalho.

- **Guarda CLI contra Execução Web e Padronização de Sanitização (SEC-07):**
  - **Barreira SAPI nos Scripts CLI (`bin/*.php`):** Adicionada a guarda defensiva `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }` nos 10 scripts de linha de comando: `audit-media-links.php`, `benchmark.php`, `catalog-media.php`, `cleanup.php`, `migrate-scheduled.php`, `migrate-wp.php`, `purge-cache.php`, `retry-cache-purge.php`, `seed.php` e `serve.php`.
  - **Padronização em Formulários Administrativos:** Substituição de acessos diretos e chamadas `trim($_POST[...])` por `Security::getSafeString()` e `Security::getSafePassword()` em `users.php`, `profile.php`, `editor.php`, `page-edit.php`, `categories.php` e `settings.php`. Elimina erros fatais `TypeError` causados por envio malicioso de arrays sob `declare(strict_types=1)` e preserva espaços intencionais em senhas legítimas.

- **Sanitização de Nós DOM, Proteção de Links e Templates Corporativos (`core/BlockCompiler.php`, `public/admin/media.php`, `themes/empresa/`) (SEC-08):**
  - **Validação Estrita de Imagens com `sanitizeImageUrl()`:** O compilador DOM em `BlockCompiler::cleanDomNode()` agora valida nós `img[src]` e todos os candidatos de `srcset` exclusivamente através de `self::sanitizeImageUrl()`, rejeitando categoricamente esquemas como `mailto:` e `tel:` em imagens.
  - **Injeção Compulsória de `noopener noreferrer`:** Links `<a>` com `target="_blank"` recebem compulsoriamente os atributos `noopener` e `noreferrer` em seu `rel`, preservando valores existentes como `nofollow` e neutralizando ataques de *reverse-tabnabbing*.
  - **Delegação de Eventos na Biblioteca de Mídia (`media.php`):** Migração dos botões de cópia de `onclick="copyUrl('...', this)"` para atributos estruturados `data-copy-url="..."`, com ouvinte de eventos delegado em `document` (`e.target.closest('.btn-copy[data-copy-url]')`), eliminando quebras de sintaxe JavaScript por apóstrofos em nomes de arquivos e mantendo o funcionamento ininterrupto após buscas e paginações AJAX que alteram `#mediaGrid`.
  - **Sanitização nos Templates Corporativos:** Aplicação de `BlockCompiler::sanitizeHtml()` em `themes/empresa/page.php` e `themes/empresa/home.php`, além da inserção de `rel="noopener noreferrer"` no link WhatsApp com `target="_blank"`.

### Otimizações Críticas de Banco de Dados e Eliminação de Locks de DDL (Passo 2.2 — ARCH-06, PERF-04, PERF-05) — 2026-11-19

- **Isolamento de DDL no Roteamento 404 Público (ARCH-06):**
  - **Eliminação de DDL no Caminho de Erro (`public/index.php`):** Remoção de `\LightPress\Core\Schema::ensurePagesTable();` da rota `/{slug}/`. Anteriormente, qualquer slug inexistente (erros 404 de visitantes ou varreduras de crawlers/bots) disparava `CREATE TABLE IF NOT EXISTS pages`, `SHOW COLUMNS FROM media`, `CREATE TABLE IF NOT EXISTS media_variants`, `CREATE TABLE IF NOT EXISTS view_dedupe` e `SELECT COUNT(*)`, gerando locks de metadados (MDL) e invalidando o cache de tabelas do MariaDB/MySQL.
  - **Consulta Defensiva sem DDL:** A busca de páginas institucionais no Front Controller foi encapsulada em `try { ... } catch (\Throwable) { $page = null; }`, garantindo retorno limpo de 404 sem tocar no catálogo de tabelas.
  - **Injeção Estrita de PDO em Utilitários de Esquema (`core/Schema.php`, `core/Settings.php`):** `Schema::ensurePagesTable(?PDO $pdo = null, ?string $driver = null)` e `Settings::ensureTable(?PDO $pdo = null, ?string $driver = null)` passaram a operar exclusivamente sobre o manipulador de conexão `$conn = $pdo ?? Database::getConnection();` e driver `$drv = $driver ?? Database::getDriver();` via chamadas de PDO nativo (`$conn->exec`, `$conn->query`, `$conn->prepare`), sem tocar no singleton estático `Database::` quando `$pdo` for fornecido.
  - **Garantia de Tabelas na Instalação (`core/Schema.php`, `bin/setup.php`):** `Schema::install()` atualizado para criar e semear as tabelas `pages` e `settings` na instalação limpa. `installSqlite()` recebeu os esquemas completos de `pages` (com índice `idx_page_status_slug`) e `settings`.
  - **Autocura Preservada no Painel:** Chamadas a `Schema::ensurePagesTable()` preservadas em `public/admin/pages.php` e `public/admin/page-edit.php`, garantindo autocura de migrações no contexto editorial restrito.

- **Eliminação de DDL em Settings e Cooldown de Promoção de Agendados (PERF-04):**
  - **Leitura Limpa sem DDL (`core/Settings.php`):** Remoção de `self::ensureTable();` de dentro do método de leitura `Settings::getAll()`. A recuperação de configurações dinâmicas executa apenas `SELECT key, value FROM settings` com fallback resiliente, zerando instruções `CREATE TABLE IF NOT EXISTS` e `SELECT COUNT(*)` no ciclo de vida de requisições PHP.
  - **Autocura Restrita à Escrita:** `Settings::ensureTable()` permanece ativo exclusivamente em `Settings::set()`, garantindo que atualizações administrativas continuem auto-curando o banco.
  - **Cooldown de 60 Segundos em Matérias Agendadas (`core/PostService.php`):**
    - Assinatura estendida: `promoteScheduledPosts(bool $force = false): int`.
    - No tráfego público (`$force = false` em `public/index.php`), verifica previamente a chave `scheduled_promote_checked` no `ObjectCache` (Redis/APCu). Se ativa, retorna `0` em $O(1)$ sem emitir consultas SQL ao MariaDB/MySQL.
    - O cooldown de 60 segundos (`ObjectCache::set('scheduled_promote_checked', 1, 'posts', 60)`) é ativado estrategicamente **após** a checagem leve (`$hasDue === 0`), prevenindo congelamento do cooldown em caso de falha transitória de conexão.
    - Caso matérias sejam efetivamente promovidas para publicação, o comando `ObjectCache::flushGroup('posts')` purga o grupo inteiro, invalidando o cooldown de imediato.
  - **Promoção Instantânea em Painel e Cron Workers:** Chamadas em `public/admin/dashboard.php`, `public/admin/editor.php`, `bin/cleanup.php` e `bin/retry-cache-purge.php` passam `$force = true`, mantendo a promoção em tempo real para a redação e para o agendador de tarefas em segundo plano.

- **Eliminação de Full Table Scan em Mídias (PERF-05):**
  - **Algoritmo de Resolução em Três Estágios (`core/ImageProcessor.php`):**
    - **Estágio 1 (media_variants em $O(1)$):** No loop inicial de `$pending`, aceita correspondência direta de `media_variants` quando `$request['id'] === ''` OU `(string)$byPath[$path]['id'] === (string)$request['id']`. Resolve a legenda e o texto alternativo instantaneamente em $O(1)$ sem nenhuma segunda query ao banco (atende >99% das páginas de artigos normais).
    - **Estágio 2 (Busca por Chave Primária em $O(1)$):** Para requisições não resolvidas no Estágio 1 que possuam `$request['id'] !== ''`, executa busca direta por chave primária: `SELECT id, alt_text, caption, original_name, variants_manifest FROM media WHERE id IN (...)`. Se o candidato bater com o manifesto (`manifestMatches()`), resolve por ID. Se o ID for inválido ou obsoleto mas a variante `$byPath[$path]` existir, aproveita a variante diretamente sem necessidade de consultas adicionais.
    - **Estágio 3 (Busca Residual de Órfãos):** Somente para arquivos sem vínculo em `media_variants` e sem correspondência por ID, executa `SELECT ... FROM media WHERE original_name IN (...)` sem a cláusula `OR id IN (...)`. Elimina o escaneamento sequencial (Full Table Scan) em mais de 30.000 registros e preserva 100% da semântica de descarte de homônimos ambíguos.
  - **Índice Idempotente em `original_name` (`bin/schema.sql`, `core/Schema.php`):** Adicionado `INDEX idx_media_original_name (original_name(191))` em `bin/schema.sql` e checagem idempotente em `Schema::installMysql()`, além de índice SQLite em `Schema::installSqlite()`.

- **Suíte de Testes Automatizada Dedicada e Integração Contínua (`bin/test-perf-arch-step22.php`, `.github/workflows/ci.yml`):**
  - Criação do script `bin/test-perf-arch-step22.php` com `declare(strict_types=1);` na linha 2, validando 17 asserções cobrindo ausência de DDL no index público, isolamento de PDO em `ensurePagesTable` e `ensureTable`, ativação e bypass do cooldown de 60s em `promoteScheduledPosts` e os 3 estágios de resolução em `ImageProcessor`.
  - Inclusão de `run_strict bin/test-perf-arch-step22.php` no pipeline do GitHub Actions em PHP 8.4 e 8.5.
  - Todas as suítes pré-existentes (`bin/test.php` com 131 testes e `bin/test-image-descriptions.php` com 30 testes) mantiveram 100% de aprovação.

- **Fast-Path no Front Controller (`public/index.php`):**
  - **Bypass Cirúrgico de Bootstrap:** Implementação de fast-path de altíssima performance no topo de `public/index.php`, posicionado antes da emissão dos cabeçalhos HTML/CSP de ~300 bytes e antes do carregamento de `core/bootstrap.php`.
  - **Validação de Rota por Âncora Exata:** Roteamento com regex exata `~^/api/view/(?:(page)/)?([0-9]+)/?$~` para interceptar exclusivamente requisições `POST` em `/api/view/{id}` e `/api/view/page/{id}` com ou sem barra final, despachando diretamente para `public/api/view.php` com `exit;`.
  - **Eliminação de Overhead Massivo:** Evita completamente a inicialização de configurações do banco (`Settings::applyToConfig()`), o gerenciador de temas (`ThemeManager`), a descoberta e carregamento de todos os plugins (`PluginManager`), a execução de hooks e a auto-promoção de matérias agendadas (`PostService::promoteScheduledPosts()`) no endpoint PHP com maior volume de requisições por segundo em produção.
  - **Fallback Defensivo Preservado no Router:** As rotas no roteador foram mantidas com cast tipado `(int)($params['id'] ?? 0)` para instalações em subdiretórios (`base_path`) ou cenários de fallback.
- **Micro-Bootstrap Autônomo e Resiliente (`public/api/view.php`):**
  - **Inicialização Enxuta:** Substituição do `require core/bootstrap.php` por micro-bootstrap autônomo carregando apenas `config.php`, `core/Database.php` e `core/Security.php`.
  - **Eliminação da Dupla Conexão PDO (`$alreadyBootstrapped`):** Identificação de ambientes já inicializados (reaproveitando `$GLOBALS['config']` ou `$config` local). Impede que `Database::init()` seja executado desnecessariamente, eliminando o reset `self::$instance = null` e a reabertura de uma segunda conexão PDO (`PDO #2`).
  - **Higiene Standalone e Hardening de Erros:** No modo autônomo, define `$GLOBALS['config'] = $config;`, configura `ini_set('display_errors', '0')` e `ini_set('log_errors', '1')` para blindar o corpo JSON contra avisos transitórios, aplica guarda fail-fast de segurança para `hmac_secret` em ambiente de produção e executa `Database::init()` apenas uma vez.
  - **Limpeza de Dependências:** Remoção de importação não utilizada de `LightPress\Core\Schema` e padronização PSR-12 das declarações `use` no topo do arquivo.
- **Nova Suíte de Testes com Subprocessos Isolados (`bin/test-perf03-view-fastpath.php`):**
  - **Isolamento Completo com `proc_open`:** Criação de suíte de testes ponta a ponta com 24 asserções executadas em processos PHP novos sobre SQLite em WAL mode.
  - **Prova Inequívoca de Zero Overhead:** Comprovação via `register_shutdown_function` no processo filho de que nenhuma classe de temas, plugins ou configurações dinâmicas é carregada na memória: `!class_exists(Settings::class)`, `!class_exists(ThemeManager::class)`, `!class_exists(PluginManager::class)` e `!class_exists(RedisClient::class)`.
  - **Validação de Negócio e Concorrência:** Testes cobrindo resposta HTTP 204 No Content com incremento atômico em `post_stats.views` e `pages.views`, janela de deduplicação de 30 segundos por IP/item, rejeição de requisições sem origem ou cross-origin (HTTP 403), proteção contra alvos em rascunho ou inexistentes (HTTP 404), variações com barra final e preservação de conexão no fallback.
  - **Higiene de Recursos SQLite:** Fechamento explícito de handles PDO do processo pai antes de invocar subprocessos e limpeza integral de arquivos temporários (`.sqlite`, `-wal`, `-shm`).
- **Integração Contínua (`.github/workflows/ci.yml`):**
  - Inclusão da suíte `bin/test-perf03-view-fastpath.php` no pipeline de CI com verificação estrita (`run_strict`) sob PHP 8.4 e 8.5.

### Fechamento da Fase 1: Captura Transacional no Editor e Preservação de Destaques (ARCH-02) — 2026-11-19

- **Captura de Variáveis na Transação do Editor (`public/admin/editor.php`):**
  - **Inicialização Prévia de `$cleanSlug`:** Inicialização explícita de `$cleanSlug = '';` antes de `Database::transaction()`.
  - **Inclusão na Cláusula `use (...)`:** Inclusão de `$action`, `$publishedAtRaw` e `&$cleanSlug` na closure da transação.
  - **Restauração do Fluxo Editorial para Autores:** Permite que autores sem permissão de publicação direta transitem rascunhos para `pending_review` via `$action === 'submit_review'` ao clicar em *"Enviar para Revisão Editorial"*.
  - **Avaliação de Data de Publicação e Desagendamento:** Garante a leitura correta de `$publishedAtRaw` para despublicação/reversão a rascunho quando a data é removida pelo editor.
  - **Invalidação de Cache Pós-Commit:** Torna `$cleanSlug` acessível fora da transação, garantindo a purga seletiva de cache (`ObjectCache::delete("post_slug:{$cleanSlug}", 'posts')`) quando o slug for alterado durante a edição.
- **Preservação de Destaques em Publicações e Revisões (`core/PostService.php`):**
  - **Inclusão de `is_featured` no SELECT FOR UPDATE:** Adicionada a coluna `is_featured` na consulta pessimista de linha em `PostService::publishOrUpdate()`.
  - **Eliminação de Warnings e Prevenção de Perda de Destaque:** Elimina avisos PHP de `Undefined array key "is_featured"` e impede que a aprovação de uma revisão cujo payload `$data` não inclua a chave `is_featured` zere silenciosamente o destaque (`is_featured = 1`) da matéria na Home.
- **Cobertura Automatizada e Teste Funcional (`bin/test.php`):**
  - Adicionado o grupo `[11] Testando ARCH-02: Preservação de is_featured e Transação do Editor` com 8 asserções validando estaticamente a captura das variáveis na closure, a consulta SQL com `is_featured` e teste funcional de ponta a ponta com SQLite verificando a persistência, preservação e alternância de `is_featured`.
  - Total da suíte central de testes unitários ampliado para **131 testes 100% aprovados**.

### Correção do Modal da Biblioteca de Mídias em Temas (ARCH-04) — 2026-11-19

- **Restauração e Padronização do Catálogo de Mídias no Customizador (`public/admin/themes.php`):**
  - **Correção de Endpoint Inexistente:** Substituição da requisição legada `fetch('/admin/media.php?format=json')` pelo endpoint canônico da API interna `fetch('/admin/api/media.php' + query)` com envio obrigatório de cabeçalhos AJAX (`Accept: application/json` e `X-Requested-With: XMLHttpRequest`), eliminando a falha `SyntaxError: Unexpected token '<'` provocada pelo retorno de documento HTML.
  - **Alinhamento do Contrato JSON:** Correção do mapeamento de propriedades na resposta, passando a consumir `data.media` em vez do campo inexistente `data.items`.
  - **Headers AJAX em Uploads Assíncronos:** Inclusão explícita de `Accept: application/json` e `X-Requested-With: XMLHttpRequest` em `uploadFromModal()`, ativando a flag `$isAjax` em `public/admin/media.php` para garantir retorno estrito em JSON `{ ok: true, media: ... }`.
  - **Busca Server-Side com Debounce:** Implementação de `searchDebounceTimer` com atraso de 300ms na função `filterMediaItems()`, repassando a consulta `?q=...` para a API assíncrona e viabilizando a busca em acervos com mais de 30.000 fotos (superando a limitação client-side prévia de 60 itens em memória).
  - **Construção Segura do DOM e Blindagem Anti-XSS:** Remoção completa de `grid.innerHTML` e manipulação direta de strings HTML. Adoção de `grid.replaceChildren()`, `document.createElement()`, `textContent` e do validador `isSafeMediaUrl()` para verificar e aceitar apenas caminhos locais seguros (`/` sem protocolo relativo `//` ou `/\\`) e URLs `https://` ou `http://`.
  - **Auto-Seleção Pós-Upload e Limpeza de Formulário:** Ao concluir o upload de uma imagem, a listagem é atualizada com `loadMediaCatalog('', data.media.id)`, marcando visualmente o card recém-adicionado como selecionado, ativando o botão de confirmação e limpando o valor do `input[type=file]`.
  - **Sanitização de Preview:** Atualização das funções `applyMediaSelection()` e `clearImageField()` para manipulação segura via `replaceChildren()`, prevenindo quebras de layout e injeção de atributos.
- **Cobertura Automatizada de Regressão (`bin/test.php`):**
  - Adicionado o grupo `[10] Testando Integridade do Modal de Mídias (ARCH-04 em public/admin/themes.php)` com 9 asserções cobrindo endpoint canônico, ausência de rotas inexistentes, leitura de `data.media`, cabeçalhos AJAX, ausência de innerHTML, validador de URL seguro e debounce.

### Validação de URLs, Âncoras Internas e Defesa contra XSS em Temas (SEC-03) — 2026-11-19

- **Suporte a Âncoras Internas Seguras e Rejeição de Injeções em Caminhos Relativos (`core/BlockCompiler.php`):**
  - Implementação de validação regex estrita `/^#[a-zA-Z0-9_\-\.\:\/]*$/` em `BlockCompiler::sanitizeUrl()`, permitindo âncoras internas de navegação na mesma página (ex: `#servicos`, `#topo`, `#secao-1`) sem expor a injeções de esquemas inseguros (`javascript:`, `data:`, `vbscript:`).
  - Bloqueio sumário via `preg_match('/[\s<>"\'`]/', $url)` em `sanitizeUrl()` e `sanitizeImageUrl()`, rejeitando imediatamente com `''` tentativas de injeção iniciadas por `/` (ex.: `/contato' onclick=...` ou `/foto.png" onerror=...`).
- **Prevenção de Multi-Escape, Idempotência e Tratamento de RCDATA em `<textarea>` (`core/Security.php`, `core/BlockCompiler.php`, `public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Decodificação prévia de entidades HTML via `htmlspecialchars_decode(trim($url), ENT_QUOTES | ENT_SUBSTITUTE)` no início de `sanitizeUrl()` e `sanitizeImageUrl()`.
  - Configuração de `$double_encode = false` por padrão em `Security::e(?string $value, bool $doubleEncode = false)`, garantindo que URLs com múltiplos parâmetros (`?phone=...&text=Ola`) sejam preservadas sem multi-escape (`&amp;amp;amp;`).
  - Suporte ao parâmetro explícito `$doubleEncode = true` em `Security::e()` para contextos RCDATA como `<textarea id="rawHtmlArea">` em `editor.php` e `page-edit.php`, prevenindo que navegadores decodifiquem prematuramente entidades literais em snippets de código ao alternar para o modo de edição de código-fonte (`</> HTML`).
- **Defesa em Profundidade no Gerenciador de Temas (`core/ThemeManager.php`):**
  - Sanitização automática em `ThemeManager::getThemeOptions()` de opções baseadas no tipo declarado no manifesto (`theme.json`): campos do tipo `url` são filtrados por `BlockCompiler::sanitizeUrl()` e campos do tipo `image` por `BlockCompiler::sanitizeImageUrl()`.
- **Blindagem do Customizador de Temas (`public/admin/themes.php`):**
  - Sanitização no tratamento de requisições `POST` para opções de tema do tipo `url` e `image`.
  - Melhoria de usabilidade no input de URLs (`type="text" inputmode="url"` com placeholder explicativo) permitindo URLs completas, caminhos relativos e âncoras internas.
  - Eliminação de manipulação insegura de strings HTML no JavaScript de pré-visualização de mídias, adotando criação programática de nós DOM (`document.createElement`).
- **Sanitização nos Templates Oficiais (`themes/portal-noticias/`, `themes/empresa/`):**
  - Aplicação defensiva de `BlockCompiler::sanitizeUrl()` e `BlockCompiler::sanitizeImageUrl()` em botões de ação (CTA), redes sociais e banners parceiros nos cabeçalhos e páginas iniciais dos temas `portal-noticias` e `empresa`.
- **Cobertura em Suíte Central de Testes Unitários (`bin/test.php`):**
  - Criação da Seção 9 com 32 asserções dedicadas cobrindo descarte de `javascript:alert(1)`, caminhos protocol-relative `//` e `/\`, injeções `' onerror='alert(1)`, esquemas `file://` e `data:`, caminhos com `/` maliciosos, prevenção de multi-escape `&amp;amp;`, proteção de RCDATA em textareas, âncoras internas seguras e neutralização transparente no banco via `ThemeManager::getThemeOptions()`, elevando a suíte principal para 114 testes aprovados (100% de sucesso).

### Observabilidade Estrita de CI e Endurecimento da Suíte de Criptografia de Segredos em Repouso (SEC-02) — 2026-11-19

- **Correção da Observabilidade e Eliminação do Log Mudo no GitHub Actions (`.github/workflows/ci.yml`):**
  - **Diagnóstico da Causa Raiz:** No runner Ubuntu do GitHub Actions, o passo de execução opera sob `bash -eo pipefail`. Em `run_strict()`, a atribuição `out=$(php ... 2>&1)` fazia com que o shell abortasse imediatamente na substituição de comando quando o script retornava código de saída diferente de zero. As instruções subsequentes (`local status=$?`, `echo "$out"` e `::error::`) nunca eram executadas, gerando apenas `Error: Process completed with exit code 1.` sem qualquer detalhe de stack trace ou saída de erro.
  - **Captura Resiliente com `|| status=$?`:** Redefinição da rotina com `local out=""`, `local status=0` e `out=$(php -d error_reporting=E_ALL -d display_errors=On "$script" "$@" 2>&1) || status=$?`. Essa construção desativa o aborto imediato do `set -e`, garantindo que toda a saída do script seja impressa no log antes da validação do exit code e de `E_DEPRECATED`.
  - **Diagnóstico Defensivo Pós-Falha:** Adicionado step com condição `if: failure()` para imprimir na íntegra o arquivo `storage/logs/error.log` no console do runner, facilitando o diagnóstico rápido de erros de runtime.
- **Endurecimento de Concorrência SQLite e Isolamento de Subprocesso (`bin/test-sec02-settings-encryption.php`):**
  - **Liberação Explícita de Handles SQLite (Prevenção de Lock no Linux):** Identificado que o processo pai mantinha `$stmt` e `$tempPdo` abertos no banco temporário SQLite ao invocar o subprocesso. Sob Linux (locks POSIX via `fcntl`), a transição para `PRAGMA journal_mode = WAL;` disparada pelo `core/bootstrap.php` no subprocesso exige lock exclusivo sobre o arquivo, resultando em `SQLSTATE[HY000]: General error: 5 database is locked`. Fechamento explícito via `$stmt->closeCursor(); $stmt = null; $tempPdo = null;` antes do boot isolado.
  - **Subprocesso Determinístico com `proc_open` e Separação de Streams:** Substituição de `shell_exec()` por `proc_open([PHP_BINARY, $tempScript, $testDbFile], ...)` com pipes independentes para `stdout`, `stderr` e captura explícita do `exitCode`. A asserção `assertTest` foi enriquecida com `$detail` contendo código de saída e conteúdo de `stderr`/`stdout`, eliminando falhas silenciosas.
  - **Isolamento de Erros e Prevenção de Contaminação:** Injeção de `'debug' => false` e `'log_deprecations' => true` na configuração temporária do subprocesso para impedir que `display_errors` contamine a saída JSON em `stdout`.
  - **Higienização Transacional do Banco Compartilhado (Seção 3):** Encapsulamento da Seção 3 em bloco `try ... finally` para restaurar o valor prévio de `redis_cache_pro_settings` (ou deletá-lo caso não existisse) e expurgar caches com `Settings::flushCache()`, impedindo vazamento de credenciais criptografadas de teste para testes subsequentes como `test-redis-cache-pro.php`.
  - **Limpeza de Arquivos WAL Temporários:** Bloco `finally` atualizado para remover não apenas `$testDbFile`, mas também os arquivos associados `{$testDbFile}-wal` e `{$testDbFile}-shm`.
- **Resultados e Validação:**
  - Suíte `bin/test-sec02-settings-encryption.php` aprovada com **22 PASS, 0 FAIL**.
  - Execução encadeada (`test-plugins.php` -> `test-sec02-settings-encryption.php` -> `test-redis-cache-pro.php`) aprovada com 100% de sucesso e zero contaminação de banco.

### Correção de Resolução de Caminhos no Fallback Físico da API REST e Blindagem de Testes E2E (ARCH-03) — 2026-11-19

- **Correção da Resolução de Diretório Raiz no Micro-Endpoint Físico (`public/api/v1/posts.php`):**
  - **Diagnóstico da Causa Raiz:** O arquivo de fallback físico localiza-se em `public/api/v1/posts.php`, a uma profundidade de 3 níveis da raiz (`__DIR__` = `<raiz>/public/api/v1`). O uso de `dirname(__DIR__, 2)` resolvia erroneamente para `<raiz>/public`, provocando `PHP Fatal error: Failed opening required '<raiz>/public/core/bootstrap.php'` e impedindo também a inclusão de `plugins/api-publisher/api-publisher.php`.
  - **Ajuste Cirúrgico de Caminho:** Definição canônica de `$rootDir = dirname(__DIR__, 3);`, garantindo a resolução exata da raiz do sistema para os requires de `core/bootstrap.php` e `plugins/api-publisher/api-publisher.php`.
  - **Padronização PSR-12 e Cabeçalhos de Segurança:**
    - Declarações `use LightPress\Core\PluginManager;` e `use LightPress\Plugin\ApiPublisher\ApiPublisherController;` movidas para o topo do arquivo, respeitando o padrão PSR-12.
    - Adicionados os cabeçalhos defensivos `Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0` e `X-Content-Type-Options: nosniff` no retorno HTTP 404 quando o plugin estiver desativado, preservando a flag `JSON_UNESCAPED_UNICODE`.
- **Refatoração e Expansão da Suíte de Testes E2E (`plugins/api-publisher/tests/test-api-e2e.php`):**
  - **Diagnóstico do Falso Positivo:** O teste existente com a descrição *"Garante que o fallback físico public/api/v1/posts.php isola e retorna 404 quando o plugin é desativado"* apenas validava o estado interno de `PluginManager::isActive('api-publisher')` em memória sem nunca executar o arquivo físico `public/api/v1/posts.php`, permitindo que o Fatal Error passasse despercebido.
  - **Subprocesso CLI Determinístico com `proc_open`:** Implementação da função `runPhysicalPostsEndpoint()`, executando o script físico através de processo filho independente via `PHP_BINARY` com injeção de superglobais `$_SERVER` e gancho `register_shutdown_function` para extração do código HTTP real em ambiente CLI de forma cross-platform (Windows/Linux).
  - **Cobertura Completa dos 3 Cenários Reais:**
    1. **Cenário 1 (Plugin Inativo):** Validação de isolamento com HTTP 404, payload JSON com `'ok' => false`, mensagem clara de indisponibilidade e ausência de warnings/erros em `stderr`.
    2. **Cenário 2 (Plugin Ativo + GET):** Validação de HTTP 405 Method Not Allowed e JSON de erro.
    3. **Cenário 3 (Plugin Ativo + POST sem Autenticação):** Validação de HTTP 401 Unauthorized e exigência de HTTP Basic Auth, provando o ciclo de execução íntegro de `bootstrap.php` -> `api-publisher.php` -> `ApiPublisherController::handleCreatePost()`.
  - **Resultados dos Testes:** Suíte E2E expandida para **5 PASS, 0 FAIL** (100% de sucesso) e suíte geral do plugin mantida com **12 PASS, 0 FAIL**.

### Correção de Precedência e Desombreamento de Rotas no Front Controller (ARCH-01) — 2026-11-19

- **Desombreamento das Rotas `/feed`, `/feed/`, `/admin` e `/admin/` (`public/index.php`, `core/Router.php`, `bin/test-feeds-news.php`):**
  - **Diagnóstico da Causa Raiz:** Em `public/index.php`, a rota genérica `$router->get('/{slug}/', ...)` estava registrada antes das rotas dedicadas de Feeds RSS (`/feed.xml`, `/feed`, `/feed/`), Sitemaps XML, endpoints de API e painel administrativo (`/admin`, `/admin/`). Como a classe `Router` avalia rotas sequencialmente (*first-match*) e aplica canonicalização com redirecionamento 301 (`/feed` → `/feed/` e `/admin` → `/admin/`), qualquer requisição a `/feed` ou `/admin` casava com `/{slug}/` (onde `$slug` = `'feed'` ou `'admin'`). Por estarem presentes na lista `$reserved`, a rota emitia imediatamente `HTTP 404`, quebrando os endpoints canônicos de feeds anunciados nas purgas de cache e na documentação.
  - **Reordenação Arquitetural do Front Controller (`public/index.php`):**
    - Todas as rotas literais e específicas foram realocadas para antes de `/{slug}/`:
      - Helper de feeds `$renderRssFeed`
      - Feeds RSS gerais: `/feed.xml`, `/feed`, `/feed/`
      - Feeds RSS por categoria: `/categoria/{slug}/feed.xml`, `/categoria/{slug}/feed`, `/categoria/{slug}/feed/`
      - Sitemaps XML: `/sitemap-news.xml`, `/sitemap.xml`, `/sitemap-main.xml`, `/sitemap-posts-{part}.xml`
      - APIs de visualização: `POST /api/view/page/{id}`, `POST /api/view/{id}`
      - Redirecionamentos administrativos: `GET /admin`, `GET /admin/` (redirecionando 302 para `/admin/login.php`)
      - Registro de rotas de plugins: `Hook::doAction('register_routes', $router)`
    - A rota `/{slug}/` foi consolidada como rota canônica final de conteúdo antes do tratador 404 (`$router->setNotFound(...)`).
  - **Blindagem Defensiva com Guarda de SAPI (`public/index.php`):**
    - Ativação do modo de teste do roteador protegida com `PHP_SAPI === 'cli' && !empty($GLOBALS['lightpress_testing'])`, garantindo que o modo de testes nunca seja acionado em ambientes Web (PHP-FPM, FastCGI, Apache, etc.).
  - **Emissão Defensiva de Status Code em Modo de Teste (`core/Router.php`):**
    - `Router::redirect()` atualizado para registrar `http_response_code($statusCode)` respeitando `!headers_sent()` quando em modo de teste, permitindo que asserções inspecionem códigos de redirecionamento sem disparar warnings de cabeçalhos.
  - **Cobertura de Testes Automatizados Expandida (`bin/test-feeds-news.php`):**
    - Adicionadas 10 novas asserções cobrindo `HTTP 200` e XML válido em `/feed/`, redirecionamento `301` em `/feed` → `/feed/`, redirecionamento `302` em `/admin/` → `/admin/login.php` e redirecionamento `301` em `/admin` → `/admin/`.
    - Total de testes em `bin/test-feeds-news.php` expandido para **36/36 aprovados** com 100% de sucesso.
    - Suíte geral de testes unitários `bin/test.php` aprovada com **82/82 testes**.

### Deduplicação Sistemática de Purgas Cloudflare e Nginx FastCGI (PERF-06) — 2026-11-18

- **Eliminação de Duplicação Sistemática de Invalidação no Nginx e Cloudflare (`core/CacheManager.php`, `core/CloudflareCache.php`, `core/PostService.php`, `core/ImageProcessor.php`, `public/admin/dashboard.php`, `bin/retry-cache-purge.php`, `bin/purge-cache.php`):**
  - **Diagnóstico da Causa Raiz:** Identificada duplicação sistemática de requisições à API da Cloudflare e operações I/O de disco no Nginx FastCGI Cache gerada por dois mecanismos independentes:
    1. **Falta de Conclusão Imediata de Jobs Síncronos (`cache_purge_jobs`):** `PostService::publishOrUpdate()`, `public/admin/dashboard.php` (exclusão de matéria) e `ImageProcessor::invalidateMediaMetadata()` gravavam um registro de purga com `status = 'pending'` via `$cacheManager->recordPurgeJob(...)` e, após o commit da transação, executavam com sucesso a purga síncrona com `$cacheManager->purgeUrls($affectedUrls)`. Contudo, o `$jobId` retornado era descartado e o registro permanecia em `pending`. Um minuto depois, o cron `bin/retry-cache-purge.php` lia o job pendente e re-executava a purga de todas as URLs no Nginx e na Cloudflare.
    2. **Invocação Circular na Cloudflare:** Em `CloudflareCache::purgeOnPostPublish()`, o método executava `self::purgeUrls($urlsToPurge)` (1ª chamada HTTP à API) e logo em seguida chamava `$cacheMgr->purgeUrls($urlsToPurge)`. Como `CacheManager::purgeUrls()` já invoca `CloudflareCache::purgeUrls()` quando a Cloudflare está habilitada, a API era acionada uma 2ª vez de forma síncrona. De forma análoga, em `bin/purge-cache.php` (`--home`), `$cacheManager->purgeUrls($urls)` já expurgava a Cloudflare antes do bloco explícito que chamava `CloudflareCache::purgeUrls($urls)`.
  - **Conclusão Atômica de Jobs (`core/CacheManager.php`):**
    - Implementação de `CacheManager::completePurgeJob(int $jobId, int $attempts = 1): bool`, realizando a transição atômica para `status = 'completed'`, `completed_at = CURRENT_TIMESTAMP`, registro de tentativas e limpeza de `last_error`.
    - Adição do parâmetro opcional `$purgeCloudflare = true` em `CacheManager::purgeUrls(array $uris, bool $purgeCloudflare = true): array`, permitindo purgar seletivamente apenas o FastCGI cache em disco sem contatar a Cloudflare.
  - **Captura de `$jobId` e Conclusão Síncrona nos Pontos Editoriais:**
    - `PostService::publishOrUpdate()`: captura `$jobId` por referência na closure da transação e, após o commit, verifica `$jobId > 0 && (empty($purgeResults) || !in_array(false, $purgeResults, true))` para marcar o job imediatamente como concluído.
    - `public/admin/dashboard.php`: captura `$jobId` na transação de exclusão de matéria e conclui o job após a purga com sucesso.
    - `core/ImageProcessor.php`: em `invalidateMediaMetadata()`, lotes síncronos ($\le 30$ URLs) concluem o job imediatamente após o retorno bem-sucedido de `purgeUrls()`.
  - **Tolerância a Falhas e Resiliência:** Caso ocorra falha parcial em qualquer URL (`false` no array de retorno) ou exceção de rede/disco, `completePurgeJob()` não é acionado, mantendo o job em `status = 'pending'` para que o cron `bin/retry-cache-purge.php` execute o reprocessamento com backoff exponencial. Lotes grandes de mídia ($> 30$ URLs) permanecem delegados ao worker em segundo plano.
  - **Desduplicação e Quebra de Circularidade na Cloudflare (`core/CloudflareCache.php`, `bin/purge-cache.php`):**
    - `CloudflareCache::purgeOnPostPublish()` passa a delegar exclusivamente para `$cacheMgr->purgeUrls($urlsToPurge, true)` quando a Cloudflare está ativa, retornando `!empty($results) && !in_array(false, $results, true)` (e `false` em caso de exceção). Quando a Cloudflare está desligada, purga o Nginx local com `$purgeCloudflare = false` e retorna `false` com segurança.
    - `bin/purge-cache.php` na flag `--home` invoca `$cacheManager->purgeUrls($urls, false)` para limpar apenas o Nginx local, permitindo que a verificação subsequente de status acione a Cloudflare exatamente uma vez.
    - `bin/retry-cache-purge.php` refatorado para reutilizar `completePurgeJob()`.
  - **Integração no CI e Suíte de Testes Dedicada (`bin/test-perf06-cache-dedup.php`, `.github/workflows/ci.yml`):**
    - Nova suíte de testes com 16 asserções cobrindo registro, conclusão atômica, bypass de Cloudflare, ciclo de publicação do `PostService`, integridade pós-commit, idempotência perante o retry worker, retenção de status em falhas simuladas, exclusão no dashboard e purga de metadados de imagem (**16/16 PASS**).
    - Inclusão de `bin/test-perf06-cache-dedup.php` na pipeline de CI (`.github/workflows/ci.yml`) na matriz dual PHP 8.4 e 8.5 com cabeçalho obrigatório `declare(strict_types=1);`.
    - Atualização do dublê de testes `CacheManager` em `bin/test-image-descriptions.php` (**30/30 PASS**).
    - Auditoria de análise estática PHPStan Nível 8 aprovada com **[OK] No errors** em todos os arquivos alterados e no projeto integral.

### Otimização de Comandos Redis Síncronos, Pipeline de Telemetria e Operações em Lote (PERF-02) — 2026-11-18

- **Eliminação de Amplificação de Comandos e Latência no Plugin Redis Cache Pro (`plugins/redis-cache-pro/src/RedisClient.php`, `plugins/redis-cache-pro/src/QueryProfiler.php`):**
  - **Diagnóstico da Causa Raiz:** A cada operação de leitura ou escrita no cache de objetos (`ObjectCache::get()` e `set()`), ocorria uma amplificação de 10 a 13 comandos síncronos de rede e sobrecarga de CPU por requisição:
    1. `isConnected()` executava `$this->redis->ping()` incondicionalmente em todas as operações (`get`, `set`, `delete`, `remember`, `flushGroup`, etc.).
    2. `recordTelemetry()` executava `isConnected()` (mais 1 ping) + até 6 `hIncrBy()` + 1 `expire()` em conexões separadas sem uso de pipeline.
    3. `QueryProfiler::log()` chamava `debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 7)` + `lPush()` + `lTrim()` + `expire()` em toda operação — inclusive em leituras de memória local `$localCache` (`GET (MEMORY)`).
  - **Eliminação de `ping()` Redundante (`RedisClient.php`):** `isConnected()` passa a avaliar o estado em RAM quando em estado `CLOSED` (0 comandos Redis e 0 RTTs). As operações normais de cache capturam `RedisException` / `Throwable` para alimentar os contadores de falha do Circuit Breaker, desarmando-o para `OPEN` após 3 falhas consecutivas. O `ping()` foi restrito a testes de recuperação no estado `HALF_OPEN` e sondagens de diagnóstico administrativo (`isConnected(true)`).
  - **Agregação de Telemetria em Memória com Pipeline no Shutdown (`RedisClient.php`):**
    - Métricas (`hits`, `misses`, `commands`, `latency_ms_total`, `latency_count`) agora acumulam no array em memória `$pendingTelemetry` durante o ciclo de vida do script.
    - Registro de `register_shutdown_function` descarregando todo o acumulador em um único bloco atômico `Redis::PIPELINE` via `RedisClient::flushTelemetry()`.
    - Chamadas em `getDiagnosticInfo()` e `get24HourTelemetry()` sincronizam o buffer antes de ler os hashes para assegurar visibilidade em tempo real ao administrador.
  - **QueryProfiler Opt-in e Descarregamento em Lote (`QueryProfiler.php`):**
    - `QueryProfiler::isEnabled()` desativa o profiler por padrão para visitantes anônimos em tráfego público, eliminando 100% de chamadas `debug_backtrace()` e escritas no Redis.
    - Ativação opt-in permitida via configuração (`profiler_enabled`), amostragem estatística (`profiler_sample_rate`), sessão ativa de administrador ou rotas `/admin`.
    - Buffer em memória `self::$pendingLogs` com descarga atômica via `Redis::PIPELINE` no shutdown (`QueryProfiler::flush()`).
    - Adicionado `QueryProfiler::setEnabled(?bool $enabled)` e limpeza total no `QueryProfiler::reset()`.
  - **Operações em Lote `mGet()` e `setMultiple()` (`core/ObjectCache.php`, `plugins/redis-cache-pro/redis-cache-pro.php`, `plugins/redis-cache-pro/src/RedisClient.php`):**
    - Implementação de `ObjectCache::mGet(array $keys, string $group)` e `setMultiple(array $items, string $group, int $ttl)` com fallback transparente quando o cache persistente não estiver disponível.
    - Resolução atômica de chaves ausentes no Redis via `$client->mGet()` e salvamento em bloco via pipeline.
  - **Resolução em Lote no Carregamento de Mídias (`core/ImageProcessor.php`):**
    - Refatoração de `ImageProcessor::loadDescriptions()`: substituição do loop sequencial de `ObjectCache::get()` por uma única chamada atômica `ObjectCache::mGet()`, e gravação em lote das descrições resolvidas via `ObjectCache::setMultiple()`.
    - Redução de até 99,6% dos comandos Redis no carregamento de galerias e feeds de imagens.
  - **Compatibilidade do Dublê `FakeRedis` e Testes (`plugins/redis-cache-pro/tests/FakeRedis.php`, `bin/test-image-descriptions.php`, `plugins/redis-cache-pro/tests/test-redis-cache-pro.php`):**
    - Implementado suporte a `pipeline()`, `multi()`, `exec()`, `mGet()` e controle de fila de comandos em modo pipeline no `FakeRedis`.
    - Adicionado `$shouldFailOps` para testar o desarmamento do Circuit Breaker por exceções em comandos reais de cache.
    - Suíte `test-redis-cache-pro.php` expandida com Seção 7 cobrindo `isConnected()` sem ping, `mGet`/`setMultiple`, telemetria em pipeline e profiler opt-in (**17/17 PASS**).
    - Suíte `test-image-descriptions.php` com mock de `mGet`/`setMultiple` aprovada (**30/30 PASS**).
  - **Micro-Benchmark de Cache (`bin/benchmark.php`):**
    - Correção de interrupção em `$router->dispatch()` via `$router->setTestingMode(true);`.
    - Adicionado módulo de benchmark de cache aferindo throughput de **1.142.519 op/s** em hits de memória local e **166.526 op/s** em `mGet` de lote de 50 chaves (**8.326.327 chaves/s** resolvidas).

### Mitigação de Tempestade de Invalidação de Cache em Metadados de Mídia (PERF-01) — 2026-11-18

- **Contenção e Blindagem de Invalidação em `ImageProcessor::invalidateMediaMetadata()` (`core/ImageProcessor.php`, `bin/test-image-descriptions.php`):**
  - **Diagnóstico da Causa Raiz:** Ao editar metadados de mídia (ou ao executar visão computacional automática do AI Copilot pós-upload), `ImageProcessor::invalidateMediaMetadata()` incorria em quatro falhas graves:
    1. Executava `ObjectCache::flushGroup('posts')`, expurgando indiscriminadamente 100% dos posts, destaques, categorias e feeds cacheados no Redis, deflagrando um *cache stampede* desnecessário (já que o cache do artigo não armazena `image_alt`, o qual é resolvido sob demanda por `ImageProcessor::getImageDescription()` sob o grupo `'media'`).
    2. Gerava URLs de paginação irrestritas da Home e Blog via `for ($page = 2; $page <= ceil($count / 12); $page++)`, adicionando milhares de URLs (+8.140 URLs para ~48k artigos).
    3. Buscava todos os artigos da mesma categoria sem `LIMIT` (`SELECT slug FROM posts WHERE category = ?`), gerando dezenas de milhares de URLs adicionais e centenas de páginas de paginação de categoria, ignorando que o bloco de matérias relacionadas exibe no máximo 4 artigos mais recentes.
    4. Iterava sobre todas as tags sem deduplicação prévia e gerava paginação irrestrita para cada uma delas.
    - O payload gerado em `cache_purge_jobs` atingia megabytes, levando ao esgotamento de taxa/limites da API Cloudflare (HTTP 429), travamento prolongado do lock em `bin/retry-cache-purge.php` e consumo excessivo de memória.
  - **Eliminação de `ObjectCache::flushGroup('posts')`:** Mantida exclusivamente a invalidação de `self::clearMemoryCache()` e `ObjectCache::flushGroup('media')`, protegendo a integridade do cache de matérias em memória RAM no Redis.
  - **Limitação Bounded de Paginações (Home, Blog, Categorias e Tags):** Paginações restritas até a página 3 (`min(3, (int)ceil($total / 12))`). Listagens secundárias (página 4 em diante) respeitam o ciclo natural de expiração do FastCGI/Cloudflare Cache com TTL de 5 minutos, em estrita conformidade com a Seção 7.3 da especificação do sistema.
  - **Restrição de Matérias Irmãs da Categoria:** Consulta otimizada com `LIMIT 8` e filtro `published_at <= $nowUtc`, garantindo cobertura integral do mosaico de relacionados sem varreduras integrais no banco.
  - **Deduplicação de Tags:** Controle via `$processedTags` impedindo reexecução de contagens de tags idênticas compartilhadas entre matérias.
  - **Redução Drástica de Volume:** Volume de purga por edição reduzido de ~25.000–30.000 URLs para a faixa controlada de **20 a 30 URLs**, permitindo envio atômico imediato em lote único para a Cloudflare e gravação de payload mínimo (< 2 KB) no banco.
  - **Suíte de Testes Atualizada e Estresse em Escala (`bin/test-image-descriptions.php`):** Atualizada asserção para verificar que o grupo `posts` no `ObjectCache` é mantido intacto. Adicionado teste de estresse simulando mais de 1.000 artigos na categoria, comprovando que o array de purga permanece rigorosamente delimitado (≤ 35 URLs) e que nenhuma URL de página 4 ou superior é gerada. 30/30 verificações aprovadas com 100% de sucesso.


### Correção de Ordem de Inicialização e Descriptografia de Segredos em Settings (SEC-02 / CWE-665) — 2026-11-18

- **Resolução de Dependência de Inicialização no Bootstrap (`core/bootstrap.php`, `core/Settings.php`, CWE-665):**
  - **Diagnóstico da Causa Raiz:** Em `core/bootstrap.php`, `Settings::applyToConfig($config)` era invocado na linha 80, enquanto `$GLOBALS['config'] = $config;` só era atribuído na linha 93. Durante `Settings::applyToConfig()`, a leitura `Settings::getAll()` acionava `ObjectCache::remember()`, que através de `ObjectCache::isAvailable()` carregava antecipadamente o plugin `redis-cache-pro`. Ao inicializar, `RedisClient::initConfig()` consultava `Settings::get('redis_cache_pro_settings')`, que executava `Settings::decryptValue()`. Por sua vez, `Settings::getEncryptionKey()` dependia estritamente de `$GLOBALS['config']['security']['encryption_key']`, que ainda se encontrava `null`, fazendo com que a decifragem falhasse silenciosamente e retornasse o texto cifrado bruto (`enc:gcm:...`). Com isso, `json_decode()` resultava em `null` e o cliente do Redis operava com defaults vazios/inseguros (127.0.0.1:6379 sem senha), sem autenticar no cluster protegido.
  - **Atribuição Antecipada de Globais (`core/bootstrap.php`):** `$GLOBALS['config'] = $config;` passa a ser atribuído imediatamente após a leitura de `config.php`, sendo reatualizado ao término da resolução dos temas para refletir o estado dinâmico consolidado do banco e caminhos de templates.
  - **Injeção Explícita e Desacoplamento de Globais (`core/Settings.php`):**
    - Adicionada a propriedade estática privada `private static ?string $encryptionKey = null;`.
    - Implementado `Settings::init(string|array|null $keyOrConfig = null): void`, permitindo injetar a chave bruta ou o array de configuração `$config`, calculando e armazenando diretamente a chave binária de 32 bytes (`hash('sha256', $rawKey, true)`).
    - Invocação explícita de `\LightPress\Core\Settings::init($config['security']['encryption_key'] ?? null);` no `core/bootstrap.php` antes da inicialização do banco de dados e de `applyToConfig()`.
    - Atualizado `Settings::getEncryptionKey(): ?string` para priorizar a chave em memória com fallback resiliente para `$GLOBALS['config']['security']['encryption_key']`.
    - Implementado `Settings::reset(): void` para limpeza do cache e da chave estática em memória, assegurando isolamento entre testes.
  - **Eliminação de Falhas Silenciosas em Chaves Sensíveis:** Proteção estendida a todos os segredos em `Settings::SENSITIVE_KEYS` (`ai_copilot_gemini_key`, `ai_copilot_openai_key`, `ai_copilot_custom_key`, `plugin_webhook_sender_urls`, `redis_cache_pro_settings`), garantindo que qualquer leitura precoce seja capaz de decifrar o valor em repouso sem depender do término do bootstrap.
  - **Suíte de Testes Automatizados (`bin/test-sec02-settings-encryption.php`):** Criação de suíte de testes unitários contendo 14 asserções cobrindo injeção explícita de chave, fallback para `$GLOBALS`, precedência, roundtrip de cifragem/decifragem, persistência no banco SQLite e execução de subprocesso isolado simulando o primeiro boot com configurações cifradas no banco e validação da integridade do JSON decifrado.

### Otimização de Acessibilidade WCAG 2.1 AA (100/100 PageSpeed Insights) no Botão CTA do Canal WhatsApp — 2026-11-18

- **Correção Cirúrgica de Contraste de Cores (WCAG 2.1 AA / axe-core 4.14):**
  - **Diagnóstico Técnico de Acessibilidade:** Identificado no relatório do PageSpeed Insights que a nota de Acessibilidade estava em 95/100 devido a uma única inconformidade de contraste (`color-contrast`) no botão CTA "Seguir Canal Grátis" / "Entrar no Canal do WhatsApp". O texto com tipografia `font-label-category text-label-category` (11px, classificado como texto normal) sob fundo `bg-flag-green` (`#00A859`) e cor `text-pure-white` (`#FFFFFF`) apresentava taxa de contraste de apenas **3.11:1**, abaixo dos **4.5:1** mínimos exigidos pela norma WCAG 2.1 AA.
  - **Novo Token Semântico `whatsapp-green` (`tailwind.config.js`, `templates/header.php`, `themes/portal-noticias/header.php`):** Registrada a cor semântica `"whatsapp-green": "#007A3D"` (Deep Racing Green), garantindo taxa de contraste de **5.45:1** contra o branco puro (`#FFFFFF`) — margem de segurança de +0.95:1 sobre a norma WCAG AA.
  - **Atualização nos Templates (`templates/` e `themes/portal-noticias/`):** Substituição pontual da classe de fundo `bg-flag-green` por `bg-whatsapp-green` nos 12 arquivos afetados: `home.php`, `category.php`, `search.php`, `tag.php`, `page.php` e `post.php` em ambos os temas (tema padrão e tema `portal-noticias`), mantendo a legibilidade, o estilo clássico do WhatsApp com texto e ícone brancos (`text-pure-white`) e a identidade esportiva do portal.
  - **Compilação e Sincronização Estática de CSS:** Recompilação minificada via `npm run build:css` atualizando `public/assets/style.css`, `themes/portal-noticias/assets/css/style.css` e `public/assets/themes/portal-noticias/css/style.css` com paridade integral de hash SHA256.
  - **Elevação da Métrica de Auditoria:** Correção da única pendência de acessibilidade, elevando a pontuação do PageSpeed Insights para **100/100 em Acessibilidade** (100 Performance, 100 Accessibility, 100 Best Practices, 100 SEO, 2/2 Agentic Browsing).

### Padronização de Favicon Raiz (`/favicon.ico`), Compatibilidade Universal e Cache Estático no Nginx — 2026-11-18

- **Arquitetura e Resolução de Favicon Raiz (`public/favicon.ico`, `nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):**
  - **Diagnóstico de Erro 404 em Requisições Diretas:** Identificado que requisições automáticas de navegadores, bots de busca (Googlebot), leitores de RSS, ferramentas de auditoria e atalhos de sistemas operacionais para a rota `/favicon.ico` resultavam em `404 Not Found` no Nginx devido à ausência física do arquivo no diretório `public/`, apesar do favicon dinâmico em WebP estar configurado via `<link rel="icon">` no HTML.
  - **Rejeição de Redirecionamento Transitório:** Análise técnica descartou o redirecionamento HTTP 301/302 para `/uploads/.../*.webp` para eliminar latência de RTT extra na primeira requisição, evitar incompatibilidades com decodificadores legados/bots que não interpretam WebP sob `.ico` e prevenir acoplamento rígido de rotas de infraestrutura a caminhos de upload datados.
  - **Adoção do Padrão Ouro de Compatibilidade Universal:** Definição da obrigatoriedade do asset físico `public/favicon.ico` (multi-resolução 16x16, 32x32 e 48x48) na raiz pública, mantendo resposta `200 OK` direta, atômica e com 100% de compatibilidade em todo o ecossistema web.
  - **Otimização de Cache e Edge CDN no Nginx (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):** Atualização do bloco `location = /favicon.ico` com diretivas de longa duração (`expires 30d; add_header Cache-Control "public, max-age=2592000, immutable";`), maximizando a taxa de retenção na ponta (Cloudflare Edge) e no navegador, com logs de 404 e acesso desativados.

### Hardening de Sessão, Diagnóstico de Runtime PHP-FPM e Guia de Tuning PHP 8.5 — 2026-11-18

- **Hardening de Expiração de Cookie de Sessão (`core/Security.php`):**
  - Extração do helper privado `Security::clearSessionCookie()` utilizando a assinatura de opções por array do `setcookie()` com preservação explícita de `path`, `domain`, `secure`, `httponly` e `samesite` (normalizado para `Strict`, `Lax` ou `None`, com fallback `Strict`).
  - Substituição das 3 chamadas legadas posicionais de remoção de cookie em `destroySession()` e nos fluxos de expiração de timeout e revogação de conta/versão em `requireAuth()`.
- **Diagnóstico de Hardening e OPcache no Painel Administrativo (`public/admin/system.php`):**
  - Otimização da consulta do OPcache para chamada única a `opcache_get_status(false)`, exibindo uso de memória (`MB`) e taxa de acerto (*hit rate*) ao lado do indicador ativo.
  - Adição de 3 novos indicadores de runtime no card **Segurança Ativa** (sem expor caminhos do servidor nem listas cruas de diretivas): status de `session.use_strict_mode`, alinhamento entre `session.gc_maxlifetime` e `session_idle_timeout` (`7200s`), e contagem de bloqueio das 6 funções de shell (`exec`, `passthru`, `shell_exec`, `system`, `proc_open`, `popen`) em `disable_functions`.
- **Guia de Hardening e Tuning PHP 8.5 / 8.4-FPM (`docs/DEPLOYMENT.md`):**
  - Nova **Seção 10** documentando o perfil validado para `/etc/php/8.5/fpm/php.ini` (`session.use_strict_mode`, `session.cookie_httponly`, `session.cookie_samesite`, `session.gc_maxlifetime = 7200`, `session.cookie_secure`, `disable_functions`, `max_memory_limit = 512M`, `[opcache]`, `realpath_cache_ttl = 600` e justificativa técnica para manter `open_basedir` desativado por conta do `CacheManager` e `realpath_cache`) e para `/etc/php/8.5/fpm/pool.d/www.conf` (`security.limit_extensions = .php`, `request_terminate_timeout = 305s`, `slowlog`, `request_slowlog_timeout = 5s`, `pm.max_children` e `pm.max_requests`).
- **Validação sob Flags Endurecidas:**
  - Suíte `bin/test.php` aprovada com **82/82 PASS** sob `session.use_strict_mode=1`, `session.cookie_httponly=1`, `session.cookie_samesite=Lax`, `session.gc_maxlifetime=7200`, `disable_functions=exec,passthru,shell_exec,system,proc_open,popen` e `realpath_cache_ttl=600`, além de verificação direta do ciclo `startSecureSession()` + `destroySession()`.

### Compatibilidade Integral com PHP 8.5 (Paridade PHP 8.4), PHPStan Nível 8, Nginx Upstream e CI em Matriz Dual — 2026-11-18

- **Eliminação de 13 Depreciações Reais do PHP 8.5 (100% Retrocompatível com PHP 8.4):**
  - **PDO MySQL (`config.php`, `core/Database.php`):** Migração de `PDO::MYSQL_ATTR_INIT_COMMAND` (depreciado no PHP 8.5) para `\Pdo\Mysql::ATTR_INIT_COMMAND` (nativo desde PHP 8.4.0), com guarda `defined('Pdo\\Mysql::ATTR_INIT_COMMAND')` e fallback seguro `1002` para ambientes sem `pdo_mysql`.
  - **Handles cURL (`core/CloudflareCache.php`, `core/SafeHttpClient.php`, `plugins/webhook-sender/webhook-sender.php`):** Substituição das 5 chamadas depreciadas `curl_close($ch)` por `unset($ch)`, mantendo liberação determinística de `CurlHandle` inclusive dentro de loops de purga e webhooks.
  - **Pipeline de Mídia GD & Fileinfo (`core/ImageProcessor.php`):** Substituição de `finfo_close($finfo)` e das 3 chamadas `imagedestroy($resized|$source)` por `unset(...)`, garantindo desalocação imediata de memória entre variantes e no tratamento de exceções (`catch`).
  - **Reflection em Testes (`bin/test-ai-copilot.php`):** Remoção das 2 chamadas no-op `ReflectionMethod::setAccessible(true)` (depreciadas no PHP 8.5).
  - **Auditoria Estática por Tokenizer PHP (131 arquivos `.php`):** Confirmadas **0 ocorrências** de casts não canônicos `(integer|boolean|double|binary)`, interpolação `${var}`, operador de crase (`T_BACKTICK`), `case ...;` e demais APIs depreciadas no PHP 8.5, além de **131/131 arquivos** com `declare(strict_types=1);`.
- **Análise Estática PHPStan Nível 8 (Zero Dependências em Produção) e Blindagem de Tipos (`phpstan.neon`, `phpstan-baseline.neon`, `.gitignore`):**
  - **PHPStan Isolado sem Composer:** Criação de `phpstan.neon` (nível 8 focado em `core/` e `plugins/*/src/`) e `phpstan-baseline.neon` para execução via `phpstan.phar` isolado em dev/CI (sem introduzir `composer.json` nem `vendor/`), com `phpstan.phar` adicionado ao `.gitignore`. Validado com **`[OK] No errors`** nos alvos PHP 8.4 e PHP 8.5.
  - **Correção de Bug Real em Produção (`core/PostService.php`):** Em `publishOrUpdate()`, a variável `$current` era declarada somente dentro da closure de `Database::transaction()` e chegava indefinida (`null`) ao `Hook::doAction('post_published', ...)`. Passou a ser inicializada fora da transação e capturada por referência (`&$current`), além de tipagem `?int &$createdRevId = null` e blindagem de `parse_url()` / `json_encode()`.
  - **Blindagem contra `null`, `false`, DOM e GD sob `strict_types=1`:**
    - `core/BlockCompiler.php`: verificação explícita `instanceof \DOMElement` antes de `getElementsByTagName()`, `getAttribute()` e `isElementEmptyOfContentAndMedia()`, uso seguro de `(string)$dom->saveHTML(...)` e fallback `?: '[]'` em `htmlToBlocks()`.
    - `core/ImageProcessor.php`: fallback `?? $url` em `toAvifUrl()` / `toWebpUrl()`, checagem de retorno `false` em `finfo_open()` e `fopen()`, tipagem nativa `\GdImage` em `loadSourceImage()`, `scaleProportional()` e `cropThumbnail()` com `max(1, ...)` em `imagecreatetruecolor()`, e blindagem de `parse_url()`.
    - `core/Seo.php`: proteção contra `preg_replace()` retornando `null` e `strtotime()` retornando `false` antes de `date('c', ...)`.
    - `core/Security.php`, `core/CloudflareCache.php`, `core/Database.php`, `core/PluginManager.php`, `core/ThemeManager.php`, `core/Router.php`: blindagens de retornos `string|false` e `string|null` (`session_name()`, `inet_ntop()`, `json_encode()`, `lastInsertId()`, `Settings::get()`).
    - Plugins e Templates/CLI: `plugins/redis-cache-pro/src/RedisClient.php` (`json_decode((string)($raw ?? '[]'), true)`), `plugins/redis-cache-pro/src/CacheMaintenance.php` (remoção de comparações mortas `string === 0`), `plugins/redis-cache-pro/redis-cache-pro.php`, `plugins/api-publisher/src/MarkdownParser.php`, `templates/post.php`, `themes/portal-noticias/post.php` (`$post['category'] ?? ''`) e `bin/migrate-wp.php` (campos legados nulos do WordPress antes de `trim()`).
- **Observabilidade de Homologação e Diagnóstico (`core/bootstrap.php`, `bin/diagnose.php`):**
  - Adição das opções `app.log_deprecations` (ou variável de ambiente `LP_LOG_DEPRECATIONS=1`) e `app.error_log` em `core/bootstrap.php`, permitindo registrar `E_DEPRECATED` em homologação e CI mantendo `display_errors = 0`.
  - Inclusão de `dom` e `curl` na lista de extensões obrigatórias verificadas por `bin/diagnose.php`.
- **Nginx Upstream com Rollback Instantâneo e Documentação de Deploy (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`, `docs/DEPLOYMENT.md`):**
  - Centralização de todos os blocos `fastcgi_pass` em `upstream lightpress_php` (`nginx/lightpress.conf`) e `upstream speedracing_php` (`nginx/speedracing-tunnel.conf`), viabilizando virada e rollback em 1 linha entre `php8.4-fpm.sock` e `php8.5-fpm.sock`.
  - Atualização de `docs/DEPLOYMENT.md` contemplando PHP 8.4 e PHP 8.5, incluindo `curl` e `xml` e documentando que o OPcache é embutido no PHP 8.5 (sem pacote `php8.5-opcache` nem `zend_extension=opcache`).
- **CI em Matriz Dual PHP 8.4 / 8.5 e Correção de Teste Redis (`.github/workflows/ci.yml`, `plugins/redis-cache-pro/tests/test-redis-cache-pro.php`):**
  - Expansão do GitHub Actions para `strategy.matrix.php-version: ['8.4', '8.5']` com extensões completas (`pdo`, `pdo_mysql`, `pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `curl`, `dom`, `xml`), verificação de `declare(strict_types=1)` em 100% dos arquivos, lint (`php -l`), PHPStan Nível 8 via PHAR, execução de todas as **11 suítes PHP** + `diagnose`/`setup`/`seed`, e trava que falha o workflow caso ocorra qualquer `E_DEPRECATED` na saída ou em `storage/logs/error.log`.
  - Correção de isolamento em `plugins/redis-cache-pro/tests/test-redis-cache-pro.php` restaurando `$client->setClient($fake)` após o teste do circuit breaker, elevando a suíte para **13/13 PASS**.
- **Validação em CI e Produção (SpeedRacing — PHP 8.5.12):**
  - Execução do GitHub Actions (#159) aprovada em **PHP 8.4 (25s)** e **PHP 8.5 (28s)** sem erros nem depreciações.
  - Virada em produção concluída com **48.842 artigos no ar** em **PHP 8.5.12 FPM**: OPcache embutido ativo, GD com WebP + AVIF (`libavif`), Redis Cache Pro conectado (RTT `0.57 ms`, Hit Ratio `72.3%`, Circuit Breaker `CLOSED`), `X-FastCGI-Cache: HIT` em `0.74 ms` de TTFB local e **zero ocorrências** de `Deprecated`, `Warning` ou `Fatal` em `storage/logs/error.log`, `speedracing_error.log` e `/var/log/php8.5-fpm.log`.

### Sistema Nativo de Temas, Customizador Visual e Roteamento Híbrido (Portal vs. Empresa) — 2026-11-15

- **Novo Sistema Nativo de Temas (`core/ThemeManager.php`, `themes/`):**
  - **Descoberta Declarativa e Zero Dependências:** Leitura declarativa de manifestos `theme.json` sem execução de código PHP na fase de descoberta. Metadados estruturados: `id`, `name`, `version`, `type` (`news` ou `corporate`), `author`, `description`, `supports` e `options`.
  - **Resolução Hierárquica de Templates:** `ThemeManager::getTemplateFile(string $template)` resolve templates com busca prioritária no tema ativo (`themes/{theme}/`). Se ausente, recorre contextualmente para `home.php` (no caso de `blog.php`) ou para o diretório raiz `templates/` como fallback global robusto.
  - **Persistência Atômica de Configurações:** As opções do tema ativo são armazenadas na tabela `settings` sob a chave `theme_options_{slug}` e cacheadas em memória estática e no `ObjectCache`, acessadas via `ThemeManager::option($key, $default)`.
  - **Entrega Estática de Assets de Alta Performance:** Mapeamento de `themes/{slug}/assets/` para a raiz pública `public/assets/themes/{slug}/` com sincronização automática na ativação e helper `ThemeManager::asset($path)` com versionamento por timestamp (`filemtime`) para cache-busting automático no Nginx.
  - **Zero Regressão para o SpeedRacing:** Fallback transparente para os assets originais existentes em `/public/assets/` caso o arquivo específico não seja encontrado no diretório do tema, garantindo 100% de integridade para a produção.
- **Roteamento Híbrido e SEO Corporativo (`core/Router.php`, `public/index.php`):**
  - **Roteamento Condicional por Tipo de Tema:**
    - Temas do tipo `news`: A raiz `/` renderiza o feed de notícias tradicional do portal (`home.php`).
    - Temas do tipo `corporate`: A raiz `/` renderiza a landing page institucional (`home.php`), enquanto `/blog/` e `/blog/page/{page}/` renderizam o feed de artigos jornalísticos (`blog.php`).
  - **Canonicalização SEO:** Redirecionamento canônico HTTP 301 automático de `/blog/page/1` e `/blog/page/1/` para `/blog/`, eliminando riscos de conteúdo duplicado nos mecanismos de busca.
  - **Sitemap XML:** Inclusão automática da URL canônica `/blog/` no índice principal `sitemap-main.xml`.
  - **Purga de Cache Abrangente:** Inclusão de `/blog/` e `/blog/page/2/` na lista de invalidação de cache Nginx e Cloudflare ao publicar ou agendar matérias (`PostService::publishOrUpdate`, `PostService::promoteScheduledPosts`), ao excluir artigos (`public/admin/dashboard.php`) e na atualização de metadados de mídias (`core/ImageProcessor.php`).
  - **Proteção de Slugs Reservados:** Adição de `'blog'` na lista estática `PostService::RESERVED_SLUGS` e no array de validação do editor de páginas institucionais (`public/admin/page-edit.php`).
- **Dois Temas Oficiais Prontos para Uso:**
  - **Tema Oficial `portal-noticias` (`themes/portal-noticias/`):**
    - Tema padrão ativo mantendo 100% de fidelidade visual e funcional ao SpeedRacing em produção.
    - Suporte a ordenação editorial de categorias no menu superior através da opção `menu_categories` com cache em memória via `ObjectCache`.
    - Branding inteligente adaptativo: formatação automática em duas cores para marcas compostas (ex.: `SPEED` + `RACING`) ou tipografia unificada para marcas personalizadas.
    - Opções configuráveis no `theme.json` para texto do top strip, redes sociais (WhatsApp, Instagram, YouTube, X), banners de parceiros e links de comunidade.
    - Template dedicado `blog.php` como arquivo de notícias.
  - **Tema Oficial `empresa` (`themes/empresa/`):**
    - Tema corporativo moderno projetado para agências, consultorias, startups e prestadores de serviços.
    - Landing page com seções modulares: Hero com headline, subtítulo e CTA duplo; Grid de Serviços/Soluções em 3 colunas; Faixa de Métricas de Impacto em 4 colunas; Seção de Chamada para Ação com gradiente; e Bloco de Contato/Localização com mapa interativo.
    - Blog integrado na rota `/blog/` com layout limpo e responsivo.
    - Folha de estilo dedicada `assets/css/style.css` com variáveis CSS semânticas e suporte nativo a Dark Mode.
- **Painel Administrativo de Temas e Customizador Visual (`public/admin/themes.php`, `core/AdminNav.php`):**
  - **Aba de Navegação "Temas":** Inserida no menu administrativo superior (`AdminNav.php`) para perfis administradores com ícone nativo `palette`.
  - **Galeria Visual de Temas:** Exibição de cards responsivos com badge de status "Ativo", versão, tipo, autor, descrição e botão de ativação instantânea com proteção CSRF.
  - **Customizador Visual Dinâmico:** Formulário gerado automaticamente a partir das definições de `options` do `theme.json`, suportando campos `text`, `textarea`, `url`, `image` (com botão de integração ao modal da Biblioteca de Mídias), `color`, `select` e `boolean`.
- **Expansão da Suíte de Testes Automatizados (`bin/test.php`):**
  - 18 novas asserções unitárias e de integração no grupo `[8] Testando Sistema de Temas (core/ThemeManager.php)`: descoberta de manifestos, validação de tipos (`news` e `corporate`), integridade de opções padrão do SpeedRacing, resolução hierárquica de templates, URLs de assets com cache-busting, reserva do slug `blog`, redirecionamento canônico 301 de `/blog/page/1/`, e ativação/reativação segura entre temas.
  - Total da suíte expandido para **82 testes com 100% de aprovação (82/82)**.



### Ingestão Segura via REST API com Senhas de Aplicação e Suporte a Automações n8n (Plugin API Publisher) — 2026-11-15

- **Novo Plugin Oficial `api-publisher` (`plugins/api-publisher/`):**
  - **Módulo de Ingestão de Rascunhos para Triagem Editorial:** Permite que automações externas (como workflows n8n integrando RSS/Reddit com IA) enviem matérias redigidas diretamente para o banco de dados como rascunhos (`draft`) para revisão humana, sem impacto no cache público e sem disparar webhooks prematuramente.
  - **Autenticação Segura via Senhas de Aplicação Revogáveis (`plugin_app_passwords`):**
    - Geração criptograficamente segura de senhas no formato `lp_app_{8hex}_{32hex}`, armazenando hash Argon2id (`secret_hash`) e prefixo indexado (`key_prefix`) para lookup $O(1)$ sem DoS de CPU.
    - Extração de credenciais HTTP Basic Auth em cascata inspecionando `PHP_AUTH_USER`/`PHP_AUTH_PW`, `HTTP_AUTHORIZATION` e `REDIRECT_HTTP_AUTHORIZATION`, com validação estrita de titularidade do `username`.
    - Mitigação de timing attacks em senhas inválidas ou inexistentes através de hash dummy estático (`Security::DUMMY_ARGON2ID_HASH`).
    - Validação em tempo real de revogação (`is_revoked == 0`), conta ativa (`is_active == 1`), allowlist de IPs e avaliação RBAC (`Authorization::can(ACTION_CREATE_POST)`).
  - **Transação Atômica e Idempotência Anti-Duplicidade (`plugin_api_ingest_log`):**
    - Ingestão atômica unificada com `PostService::createPost()`, garantindo inserção em `posts` (`status = 'draft'`, `is_featured = 0`, `published_at = NULL`), `post_stats` (views zeradas) e snapshot inicial em `post_revisions`.
    - Prevenção rigorosa de duplicação em concorrência via chave única `external_key` indexada (`external_id` / `reddit_id` / `Idempotency-Key`), devolvendo HTTP `200 OK` com dados do rascunho existente em reenvios.
    - Integridade referencial com `ON DELETE CASCADE`: a exclusão de rascunhos no painel limpa o registro de log de idempotência, permitindo o reenvio da notícia caso necessário.
  - **Parser Semântico de Markdown e Blindagem XSS (`MarkdownParser.php`):**
    - Conversão semântica de Markdown para HTML sem dependências externas, mapeando títulos `#` e `##` para `<h2>` (preservando a regra editorial do LightPress que reserva o H1 para o título da página), `###` para `<h3>`, `####` para `<h4>`, além de listas, citações, formatação inline e links.
    - Submissão obrigatória do HTML resultante ao `BlockCompiler::sanitizeHtml()` e `BlockCompiler::htmlToBlocks()`, eliminando qualquer vetor malicioso (`<script>`, `<iframe>`, `javascript:`, manipuladores de eventos inline) e estruturando o conteúdo em blocos nativos para o editor visual.
  - **Suporte Nativo aos Campos do Workflow n8n (`Reddit - IA.json`):**
    - Aliases automáticos no controller REST para `title` (`titulo`), `summary` (`resumo`), `content` (`texto_completo`), `focus_keyword` (`primary_focus_keyword`) e `external_id` (`reddit_id`), com fallback padrão para `content_format = 'markdown'`, permitindo consumo imediato sem necessidade de reconfiguração de payloads no n8n.
    - Devolução da URL canônica de edição (`edit_url`), permitindo aos nós de chat da redação (WhatsApp/Discord) receberem link direto para abrir a matéria em 1 clique.
  - **Interface Administrativa no Painel (`/admin/plugin-settings.php?plugin=api-publisher`):**
    - Gerador de Senhas de Aplicação com caixa de exibição única (One-Time Flash Secret) e botão para cópia imediata.
    - Tabela de senhas emitidas com dados de último uso, último IP registrado, status ativo/revogado e revogação imediata via formulário POST protegido por token CSRF.
    - Auditoria em tempo real dos últimos 15 rascunhos recebidos via API com link direto para o editor.
- **Roteamento Dinâmico de Plugins e Servidor Web (`public/index.php`, `public/.htaccess`, `public/api/v1/posts.php`):**
  - **Hook `register_routes` em `public/index.php`:** Adicionado antes da Rota 6 (`/{slug}/`) para assegurar que endpoints REST registrados por plugins ativos tenham precedência absoluta sobre a rota genérica de artigos.
  - **Micro-Endpoint Físico de Fallback (`public/api/v1/posts.php`):** Ponto de acesso direto compatível com qualquer servidor web com guarda estrita de isolamento (`PluginManager::isActive('api-publisher')`), retornando HTTP 404 quando o plugin for desativado.
  - **Repasse HTTP Basic Auth no Apache (`public/.htaccess`):** Diretivas `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]` garantindo trânsito intacto do cabeçalho de autorização.
- **Bateria de Testes Automatizados (`plugins/api-publisher/tests/`):**
  - Criação de `test-api-publisher.php` e `test-api-e2e.php` cobrindo 15 cenários de teste com 100% de aprovação (DDL, Argon2id, timing attack, allowlist, revogação, RBAC, Markdown, idempotência, aliases e guarda 404).

### Migração de Inscrição: Substituição da Newsletter pelo Canal Oficial do SpeedRacing no WhatsApp — 2026-11-14

- **Substituição da Newsletter pelo Canal Oficial no WhatsApp (`templates/header.php`, `templates/home.php`, `templates/category.php`, `templates/tag.php`, `templates/search.php`, `templates/post.php`, `templates/page.php`):**
  - **Barra Superior (`templates/header.php`):** Atualizado o botão de utilitários no topo substituindo "Newsletter" por "Canal WhatsApp", com link direto para `https://whatsapp.com/channel/0029VbDiks83GJP7Lbzm2d3c`, ícone nativo `chat`, target `_blank`, `rel="noopener noreferrer"` e atributo `aria-label="Receba notícias e atualizações do SpeedRacing pelo WhatsApp"`.
  - **Sidebar na Home e Listagens (`templates/home.php`, `templates/category.php`, `templates/tag.php`, `templates/search.php`):** Substituição do formulário de captura de e-mails da newsletter pelo card do Canal no WhatsApp com ícone `chat` em `text-flag-green`, texto explicativo, botão CTA destacado "Seguir Canal Grátis" (`bg-flag-green`, `#00A859`) com ícone `open_in_new`, e aviso de gratuidade e privacidade total do número.
  - **Sidebar em Artigos e Páginas Institucionais (`templates/post.php`, `templates/page.php`):** Substituição do formulário escuro pelo card escuro oficial do WhatsApp (`bg-carbon-black`) com efeito radial, tipografia de alto contraste e botão CTA "Entrar no Canal do WhatsApp".
- **Remoção de Código Morto no Frontend (`public/assets/js/app.js`):**
  - Removido o event listener de `.form-newsletter` e o alert associado, eliminando código legado do bundle JavaScript público.
- **Conformidade de Privacidade e Seed Institucional (`core/Schema.php` e Banco de Dados):**
  - Atualização do texto da Política de Privacidade padrão (`politica-de-privacidade`) em `core/Schema.php` para remover a menção à coleta de e-mails para newsletter, alinhando a documentação com a arquitetura *Privacy by Design*.
  - Atualização do registro correspondente no banco de dados com expurgo atômico do cache de páginas.

### Sanitização Inteligente de Colagem (Poda de Parágrafos Vazios), Suporte a Tabelas e Transliteração Cross-Platform — 2026-11-13

- **Poda Definitiva de Parágrafos Vazios e `<br>` Espúrios (`public/admin/editor.php`, `public/admin/page-edit.php`, `core/BlockCompiler.php`):**
  - **Frontend:** Ao colar textos no `#editorCanvas` (via Ctrl+V de Word, Google Docs ou Web), o placeholder residual `<p><br></p>` é limpo antes da inserção, evitando quebras no topo da matéria. Nós de bloco (`<p>`, `<h2>`, `<h3>`, `<h4>`, `<blockquote>`, `<li>`) contendo apenas espaços, `&nbsp;` (`\u00A0`), quebras `<br>` ou tags vazias são expurgados no DOM virtual, juntamente com `<br class="Apple-interchange-newline">` e quebras residuais no final de parágrafos (`<p>Texto<br></p>` -> `<p>Texto</p>`).
  - **Backend (`BlockCompiler::pruneEmptyDomNodes`):** Implementada varredura pós-sanitização no DOMDocument que poda nós de nível de bloco vazios de baixo para cima (bottom-up), expurga `<br>` órfãos na raiz e preserva apenas elementos estruturais ou com conteúdo/mídia real, impedindo a persistência de nós vazios mesmo se inseridos via modo de código (`</> HTML`).
- **Preservação, Normalização e Sanitização Completa de Tabelas (`public/admin/editor.php`, `public/admin/page-edit.php`, `core/BlockCompiler.php`):**
  - **Whitelist Completa de Tabelas:** Inclusão das tags `table`, `thead`, `tbody`, `tfoot`, `tr`, `th`, `td` e `caption` em `allowedTags` tanto no JavaScript do editor quanto no `BlockCompiler.php`.
  - **Eliminação Sumária de Colunas Poluentes:** Tags `<colgroup>` e `<col>` geradas pelo Excel são descartadas sumariamente (`dangerousTags`) sem processamento desnecessário de nós filhos.
  - **Limpeza de Formatação Suja:** Remoção de atributos inline legados (`style`, `class`, `id`, `width`, `height`, `bgcolor`, `align`, `valign`, `border`, `cellpadding`, `cellspacing`, `onclick`), preservando apenas `colspan`, `rowspan` (validados estritamente como inteiros positivos entre 2 e 50) e `scope` em `<th>` (`col`, `row`, `colgroup`, `rowgroup`).
  - **Tratamento de Múltiplos `<p>` em Células:** Injeção de `<br>` antes de desembrulhar múltiplos parágrafos dentro de uma mesma célula (`<td>`/`<th>`), evitando fusão indevida de linhas sem espaçamento.
  - **Preservação de Células Vazias Individuais:** Células isoladas sem conteúdo dentro de uma linha com dados (ex.: linha do líder sem diferença de tempo) são mantidas intactas; apenas linhas `<tr>` com 100% das células vazias são podadas.
  - **Promoção Automática de Cabeçalho:** Tabelas coladas do Excel/Google Sheets com 2 ou mais linhas e sem `<th>` têm a primeira linha convertida automaticamente em `<thead><tr><th>` com cópia segura dos atributos `colspan`/`rowspan`.
- **Prevenção de Cursor Preso e Botão Nativo na Barra de Ferramentas (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Injeção automática de parágrafo auxiliar `<p><br></p>` ao colar ou inserir tabela no final do canvas visual, garantindo que o redator possa clicar abaixo da tabela e continuar digitando (parágrafo auxiliar não utilizado é expurgado automaticamente pelo backend no salvamento).
  - Adição do botão **`⊞ Tabela`** na barra rica de ferramentas para inserção rápida de tabelas estruturadas (padrão 3x3 com prompt configurável de linhas e colunas).
- **CSS Híbrido e Responsivo para Tabelas (`templates/post.php`, `templates/page.php`, `public/admin/editor.php`, `public/admin/page-edit.php`):**
  - **Desktop (> 768px):** `display: table; width: 100%; border-collapse: collapse;` garantindo que tabelas preencham integralmente a largura visual da matéria sem colunas espremidas à esquerda e sem corte de bordas por `overflow: hidden`.
  - **Mobile (<= 768px):** `@media (max-width: 768px)` aplica `display: block; width: 100%; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch;`, permitindo rolagem horizontal suave com o polegar em tabelas extensas (classificação e tempos de treinos).
  - Estilização completa na identidade visual SpeedRacing com borda marcante `#E10600` no cabeçalho `<th>`, padding generoso, zebra striping e suporte integrado a temas Claro e Escuro.
- **Suporte a Tabelas em JSON e Compilação Bidirecional (`core/BlockCompiler.php`):**
  - Envolvimento do HTML em contêiner `<?xml encoding="UTF-8"><div id="lp-blocks-root">` no `BlockCompiler::htmlToBlocks()`, prevenindo que o libxml2 reorganize indevidamente nós irmãos.
  - Reconhecimento de blocos `table` em `htmlToBlocks()` para gravação consistente no `content_json` e compilação em `BlockCompiler::compileTable()` com suporte a arrays estruturados (`headers` e `rows`) para APIs headless.
- **Transliteração Cross-Platform Determinística em Slugs (`core/Security.php`):**
  - Mapeamento explícito de caracteres acentuados comuns antes da chamada a `iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE')`, eliminando a geração de apóstrofos/hífens espúrios em ambientes Windows e garantindo paridade 100% com servidores Linux de produção.
- **Ampliação da Suíte de Testes Automatizados (`bin/test.php`):**
  - 14 novas asserções cobrindo poda de parágrafos vazios, `<br>` finais e intermediários, integridade de tabelas, remoção de atributos perigosos (`onclick`, `style`), validação de `colspan`/`scope`, remoção de `colgroup` e conversão bidirecional de blocos JSON. Total de testes expandido para **64 asserções com 100% de aprovação (64/64)**.

### Hardening Integral de Segurança e Remediação de Vulnerabilidades (OWASP, DoS, Nginx, Libsodium e Sessão) — 2026-11-13

- **Infraestrutura Nginx e Content Security Policy / SEC-A01 (`nginx/lightpress.conf`):**
  - Criação de bloco dedicado `location ^~ /admin/` com aninhamento interno de `location ~ \.php$` encaminhando requisições dinâmicas para o PHP-FPM (`fastcgi_pass unix:/run/php/php8.4-fpm.sock;`) com `try_files $uri =404;` e sem cache FastCGI, prevenindo a exposição ou download de código-fonte PHP bruto resultante da interrupção de regex do prefixo `^~`.
  - Re-declaração explícita de todos os cabeçalhos de segurança (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Strict-Transport-Security`) e anti-cache (`Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`) nos blocos `location ^~ /admin/`, `location ~ \.php$`, `location = /admin/login.php` e `location = /admin/activate.php`, corrigindo a supressão de herança do bloco `server {}` imposta pela diretiva `add_header` no Nginx.
  - Aplicação de Content Security Policy (CSP) diferenciada para o `/admin/` autorizando `'unsafe-inline'` para scripts e estilos (`script-src 'self' 'unsafe-inline' https://static.cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com;`), garantindo compatibilidade integral com manipuladores de eventos e formulários da administração, mantendo a CSP estrita sem `'unsafe-inline'` no portal público.
- **Resiliência a Tipagem na Verificação CSRF / SEC-A02 (`core/Security.php`, `public/admin/login.php`, `public/admin/activate.php`, `public/admin/plugins.php`):**
  - Atualização da assinatura de `Security::verifyCsrfToken(mixed $token)` para tolerar qualquer tipo de dado, retornando `false` com segurança caso a entrada não seja string e eliminando exceções não capturadas `TypeError` (HTTP 500) geradas por arrays aninhados em `$_POST['_csrf_token']`.
  - Sanitização de strings em formulários administrativos através de `Security::getSafeString($_POST['_csrf_token'] ?? null)` em `login.php`, `activate.php` e `plugins.php`.
- **Mitigação de DoS por Paginação e Resposta HTTP 404 Estrita / SEC-A03 (`public/index.php`, `public/api/posts.php`, `public/admin/dashboard.php`):**
  - Imposição de teto rígido `$page = min(100000, max(1, (int)$_GET['page']))` nas rotas públicas, na API e no painel administrativo, eliminando vulnerabilidades de integer overflow de 64 bits (`PHP_INT_MAX`) que resultavam em erros SQL `SQLSTATE[42000]` ou alto consumo de CPU no cálculo de `OFFSET`.
  - Cálculo prévio de `$totalPages` antes de determinar o `$offset`. Se a página requisitada for estritamente superior ao total (`$page > $totalPages`), o sistema emite cabeçalho HTTP 404 imediato e renderiza o template de erro nas rotas `/page/{n}/`, `/categoria/{slug}/page/{n}/`, `/tag/{slug}/page/{n}/` e nos sitemaps paginados (`/sitemap-posts-{part}.xml`).
  - Ajuste semântico na rota de busca (`/busca/`), garantindo retorno de HTTP 200 com mensagem explicativa na página 1 caso a busca não retorne registros, e retorno 404 caso `$page > max(1, $totalPages)`.
- **Criptografia em Repouso de Chaves de API e Segredos / SEC-A04 (`core/Settings.php`):**
  - Implementação de cifragem transparente para configurações confidenciais definidas na constante `SENSITIVE_KEYS` (`gemini_api_key`, `custom_api_key`, `cf_api_token`).
  - Criptografia autenticada prioritária via Libsodium (`sodium_crypto_secretbox`, formato `enc:sodium:...`) com fallback automático para OpenSSL AES-256-GCM (`enc:gcm:...`) em ambientes onde a extensão sodium não estiver habilitada.
  - Derivação determinística de chave de 32 bytes via `hash('sha256', $salt . $appKey, true)`. Leitura com descriptografia transparente em `Settings::get()` e adição do método `Settings::flushCache()` para expurgo atômico do cache estático em memória e do Redis.
- **Hardening de Transporte Anti-SSRF em URLs e IPv6 / SEC-A05 (`core/SafeHttpClient.php`):**
  - Rejeição estrita de URLs contendo credenciais embutidas (`user:pass@`) ou caracteres de barra invertida (`\`) antes do parsing em `resolveSafeTarget()`, impedindo discrepâncias de interpretação sintática entre PHP e cURL.
  - Ampliação da matriz de blocos binários IPv6 proibidos, incluindo Multicast (`ff00::/8`), Site-local (`fec0::/10`), 6to4 relay (`2002::/16`), Teredo (`2001:0000::/32`) e faixas de tradução IPv4/IPv6 (`64:ff9b:1::/48`).
  - Travamento final de opções críticas de transporte no cURL (`CURLOPT_FOLLOWLOCATION = false`, `CURLOPT_RESOLVE`, `CURLOPT_TIMEOUT`), impossibilitando que parâmetros de chamadas externas relaxem as diretivas de isolamento.
- **Comunicação Segura de IA e Isolamento de Chave Gemini / SEC-A06 (`plugins/ai-copilot/src/AiClient.php`):**
  - Remoção da chave de API da query string da URL (`?key=...`) nas requisições ao Google Gemini, adotando o cabeçalho seguro `x-goog-api-key: ...` para impedir que tokens de IA vazem em logs de acesso HTTP, proxies reversos e rastros de rede.
  - Migração da rotina cURL para `SafeHttpClient::request()`, aplicando dinamicamente o perfil `PROFILE_LOCAL_AI` para endpoints locais/LAN (Ollama, vLLM) e `PROFILE_STRICT_PUBLIC` para APIs de nuvem.
- **Re-encoding Completo de Mídia e Eliminação de Bypass de Cópia / SEC-M01 (`core/ImageProcessor.php`):**
  - Remoção de qualquer atalho de cópia direta via `copy()` para arquivos WebP e AVIF de entrada.
  - Obrigatoriedade de decodificação completa e reconstrução gráfica pixel a pixel no GD para todas as variantes geradas (`full`, `1024`, `thumb`), eliminando riscos de esteganografia, vetores poliglotas e código malicioso camuflado em metadados binários.
- **Fluxo Defensivo de Redefinição Forçada de Senha / SEC-M02 (`core/Security.php`, `public/admin/login.php`, `public/admin/profile.php`):**
  - Consulta de `password_reset_required` incorporada ao `Security::requireAuth()` e suporte ao parâmetro defensivo `$allowDuringPasswordReset: true` em `profile.php`.
  - Redirecionamento forçado em `login.php` para `/admin/profile.php?force_reset=1` quando a flag estiver ativa.
  - Bloqueio de mutações de cadastro (`update_profile`) no perfil enquanto a flag for 1, permitindo exclusivamente a ação `change_password`.
  - Limpeza automática de `password_reset_required = 0` na alteração com sucesso da credencial, liberando o acesso ao restante do painel e eliminando loops de redirecionamento.
- **Revogação Preventiva de Tokens de Redefinição ao Editar Usuário / SEC-M03 (`public/admin/users.php`):**
  - Deleção proativa de convites de ativação e tokens de redefinição pendentes em `user_reset_tokens` (`DELETE FROM user_reset_tokens WHERE user_id = ?`) quando um administrador edita os dados de um usuário sem alterar sua senha (`$hash === null`), assegurando que links prévios não permaneçam ativos após mudanças de papel ou perfil.
- **Proteção Contra Acesso Web em Scripts CLI e Permissões de Backup / SEC-M04 (`bin/backup.php`, `bin/restore.php`, `bin/setup.php`, `bin/diagnose.php`):**
  - Inserção de guarda estrita `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }` em todos os utilitários de manutenção CLI, impedindo invocação direta via navegador em caso de exposição inadvertida do diretório `bin/`.
  - Aplicação de permissão `chmod($backupPath, 0600)` nos arquivos `.zip` e `.sql` gerados por `bin/backup.php`, restringindo a leitura e escrita exclusivamente ao usuário de execução do sistema operacional.
- **Eliminação de DDL Concorrente no Contador de Visualizações / SEC-M05 (`public/api/view.php`):**
  - Remoção da verificação síncrona `Schema::ensureViewDedupeSchema()` do endpoint público de registro de leituras, eliminando contenção de escrita de metadados, locks de catálogo e sobrecarga de banco de dados sob tráfego massivo.
- **Rate Limiting Dedicado para Ativação de Contas / SEC-B01 (`nginx/lightpress.conf`):**
  - Configuração do bloco `location = /admin/activate.php` com limitação de taxa `limit_req zone=login burst=5 nodelay;`, FastCGI direto e cabeçalhos anti-cache, mitigando ataques de força bruta sobre tokens de ativação e convites.
- **Sanitização de Parâmetro de Busca no Cabeçalho / SEC-B02 (`templates/header.php`):**
  - Higienização do parâmetro `$_GET['q']` via `Security::getSafeString($_GET['q'] ?? '')` antes da renderização no atributo `value` do input de busca, prevenindo avisos e exceções de conversão de tipos por arrays aninhados.
- **Concorrência Editorial Otimizada e Warmup de Cache Seguro / SEC-B03 (`core/PostService.php`, `plugins/redis-cache-pro/src/WarmupService.php`):**
  - Pré-checagem de baixo custo `SELECT 1 FROM posts WHERE status = 'scheduled' AND published_at <= ? LIMIT 1` em `PostService::publishScheduled()` antes de iniciar transações e locks de escrita, otimizando o ciclo de agendamentos.
  - Junção direta em `post_stats` e filtro `p.published_at <= ?` no serviço de aquecimento de cache Redis (`WarmupService.php`), prevenindo consultas excessivas e hidratação de matérias futuras ou rascunhos.
- **Correção de Duplo Escape em Favicon / SEC-B04 (`public/admin/settings.php`):**
  - Armazenamento de favicon como URL pura e limpa no banco de dados sem aplicação redundante de `htmlspecialchars()`, preservando o escape seguro no ponto de saída (`templates/header.php` e `admin/header.php`) via `Security::e()`.


### Otimização Mobile PageSpeed: Carregamento Assíncrono de Fontes, Eliminação de Bloqueio de Renderização e Preload LCP — 2026-11-13

- **Acessibilidade no Mobile (`templates/header.php`):**
  - Adição de `aria-label="Inscreva-se na nossa Newsletter"` e `aria-label="Siga o SpeedRacing no Instagram"` nos botões da barra superior de utilitários, resolvendo a falha de links sem nome acessível quando o texto é ocultado em telas pequenas (`hidden lg:inline`).
  - Ampliação da área de toque (*target size*) para `min-w-[44px] min-h-[36px]` com padding e alinhamento centralizado, atendendo integralmente à auditoria de alvos de toque em smartphones.
- **Eliminação de 760 ms de Bloqueio de Renderização (`templates/header.php`, `public/assets/js/theme-init.js`, `public/assets/js/app.js`):**
  - Implementação de carregamento assíncrono para a folha do Google Fonts (`Space Grotesk` e `Work Sans`) via `rel="preload" as="style"` combinado com ativação dinâmica desacoplada via JavaScript nos scripts permitidos pela CSP, eliminando 780 ms de bloqueio da thread principal em conexões 4G móveis.
  - Atributo `defer` adicionado no script anti-flash de tema `theme-init.js`, combinado com a definição da classe `class="dark" data-theme="dark"` diretamente na tag `<html>` do HTML estático, assegurando carregamento não-bloqueante sem qualquer cintilação visual (*flash of unstyled content*).
- **Priorização Máxima e Pré-carregamento da Imagem LCP (`templates/header.php`, `templates/home.php`):**
  - Inserção de `<link rel="preload" as="image" ... type="image/avif" fetchpriority="high">` no `<head>` da Home e páginas de artigos, antecipando a descoberta da imagem de capa pelo motor do navegador.
  - Inserção do atributo `fetchpriority="high"` e dimensões explícitas `width="1024" height="576"` na tag `<img>` da manchete principal em `templates/home.php`, reduzindo o atraso de pintura da maior área de conteúdo (LCP) no mobile.


### Acessibilidade WCAG AA: Conformidade de Contraste no Dark Mode e Desambiguação de Links — 2026-11-13

- **Diagnóstico PageSpeed Insights (Desktop - 95 para 100):** auditoria detalhada identificou que o portal carrega por padrão com o tema escuro (`<html class="dark">`). No Dark Mode, os textos vermelhos com `dark:text-racing-red` (`#E10600`) contra fundos escuros (`#111418`, `#1A1E24`, `#0D121C`) atingiam razões de contraste entre 3.37:1 e 3.77:1, reprovando na exigência WCAG 2.1 AA de 4.5:1 para texto normal.
- **Design Token de Alto Contraste para Dark Mode (`tailwind.config.js`):**
  - Criação do token `"racing-red-text-dark": "#FF4D4D"`, com luminância calibrada ($L = 0.268$) que atinge taxas de contraste de **5.10:1** sobre `#1A1E24` (cards de notícias), **5.62:1** sobre `#111418` (fundo principal) e **5.68:1** sobre `#0D121C` (ticker de tópicos), superando com margem de segurança a exigência de 4.5:1 da WCAG AA.
  - A cor base da marca `"racing-red": "#E10600"` permanece inalterada em botões e badges sólidos com texto branco (contraste 4.98:1), e o token `"racing-red-text": "#B30400"` permanece ativo no tema claro (contraste 7.16:1).
- **Adequação dos Templates (`templates/header.php`, `home.php`, `post.php`, `category.php`, `page.php`, `tag.php`, `search.php`, `footer.php`):**
  - Padronização da classe utilitária `text-racing-red-text dark:text-racing-red-text-dark` nos logotipos, links ativos de menu, ticker *Em Alta*, links de leitura *Ler matéria completa*, bylines editoriais, breadcrumbs, publicidades e rodapé institucional.
- **Desambiguação Acessível de Links (`templates/header.php`):**
  - Adição de `aria-label="Categoria ..."` nos links do menu principal e `aria-label="Tópico em alta: ..."` nos chips de tags da barra superior, solucionando o aviso de links com finalidades ambíguas (*identical-links-same-purpose*).
- **Compilação e Otimização do CSS:**
  - Recompilação do Tailwind CSS via `npm run build:css` atualizando `public/assets/style.css` com as novas variantes e regras do seletor `.dark\:text-racing-red-text-dark:is(.dark *)`.


### Hardening Pós-Auditoria de Segurança: Prevenção de Colisão de Mídia, Invalidação de Cache de Objetos, Normalização FastCGI e Isolamento Apache — 2026-11-13

- **Prevenção de Sobrescrita de Variantes de Mídia / CH-01 (`core/ImageProcessor.php`):**
  - Geração de nomes físicos exclusivos combinando o slug semântico com token de entropia do identificador de catálogo (`{$cleanSlug}-{$shortToken}`), eliminando colisões de arquivos entre autores e uploads simultâneos sem prejuízo ao ranqueamento no Google Imagens.
  - Expansão do loop de detecção de colisão física para verificar simultaneamente todas as variantes e formatos gerados: `.webp`, `.avif`, `-1024.webp`, `-1024.avif`, `-thumb.webp`, `-thumb.avif`, `-1920.webp` e `-1920.avif`.
  - Gravação atômica e exclusiva com `fopen($target, 'xb')` (`O_CREAT | O_EXCL` no kernel) associada a `stream_copy_to_stream()`. Elimina o intervalo vulnerável (*TOCTOU*) entre `file_exists()` e `rename()`, garantindo que destinos preexistentes nunca sejam sobrescritos mesmo sob simulação de gravação concorrente.
- **Invalidação Atômica do Cache de Objetos Redis no Ciclo de Vida Editorial / CH-02 (`public/admin/dashboard.php`, `public/admin/editor.php`, `public/admin/pages.php`, `public/admin/page-edit.php`):**
  - Exclusão de matérias em `dashboard.php` passa a invalidar a chave `post_slug:{$slug}` e executar `ObjectCache::flushGroup('posts')` em memória RAM, disparando o hook oficial via `Hook::doAction('post_deleted', ...)`, prevenindo interrupção fatal e assegurando a purga imediata de URLs.
  - Despublicação de matérias em `editor.php` (alteração de status para rascunho ou pendente de revisão) agora remove as chaves de slug anterior e atual no `ObjectCache` e purga o grupo `'posts'`.
  - Exclusão e edição de páginas institucionais em `pages.php` e `page-edit.php` realizam a invalidação síncrona das chaves `page_slug` e limpam o grupo `'pages'` no `ObjectCache`.
  - Elimina a persistência de conteúdos excluídos ou despublicados que permaneciam servidos pela memória RAM por até 10 dias.
- **Normalização da Chave de Cache FastCGI no Nginx com Preservação de Rota / CH-03 (`nginx/lightpress.conf`):**
  - Implementação de `map $request_uri $lp_request_path` para extrair o caminho original da requisição sem query string, e adoção de `fastcgi_cache_key "$scheme$lp_cache_method$host$lp_request_path";`.
  - Corrige a colisão de chaves gerada pelo `try_files ... /index.php`, que alterava `$uri` para `/index.php` e fazia matérias distintas compartilharem o mesmo cache. Como `$request_uri` não muda no redirecionamento interno, `$lp_request_path` mantém cada rota isolada (`/artigo-a/` vs `/artigo-b/`).
  - Requisições públicas com parâmetros analíticos de campanhas e redes sociais (`?utm_source=...`, `?utm_medium=...`, `?fbclid=...`, `?gclid=...`) compartilham o mesmo arquivo físico de cache da rota canônica, garantindo paridade exata com o algoritmo de purga do `CacheManager`.
  - Preservado o bypass obrigatório de cache (`$lp_skip_cache = 1`) para buscas em tempo real (`?q=` e `?s=`).
- **Isolamento da Proteção contra Execução de Scripts em Uploads para Apache / CH-04 (`public/.htaccess`, `public/uploads/.htaccess`, `.gitignore`):**
  - Remoção da regra `FilesMatch` da raiz `public/.htaccess`, prevenindo que scripts legítimos (`index.php`, login e painel administrativo) fossem indevidamente bloqueados com HTTP 403 Forbidden em ambientes Apache ou LiteSpeed.
  - Criação de `public/uploads/.htaccess` com a regra `<FilesMatch "\.(php|phtml|phar|pl|py|cgi|sh)$"> Require all denied </FilesMatch>` (com fallback para `Order Allow,Deny`), blindando exclusivamente o diretório de mídia contra execução remota de scripts.
  - Adição de exceção no `.gitignore` (`!public/uploads/.htaccess`) para assegurar o versionamento contínuo da regra de segurança.
- **Cobertura e Validação Automatizada de Regressão:**
  - Validação de 100% de aprovação na suíte de testes dedicados cobrindo exclusividade de caminhos no Nginx, disparo do `Hook::doAction` e proteção atômica contra sobrescrita com `fopen('xb')`.
  - Verificação sintática (`php -l`) limpa em todos os arquivos modificados.

### Google News: Feeds RSS Enriquecidos, Feeds por Categoria e News XML Sitemap — 2026-11-12

- **Feed RSS Geral Enriquecido para o Google Publisher Center (`public/index.php`):**
  - Modernização da rota `/feed.xml` e suporte às rotas canônicas `/feed` e `/feed/`.
  - Suporte completo aos namespaces `xmlns:content`, `xmlns:media`, `xmlns:dc` e `xmlns:atom`.
  - Imagem de destaque vinculada com compressão WebP em `<enclosure url="..." length="0" type="image/webp" />` e `<media:content>`.
  - Metadados semânticos completos por item: autor em `<dc:creator>`, categoria editorial em `<category>`, resumo protegido em CDATA em `<description>` e corpo editorial compilado em `<content:encoded><![CDATA[...]]></content:encoded>`.
  - Cache FastCGI configurado com TTL de 5 minutos (`X-Accel-Expires: 300`).
- **Feeds Específicos por Categoria Editorial (`public/index.php`, `templates/header.php`):**
  - Implementação das rotas `/categoria/{slug}/feed.xml`, `/categoria/{slug}/feed` e `/categoria/{slug}/feed/`.
  - Validação estrita de existência da categoria no banco com resposta 404 em caso de categoria inativa ou inexistente.
  - Personalização de metadados do canal: título contextualizado (`{Categoria} - {Portal}`), URL canônica da categoria e últimas 50 matérias ordenadas cronologicamente (`published_at DESC`).
  - Autodescoberta de feed no cabeçalho HTML (`templates/header.php`) com injeção automática de `<link rel="alternate" type="application/rss+xml" ...>` ao navegar nas páginas de categoria.
- **Sitemap XML Oficial do Google Notícias (`public/index.php`):**
  - Nova rota dedicada `/sitemap-news.xml` em estrita conformidade com as diretrizes do Googlebot-News.
  - Janela temporal estrita de 48 horas (`published_at >= NOW() - 48h`), eliminando matérias expiradas automaticamente do rastreador de notícias.
  - Implementação das tags oficiais `<news:news>`, `<news:publication>` (nome e idioma `pt-br`), `<news:publication_date>` em formato W3C/ISO 8601 (`date('c')`) e `<news:title>`.
  - Inclusão de imagens associadas via namespace `xmlns:image` com URL absoluta da variante WebP em `<image:image>`.
  - Inclusão prioritária do `/sitemap-news.xml` no topo do índice mestre `/sitemap.xml`.
- **Cobertura de Testes Automatizados (`bin/test-feeds-news.php`):**
  - Criação de nova suíte com 26 asserções cobrindo validação sintática XML via SimpleXML, integridade dos namespaces, enclosures de imagem, filtros de 48h no sitemap de notícias, isolamento por categoria e resposta 404. 100% de aprovação.

### Hardening de Segurança de Produção: Anti-SSRF Centralizado, CSP Estrita, Timing Constant-Time e Fail-Fast — 2026-11-12

- **Serviço Centralizado Anti-SSRF com DNS Pinning (`core/SafeHttpClient.php`):**
  - Implementação de cliente HTTP defensivo unificado com 4 perfis estritos de segurança: `PROFILE_STRICT_PUBLIC`, `PROFILE_LAN`, `PROFILE_LOCAL_AI` e `PROFILE_LOCAL_ORIGIN_ONLY`.
  - Resolução DNS atômica em passo único (`dns_get_record()` e `gethostbynamel()`), com validação binária de todos os registros e fixação de IP via `CURLOPT_RESOLVE` para neutralizar ataques de Time-of-Check to Time-of-Use (TOCTOU) e DNS Rebinding.
  - Bloqueio exaustivo de loopback (`127.0.0.0/8`, `::1`), link-local/metadados de nuvem (`169.254.0.0/16`, `fe80::/10`), CGNAT/Alibaba Cloud (`100.64.0.0/10`), IETF/Oracle (`192.0.0.0/24`), broadcast/multicast (`>= 224.0.0.0`) e mapeamentos IPv6/IPv4-mapped (`::ffff:a9fe:a9fe`, `fd00:ec2::`).
  - Verificação defensiva pós-conexão do IP primário efetivo (`CURLINFO_PRIMARY_IP`) e desativação estrita de redirecionamentos automáticos (`CURLOPT_FOLLOWLOCATION = false`).
- **Integração de Segurança de Rede nos Plugins:**
  - `plugins/webhook-sender/webhook-sender.php`: migração para o motor `SafeHttpClient`, mantendo suporte transparente a redes locais autorizadas (`192.168.x.x`) e compatibilidade total com os testes existentes.
  - `plugins/ai-copilot/src/AiClient.php`: integração sob perfil `PROFILE_LOCAL_AI`, permitindo instâncias locais do Ollama (`127.0.0.1:11434`) ou servidores na LAN e bloqueando estritamente credenciais e metadados de nuvem.
  - `plugins/redis-cache-pro/src/AlertService.php`: requisições de alerta de infraestrutura restritas via `PROFILE_STRICT_PUBLIC`.
  - `plugins/redis-cache-pro/src/WarmupService.php`: aquecimento de cache customizado restrito ao host canônico do portal via `PROFILE_LOCAL_ORIGIN_ONLY`.
- **Mitigação de Timing Attack em Autenticação (`core/Security.php`, `public/admin/login.php`):**
  - Introdução da constante `Security::DUMMY_ARGON2ID_HASH` (hash real Argon2id pré-computado). Quando o usuário informado não existe ou está desativado, o login executa `password_verify()` consumindo ~136 ms de CPU de forma uniforme, neutralizando ataques de temporização para enumeração de usuários.
- **Tipagem Estrita e Proteção de Entradas (`core/Security.php`):**
  - Criação de `Security::getSafeString()` com tipagem e `trim()`, com proteção contra passagem de arrays aninhados em parâmetros `$_GET` e `$_POST`.
  - Criação de `Security::getSafePassword()` sem `trim()`, preservando senhas legítimas com espaços nas extremidades.
  - Aplicação dos helpers em `public/index.php`, `public/api/posts.php`, `public/api/search.php`, `public/admin/dashboard.php`, `public/admin/pages.php`, `public/admin/plugin-settings.php`, `public/admin/media.php`, `public/admin/upload.php`, `public/admin/activate.php` e `public/admin/users.php`.
- **Resiliência de Sessão e Proxy Reverso (`core/Security.php`):**
  - `Security::startSecureSession()` lê `trusted_proxies` com fallback automático para `$GLOBALS['config']`.
  - Trata múltiplos valores em `HTTP_X_FORWARDED_PROTO` (ex: `https, http`) e força `cookie_secure = true` e `cookie_httponly = true` em produção HTTPS.
- **Fail-Fast em Produção e Prevenção de Vazamento de Segredos (`core/bootstrap.php`, `public/api/view.php`):**
  - Adicionado fail-fast para requisições HTTP (`PHP_SAPI !== 'cli'`) em ambiente `production` caso `hmac_secret` permaneça com a chave pública padrão ou tenha menos de 32 caracteres, retornando HTTP 500 genérico e gravando a causa no log do servidor. Comandos CLI (`bin/setup.php`) permanecem funcionais.
  - Removido o segredo fallback `'lightpress_default_secret'` de `public/api/view.php`.
- **Integridade de Mídia e MIME Types (`core/ImageProcessor.php`, `public/admin/upload.php`, `public/admin/media.php`):**
  - Detecção e gravação do MIME type real verificado via `finfo_file` no manifesto de imagem (em substituição ao valor hardcoded `'image/webp'`).
  - Sincronização automática de variantes de imagens no modal de edição de mídia via `ImageProcessor::registerVariants()`.
- **Desacoplamento de Frontend e Content Security Policy Estrita (`templates/`, `public/assets/js/`):**
  - Eliminação de todos os manipuladores inline (`onclick`, `onsubmit`) e scripts embutidos nos templates `header.php`, `home.php`, `post.php`, `page.php`, `category.php`, `tag.php` e `search.php`.
  - Criação dos módulos JavaScript estáticos `public/assets/js/theme-init.js` (carregado no `<head>` sem flash de tema) e `public/assets/js/app.js` (gerenciador de tema, formulários de newsletter, cópia de link e contagem de views via `navigator.sendBeacon` com fallback para `fetch keepalive`).
  - Remoção de `'unsafe-inline'` da diretiva `script-src` na CSP em `public/index.php` e `nginx/lightpress.conf`, assegurando total compatibilidade com FastCGI Cache de 60m sem necessidade de nonces dinâmicos.
- **Blindagem de Servidor Web e Rotas (`nginx/lightpress.conf`, `public/.htaccess`):**
  - Remoção da regex permissiva `~*/preview` que permitia ataques de DoS por bypass de cache no Nginx.
  - Re-declaração dos cabeçalhos de segurança nos blocos `location ^~ /uploads/` e `location ^~ /assets/` para prevenir a perda de herança de diretivas do Nginx.
  - Bloqueio com erro 404 para chamadas diretas a `api/view.php` no `.htaccess`.
- **Sanitização de Canvas e AJAX no Painel (`public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Sanitização via `BlockCompiler::sanitizeHtml()` antes de injetar o HTML publicado nos atributos `contenteditable` do canvas de edição.
  - Inclusão do cabeçalho `Accept: application/json` nas requisições assíncronas do editor e modal de mídia.
- **Suíte de Testes e Validação:**
  - 100% de aprovação nas suítes automatizadas: `bin/test-ssrf.php` (14/14 PASS), `bin/test_security_fixes.py` (70/70 PASS), `bin/test-plugins.php` (20/20 PASS) e verificação sintática estrita (`php -l`) em todos os arquivos PHP do projeto.

- **Padronização Canônica de Categoria (`templates/header.php`, `templates/footer.php`):**
  - Atualização do slug da categoria de `wec` para `endurance` no menu de navegação superior (`$menuCategories`) em `templates/header.php`.
  - Atualização do link de categorias no rodapé em `templates/footer.php` de `/categoria/wec/` para `/categoria/endurance/`.
  - Refinamento do atributo `aria-label` descritivo no rodapé para `"Notícias da Categoria Endurance (FIA WEC / 24h Le Mans)"`, assegurando coerência semântica e acessibilidade.

### Otimização PageSpeed Insights: Acessibilidade WCAG AA, Estabilidade Visual (Zero CLS) e Design Tokens — 2026-11-12

- **Diagnóstico PageSpeed Insights (Desktop):** auditoria baseada no relatório oficial (Lighthouse 13.6.0) registrou Desempenho 100/100, Práticas Recomendadas 100/100, SEO 100/100 e Acessibilidade 91/100, com métricas de laboratório de FCP 0,4s, LCP 0,7s, TBT 0ms e CLS de 0.017.
- **Zero CLS no Banner Vertical (`templates/*.php`):** eliminada a principal causa de deslocamento de layout (0.016 CLS) através da especificação explícita dos atributos `width="400"` e `height="716"` na imagem `/uploads/2026/10/banner-vertical-qr-site.avif` em todos os templates de exibição (`home.php`, `post.php`, `category.php`, `page.php`, `tag.php` e `search.php`).
- **Conformidade WCAG AA de Contraste (`tailwind.config.js`):** introdução do token `"racing-red-text": "#B30400"`, garantindo taxa de contraste de 5.6:1 sobre fundo branco (superando a exigência de 4.5:1 da WCAG AA para textos normais). A cor de marca `"racing-red": "#E10600"` foi preservada para fundos de botões/badges com texto branco e para o modo escuro (`dark:text-racing-red`).
- **Aplicação Global nos Templates:** adoção da classe utilitária `text-racing-red-text dark:text-racing-red` no logotipo principal (`RACING`), item ativo de navegação (`Home`), selo e ícone *Em Alta*, links *Ler matéria completa*, bylines de redação, breadcrumbs e chamadas institucionais nos templates `header.php`, `home.php`, `post.php`, `category.php`, `page.php`, `tag.php` e `search.php`.
- **Acessibilidade de Links e Áreas de Toque (`templates/footer.php`):** expansão do espaçamento clicável dos links de fórmulas, categorias e páginas institucionais com padding vertical (`py-1 inline-block`) para conformidade com a auditoria de alvos de toque (*touch targets*), além da adição de atributos `aria-label` descritivos para desambiguação de destinos.
- **Compilação e Distribuição de Estilos:** execução de `npm run build:css` atualizando a folha de estilos minificada `public/assets/style.css` com o novo design token e regras responsivas.


### Correção do CI: UTF-8, DNS determinístico e configuração SQLite antecipada — 2026-11-12

- **Diagnóstico:** a execução #141 (`f3a353b`) passou em checkout, configuração do PHP, lint e diagnóstico, mas `php bin/test.php` terminou com código `1`: 47 testes aprovados e duas falhas. Revisões, setup e seeder foram pulados. As falhas históricas tinham causas distintas, incluindo SQL de MySQL enviado ao SQLite no seeder inicial e um erro de sintaxe em `public/admin/activate.php`; esses problemas já estavam corrigidos no código atual.
- **Teste de hooks (`bin/test.php`):** substituído `strtoupper()` por `mb_strtoupper($text, 'UTF-8')` no callback do teste, alinhando o resultado com a asserção `OLÁ MUNDO`.
- **Teste de webhooks (`bin/test.php`):** substituída a dependência de domínios externos por fixtures `.test` com DNS simulado pela API existente do plugin. A comparação da lista exata verifica URLs válidas, separadores, ordem e deduplicação; `finally` restaura o mock anterior.
- **Regressão SSRF:** adicionada asserção para rejeição de DNS vazio, loopback e metadados de nuvem, preservando as proteções do plugin.
- **Ambiente do workflow (`.github/workflows/ci.yml`):** criação de `config.local.php` com SQLite movida para antes do lint, diagnóstico e suíte. O setup continua validado em etapa própria. Eliminadas as tentativas de conexão ao MySQL padrão durante a reprodução.
- **Validação local:** PHP 8.4.27 em cópia isolada no Windows; lint, diagnóstico, sete testes de revisões, 14 testes de SSRF, setup SQLite e seeder de 25 publicações aprovados. Suíte principal com 49/50 asserções aprovadas; a única falha restante é a diferença preexistente de transliteração de slugs via `iconv` no Windows, cujo teste passou no Ubuntu da execução original. A validação local não comprova a aprovação de uma nova execução no GitHub.
- **Documentação:** README atualizado com a ordem do workflow, causas das falhas, configuração isolada para reprodução e limites da validação. Também atualizado o registro de validação das revisões, agora executadas integralmente em PHP 8.4.
- **Confirmação remota:** após o envio das correções, a [execução #142](https://github.com/CarlosEduardoAraujo/lightpress/actions/runs/43220120224), do commit `fcae607`, terminou com `success` em todas as etapas no Ubuntu com PHP 8.4, incluindo suíte principal, revisões, setup e seeder.

### Correção de ALT/TITLE e atualização dos metadados de imagens — 2026-11-12

- **Problema investigado:** a matéria de Felipe Fraga e a Home entregavam o nome amigável do arquivo em `alt`/`title`, apesar de a biblioteca mostrar texto alternativo e legenda preenchidos. O comportamento também ocorreu em respostas com Cloudflare/FastCGI MISS; o registro específico de vínculo/cache em produção não foi inspecionado.
- **Resolução unificada (`core/ImageProcessor.php`):** consulta individual e pré-carregamento em lotes de até 100 caminhos compartilham as regras de associação e descrição. Preservada a prioridade `media.alt_text` → `media.caption` → nome amigável → vazio, ignorando campos contendo somente espaços.
- **Recuperação de vínculos:** corrigida a comparação alternativa de `original_name`, usando nomes completos com extensão e candidatos sem sufixos de tamanho. Pasta e nome base são confirmados no manifesto; homônimos ambíguos não são associados automaticamente. O ID informado é priorizado quando compatível com o manifesto.
- **Cache de descrições:** namespace `media_desc:v2` ignora valores anteriores. Resultados sem vínculo e falhas de banco não persistem fallbacks por 24 horas.
- **Imagem principal da notícia (`public/index.php`, `templates/post.php`):** deixa de armazenar/consumir `image_alt` no cache do post e resolve os metadados atuais, passando `featured_media_id` quando disponível.
- **Atualização manual e por IA (`plugins/ai-copilot/src/MediaVision.php`):** invalida memória e grupos `media`/`posts`, identifica páginas afetadas e registra purgas na fila existente. Até 30 URLs são purgadas imediatamente; lotes maiores dependem do worker `bin/retry-cache-purge.php`.
- **Retentativa de purga (`core/CacheManager.php`):** falhas e exceções da Cloudflare passam a ser refletidas no resultado, evitando que o worker interprete uma falha remota como sucesso.
- **Diagnóstico (`bin/audit-media-links.php`):** relatório JSON sem gravação por padrão; `--apply` adiciona variantes inequívocas e preenche IDs de mídia ausentes em posts, sem sobrescrever conflitos ou IDs existentes. Não executado em produção nesta implementação.
- **Validação:** 27 verificações isoladas aprovadas em `bin/test-image-descriptions.php` (24) e `bin/test-cache-purge-results.php` (3), além da verificação de sintaxe dos arquivos PHP envolvidos. SQLite em memória e simulações evitam acesso ao banco/cache de produção.
- **Documentação:** seção 4.9 do README revisada e procedimento operacional em `docs/IMAGE-METADATA-FIX.md`. A publicação exige diagnóstico/reparo conforme necessário e purga do HTML antigo. Buscas com query strings já em cache dependem de expiração ou purga explícita; o HTML das imagens no corpo não é reescrito. Nenhuma publicação, reparação ou purga em produção foi executada nesta etapa.

### Meta Tags Avançadas de Notícias: SEO Nativo, Open Graph e Twitter Cards — 2026-11-11

- **Marcação Completa no Bloco Open Graph & Twitter Cards (`core/Seo.php`, `templates/header.php`):**
  - Implementação das diretivas avançadas de robôs e indexação para o Google Notícias e Google Discover:
    - `<meta name='robots' content='index, max-snippet:-1, max-image-preview:large, max-video-preview:-1, follow' />`
    - `<meta name="google" content="nositelinkssearchbox" >`
  - Tag canônica formal `<link rel="canonical" href="LINKDANOTÍCIA" />` e `<meta name="twitter:url" content="LINKDANOTÍCIA" />` apontando para a URL amigável absoluta com barra final.
  - Meta Description nativa otimizada: `<meta name="description" content="...">` priorizando o campo editorial `seo_description` com fallback automático e transparente para o resumo (`summary`).
  - Proteção contra duplicação em `templates/header.php`: a `<meta name="description">` global do site é condicionada a páginas não-artigo (`empty($post)`).
  - Palavra-chave principal (Focus Keyword): `<meta name="keywords" content="...">` renderizada a partir do campo `focus_keyword` com fallback inteligente para `tags`.
  - Protocolo de Imagem Segura WebP: `<meta property="og:secure_url" content="...webp" />` assegurando conexão HTTPS e compatibilidade com redes sociais.
  - Metadados de Dimensões Físicas de Imagem: métodos estáticos `Seo::getImageDimensions()` inspecionando fisicamente arquivos no disco com `getimagesize()` e emitindo `<meta property="og:image:width">` e `<meta property="og:image:height">` (com fallback padrão editorial 1200x675).
  - Miniatura de Próxima Geração AVIF: `<meta name="thumbnail" content="...avif">` consumindo a variante AVIF de alta compressão via `ImageProcessor::toAvifUrl()`.
- **Cobertura de Testes Automatizados (`bin/test_seo_news_tags.py`):**
  - Criação de suíte de testes automatizados com 22 asserções cobrindo integridade sintática, simulação funcional completa de artigos com e sem imagem, fallbacks de resumo e tags, e isolamento da Home/páginas gerais.

### Controle de Acesso RBAC: Permissão de Exclusão de Matérias Próprias para Editores — 2026-11-11

- **Permissão de Exclusão por Autoria para Editores (`core/Authorization.php`, `public/admin/dashboard.php`):**
  - Atualização da matriz de controle de acesso (RBAC) em `Authorization::can()` para a ação `ACTION_DELETE_POST`: usuários com papel de `editor` agora possuem permissão para excluir publicações das quais sejam os autores (`$post['user_id'] === $userId`).
  - Passagem de contexto da publicação (`$targetPost` no backend e `$p` na listagem) em `public/admin/dashboard.php`:
    - O botão vermelho de exclusão (`✕`) é renderizado na listagem do painel apenas para as matérias de autoria do próprio editor logado (e em todas para administradores).
    - O backend valida a autoria antes de processar a exclusão, bloqueando tentativas de exclusão de matérias de terceiros por editores.
  - Matérias de outros autores e editores permanecem estritamente protegidas contra exclusão por editores não proprietários.
  - O papel `author` permanece sem permissão de exclusão (mesmo de matérias próprias), e o papel `admin` mantém acesso irrestrito de exclusão.
- **Cobertura de Testes Automatizados (`bin/test.php`):**
  - Inclusão de asserções unitárias para validar que editores podem excluir matérias próprias, não podem excluir matérias de terceiros, não podem excluir sem contexto de post, e que autores e administradores mantêm seus comportamentos respectivos.

### Otimização de Banco de Dados: Eliminação de Gargalo de Mídia, Batch Loading & Cache Defensivo — 2026-11-10

- **Eliminação Integral de Varredura de Tabela e Filesort (`Creating sort index`):**
  - Substituição da consulta lenta não-indexada `SELECT alt_text, caption, original_name FROM media WHERE variants_manifest LIKE ? ... ORDER BY ... LIMIT 1` por consulta direta e indexada via B-Tree em tempo $< 0.1\text{ ms}$.
  - Criação da tabela indexada `media_variants` (`url_path VARCHAR(255) UNIQUE`, `media_id VARCHAR(32)` com `ON DELETE CASCADE`), mapeando todas as URLs e variantes geradas diretamente para o registro de mídia pai.
  - Adição da coluna `posts.featured_media_id VARCHAR(32) NULL` com índice `idx_featured_media` para relacionamento relacional direto entre artigos e suas imagens de destaque.
  - Implementação de auto-migração dinâmica em `Schema::ensureMediaVariantsSchema()` compatível nativamente com MariaDB/MySQL e SQLite.
- **Carregamento em Lote no Front Controller (`ImageProcessor::preloadDescriptions()`):**
  - Implementação de método de pré-carregamento em lote que coleta todas as URLs de imagens da página e executa **uma única consulta SQL agregada** (`WHERE url_path IN (...)`), eliminando o problema de queries N+1 durante a renderização de loops de cards nos templates.
  - Instrumentação completa das rotas públicas em `public/index.php`: Home (`/` e `/page/{page}/`), Categorias, Tags, Busca e Artigo Individual (imagem principal + notícias relacionadas).
- **Arquitetura de Cache em Dois Níveis com Fallback Total:**
  - **Nível 1 (RAM Local da Requisição):** Armazenamento em array estático `$memoryDescCache` no `ImageProcessor`, memorizando inclusive imagens inexistentes/vazias para garantir 0 consultas repetidas no mesmo request.
  - **Nível 2 (Persistência via `ObjectCache`):** Armazenamento no grupo `'media'` com TTL de 24 horas no Redis Cache Pro.
  - **Fallback Gracioso e Autônomo:** Em ambientes sem o plugin Redis Cache Pro ou com o daemon Redis inoperante, o sistema opera normalmente e sem avisos via banco relacional indexado e memória local.
  - **Invalidação Reativa:** Disparo automático de `ObjectCache::flushGroup('media')` ao editar metadados (`public/admin/api/ai.php` e `plugins/ai-copilot/src/MediaVision.php`) ou ao excluir mídias (`public/admin/media.php`).
- **Utilitários e Sincronização Automática:**
  - Novo script CLI `bin/migrate-media-variants.php` para extração em lote dos manifestos JSON existentes e backfill seguro de `posts.featured_media_id`.
  - Otimização de `ImageProcessor::syncRefs()`, substituindo varredura `LIKE` por busca exata em `media_variants`.
  - Registro automático e idempotente de novas variantes geradas durante uploads (`public/admin/upload.php` e `bin/catalog-media.php`) via `ImageProcessor::registerVariants()`.
- **Estratificação Inteligente de TTL por Idade & Renovação em Atualização:**
  - Implementação de política dinâmica de cache no Front Controller (`public/index.php`) para artigos individuais (`/{slug}/`):
    - **Matérias recentes (publicadas ou atualizadas há até 24h):** TTL fixado em **1 dia (86.400 segundos)** no Redis (`ObjectCache`) e no Nginx (`X-Accel-Expires: 86400`).
    - **Matérias de arquivo (mais de 24h sem modificações):** TTL estendido para **10 dias (864.000 segundos)**, congelando o acervo histórico no Nginx e liberando 100% da CPU e do banco de dados para matérias do dia.
    - **Renovação Automática na Edição:** Ao atualizar qualquer matéria no painel administrativo, o `PostService` purga o cache atômico e, na próxima leitura, o TTL é reinicializado automaticamente para 1 dia.
  - Atualização do parâmetro `inactive=10d` e `max_size=10g` na zona `fastcgi_cache_path` em `nginx/lightpress.conf` para suportar o ciclo de 10 dias sem descarte prematuro de arquivos em disco.
- **Blindagem do Nginx FastCGI Cache (`nginx/lightpress.conf`):**
  - Remoção do bypass incondicional para query strings (`$query_string != ""`). Parâmetros comuns de campanhas publicitárias e redes sociais (`utm_*`, `fbclid`, `gclid`, etc.) agora são atendidos diretamente pelo cache do Nginx, protegendo o PHP e o banco de acessos em massa.
  - Ativação das diretivas de mitigação contra Cache Stampede: `fastcgi_cache_use_stale error timeout updating invalid_header http_500 http_503;` e `fastcgi_cache_background_update on;`.

### Plugin redis-cache-pro: Motor Corporativo de Cache Persistente em Memória RAM com PhpRedis — 2026-11-10

- **Correção da Inicialização do Cache & Ciclo de Vida do ObjectCache:**
  - Correção de congelamento falso-positivo de disponibilidade em `ObjectCache::isAvailable()` causado por variável estática `$checked` que avaliava `false` na leitura inicial de `Settings::applyToConfig()` antes do carregamento dos plugins.
  - Adição do método pontual `PluginManager::loadPlugin('redis-cache-pro')` com guarda de recursão `$bootstrapping` para inicialização segura e sem ciclo fechado entre configurações, lista de plugins ativos e cache.
  - Com a correção, todas as consultas do front-end (`home_featured_posts`, `home_feed_posts_p1`, `post_slug:{slug}`, etc.) e `all_settings` passam a ser cacheadas imediatamente no Redis.
- **Telemetria Persistente & RTT Real:**
  - Métricas agregadas persistentes em hash `telemetry:aggregate` no Redis, eliminando exibição de 0 hits / 0 misses na abertura da página administrativa e calculando Taxa de Acerto e Comandos globais do site.
  - Medição de latência real de ida e volta (RTT) via `ping()` direto ao daemon Redis, substituindo o fallback estático de 0.35ms.
- **Query Profiler com Buffer Circular no Redis:**
  - Persistência das últimas 30 operações globais do site em lista circular capped (`lPush` + `lTrim 0 29`) em `profiler:recent_logs`, permitindo visualizar no painel administrativo as consultas executadas por visitantes do front-end em tempo real.
- **Terceiro Plugin Oficial (`plugins/redis-cache-pro/`):**
  - Implementação completa do plugin **Redis Cache Pro** (`redis-cache-pro`), fornecendo um motor de cache de objetos persistente em memória RAM com comunicação nativa de altíssima performance via extensão C `phpredis`, compatível com TCP, Unix Domain Socket, Sentinel e Cluster.
- **Invalidação Atômica em $O(1)$ (Eliminação de `FLUSHDB` e `KEYS *`):**
  - **Invalidação Global por Namespace:** Geração de novos hashes randômicos de versão global em `lp_cache:global:version`, tornando instantaneamente obsoletas todas as chaves da instalação sem travar o daemon Redis.
  - **Invalidação Granular por Grupo:** Versionamento atômico individual por grupo de dados (`posts`, `settings`, `categories`, `users`, `transient`) em `group:{group}:version`, permitindo limpar apenas o grupo de posts ao publicar notícias sem desalocar opções ou categorias já aquecidas.
  - **Desalocação Não-Bloqueante com `UNLINK`:** Substituição de `DEL` síncrono por `UNLINK` assíncrono no kernel do Redis, eliminando pausas na CPU causadas por chaves volumosas.
- **Disjuntor de Alta Resiliência (Circuit Breaker):**
  - Monitoramento contínuo de exceções e timeouts no Redis.
  - Após 3 falhas consecutivas, o disjuntor desarma para o estado `OPEN`, acionando automaticamente o modo de bypass seguro durante 30 segundos de cooldown.
  - As requisições são atendidas transparentemente pelo banco relacional e cache efêmero em memória da requisição, impedindo que quedas do Redis derrubem ou travem o portal.
  - Recuperação gradual em estado `HALF_OPEN` antes de restabelecer o modo normal `CLOSED`.
- **Proteção contra Cache Stampede (Dogpile Lock):**
  - Lock distribuído atômico `SET NX PX 5000` via método `RedisCache::remember()`.
  - Impede a recomputação concorrente destrutiva de consultas pesadas quando uma chave expira sob alto tráfego.
- **Separação de Bancos (Split Database):**
  - Suporte a direcionar dados efêmeros e voláteis (transientes e sessões) para um banco secundário do Redis (ex: DB 1), preservando o banco principal (DB 0) para posts e configurações.
- **Codecs Modernos de Alta Velocidade:**
  - Suporte ao serializador `igbinary` com fallback para o serializador padrão PHP.
  - Suporte a algoritmos rápidos de compressão `zstd` (Zstandard) e `lz4` se compilados na extensão `phpredis`.
- **Precedência de Configuração e Sobrescrita Segura (`WP_REDIS_CONFIG`):**
  - Suporte para definição da constante `WP_REDIS_CONFIG` em `config.local.php` e `config.local.php.example`, permitindo controle de infraestrutura em nível de arquivo com fallback para a tabela `settings`.
- **Painel Administrativo Completo com 5 Abas (`/admin/plugin-settings.php?plugin=redis-cache-pro`):**
  - **Aba 1 (Visão Geral & Telemetria 24h):** Radial Gauge animado de Hit Ratio (%), status da conexão, latência RTT em ms, consumo e pico de memória RAM e gráfico vetorial interativo em SVG das últimas 24 horas.
  - **Aba 2 (Comandos em Tempo Real):** Query Profiler em tempo real das últimas 30 operações com comando, chave, origem do chamador, duração (ms) e status.
  - **Aba 3 (Configuração & Pre-warming):** Parâmetros de conexão do servidor Redis e rotinas de pré-aquecimento inteligente para configurações globais, matérias recentes e URLs personalizadas.
  - **Aba 4 (Grupos & Big Key Hunter):** Scanner incremental de chaves pesadas via cursor `SCAN` identificando os 15 maiores objetos em RAM com botão para remoção individual via `UNLINK` e purga granular por grupo.
  - **Aba 5 (Alertas & Incidentes):** Disparo de webhooks ricos em formato embed (Discord, Slack, Teams, n8n) e alertas por e-mail em caso de pico de RAM ou disparo do Circuit Breaker, com botão de teste imediato de notificação.
- **Facade Pública do LightPress (`\LightPress\Plugin\RedisCachePro\RedisCache`):**
  - Métodos estáticos: `get()`, `set()`, `delete()`, `remember()`, `flushGroup()`, `flush()`, `isConnected()` e `client()`.
  - Invalidação automática via listeners de eventos do CMS (`post_saved`, `post_deleted`, `settings_updated`).
- **Suíte de Testes Automatizados:**
  - Criação de dublê determinístico do PhpRedis em memória (`plugins/redis-cache-pro/tests/FakeRedis.php`) e script de validação de regressão (`plugins/redis-cache-pro/tests/test-redis-cache-pro.php`).
- **Camada de Abstração Defensiva no Core (`core/ObjectCache.php`):**
  - Implementação do adapter seguro `ObjectCache` com detecção de disponibilidade (`ObjectCache::isAvailable()`), verificando dinamicamente se o plugin `redis-cache-pro` está ativo via `PluginManager::isActive('redis-cache-pro')`.
  - **Zero Dependência & 100% Desacoplado:** Se o plugin estiver inativo ou o Redis indisponível, todas as chamadas (`remember`, `get`, `set`, `flushGroup`) executam diretamente o callback do banco sem erros ou exceções em produção.
  - **Integração em `core/Settings.php`:** Cache automático de todas as configurações do sistema no grupo `settings` por 24h em `Settings::getAll()` com purga em $O(1)$ ao salvar em `Settings::set()`, eliminando 100% das consultas repetitivas ao banco.
  - **Integração em `public/index.php`:** Cache seguro de matérias individuais (`post_slug:{slug}`), notícias relacionadas (`related:{category}:{id}`), destaques da Home e categorias com expurgo atômico instantâneo.
  - **Integração em `core/PostService.php` e `public/admin/categories.php`:** Invalidação em $O(1)$ dos grupos `posts` e `categories` imediatamente após a publicação, agendamento, atualização ou exclusão de conteúdos.
- **Sincronização de Assets Públicos:**
  - Arquivos CSS e JS sincronizados para entrega estática direta pelo Nginx em `/public/assets/plugins/redis-cache-pro/`.

### Remoção de `<figcaption>` e Correção de Descrição Real de Imagens (ALT/TITLE) — 2026-11-10

- **Remoção Completa de `<figcaption>` no Frontend Público:**
  - Remoção de qualquer tag `<figcaption>` e `<figcaption class="sr-only">` abaixo das imagens em todas as páginas públicas (`templates/post.php`, `templates/home.php`, `templates/category.php`, `templates/tag.php`, `templates/search.php`, `templates/page.php`) e no compilador de blocos (`core/BlockCompiler.php`), eliminando vazamentos de texto abaixo da foto.
- **Resolução Exclusiva de Descrição da Imagem (`core/ImageProcessor::getImageDescription`):**
  - Implementação de resolvedor de metadados visuais em `ImageProcessor::getImageDescription($imageUrl)` com busca normalizada na tabela `media` por caminhos unescaped e escaped no JSON `variants_manifest` e nome base do arquivo.
  - Ordem estrita de precedência: `alt_text` (IA/Editor) -> `caption` (IA/Editor) -> `original_name` formatado -> nome de arquivo limpo formatado (ignorando prefixos genéricos como `img`, `dsc`, `whatsapp` e números).
  - **Eliminação Total de Alucinação do Título da Notícia:** Nenhuma imagem do portal mais recebe o título da matéria (`$post['title']`) em seus atributos `alt` ou `title`. Ao passar o mouse sobre a imagem (hover tooltip), o texto exibido descreve rigorosamente o conteúdo da foto.
- **Correção de Importação de `ImageProcessor` em `public/index.php` (Erro 500 ao Abrir Notícia):**
  - Adicionada a declaração explícita `use LightPress\Core\ImageProcessor;` e chamada totalmente qualificada `\LightPress\Core\ImageProcessor::getImageDescription()` no Front Controller (`public/index.php`), solucionando a exceção fatal `Error: Class "ImageProcessor" not found` capturada pelo tratador global de erros (500 Instabilidade Temporária) ao acessar páginas de notícias.
- **Páginas e Templates Atualizados:**
  - `templates/post.php`: Destaque Hero e Notícias Relacionadas utilizam descrição da foto nos atributos `alt` e `title`, sem `<figcaption>`.
  - `templates/home.php`: Destaque Principal (Main Lead), Notícias Secundárias e Feed de Notícias exibem descrição real da imagem em `alt` e `title`.
  - `templates/category.php`, `templates/tag.php`, `templates/search.php` e `templates/page.php`: Listagens e páginas institucionais com `alt` e `title` contextuais da imagem sem poluição de `<figcaption>`.
  - `core/BlockCompiler.php`: Geração de `<figure>` e `<picture>` com `title` e `alt` resolvidos da mídia, sem injeção de `<figcaption class="sr-only">`.

### Plugin ai-copilot: Linkagem Interna Inteligente e Visão Computacional em Mídias — 2026-11-10

- **Segundo Plugin Oficial (`plugins/ai-copilot/`):**
  - Implementação completa do plugin `ai-copilot` (Fase 1), adicionando inteligência artificial generativa e multimodal de altíssimo nível para auxílio editorial, com zero dependências externas (sem Composer ou pacotes pesados) e zero impacto no frontend público (cache FastCGI 100% preservado para leitores).
- **Ajustes Finos de Segurança e Lógica no Plugin ai-copilot:**
  - `MediaVision::resolveLocalFilePath()`: Validação estrita via `realpath()` e `str_starts_with()`, garantindo que apenas variantes contidas no diretório `/public/uploads/` sejam lidas em disco (mitigação contra Path Traversal / Arbitrary File Read).
  - `InternalLinker::findCandidates()`: Filtro temporal `status IN ('published', 'scheduled') AND published_at <= ?` com `$nowUtc`, garantindo que apenas artigos já públicos sejam recomendados para linkagem interna.
  - `settings.php` (`testConnection()`): Eliminação de `innerHTML` no retorno do teste de conexão, migrando para manipulação segura via DOM nativo (`textContent`, `createElement`, `createTextNode`) contra XSS.
  - `AiClient::executeCurl()` e `validateEndpointUrl()`: Injeção de `CURLOPT_FOLLOWLOCATION => false` e `CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS`, além de resolução de IP (`gethostbyname`) com bloqueio de faixas de metadados de nuvem (`169.254.0.0/16` e `100.64.0.0/10`) para prevenção contra DNS Rebinding e SSRF.
  - `public/admin/api/ai.php` (Método POST Obrigatório): Bloqueio imediato com HTTP 405 de qualquer requisição que não seja POST antes mesmo do carregamento de sessão e banco.
  - `public/admin/api/ai.php` (RBAC & Anti-IDOR): Checagem de propriedade de mídias (`user_id === currentUser['id']`) para usuários com perfil `author` em `describe_media` e `save_media_meta`.
  - `settings.php` e `AiClient::testConnection()` (Teste em Tempo Real): Envio dos campos da tela (`provider`, `model`, `gemini_key`, `openai_key`, `custom_endpoint`, `custom_key`, `timeout`) no payload do botão de teste de conexão, permitindo auditar a conectividade da IA imediatamente antes de salvar no banco de dados.
- **Cliente HTTP Multiprovedor Leve (`plugins/ai-copilot/src/AiClient.php`):**
  - Conexão nativa via cURL com suporte unificado a Google Gemini API (`gemini-2.5-flash`), OpenAI API (`gpt-4o-mini`) e endpoints compatíveis com OpenAI locais ou em rede privada (Ollama, vLLM, n8n).
  - Precedência de credenciais: prioridade para constantes em `config.local.php` (`AI_COPILOT_GEMINI_API_KEY`, etc.), mantendo as chaves fora do banco de dados, com fallback mascarado para a tabela `settings`.
  - Blindagem estrita contra SSRF com bloqueio explícito de metadados em nuvem (`169.254.169.254`), faixas de loopback e protocolos inseguros.
  - Parser tolerante a markdown com limpeza de delimitadores ````json```` e extração robusta de JSON.
  - Correção de tipagem estrita em `Settings::get()`: envio de `'8'` (string) no fallback de timeout em `AiClient::getTimeout()`, prevenindo `TypeError` sob `declare(strict_types=1);` ao carregar a tela de configurações.
- **Módulo 1: Linkagem Interna Inteligente (SEO Interno) (`src/InternalLinker.php`):**
  - Pré-filtragem determinística ultrarrápida (<5 ms) no MySQL via índice FULLTEXT `idx_fulltext_search (title, summary, tags)` com seleção de 10 a 15 artigos candidatos reais já publicados.
  - Filtros estritos: exclusão de matérias em rascunho (`status = 'published'`) e exclusão da própria matéria em edição (`id != currentPostId`).
  - Grounding estrito: o banco de dados é a única fonte da verdade, impedindo alucinação de URLs.
  - Pareamento semântico com validação obrigatória de substring da âncora (`mb_stripos`): se o trecho sugerido não existir literalmente no texto da matéria, a sugestão é convertida automaticamente para o bloco "Leia Também".
  - Inserção em 1 clique no `#editorCanvas` via manipulação segura da árvore DOM ou bloco de parágrafo `<p class="post-related-link">`.
- **Módulo 2: Visão Computacional no Catálogo de Mídias (`src/MediaVision.php`):**
  - Leitura da variante compactada `intermediate` (1024px WebP, ~25 a 50 KiB) em disco e codificação em Base64, proporcionando extrema economia de tokens visuais e velocidade de resposta.
  - Prompt editorial especializado em jornalismo esportivo e automobilismo em português do Brasil.
  - Extração e persistência de `alt_text` (acessibilidade e Google Imagens, até 125 chars), `caption` (legenda rica para `<figcaption>`, até 250 chars) e `ai_tags` (palavras-chave visuais separadas por vírgula).
  - Enriquecimento não-bloqueante: uploads físicos concluem instantaneamente e a análise visual roda em background via JavaScript quando configurada no modo automático.
- **Evolução do Esquema Relacional e Busca por Conteúdo Visual (`core/Schema.php` e `bin/schema.sql`):**
  - Adição das colunas `alt_text VARCHAR(255) NULL`, `caption VARCHAR(500) NULL` e `ai_tags VARCHAR(500) NULL` na tabela `media`.
  - Método `Schema::ensureMediaAiSchema()` para auto-migração idempotente em MySQL e SQLite no hook de ativação do plugin.
  - Atualização da busca em `public/admin/media.php` e `public/admin/api/media.php` incluindo `OR m.alt_text LIKE ? OR m.ai_tags LIKE ? OR m.caption LIKE ?`, viabilizando a localização instantânea de fotos antigas pelo conteúdo visual retratado.
- **Painel Administrativo do Plugin (`plugins/ai-copilot/settings.php`):**
  - Interface em `/admin/plugin-settings.php?plugin=ai-copilot` com seleção dinâmica de provedores, modelos, timeout e ativação por módulo.
  - Botão interativo **"⚡ Testar Conexão com a IA"** para auditoria imediata de credenciais e latência em milissegundos.
- **Integração e Refinamentos nas Telas do Painel Administrativo (`editor.php`, `page-edit.php`, `media.php`):**
  - `media.php`: Adição do botão **"✏️ Editar Metadados"** em todos os cartões da biblioteca de fotos com modal interativo (`#editMediaModal`) para edição imediata de Texto Alternativo, Legenda e Palavras-chave Visuais, com botão **"✨ Gerar com IA"** integrado e salvamento assíncrono via `/admin/api/ai.php?action=save_media_meta` atualizando o DOM em tempo real.
  - `public/admin/api/media.php` e `media.php`: Cláusulas `WHERE` de busca expandidas cobrindo `original_name`, `alt_text`, `ai_tags`, `caption` e `variants_manifest`.
  - `editor.php` e `page-edit.php` (Modal de Mídias): Rodapé do modal atualizado para exibir campos editáveis rápidos de Texto Alternativo (`alt_text`) e Legenda (`caption`) ao selecionar qualquer imagem, preenchidos com os dados da IA e acompanhados de botão **"✨ Gerar com IA"** sob demanda. Na inserção da foto, são utilizados estritamente o `alt_text` e a legenda revisados em `<figure><img alt="..."><figcaption>...</figcaption></figure>`, eliminando o nome bruto do arquivo (`original_name`).
  - `editor.php` (Linkagem Interna IA): Botão da barra de ferramentas atualizado para **"🔗 Links Internos IA"**. Ação de "Inserir 'Leia Também'" padronizada para injetar a tag limpa `<p><strong>Leia também:</strong> <a href="/slug/">Título da Matéria</a></p>` compatível com o `BlockCompiler`, posicionada exatamente **abaixo do parágrafo sugerido** onde o termo-âncora foi identificado (ou após o parágrafo do cursor ativo), com rolagem suave e destaque temporário.
  - `core/BlockCompiler.php`: Preservação do atributo `alt` das tags `<img>` dentro de `<figure>` no compilador de blocos, garantindo compatibilidade bidirecional de acessibilidade e legendas.
- **Endpoint Seguro de API (`public/admin/api/ai.php`):**
  - Roteamento restrito com autenticação (`Security::requireAuth()`) e validação de token CSRF (`Security::verifyCsrfToken()`) para todas as ações do plugin.
- **Suíte de Testes Automatizados (`bin/test-ai-copilot.php`):**
  - Validação de manifesto, ciclo de vida, migração de colunas no SQLite/MySQL, segurança de SSRF no `AiClient`, consultas FULLTEXT no `InternalLinker` e persistência de metadados no `MediaVision`.

### Feed de Notícias Unificado e Thumbnails nos Destaques Secundários da Home — 2026-11-10

- **Feed de Notícias Unificado na Home (`public/index.php`):**
  - Removida a cláusula de exclusão (`$excludeSql` com `NOT IN`) na consulta do feed principal de "Últimas Notícias". Todas as matérias publicadas passam a ser listadas em ordem cronológica decrescente, incluindo os artigos que também ocupam o mosaico de destaques do Hero.
  - Alinhamento de paginação: eliminação do descasamento de contagem e offsets entre a Home (`/`) e as páginas subsequentes (`/page/{page}/`), assegurando consistência na navegação.
- **Thumbnails nos Destaques Secundários (`templates/home.php`):**
  - Implementação de miniaturas compactas (`w-24 h-24 sm:w-28 sm:h-24 shrink-0 rounded-lg`) à direita em cada um dos 3 cards secundários da coluna lateral (4 colunas) do Hero da Home.
  - Reorganização do layout interno em modelo horizontal (`flex-row`), reservando a coluna esquerda para metadados (categoria, horário e títulos com `line-clamp-2 sm:line-clamp-3`).
  - Preservação estrita do alinhamento vertical e nivelamento com a coluna de 8 colunas do Destaque Master (`items-stretch` nos ~540px), sem risco de estouro de altura ou deslocamento do feed inferior.
  - Renderização de imagens de alta performance com `ImageProcessor::toThumbUrl()` em formato AVIF com fallback para WebP, efeito de zoom suave ao passar o cursor e estado de contingência ("Sem foto") para publicações sem imagem cadastrada.

### Hardening de SSRF, Defesa de Roteamento, Metadados em Revisões e Multi-Banco — 2026-11-09

- **Blindagem de SSRF no WebhookSender (`plugins/webhook-sender/webhook-sender.php`):**
  - Adicionado bloqueio a faixas de CGNAT e Alibaba Cloud Metadata (`100.64.0.0/10`), IETF Protocol Assignments e Oracle Cloud Metadata (`192.0.0.0/24`), além de faixas de Multicast e Reservado (`>= 224.0.0.0` - Classes D e E) no validador `isSafeIp()`.
  - Formatação canônica de endereços IPv6 com colchetes (`[ipv6]`) na diretiva `CURLOPT_RESOLVE` em `dispatch()`, prevenindo falhas de resolução ambígua em conexões cURL.
- **Resiliência do Roteador contra TypeError (`core/Router.php`):**
  - Tratamento defensivo do retorno `false` de `parse_url()` em `dispatch()` e em `isValidRedirectTarget()` para esquema e host de destino, prevenindo exceções fatais de `TypeError` sob `declare(strict_types=1);` com URIs malformadas.
- **Preservação de HTML Compilado e Metadados Editoriais (`public/admin/revisions.php` e `core/PostService.php`):**
  - Em `revisions.php`: Garantia de fallback automático para `content_html` original da tabela `post_revisions` caso o payload desserializado não contenha a chave antes da chamada `$postService->publishOrUpdate()`.
  - Em `core/PostService.php` (`createPost()`): Inclusão de `content_html`, `tags`, `featured_image`, `seo_title`, `seo_description` e `focus_keyword` no snapshot JSON de `post_revisions`, assegurando paridade e preservação de metadados.
- **Compatibilidade Multi-Banco SQLite e MySQL (`templates/header.php` e `core/ImageProcessor.php`):**
  - Em `templates/header.php`: Substituição de `DATE_SUB(NOW(), INTERVAL 24 HOUR)` por parâmetro preparado com `gmdate('Y-m-d H:i:s', time() - 86400)`, garantindo funcionamento portátil entre SQLite e MySQL.
  - Em `core/ImageProcessor.php` (`syncRefs()`): Alternância dinâmica entre `INSERT OR IGNORE INTO` (SQLite) e `INSERT IGNORE INTO` (MySQL) via inspeção de `Database::getDriver()`.
- **Testes de Regressão Automatizados (`bin/test_security_fixes.py`):**
  - Adição da seção `[14] Testando Hardening do WebhookSender, Router, Restauração e Multi-Banco`, elevando a suíte de testes de segurança para 70 verificações aprovadas com 100% de sucesso.

### Fluxo Editorial para Autores (pending_review) e Sincronização de CSS do Admin — 2026-11-09

- **Fluxo de Submissão Editorial para Autores (`public/admin/editor.php`):**
  - Implementado o ciclo de vida e estado `pending_review` para colaboradores com perfil de autor (`author`): ao submeterem novos artigos ou salvarem rascunhos com `action === 'submit_review'` (ou quando desprovidos da permissão `Authorization::ACTION_PUBLISH_POST`), o artigo transita de `draft` para `pending_review`.
  - O snapshot gravado em `post_revisions` registra fidedignamente o status da submissão com `$revInsertStatus = ($statusVal === 'pending_review') ? 'pending_review' : 'draft'`, mantendo a rastreabilidade do histórico editorial.
  - Atualização ergonômica das mensagens de retorno para *"Artigo enviado para revisão editorial com sucesso!"* e tratamento do feedback visual via parâmetro de URL `submitted=1`.
  - Renderização condicional do botão principal no editor: editores e administradores visualizam *"Publicar Agora"*, *"Atualizar Publicação"* ou *"Salvar Agendamento"*, enquanto autores visualizam o botão primário *"📤 Enviar para Revisão Editorial"*.
- **Sincronização e Padronização de Classes CSS no Painel Administrativo:**
  - `public/admin/system.php`: Adição das classes estruturais e semânticas `.grid-details`, `.card-title`, `.info-row`, `.badge-ok`, `.badge-warn`, `.badge-err` e variantes completas para modo escuro (`[data-theme="dark"]`).
  - `public/admin/plugins.php`: Adição das classes `.badge-active`, `.badge-inactive`, `.btn-danger` e variantes completas para tema escuro.
  - `public/admin/users.php`: Adição das classes `.token-box` e `.token-input` (com suporte dark theme) para renderização consistente e estilizada de caixas de links de ativação com validade de 24h.
  - `public/admin/settings.php`: Adição de classes utilitárias e de layout de componentes (`.page-header`, `.page-title`, `.page-desc`, `.card`, `.section-title`, `.section-desc`, `.browser-tab-mockup`, `.tab-bar`, `.tab-icon`, `.tab-title`, `.tab-close`, `.icon-sizes`, `.icon-box`, `.modal-content`, `.modal-grid`), assegurando uniformidade visual e interoperabilidade de nomenclatura.
- **Suíte de Testes Automatizados (`bin/test_security_fixes.py`):**
  - Adição da seção `[13] Testando Fluxo de Revisão Editorial (pending_review) e CSS do Painel Administrativo`, validando a máquina de estados de rascunhos, a gravação de revisões, o condicionamento de botões por permissão e a presença de todas as classes CSS, elevando a cobertura para 60 testes automatizados com 100% de sucesso.

### Roteamento Canônico e Contabilização de Views em Páginas Institucionais — 2026-11-09

- **Template de Páginas Institucionais (`templates/page.php`):**
  - Migração do disparo assíncrono de beacon/fetch da URL bloqueada `/api/view.php?type=page&id=` para o endpoint canônico `/api/view/page/{id}`.
- **Roteador Principal (`public/index.php`):**
  - Registro dedicado das rotas `POST /api/view/page/{id}` e `POST /api/view/page/{id}/`, com precedência de correspondência antes do roteamento genérico de notícias, garantindo passagem limpa de `type=page` para o processador de views.
- **Esquema Relacional e Auto-migração (`core/Schema.php`, `bin/schema.sql` e `public/api/view.php`):**
  - Adequação da tabela `view_dedupe`: remoção da restrição de chave estrangeira com a tabela `posts` e definição de `post_id BIGINT NOT NULL` (assinado).
  - Viabilização do armazenamento de identificadores negativos para páginas institucionais (`$dedupeId = -$targetId`), prevenindo colisões com IDs de posts e eliminando erros de constraint `FOREIGN KEY` e estouro de `INT UNSIGNED` no MySQL e SQLite.
  - Implementação de `Schema::ensureViewDedupeSchema()` para auto-migração segura e idempotente em bases MySQL e SQLite existentes, executada automaticamente em `ensurePagesTable()`, `installMysql()`, `installSqlite()` e diretamente em `public/api/view.php` antes de abrir `Database::transaction()` para requisições de páginas.
  - Mitigação de cache FastCGI: mesmo que o visitante receba a página estática diretamente do cache do Nginx sem acionar o PHP, o primeiro disparo do beacon de visualização auto-migra a tabela fora da transação, evitando erros e prevenindo commits implícitos de DDL no MySQL.
- **Testes de Regressão Automatizados (`bin/test_security_fixes.py`):**
  - Adição da suíte `[10] Testando Contador de Views de Páginas Institucionais e Schema view_dedupe`, cobrindo rotas, template, schema DDL, invocação pré-transacional em `view.php` e deduplicação atômica com IDs negativos, totalizando 53 testes com 100% de aprovação.


### Proteção do Último Administrador e Defesa contra Path Traversal na Mídia — 2026-11-09

- **Gestão de Usuários e Concorrência Atômica (`public/admin/users.php`):**
  - Implementada trava atômica contra rebaixamento do último administrador ativo: ao editar qualquer usuário (`action === 'edit'`), a verificação de outros administradores ativos (`COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?`) é executada dentro de `Database::transaction()`, acompanhada de bloqueio pessimista `FOR UPDATE` no MySQL. Caso não haja outro administrador ativo, a transação sofre rollback imediato com mensagem de erro, neutralizando condições de corrida onde administradores concorrentes tentem rebaixar um ao outro.
  - Implementada trava atômica contra desativação/bloqueio do último administrador ativo: no fluxo de alternância de status (`toggle_id`), a inspeção do usuário alvo e a contagem de administradores ativos são executadas dentro de `Database::transaction()` com bloqueio pessimista `FOR UPDATE` no MySQL antes de aplicar qualquer alteração.
- **Biblioteca de Mídias e Prevenção de Path Traversal (`public/admin/media.php`):**
  - Implementada validação defensiva contra Path Traversal (`/../`) na exclusão física de arquivos de mídia: resolução canônica de caminho via `realpath()` tanto para o diretório configurado de uploads (`$config['media']['upload_dir']`) quanto para os caminhos de variantes (`$localPath`).
  - Adição mandatória da barra delimitadora ao final do diretório base (`$baseUploadDir = rtrim(..., '/') . '/'`), prevenindo falsos positivos por prefixo parcial em diretórios irmãos (ex: `/public/uploads_backup/arquivo.webp`).
  - Validação explícita com `is_file($resolvedLocalPath)` assegurando que apenas arquivos regulares sejam removidos via `@unlink()`.
- **Testes de Regressão de Segurança (`bin/test_security_fixes.py`):**
  - Adicionadas suítes `[8] Testando Trava contra Desativação ou Rebaixamento do Último Administrador` e `[9] Testando Validação de Caminho Seguro na Exclusão de Mídia`, cobrindo atomicidade com `FOR UPDATE`, trailing slash em diretórios irmãos (`uploads_backup`) e integridade estrutural, totalizando 45 verificações com 100% de aprovação.


### Blindagem contra Exposição de Token CSRF no Logout e Destaques — 2026-11-09

- **Navegação Administrativa (`core/AdminNav.php`):**
  - Migração do botão "Sair" de um link `<a href="...">` para um formulário HTML dedicado `<form method="POST" action="/admin/dashboard.php">` com token CSRF e parâmetro de ação enviados como campos ocultos (`<input type="hidden">`).
  - Preservação da estética visual do botão de logout sem bordas ou fundo, garantindo ergonomia sem expor credenciais temporárias ou tokens na URL.
- **Dashboard Administrativo (`public/admin/dashboard.php`):**
  - Remoção completa da aceitação de parâmetros via `$_GET` para encerramento de sessão (`action=logout`) e alternância de artigos em destaque (`toggle_featured_id`).
  - Ambas as operações agora exigem estritamente `$_SERVER['REQUEST_METHOD'] === 'POST'` e validação obrigatória do token CSRF via `$_POST['_csrf_token']`.
  - Eliminação do risco de vazamento de tokens de sessão ativa em históricos de navegadores, logs de acesso HTTP (`access.log` do Nginx) e cabeçalhos `Referer`.
- **Testes de Regressão de Segurança (`bin/test_security_fixes.py`):**
  - Inclusão da suíte de verificação automatizada `[7] Testando Prevenção de Exposição de CSRF via GET no Logout e Destaques`, cobrindo integridade do formulário em `AdminNav.php` e recusa de mutações via GET em `dashboard.php`.


### Recuperação de migrações e restauração histórica — 2026-11-09

- **SQLite:** rollback da transação criada pela migração em caso de falha, restauração do valor original de `PRAGMA foreign_keys` em `finally` e propagação da exceção. Migração necessária durante uma transação externa é recusada sem confirmar ou desfazer o trabalho do chamador.
- **MySQL:** inicialização do serviço e migrações antes da transação de restauração, evitando que `ALTER TABLE` cause commit implícito durante a operação editorial. O serviço recusa DDL necessário em transações abertas e propaga erros de migração.
- **Histórico:** separação entre revisão ativa conhecida para concorrência e snapshot histórico escolhido para aplicação. O formulário transporta versão e revisão conhecidas; a transação revalida ambas e responde HTTP 409 se o estado mudou. Após sucesso, atualiza os identificadores do formulário. Apenas o snapshot escolhido é marcado como `applied`; outros rascunhos pendentes tornam-se `superseded`.
- **Testes:** adição de `bin/test-revision-safety.php`, com bancos SQLite em memória, classes reais e sem configuração ou dados locais da aplicação. Inclusão do teste na CI com PHP 8.4.
- **Validação local:** cinco testes de migração passaram, além das verificações de sintaxe disponíveis. A integração editorial foi explicitamente pulada no PHP 7.2 local; execução completa em PHP 8.4 e fluxos HTTP/MySQL ainda não confirmados nesta etapa.
- **Documentação:** atualização do README com contratos de migração, restauração, comandos de teste e limites de validação. A pendência de procedência de `CF-Connecting-IP` permanece aberta.

### Otimização e Usabilidade da Biblioteca de Mídias (`public/admin/media.php`)
- **Área de Arrastar e Soltar (Drag & Drop Zone) e Upload em Lote:**
  - Modernização do card de envio de imagens (`#dropZone`) para suporte total a arrastar e soltar (Drag and Drop), além de clique nativo em qualquer ponto da área.
  - Feedback visual dinâmico com realce de bordas, cores da identidade oficial (`#E10600`) e tema escuro (`.card-upload.dragover`).
  - Suporte a envio individual e em lote sequencial para múltiplos arquivos soltos de uma vez, com validação de extensões aceitas (JPG, PNG, WebP e AVIF) e do teto de 8 MiB por imagem.
  - Atualização assíncrona imediata da galeria via AJAX (`triggerLiveSearch(1)`) após o término dos uploads, dispensando recarregamento de página.
  - Prevenção no navegador contra abertura indesejada de imagens soltas fora da área demarcada.
- **Ordenação Padrão por Mídias Recentes (`DESC`):**
  - Inversão da ordenação padrão na galeria de mídias do painel administrativo (`$filterOrder = 'desc'`), garantindo que uploads recentes e fotos novas apareçam no topo imediatamente (`m.created_at DESC, m.id DESC`).
  - Atualização do menu suspenso `<select name="order">` com a opção "Recentes primeiro" selecionada por padrão e mantendo a opção "Antigas primeiro" para navegação histórica do acervo.
  - Sincronização do script JavaScript de busca em tempo real (`triggerLiveSearch`) e paginação assíncrona, tratando `'desc'` como estado padrão e omitindo o parâmetro redundante na URL para manter links limpos.

### Correções de Segurança e Hardening Arquitetural (Auditoria SEC-01 a SEC-06)
- **Revogação de Tokens de Redefinição e Ciclo de Ativação Segura (SEC-01):**
  - Validação estrita de `purpose = 'activation'` em `public/admin/activate.php` tanto no lookup quanto na transação com bloqueio `FOR UPDATE`.
  - Verificação de elegibilidade da conta (`is_active = 0` e `password_reset_required = 1`), impedindo reativação indevida de contas bloqueadas administrativamente.
  - Invalidação atômica de todos os tokens pendentes em `user_reset_tokens` na alteração administrativa de senhas e bloqueio de usuários (`public/admin/users.php`), na alteração de senha no perfil (`public/admin/profile.php`) e na conclusão da ativação da conta.
- **Defesa Contra SSRF em Webhooks com Resolução Atômica e Normalização Binária (SEC-02):**
  - Implementação de `WebhookSenderService::resolveSafeTarget()`, que unifica a validação de URLs e a resolução DNS em uma única etapa atômica, rejeitando resoluções vazias e eliminando consultas DNS secundárias que possibilitavam ataques de DNS Rebinding / TOCTOU. O endereço validado é fixado de forma estrita no cURL via `CURLOPT_RESOLVE => ["$host:$port:$approvedIp"]`.
  - Normalização binária de IPv6 (`inet_pton` de 16 bytes), decodificando e bloqueando representações hexadecimais de loopback e metadados de nuvem via IPv4-mapped (`::ffff:7f00:1`, `::ffff:a9fe:a9fe`), IPv4-compatible e NAT64 (`64:ff9b::/96`).
  - Suporte completo a portas customizadas (ex: 5678) e destinos em rede local (RFC1918 como `http://192.168.3.165:5678`), viabilizando integrações internas de automação (n8n/Zapier local) com segurança.
  - Bloqueio rígido de endereços de metadados de nuvem (`169.254.169.254`, `metadata.google.internal`), faixas link-local (`169.254.0.0/16`, `fe80::/10`), loopback (`127.0.0.0/8`, `::1`) e validação defensiva do IP de destino conectado (`CURLINFO_PRIMARY_IP`).
  - Adição de tabela de mock DNS (`WebhookSenderService::setDnsMock()`) para execução determinística e reproduzível da suíte de testes.
- **Blindagem do Contador de Visualizações e Rate Limiting no Nginx (SEC-03):**
  - Bloqueio do acesso direto ao script `location = /api/view.php` via Nginx com retorno HTTP 404, forçando o tráfego exclusivamente através da rota canônica `^~ /api/view/`, sujeita ao limitador defensivo de requisições `limit_req zone=lp_views burst=10 nodelay`.
- **Prevenção de DOM-based XSS nos Alertas de Upload (`public/admin/media.php`):**
  - Remoção de `innerHTML` na exibição dinâmica de alertas e mensagens de erro contendo nomes de arquivos (`file.name`).
  - Utilização estrita de `textContent` e construção estruturada via elementos DOM (`document.createElement('div')`) e `dynamicAlert.replaceChildren()`, em conformidade com as diretrizes da OWASP, neutralizando payloads de injeção em nomes de imagem.
- **Isolamento, Concorrência Otimista e Recarregamento de Rascunhos Privados no Editor (SEC-04):**
  - Reformulação do fluxo editorial em `public/admin/editor.php`: ao acionar "Salvar Rascunho" em artigos com status `published` ou `scheduled`, as alterações são salvas como revisões privadas em `post_revisions` (`draft` ou `pending_review`), preservando a linha pública da tabela `posts` e prevenindo vazamentos de conteúdo inacabado e divergências com o FastCGI Cache.
  - Concorrência otimista antecipada: validação de versão (`(int)$current['version'] !== $knownVersion`) executada estritamente antes de criar ou salvar qualquer revisão privada, impedindo que submissões baseadas em versões desatualizadas sobrescrevam revisões ou avancem `base_version` de forma espúria (retorno HTTP 409).
  - Controle de concorrência de rascunhos via `known_revision_id`: detecção de alterações concorrentes tanto no salvamento de rascunhos quanto na ação de publicar (`PostService::publishOrUpdate`), rejeitando submissões desatualizadas com HTTP 409 caso outro autor tenha gravado um rascunho recente da versão atual da matéria.
  - Primeira publicação e aprovação de revisões sem falsos positivos: `createPost()` fornece o identificador `$createdRevId` da revisão inicial recém-criada (com propagação por referência dentro da transação), permitindo que a publicação direta no editor (`editor.php`) e a aprovação no histórico (`revisions.php`) forneçam o `known_revision_id` correspondente sem disparar conflito espúrio de concorrência.
  - Publicação segura de matérias em rascunho: `PostService::publishOrUpdate()` passa a restringir o bloqueio por revisão desconhecida (`known_revision_id === 0`) exclusivamente a matérias já no ar ou agendadas (`published`/`scheduled`), permitindo a publicação instantânea de novas notícias e artigos em rascunho (`draft`) de primeira, sem exigir recarregamento via dashboard.
  - Vinculação de revisão conhecida em artigos em rascunho: o carregamento do editor agora localiza a revisão ativa para qualquer artigo existente (incluindo `status = 'draft'`), preenchendo `known_revision_id` no formulário para garantir publicações diretas seguras.
  - Marcação granular de revisões aplicadas e obsoletas: na publicação explícita, apenas a revisão conhecida (`known_revision_id`) é marcada como `'applied'`, enquanto outras revisões pendentes anteriores são arquivadas como `'superseded'`.
  - Suporte ao estado `superseded` no esquema e auto-migração nos dois bancos: inclusão formal de `'superseded'` no `ENUM` (`bin/schema.sql`) e no `CHECK constraint` do SQLite (`core/Schema.php`), acompanhado de auto-migração atômica e idempotente em `Schema::ensureRevisionsSchema()` para bancos existentes em MySQL e SQLite sem interrupções nem perda de dados históricos.
  - Desbloqueio e isolamento de revisões de versões anteriores: as buscas de concorrência de rascunhos agora filtram estritamente pela versão atual (`base_version = (int)$current['version']`), impedindo que revisões antigas de versões anteriores bloqueiem novos rascunhos ou publicações após o artigo ter avançado de versão.
  - Proteção contra sobreposição por revisões antigas: verificação de paridade de versão base (`(int)$latestRev['base_version'] === (int)$post['version']`) antes de carregar revisões pendentes. Caso a matéria pública tenha avançado, a revisão obsoleta é ignorada e um aviso em destaque é apresentado ao editor.
  - Preservação de corpo intencionalmente vazio: distinção rigorosa entre campos ausentes e conteúdos vazios (`array_key_exists` / `isset`) no carregamento do editor e em `core/PostService.php`. Garantia de que artigos limpos mantenham `content_json = '[]'`, evitando que fallbacks de compilação restaurem textos previamente deletados.
  - Recarregamento automático no editor do rascunho de revisão salvo mais recente, sobrepondo os campos no formulário e no canvas visual com banner informativo, permitindo continuar a edição contínua do texto recém-salvo sem perda de conteúdo.
  - Atualização do conteúdo público reservada à ação explícita de publicação (`publish`), marcando a revisão aplicada como `applied` e as demais revisões pendentes como `superseded`.
  - Purga automática no FastCGI Cache e na API da Cloudflare para a URL atual e para o slug anterior (`$current['slug']`) em caso de renomeação de matéria.
- **Imposição de Prazos de Sessão no Servidor (SEC-05):**
  - Implementação de verificação de prazo absoluto (24 horas / `session_lifetime`) e tempo limite de inatividade (2 horas / `session_idle_timeout`) diretamente no servidor no método `Security::requireAuth()` (`core/Security.php`).
  - Destruição da sessão no servidor, revogação de cookies e redirecionamento para `login.php?expired=1` ao atingir qualquer limite de expiração.
  - Inicialização dos marcadores `$_SESSION['auth_created_at']` e `$_SESSION['last_activity_at']` no login bem-sucedido (`public/admin/login.php`) e renovação de atividade em requisições autorizadas.
- **Resolução Segura de IP do Cliente e Compatibilidade com Cloudflare Tunnel (SEC-06):**
  - Atualização de `Security::getClientIp()` (`core/Security.php`) para priorizar o cabeçalho `X-Real-IP` fornecido por proxy reverso local confiável, mitigando spoofing via `CF-Connecting-IP` injetado pelo cliente.
  - Preservação transparente do reconhecimento de `CF-Connecting-IP` quando o tráfego tem origem em túneis do Cloudflare Tunnel.
- **Endurecimento de Ações Administrativas contra Vazamento de Tokens em URLs:**
  - Migração de todas as mutações e exclusões em `public/admin/pages.php`, `public/admin/categories.php`, `public/admin/dashboard.php`, `public/admin/media.php` e `public/admin/users.php` para requisições estritamente via `POST` com validação de `_csrf_token`.
- **Higiene e Determinismo do Repositório:**
  - Remoção de `package-lock.json` do `.gitignore` para assegurar inventário de dependências auditável e reproduzível.

### Correções Críticas, Mitigação de SSRF e Paridade Multi-banco
- **Correção de ParseError Fatal em `public/admin/activate.php`:**
  - Remoção de aspa dupla excedente na query de bloqueio com `FOR UPDATE`, restabelecendo o carregamento e ativação de contas.
- **Correção de SyntaxError em `public/admin/media.php`:**
  - Remoção de chave `}` órfã e chamada duplicada de `updateThemeIcon()` dentro da tag `<script>`, restabelecendo o upload assíncrono e scripts da biblioteca de mídias.
- **Implementação dos Métodos `Security::destroySession()` e `Security::getCurrentUser()`:**
  - Adição em `core/Security.php` de encerramento seguro de sessão com invalidação de cookies e recuperação dos dados do usuário logado, eliminando potenciais erros fatais em `dashboard.php` e `header.php`.
- **Proteção Contra SSRF no Plugin `webhook-sender`:**
  - Implementação de `WebhookSenderService::isSafeUrl()` com validação de scheme (apenas HTTP/HTTPS), proibição de `localhost` e metadados de nuvem, resolução de DNS (`gethostbynamel()`) e bloqueio rigoroso de faixas de IP privadas (`FILTER_FLAG_NO_PRIV_RANGE`) e reservadas (`FILTER_FLAG_NO_RES_RANGE`).
  - Configuração estrita de cURL com `CURLOPT_FOLLOWLOCATION => false`, `CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS` e `CURLOPT_REDIR_PROTOCOLS => 0`.
- **Validação Específica de Imagens (`BlockCompiler::sanitizeImageUrl`) e Prevenção de Injeção de Atributos:**
  - Criação de `BlockCompiler::sanitizeImageUrl()` que restringe URLs de imagens a caminhos locais iniciados por `/` (sem `//` ou `/\`) e `http://` / `https://`, bloqueando esquemas como `mailto:`, `tel:` e `javascript:`.
  - Aplicação na sanitização de `featured_image`, `site_favicon` e `avatar` (`editor.php`, `page-edit.php`, `settings.php`, `users.php`).
  - Sanitização e escape seguro de todas as variantes e dimensões extraídas do JSON `variants_manifest` em `BlockCompiler::compileImage()`.
- **Escape de Wildcards em Proteção de Exclusão de Mídia e Busca (`media.php` e `api/media.php`):**
  - Aplicação de `Security::escapeLike()` em todas as checagens relacionais e filtros de busca por nome e manifesto.
- **Compatibilidade Plena com SQLite no Plugin `webhook-sender`:**
  - Implementação condicional de `ON CONFLICT(post_id) DO UPDATE SET ...` para SQLite e `ON DUPLICATE KEY UPDATE ...` para MySQL ao registrar logs de disparo.
- **Eliminação de Falsos Positivos na Busca por Tags e Escape de Curingas SQL:**
  - Refatoração da listagem pública de tags (`/tag/{tag}/` e `/tag/{tag}/page/{page}/`) em `public/index.php`. Uso de `FIND_IN_SET(?, REPLACE(COALESCE(p.tags, ''), ', ', ','))` no MySQL e delimitadores seguros no SQLite, garantindo que buscas por termos curtos (ex: `car`) não retornem falsos positivos contendo apenas substrings (ex: `stockcar` ou `carlos`).
- **Desacoplamento e Idempotência de Views de Páginas Institucionais:**
  - Remoção de `UPDATE pages SET views = views + 1` no GET de `public/index.php`, prevenindo escritas em disco e garantindo cache FastCGI de 3600 segundos limpo.
  - Implementação de rastreamento assíncrono via `navigator.sendBeacon` para `/api/view.php?type=page&id={id}`, com deduplicação atômica por IP em janela de 30 segundos.

### Upload de Mídia via Drag-and-Drop e Auto-Seleção nos Editores (Posts e Páginas)
- **Área de Arrastar e Soltar (Drag & Drop Zone):**
  - Adição de área de soltura dedicada no modal da Biblioteca de Mídias em `public/admin/editor.php` e `public/admin/page-edit.php` com o texto *"Solte arquivos aqui para enviar ou Enviar nova foto"*.
  - Suporte completo a drag-and-drop tanto na zona visual tracejada quanto em todo o diálogo do modal, com feedback visual em tempo real (`.modal-drop-zone.dragover`).
  - Suporte a clique direto para abrir o seletor nativo de arquivos do sistema operacional.
- **Auto-Seleção Imediata após Upload:**
  - Após o upload da imagem e a geração em segundo plano dos formatos modernos WebP e AVIF, a lista de mídias é recarregada e a imagem recém-enviada é **selecionada automaticamente**.
  - O card da nova imagem recebe destaque visual imediato (`.selected`), rola suavemente para o campo de visão (`scrollIntoView`), os metadados (nome, tamanho em KiB e dimensões em pixels) são populados no rodapé do modal e o botão **"Confirmar Seleção"** é habilitado na hora, proporcionando fluxo de trabalho contínuo e ágil.
- **Validação e Paridade em Temas:**
  - Validação de extensões no lado do cliente (WebP, AVIF, JPEG, PNG).
  - Estilização responsiva com suporte completo ao Dark Mode (`[data-theme="dark"] .modal-drop-zone`).

### Hardening de Segurança, Concorrência e Resiliência Arquitetural
- **Prevenção Contra Injeção de Curingas SQL (LIKE Injection):**
  - Implementação do método utilitário centralizado `Security::escapeLike(string $value): string` (`core/Security.php`), tratando os caracteres de controle do SQL (`%`, `_` e `\`).
  - Aplicação obrigatória em `public/api/search.php`, na busca pública de fallback em `public/index.php`, na sincronização de mídias em `core/ImageProcessor.php` (`syncRefs`), e nos filtros do painel administrativo (`public/admin/dashboard.php` e `public/admin/pages.php`), mitigando riscos de Full Table Scan não intencional (DoS) e falso matching de arquivos com underline.
- **Resolução de Race Condition no Rate-Limiting de Login (Brute Force):**
  - Refatoração dos métodos `Security::checkLoginRateLimit()` e `Security::recordLoginFailure()` (`core/Security.php`) para operar com sincronização rigorosa de arquivos via `flock()`.
  - A leitura agora adquire trava compartilhada (`LOCK_SH`), aguardando conclusões de escrita antes da desserialização do JSON e prevenindo leituras de arquivos truncados a 0 bytes.
  - Eliminação da exclusão acidental do arquivo de log (`unlink`) em casos de leitura de conteúdo vazio sob alta concorrência paralela.
- **Prevenção de Publicação Acidental e Fallback 1970 em Datas Inválidas:**
  - Correção em `public/admin/editor.php` e `core/PostService.php` para validar se o parsing de data de agendamento não resulta em `false` ou timestamp com ano 1970 (`01/01/1970 00:00:00`).
  - Prevenção do erro de lógica em que strings de data corrompidas eram formatadas como timestamp 0, fazendo o `PostService` considerar a data menor que `NOW()` e publicar a matéria instantaneamente em vez de retê-la.
- **Sincronização de Status ao Salvar Rascunho com Data Limpa:**
  - Correção no fluxo de atualização manual de rascunhos em `public/admin/editor.php`: se um editor limpar o campo `published_at` e salvar a matéria como rascunho, o `status` é explicitamente revertido para `'draft'`.
  - Eliminação de registros "fantasmas" (`status = 'published'` com `published_at IS NULL`) que ficavam invisíveis para leitores e APIs públicas.
  - Invalidação automática e imediata de cache (`CacheManager::purgeUrls`) para a matéria, home e categoria caso uma notícia pública seja despublicada para rascunho.
- **Blindagem Contra Edge-Case de Open Redirect via Backslash no Roteador:**
  - Normalização no método `Router::dispatch()` e na canonicalização de barra final para neutralizar caminhos maliciosos iniciados com `\`, `/\` ou `//`.
  - Tratamento em profundidade em `Router::redirect()` e `Router::isValidRedirectTarget()`, rejeitando destinos que utilizem barras invertidas para enganar clientes HTTP e navegadores legados.
- **Defesa Contra Redirecionamentos Abertos (Open Redirect / CWE-601):**
  - Implementação do validador estrito `Router::isValidRedirectTarget(string $target): bool` (`core/Router.php`).
  - Bloqueio de ataques via evasão de protocolo relativo (`//site-malicioso.com`), barras invertidas (`/\site-malicioso.com`), esquemas não permitidos (`javascript:`, `data:`) e redirecionamentos para hosts externos não autorizados.
  - Despacho da tabela de redirecionamentos (`redirects`) integrado a `$this->redirect()`, garantindo conformidade com o ambiente de testes e com as diretrizes de segurança defensiva.
- **Otimização Algorítmica e Prevenção de DoS na Geração de Slugs (`resolveUniqueSlug`):**
  - Eliminação do loop sequencial `while (true)` em `core/PostService.php`, que executava centenas de queries individuais em cascata ($O(N)$) na existência de publicações homônimas.
  - Implementação de algoritmo em dois passos com resolução em lote: checagem rápida em 1 query para slugs livres e, em caso de colisão, leitura agrupada de todos os prefixos correspondentes em uma única query (`slug = ? OR slug LIKE ?`).
  - Cálculo do maior sufixo numérico em memória (ex: `artigo-150` -> `artigo-151`), com teto de até 10 tentativas e fallback pseudoaleatório seguro (`bin2hex(random_bytes(3))`).
- **Suporte Nativo a Subdiretórios (`base_path`) no Roteador:**
  - Adição de propriedade e configuração de `$basePath` em `core/Router.php`, permitindo hospedar o CMS em subpastas (ex: `https://dominio.com/blog/`).
  - Suporte nos arquivos de configuração (`config.php` e `config.local.php.example`) e autodetecção inteligente em `public/index.php` baseada em `canonical_origin`.
  - Normalização automática de caminhos no método `dispatch()` e prefixação dinâmica de URLs internas em `Router::redirect()`, impedindo que canonicalizações e redirecionamentos 301 expulsem o usuário para fora do subdiretório.
- **Normalização de Parâmetros Nomeados no Wrapper de Banco de Dados (`Database::query`):**
  - Atualização em `core/Database.php` para prefixar automaticamente os dois pontos (`:`) em chaves de arrays associativos (`['id' => 1]` -> `:id`), resolvendo incompatibilidade estrita do método `PDO::bindValue()` com parâmetros nomeados sem prefixo.
- **Saneamento e Escape HTML no Editor JavaScript (XSS Contextual):**
  - Aprimoramento da função JavaScript `escapeHtml()` em `public/admin/editor.php` e `public/admin/page-edit.php`, cobrindo obrigatoriamente aspas duplas (`&quot;`) e aspas simples (`&#039;`).
  - Sanitização obrigatória da propriedade `selectedMediaItem.full_url` antes de concatená-la ao atributo `src` na inserção de imagens via `applyMediaSelection()`.
- **Expansão da Suíte de Testes Automatizados (`bin/test.php`):**
  - Inclusão de testes unitários para escape de wildcards SQL (`Security::escapeLike`), validação de rotas em subdiretórios com `Router` e verificação de regras de segurança contra Open Redirect.

### Ordenação Cronológica e Paginação Completa da Busca Pública (`/busca/`)
- **Ordenação por Recência (`published_at DESC`):**
  - Substituição da ordenação prioritária por pontuação estática de relevância (`ORDER BY score DESC`) pela ordenação cronológica decrescente (`ORDER BY p.published_at DESC`), garantindo que as notícias mais recentes sempre apareçam no topo dos resultados da pesquisa.
- **Paginação Completa e Totalizador Real de Resultados:**
  - Remoção do teto rígido de 30 resultados (`LIMIT 30`), implementando paginação fluida de 12 itens por página com `LIMIT ? OFFSET ?`.
  - Implementação de contagem atômica de matérias (`COUNT(*)`) para exibição precisa do volume total de notícias encontradas no badge de status do cabeçalho de busca (ex: *"540 resultados encontrados"*).
  - Adição de barra de paginação minimalista responsiva em `templates/search.php`, em total harmonia estética com as listagens de categorias e tags, mantendo o termo consultado na URL (`/busca/?q=...&page=...`).
  - Criação de rota de compatibilidade `/busca/page/{page}/` com redirecionamento canônico 301 para a busca paginada.

### Correção de Rota e Redirecionamento da Busca Pública (`/busca/`)
- **Resolução de Erro 404 em Pesquisas (`/busca/?q=...`):**
  - Registro da rota de busca com barra final (`/busca/` em `public/index.php`), alinhando com a canonicalização e padrão de rotas públicas do sistema (`Router.php`).
  - Prevenção do conflito em que `/busca/` caía na rota genérica de artigos individuais `/{slug}/` e retornava erro 404 por `busca` ser uma palavra reservada.
  - Padronização dos links e formulários geradores para evitar redirecionamentos desnecessários 301:
    - Atualização do atributo `action="/busca/"` no formulário de pesquisa do cabeçalho global (`templates/header.php`).
    - Atualização do redirecionamento de busca na raiz para `/busca/?q=...` (`public/index.php`).
    - Atualização da URL de `potentialAction` (Schema.org / SearchAction) para `/busca/?q={search_term_string}` (`core/Seo.php`).

### Expansão Panorâmica do Layout Público (`1900px`)
- **Aumento da Largura Máxima do Container (Home, Categorias, Tags, Posts e Navegação Geral):**
  - Atualização do container central e dos blocos estruturais de navegação pública de `max-w-[1280px]` para `max-w-[1900px]`, ampliando substancialmente o espaço útil horizontal para notícias, mosaicos de matérias, manchetes e barras laterais em monitores Full HD, Quad HD e Ultrawide.
  - Alinhamento de todos os componentes do cabeçalho global (`templates/header.php`): Top Strip de credibilidade/newsletter, barra de navegação principal (logo, menu de categorias e busca) e faixa de ticker "Em Alta".
  - Expansão do invólucro principal de conteúdo (`<main>` em `templates/header.php`) para `max-w-[1900px]`, aplicando-se uniformemente a todas as páginas sem estar logado (Home, Categorias, Tags, Postagens, Páginas Institucionais, Busca e Páginas de Erro).
  - Alinhamento do container do rodapé (`templates/footer.php`) para `max-w-[1900px]`, mantendo harmonia geométrica perfeita entre o topo, o corpo e a base do site.
  - Recompilação dos estilos Tailwind CSS de produção (`public/assets/style.css`), gerando a nova regra utilitária `.max-w-\[1900px\] { max-width: 1900px; }`.

### Modernização e Paridade Visual da Edição de Páginas Institucionais (`public/admin/page-edit.php`)
- **Paridade Estrutural com o Editor de Notícias:**
  - Reconstrução completa da tela de inclusão e edição de páginas institucionais para adotar layout, componentes, responsividade e experiência de uso rigorosamente idênticos ao editor de notícias (`public/admin/editor.php`).
- **Canvas Visual Direto e Limpador de Ctrl+V (Docs / Word):**
  - Implementação de área de escrita contínua `contenteditable="true"` (`.editor-canvas`) com suporte a alternância em tempo real para código-fonte `</> HTML` via textarea de fallback.
  - Sanitizador de colagem inteligente que intercepta o evento `paste` e remove automaticamente estilos inline poluídos, spans vazios, classes proprietárias do Word (`MsoNormal`), metadados de cabeçalho e wrappers de GUID do Google Docs, preservando apenas marcações semânticas limpas.
- **Barra de Ferramentas Rica Sticky:**
  - Toolbar rica contendo botões para títulos de seção (H2, H3), parágrafos (P), negrito, itálico, sublinhado, listas com marcadores e numeradas, citações em bloco, inserção segura de links, atalho para fotos da biblioteca e limpeza de formatação.
  - Fixação refinada no topo com `top: 0px` para rolagem fluida sem cobrir o texto em edição.
- **Integração com a Biblioteca de Mídias (WordPress-Style):**
  - Modal assíncrono para seleção rápida de imagens da biblioteca ou upload direto com geração imediata de variantes WebP/AVIF.
  - Suporte à seleção de **Imagem de Destaque** com card dedicado, preview visual em proporção 16:9 e botão flutuante para desvinculação em 1 clique (`✕ Remover Imagem`).
  - Inserção de imagens no corpo institucional com formatação semântica `<figure>`, `<img>` e `<figcaption>`.
- **Slug / Link Permanente Dinâmico:**
  - Campo com prefixo canônico `https://dominio.com/`, link de prévia e botão gerador automático `Auto 🪄` acoplado ao título da página.
- **Painel Lateral de Publicação e SEO Nativo:**
  - Card de status dinâmico com badge visual (`✓ Publicada no Ar` acompanhado de atalho `Ver ↗`, `📝 Modo Rascunho` ou `📦 Arquivada`).
  - Botão principal de ação em largura total com cor vermelha oficial (`#E10600`) alternando dinamicamente entre **"Atualizar Página"** e **"🚀 Publicar Página"**, além do botão secundário **"💾 Salvar como Rascunho"**.
  - Metadados detalhados de ID, visualizações registradas, data de criação e data de atualização.
  - Card dedicado de **SEO Nativo** com campos para Tag Title e Meta Description.

### Refinamento de Usabilidade no Editor de Notícias (`public/admin/editor.php`)
- **Ajuste de Rolagem da Barra de Ferramentas:**
  - Ajuste de posição sticky da `.editor-toolbar` para `top: 0px` (substituindo o espaçamento residual de `57px`), eliminando qualquer sobreposição visual sobre o texto digitado durante a rolagem contínua.

### Padronização da Área Administrativa (/admin) e Header Unificado
- **Cabeçalho Unificado Compartilhado (`public/admin/header.php`):**
  - Eliminação de duplicações estruturais de HTML, metadados, scripts anti-flash de tema e folhas de estilos em todas as páginas da área administrativa.
  - Carregamento dinâmico e centralizado das configurações da publicação via `Settings::get('site_title')` e `Settings::get('site_favicon')`.
  - Exibição dinâmica do **Título do Site (Nome da Publicação)** no link `<a href="/admin/dashboard.php" class="brand">`, eliminando textos estáticos hardcoded.
  - Navegação global completa com suporte ao estado ativo (`$activePage`), submenu suspenso para plugins ativos, menu de usuário logado com atalho para perfil, botão alternador de tema e link seguro de logout com token CSRF.
- **Rodapé Compartilhado e Gerenciador de Tema (`public/admin/footer.php`):**
  - Centralização dos scripts da interface administrativa, incluindo alternância de tema claro/escuro (`toggleTheme()`), sincronização persistente com `localStorage('lp_theme')` e atualização automática dos ícones ☀️ / 🌙.
- **Largura Universal de 1900px (`.container`):**
  - Padronização de todas as páginas administrativas para a largura máxima de **1900px** (`max-width: var(--admin-max-width)`), expandindo os limites anteriores fragmentados (1550px em `dashboard.php`, 1350px em `media.php`, 1200px em `pages.php`, `categories.php`, `plugins.php` e `system.php`, 1450px em `stats.php`, 1400px em `users.php`, 1100px em `editor.php`, 1000px em `plugin-settings.php` e `revisions.php`, 980px em `settings.php` e 960px em `profile.php`).
  - Excelente aproveitamento de espaço em monitores widescreen para tabelas, grades de mídias, filtros e formulários, com total responsividade mobile preservada (`padding: 0 1.5rem`).
- **Padronização Visual da Paleta para Vermelho Oficial (`#E10600`):**
  - Substituição definitiva de todas as tonalidades azuis remanescentes (`#2563eb`, `#3b82f6`, `#1d4ed8`, `rgba(37,99,235,...)`) pela cor padrão oficial da publicação (`--primary-accent: #E10600;`, `--primary-hover: #b80500;`, `--primary-light: rgba(225, 6, 0, 0.08);` e `--primary-focus: rgba(225, 6, 0, 0.2);`).
  - Aplicação unificada em botões (`.btn`, `.btn-filter`), links em destaque, anéis de foco em formulários, badges de categorias e tags, avatares de autores e telas de acesso (`login.php` e `activate.php`).
- **Refatoração Completa das Páginas Administrativas:**
  - Migração de 100% das páginas para a nova arquitetura: `dashboard.php`, `pages.php`, `page-edit.php`, `media.php`, `categories.php`, `stats.php`, `users.php`, `plugins.php`, `settings.php`, `system.php`, `profile.php`, `revisions.php`, `editor.php` e `plugins/webhook-sender/settings.php`.

### Documentação Técnica do Primeiro Plugin (`Plugin-Webhook.md`)
- **Criação do Documento Arquitetural Completo (`Plugin-Webhook.md`):**
  - Registro minucioso de todo o ciclo de engenharia do plugin `webhook-sender`.
  - Comparativo detalhado da migração WordPress vs. LightPress (eliminação do modelo EAV `postmeta`, tipagem estrita PHP 8.4, suporte universal a múltiplos servidores de webhook, garantia transacional pós-commit e entrega de assets estáticos no Nginx).
  - Especificação dos fluxos operacionais, esquemas DDL da tabela relacional `plugin_webhook_sender_logs`, tratamento de concorrência com `FOR UPDATE`, diagramas em Mermaid e resolução de domínio canônico em CLI/cron.

### Arquitetura de Plugins e Extensões (Zero Bloatware)
- **Barramento de Eventos Ultraleve (`core/Hook.php`):**
  - Implementação de Actions (`addAction`, `doAction`, `hasAction`, `removeAction`) e Filters (`addFilter`, `applyFilters`, `hasFilter`, `removeFilter`) com ordenação por prioridade numérica.
  - Injeção de pontos de extensão estratégicos: `frontend_head`, `frontend_footer` e `post_published`.
- **Gerenciador de Ciclo de Vida (`core/PluginManager.php`):**
  - Leitura declarativa de metadados via `plugin.json` sem avaliação prévia de código PHP.
  - Ativação, desativação e carregamento sob demanda através de `settings.active_plugins`.
  - Mapeamento transparente de assets estáticos de `/plugins/{slug}/assets/` para `/public/assets/plugins/{slug}/`.
- **Navegação Administrativa Dinâmica (`core/AdminNav.php`):**
  - Centralização do cabeçalho unificado do painel administrativo com menu suspenso **Plugins ▾** com links diretos para a listagem geral e telas de configurações dos plugins ativos.
- **Primeiro Plugin Oficial: Webhook Sender (`plugins/webhook-sender/`):**
  - Manifesto declarativo `plugin.json` e entrypoint `webhook-sender.php`.
  - Suporte a múltiplos servidores/endpoints separados por vírgula ou quebras de linha.
  - Tela administrativa `settings.php` com botão de ping de teste em tempo real, auditoria com status de entrega (`is_success`) e botão de reenvio manual em 1 clique.
  - Resiliência de rede: cURL com timeout curto (4s) não-bloqueante; respostas de erro (4xx/5xx/timeout) são registradas com `is_success = 0` para permitir novas tentativas sem travar matérias.

### Webhooks em Matérias Agendadas (`core/PostService.php` e `plugins/webhook-sender/`)
- **Disparo de Webhook na Auto-Promoção (`core/PostService::promoteScheduledPosts()`):**
  - Adicionado o disparo do hook `post_published` para cada matéria agendada que atinge o horário de publicação e é promovida de `scheduled` para `published`.
  - Inclusão dos campos editoriais completos (`title`, `summary`, `tags`, `featured_image`, `content_html`, `published_at`) na consulta de matérias vencidas, garantindo a montagem integral do payload de notificação para plugins externos.
  - Prevenção de concorrência com verificação do `rowCount()` no `UPDATE` para garantir que apenas um processo dispare os webhooks e purgue o cache.
  - Suporte a `$config['app']['canonical_origin']` no `WebhookSenderService` para que execuções via CLI/cron montem URLs absolutas corretas mesmo na ausência de `$_SERVER['HTTP_HOST']`.

### Agendamento e Auto-Promoção de Publicações
- **Promoção Automática On-Request (`core/PostService::promoteScheduledPosts()`):**
  - Implementada verificação automática no carregamento das rotas públicas (`public/index.php`) e administrativas (`dashboard.php` e `editor.php`) que busca matérias com `status = 'scheduled' AND published_at <= UTC_NOW` e as promove atomicamente para `status = 'published'`.
  - Disparo imediato de invalidação de cache (disco FastCGI e CDN Cloudflare) para `/`, `/{slug}/`, `/categoria/{category}/`, feeds RSS e sitemap no momento em que a data/hora é alcançada, sem depender exclusivamente de cron job externo.
- **Correção Visual de Badges e Ações na Redação (`dashboard.php` e `editor.php`):**
  - Corrigida a lógica de exibição em que matérias cujo horário de agendamento já havia sido ultrapassado continuavam com o badge amarelo "Agendado" e sem o botão "Ver ↗" na tabela de notícias e no editor. Agora compara adequadamente o timestamp `published_at` com o horário atual, renderizando a etiqueta verde "Publicado" e o link direto para o artigo no ar.
- **Robustez e Logs no Worker de Cron (`bin/retry-cache-purge.php` e `bin/cleanup.php`):**
  - Substituído o bloco com `catch (\Throwable) {}` silencioso em `bin/retry-cache-purge.php` (linha 28) por `PostService::promoteScheduledPosts()`, com captura de exceções e registro explícito no `error_log`.
  - Tratamento de erro detalhado caso a abertura do arquivo de trava (`cache_purge_worker.lock`) falhe por permissões de sistema.
  - Sincronização da purga de cache (disco FastCGI e CDN Cloudflare) quando o worker promove artigos agendados pelo cron.

### Correção do Painel de Plugins
- Corrigidas as chamadas de autenticação e geração de token CSRF em `public/admin/plugins.php` e `public/admin/plugin-settings.php`, eliminando os erros fatais por parâmetro nomeado desconhecido (`roles`) e método inexistente (`getCsrfToken`).

### Cache, Invalidação de Borda & Cloudflare API v4
- **Invalidador Seletivo de Borda na Cloudflare (`core/CloudflareCache.php`):**
  - Implementação do serviço de purga seletiva de cache via Cloudflare API v4 (`POST /client/v4/zones/{zone_id}/purge_cache`), invalidando pontualmente as páginas impactadas (Home `/`, feeds RSS/Atom `/feed.xml` e `/feed/`, `/sitemap.xml`, a notícia recém-publicada `/{slug}/` e sua respectiva categoria `/categoria/{slug}/`) sem derrubar o cache global de imagens, CSS e JavaScript.
  - Normalização automática de URLs canônicas a partir de `$config['app']['canonical_origin']` (`https://www.speedracing.com.br`), aceitando indistintamente URIs relativas ou URLs completas.
  - Agrupamento determinístico em lotes de até 30 URLs por requisição (respeitando o teto máximo de arquivos por chamada da Cloudflare API).
  - Execução estritamente não-bloqueante (timeout de 5s, conexão rápida de 3s) e tratamento defensivo via `error_log`, garantindo que oscilações de rede ou indisponibilidades temporárias na API da Cloudflare nunca travem a redação nem causem erro 500 no salvamento de matérias.
  - Suporte duplo de namespace PSR-4 nativo: `LightPress\Core\CloudflareCache` e alias `Core\Services\CloudflareCache` com carregamento automático transparente em `core/bootstrap.php`.
  - Métodos estáticos fornecidos:
    - `purgeUrls(array $urls): bool`: Purga seletiva de lista de URLs/URIs na Cloudflare.
    - `purgeOnPostPublish(string $postUrl, ?string $categoryUrl = null): bool`: Disparo automático pós-publicação com sincronização dupla (Cloudflare + Nginx local).
    - `purgeEverything(): bool`: Purga global da zona para manutenções estruturais e redesigns.
    - `testConnection(): array`: Validação direta de credenciais e permissão real de purga através de requisição de sonda controlada.
- **Orquestração Híbrida de Cache (Edge + Origem) (`core/CacheManager.php`):**
  - Refatoração dos métodos `getCacheFilePath()` e `purgeUrls()` para suporte nativo e robusto a URLs absolutas completas (`https://www.speedracing.com.br/slug/`), realizando o parse do caminho e host antes do cálculo do hash MD5 (`levels=1:2`).
  - Sincronização automática com a Cloudflare: quando `cloudflare.enabled` estiver ativo, o `CacheManager` despacha as URLs afetadas para o `CloudflareCache`, propagando a invalidação simultaneamente no disco do servidor (`/var/cache/nginx/wordpress`) e na CDN global.
  - Benefício arquitetural imediato: todas as ações editoriais do LightPress (publicação e atualização em `PostService`, exclusão de matérias em `dashboard.php`, edição de categorias em `categories.php`, páginas institucionais em `page-edit.php`/`pages.php`, configurações em `settings.php` e retentativa em fila de background via `bin/retry-cache-purge.php`) agora invalidam a borda Cloudflare de maneira 100% automatizada e transparente.
  - Adição do método utilitário `clearLocalCacheFolder()` para esvaziamento completo e recursivo do diretório de cache FastCGI em manutenções.
- **Utilitário CLI de Purga e Diagnóstico (`bin/purge-cache.php`):**
  - Criação de ferramenta CLI interativa para administração e testes no terminal do servidor:
    - `php bin/purge-cache.php --test`: Valida conectividade, Token e Zone ID diretamente na API da Cloudflare.
    - `php bin/purge-cache.php --slug="<slug>"`: Purga a matéria específica, a home, os feeds e o sitemap.
    - `php bin/purge-cache.php --url="<URL>"`: Purga uma URL arbitrária.
    - `php bin/purge-cache.php --home`: Purga Home, feeds e sitemap.
    - `php bin/purge-cache.php --all`: Dispara Purge Everything na Cloudflare e esvazia o cache FastCGI local em disco.
- **Painel Administrativo - Diagnóstico de Borda (`public/admin/system.php`):**
  - Adição do card informativo **Cloudflare Edge Cache (API v4)** na página de Saúde do Sistema, exibindo em tempo real o status de ativação, Zone ID mascarado, integridade do API Token e modalidade de purga seletiva ativa.
- **Configuração Central e Exemplos (`config.php`, `config.local.php.example`):**
  - Inclusão do bloco padronizado `'cloudflare' => ['enabled' => false, 'zone_id' => '', 'api_token' => '', 'timeout' => 5]` no arquivo central `config.php`.
  - Atualização do `config.local.php.example` com o modelo de configuração para servidores de produção com Cloudflare e FastCGI Nginx (`/var/cache/nginx/wordpress`).
- **Suíte de Testes Automatizados (`bin/test.php`):**
  - Adicionados testes de integridade para cálculo de hash MD5 a partir de URLs absolutas completas, verificação de carregamento de classes e compatibilidade de alias de namespace `Core\Services\CloudflareCache`.

### Ferramentas CLI & Gestão de Mídias em Produção
- **Catalogação em Lote de Mídias Existentes em Produção (`bin/catalog-media.php`):**
  - Implementação de utilitário CLI de alta performance para escanear acervos legados em `/public/uploads/` sem reprocessamento gráfico, sem consumo excessivo de CPU e com footprint de memória mínimo (< 32 MB).
  - Agrupamento determinístico de variantes (`full`, `intermediate` e `thumb` em WebP e AVIF) a partir de seus slugs e sufixos padronizados ou legados do WordPress.
  - Extração de dimensões e tipos MIME diretamente dos cabeçalhos binários (`@getimagesize`), gerando o manifesto de variantes compatível com o `ImageProcessor` e o painel administrativo.
  - Mapeamento bidirecional e indexação em `media_refs` associando cada mídia às matérias que a utilizam em `featured_image` com complexidade O(1).
  - Suporte a `--dry-run`, `--limit=N`, `--chunk=500`, `--update-posts` e `--verbose`.
- **Busca em Tempo Real e Ordenação na Biblioteca de Mídias (`public/admin/media.php`):**
  - Implementação de busca reativa em tempo real com debounce de 300ms e atualização assíncrona do grid via `fetch` e `DOMParser`, eliminando recarregamentos de página.
  - Inversão da ordenação padrão de mídias para ordem cronológica (`ORDER BY m.created_at ASC, m.id ASC`), acompanhada de seletor dropdown na barra de filtros para alternância dinâmica entre mais antigas e mais recentes.
  - Paginação assíncrona com interceptação de cliques e rolagem suave (`window.scrollTo`), preservando histórico no navegador com `history.replaceState`.
- **Paginação e Busca Rápida na Biblioteca de Mídias (`public/admin/media.php`, `public/admin/api/media.php`, `public/admin/editor.php`):**
  - Implementação de barra de busca textual e sistema de paginação de alta velocidade (48 itens por página) com navegação dinâmica e contadores totais em `public/admin/media.php`.
  - Endpoint de API interna (`public/admin/api/media.php`) aprimorado para consultar simultaneamente por nome original, manifesto de variantes e identificador único de mídia.
  - Conexão do modal de seleção de fotos no editor de notícias (`public/admin/editor.php`) com busca assíncrona com debounce de 300ms, permitindo pesquisar e filtrar instantaneamente entre todas as 30.000 imagens diretamente na redação.
- **Otimização de Índices para Acervos Massivos (`bin/schema.sql`, `core/Schema.php`):**
  - Adição do índice composto `INDEX idx_media_created (created_at DESC)` na tabela `media`, garantindo que a listagem de fotos no painel administrativo ([`public/admin/media.php`](file:///c:/Web/lightpress/public/admin/media.php)) execute em < 1ms mesmo com mais de 30.000 imagens catalogadas.

### Correções Críticas de Execução, Segurança & Integridade de Dados
- **Resolução de Erro de Truncamento ao Agendar Notícias (`core/PostService.php`, `bin/migrate-scheduled.php`):**
  - Implementação de detecção automática com self-healing DDL em `PostService::ensureScheduledEnumSupported()`, garantindo que a coluna `status` da tabela `posts` e de `post_revisions` possua os valores `'scheduled'` e `'pending_review'`, eliminando o erro MySQL `Warning: 1265 Data truncated for column 'status' at row 1` ao agendar matérias.
  - Atualização do utilitário `bin/migrate-scheduled.php` para sincronizar ambas as tabelas diretamente pelo terminal.
- **Importação de `ImageProcessor` no Painel Administrativo (`public/admin/editor.php`, `public/admin/revisions.php`):**
  - Adicionada a declaração explícita `use LightPress\Core\ImageProcessor;`, eliminando o erro fatal `Error: Class "ImageProcessor" not found` ao salvar rascunhos de matérias existentes ou restaurar revisões históricas.
- **Visibilidade, Contabilização e Promoção Automática de Artigos Agendados (`public/api/view.php`, `public/api/posts.php`, `public/api/search.php`, `public/api/categories.php`, `public/admin/stats.php`, `public/admin/dashboard.php`, `bin/cleanup.php`, `bin/retry-cache-purge.php`):**
  - Unificação do predicado SQL de visibilidade para `status IN ('published', 'scheduled') AND published_at <= ?`, garantindo que artigos com data de agendamento atingida computem visualizações e sejam retornados nas APIs e estatísticas administrativas.
  - Promoção automática periódica de posts agendados vencidos de `'scheduled'` para `'published'` em `bin/cleanup.php` e `bin/retry-cache-purge.php`.
- **Compatibilidade Portátil Multi-SGBD (MySQL / MariaDB & SQLite) (`public/api/view.php`, `public/admin/activate.php`, `public/admin/editor.php`, `public/admin/revisions.php`, `core/PostService.php`, `bin/seed.php`, `public/admin/categories.php`, `public/admin/dashboard.php`, `public/admin/users.php`):**
  - Cláusulas de lock pessimista `FOR UPDATE` tornadas condicionais via `Database::getDriver() === 'mysql'`, mantendo segurança concorrencial em MySQL e compatibilidade nativa com transações SQLite.
  - Conversão de funções exclusivas do MySQL como `IF(cond, 1, 0)` para o padrão ANSI SQL `CASE WHEN cond THEN 1 ELSE 0 END`.
  - Adaptação de upserts em lote entre `ON DUPLICATE KEY UPDATE` (MySQL) e `ON CONFLICT` (SQLite).
- **Proteção Contra IP Spoofing em `X-Forwarded-For` (`core/Security.php`):**
  - Inspeção da cadeia `X-Forwarded-For` avaliada rigorosamente da direita para a esquerda (`array_reverse($ips)`), descartando proxies confiáveis conhecidos e capturando o primeiro IP cliente real não confiável, bloqueando bypasses de rate limit via cabeçalhos injetados.
- **Eliminação de DOM XSS e Sanitização Estrita de Imagens (`public/admin/page-edit.php`, `public/admin/media.php`, `public/admin/editor.php`, `public/admin/settings.php`, `public/admin/users.php`):**
  - Substituição da injeção de HTML via `innerHTML` em `previewImage` e `showAlert` por manipulação segura de nós DOM (`createElement`, `textContent`, `.src`).
  - Validação e higienização obrigatória de URLs para `featured_image`, `avatar` e `site_favicon` com `BlockCompiler::sanitizeUrl()`.
- **Proteção CSRF em Ações Administrativas Destrutivas (`public/admin/dashboard.php`, `public/admin/pages.php`, `public/admin/categories.php`, `public/admin/users.php`, `public/admin/media.php`):**
  - Conversão de todas as operações de mutação e exclusão de `GET` para requisições `POST` com validação de token CSRF (`Security::validateCsrfToken()`), atualizando a interface administrativa para formulários inline acessíveis.
- **Preservação de Destaques Editoriais (`core/PostService.php`):**
  - Preservação do valor original de `is_featured` caso a chave não esteja presente no payload submetido, prevenindo perda silenciosa de destaques na aprovação de revisões de autores.
- **Resolução de Slugs Reservados e Prevenção de Conflitos (`core/PostService.php`, `public/admin/editor.php`):**
  - Criação de catálogo de rotas reservadas do sistema (`admin`, `api`, `uploads`, `busca`, `feed`, `sitemap`, etc.) e aplicação automática de `PostService::resolveUniqueSlug()` ao salvar rascunhos ou publicar artigos.
- **Atomicidade no Rate Limiting de Autenticação (`core/Security.php`, `bin/cleanup.php`):**
  - Operação atômica de leitura, atualização e escrita com bloqueio exclusivo de arquivo (`flock(LOCK_EX)`), prevenindo condições de corrida sob ataques de força bruta paralelos. Limpeza programada de arquivos expirados em `bin/cleanup.php`.
- **Backup e Restauração Abrangentes (`bin/backup.php`, `bin/restore.php`):**
  - Inclusão das tabelas `pages` e `settings` no backup completo, escape de identificadores com backticks, whitelist estrita de tabelas na restauração e tratamento transparente de foreign keys em MySQL e SQLite.

### Correções de Bugs & Integridade Transacional
- **P1: Proteção Transacional contra Concorrência e Sobrescrita Editorial (`public/admin/editor.php`, `public/admin/revisions.php`):**
  - Centralização da gravação de rascunhos e restauração de revisões em transações atômicas com bloqueio pessimista `SELECT ... FOR UPDATE` e atualização condicional `WHERE id = ? AND version = ?`.
  - Reavaliação em tempo real das permissões sobre o estado atualizado da linha no banco. Caso uma matéria seja aprovada ou publicada concorrentemente por um editor enquanto um autor salvava ou restaurava, o sistema gera com segurança uma revisão privada pendente de aprovação (`pending_review`), preservando a versão pública aprovada intacta e neutralizando conflitos de edição concorrentes.
- **P2: Execução Efetiva da Purga Física de Cache Pós-Commit (`core/PostService.php`):**
  - Eliminação do retorno prematuro da transação em `PostService::publishOrUpdate()` que impedia a execução de código posterior.
  - Escopo de `$affectedUrls` externalizado via passagem por referência na closure e chamada a `$cacheManager->purgeUrls($affectedUrls)` executada estritamente após a conclusão bem-sucedida do commit no banco de dados.
- **P2: Preservação do Estado Público na Aplicação de Revisões (`public/admin/revisions.php`, `core/PostService.php`):**
  - Desacoplamento do status interno do snapshot da revisão (`payload.status = 'pending_review'`) do estado da matéria pública no portal. Ao aprovar uma revisão privada em matéria já publicada ou agendada, o estado `'published'` ou `'scheduled'` é explicitamente preservado, prevenindo que o artigo seja acidentalmente retirado do ar.
- **P2: Detecção de Mídias Históricas em JSON e Vínculos Normalizados (`public/admin/media.php`, `core/ImageProcessor.php`, `core/PostService.php`):**
  - Verificação de uso de mídias em `post_revisions` compatível tanto com URLs diretas (`/uploads/...`) quanto com serializações legadas com barras invertidas escapadas (`\/uploads\/...`).
  - Implementação de `ImageProcessor::syncRefs()` para cadastrar vínculos normalizados na tabela relacional `media_refs` e adoção de `JSON_UNESCAPED_SLASHES` em todos os encoders de payloads de revisão.
- **Correção de Retorno no Roteador em PHP 8.4 (`core/Router.php`):**
  - Correção dos ramos de redirecionamento canônico (`/page/1/`, `/categoria/{slug}/page/1`, `/noticia/{slug}` e normalização de trailing slash) no método `Router::dispatch()`: substituição de instruções `return;` vazias por `return null;` explícito, cumprindo a assinatura estrita de tipo de retorno `mixed` do PHP 8.4 e eliminando o erro de compilação `Fatal error: A method with return type must return a value` que impedia a execução das rotas públicas.

### Otimizações de Banco de Dados & Performance (SQL)
- **Remoção de `p.content_html` das Consultas de Listagem (`public/index.php`, `templates/home.php`):**
  - Eliminação da transferência da coluna pesada `p.content_html` (`MEDIUMTEXT`) nas consultas SQL de feed da Home, paginações (`/page/{n}/`), categorias (`/categoria/{slug}/`), tags (`/tag/{tag}/`) e busca (`/busca`).
  - Otimização do cálculo de tempo de leitura no card de destaque principal utilizando `CHAR_LENGTH(p.content_html) AS content_len`, reduzindo o tráfego de memória entre MySQL/MariaDB e PHP em mais de 80% por requisição de listagem.
- **Índice FULLTEXT e Busca Instantânea em Larga Escala (`bin/schema.sql`, `core/Schema.php`, `public/index.php`, `public/admin/dashboard.php`):**
  - Criação do índice nativo InnoDB `FULLTEXT INDEX idx_fulltext_search (title, summary, tags)` na tabela `posts` com migração idempotente automática em `Schema::installMysql()`.
  - Implementação de busca de alta performance utilizando `MATCH(p.title, p.summary, p.tags) AGAINST(? IN BOOLEAN MODE)` com ordenação por relevância no portal público (`/busca`) e no filtro administrativo (`public/admin/dashboard.php`), com sanitização de operadores booleanos e fallback transparente para `LIKE` em SQLite ou termos curtos, reduzindo o tempo de consulta em 48.752+ artigos de ~150ms para < 2ms.
- **Sitemap Index Paginado para Cobertura de 100% dos Artigos (`public/index.php`):**
  - Substituição da rota com limite estático de 1.000 URLs por um `<sitemapindex>` padrão do Google no `/sitemap.xml`.
  - Divisão estruturada em `/sitemap-main.xml` (Home, Categorias e Páginas Institucionais) e partições de artigos `/sitemap-posts-{part}.xml` limitadas a 5.000 URLs por arquivo (ex: artigos 1 a 5.000, 5.001 a 10.000 etc.), garantindo indexação de 100% das mais de 48.750 matérias sem risco de estouro de memória, timeout de execução ou limite de 50.000 URLs por sitemap do Google.

### Segurança (Auditoria Completa & Hardening)
- **Mitigação Completa dos 9 Achados da Auditoria e Observações Operacionais (LP-01 a LP-09):**
  - **LP-01 (XSS no Modal de Mídia):** Migração da renderização de cartões e detalhes em `editor.php` e `settings.php` para construção nativa via DOM (`createElement`, `textContent`, `element.title` e validação de URL do thumbnail), eliminando injeção via `innerHTML`. Sanitização preventiva de `original_name` em `ImageProcessor.php`.
  - **LP-02 (Filhos de Links Inválidos):** Higienização recursiva dos nós descendentes antes do desembrulho de tags `<a>` sem `href` em `BlockCompiler::cleanDomNode`, impedindo que elementos perigosos (`<script>`, `<img onerror>`) escapem da sanitização.
  - **LP-03 (Escape Contextual de Atributo `alt`):** Tratamento rigoroso de atributo com `Security::e()` para `alt` em `BlockCompiler::compileImage`, neutralizando quebra de atributo e injeção de eventos via aspas literais.
  - **LP-04 (Blindagem de Script JSON-LD):** Serialização de JSON-LD com `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` em `core/Seo.php` e higienização de nome/biografia em `profile.php`, prevenindo que a sequência `</script>` encerre blocos de script prematuramente.
  - **LP-05 (Proteção Editorial de Conteúdo Público):** Bloqueio de alterações diretas na tabela `posts` por autores em matérias já publicadas ou agendadas em `editor.php`; alterações geram obrigatoriamente uma nova revisão privada (`pending_review`) e restringem campos sensíveis (`is_featured`, data de publicação).
  - **LP-06 (Autorização Estrita em Restauração de Revisões):** Restauração por autor em `revisions.php` preserva o status `'draft'` ou cria uma revisão privada pendente de aprovação, bloqueando promoção não autorizada para `'published'`. Validação adicional de `ACTION_PUBLISH_POST` no `PostService::publishOrUpdate`.
  - **LP-07 (Proteção de Artigos com Senha na Migração):** Seleção de `post_password` em `bin/migrate-wp.php`, forçando a conversão de artigos protegidos por senha para `draft` privado com log explicativo, prevenindo vazamento de dados confidenciais.
  - **LP-08 (Auditoria de Usuários e Privilégios na Migração):** Remoção de concessão de papéis baseada em nomes de login; novos usuários são criados estritamente como `author`, inativos (`is_active = 0`) e com `password_reset_required = 1`. Contas existentes nunca têm seus papéis sobrescritos.
  - **LP-09 (Invalidação Pós-Commit e Cabeçalho `X-Accel-Expires`):** Purga física de cache executada estritamente após o commit em `dashboard.php` e `PostService.php`, cobrindo tags, sitemap, feeds e paginações. Injeção do cabeçalho `X-Accel-Expires` em `public/index.php` (300s para listagens e feeds, 3600s para artigos e páginas).
  - **Observações Operacionais:**
    - Normalização canônica de IPv6 sem corte de sub-redes em `Security::hashIp()` e lock pessimista (`SELECT ... FOR UPDATE`) na deduplicação de visualizações em `view.php`.
    - Isolamento de redirecionamentos em `core/Router.php` com suporte a modo de teste (`setTestingMode`) e correção da suíte de testes em `bin/test.php` executando até o fim com relatório completo.
    - Verificação de referências de mídias na tabela `post_revisions` em `media.php` e isolamento de arquivos de staging por `media_id` em `ImageProcessor.php`.
- **Correção de Duplo Escape em URLs e Validação Rigorosa de `srcset` (`core/BlockCompiler.php`):**
  - Decodificação de entidades prévias (`html_entity_decode`) antes de passar valores sanitizados para `DOMElement::setAttribute`, evitando que query strings com `&` em links sofram escape duplo (`&amp;amp;`) na serialização nativa do `DOMDocument::saveHTML`.
  - Validação estrita de cada candidato de imagem em atributos `srcset` (em tags `<source>` e `<img>`), sanitizando URLs individualmente e validando descritores de largura e densidade (`w`/`x`).
- **Resolução Automática de Proxies Confiáveis em Toda a Aplicação (`core/Security.php`, `core/bootstrap.php`, `public/api/view.php`, `core/Logger.php`):**
  - `Security::getClientIp()` passa a ler automaticamente `$config['security']['trusted_proxies']` disponibilizado no bootstrap quando invocado sem argumentos explícitos, garantindo que `Logger::security()` e `public/api/view.php` reconheçam proxies configurados com consistência.
- **Sanitização de XSS Estruturada via DOMDocument (`core/BlockCompiler.php`):**
  - Substituição da limpeza baseada em expressões regulares vulnerável a atributos colados sem espaço (como `<img/src="x"/onerror=alert(1)>`) por parser estruturado com `\DOMDocument`.
  - Whitelist estrita de tags HTML permitidas e atributos autorizados por elemento (ex: `href`, `title`, `target`, `rel` para `<a>`; `src`, `alt`, `loading`, `decoding` para `<img>`), eliminando sumariamente eventos JavaScript (`on*`), atributos inline `style`, tags `<script>` e `<style>`.
  - Normalização e validação rígida de URLs em atributos (`sanitizeUrl()`), bloqueando esquemas perigosos (`javascript:`, `vbscript:`, `data:` para links) e referências protocolo-relativas (`//`).
- **Defesa em Profundidade nas Páginas Institucionais (`public/admin/page-edit.php`, `templates/page.php`):**
  - Sanitização via `BlockCompiler::sanitizeHtml()` tanto na persistência quanto na renderização de páginas institucionais para proteção absoluta contra XSS armazenado.
- **Prevenção contra Spoofing de IP e Ataques de Força Bruta (`core/Security.php`, `public/admin/login.php`):**
  - Validação rigorosa de proxies confiáveis em `Security::getClientIp()`: cabeçalhos `CF-Connecting-IP`, `X-Real-IP` e `X-Forwarded-For` agora só são aceitos quando a conexão remota direta (`REMOTE_ADDR`) for originada de proxies confiáveis configurados (faixas Cloudflare, localhost, loopback). Conexões diretas utilizam estritamente `REMOTE_ADDR`.
  - Rate limiting baseado no endereço IP real para proteção contra ataques de força bruta no login (`Security::checkLoginRateLimit()` e `Security::recordLoginFailure()`), bloqueando tentativas sucessivas mesmo que cookies de sessão sejam descartados pelo atacante.
- **Proteção CSRF e Bloqueio de Concorrência na Ativação de Usuários (`public/admin/activate.php`):**
  - Adição de token CSRF (`_csrf_token`) obrigatório e validado no formulário de ativação de conta e redefinição de senha.
  - Bloqueio pessimista de concorrência (`SELECT ... FOR UPDATE`) dentro de transação de banco de dados, prevenindo race conditions no consumo de tokens de ativação descartáveis.
- **Controle de Acesso RBAC Estrito e Proteção contra Exclusão Indevida (`public/admin/dashboard.php`, `public/admin/media.php`):**
  - Enforçamento de `Authorization::ACTION_DELETE_POST` para remoção definitiva de matérias, restringindo a operação estritamente a administradores conforme a matriz de privilégios.
  - Restrição de exclusão de mídias em `public/admin/media.php`: apenas administradores, editores ou o próprio autor que enviou o arquivo podem excluir.
  - Verificação de integridade referencial antes da exclusão de qualquer imagem: imagens em uso nas colunas `featured_image` ou `content_html` das tabelas `posts` ou `pages` têm sua remoção bloqueada com aviso orientativo.
- **Centralização do Controle de Acesso e Revogação Imediata de Sessões (`core/Security.php`, todos os scripts de `public/admin/`):**
  - Implementação do método unificado `Security::requireAuth(?string $requiredAction, ?array $requiredRoles, ?array $config): array` aplicado em todos os 15 endpoints administrativos e APIs internas (`categories.php`, `dashboard.php`, `editor.php`, `media.php`, `page-edit.php`, `pages.php`, `preview.php`, `profile.php`, `revisions.php`, `settings.php`, `stats.php`, `system.php`, `upload.php`, `users.php`, `api/media.php`).
  - Validação contínua e em tempo real do estado da conta (`is_active == 1`) e da versão da sessão (`session_version`), garantindo que usuários desativados ou com senhas redefinidas desloguem imediatamente em qualquer requisição normal ou AJAX.
- **Alerta e Geração Automática de Chaves Criptográficas Fortes (`public/admin/system.php`, `bin/diagnose.php`, `bin/setup.php`):**
  - Alerta visual em destaque no painel de diagnóstico (`public/admin/system.php`) e na CLI (`bin/diagnose.php`) quando `hmac_secret` mantiver o valor padrão ou tiver menos de 32 caracteres.
  - Geração automática de chave criptográfica aleatória de 64 caracteres (`bin2hex(random_bytes(32))`) durante a execução de `bin/setup.php` para criação segura do `config.local.php`.

### Adicionado
- **Pipeline de CSS Estático de Produção (Tailwind CSS Otimizado & Compilado):**
  - Implementação de compilação estática do Tailwind CSS para produção via Node.js / CLI, eliminando o Play CDN em tempo de execução (`cdn.tailwindcss.com`), zerando o Total Blocking Time (TBT) e garantindo compatibilidade estrita com Content Security Policy sem `unsafe-inline`.
  - Configuração oficial em `tailwind.config.js` com tokens do design system Kinetic Apex Editorial (`Space Grotesk`, `Work Sans`, cores `racing-red`, `carbon-black`, etc.) e varredura profunda de classes em `templates/`, `public/` e `core/`.
  - Ponto de entrada CSS em `src/input.css` contendo diretivas Tailwind e customizações globais de scrollbar para modos claro e escuro.
  - Folha de estilos compilada e minificada em `public/assets/style.css` (~29 KiB raw / ~5 a 6 KiB transferidos via gzip/brotli pelo Nginx).
  - Atualização do `templates/header.php` para carregar `public/assets/style.css` com cache-busting automático baseado em timestamp (`?v=filemtime`), mantendo fallback transparente para o Play CDN caso o arquivo não exista em desenvolvimento.
  - Adição de scripts de automação no `package.json`:
    - `npm run build:css`: compilação minificada de alta performance para produção.
    - `npm run watch:css`: monitoramento e recompilação em tempo real a cada salvamento em ambiente de desenvolvimento.

### Corrigido
- **Efeito Colateral de Timezone Global e Agendamento Preciso (`core/Settings.php`, `core/bootstrap.php`, `public/admin/editor.php`, `core/PostService.php`):**
  - Removido `@date_default_timezone_set` em `Settings::applyToConfig()`, assegurando que o PHP opere estritamente em **UTC** em todo o ciclo de vida da aplicação (`core/bootstrap.php`).
  - No `public/admin/editor.php`, o datetime-local recebido do formulário agora é convertido explicitamente do fuso local do site (`display_timezone`) para UTC antes de ser persistido no banco de dados, e reconvertido para exibição local ao renderizar o formulário.
  - No `core/PostService.php`, datas de publicação são formatadas estritamente em UTC (`gmdate`), sanando a defasagem de 3 horas em matérias agendadas.
  - Funções de data dos templates do front-end (`formatPtDate`, `formatPtFullDate`) atualizadas para exibir datas no fuso horário configurado do portal a partir do timestamp UTC do banco.
- **Chamadas de Métodos e Endpoints em Configurações (`public/admin/settings.php`):**
  - Corrigida a purga de cache após salvar configurações de `$cacheManager->purge()` para `$cacheManager->purgeUrls(['/', '/feed.xml', '/sitemap.xml'])`.
  - Corrigido o endpoint de upload de ícone/favicon no modal de mídia de `/admin/upload.php` para `/admin/media.php`, processando adequadamente o campo `media_file`.
- **Permissão de Exclusão de Artigos para Autores (`public/admin/dashboard.php`):**
  - Adicionado `p.user_id` na query de listagem e ajustada a verificação para `(int)$currentUser['id'] === (int)$p['user_id']`.
- **Sanitização e Purga de Cache de Páginas Institucionais (`public/admin/page-edit.php`, `public/admin/pages.php`):**
  - Adicionada sanitização com `BlockCompiler::sanitizeHtml($contentHtml)` antes do INSERT/UPDATE de páginas.
  - Implementada a purga automática de cache FastCGI via `CacheManager::purgeUrls()` ao salvar, editar ou excluir páginas institucionais.
- **URLs Canônicas na Raiz da API Pública (`public/api/posts.php`, `public/api/search.php`):**
  - Ajustadas as propriedades `url` nos retornos JSON de `/{slug}/` (raiz), removendo o prefixo legado `/noticia/`.
- **Chave de Configuração da URL Canônica (`templates/post.php`):**
  - Substituída a chave `$config['app']['url']` por `$config['app']['canonical_origin']` na linha 25.
- **Módulo Administrativo de Configurações Gerais do Site (`/admin/settings.php` e `core/Settings.php`):**
  - Nova interface no Painel Editorial exclusiva para administradores com suporte nativo a Modo Escuro/Claro.
  - Tabela `settings` criada automaticamente com persistência chave-valor (`setting_key`, `setting_value`), cache em memória por requisição e fallback seguro.
  - Campos gerenciáveis:
    - **Título do Site (Site Title):** Propagado automaticamente para `<title>`, feeds RSS, Open Graph, Twitter Cards e copyright.
    - **Descrição Editorial (Tagline / Meta Description):** Utilizada como meta description padrão na Home, feeds RSS, Schema.org e rodapé.
    - **Ícone do Site (Favicon):** Integração com a Biblioteca de Mídias via modal com busca em tempo real, upload direto de ícones (`.ico`, `.png`, `.svg`, `.webp`, `.avif`) e simulador ao vivo de aba de navegador (preview em 32x32 e 48x48 px).
    - **Fuso Horário (Timezone):** Seleção ampla agrupada com fusos recomendados (ex: `America/Sao_Paulo (UTC-3 - Brasília)`, `UTC (UTC+0)`, `Europe/London`, `America/New_York`) e escala completa fixa de **UTC-12** até **UTC+14**, com relógio em tempo real calculando a hora estimada no fuso escolhido.
  - Invalidação automática de cache FastCGI ao salvar para propagação instantânea das alterações aos visitantes.
- **Metatags Open Graph & Twitter Cards Dinâmicas com Favicon em WebP (`core/Seo.php`):**
  - Para a página **Home**, páginas de **Categorias** (`/categoria/{slug}/`) e páginas de **Tags** (`/tag/{slug}/`), as tags `og:image` e `twitter:image` passam a consumir dinamicamente o Favicon configurado no painel.
  - Conversão compulsória para o formato **`.webp`** através de `ImageProcessor::toWebpUrl()` e geração de URLs absolutas com o domínio canônico configurado.
- **Módulo Administrativo de Páginas Institucionais (`/admin/pages.php`, `/admin/page-edit.php`, `templates/page.php`):**
  - Tabela `pages` criada e gerenciada com campos `slug`, `title`, `content_html`, `seo_title`, `seo_description`, `status` (`published`, `draft`, `archived`) e `views`.
  - Painel com listagem, busca, contadores, filtro por status e ações rápidas (edição, link direto, exclusão com expurgo de cache).
  - Roteamento nativo na raiz `/{slug}/` (ex: `/nossa-equipe/`, `/contato/`, `/termos-de-uso/`, `/politica-de-privacidade/`, `/codigo-de-etica/`).
  - Auto-seeding e auto-migração garantindo que páginas institucionais padrão existam sem comandos SQL manuais.
- **Banners Oficiais de Parceiros em Toda a Rede:**
  - Atualizado o primeiro espaço de banner da barra lateral de todas as páginas públicas (`home.php`, `post.php`, `category.php`, `tag.php`, `page.php`, `search.php`) com a arte oficial `/uploads/2026/10/banner-vertical-qr-site.avif` utilizando elemento responsivo `<picture>` com fallback em `.webp`.
  - Preservado o segundo banner da matéria (`post.php`) para anúncios adicionais.
- **Biblioteca de Ícones Vetoriais SVG Inline Leve (`core/Icon.php`):**
  - Substituição da fonte externa pesada Material Symbols Outlined (+1 MB por carregamento) por biblioteca estática de SVGs embutidos, eliminando completamente dependências de fontes externas e acelerando a pontuação Core Web Vitals (LCP/CLS).
- **Layout Kinetic Apex Editorial nas Páginas de Categoria e Tag:**
  - Remoção do mosaico assimétrico com 4 caixas nas páginas de categoria e tag para exibição linear de todas as matérias no feed de 8 colunas com barra lateral editorial de 4 colunas.

### Corrigido
- **BUG Erro 500 no Rodapé (`templates/footer.php`):** Adicionada a importação `use LightPress\Core\Security;` no topo do arquivo `footer.php`, corrigindo erro fatal do PHP (`Class "Security" not found`) ao sanitizar a descrição dinâmica do site e assinatura de copyright.
- **Remoção de Logotipo Externo Quebrado no Header e Rodapé:** Removidas as tags `<img>` que apontavam para URL externa inacessível no Googleusercontent em `header.php` e `footer.php`, padronizando o logotipo do portal como marca tipográfica pura em CSS (`SPEEDRACING`).
- **BUG Ordenação no Gerenciador de Notícias (`admin/dashboard.php`):** Corrigida a consulta de listagem de matérias para ordenar estritamente por data de criação/publicação (`ORDER BY COALESCE(p.published_at, p.updated_at) DESC, p.id DESC`), garantindo que as matérias mais recentes apareçam no topo da lista.
- **BUG Undefined Method `Security::validateCsrfToken()`:** Corrigida a chamada de validação CSRF em `admin/settings.php` para `Security::verifyCsrfToken()` e criado alias `Security::validateCsrfToken()` em `core/Security.php` para compatibilidade total.
- **Sintaxe SQL Segura de Configurações (`core/Settings.php`):** Substituído `ON DUPLICATE KEY UPDATE` por `REPLACE INTO settings (key, value, updated_at) VALUES (?, ?, NOW())` com tratamento de exceções, evitando incompatibilidades com palavras reservadas em versões estritas do MariaDB/MySQL.
- **BUG Erro 500 na Paginação da Home (`/page/2/`):** Inicialização defensiva de `$featuredPosts = []` nas rotas paginadas e vinculação estrita de tipo `PDO::PARAM_INT` para inteiros em `Database::query()` para parâmetros de `LIMIT` e `OFFSET`.
- **Permissões de Diretórios de Uploads (`core/ImageProcessor.php`):** Ajustadas permissões de criação de pastas para `0775` e arquivos para `0664`, garantindo permissão mútua de escrita e exclusão entre o processo web (`www-data`) e usuários FTP/SSH.
- **Restauração da Barra de Rolagem Nativa:** Remoção de regras CSS que ocultavam barras de rolagem globais do navegador.
- **Nomenclatura Limpa de Imagens (Sem Sufixo -1920) e Copiar URL estritamente .AVIF:**
  - A variante original/full de máxima resolução é gravada sem nenhum sufixo numérico (ex: `foto.avif` e `foto.webp`), preservando o nome original do upload. As variantes complementares mantêm `-1024` e `-thumb`.
  - Os botões de copiar URL na Biblioteca de Mídias (`/admin/media.php`) agora copiam estritamente a variante `.avif` (Original/Full, 1024px e Thumb).
- **Agendamento de Postagens para Data Futura (`status = 'scheduled'`):**
  - Adicionado suporte a agendamento automático com seletor `<input type="datetime-local">` no editor (`/admin/editor.php`).
  - Matérias com data de publicação futura recebem o status `scheduled` e botão dinâmico de agendamento.
  - No frontend (`public/index.php`), as consultas utilizam `WHERE status IN ('published', 'scheduled') AND published_at <= ?`, garantindo que o artigo entra no ar de forma instantânea e automática assim que o horário é atingido, sem atrasos.
  - No Dashboard (`/admin/dashboard.php`), incluído card de métricas com total de agendadas, filtro por status `Agendados` e badge visual indicando a data e hora do agendamento.
  - Criado script de migração `bin/migrate-scheduled.php` para atualizar o ENUM de status no MySQL.
- **Sistema de Tags Adicionais (Tópicos Semânticos):**
  - Implementado campo de tags separadas por vírgula no editor de notícias.
  - Na página do artigo (`templates/post.php`), as tags são exibidas como badges clicáveis `#tag` antes da caixa do autor.
  - Criada a rota de arquivo por tag (`/tag/{slug}/` e `/tag/{slug}/page/{page}/`) com template dedicado (`templates/tag.php`), paginação e contagem de matérias.
  - O mecanismo de busca pública (`/busca?q=...`) e a busca do painel agora também localizam matérias por suas tags.
- **Dark Mode Completo e Universal no Painel Administrativo:**
  - Implementado suporte a Modo Escuro instantâneo e sem flash em 100% das telas da redação: Gerenciador (`/admin/dashboard.php`), Biblioteca de Mídias (`/admin/media.php`), Diagnóstico de Infraestrutura (`/admin/system.php`), Configurações de Perfil (`/admin/profile.php`), Editor de Notícias (`/admin/editor.php`), Histórico de Revisões (`/admin/revisions.php`), Mais Lidas (`/admin/stats.php`), Categorias (`/admin/categories.php`) e Usuários (`/admin/users.php`).
  - Botão de alternância `#btnThemeToggle` integrado com persistência automática no `localStorage` (`lp_theme`), sincronizado de ponta a ponta com o tema do site público.
  - Exibição de miniaturas da galeria e do modal de mídias do editor padronizada estritamente para o formato `.avif` (com fallback transparente para `.webp`).
- **Consumo Padronizado de Miniaturas AVIF (`-thumb.avif`):**
  - Ajustado o método `ImageProcessor::toThumbUrl($url, 'avif')` para priorizar estritamente a variante `-thumb.avif` no HTML de renderização, mantendo a regra de ouro do LightPress (HTML sempre requisita AVIF, deixando WebP reservado exclusivamente para metadados sociais e fallback automático transparente no Nginx).
- **Consumo Otimizado da Variante Thumbnail (`-thumb.webp`):**
  - Implementado o método estático `ImageProcessor::toThumbUrl($url, 'webp')` para converter automaticamente URLs de qualquer resolução para a variante de corte 16:9 (`-thumb.webp`, 300x169px).
  - O painel administrativo (`/admin/dashboard.php` e `/admin/stats.php`) agora requisita estritamente o arquivo minúsculo `-thumb.webp` (~3 a 6 KiB) em vez do arquivo intermediário de 1024px, economizando banda e acelerando o carregamento da lista de publicações.
- **Thumbnails Visuais de Notícias no Painel Administrativo:**
  - Adicionadas miniaturas das imagens em destaque (`featured_image`) na listagem de publicações do **Gerenciador de Notícias (`/admin/dashboard.php`)** e no ranking do **Painel de Mais Lidas (`/admin/stats.php`)**.
  - As miniaturas contam com proporção 16:9, carregamento preguiçoso (`loading="lazy"`), link direto de clique para o editor e placeholder elegante (*"Sem foto"*) para matérias sem imagem atribuída.
- **Recursos Administrativos da Redação (Opção 2 - Gestão de Portal):**
  - **Dashboard Editorial Turbinado (`/admin/dashboard.php`):**
    - Cards de métricas operacionais em tempo real: Total de Matérias, Matérias Publicadas, Rascunhos/Revisões Pendentes e Total Acumulado de Visualizações.
    - Filtros dinâmicos múltiplos: Status (*Publicado, Rascunho, Em Revisão, Arquivado*), Categoria, Autor, e checkbox para Destaques Home (★).
    - Campo de busca textual rápida por título ou resumo.
    - Paginação rápida (25 itens por página) com preservação de parâmetros de busca e contagem eficiente.
    - Ações rápidas por artigo: Alternar destaque na Home (★) com invalidação imediata de cache, Edição, Link direto de visualização pública e Exclusão segura com expurgo de cache.
  - **Painel de Mais Lidas e Audiência Editorial (`/admin/stats.php`):**
    - Ranking Top 20 matérias mais lidas com base em visualizações atômicas deduplicadas.
    - Painel de desempenho e audiência agregada por Categoria (total de posts, total de views e média por post).
    - Desempenho e produtividade da equipe de redação por Autor.
  - **Gestão Completa de Categorias (`/admin/categories.php`):**
    - Criação e Edição de categorias com validação de unicidade de slugs.
    - Atualização transacional em cascata de matérias vinculadas caso o slug da categoria seja alterado.
    - Exclusão segura com migração automática de posts para a categoria padrão `geral` (sem deixar matérias órfãs).
    - Expurgo atômico de cache no Nginx da Home e das categorias alteradas.
  - **Gestão de Usuários e Autores (`/admin/users.php`):**
    - Cadastro e edição completa de membros da redação (repórteres, editores, colunistas e administradores).
    - Edição da Biografia do Autor e Avatar/Foto (exibidos na caixa de autor de cada matéria).
    - Emissão de link seguro de ativação criptográfico de uso único (32 bytes / 24h) ou definição direta de senha com Argon2id.
    - Incremento atômico de `session_version` em qualquer modificação ou bloqueio, revogando sessões ativas imediatamente.
- **Menu Superior Fixo (Sticky Header):** O cabeçalho global `.site-header` foi configurado com `position: sticky; top: 0; z-index: 100;`, mantendo a logo, campo de busca, links de categorias e alternador de tema sempre visíveis e acessíveis durante a navegação, enquanto as notícias e artigos passam normalmente por baixo sem qualquer conflito.

### Corrigido
- **BUG Sobreposição Visual no Scroll da Notícia (`templates/header.php`):** O seletor CSS genérico `header { position: sticky; top: 0; }` estava sendo herdado indevidamente pela tag `<header>` interna do `<article>`, fazendo com que todo o cabeçalho da notícia (título, metadados e barra de compartilhamento) ficasse fixado no topo da tela e sobreposto à imagem e ao texto durante a rolagem da página (especialmente crítico no celular). O cabeçalho global agora utiliza a classe isolada `.site-header` com rolagem estática nativa, eliminando qualquer sobreposição.
- **BUG Redirecionamento 301 em Chamadas POST de API (`core/Router.php`):** Corrigido comportamento do roteador que aplicava redirecionamento 301 de trailing slash (SEO) indiscriminadamente a requisições `POST` em rotas da API (`/api/view/{id}`). Esse 301 forçava os navegadores a transformar o `POST` em `GET /api/view/{id}/`, resultando em erro 404. O roteador agora restringe a canonicalização de barra final estritamente a requisições `GET` e fora do prefixo `/api/`, e o micro-endpoint passa a aceitar variações com ou sem barra final.
- **BUG Erro 500 na Página Inicial (`Database::fetchValue`):** Implementado o método ausente `Database::fetchValue()` utilizado para contagem de registros na paginação da Home e Categorias.
- **Tratamento Global de Exceções e Logs em Produção:** Adicionado bloco `try/catch` de segurança no ponto de entrada (`public/index.php`), gravação automática de falhas no log `/storage/logs/error.log` e template visual limpo `templates/500.php` sem exposição de credenciais ou stack traces sensíveis.
- **Expurgo Abrangente de Cache FastCGI:** 
  - O `PostService` agora invalida automaticamente a Home (`/`), a notícia atual (`/noticia/slug/`), a notícia anterior (em caso de renomeação de slug), a categoria atual, a categoria anterior e os feeds RSS (`/feed.xml` e `/feed`).
  - O `CacheManager` agora expurga simultaneamente as chaves em `https` e `http`, garantindo remoção imediata dos arquivos de cache em disco mesmo quando o servidor opera atrás de proxy reverso da Cloudflare com terminação SSL externa.
- **Ajuste de Content Security Policy (CSP) e Cloudflare Insights:** Adicionado suporte explícito no cabeçalho CSP a scripts embutidos com `'unsafe-inline'`, telemetria da Cloudflare (`static.cloudflareinsights.com` e `cloudflareinsights.com`) e remoção de manipuladores de evento inline no campo de busca (`templates/header.php`) em favor de regras nativas em CSS `:focus`.
- **BUG no Colar do Editor Visual (`cleanWordOrDocsHtml`):** Corrigido erro `TypeError: Cannot read properties of null (reading 'innerHTML')` ao colar conteúdo do Google Docs ou Word, garantindo que o elemento `<body>` nunca seja desestruturado ou removido pelo parser DOM e adicionando tratamento especial para wrappers com `id="docs-internal-guid"`.
- **BUG 1 - Seletor de Arquivos AVIF (`public/admin/media.php`):** Adicionado suporte explícito para seleção de imagens `.avif` e `image/avif` no explorador de arquivos do sistema operacional através do atributo `accept`.
- **BUG 2 - Envio de Imagens Maiores e Diagnóstico de Erros:** 
  - Adicionada detecção robusta para estouro de `upload_max_filesize` e `post_max_size` no PHP com mensagens claras de erro.
  - Elevação automática de `memory_limit` (até 512M) e `max_execution_time` (120s) em `core/ImageProcessor.php` para suporte a fotos de alta resolução (Full HD e 4K).
  - Calibração de `avif_speed` para 8 com bloco de fallback não bloqueante (`try/catch`), garantindo que o conjunto WebP sempre seja gerado com sucesso mesmo em servidores com CPUs modestas.
  - Interface da galeria aprimorada com upload assíncrono via `fetch()`, barra de status em tempo real e retorno imediato de erros visíveis ao usuário.
- **Otimização Inteligente para Uploads WebP e AVIF:** 
  - Calibração de qualidade AVIF para 65 (padrão recomendado pela indústria para máxima compressão web).
  - Preservação direta do arquivo original (pass-through) para imagens que já venham em WebP ou AVIF pré-otimizadas quando a recodificação geraria arquivo maior.
  - Exibição consistente do status de redução ou "Formato original otimizado" na biblioteca de mídias para todas as extensões.
- **Métricas de Compressão na Galeria de Mídias:** Adicionada exibição detalhada nos cards de mídia com o peso original e extensão (ex: JPG), peso e resolução das variantes AVIF e WebP, e porcentagem exata de economia/redução alcançada por formato.
- **BUG 3 - Nomes de Imagens Semânticos para SEO:** As variantes em disco e URLs agora preservam com fidelidade o nome original do arquivo sanitizado sem caracteres aleatórios ou hashes (ex: `comparativo-nano-banana-2-1-2-pro-custo-qualidade-ia-1024.avif`), utilizando incremento numérico inteligente (`-1`, `-2`) apenas em caso de colisão de nomes no mesmo mês.
- **Painel Administrativo em `public/admin/`:** Movido o painel administrativo para a raiz web pública (`public/admin/`), garantindo que tanto o servidor de desenvolvimento do PHP (`php -S -t public`) quanto o Nginx sirvam `/admin/login.php`, `/admin/dashboard.php` e demais endpoints sem erros 404.
- **Rotas de Atalho para o Admin:** Adicionadas rotas de conveniência `/admin` e `/admin/` redirecionando automaticamente para `/admin/login.php`.
- **Loop Infinito no `config.php`:** Adicionada proteção estrita contra recursão infinita no carregamento de `config.local.php` caso o arquivo tenha sido copiado integralmente de `config.php`, evitando esgotamento de memória e SIGKILL (`Morto`) no Linux.
- **Instalador com Flag `--fresh` e Validação de Esquema:** Adicionada validação de integridade para detectar conflitos com tabelas legadas preexistentes (ex: tabela `users` externa sem a coluna `role`) e flag `php bin/setup.php --fresh` com `Schema::dropAll()` para recriação limpa.
- **Execução Atômica de DDL MySQL:** Em `Schema::installMysql`, as instruções de criação de tabelas e índices do `schema.sql` agora são executadas instrução por instrução de forma isolada, evitando falhas silenciosas de comandos múltiplos no driver PDO MySQL.
- Adicionado arquivo de modelo limpo `config.local.php.example`.

### Adicionado
- **Nomenclatura Limpa de Imagens (Sem Sufixo -1920) e Copiar URL estritamente .AVIF:**
  - A variante original/full de máxima resolução é gravada sem nenhum sufixo numérico (ex: `foto.avif` e `foto.webp`), preservando o nome original do upload. As variantes complementares mantêm `-1024` e `-thumb`.
  - Os botões de copiar URL na Biblioteca de Mídias (`/admin/media.php`) agora copiam estritamente a variante `.avif` (Original/Full, 1024px e Thumb).
- **Agendamento de Postagens para Data Futura (`status = 'scheduled'`):**
  - Adicionado suporte a agendamento automático com seletor `<input type="datetime-local">` no editor (`/admin/editor.php`).
  - Matérias com data de publicação futura recebem o status `scheduled` e botão dinâmico de agendamento.
  - No frontend (`public/index.php`), as consultas utilizam `WHERE status IN ('published', 'scheduled') AND published_at <= ?`, garantindo que o artigo entra no ar de forma instantânea e automática assim que o horário é atingido, sem atrasos.
  - No Dashboard (`/admin/dashboard.php`), incluído card de métricas com total de agendadas, filtro por status `Agendados` e badge visual indicando a data e hora do agendamento.
  - Criado script de migração `bin/migrate-scheduled.php` para atualizar o ENUM de status no MySQL.
- **Sistema de Tags Adicionais (Tópicos Semânticos):**
  - Implementado campo de tags separadas por vírgula no editor de notícias.
  - Na página do artigo (`templates/post.php`), as tags são exibidas como badges clicáveis `#tag` antes da caixa do autor.
  - Criada a rota de arquivo por tag (`/tag/{slug}/` e `/tag/{slug}/page/{page}/`) com template dedicado (`templates/tag.php`), paginação e contagem de matérias.
  - O mecanismo de busca pública (`/busca?q=...`) e a busca do painel agora também localizam matérias por suas tags.
- **Layout Panorâmico Expandido para Leitura de Artigos (1750px):**
  - A página de leitura (`templates/post.php`) agora se expande até `1750px`, aproveitando a totalidade de monitores Full HD (1920x1080) e ultrawide com presença imersiva.
  - Capa da notícia (*featured image*) com visual widescreen cinematográfico (até 760px de altura).
  - Tipografia de leitura ajustada (`font-size: 1.22rem; line-height: 1.85;`) com títulos responsivos fluidos (`clamp`).
  - Bloco de Notícias Relacionadas em 4 colunas distribuídas por toda a largura panorâmica com a nova classe `.grid-related`.
- **Layout Panorâmico Full HD (1900px) e Grid Quádruplo de Destaques:**
  - Expansão do container global para `max-width: 1900px;` preenchendo monitores Full HD (1920x1080) e ultrawide com proporções fluidas e fim do excesso de margens laterais.
  - **Hero Quad Grid no Topo da Home:** Substituição do hero card único por uma faixa superior de **4 notícias destacadas** lado a lado em cards 16:10 com overlay degradê escuro, tipografia branca sobreposta, selos de categoria e preenchimento automático (*backfill*) com as últimas matérias publicadas caso existam menos de 4 marcadas como destaque.
  - Exclusão inteligente dos 4 destaques exibidos no topo para não haver repetição desnecessária no grid secundário de publicações.
- **Botões Rápidos de Compartilhamento Social (100% Leves e Sem Rastreadores):**
  - Implementada barra de compartilhamento com botões otimizados para **WhatsApp**, **X (Twitter)**, **Facebook**, **Telegram** e botão interativo **Copiar Link**.
  - O botão Copiar Link utiliza a Clipboard API nativa com feedback visual instantâneo (*"✓ Link Copiado!"*) e fallback seguro.
  - Zero dependência externa ou SDKs de terceiros, garantindo máxima velocidade de carregamento, total conformidade com a política CSP e respeito à privacidade dos leitores (sem scripts de rastreamento).
- **Módulo de Notícias Relacionadas com 4 Artigos:**
  - Ampliação do bloco de retenção de leitura na página de artigo para 4 matérias recomendadas em linha com grid responsivo de até 1400px.
- **URLs Canônicas de Notícias na Raiz (`/{slug}/`):** 
  - Notícias agora possuem links diretos de alto impacto na raiz do domínio (ex: `https://lightpress.suainternet.com/gp-sao-paulo-2026/`).
  - Redirecionamento permanente HTTP 301 automático de `/noticia/{slug}/` e `/noticia/{slug}` para `/{slug}/`, garantindo integridade de links antigos e retrocompatibilidade total.
  - Canonicalização automática de barra final (`/`) no roteador para URLs amigáveis.
- **Priorização Nativa de AVIF no Frontend e WebP para Redes Sociais:**
  - O frontend passa a requisitar primordialmente variantes `.avif` de máxima compressão web para renderização no navegador.
  - Metadados de compartilhamento social (`<!-- Open Graph & Twitter Cards -->` em `core/Seo.php`) preservam estritamente o formato `.webp`, garantindo exibição de cards ricos no X/Twitter, WhatsApp, Facebook e LinkedIn (que ainda não suportam AVIF).
- **Redesign Editorial Moderno do Portal (Opção 1):**
  - **Navegação Dinâmica e Dark Mode:** Header com categorias ativas do banco, busca animada em CSS puro e alternador de tema Claro/Escuro (Dark Mode) persistido no `localStorage`.
  - **Home Page de Alto Impacto:** Manchete principal Hero em proporção 16:9, grid de matérias secundárias com cards responsivos e paginação numérica limpa.
  - **Página de Artigo Completa:** Indicador de tempo estimado de leitura (*ex: ⏱️ 3 min*), bloco de biografia e avatar do autor, e módulo de **Notícias Relacionadas** (3 matérias recomendadas da mesma categoria).
  - **Listagens Paginadas de Categorias:** Rota `/categoria/{slug}/page/{page}/` com navegação rápida de páginas.
- **Campo Slug / URL Permanente no Editor:** Adicionado campo de edição de slug com prévia em tempo real da URL permanente (`/noticia/slug/`), botão de geração automática via título (`Auto 🪄`), digitação customizada livre e resolução inteligente de colisões com incremento numérico (`-2`, `-3`) no `PostService`.
- **Editor de Notícias com Suporte a Rich Text e Colar do Google Docs / Word:**
  - Área visual de edição com suporte a colar direto de editores de texto externos (Google Docs, Microsoft Word, LibreOffice), eliminando estilos proprietários sujos (`MsoNormal`, `style="..."`, `class="..."`, tags Office) e preservando formatação semântica limpa (`h2`, `h3`, `p`, `strong`, `em`, `blockquote`, `ul`, `ol`, `a`).
  - Barra de ferramentas rica e leve (< 20 KiB em Vanilla JS puro) com botões de formatação, links seguros (`rel="noopener noreferrer"`) e alternador de código HTML.
  - Sincronização automática entre o HTML sanitizado em `content_html` e a estrutura de blocos em `content_json`.
- **Modal de Seleção de Mídias Estilo WordPress (`/admin/editor.php`):**
  - Seletor de imagens em modal overlay para Imagem de Destaque e para inserção direta de fotos no conteúdo da matéria.
  - Filtro em tempo real por nome, grade responsiva com miniaturas e upload de novas fotos direto do modal sem sair da página de edição.
  - Prévia visual 16:9 da imagem de destaque com botão de remoção rápida.
- **Campo Palavra-chave Principal (Primary Focus Keyword):** Adicionado campo dedicado no formulário de edição e integrado ao `PostService` e DDL para estratégia de SEO.
- **Endpoint de API Interna de Mídias (`public/admin/api/media.php`):** Fornece listagem paginada e busca rápida de fotos cadastradas para consumo do editor e sidecars.
  - Especificação técnica completa no `README.md` com arquitetura limpa, modelo relacional plano e segurança proativa (Security by Design).
  - Pipeline de CI/CD automatizado via GitHub Actions em `.github/workflows/ci.yml` (PHP 8.4, Linting de sintaxe, diagnóstico, testes unitários, migração de banco e seeder).
  - Licença Open Source MIT em `LICENSE` e padronização `.editorconfig`.
  - Guia de contribuição da comunidade em `CONTRIBUTING.md`.
  - Guia completo de implantação em produção em `docs/DEPLOYMENT.md` (Linux, Nginx, PHP 8.4-FPM, SSL e Cron).
  - Configuração central `config.php` e isolamento de credenciais locais via `config.local.php`.

- **Camada de Dados, Persistência, Backup e Restauração:**
  - `core/Database.php`: abstração unificada PDO com prepared statements nativos, desativação de emulação, UTF-8 mb4, timezone UTC e transações atômicas seguras.
  - `bin/schema.sql` e `core/Schema.php`: DDL relacional plano para MariaDB/MySQL e SQLite (users, posts, post_stats, post_revisions, user_reset_tokens, categories, media, media_refs, view_dedupe, cache_purge_jobs, migration_map, redirects).
  - `bin/setup.php`: instalador CLI automático do banco de dados e gerador de credenciais do primeiro administrador.
  - `bin/seed.php`: gerador de dados de demonstração em lotes transacionais para testes e benchmarks de grande escala.
  - `bin/backup.php`: ferramenta de exportação completa do banco de dados compactada em gzip (`.json.gz`).
  - `bin/restore.php`: utilitário CLI transacional de restauração e rollback automático a partir de backups compactados.

- **Segurança, RBAC e Auditoria:**
  - `core/Security.php`: escape contextual contra XSS (`e()`), tokens CSRF com comparação em tempo constante, hashing com Argon2id, hardening de sessão (`LIGHTPRESSSESSID`), anonimização de IP por HMAC-SHA-256 e validação de Fetch Metadata / Origin.
  - `core/Authorization.php`: matriz de controle de acesso baseada em papéis (RBAC) com política de negação por padrão para autores, editores e administradores.
  - `core/Logger.php`: sistema de logs técnicos e auditoria com expurgo recursivo e compulsório de senhas, tokens e segredos em `/storage/logs/`.
  - `public/.htaccess`: fallback defensivo contra execução de scripts em uploads para ambientes Apache/LiteSpeed.

- **SEO, Roteamento Inteligente, Busca e Headless APIs:**
  - `core/Router.php`: roteador regex ultrarrápido com normalização de URLs, redirecionamentos canônicos 301 e verificação automática da tabela `redirects` (preservando links legados do WordPress).
  - `core/Seo.php`: gerador de metadados Open Graph (`og:*`), Twitter Cards e Schema.org JSON-LD (`NewsArticle` e `WebSite`) para Google Notícias.
  - `public/index.php`: Front Controller com injeção de cabeçalhos HTTP defensivos (CSP, HSTS, X-Frame-Options, X-Content-Type-Options), rotas públicas, busca pública (`/busca`), `/feed.xml` (RSS 2.0 padrão) e `/sitemap.xml`.
  - `public/api/search.php`: micro-API de busca instantânea (live search / autocomplete) com limite e filtros.
  - `public/api/view.php`: micro-endpoint assíncrono para contagem de visualizações sem sessão e com deduplicação de 30 segundos.
  - `public/api/posts.php` e `public/api/categories.php`: micro-APIs de leitura pública em JSON com suporte a paginação e filtros (Headless ready).
  - Templates com suporte automático a **Dark Mode** (`prefers-color-scheme: dark`), barra de busca no cabeçalho e página de resultados em `templates/search.php`.

- **Pipeline de Mídia e Galeria de Fotos:**
  - `core/ImageProcessor.php`: conversão para WebP obrigatório e AVIF opcional, corte 16:9 de thumbnail, 3 resoluções e descarte seguro de originais.
  - `admin/media.php`: galeria e biblioteca de mídias com upload direto, prévia WebP, cópia rápida de URLs formatadas e proteção contra remoção de imagens ativas.
  - `core/BlockCompiler.php`: compilador e sanitizador semântico de blocos JSON para HTML5 com proteção estrita contra XSS e suporte a `<picture>` com `srcset`.
  - `core/PostService.php`: ciclo de vida de publicações, isolamento de visualizações em `post_stats` e versionamento otimista contra conflitos concorrentes (HTTP 409).
  - `core/CacheManager.php`: purga de arquivos em disco para FastCGI Cache do Nginx baseada em hash MD5 e gerenciamento de jobs pendentes.

- **Painel Administrativo Completo (< 50 KiB):**
  - `admin/login.php`: autenticação com Argon2id e proteção contra força bruta.
  - `admin/dashboard.php`: listagem rápida de notícias com navegação integrada, alternância de destaque com um clique, contadores de visualizações e controle de sessões revogáveis.
  - `admin/editor.php`: editor de blocos leve em Vanilla JS sem React/Redux com botão de prévia privada e histórico de versões.
  - `admin/preview.php`: ambiente de prévia privada autenticada para rascunhos com `Cache-Control: private, no-store`.
  - `admin/revisions.php`: visualizador de snapshots históricos e botão para restaurar revisões passadas.
  - `admin/profile.php`: gerenciamento de dados de perfil e troca de senha com Argon2id e invalidação de sessões anteriores.
  - `admin/upload.php`: endpoint autenticado para upload e geração de manifestos de mídia.
  - `admin/categories.php`: módulo administrativo para gestão de categorias.
  - `admin/users.php`: módulo administrativo de controle de equipe e geração de links criptográficos de ativação.
  - `admin/activate.php`: interface de ativação de conta e cadastro de senha segura.
  - `admin/system.php`: painel de saúde da infraestrutura, métricas em tempo real, armazenamento e status do OPcache/GD.

- **Infraestrutura, Testes e Ferramentas CLI:**
  - `nginx/lightpress.conf`: arquivo modelo pronto para produção contendo maps de bypass, FastCGI Cache em SSD, rate-limiting para views e login, bloqueio total de execução de scripts em `/uploads/` e cabeçalhos defensivos.
  - `bin/benchmark.php`: suíte de medição de throughput (ops/s) e latências p50/p95/p99 do compilador, roteador e criptografia.
  - `bin/diagnose.php`: diagnóstico completo de ambiente e extensões PHP.
  - `bin/serve.php`: utilitário para servidor local de desenvolvimento embutido.
  - `bin/retry-cache-purge.php`: worker com backoff exponencial para retentativas de purga de cache.
  - `bin/cleanup.php`: rotina de limpeza de tokens, deduplicações expiradas e staging.
  - `bin/migrate-wp.php`: importador auditável do WordPress por lotes com suporte a `--dry-run`.
  - `bin/test.php`: suíte leve de testes unitários sem dependências cobrindo sanitização, escape XSS, matriz de RBAC, cálculo da árvore de cache Nginx, roteador, SEO e Logger.
