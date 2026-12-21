<?php
declare(strict_types=1);

/**
 * Script CLI idempotente para cadastrar os slugs das páginas do tema `suainternet`
 * na tabela `pages` do LightPress sem alterar arquivos do core.
 *
 * Uso: php themes/suainternet/install-pages.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require dirname(__DIR__, 2) . '/core/bootstrap.php';

use LightPress\Core\CacheManager;
use LightPress\Core\Database;
use LightPress\Core\ObjectCache;
use LightPress\Core\Schema;
use LightPress\Core\ThemeManager;

Schema::ensurePagesTable();
ThemeManager::syncThemeAssets('suainternet', __DIR__);

$pagesToSeed = [
    [
        'slug' => 'jornadas',
        'title' => 'Plataforma de Acompanhamento Temporário de Jornadas',
        'seo_title' => 'Jornadas - Acompanhamento Temporário em Tempo Real',
        'seo_description' => 'Compartilhe seu trajeto por link temporário e acompanhe em tempo real no celular, PC ou Smart TV sem instalar apps.',
    ],
    [
        'slug' => 'servicos',
        'title' => 'Serviços Especializados',
        'seo_title' => 'Serviços de Otimização de Sites, Core Web Vitals e Segurança Web | SuaInternet.COM',
        'seo_description' => 'Site lento ou vulnerável? Otimização PageSpeed 90+ no celular, blindagem Cloudflare/Nginx, modernização de legado com IA e migração para LightPress.',
    ],
    [
        'slug' => 'portfolio',
        'title' => 'Portfólio & Casos de Sucesso',
        'seo_title' => 'Portfólio - Projetos e Casos de Sucesso',
        'seo_description' => 'Casos reais em WebRTC, IA, automação, blockchain e otimização de alta performance.',
    ],
    [
        'slug' => 'ferramentas',
        'title' => 'Ferramentas Online Gratuitas',
        'seo_title' => 'Ferramentas Online Gratuitas - Conversor, Upscaler IA e Segurança',
        'seo_description' => 'Ferramentas gratuitas direto no navegador: Conversor JPG/WebP/AVIF, Upscaler com IA, Gerador de Senhas e Melhorador de Prompts.',
    ],
    [
        'slug' => 'contato',
        'title' => 'Contato & Orçamentos',
        'seo_title' => 'Fale Conosco - Solicite um Orçamento',
        'seo_description' => 'Entre em contato com a equipe SuaInternet.COM para consultoria, desenvolvimento web e soluções de IA.',
    ],
    [
        'slug' => 'conversor-jpg-webp',
        'title' => 'Conversor de Imagens WebP, AVIF, JPG e PNG',
        'seo_title' => 'Conversor JPG para WebP e AVIF Grátis Online (Em Lote, Sem Upload)',
        'seo_description' => 'Converta JPG e PNG para WebP/AVIF direto no navegador com privacidade total. Reduza até 80% do peso das imagens e melhore o LCP do seu site.',
    ],
    [
        'slug' => 'upscaler-imagem',
        'title' => 'Upscaler de Imagens com IA 2x e 4x',
        'seo_title' => 'Upscaler de Imagens com IA Online Gratuito (2x e 4x)',
        'seo_description' => 'Amplie e restaure imagens com Real-ESRGAN diretamente no navegador via WebGPU ou WebAssembly.',
    ],
    [
        'slug' => 'gerador-de-senhas-seguras',
        'title' => 'Gerador de Senhas Seguras',
        'seo_title' => 'Gerador de Senhas Fortes e Seguras Online',
        'seo_description' => 'Crie senhas fortes e aleatórias localmente no seu navegador com total privacidade.',
    ],
    [
        'slug' => 'melhorador-de-prompts',
        'title' => 'Melhorador de Prompts com IA',
        'seo_title' => 'Melhorador de Prompts Grátis (ChatGPT, Claude e Gemini) | Melhore Seu Prompt em 1 Clique',
        'seo_description' => 'Cole seu rascunho e melhore seu prompt automaticamente com IA. Ferramenta 100% gratuita, sem cadastro, com score de qualidade e sugestões prontas para copiar.',
    ],
    [
        'slug' => 'otimizacao-core-web-vitals',
        'title' => 'Otimização de Performance Web & Core Web Vitals',
        'seo_title' => 'Otimização Core Web Vitals e PageSpeed 90+ no Mobile | Site Rápido Sem Mudar Design',
        'seo_description' => 'Site lento perdendo vendas? Eliminamos gargalos de LCP, INP e CLS para garantir nota verde no Google sem alterar seu design nem quebrar pixels.',
    ],
    [
        'slug' => 'criacao-de-sites-para-advogados',
        'title' => 'Criação de Sites para Advogados',
        'seo_title' => 'Criação de Sites para Advogados e Escritórios Jurídicos',
        'seo_description' => 'Sites jurídicos de alta autoridade em conformidade com o Provimento 205/2021 da OAB e LGPD.',
    ],
    [
        'slug' => 'criacao-de-sites-para-medicos',
        'title' => 'Criação de Sites para Médicos',
        'seo_title' => 'Criação de Sites para Médicos e Clínicas de Saúde',
        'seo_description' => 'Sites médicos de alta conversão em conformidade com normas do CFM, CODAME e SEO local.',
    ],
    [
        'slug' => 'modernizacao-de-legado-com-ia',
        'title' => 'Modernização de Legado com IA',
        'seo_title' => 'Modernização de Sistemas Legados com Inteligência Artificial',
        'seo_description' => 'Migre sistemas antigos para arquiteturas modernas, seguras e escaláveis com apoio de IA e testes automatizados.',
    ],
    [
        'slug' => 'nossa-jornada-full-throttle-esports',
        'title' => 'Case Study: Full Throttle eSports',
        'seo_title' => 'Case Study Full Throttle eSports - Web3 e Automobilismo Virtual',
        'seo_description' => 'Projeto de desenvolvimento, gestão de dados e tokenização na rede Polygon para a equipe Full Throttle eSports.',
    ],
    [
        'slug' => 'bot-monitoramento',
        'title' => 'Case Study: Bot de Monitoramento em Tempo Real',
        'seo_title' => 'Bot de Monitoramento YouTube, Twitch, WhatsApp e Discord',
        'seo_description' => 'Automação 24/7 para monitoramento de transmissões ao vivo e notificações instantâneas multicanal.',
    ],
    [
        'slug' => 'sua-tech-lab-chat',
        'title' => 'Case Study: Sua Tech Lab - Chat',
        'seo_title' => 'Sua Tech Lab - Chat: Voz, Streaming 60 FPS e E2EE',
        'seo_description' => 'Plataforma self-hosted de comunicação em tempo real com WebRTC 60 FPS, RNNoise WASM e criptografia Zero-Knowledge.',
    ],
    [
        'slug' => 'tracker',
        'title' => 'Rastreador GPS',
        'seo_title' => 'Rastreador GPS ao Vivo - SuaInternet.COM',
        'seo_description' => 'Acompanhamento de localização em tempo real via link compartilhado.',
    ],
    [
        'slug' => 'lightpress',
        'title' => 'LightPress CMS — Sistema de Gestão de Conteúdo de Ultra Performance',
        'seo_title' => 'LightPress CMS - Alternativa Ultra Rápida ao WordPress em PHP 8.5',
        'seo_description' => 'Conheça o LightPress: CMS open source em PHP 8.5 puro com TTFB de 0.74ms, PageSpeed 100/100, SEO nativo, IA editorial e migração segura do WordPress.',
    ],
    [
        'slug' => 'sobre-e-editorial',
        'title' => 'Sobre a SuaInternet.COM e Nossa Linha Editorial',
        'seo_title' => 'Sobre a SuaInternet.COM, Expediente e Linha Editorial',
        'seo_description' => 'Conheça a história da SuaInternet.COM, expediente editorial liderado por Carlos Araújo, critérios de apuração em fontes primárias e política de correções.',
    ],
];

$driver = Database::getDriver();
$created = 0;
$existing = 0;

foreach ($pagesToSeed as $pg) {
    $found = Database::fetchOne("SELECT id FROM pages WHERE slug = ? LIMIT 1", [$pg['slug']]);
    if ($found) {
        $existing++;
        continue;
    }

    $contentHtml = '<p>' . htmlspecialchars($pg['seo_description'], ENT_QUOTES, 'UTF-8') . '</p>';
    Database::query(
        "INSERT INTO pages (slug, title, content_html, seo_title, seo_description, status) VALUES (?, ?, ?, ?, ?, 'published')",
        [$pg['slug'], $pg['title'], $contentHtml, $pg['seo_title'], $pg['seo_description']]
    );
    $created++;
}

ObjectCache::flushGroup('pages');
try {
    $cacheMgr = new CacheManager();
    $cacheMgr->purgeUrls(['/', '/lightpress/', '/sobre-e-editorial/', '/servicos/', '/portfolio/', '/sitemap.xml', '/sitemap-main.xml', '/llms.txt']);
} catch (\Throwable) {
}

echo "Concluído ({$driver}): assets sincronizados em public/assets/themes/suainternet/, {$created} página(s) criada(s), {$existing} já existente(s).\n";
