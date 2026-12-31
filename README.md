# Especificação Técnica do Projeto LightPress / SpeedPress

---

## 1. Visão Geral e Filosofia

O **LightPress** é um sistema de gerenciamento de conteúdo (CMS) *open source*, minimalista e focado em altíssimo desempenho, segurança máxima e baixo consumo de recursos (CPU e RAM) para servidores web. 

O projeto foi concebido para atender portais de notícias e blogs de médio a grande porte (com acervos de 50.000+ publicações) que sofrem com o *bloatware*, acúmulo de plugins, modelo de dados fragmentado (EAV) e sobrecarga de CPU do ecossistema WordPress tradicional.

### Pilares Fundamentais:

1. **Zero Dependências Pesadas:** Desenvolvido em **PHP 8.4 / PHP 8.5 puro**, sem frameworks lentos ou centenas de pacotes Composer no caminho crítico de execução pública.
2. **Modelo de Dados Plano e Rápido:** Tabelas relacionais diretas, eliminando consultas em cascata e junções caras com tabelas de metadados genéricos (`postmeta`).
3. **Desacoplamento de Conteúdo:** Separação entre a estrutura semântica para edição (`content_json`) e a versão compilada final para os leitores (`content_html`).
4. **Pipeline Nativo de Mídia de Próxima Geração:** Conversão automática para WebP obrigatório e AVIF opcional, com 3 resoluções padronizadas e descarte do original temporário somente após a conclusão segura do processamento.
5. **Integração Nativa com Cache de Disco:** Arquitetura desenhada para FastCGI Cache do Nginx em SSD, com invalidação após commit, retentativas persistentes e propagação verificada. Cache HTML em CDN exige integração adicional de invalidação.
6. **Experiência de Edição Familiar e Fluida:** Editor de blocos em JavaScript puro, sem React ou Redux, com orçamento total de até 50 KiB de JavaScript transferido com gzip, incluindo todos os módulos necessários à edição.
7. **Segurança Proativa por Padrão (Security by Design):** Aplicação estrita das melhores práticas defensivas atuais (OWASP Top 10, sanitização rigorosa de inputs/outputs, blindagem de uploads, headers de proteção modernos e autenticação resistente a força bruta).

---

## 2. Pilha Tecnológica e Infraestrutura

* **Linguagem:** PHP 8.4 e PHP 8.5 com 100% de paridade (modo estrito `declare(strict_types=1);`, tipagem forte, classes `readonly`, `match` expressions, OPcache embutido no PHP 8.5 e suporte nativo a JIT).
* **Servidor Web:** Nginx em versão estável mantida, com FastCGI Cache ativo em SSD/NVMe; a versão exata homologada deve constar no relatório de validação.
* **Bancos de Dados Suportados:**
  * **Fase 1 (Implementação Inicial):** MariaDB / MySQL via extensão `pdo_mysql`, em versões mantidas e homologadas; o DDL abaixo usa recursos presentes em MariaDB 10.6+ / MySQL 8.0+.
  * **Fase 2 (Portabilidade):** SQLite 3 via extensão `pdo_sqlite` com suporte a arquivo único.
* **Codificação de Imagens:** PHP GD nativo com leitura de JPEG/PNG/WebP e geração de WebP obrigatórias; leitura e geração de AVIF verificadas separadamente e opcionais.
* **Topologia Inicial:** Um servidor Linux com Nginx, PHP-FPM e banco de dados. Purga por arquivos e controles locais de concorrência pressupõem essa topologia; múltiplos nós exigirão coordenação adicional.
* **Datas:** Aplicação e conexão do banco operam em UTC. O painel converte datas para o fuso configurado do portal.

---

## 3. Modelo de Dados (Database Schema)

O banco de dados é inicializado com a codificação universal para suporte completo a caracteres de 4 bytes e emojis:

```sql
CREATE DATABASE lightpress_speedracing 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;
```

### 3.1. Tabela `users`

Armazena autores, editores e administradores do portal com hashing Argon2id e perfis fixos de acesso.

```sql
CREATE TABLE users (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('author', 'editor', 'admin') NOT NULL DEFAULT 'author',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    password_reset_required TINYINT(1) NOT NULL DEFAULT 0,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    bio TEXT NULL,
    avatar VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3.2. Tabela `posts`

Centraliza todo o conteúdo e metadados editoriais essenciais em um único registro indexado, eliminando dependências de tabelas EAV (`wp_postmeta`, `wp_terms`). As estatísticas de acesso ficam separadas na tabela `post_stats`, descrita na seção 3.3.

```sql
CREATE TABLE posts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id SMALLINT UNSIGNED NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    title VARCHAR(255) NOT NULL,
    summary VARCHAR(500) NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'geral',
    tags VARCHAR(255) NULL,
    featured_image VARCHAR(255) NULL,
    
    -- Conteúdo desacoplado
    content_json MEDIUMTEXT NOT NULL,
    content_html MEDIUMTEXT NOT NULL,
    
    -- Controle de publicação e exibição
    status ENUM('draft', 'pending_review', 'published', 'archived') NOT NULL DEFAULT 'draft',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    
    -- SEO Nativo Integrado (dispensa plugins de terceiros)
    seo_title VARCHAR(150) NULL,
    seo_description VARCHAR(255) NULL,
    focus_keyword VARCHAR(100) NULL,
    
    published_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    
    -- Índices estratégicos
    INDEX idx_home (status, published_at DESC),
    INDEX idx_featured (is_featured, status, published_at DESC),
    INDEX idx_category (category, status, published_at DESC),
    INDEX idx_author (user_id),
    FULLTEXT INDEX idx_fulltext_search (title, summary, tags),
    CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Data de edição controlada pela aplicação:** `updated_at` representa a última alteração editorial aplicada ao registro em `posts` e não possui atualização automática por `ON UPDATE`. O valor inicial é definido na criação; depois disso, a aplicação atribui explicitamente `updated_at = CURRENT_TIMESTAMP` quando altera conteúdo ou metadados editoriais, incluindo controles de publicação e exibição. Em artigo publicado, salvar uma revisão pendente altera somente `post_revisions`; a data pública muda apenas quando essa revisão é aplicada. Salvar sem alterações efetivas, consultar o artigo ou registrar visualizações preserva essa data.

**Versão pública e visibilidade:** Para artigos publicados, `posts` contém o conteúdo e os metadados da versão aprovada. Leitores acessam somente registros com `status = 'published'` e `published_at IS NOT NULL AND published_at <= CURRENT_TIMESTAMP`. As mesmas condições se aplicam a listagens, feeds, sitemaps e contador. `version` é incrementado em cada alteração editorial efetiva de `posts` para detectar conflitos de gravação. Revisões pendentes ficam na tabela da seção 3.4.

### 3.3. Tabela `post_stats`

Armazena exclusivamente as estatísticas de acesso, com uma linha por artigo. Essa separação impede que cada visualização escreva na linha que contém o conteúdo editorial e permite consultar os artigos sem carregar seus contadores.

```sql
CREATE TABLE post_stats (
    post_id INT UNSIGNED PRIMARY KEY,
    views BIGINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_post_stats_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

* **Criação transacional:** Ao criar um artigo, a aplicação deve inserir sua linha em `posts` e executar `INSERT INTO post_stats (post_id) VALUES (?)` na mesma transação. Se qualquer inserção falhar, ambas devem ser desfeitas.
* **Incremento atômico:** O contador deve ser incrementado diretamente no banco, sem ler o valor para somá-lo no PHP, evitando perda de incrementos simultâneos.
* **Leitura sob demanda:** Consultas que não exibem visualizações acessam apenas `posts`. Quando necessário, o contador pode ser obtido pela chave primária `post_id` ou por uma junção explícita com `post_stats`.
* **Exclusão vinculada:** A exclusão definitiva de um artigo remove suas estatísticas por `ON DELETE CASCADE`.
* **Isolamento editorial:** Atualizações de estatísticas não alteram `posts.updated_at` e não provocam recompilação de conteúdo nem invalidação do cache editorial.

### 3.4. Tabela `post_revisions`

Guarda snapshots editoriais completos para recuperação e revisão. A leitura pública permanece uma consulta direta a `posts`.

```sql
CREATE TABLE post_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    editor_id SMALLINT UNSIGNED NOT NULL,
    base_version INT UNSIGNED NOT NULL,
    status ENUM('draft', 'pending_review', 'applied') NOT NULL DEFAULT 'draft',
    payload_json MEDIUMTEXT NOT NULL,
    content_html MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_revision_post (post_id, id),
    CONSTRAINT fk_revision_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
    CONSTRAINT fk_revision_editor FOREIGN KEY (editor_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

* **Agendamento Automático e Self-Healing de Schema:** O status `'scheduled'` permite programar matérias para publicação automática futura com suporte ao worker periódico (`bin/cleanup.php`). O serviço `PostService` inclui auto-migração DDL que detecta dinamicamente instalações legadas no MySQL e atualiza as colunas ENUM em tempo de execução para evitar erros de truncamento (MySQL Warning 1265).
* `payload_json` possui versão de esquema e snapshot dos campos editoriais: título, slug, resumo, categoria, tags, imagem, autoria, SEO, destaque e `content_json`. Campos controlados pelo servidor, como estatísticas e permissões, nunca são aceitos nesse payload.
* O HTML é gerado pelo `BlockCompiler` no servidor; nunca é aceito como HTML confiável enviado pelo navegador. As permissões sobre cada campo são verificadas antes da persistência e novamente antes da aplicação.
* Cada salvamento efetivo cria um snapshot; conteúdo de snapshots anteriores é preservado. A aplicação de uma revisão marca seu estado como `applied` na mesma transação que atualiza `posts`.
* `base_version` deve coincidir com `posts.version` ao aplicar a revisão. Divergência retorna HTTP 409 e exige comparação das alterações. Restaurar histórico cria uma nova revisão sobre a versão atual.
* Na gravação de revisões, o cliente envia o ID da última revisão conhecida. A aplicação bloqueia a linha do artigo durante a transação, compara esse ID com a revisão mais recente e rejeita gravações desatualizadas com HTTP 409, preservando o texto local para recuperação.
* O histórico anterior à primeira publicação ou atualização aprovada também é preservado. A criação do artigo, de `post_stats` e do snapshot inicial é transacional.

### 3.5. Tokens de Ativação e Redefinição

```sql
CREATE TABLE user_reset_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id SMALLINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    purpose ENUM('activation', 'password_reset') NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reset_user (user_id),
    INDEX idx_reset_expiry (expires_at),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

O token aleatório possui pelo menos 32 bytes; somente seu SHA-256 é armazenado. Seu uso e a troca de senha ocorrem na mesma transação, com bloqueio da linha e verificação de finalidade, validade e ausência de uso anterior. O fluxo completo está na seção 8.4.

### 3.6. Estruturas Operacionais Complementares

Além do DDL editorial acima, a implementação deve criar estruturas persistentes para os fluxos descritos neste documento. Seus contratos mínimos são:

| Estrutura | Campos e invariantes |
| :--- | :--- |
| `categories` | Slug único e estável, nome de exibição e estado ativo; categoria inicial `geral`. Validar a existência da categoria ao salvar artigos e revisões |
| `media` | Identificador aleatório único, proprietário, manifesto de variantes validado no servidor, datas e estado de finalização; índice B-Tree em `original_name(191)` e índice FULLTEXT `idx_media_fulltext (original_name, alt_text, caption, ai_tags)` |
| `media_variants` | Mapeamento direto B-Tree O(1) de URLs de variantes para `media_id`; elimina buscas com `LIKE '%...%'` sobre JSON e viabiliza resolução instantânea (< 0.1ms) com integridade referencial em cascata |
| `media_refs` | Vínculos de mídia a artigos/revisões com unicidade por referência; impedir limpeza de mídia ainda referenciada pelo conteúdo ou histórico |
| `view_dedupe` | Chave primária `(post_id, ip_hash)`, prazo `expires_at`, índice por expiração e exclusão em cascata com o artigo; HMAC representado por 64 caracteres hexadecimais |
| `cache_purge_jobs` | ID, payload versionado com URLs/evento, estado, tentativas, próxima execução, lease, último erro e data de conclusão; inserção na transação editorial e ausência de exclusão em cascata com o artigo |
| `migration_map` | Chave única `(source, entity_type, source_id)`, ID de destino, checksum e estado; a origem é identificador configurado e estável |
| `redirects` | Caminho antigo, hash indexável único do caminho e destino interno canônico; conferir o caminho integral em caso de colisão de hash; impedir ciclos e destinos externos |
| `pages` | Páginas institucionais isoladas (`slug`, `title`, `content_html`, `featured_image`, `seo_title`, `seo_description`, `focus_keyword`, `discover_title`, `status`, `views`). Permite gerenciar páginas estáticas (ex: Equipe, Contato, Termos) servidas diretamente na raiz `/{slug}/` |
| `settings` | Configurações dinâmicas chave-valor (`key`, `value`, `updated_at`). Armazena Título do Site, Descrição (Tagline), Favicon e Fuso Horário propagados para todo o ecossistema |

Campos JSON dessas estruturas usam esquema versionado e validação na aplicação, sem depender de diferenças de implementação do tipo JSON entre bancos. Tarefas de limpeza possuem limites por lote e só removem registros expirados ou órfãos comprovados; jobs pendentes, snapshots e mídia referenciada não expiram por simples idade. A concessão de permissões e a marcação de uma revisão como aplicada não são feitas por jobs de limpeza.

---

## 4. Pipeline de Processamento de Mídia

Toda imagem enviada ao sistema passa por um fluxo determinístico de validação rigorosa, conversão e compressão executado pelo PHP GD nativo. O objetivo é eliminar o consumo desnecessário de armazenamento em disco mantendo carregamentos ultra velozes e segurança estrita contra arquivos maliciosos.

### 4.1. Regras de Entrada e Detecção de Formato

O instalador verifica `gd_info()`, as funções de leitura e escrita necessárias e realiza uma conversão de teste. WebP é requisito obrigatório; AVIF é uma otimização opcional. A presença de uma função não substitui a validação do arquivo efetivamente produzido.

| Entrada / capacidade | Comportamento obrigatório |
| :--- | :--- |
| JPG, PNG ou WebP decodificável | Gerar WebP e tentar AVIF quando o encoder estiver habilitado |
| AVIF com decoder funcional | Decodificar, gerar WebP e tentar AVIF quando disponível |
| AVIF sem decoder funcional | Rejeitar com HTTP 415 e mensagem clara; não prometer conversão para WebP |
| Ausência de geração WebP | Impedir uploads e apontar requisito ausente no diagnóstico do ambiente |
| Encoder AVIF ausente ou com falha | Concluir com WebP válido e registrar aviso, sem referências a AVIF inexistentes |

Na classe `ImageProcessor.php`, a leitura AVIF verifica `function_exists('imagecreatefromavif')`, e a escrita verifica `function_exists('imageavif')`, além das capacidades informadas pelo GD. A decodificação deve ser bem-sucedida mesmo quando MIME e assinatura forem reconhecidos.

### 4.2. Matriz de Resoluções Finais (Até 6 arquivos por imagem)

| Versão | Largura Máx. | Altura | Proporção / Tratamento | Formatos Gerados |
| :--- | :--- | :--- | :--- | :--- |
| **Full / Destaque** | 1920px | Auto | Proporcional (sem corte) | `.webp`, `.avif` (opcional) |
| **Intermediário** | 1024px | Auto | Proporcional (sem corte) | `.webp`, `.avif` (opcional) |
| **Thumbnail** | 300px | 169px | Corte fixo 16:9 centralizado | `.webp`, `.avif` (opcional) |

### 4.3. Configurações de Qualidade, Velocidade e Otimização Inteligente (PHP GD)

* **WebP:** Qualidade 82% (`imagewebp($resource, $path, 82)`).
* **AVIF:** Qualidade 65 com velocidade 8 (`imageavif($resource, $path, 65, 8)`). Essa calibração representa o *sweet spot* da indústria: reduz o tempo de codificação na CPU em até 70% frente à velocidade 6, mantendo arquivos 30% a 50% menores que o WebP com fidelidade visual quase sem perdas.
* **Re-encoding Obrigatório de Imagens (SEC-M01):** Toda imagem enviada ao sistema passa obrigatoriamente por decodificação completa e recodificação em novo recurso GD, sem qualquer bypass por cópia direta de arquivo (`copy()`). Mesmo que um arquivo WebP ou AVIF de entrada já esteja pré-comprimido, ele é obrigatoriamente redesenhado pixel a pixel na memória. Isso neutraliza vetores de ataque baseados em poliglota (imagens contendo código malicioso embutido em metadados EXIF/comentários ou no final do arquivo) e impede que payloads maliciosos alcancem o disco intactos.
* **Elevação Dinâmica de Limites para Alta Resolução:** Durante a manipulação de imagens grandes pelo `ImageProcessor.php`, o sistema eleva temporariamente o `memory_limit` para 512M e o `max_execution_time` para 120s, permitindo processar bitmaps de alta fidelidade sem esgotamento de memória no servidor.

### 4.4. Segurança e Nomenclatura Semântica para SEO

* **Validação Real de MIME Type:** Nunca confiar na extensão informada no cabeçalho `$_FILES`. Validar via `finfo_file(finfo_open(FILEINFO_MIME_TYPE), $tmpPath)` e verificação de *magic bytes*. Suporte explícito a `image/jpeg`, `image/png`, `image/webp` e `image/avif`.
* **Re-encoding Completo:** Decodificar e redesenhar a imagem em um novo recurso GD, sem copiar metadados desnecessários. Isso reduz a exposição a conteúdo embutido em metadados; não garante eliminar esteganografia nem substitui atualização das bibliotecas e bloqueio de execução de uploads.
* **Nomenclatura Semântica Amigável para SEO e Detecção Abrangente de Colisões:** Ao invés de hashes criptográficos aleatórios que prejudicam o ranqueamento no Google Imagens, os arquivos finais preservam com fidelidade o nome original sanitizado (slug) enviado pelo usuário (ex: `dodge-retorna-nascar-cup-series-2027-kaulig-racing-1024.webp`). O loop de detecção de colisão verifica proativamente todas as variantes e resoluções geradas (`.webp`, `.avif`, `-1024.webp`, `-1024.avif`, `-thumb.webp`, `-thumb.avif`, `-1920.webp` e `-1920.avif`), garantindo que uploads com sufixos homônimos (ex: `foto-thumb.png` seguido de `foto.png`) nunca colidam ou sobrescrevam miniaturas ou imagens de outros usuários, incrementando sufixos numéricos (`-1`, `-2`). Travas de segurança pré-`rename()` abortam com HTTP 409 caso o destino já exista fisicamente no disco.
* **Métricas Transparentes de Compressão:** O manifesto de mídias armazena os tamanhos em bytes de cada variante gerada. O painel administrativo exibe claramente nos cards:
  - Formato e peso do arquivo original (ex: `6400 KiB • 1920x1072px - PNG`)
  - Formato, peso e porcentagem de redução alcançada (ex: `129 KiB • 1920x1072px - AVIF - 98% (redução do tamanho)`)
  - Identificação de mídias já minimalistas (`- Formato original otimizado`)
* **Limites de Entrada:** Até 8 MiB por arquivo (configurável até 12-16 MiB no PHP-FPM / `bin/serve.php`), 12 milhões de pixels e 8.000 pixels por lado, verificados antes de decodificar. Uploads assíncronos via AJAX com feedback de progresso e tratamento explícito de estouro de `upload_max_filesize` e `post_max_size`.

### 4.5. Finalização Segura e Manifesto de Variantes

1. Receber o original em área temporária privada, fora de `/public`, e gerar as variantes em staging no mesmo filesystem do destino.
2. Validar todas as variantes WebP obrigatórias: arquivo não vazio, formato esperado, dimensões e decodificação válidos. Falha nessa etapa impede o sucesso do upload.
3. Tentar AVIF quando disponível e validar cada arquivo gerado. O bloco de codificação AVIF é isolado em `try/catch` não bloqueante; falhas em encoders ausentes preservam com sucesso o conjunto WebP válido.
4. Mover somente variantes válidas por renomeação e liberar a referência de mídia apenas quando o conjunto WebP estiver completo. Falha na finalização remove os resultados parciais antes de retornar erro.
5. Persistir em `media` e retornar um manifesto com as URLs, formatos, larguras, alturas e tamanhos em bytes efetivamente gerados. O compilador consulta o manifesto confiável no servidor para montar `<picture>` e `srcset`; nunca deduz a existência de AVIF pela extensão de outra URL nem confia em um manifesto reenviado pelo cliente.
6. Remover o original temporário após a finalização segura.

Imagens menores não são ampliadas. As variantes proporcionais usam a menor largura entre a origem e o limite; o thumbnail faz corte central 16:9 sem ampliação, registrando suas dimensões reais. Corrigir orientação EXIF antes de descartar metadados e preservar transparência quando aplicável.

### 4.6. Estrutura de Arquivos em Disco

```text
/public/uploads/{ano}/{mes}/
  ├── {slug-da-imagem}-1920.avif (se habilitado)
  ├── {slug-da-imagem}-1920.webp
  ├── {slug-da-imagem}-1024.avif (se habilitado)
  ├── {slug-da-imagem}-1024.webp
  ├── {slug-da-imagem}-thumb.avif (se habilitado)
  └── {slug-da-imagem}-thumb.webp
```

### 4.7. Catalogação em Lote de Acervos Massivos (`bin/catalog-media.php`)

Para instalações com grandes volumes de imagens pré-existentes (ex: acervos migrados com mais de 30.000 fotos já convertidas em WebP e AVIF), o LightPress disponibiliza um utilitário CLI de alta performance para catalogação imediata no banco de dados sem recodificação gráfica:

* **Zero Consumo de CPU/GD:** Não descompacta nem recodifica bitmaps. As dimensões e tipos MIME são lidos diretamente dos primeiros bytes do arquivo via `@getimagesize()` em microssegundos.
* **Agrupamento Inteligente de Variantes:** Varre recursivamente `/public/uploads/{ano}/{mes}/`, identifica sufixos (`-1920`, `-1024`, `-thumb` e dimensões legadas como `-300x169`) e agrupa todas as extensões em uma única entidade de mídia com manifesto `variants_manifest` JSON.
* **Vínculos Automáticos (`media_refs`):** Pré-carrega as imagens em uso nas matérias (`posts.featured_image`) em um mapa de hash em memória com complexidade O(1), vinculando instantaneamente cada imagem ao seu respectivo artigo.
* **Transações em Lotes ACID:** Executa a gravação em lotes configuráveis (padrão `--chunk=500`), garantindo commits rápidos e permitindo interrupção/retomada segura a qualquer momento sem duplicatas.

```bash
# Simulação sem gravação no banco (Dry-Run)
php bin/catalog-media.php --dry-run

# Execução real em produção em lotes de 500 itens
php bin/catalog-media.php --chunk=500
```

### 4.8. Biblioteca de Mídias Reativa e Busca em Tempo Real (`public/admin/media.php`)

A interface da Biblioteca de Mídias foi projetada para lidar de forma ultra rápida com acervos de 30.000+ fotos:

* **Busca em Tempo Real com Debounce (300ms):** Conforme o usuário digita no campo de busca, o painel realiza a consulta assíncrona ao servidor e atualiza a grade de fotos, contadores e paginação sem piscar ou recarregar a página inteira.
* **Área de Arrastar e Soltar (Drag & Drop Zone):** Envio ágil de imagens arrastando arquivos diretamente para o topo da biblioteca com feedback visual instantâneo (`.dragover`), suporte a múltiplos arquivos sequenciais e atualização dinâmica da galeria via AJAX.
* **Paginação Fluida Assíncrona:** Grade configurada para 48 itens por página (harmônica para layouts responsivos de 2, 3, 4 e 6 colunas) com navegação numerada instantânea via AJAX.
* **Ordenação Flexível:** Seletor de ordenação com padrão decrescente (recentes primeiro), permitindo alternar entre mídias recém-enviadas e ordem cronológica ascendente (antigas primeiro).
* **Busca Global Integrada no Editor de Notícias (`public/admin/editor.php`):** O modal de seleção de fotos no editor de matérias consulta a mesma API assíncrona (`/admin/api/media.php?q=...`), permitindo que repórteres e editores pesquisem instantaneamente qualquer foto do acervo completo enquanto escrevem.
* **Busca Booleana FULLTEXT e Resolução B-Tree (AUD-PERF-02):** Consultas utilizam o índice dedicado `idx_media_fulltext` em modo booleano com suporte a termos compostos e buscas mistas (ex.: `"f1 brasil"` combinando FULLTEXT e filtro curto `AND LIKE`), além de resolução $O(\log N)$ para caminhos de arquivo em `media_variants` sem parsing de JSON e fallback defensivo com zero downtime.
* **Exclusão de Mídia O(1) com Proteção de I/O e Alerta Detalhado (AUD-PERF-02):** Validação de integridade referencial instantânea via `media_refs`, `posts.featured_media_id`, `posts.featured_image`, `users.avatar` e `settings`, eliminando varreduras de `MEDIUMTEXT` na exclusão. Quando há vínculo em `media_refs`, o sistema confirma se a mídia ainda está presente no post atual ou em revisão pendente/rascunho ativa da versão vigente (`base_version >= p.version`), liberando a exclusão caso a imagem exista apenas em revisões históricas antigas; quando bloqueada, exibe os locais exatos com links diretos. Checagem leve em `pages.content_html` (< 1ms) com `$uniquePaths` parando na primeira ocorrência (`LIMIT 6`).

### 4.9. Resolução de `alt`/`title`, vínculos de mídia e cache

A Home (destaques e feed), categorias, tags, busca, notícias relacionadas e imagens principais institucionais resolvem a descrição por `ImageProcessor::getImageDescription()`. A imagem principal da notícia também usa esse resolvedor, passando `posts.featured_media_id` quando disponível. Nos templates de capas e miniaturas, `alt` e `title` recebem a mesma descrição; não são preenchidos pelo título da notícia nem por um campo independente de título da mídia.

**Prioridade dos textos:** `media.alt_text` → `media.caption` → nome amigável do arquivo → vazio. Textos contendo somente espaços não impedem o próximo fallback. O nome amigável remove extensão e sufixos reconhecidos de tamanho, substitui hífens/sublinhados por espaços e descarta alguns nomes genéricos. Na imagem principal da notícia e nos relacionados, uma descrição vazia mantém `alt=""` e omite `title`; nas demais capas/listagens, ambos podem ser emitidos vazios.

**Localização da mídia:** o caminho da URL, sem host, query string e barra inicial, é consultado por igualdade em `media_variants.url_path`. Um ID fornecido é priorizado quando seu manifesto confirma pasta e nome base compatíveis. Quando não há vínculo exato, a recuperação consulta nomes completos com extensão (`jpg`, `jpeg`, `png`, `webp`, `avif`, `gif`), incluindo candidatos sem sufixo de tamanho, e exige correspondência no manifesto. Homônimos ambíguos não são escolhidos arbitrariamente. Essa recuperação substitui a comparação incorreta entre `original_name` com extensão e um nome sem extensão.

**Carregamento em lote:** `preloadDescriptions()` compartilha o resolvedor da consulta individual e processa até 100 caminhos por lote. Os vínculos exatos usam consulta agregada `WHERE url_path IN (...)`; nomes e IDs de recuperação também são consultados em lote quando necessários. Isso mantém os mesmos critérios na Home e na página da notícia.

**Cache e atualização:**

- A memória da requisição memoriza inclusive fallbacks e resultados vazios.
- O cache persistente de descrições usa o grupo `media`, namespace `media_desc:v2` e TTL de 24 horas. A versão ignora valores antigos; ausência de vínculo e falhas de banco não persistem o fallback.
- A imagem principal resolve os metadados após carregar o post. O antigo `$post['image_alt']` armazenado no cache editorial deixa de prevalecer.
- Salvar metadados manualmente ou gerar descrições por IA limpa a memória e os grupos `media` e `posts`, identifica páginas afetadas e registra um job de purga. Os destinos incluem Home/paginação, categorias/paginação, notícias da categoria que podem mostrar relacionados, tags/paginação e páginas institucionais identificadas.
- Até 30 URLs são purgadas também na requisição; lotes maiores ficam com `bin/retry-cache-purge.php`. Seu cron deve permanecer ativo. Falhas ou exceções de purga Cloudflare são retornadas como falha pelo `CacheManager`, permitindo a retentativa da fila.
- URLs de busca com query strings arbitrárias já em cache dependem de expiração ou purga explícita. A publicação inicial também exige invalidar o HTML antigo; mudar o namespace de objetos não remove páginas já armazenadas no Nginx/Cloudflare.

**Imagens no corpo do conteúdo:** os atributos permanecem no HTML salvo. A inserção pelo editor usa o texto alternativo revisado ou cadastrado para `alt`, e esse texto ou a legenda para `title`. Blocos JSON seguem sua própria prioridade (`block.alt` → `block.caption` → descrição da URL). Esta correção não reescreve o HTML editorial nem sincroniza automaticamente imagens antigas do corpo.

**Diagnóstico e reparo de vínculos:**

```bash
# Padrão: relatório JSON sem INSERT/UPDATE e sem carregar o bootstrap editorial
php bin/audit-media-links.php

# Após revisar o relatório: adiciona variantes inequívocas e preenche IDs ausentes
php bin/audit-media-links.php --apply
```

O diagnóstico compara manifestos, `media_variants` e IDs ausentes em posts. O reparo não cria tabelas, não sobrescreve vínculos conflitantes ou IDs preenchidos e não purga caches. Conflitos exigem revisão manual. O utilitário anterior `bin/migrate-media-variants.php` continua disponível para migração/backfill.

**Testes de regressão isolados:**

```bash
php bin/test-image-descriptions.php
php bin/test-cache-purge-results.php
```

As 27 verificações (24 de resolução/invalidação e 3 de resultado de purga) usam SQLite em memória e simulações de cache/purga, sem carregar credenciais locais ou acessar serviços de produção. Requerem PHP 8.4+, PDO SQLite e mbstring. Cobrem JPG → AVIF sem vínculo, resolução em lote, normalização da URL, cache antigo, espaços no alt, homônimos, ID compatível, atualização dos metadados e falhas de banco/Cloudflare.

O procedimento de publicação, diagnóstico, reparo e verificação com cache MISS/HIT está em [docs/IMAGE-METADATA-FIX.md](docs/IMAGE-METADATA-FIX.md). A implementação e os testes locais não representam publicação nem reparação já executada em produção.

---

## 5. Arquitetura do Sistema e Estrutura de Pastas

A raiz pública do servidor aponta exclusivamente para a pasta `/public`, isolando regras de negócio, bibliotecas do core e credenciais de acesso.

```text
lightpress/
├── config.php                 # Parâmetros de banco de dados e ambiente (chmod 600/640)
├── core/                      # Core minimalista do CMS (Zero dependências Composer)
│   ├── Database.php           # Camada de conexão PDO unificada e segura
│   ├── Router.php             # Roteador regex leve de alta velocidade
│   ├── ImageProcessor.php     # Algoritmo GD de corte, conversão e fallback
│   ├── BlockCompiler.php      # Compilador JSON -> HTML semântico com sanitização
│   ├── CacheManager.php       # Invalidador nativo de cache em disco Nginx e orquestrador
│   ├── CloudflareCache.php    # Invalidação seletiva de cache de borda via Cloudflare API v4
│   ├── Authorization.php      # Perfis, ações e autorização por artigo/campo
│   ├── PostService.php        # Revisões, conflitos e publicação transacional
│   ├── Security.php           # Utilitários de CSRF, sanitização e rate-limiting
│   ├── Seo.php                # Metatags Open Graph, Twitter Cards e Schema.org JSON-LD
│   ├── MarkdownExporter.php   # Exportador nativo para Web Agêntica (/llms.txt e /{slug}.md)
│   ├── AgentDiscovery.php     # Gerador do manifesto ARD (/.well-known/ard.json) e tags WebMCP
│   ├── WebSubService.php      # Serviço nativo W3C WebSub (PubSubHubbub) para ping em tempo real de feeds RSS
│   ├── Settings.php           # Gerenciador central de configurações dinâmicas do portal
│   ├── ThemeManager.php       # Gerenciador central de temas, manifesto, opções e assets
│   ├── AffiliateManager.php   # Gestão, categorias múltiplas, limite (500) e sorteio contextual de afiliados (máx. 2)
│   ├── LinkPreviewService.php # Extração segura anti-SSRF (OG/JSON-LD) e importação local WebP/AVIF de links
│   ├── Icon.php               # Biblioteca estática de ícones vetoriais SVG inline ultra-leves
│   ├── Hook.php               # Sistema ultraleve de Actions e Filters (Zero Dependências)
│   ├── ObjectCache.php        # Camada defensiva de cache de objetos em memória com fallback transparente
│   ├── PluginManager.php      # Gerenciador central de plugins e ciclo de vida
│   └── AdminNav.php           # Sidebar lateral colapsável e topbar unificada do painel administrativo com submenu de plugins
├── plugins/                   # Plugins isolados fora da raiz pública
│   ├── ai-copilot/            # Plugin oficial de IA para linkagem interna e visão computacional
│   ├── api-publisher/         # Plugin oficial de ingestão REST API com Senhas de Aplicação
│   ├── contatos-newsletter/   # Plugin reutilizável para captura de contatos e newsletter (tabelas contatos/newsletter)
│   ├── google-indexing/       # Plugin oficial para a Google Web Search Indexing API v3 (OAuth2 Service Account)
│   ├── indexnow/              # Plugin oficial de indexação instantânea via protocolo IndexNow (Bing, Yandex, DuckDuckGo)
│   ├── redis-cache-pro/       # Plugin empresarial de cache persistente em memória RAM com PhpRedis
│   └── webhook-sender/        # Plugin nativo para envio de webhooks em publicações
├── themes/                    # Temas isolados com templates, assets e manifesto theme.json
│   ├── portal-noticias/       # Tema editorial esportivo/portal com suporte nativo ao SpeedRacing
│   ├── empresa/               # Tema corporativo/institucional com landing page e blog separado
│   └── suainternet/           # Tema corporativo Dark Mode com vitrine /lightpress/, ferramentas WASM/IA, 18 subpáginas e tracker Android
├── storage/                   # Dados privados; acesso web proibido
│   ├── staging/               # Originais temporários e conversões em andamento
│   ├── migration/             # Backups de origem, checkpoints e relatórios
│   └── logs/                  # Logs técnicos sem senhas ou tokens em claro
├── templates/                 # Views globais de fallback em PHP nativo (reserva de segurança)
│   ├── header.php             # Cabeçalho global, navegação e metatags
│   ├── footer.php             # Rodapé institucional com links dinâmicos e copyright
│   ├── home.php               # Grid inicial (Destaques + Feed de notícias)
│   ├── post.php               # Notícia individual com schema SEO e banners
│   ├── category.php           # Listagem editorial de categorias com sidebar
│   ├── tag.php                # Listagem editorial por tópico/tag
│   ├── page.php               # Páginas institucionais isoladas (Equipe, Contato, etc.)
│   ├── search.php             # Resultados de busca pública
│   ├── 404.php                # Página de erro 404 customizada
│   └── 500.php                # Página de erro 500 elegante sem vazamento de dados
├── bin/                       # Ferramentas CLI
│   ├── catalog-media.php      # Catalogador em lote para acervos massivos de uploads
│   ├── migrate-scheduled.php  # Migração idempotente de ENUM para agendamentos
│   ├── migrate-wp.php         # Importador em lotes, retomável e auditável
│   ├── retry-cache-purge.php  # Retentativa de purgas persistidas
│   ├── purge-cache.php        # Utilitário CLI para purga seletiva/total (Cloudflare e Nginx)
│   ├── audit-cache.php        # Auditoria em runtime de OPcache, Redis Cache Pro e sonda HTTP FastCGI
│   ├── test-discover-seo.php  # Suíte de SEO Discover, @graph JSON-LD, páginas e contextos públicos
│   ├── test-agentic-browsing.php # Suíte de Agentic Browsing (manifesto ARD e WebMCP declarativo/imperativo)
│   ├── test-websub.php        # Suíte unitária do serviço WebSub (PubSubHubbub) nativo
│   ├── test-google-indexing.php # Suíte unitária do plugin Google Indexing API (OAuth2 RS256, /batch e cota)
│   ├── test-render-picture-seo.php # Suíte de validação de ImageProcessor::renderPicture() e atributos SEO
│   ├── test-suainternet.php   # Suíte automatizada do tema suainternet e do plugin contatos-newsletter
│   ├── test-affiliates.php    # Suíte de afiliados, captura segura anti-SSRF, multi-categoria e seleção (máx. 2)
│   ├── diagnose-views.php     # Auditoria somente-leitura de post_stats, view_dedupe e config de views
│   └── cleanup.php            # Expiração de tokens, deduplicação e staging
└── public/                    # Web Root (Nginx / Servidor Web)
    ├── index.php              # Ponto único de entrada (Front Controller)
    ├── admin/                 # Painel administrativo enxuto protegido (< 50 KiB)
    │   ├── header.php         # Cabeçalho unificado compartilhado, marca dinâmica e estilos globais
    │   ├── footer.php         # Rodapé unificado compartilhado com alternância de tema
    │   ├── login.php          # Autenticação com proteção contra força bruta
    │   ├── dashboard.php      # Gestão de publicações ordenada por data de criação
    │   ├── editor.php         # Editor visual de blocos com suporte a copiar/colar Word/Docs
    │   ├── pages.php          # Módulo de Páginas Institucionais (Equipe, Contato, etc.)
    │   ├── page-edit.php      # Editor de Páginas Institucionais
    │   ├── themes.php         # Galeria de temas, ativação e customizador visual de opções
    │   ├── advertising.php    # Gestão de Publicidade (Parceiro Oficial) e Vitrine Dinâmica de Afiliados (até 500 itens)
    │   ├── api/link-preview.php # Endpoint AJAX autenticado para captura de imagem/título de links externos
    │   ├── settings.php       # Configurações do Site (Título, Tagline, Favicon, Timezone)
    │   ├── media.php          # Catálogo e upload de imagens (AVIF/WebP)
    │   ├── categories.php     # Gestão completa de categorias (sincronizada com produtos afiliados)
    │   ├── redirects.php      # Gerenciador de redirecionamentos SEO (301/302)
    │   ├── users.php          # Gestão de usuários, autores, links de ativação e exclusão com reatribuição de autoria
    │   ├── stats.php          # Painel de Mais Lidas e métricas de audiência
    │   ├── profile.php        # Perfil do usuário e alteração de senha
    │   └── system.php         # Diagnóstico de integridade, PHP-GD, OPcache detalhado, Redis e permissões
    ├── api/                   # Micro-endpoints públicos de baixa latência
    │   ├── view.php           # Incremento assíncrono de visualizações
    │   ├── search.php         # Autocomplete e busca instantânea
    │   └── posts.php          # Leitura pública de matérias (Headless)
    ├── assets/                # JS puro do editor, design system admin (assets/admin/), CSS base e espelhamento público de temas (themes/)
    └── uploads/               # Diretório estático público (execução de scripts bloqueada)
```

---

## 6. Fluxo de Edição, Renderização e Métricas

### 6.1. Ciclo de Vida do Conteúdo e Editor Visual de Notícias

1. **Redação e Editor de Redação Contínua (`public/admin/editor.php` e `public/admin/page-edit.php`):**
   - **Canvas Visual Direto:** Elimina o atrito de blocos manuais rígidos. Jornalistas escrevem de forma contínua em um canvas visual rico (`contenteditable`), formatando títulos, parágrafos, listas, tabelas e citações com atalhos e barra de ferramentas sticky.
   - **Limpador Inteligente de Ctrl+V (Poda de Parágrafos Vazios, Tabelas e Planilhas):** Ao colar matérias redigidas externamente (Google Docs, Microsoft Word, Excel ou web), o sistema intercepta o evento `paste` e sanitiza instantaneamente o HTML:
     - Remove estilos sujos (`style="..."`), classes proprietárias do Office (`MsoNormal`), metadados, scripts, comentários condicionais (`<!--[if ...]>`), tags legadas (`<o:p>`, `<xml>`) e quebras proprietárias (`<br class="Apple-interchange-newline">`).
     - Desembrulha automaticamente os wrappers do Google Docs (`<b id="docs-internal-guid-...">`) com suporte a tabelas, evitando que a matéria inteira fique em negrito.
     - **Poda Definitiva de Parágrafos Vazios, Quebras Móveis e `<br>` Finais:** Limpa automaticamente o canvas ao colar em editor vazio (eliminando `<p><br></p>` residual no topo da matéria), preserva quebras simples (`\n`) de texto puro e HTML móvel (`white-space: pre-wrap`, `<pre>` e `<br>` na raiz) convertendo-as em parágrafos `<p>...</p>` com inserção resiliente (`insertHtmlAtCursor` com fallback de `Range`), remove parágrafos e blocos vazios contendo apenas espaços ou `&nbsp;` (`\u00A0`), normaliza `<div>` e texto solto no `handleFormSubmit()` para alinhamento com `BlockCompiler::sanitizeHtml()`, e poda quebras `<br>` no final de parágrafos mantendo apenas quebras intermediárias entre linhas.
     - **Preservação e Normalização de Tabelas (Excel e Google Sheets):** Whitelist autorizada para `<table>`, `<thead>`, `<tbody>`, `<tfoot>`, `<tr>`, `<th>`, `<td>` e `<caption>`. Atributos sujos (`bgcolor`, `border`, `cellpadding`, `width`, `height`, `style`) são removidos, preservando apenas `colspan`, `rowspan` (validados entre 2 e 50) e `scope`. Desembrulha múltiplos `<p>` dentro de células injetando `<br>` para manter espaçamento, e promove automaticamente a primeira linha de planilhas coladas para `<thead><tr><th>`.
     - **Prevenção de Cursor Preso:** Ao colar ou inserir uma tabela no final do canvas, injeta um `<p><br></p>` auxiliar garantindo que o redator consiga clicar abaixo da tabela para continuar a redação (parágrafos vazios não utilizados são expurgados no salvamento pelo backend).
     - Converte e preserva apenas tags semânticas limpas: `<h2>`, `<h3>`, `<p>`, `<strong>`, `<em>`, `<u>`, `<blockquote>`, `<ul>`, `<ol>`, `<li>`, `<a>` (com `rel="noopener noreferrer"`) e elementos de tabela estruturados.
   - **Barra de Ferramentas Rica e Leve (< 25 KiB Vanilla JS):** Formatação rápida (H2, H3, P, B, I, U, Listas, Citação, Link, Inserir Foto, botão dedicado **`⊞ Tabela`** para criação rápida de grades com prompt de linhas/colunas, botão dedicado **`▶ Vídeo`** para incorporação de vídeos do YouTube e alternância de código-fonte `</> HTML`).
   - **Auto-Embed Inteligente de Vídeos do YouTube:** Ao colar (`Ctrl+V`) qualquer link vindo do YouTube no canvas de escrita, o editor detecta e converte o link instantaneamente em um reprodutor embutido (*embed*) responsivo:
     - **Reconhecimento Universal de Formatos:** Suporta links padrão de navegador (`youtube.com/watch?v=...`), links curtos de compartilhamento (`youtu.be/...`), YouTube Shorts (`youtube.com/shorts/...`), transmissões ao vivo (`youtube.com/live/...`), links móveis (`m.youtube.com/...`) e tags completas `<iframe>` copiadas da caixa de diálogo do YouTube.
     - **Preservação de Parâmetros de Tempo:** Converte automaticamente marcadores de início (`?t=120`, `?t=2m15s` ou `?start=120`) para o parâmetro canônico do player embed (`?start=120`).
     - **Inserção Atômica com Suporte a Desfazer (`Ctrl+Z`):** Insere o elemento `<figure class="video-container" contenteditable="false"><iframe ...></iframe></figure><p><br></p>` no ponto exato do cursor via `document.execCommand('insertHTML')`, viabilizando o comando Desfazer (`Ctrl+Z`) e criando um parágrafo vazio auxiliar para continuação imediata da digitação.
     - **CSS Híbrido e Responsivo 16:9:** O contêiner `.video-container` utiliza `aspect-ratio: 16 / 9`, largura total (`width: 100%`), bordas arredondadas e sombra suave, assegurando visualização impecável tanto no preview do canvas quanto nos temas públicos para desktop e dispositivos móveis.
   - **CSS Híbrido e Responsivo para Tabelas:** No desktop (> 768px), as tabelas utilizam `display: table; width: 100%; border-collapse: collapse;` preenchendo toda a largura visual sem distorção; em dispositivos móveis (<= 768px), ativam `display: block; overflow-x: auto; -webkit-overflow-scrolling: touch;`, permitindo rolagem horizontal suave no celular sem quebrar a largura da página.

2. **Seletor de Mídias em Modal (Estilo WordPress):**
   - **Imagem de Destaque:** Botão `[📷 Selecionar da Biblioteca]` abre um modal overlay completo. Exibe miniaturas, dimensões, peso e busca em tempo real por nome.
   - **Upload Integrado:** Permite enviar novas fotos do computador direto pelo modal sem sair da redação.
   - **Prévia e Remoção:** Ao confirmar, exibe prévia em proporção 16:9 no formulário com botão de remoção rápida `[✕ Remover Imagem]`.
   - **Inserção no Corpo da Notícia:** O botão `[📷 Inserir Foto]` da barra de ferramentas insere a imagem selecionada com `<figure>`, `<img>` responsiva e `<figcaption>`.

3. **Gerenciamento de Slug / URL Permanente:**
   - Campo dedicado **Slug / URL Permanente** exibido logo abaixo do título com prévia em tempo real (`/noticia/slug/`).
   - Sincronização automática enquanto o jornalista digita o título (com conversão para minúsculas, remoção de acentos e caracteres especiais).
   - Botão `Auto 🪄` para regeneração a qualquer momento e permissão para digitação manual livre.
   - **Resolução Automática de Colisões no Core (`PostService.php`):** Caso um slug já exista no banco para outro post, o sistema adiciona automaticamente sufixos numéricos (`-2`, `-3`), evitando falhas de chave duplicada.

4. **SEO Nativo com Primary Focus Keyword:**
   - Campo dedicado para **Palavra-chave Principal (Focus Keyword)** para orientar a estratégia de ranqueamento nos motores de busca, além do Título SEO (`seo_title`) e Meta Description (`seo_description`).

5. **Validação, Sanitização e Compilação:**
   - Autenticar, autorizar ação e campos, verificar CSRF e sanitizar o HTML no servidor via `BlockCompiler::sanitizeHtml`.
   - O `BlockCompiler::htmlToBlocks` converte o HTML semântico sanitizado em estrutura de blocos JSON (`content_json`) para consumo de APIs headless e aplicativos móveis.

6. **Salvar Rascunho ou Publicar:**
   - Criar snapshot em `post_revisions` com JSON e HTML compilado na mesma transação. Em conteúdo ainda não publicado, atualizar também `posts` com versão e data editorial explícitas.
   - Somente editor ou administrador pode publicar. Conflitos de edição concorrente são detectados via locking otimista (`version`).
   - Após o commit, dispara a invalidação atômica do cache FastCGI das URLs afetadas (Home, Notícia e Categorias).

### 6.2. Contabilização de Visualizações (`post_stats.views`) com Cache Nginx Ativo

Como o Nginx entrega a página do cache estático sem invocar o interpretador PHP, a contagem de visualizações não pode depender da renderização síncrona da página:

1. **Rota Assíncrona Leve e Fast-Path (`POST /api/view/{id}` e `POST /api/view/page/{id}` — PERF-03):**
   * **Fast-Path no Front Controller (`public/index.php`):** Como o beacon de visualização é o endpoint PHP de maior volume de requisições por segundo em produção (disparado a cada leitura no frontend mesmo em páginas em cache no Nginx), o Front Controller intercepta o método `POST` sob a regex exata `~^/api/view/(?:(page)/)?([0-9]+)/?$~` no topo do arquivo — antes de emitir cabeçalhos HTML/CSP e antes do carregamento de `core/bootstrap.php`. Ele preenche `$_GET['id']` (e `$_GET['type'] = 'page'` quando aplicável) e despacha diretamente para `require __DIR__ . '/api/view.php'; exit;`.
   * **Bypass Completo de Overhead:** O fast-path evita 100% da inicialização de banco em `bootstrap.php`, carregamento de `Settings::applyToConfig()`, `ThemeManager`, `PluginManager`, execução de hooks e queries de auto-promoção de agendados (`PostService::promoteScheduledPosts()`).
   * **Micro-Bootstrap Autônomo e Resiliente (`public/api/view.php`):** Inicialização enxuta carregando exclusivamente `config.php`, `core/Database.php` e `core/Security.php`. Detecta se o ambiente já foi previamente inicializado (`$alreadyBootstrapped`) para reaproveitar a conexão PDO ativa sem chamar `Database::init()` (eliminando o reset `self::$instance = null` e a dupla conexão PDO). Em modo standalone, define `$GLOBALS['config'] = $config;`, direciona `error_log` para `storage/logs/error.log` (alinhado ao `bootstrap.php`), silencia warnings transitórios em produção (`display_errors = 0`, `log_errors = 1`), aplica a guarda fail-fast de segurança de `hmac_secret` e executa `Database::init()` apenas uma vez. Em execuções não-CLI, registra eventos diagnósticos compactos (`[ViewCounter 403]`, `[ViewCounter 404]` e `[ViewCounter Dedupe]`) sem expor IP em texto claro.
   * Usar rotas canônicas sem sessão, cookies ou privilégios de autenticação. Retorna sempre `Cache-Control: no-store` e HTTP 204 No Content para requisições bem-sucedidas.
   * Validar método, ID inteiro positivo, origem conforme a seção 8.3 e visibilidade pública atual do artigo. IDs inexistentes, rascunhos e arquivados não recebem incrementos e retornam a mesma resposta 404.
   * Depois do controle de abuso, executar incremento atômico via PDO dentro da mesma transação: para artigos, `UPSERT` atômico em `post_stats` (`INSERT INTO post_stats (post_id, views) VALUES (?, 1) ON DUPLICATE KEY UPDATE views = views + 1` no MySQL / `ON CONFLICT(post_id) DO UPDATE SET views = views + 1` no SQLite), evitando perda silenciosa caso alguma publicação não possua linha prévia; para páginas institucionais, `UPDATE pages SET views = views + 1 WHERE id = ?`.
   * Essa operação não escreve em `posts`, não altera a data de edição e não dispara a invalidação do cache editorial. O utilitário `php bin/diagnose-views.php` permite auditar em modo somente-leitura posts sem registro em `post_stats`, distribuição de `ip_hash` em `view_dedupe` e parâmetros ativos, enquanto `nginx/speedracing-tunnel.conf` oferece `access_log /var/log/nginx/speedracing_views.log` condicional via `map $sr_request_path $sr_log_views` exclusivamente para `/api/view/*`.
2. **Disparo pelo Frontend (Todos os Temas):**
   * Os scripts públicos (`themes/portal-noticias/assets/js/app.js`, espelho em `public/assets/themes/portal-noticias/js/app.js` e `public/assets/js/app.js` usado por `empresa`, `suainternet` e `templates/`) disparam imediatamente quando `document.readyState !== 'loading'` (ou no `DOMContentLoaded`), verificam o retorno booleano de `navigator.sendBeacon(endpoint)` e acionam o fallback `fetch(endpoint, { method: 'POST', keepalive: true, credentials: 'same-origin' })` sempre que `sendBeacon` retornar `false` ou lançar exceção.
   * Todos os templates de artigos e páginas (`portal-noticias`, `empresa`, `suainternet` — incluindo as 18 subpáginas customizadas em `themes/suainternet/pages/` via `<main data-view-endpoint>` em `themes/suainternet/header.php` — e `templates/`) respeitam a guarda `empty($isPreview)` para não contabilizar pré-visualizações editoriais.
   * O script ignora ambientes automatizados (`navigator.webdriver`) e crawlers/ferramentas de inspeção conhecidos no `navigator.userAgent` (usando delimitador `\b` para `bot`, além de `Googlebot`, `Google-InspectionTool`, `Bingbot`, `Lighthouse`, `HeadlessChrome`, etc.), evitando falsos positivos em nomes de dispositivos e impedindo que robôs inflam `post_stats.views` (`/api/` permanece em `Disallow` no `robots.txt`).
   * Executar o script externo uma vez de forma assíncrona, sem aguardar sua resposta para liberar a interface. O impacto sobre LCP deve ser medido; a execução assíncrona não garante impacto zero. Falhas do contador não impedem a leitura.
3. **Controle de Abuso / Rate Limiting:**
   * Aplicar limite geral no Nginx por IP, inicialmente 60 requisições por minuto com burst 10, e aceitar no máximo um incremento por IP e artigo a cada 30 segundos na aplicação. Requisições duplicadas retornam 204 sem novo incremento; excesso do limite geral retorna 429.
   * Persistir a deduplicação em `view_dedupe`, com chave primária composta `(post_id, ip_hash)` e `expires_at`. A aquisição/renovação da janela é atômica e transacional junto com o incremento; uma leitura seguida de escrita sem bloqueio não é suficiente. Limpar registros expirados periodicamente.
* **Suporte a Páginas Institucionais e Notícias em `view_dedupe`:** A coluna `post_id` é do tipo `BIGINT NOT NULL` (assinado) e desacoplada de chave estrangeira estrita para acomodar simultaneamente matérias (IDs positivos com rotas `/api/view/{id}`) e páginas institucionais (IDs negativos com rotas canônicas `/api/view/page/{id}`) sem colisões de chave nem violação referencial.
   * Usar HMAC-SHA-256 do IP normalizado com segredo do servidor para `ip_hash`, sem guardar o IP em claro nessa tabela. A expiração lógica ocorre após 30 segundos e a limpeza física deve ocorrer em até 24 horas. Cabeçalhos de IP encaminhado só são aceitos de proxies configurados como confiáveis.
   * As visualizações são estimativas: bloqueadores, IPs compartilhados e robôs afetam o resultado. Validação de origem bloqueia certos abusos de navegador, mas não autentica robôs que forjam cabeçalhos.
4. **Alternativa para Tráfego Massivo:**
   * Em portais com dezenas de milhões de pageviews/dia, o endpoint pode gravar em um buffer Redis ou as visualizações podem ser agregadas periodicamente via análise de logs do Nginx (`access.log`). A consolidação desses incrementos deve atualizar exclusivamente `post_stats.views`.

### 6.3. Critérios de Aceitação para Datas Editoriais e Estatísticas

* Criar um artigo deve criar exatamente uma linha correspondente em `post_stats`, com zero visualizações; uma falha nessa inicialização deve desfazer a criação do artigo.
* Incrementos de visualizações, inclusive simultâneos, devem preservar a soma dos incrementos aceitos e manter `posts.updated_at` inalterado.
* Uma alteração editorial efetiva aplicada a `posts` deve atualizar `updated_at` explicitamente, sem modificar o contador; salvar revisão de artigo publicado ou salvar sem alterações deve preservar a data pública.
* Excluir definitivamente um artigo deve remover sua linha de estatísticas automaticamente.

### 6.4. Estados e Ações Editoriais

| Estado de `posts` | Visibilidade e comportamento |
| :--- | :--- |
| `draft` | Estado inicial; privado; `published_at` é NULL antes da primeira publicação |
| `pending_review` | Artigo ainda não publicado enviado para revisão; privado |
| `published` | Versão aprovada pública; edições seguintes ficam em revisões privadas |
| `archived` | Retirado de circulação; preserva conteúdo, histórico e eventual data da primeira publicação |

* Ações explícitas: **Salvar rascunho**, **Enviar para revisão**, **Publicar**, **Atualizar publicação** e **Arquivar**. Autor envia seus textos; editor/administrador aprova e publica. Devolver para ajustes retorna o rascunho ou a revisão pendente ao estado `draft`.
* Em artigo publicado, o envio para revisão altera o estado de `post_revisions`, mantendo `posts.status = 'published'`. O estado privado da revisão não substitui o estado da versão pública.
* Restaurar artigo arquivado para trabalho editorial o leva a `draft`; republicar requer editor/administrador. Exclusão definitiva é administrativa e sujeita à política de backup.
* Prévia autenticada usa a revisão autorizada em rota privada, com `Cache-Control: private, no-store`. Nunca compartilhar uma URL pública como mecanismo de autorização de prévia.
* Agendamento fica para fase posterior: datas futuras não são publicação agendada na primeira fase. Publicar exige data não futura; uma futura extensão terá estado e executor periódico próprios.

### 6.5. Categorias, Tags e Escopo Inicial

Uma categoria principal por artigo na primeira fase. Seu nome e slug são definidos em catálogo controlado por editor/administrador, mantido fora das requisições públicas de escrita; não gerar a identidade de uma categoria livremente a cada salvamento. O campo `category` guarda o slug canônico indexável, com **categoria padrão configurável por site** via `Settings::get('default_category', 'geral')` (`PostService::getDefaultCategory()`) e alterável no painel `/admin/categories.php` (**Tornar Padrão**), permitindo desativar ou remover `/categoria/geral/` com segurança em sites cujo nicho utiliza outra categoria padrão (ex.: `tecnologia`). Categorias ativas sem artigos publicados retornam **HTTP `404`** em `/categoria/{slug}/` e são omitidas automaticamente de `/sitemap-main.xml`, `/llms.txt` e da sidebar do blog. Mudanças de slug exigem atualização dos artigos afetados, redirecionamentos e invalidação correspondente.

`tags` contém uma lista normalizada separada por vírgulas, sem vírgulas dentro de cada tag, com limite total de 255 caracteres. As rotas `/tag/{tag}/` e `/tag/{tag}/page/{page}/` retornam **HTTP `404`** quando a tag não existe ou não possui artigos publicados (eliminando Soft 404 e evitando poluição do cache com entradas vazias), e todas as páginas de tag válidas emitem `<meta name="robots" content="noindex, follow">` para evitar diluição do índice com *thin content*.

---

## 7. Estratégia de Cache, Invalidação e Permissões (Nginx FastCGI)

A entrega de uma página pública anônima já armazenada não executa a aplicação. O cache é permitido somente para rotas e respostas explicitamente elegíveis; login e APIs nunca dependem dele.

### 7.1. Elegibilidade, Rotas e Chave Canônica

Rotas públicas iniciais: `/`, `/page/{n}/`, `/noticia/{slug}/`, `/categoria/{slug}/`, `/categoria/{slug}/page/{n}/`, `/feed.xml` (e `/feed/`), `/categoria/{slug}/feed.xml` (e `/categoria/{slug}/feed/`), `/sitemap.xml`, `/sitemap-main.xml`, `/sitemap-posts-{part}.xml` e `/sitemap-news.xml`. A paginação inicia em 2; página 1 redireciona para a listagem principal. O `/sitemap.xml` gera um `<sitemapindex>` padrão particionado (5.000 URLs por arquivo em `/sitemap-posts-{part}.xml` e páginas/categorias em `/sitemap-main.xml`), suportando a indexação de mais de 50.000 artigos sem sobrecarga de memória ou timeout. Slugs são validados e únicos no seu escopo. Host, HTTPS e política de barra final são canônicos e aplicados antes do cache. URLs legadas são tratadas pela migração, sem mudar silenciosamente os links antigos.

| Condição | Política |
| :--- | :--- |
| GET/HEAD anônimo, rota pública permitida, sem query string e resposta 200 | Pode ler e gravar cache |
| `/admin/`, login, logout, ativação, redefinição, prévias e `/api/` | Nunca ler nem gravar cache |
| Cookie de sessão `LIGHTPRESSSESSID`, mesmo inválido, ou cabeçalho `Authorization` | Nunca ler nem gravar cache |
| Método diferente de GET/HEAD, query string ou rota não prevista | Nunca ler nem gravar cache |
| Resposta com `Set-Cookie`, indicação `private`/`no-store`/`no-cache` ou status diferente de 200 | Nunca gravar cache |

Requisições públicas elegíveis não iniciam sessão e não emitem cookies. A chave de cache FastCGI é normalizada utilizando a `$uri` canônica (sem query string) para as rotas públicas de conteúdo. Dessa forma, variações de URLs contendo parâmetros analíticos de campanhas (`?utm_source=...`, `?fbclid=...`, `?gclid=...`) compartilham exatamente a mesma entrada física de cache, permitindo que a purga de URLs canônicas invalide instantaneamente todas as cópias do artigo no disco. Consultas dinâmicas que alteram o resultado (`?q=` e `?s=`) continuam forçando o bypass completo do cache (`$lp_skip_cache = 1`).

Trecho de referência para a chave (não é um virtual host completo):

```nginx
# Contexto http: HEAD compartilha a entrada GET.

map $request_method $lp_cache_method {
    default $request_method;
    HEAD GET;
}

# Normalização da chave: extrai o caminho original antes do try_files para /index.php sem query string
map $request_uri $lp_request_path {
    ~*^(?<path>[^?]+) $path;
    default $request_uri;
}

fastcgi_cache_path /var/cache/nginx/lightpress levels=1:2 keys_zone=LIGHTPRESS:100m inactive=60m max_size=5g;
fastcgi_cache_key "$scheme$lp_cache_method$host$lp_request_path";

# Contexto location FastCGI: $lp_skip_cache deve ser definido por maps

# que implementem TODAS as exclusões de requisição da tabela acima.

fastcgi_cache LIGHTPRESS;
fastcgi_cache_methods GET HEAD;
fastcgi_cache_bypass $lp_skip_cache;
fastcgi_no_cache $lp_skip_cache $upstream_http_set_cookie;
fastcgi_cache_lock on;
fastcgi_cache_lock_timeout 5s;
fastcgi_cache_use_stale error timeout updating invalid_header http_500 http_503;
fastcgi_cache_background_update on;
```

A configuração final deve restringir gravação a respostas 200 e preservar o tratamento nativo dos cabeçalhos `Cache-Control`, `Set-Cookie`, `Vary` e `X-Accel-Expires`; não usar `fastcgi_ignore_headers` para contornar essas proteções. Os TTLs por rota são definidos na seção 7.3. O cookie de sessão configurado no PHP deve coincidir com o nome usado nos maps.

### 7.2. Purga Transacional, Permissões e Falhas

* **Permissões mínimas:** Usar grupo dedicado de cache compartilhado pelo Nginx e PHP-FPM, diretórios com herança de grupo/ACL e escrita efetiva nos diretórios internos. Não usar permissão global 777. O instalador deve criar e remover um arquivo de teste no caminho real; `is_writable()` isoladamente não valida toda a árvore.
* **Cálculo exato:** A chave é a concatenação de esquema, método normalizado `GET`, host canônico e URI canônica, idêntica à configuração do Nginx. Para `$hash = md5($key)`, o caminho com `levels=1:2` é:

  ```text
  /var/cache/nginx/lightpress/{substr(hash, -1)}/{substr(hash, -3, 2)}/{hash}
  ```

  Por exemplo, um hash terminado em `7fb` fica em `b/7f/{hash}`. Não inverter os dois caracteres do segundo diretório. O hash é usado apenas para localizar o cache, não para autenticação.
* **Trabalho persistente:** Na mesma transação da alteração pública, gravar em `cache_purge_jobs` o conjunto de URLs afetadas, ID do artigo, evento e valores anteriores/novos necessários. Após commit, tentar a purga síncrona. Rollback não dispara purga; salvar revisão privada também não.
* **URLs afetadas:** Purgar artigo antigo e novo, home, categoria antiga e nova, além de eventuais redirecionamentos anteriormente armazenados. Despublicação, arquivamento e exclusão também geram trabalho. Registrar URLs antigas antes da alteração ou exclusão; o trabalho deve sobreviver à exclusão do artigo.
* **Resultado verificável:** Arquivo já ausente é sucesso idempotente. Falha de permissão ou I/O gera log e mantém o trabalho pendente, com tentativas, próxima execução e último erro. O CLI `retry-cache-purge.php`, executado por cron a cada minuto com bloqueio contra sobreposição, reprocessa com backoff de 1, 5 e até 15 minutos, sem descartar falhas persistentes.
* **Estado no painel:** Distinguir gravação confirmada de propagação concluída. Falhas continuam visíveis ao administrador e não são apresentadas como publicação plenamente propagada. O worker retoma trabalhos interrompidos com lease expirável.
* **Concorrência:** Remover um arquivo não impede que uma requisição iniciada antes do commit termine gravando conteúdo antigo depois da purga. `fastcgi_cache_lock` reduz regenerações simultâneas, mas não resolve essa corrida. A implementação deve drenar as renderizações anteriores dentro de um tempo máximo configurado do upstream e repetir a purga após esse prazo antes de concluir o trabalho; novas renderizações devem ler o banco primário sem réplica atrasada. Esse protocolo precisa ser validado sob concorrência real.
* **Retirada de conteúdo:** Arquivamento ou exclusão não são considerados propagados enquanto a invalidação e a verificação final não terminarem. Durante esse intervalo, conteúdo anterior pode permanecer visível. Uma retirada urgente exige bypass temporário das URLs afetadas no Nginx, instalado e verificado pelo operador; apenas salvar no banco ou esperar o TTL não é garantia de retirada imediata.

Essa política evita servir conteúdo expirado em caso de falha por meio de `use_stale` ou atualização em segundo plano. Se uma CDN for adicionada, o trabalho de invalidação deve abranger também suas entradas; a topologia inicial não pressupõe cache HTML externo.

### 7.3. Estratégia para Páginas Secundárias, Paginações e Feeds

| Recurso | TTL máximo | Atualização |
| :--- | :--- | :--- |
| Artigo recente (publicado/editado até 24h) | 1 dia (86.400s) | Purga atômica em alteração ou despublicação; renova para 1 dia |
| Artigo de acervo (publicado há mais de 24h) | 10 dias (864.000s) | Congelado em disco/RAM; purga atômica imediata em alteração |
| Home e categoria, página principal | 5 minutos | Purga em alteração pública relevante |
| Paginações secundárias, feeds e sitemap | 5 minutos | Expiração natural para mudanças editoriais comuns |
| Rotas privadas, APIs, erros e redirecionamentos | Sem cache FastCGI | Resposta dinâmica ou estática apropriada |

O atraso de até 5 minutos nas listagens secundárias é uma regra explícita da primeira fase. Para retiradas urgentes, essas listagens e feeds também precisam de invalidação ou bypass direcionado, pois podem conter título, resumo ou conteúdo do artigo. Não executar varredura recursiva do disco a cada salvamento; manter catálogo das URLs cacheáveis conhecidas para os casos que exigem retirada direcionada.

### 7.4. Critérios de Aceitação do Cache

* Confirmar HIT após aquecimento de cada rota pública permitida, com GET e HEAD compartilhando a mesma entrada, e bypass para todas as condições privadas, inclusive cookie de sessão inválido, Authorization e query string.
* Provar que prévias, respostas com `Set-Cookie`, erros e conteúdo de usuários autenticados nunca são armazenados nem reaproveitados para anônimos.
* Testar mudança de slug/categoria, publicação, atualização, arquivamento e exclusão, verificando URLs antigas e novas e TTLs das listagens.
* Simular falha de permissão, interrupção do worker e renderização anterior ao commit terminando depois da primeira purga; verificar retentativa persistente e ausência do conteúdo antigo após a conclusão declarada.

### 7.5. Invalidação Seletiva na Borda com Cloudflare (API v4)

Para portais que utilizam proxy reverso e CDN da Cloudflare à frente do Nginx, o LightPress integra nativamente a purga seletiva de cache por URLs via API v4 (`core/CloudflareCache.php`).

#### Funcionamento da Purga Seletiva
- **Preservação de Assets Estáticos:** A purga invalida exclusivamente o HTML das páginas impactadas pela nova notícia (Home `/`, feeds RSS/Atom `/feed.xml` e `/feed/`, `/sitemap.xml`, a notícia recém-publicada `/{slug}/` e sua categoria `/categoria/{slug}/`). Imagens (`/uploads/`), CSS, JS e fontes continuam cacheados nos datacenters globais da Cloudflare, economizando banda e mantendo máxima performance.
- **Orquestração Concorrente:** O `CacheManager` orquestra a limpeza do cache FastCGI em disco (`/var/cache/nginx/wordpress`) e dispara a invalidação seletiva na Cloudflare em milissegundos.
- **Operação Não-Bloqueante (Fail-Safe):** A chamada cURL para a Cloudflare opera com timeout estrito de 5 segundos e tratamento defensivo via `error_log`. Falhas externas de conectividade nunca bloqueiam a publicação nem retornam erro 500 no painel editorial.
- **Lotes Determinísticos:** O envio de URLs é agrupado em lotes de até 30 arquivos por requisição, respeitando os limites da API v4 da Cloudflare.

#### Configuração (`config.local.php`)
```php
    'cloudflare' => [
        'enabled'    => true,
        'zone_id'    => 'SEU_ZONE_ID_DA_CLOUDFLARE',
        'api_token'  => 'SEU_API_TOKEN_COM_PERMISSAO_DE_PURGE',
        'timeout'    => 5,
    ],
```

#### Utilitário CLI (`bin/purge-cache.php`)
O LightPress disponibiliza um utilitário de linha de comando para validações e limpezas manuais:
```bash
# Validar credenciais e permissão real de purga na Cloudflare
php bin/purge-cache.php --test

# Purgar matéria específica (Home, Feeds, Sitemap e Notícia)
php bin/purge-cache.php --slug="alan-permane-racing-bulls-2031"

# Purgar Home, Feeds e Sitemap
php bin/purge-cache.php --home

# Purga total emergencial (Cloudflare Purge Everything + Disco FastCGI local)
php bin/purge-cache.php --all
```

#### Purga Controlada em Edição de Mídia (PERF-01)
Ao atualizar descrições visuais (`alt_text` / `caption`), o método `ImageProcessor::invalidateMediaMetadata()` adota purga seletiva estritamente delimitada:
- **Preservação de Cache de Artigos no Redis:** O grupo `'posts'` não é expurgado; apenas o grupo `'media'` e a memória do processo são limpos, eliminando o risco de *cache stampede*.
- **Paginações Delimitadas:** Invalida apenas até a página 3 da Home, Blog, Categoria e Tags (`min(3, (int)ceil($count / 12))`). Listagens secundárias (página 4 em diante) expiram naturalmente pelo TTL de 5 minutos da Seção 7.3.
- **Relacionados Recentes:** Limita o expurgo aos 8 artigos mais recentes da categoria (`ORDER BY published_at DESC LIMIT 8` e `published_at <= $nowUtc`), cobrindo o bloco de relacionados e evitando varreduras irrestritas no banco.
- **Contenção de Volume:** Reduz o total de URLs de dezenas de milhares para ~20–30 URLs, permitindo purga atômica imediata em lote único na Cloudflare e prevenindo sobrecarga de payload em `cache_purge_jobs`.

#### Deduplicação Sistemática de Purgas e Conclusão Atômica de Jobs (PERF-06)
Para eliminar a duplicação de requisições de borda e I/O de disco desnecessário no FastCGI Cache, o pipeline de invalidação opera com orquestração atômica desduplicada:
- **Conclusão Atômica Imediata (`CacheManager::completePurgeJob()`):** O `$jobId` gerado na transação editorial de `PostService::publishOrUpdate()`, `dashboard.php` (exclusão de matéria) e `ImageProcessor::invalidateMediaMetadata()` é capturado e, após o commit, a purga síncrona bem-sucedida (`empty($results) || !in_array(false, $results, true)`) atualiza imediatamente o status para `completed` no banco com `completed_at = CURRENT_TIMESTAMP`. O worker de retry (`bin/retry-cache-purge.php`) ignora o job, eliminando 100% das re-purgas automáticas após 1 minuto.
- **Quebra de Circularidade na Cloudflare:** `CloudflareCache::purgeOnPostPublish()` delega exclusivamente para `CacheManager::purgeUrls($urls, true)` quando a Cloudflare está ativa, disparando **1 única chamada HTTP** à API da Cloudflare por evento e expurgando o Nginx em disco em uma única passagem.
- **Controle Fino de Bypass (`$purgeCloudflare = true`):** O método `CacheManager::purgeUrls()` suporta o parâmetro opcional `$purgeCloudflare`, permitindo que rotinas diagnósticas e CLI (`bin/purge-cache.php --home`) limpem o Nginx local sem duplicar a invalidação da Cloudflare.
- **Resiliência e Tolerância a Falhas:** Falhas parciais em qualquer URL ou exceções de rede preservam o status `pending` do job, garantindo que o cron `retry-cache-purge.php` atue com retry e backoff exponencial sem perda de consistência eventual. Lotes grandes de mídia ($> 30$ URLs) permanecem assíncronos para o worker.

---

## 8. Diretrizes e Melhores Práticas de Segurança (Security by Design)

O LightPress adota uma postura defensiva em todas as camadas da aplicação, alinhada aos padrões de segurança modernos da indústria e OWASP Top 10:

### 8.1. Prevenção Contra Injeção SQL (SQLi)

* Uso obrigatório de **Prepared Statements nativos via PDO** em 100% das consultas que utilizam dados dinâmicos.
* Desativação explícita da emulação de prepares:
  ```php
  $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
  ```
* Tipagem rigorosa em parâmetros de consulta (ex: casting explícito de IDs para `int`).
* **Mitigação de LIKE Injection (Wildcard Escaping):** Todas as consultas dinâmicas que utilizam o operador `LIKE` realizam o escape prévio de caracteres curinga (`%`, `_` e `\`) através de `Security::escapeLike()` (`core/Security.php`), prevenindo varreduras completas no banco (Full Table Scan / DoS) ou cruzamento indevido de mídias com caracteres especiais.
* **Normalização de Parâmetros no PDO Wrapper (`Database::query`):** Suporte nativo tanto a parâmetros posicionais (`?`) quanto nomeados associativos (`['id' => 1]`), prefixando automaticamente os dois pontos (`:`) exigidos pelo `PDO::bindValue()`.

### 8.2. Prevenção Contra Cross-Site Scripting (XSS)

* **Compilação estruturada e Sanitização Rigorosa por DOMDocument:** O `BlockCompiler` valida tipos, tamanhos, profundidade e versão do esquema JSON. A primeira fase admite títulos h2/h3, parágrafos, negrito/ênfase, links, listas, citações e imagens com legenda. O HTML é construído por tipo de bloco e sanitizado via `\DOMDocument` através de uma whitelist estrita de tags e atributos autorizados por elemento (eliminando completamente eventos `on*`, atributos inline `style`, tags `<script>` e tags `<style>`, mesmo em casos de sintaxe HTML5 sem espaços como `<img/src="x"/onerror=alert(1)>`). Blocos desconhecidos são rejeitados com erro identificável, sem saída HTML arbitrária.
* **Normalização Semântica de Hierarquia de Cabeçalhos (`heading-order` / WCAG):** Ao sanitizar HTML (`BlockCompiler::sanitizeHtml()`) ou compilar blocos (`BlockCompiler::compile()`), `normalizeHeadingHierarchyDom()` e `computeNormalizedHeadingLevels()` garantem ordem sequencial descendente (`h2 -> h3 -> h4`, sob o `<h1>` do título da página) em novas publicações e edições: cabeçalhos anteriores ao primeiro `<h2>` são promovidos em bloco preservando irmãos (ex.: `[h3, h3, h2(FAQ)]` → `[h2, h2, h2]`), saltos locais maiores que `+1` (`h2 -> h4`) são ajustados para `+1` (`h2 -> h3`) e blocos de FAQ (`<details class="lp-faq-item">`) permanecem intactos, sem alterar matérias antigas não editadas no banco.
* **URLs e atributos:** Links aceitam somente esquemas explicitamente permitidos (`https`, `http` e `mailto`) ou caminhos internos validados. Imagens referenciam mídia conhecida do servidor; `srcset`, `type`, dimensões e variantes são gerados a partir do manifesto persistido. Proibir eventos `on*`, scripts, estilos arbitrários e URLs `javascript:` ou protocolo-relativas (`//`). Formatação inline também usa nós estruturados; strings de texto não são tratadas como HTML.
* **Segurança Estrita de Iframes (Embeds do YouTube):** Tags `<iframe>` são submetidas a validação rigorosa de origem pelo `BlockCompiler::extractYouTubeId()`. Apenas fontes oficiais do YouTube (`youtube.com`, `youtube-nocookie.com`, `youtu.be`) com identificador alfanumérico estrito de 11 caracteres (`^[a-zA-Z0-9_-]{11}$`) são autorizadas, normalizadas compulsoriamente para o domínio com privacidade reforçada `https://www.youtube-nocookie.com/embed/{id}` (sem cookies de rastreamento prévio) e atributos seguros (`loading="lazy"`, `referrerpolicy="strict-origin-when-cross-origin"`, `frameborder="0"`). Qualquer `iframe` apontando para domínios desconhecidos, servidores externos ou esquemas maliciosos (`javascript:`, `data:`) é sumariamente eliminado do DOM.
* **Escape em Templates & Defesa em Profundidade:** PHP nativo não oferece escape automático. Texto e atributos dinâmicos devem usar função de escape consistente com flags completas:
  ```php
  function e(string|null $value): string {
      return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }
  ```
  Páginas institucionais (`templates/page.php`) executam sanitização defensiva em profundidade via `BlockCompiler::sanitizeHtml()` antes da exibição para neutralizar qualquer possibilidade de XSS armazenado.
* **Escape Seguro em Interfaces JavaScript e Editores:** A função `escapeHtml()` utilizada nos editores administrativos (`editor.php` e `page-edit.php`) realiza o escape de todos os caracteres críticos (`&`, `<`, `>`, `"`, `'`). A inserção assíncrona de tags `<img>` via modal de mídia aplica `escapeHtml()` obrigatoriamente tanto no `src` quanto no `alt`/`figcaption`, garantindo integridade contra injeção contextual em atributos.
* **HTML compilado:** Somente `content_html` produzido pelo compilador e armazenado pelo fluxo autorizado pode ser renderizado como HTML sem passar por `e()` novamente. JSON-LD e dados inseridos em scripts usam serialização JSON apropriada ao contexto, não apenas escape HTML. A migração obedece à mesma fronteira de confiança.

### 8.3. Proteção Contra Cross-Site Request Forgery (CSRF)

* Toda operação mutacional administrativa, inclusive login, logout, uploads, publicação e gestão de usuários, exige token CSRF gerado por `bin2hex(random_bytes(32))`, armazenado na sessão e validado com `hash_equals()`. Formulários usam campo oculto; APIs do admin exigem `X-CSRF-Token`. GET/HEAD nunca executam essas mutações.
* **Logout e Destaques via POST:** O encerramento de sessão (`logout`) e a alternância de destaques na Home (`toggle_featured_id`) são realizados estritamente via requisições `POST` com tokens em campos ocultos (`<input type="hidden">`), eliminando qualquer exposição de tokens CSRF em URLs, histórico de navegação, logs de servidores web (`access.log`) ou cabeçalhos `Referer`.
* **Exceção pública explícita:** `POST /api/view/{id}` não usa token de sessão, não inicia sessão e não concede privilégios de conta. Somente o registro limitado de visualizações é permitido, com as validações e deduplicação da seção 6.2. Nenhum outro endpoint herda automaticamente essa exceção.
* **Origem do contador (`Security::validatePublicOrigin`):** Quando `Sec-Fetch-Site` estiver presente, exigir estritamente `same-origin` (rejeitando `cross-site`, `same-site` e `none`). Se `Origin` estiver presente, ele também deve coincidir exatamente com a origem canônica configurada, incluindo esquema e porta efetiva (`null` é rejeitado); na ausência de `Origin`, valida `Referer` se presente. Caso `Origin` e `Referer` tenham sido omitidos por WebViews móveis ou perfis de privacidade no `sendBeacon`, mas `Sec-Fetch-Site: same-origin` esteja presente (cabeçalho Fetch Metadata protegido pelo navegador), a requisição é autorizada.
* **Compatibilidade:** Na ausência de Fetch Metadata (`Sec-Fetch-Site`), exigir `Origin` válido ou, se ausente, validar a origem extraída de `Referer`. Ausência de todas essas evidências retorna `403` sem incrementar. Nunca comparar domínios por substring nem confiar no Host recebido para definir a origem autorizada.
* Não habilitar CORS para origens externas no contador. A ausência de CORS não substitui a validação, pois requisições simples podem chegar ao servidor sem preflight. Testar tanto `sendBeacon` quanto `fetch(..., {method: 'POST', keepalive: true})` nos navegadores homologados.
* Formulários de ativação/redefinição também validam CSRF; o token de redefinição prova autorização para trocar a senha, não deve ser consumido por um GET de abertura de link.

### 8.4. Autenticação e Gestão Segura de Sessões

* **Hashing de Senhas:** Utilização exclusiva do algoritmo nativo **Argon2id** (`PASSWORD_ARGON2ID`) para hash e verificação de senhas de usuários.
* **Hardening de Cookies de Sessão:**
  ```php
  session_name('LIGHTPRESSSESSID');
  session_start([
      'cookie_lifetime' => 0,
      'cookie_path' => '/',
      'cookie_domain' => '',
      'cookie_secure' => true,      // HTTPS obrigatório
      'cookie_httponly' => true,    // Proteção contra roubo via JS
      'cookie_samesite' => 'Strict',// Mitigação contra CSRF
      'use_strict_mode' => true,
  ]);
  ```
* **Regeneração de Sessão:** Chamada obrigatória a `session_regenerate_id(true)` após login com sucesso para prevenir ataques de fixação de sessão.
* **Proteção contra Força Bruta com Locks Concorrentes:** Validação de proxies reversos confiáveis (Cloudflare, localhost) em `Security::getClientIp()` antes de confiar em cabeçalhos como `X-Forwarded-For` ou `CF-Connecting-IP`. Limitação estrita de tentativas de login baseada no IP real do cliente (`Security::checkLoginRateLimit()` e `Security::recordLoginFailure()`), sincronizada com travas de arquivo `flock()` (`LOCK_SH` para leituras seguras e `LOCK_EX` para escrita atômica), neutralizando race conditions de ataques concorrentes paralelos que tentem corromper ou resetar o arquivo de rate limit.
* **Sessões Revogáveis e Centralização de Autenticação (`Security::requireAuth`):** Todas as rotas administrativas e APIs internas validam o acesso através de `Security::requireAuth(?string $action, ?array $roles, ?array $config)`, que consulta em tempo real o estado da conta e a versão da sessão (`session_version`). Caso a conta seja desativada (`is_active = 0`), a senha redefinida ou o usuário deslogado remotamente, qualquer requisição (página HTML ou chamada assíncrona AJAX/JSON) é imediatamente rejeitada e a sessão invalidada.
* **Tokens e Bloqueio Concorrente:** Ativação expira em até 24 horas; redefinição, em até 1 hora. Tokens são de uso único, validados com CSRF obrigatório e protegidos contra race conditions através de lock pessimista (`SELECT ... FOR UPDATE`) dentro de transações de banco de dados. Limitar solicitação e validação por IP e conta, usar mensagens que não revelem a existência do e-mail e não registrar tokens/URLs completas em logs.
* **Conclusão segura:** Ao definir senha Argon2id, consumir o token, remover `password_reset_required` e revogar os demais tokens e sessões em uma transação. Somente na ativação válida de conta pendente, liberar também `is_active`; um bloqueio administrativo revoga tokens de ativação e não pode ser desfeito por simples redefinição de senha. Não autenticar automaticamente após redefinição.

### 8.4.1. Autorização por Perfil, Artigo e Campo

| Ação | Autor | Editor | Administrador |
| :--- | :--- | :--- | :--- |
| Criar artigo | Sim, em sua própria autoria | Sim | Sim |
| Editar rascunho ou criar revisão | Apenas artigos próprios | Qualquer artigo | Qualquer artigo |
| Enviar para revisão | Apenas artigos próprios | Qualquer artigo | Qualquer artigo |
| Publicar, atualizar versão pública, arquivar | Não | Sim | Sim |
| Alterar autoria, destaque e catálogo de categorias | Não | Sim | Sim |
| Gerir usuários, perfis e configurações | Não | Não | Sim |
| Excluir definitivamente artigos | Não | Apenas artigos de sua própria autoria | Sim |

* Centralizar as decisões em `Authorization.php`, por exemplo `can($user, $action, $post)`, com negação por padrão. Verificar todas as requisições e operações de serviço, incluindo AJAX, prévias, upload e aplicação de revisões.
* IDs recebidos nunca provam propriedade. Conferir `posts.user_id` e validar campos permitidos por perfil; um autor não pode forjar `user_id`, `status`, destaque ou privilégios no JSON. O vínculo de uma imagem a um artigo também exige autorização sobre ambos.
* Contas novas e importadas recebem `author` por padrão. Promoções são explícitas e administrativas. Impedir remoção, desativação ou rebaixamento do último administrador ativo.
* **Proteção Atômica do Último Administrador:** O sistema valida ativamente `COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?` atomicamente dentro de `Database::transaction()` com bloqueio pessimista `FOR UPDATE` (no MySQL), tanto na alteração de perfil/papel (`action=edit`) quanto na alternância de bloqueio (`toggle_id`), prevenindo condições de corrida onde dois administradores tentem rebaixar ou desativar um ao outro concorrentemente.
* Testar acesso horizontal (autor tentando editar outro autor), acesso vertical (autor tentando publicar/administrar), mudança de perfil com sessão aberta e bloqueio de conta. Ocultar botões na interface não substitui essas verificações.

### 8.5. Blindagem do Diretório de Uploads e Execução de Arquivos

* **Bloqueio de Execução no Nginx:** O diretório público `/public/uploads/` nunca deve processar ou executar scripts PHP:
  ```nginx
  location ^~ /uploads/ {
      location ~ \.(php|phtml|phar|pl|py|cgi|sh)$ {
          deny all;
          return 404;
      }
      try_files $uri =404;
      add_header X-Content-Type-Options "nosniff";
  }
  ```
* **Bloqueio de Execução no Apache / LiteSpeed:** O diretório `/public/uploads/` conta com arquivo dedicado `.htaccess` contendo bloqueio estrito via `<FilesMatch "\.(php|phtml|phar|pl|py|cgi|sh)$"> Require all denied </FilesMatch>` (compatível com Apache 2.2 e 2.4+), isolando a proteção aos uploads sem impactar o front-controller da raiz pública.
* Arquivos são armazenados com extensões padronizadas restritas (`.webp`, `.avif`) e nomes semânticos sanitizados preservados para SEO com detecção completa de colisão de variantes.
* **Exclusão Segura contra Path Traversal:** Ao excluir imagens e variantes na biblioteca de mídia (`public/admin/media.php`), a aplicação resolve o caminho canônico com `realpath()` e garante a terminação com barra separadora (`/`) no diretório base (`$baseUploadDir = rtrim(..., '/') . '/'`), além de exigir `is_file()` antes de invocar `unlink()`. Isso impede que diretórios irmãos de mesmo prefixo (ex: `/public/uploads_backup/`) ou tentativas de navegação arbitrária via `/../` contornem a proteção.

### 8.6. Cabeçalhos HTTP de Segurança Defensivos

O servidor web e o PHP devem injetar cabeçalhos modernos para proteger o usuário final:
```nginx
# Prevenção de MIME sniffing

add_header X-Content-Type-Options "nosniff" always;

# Prevenção de Clickjacking

add_header X-Frame-Options "SAMEORIGIN" always;

# Controle estrito de Referrer

add_header Referrer-Policy "strict-origin-when-cross-origin" always;

# Restrição de APIs do navegador

add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=()" always;

# Forçar HTTPS permanente

add_header Strict-Transport-Security "max-age=31536000; includeSubDomains; preload" always;

# Content Security Policy (CSP) base sem 'unsafe-inline' (scripts estáticos em /assets/js/)

add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self';" always;
```

### 8.7. Permissões de Pastas e Coexistência com FTP/SSH (0775 / 0664)

Para viabilizar fluxos mistos em que fotos e acervos são manipulados tanto pela aplicação web (usuário `www-data`) quanto por clientes SFTP/FTP (ex: FileZilla com usuário de sistema `notebook`), o sistema adota:
* **Diretórios de Upload:** Criados com máscara octal `0775` (`rwxrwxr-x`) e SGID ativo (`chmod g+s`), garantindo que novas pastas herdem automaticamente o grupo proprietário (`www-data`).
* **Arquivos de Mídia Gerados:** Criados com permissão `0664` (`rw-rw-r--`), permitindo leitura e exclusão mútua por ambos os usuários sem conflitos de propriedade.

### 8.8. Configurações Dinâmicas do Portal (`core/Settings.php` e `/admin/settings.php`)

O gerenciamento de metadados fundamentais do portal opera desacoplado de arquivos estáticos, permitindo ajustes em tempo real via Painel Administrativo com propagação imediata:
* **Tabela `settings`:** Modelo chave-valor (`key`, `value`, `updated_at`) com persistência via `REPLACE INTO` atômico e cache em memória durante o ciclo de vida da requisição.
* **Propagação Central (`core/bootstrap.php`):** Sobrescreve dinamicamente `$config['app']['name']`, `$config['app']['description']`, `$config['app']['favicon']` e `$config['app']['display_timezone']`.
* **Ciclo de Inicialização Seguro e Descriptografia Precoce (`core/bootstrap.php`):** Durante o boot, `$GLOBALS['config']` é disponibilizado imediatamente e `Settings::init($config['security']['encryption_key'] ?? null)` inicializa em memória a chave binária de criptografia (32 bytes via SHA-256) antes de qualquer leitura do banco (`Database::init`) ou aplicação de configurações (`Settings::applyToConfig`), garantindo que plugins ou serviços carregados precocemente (como `redis-cache-pro`) possam decifrar credenciais em repouso sem falhas de ordem de boot (CWE-665 / SEC-02).
* **Invalidação Proativa de Cache:** Salvar as configurações expurga imediatamente o FastCGI Cache da Home (`/`), sitemap e feeds RSS (`/feed.xml`).
* **Seletor de Fuso Horário:** Catálogo com fusos recomendados para motorsport e lista completa de offsets fixos de UTC-12 a UTC+14, ajustando `date_default_timezone_set()` de ponta a ponta.

### 8.9. SEO Dinâmico, Meta Tags Avançadas de Notícias e Compartilhamento Social (`core/Seo.php`)

Para maximizar a visibilidade editorial no Google Notícias, Google Discover e garantir compatibilidade universal com redes sociais (WhatsApp, X/Twitter, Facebook, LinkedIn):

* **Diretivas Avançadas de Indexação para Notícias:**
  - `<meta name='robots' content='index, max-snippet:-1, max-image-preview:large, max-video-preview:-1, follow' />`: Instrução explícita autorizando snippets sem truncamento e prévia em tamanho grande no Google Discover e resultados de pesquisa.
  - `<meta name="google" content="nositelinkssearchbox" >`: Desativa a caixa de pesquisa interna nos sitelinks do Google para artigos individuais.
* **Canonicalização e Twitter Cards:**
  - `<link rel="canonical" href="LINKDANOTÍCIA" />` e `<meta name="twitter:url" content="LINKDANOTÍCIA" />`: Vinculam formalmente a URL canônica com barra final (`/{slug}/`).
* **SEO Nativo vs Resumo com Prevenção de Duplicação:**
  - `<meta name="description" content="...">`: Consome prioritariamente o campo nativo `seo_description`. Caso vazio, utiliza automaticamente o subtítulo/resumo (`summary`). Os cabeçalhos de todos os temas (`templates/header.php` e `themes/*/header.php`) delegam essa tag exclusivamente a `Seo::renderMetaTags()` e aceitam `$extraHeadHtml` para injeção estruturada no `<head>`, prevenindo duplicatas.
* **Cobertura Completa de Contextos (`home`, `blog`, `category`, `tag`, `page`, `author`, `post`, `search`, `404`):**
  - `Seo::renderMetaTags()` gera canonical limpa, `max-image-preview:large`, `og:locale` (`pt_BR`), `og:image:alt` e metadados sociais em WebP para todas as rotas públicas indexáveis, emite `<meta name='robots' content='noindex, follow' />` em todas as páginas `tag` (evitando *thin content* no índice) e emite exclusivamente `<meta name="robots" content="noindex, follow">` (sem `canonical`) em `search` e `404`.
* **Palavra-chave Principal (Focus Keyword):**
  - `<meta name="keywords" content="...">`: Renderiza o campo `focus_keyword` cadastrado em artigos ou páginas institucionais com fallback transparente para o campo `tags` em artigos.
* **Otimização de Imagens e Dimensões Físicas:**
  - **Dimensões Físicas (`og:image:width` e `og:image:height`):** O método estático `Seo::getImageDimensions()` inspeciona localmente o arquivo físico com `@getimagesize()` (com fallback para 1200x675 px na proporção 16:9).
  - **Múltiplas Proporções para Discover (`16:9`, `4:3`, `1:1`):** `ImageProcessor::processUpload()` gera recortes WebP sem *upscaling* (`discover_16x9`, `discover_4x3`, `discover_1x1`), expostos via `ImageProcessor::getSchemaImageUrls()` na propriedade `"image"` do `NewsArticle`, enquanto `editor.php` e `page-edit.php` alertam quando a imagem destacada tem largura `< 1200px`.
  - **Imagem Segura WebP (`og:secure_url` e `og:image`):** Garante entrega com scheme seguro `https://` e conversão obrigatória para WebP (`ImageProcessor::toWebpUrl()`).
  - **Miniatura AVIF de Próxima Geração (`<meta name="thumbnail">`):** Aponta diretamente para a variante `.avif` de alta compressão (`ImageProcessor::toAvifUrl()`).
* **Schema.org `@graph` Unificado, E-E-A-T, `citation`, `FAQPage` e `VideoObject`:**
  - `Seo::renderJsonLd()` unifica `WebSite`, `Organization`, `BreadcrumbList` (4 níveis `Home -> Blog -> Categoria -> Título` em temas `corporate` e 3 níveis em temas `news`), `NewsArticle` (`isAccessibleForFree: true`, `about` para categoria via `Seo::resolveCategoryName()`, `mentions` para tags, `citation` preenchido automaticamente via `Seo::extractCitationsFromHtml()` com fontes primárias externas citadas no artigo, e `author` com `@id` e `sameAs`), `WebPage` + `BreadcrumbList` em páginas (respeitando `$context['custom_breadcrumb']`), `FAQPage` (injetado exclusivamente quando há blocos `<details class="lp-faq-item">` visíveis, inseridos ao final da matéria pelo editor e iniciando recolhidos no front-end), `VideoObject` (automático para embeds do YouTube) e `ProfilePage` + `Person` nas páginas públicas de autor (`/autor/{username}/`).
* **Blocos de Código, Escaneabilidade Técnica e Sanitização Segura (`MarkdownParser`, `BlockCompiler`):**
  - `MarkdownParser` processa blocos cercados ```` ```lang ... ``` ```` e código inline `` `...` `` antes das regras de ênfase e respeita fronteiras de palavra em `_..._`, preservando identificadores `snake_case` e URLs; `BlockCompiler` sanitiza e preserva `<pre>` e `<code>` (com whitelist estrita `language-*`), enquanto o tema `suainternet` adiciona botão **Copiar** CSP-safe e rolagem responsiva para tabelas.
* **Títulos Duplos, Freshness e Bloco "Em Resumo":**
  - `<title>` consome `seo_title` (Search), enquanto `og:title` e `twitter:title` usam `discover_title ?: title` (Discover/social).
  - Checkbox `is_significant_update` no `editor.php` controla a atualização de `updated_at` (`dateModified`) em matérias já publicadas sem bloquear a purga imediata de cache (`Seo.php` garante `dateModified >= datePublished`); os temas exibem *"Publicado em ... • Atualizado em ..."* quando há diferença > 5 minutos.
  - Campo `key_takeaways` renderiza `<aside class="lp-key-takeaways">` logo abaixo da foto principal e aparece em `## Em Resumo` na rota `/{slug}.md`.
* **Home, Categorias e Tags:** As tags `<meta property="og:image">` e `<meta name="twitter:image">` consomem dinamicamente o Favicon configurado no portal em WebP.

#### 8.9.1. Feeds RSS 2.0 Enriquecidos e Google News XML Sitemap (`/feed.xml`, `/categoria/{slug}/feed.xml`, `/sitemap-news.xml`)

Para indexação em tempo real pelo Googlebot-News e integração direta com a Central do Editor (**Google Publisher Center**), o sistema fornece um pipeline completo de feeds semânticos e sitemaps dedicados:

* **Feed RSS Geral (`/feed.xml` canônico; `/feed` e `/feed/` redirecionam com `301` direto para `/feed.xml`):**
  - **Namespaces XML Completos:** `xmlns:content="http://purl.org/rss/1.0/modules/content/"`, `xmlns:media="http://search.yahoo.com/mrss/"`, `xmlns:dc="http://purl.org/dc/elements/1.1/"` e `xmlns:atom="http://www.w3.org/2005/Atom"`.
  - **Headers de Frescor e Validação Condicional:** Emite `Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified` (GMT), `ETag` e responde `304 Not Modified` quando `If-None-Match` ou `If-Modified-Since` coincidirem (mantendo `X-Accel-Expires: 300` no FastCGI Cache interno).
  - **Imagens e Enclosures:** Imagem de destaque vinculada com compressão WebP em `<enclosure url="..." length="..." type="image/webp" />` e `<media:content medium="image" type="image/webp" width="..." height="...">`, resolvendo tamanho real em bytes e dimensões quando o arquivo existe localmente (omitindo `width`/`height` caso indisponíveis).
  - **Metadados Estruturados por Item:** `<lastBuildDate>` no `<channel>` (baseado no maior timestamp entre `published_at` e `updated_at`), autor do artigo em `<dc:creator>`, categoria editorial em `<category>`, resumo protegido em CDATA em `<description>` e corpo editorial completo em `<content:encoded><![CDATA[...]]></content:encoded>` com URLs relativas (`href`, `src`, `srcset`) convertidas para URLs absolutas.
  - **Padrão RFC 822:** Datas formatadas rigorosamente via `date(DATE_RSS, ...)` / `gmdate(DATE_RSS, ...)` e `<guid isPermaLink="true">` apontando para a URL canônica da notícia.
* **Feeds Específicos por Categoria Editorial (`/categoria/{slug}/feed.xml` canônico; `/categoria/{slug}/feed` e `/categoria/{slug}/feed/` redirecionam com `301` direto):**
  - **Seções Segmentadas no Google Publisher Center:** Permite cadastrar abas e editorias independentes na Central do Editor (ex.: Fórmula 1, Endurance, MotoGP, Stock Car).
  - **Validação de Banco e Proteção 404:** Consulta atômica no banco de dados para checagem da categoria; categorias inexistentes ou inativas respondem com HTTP 404 limpo.
  - **Isolamento de Conteúdo:** O canal filtra exclusivamente os últimos 50 artigos publicados daquela categoria (`WHERE category = ? AND status = 'published'`), com título contextualizado (`{Categoria} - {Nome do Portal}`).
  - **Autodescoberta de Feeds (`templates/header.php`, `themes/*/header.php`):** Injeção dinâmica no `<head>` de `<link rel="alternate" type="application/rss+xml" ...>` com URL absoluta (`canonical_origin`) apontando para o feed geral na Home e páginas comuns, e para o feed da categoria quando o leitor navega em `/categoria/{slug}/`.
* **Google News XML Sitemap Oficial (`/sitemap-news.xml`):**
  - **Janela Estrita de 48 Horas:** Atende com precisão cirúrgica às diretrizes obrigatórias do Googlebot-News (`published_at >= NOW() - 48h`). Matérias com mais de 48 horas deixam automaticamente o sitemap de notícias, permanecendo indexadas no sitemap mestre particionado (`/sitemap-posts-{part}.xml`).
  - **Namespaces Oficiais:** `xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"` e `xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"`.
  - **Estrutura de Notícia:** Tags `<news:news>`, `<news:publication>` (com `<news:name>` e `<news:language>pt</news:language>`), `<news:publication_date>` no padrão W3C/ISO 8601 (`date('c')`), `<news:title>` e `<image:image>` contendo exclusivamente `<image:loc>` apontando para a variante WebP da imagem de destaque (sem tags descontinuadas como `<image:title>`).
  - **Priorização no Índice Mestre:** O `/sitemap-news.xml` é referenciado no topo do `<sitemapindex>` em `/sitemap.xml`, garantindo descoberta prioritária pelo Googlebot.
* **Desempenho e Cache FastCGI:** Todos os endpoints XML operam com cabeçalho de cache de 5 minutos (`X-Accel-Expires: 300`), assegurando resposta instantânea (TTFB < 50 ms) sob tráfego massivo. Tanto `/feed.xml` (e feeds de categoria) quanto `/sitemap-news.xml` emitem `Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified`, `ETag` e respondem `304 Not Modified` em revalidações condicionais.
* **Suíte de Testes Automatizados (`bin/test-feeds-news.php`):** 38 asserções automatizadas validando sintaxe via SimpleXML, integridade dos namespaces, `<news:language>pt</news:language>`, ausência de `<image:title>`, enclosures WebP, filtro cronológico de 48h, isolamento de posts por categoria e status 404.

### 8.10. Módulo de Páginas Institucionais (`/admin/pages.php`, `/admin/page-edit.php`, `templates/page.php`)

Páginas estáticas corporativas (ex: *Nossa Equipe Editorial*, *Contato / Fale Conosco*, *Termos de Uso*, *Política de Privacidade*, *Código de Ética*) são gerenciadas isoladamente na tabela `pages`:
* **URLs Amigáveis na Raiz:** Servidas diretamente em `/{slug}/` com verificação transparente de colisão com notícias e palavras reservadas do sistema (`admin`, `api`, `uploads`, etc.).
* **Métricas de Leitura:** Contabilização atômica de visualizações (`views`) na tabela de páginas.
* **Auto-migração de Slugs:** O esquema migra automaticamente slugs legados (ex: `quem-somos` para `nossa-equipe`) mantendo links internos íntegros.
* **Editor Visual Moderno em Paridade com o Editor de Notícias (`/admin/page-edit.php`):**
  - **Canvas Visual Direto (`contenteditable`):** Escrita fluida e contínua com suporte a alternância em tempo real para código-fonte `</> HTML`.
  - **Limpador de Ctrl+V (Docs/Word):** Interceptação do evento de colagem com sanitização e descarte automático de spans inline, estilos proprietários do Office (`MsoNormal`) e wrappers de GUID do Google Docs.
  - **Barra de Ferramentas Rica Sticky (`top: 0px`):** Títulos de seção (H2, H3), parágrafos (P), negrito, itálico, sublinhado, listas com marcadores e numeradas, citações em destaque, links e atalho para a biblioteca de mídia.
  - **Modal de Mídias Estilo WordPress:** Seleção e upload de imagens com geração imediata de WebP/AVIF (priorizando `full_hd_url || full_url` na imagem de destaque e exibindo alerta de largura `< 1200px` para Google Discover), prévia 16:9 de imagem de destaque com botão de remoção rápida (`✕ Remover Imagem`) e inserção semântica (`<figure>`, `<figcaption>`).
  - **Publicação Ágil e Paridade Completa de SEO Nativo:** Botão de ação vermelha oficial (`#E10600`) em largura total, atalhos de rascunho, badges de status (`✓ Publicada no Ar` com link direto `Ver ↗`), campos completos de SEO (`focus_keyword`, `seo_title`, `discover_title` e `seo_description`), contadores de caracteres com barras de progresso e prévia ao vivo no Google (SERP Preview).

### 8.11. Biblioteca de Ícones Vetoriais SVG Inline (`core/Icon.php`)

Para eliminar o peso excessivo de fontes de ícones de terceiros (como Material Symbols Outlined, que excedia 1 MiB):
* Os ícones do sistema (`campaign`, `verified`, `sports_score`, `article`, `menu`, etc.) são renderizados diretamente como elementos `<svg>` puros embutidos no HTML.
* Zero dependência de CDN externa, zero requisições HTTP adicionais e suporte nativo às classes utilitárias de cor e tamanho do Tailwind CSS.

### 8.12. Pipeline de CSS Estático de Produção (Tailwind CSS)

Para assegurar nota máxima (**100/100**) no Google PageSpeed Insights (Mobile e Desktop), eliminar custos de processamento no navegador do leitor (TBT/LCP) e dispensar `unsafe-inline` na CSP, o portal utiliza uma compilação estática e minificada do Tailwind CSS:

* **Ponto de Entrada:** `src/input.css` (diretivas `@tailwind base`, `@tailwind components`, `@tailwind utilities` e personalizações globais de scrollbar para modos claro e escuro).
* **Configuração Oficial:** `tailwind.config.js` com suporte a `darkMode: 'class'`, varredura automática de templates (`./templates/**/*.php`, `./public/**/*.php`, `./core/**/*.php`) e mapeamento integral do design system Kinetic Apex Editorial (cores `racing-red`, `carbon-black`, tipografias `Space Grotesk` e `Work Sans`).
* **Saída Minificada:** `public/assets/style.css` (~29 KiB raw / ~5 a 6 KiB transferidos via gzip/brotli no Nginx).
* **Inclusão Otimizada com Cache-Busting (`templates/header.php`):**
  ```php
  <?php 
  $compiledCssPath = dirname(__DIR__) . '/public/assets/style.css';
  if (file_exists($compiledCssPath)): 
  ?>
      <link rel="stylesheet" href="/assets/style.css?v=<?= filemtime($compiledCssPath) ?>">
  <?php else: ?>
      <!-- Fallback automático para Play CDN caso style.css não exista em desenvolvimento -->
      <script src="https://cdn.tailwindcss.com"></script>
  <?php endif; ?>
  ```

#### Comandos de Desenvolvimento e Produção:

Sempre que novas classes de estilo ou modificações de layout forem feitas nos templates:

* **Compilar para Produção (Minificado):**
  ```bash
  npm run build:css
  ```
  *Executa `tailwindcss -i ./src/input.css -o ./public/assets/style.css --minify` gerando a versão de distribuição otimizada.*

* **Desenvolvimento Contínuo (Compilação Automática / Watch):**
  ```bash
  npm run watch:css
  ```
  *Monitora alterações em qualquer template ou arquivo PHP e recompila o CSS instantaneamente a cada salvamento.*

---

### 8.13. Arquitetura de Plugins e Extensões (Zero Bloatware)

Para permitir a extensão modular das capacidades do LightPress sem incorrer nos vícios estruturais do WordPress (consultas em cascata, lentidão em hooks desestruturados e tabelas EAV `postmeta`):

* **Isolamento Fora da Raiz Pública:** Módulos residem em `/plugins/{plugin-slug}/` fora do web root `/public`, com bloqueio nativo de execução direta via HTTP.
* **Sistema de Hooks Ultraleve (`core/Hook.php`):** Motor de Actions (`Hook::addAction`, `Hook::doAction`) e Filters (`Hook::addFilter`, `Hook::applyFilters`) com ordenação numérica de prioridade, sem dependências externas e com impacto inferior a 1 microssegundo.
* **Gerenciador de Ciclo de Vida (`core/PluginManager.php`):**
  - Descoberta declarativa através de `plugin.json` (sem execução de código PHP no momento da leitura de metadados).
  - Ativação e desativação transacionais persistidas em `settings.active_plugins` (carregado em memória durante o bootstrap sem queries SQL adicionais).
  - **Entrega Estática de Máxima Velocidade no Nginx:** Mapeamento de `/plugins/{slug}/assets/` para `/public/assets/plugins/{slug}/` (via link simbólico ou sincronização atômica) permitindo que arquivos CSS, JS e imagens sejam entregues diretamente pelo Nginx sem passar pelo PHP.
* **Sem EAV / Proibição de `postmeta`:** Se um plugin necessita de persistência relacional, cria suas próprias tabelas dedicadas (`CREATE TABLE IF NOT EXISTS plugin_{slug}_...`) com chaves primárias indexadas e foreign keys com `ON DELETE CASCADE`.
* **Disparo Pós-Commit e Fail-Safe:** Hooks de publicação (`post_published`) são disparados **estritamente após o commit da transação do banco e purga do cache FastCGI**, com timeouts curtos (3-4s via cURL nativo) para que falhas externas de rede nunca afetem a experiência da redação.
* **Menu Superior com Submenu Dinâmico (`core/AdminNav.php`):** Inclusão no cabeçalho administrativo do dropdown **Plugins ▾**, contendo acesso rápido a **Gerenciar Plugins** (`/admin/plugins.php`) e submenus diretos para as páginas de configuração dos plugins ativos (`/admin/plugin-settings.php?plugin={slug}`).

#### 8.13.1. Primeiro Plugin Oficial: Webhook Sender (`plugins/webhook-sender/`)

O primeiro módulo construído sobre a nova arquitetura é o **Webhook Sender** (documentação completa em [`Plugin-Webhook.md`](file:///c:/Web/lightpress/Plugin-Webhook.md)):

* **Multi-Servidores:** Permite cadastrar múltiplos endpoints (Discord, Slack, n8n, Zapier ou microserviços HTTP REST) separados por vírgula ou quebra de linha.
* **Tabela Relacional Própria (`plugin_webhook_sender_logs`):** Substituição radical das chaves `_das_discord_pending` do `postmeta` legado por tabela própria com chave estrangeira indexada para `posts(id)` e `ON DELETE CASCADE`.
* **Auto-Promoção Atômica de Agendados (`FOR UPDATE`):** Integração profunda com `PostService::promoteScheduledPosts()`, disparando notificações para notícias publicadas com data futura no momento exato em que vão ao ar.
* **Detecção Automática de Origem Canônica em CLI/Cron:** Em execuções de terminal ou cron onde `$_SERVER['HTTP_HOST']` não existe, utiliza `$config['app']['canonical_origin']` para gerar permalinks absolutos precisos.
* **Tolerância a Falhas de Rede (`is_success`):** Falhas transitórias externas (timeout ou HTTP 4xx/5xx) são sinalizadas como erro nos logs, permitindo retentativas manuais pelo painel ou nova execução, sem bloquear o sistema.
* **Interface Administrativa:** Painel integrado em `/admin/plugin-settings.php?plugin=webhook-sender` com teste de ping imediato e tabela de auditoria dos últimos envios com status de entrega e botão de reenvio em 1 clique.

#### 8.13.2. Segundo Plugin Oficial: AI Copilot (`plugins/ai-copilot/`)

O segundo módulo da plataforma adiciona assistência de Inteligência Artificial generativa e multimodal de alto nível para a redação, preservando integralmente os pilares do LightPress:

* **Zero Impacto no Frontend Público:** A execução de recursos de IA ocorre exclusivamente em rotas administrativas autenticadas (`/admin/`). Os leitores anônimos continuam recebendo 100% de cache FastCGI em HTML puro.
* **Grounding Estrito (Anti-Alucinação de Links):** A IA jamais inventa URLs ou títulos. O banco de dados MySQL do LightPress é a única fonte da verdade para matérias existentes; a IA atua apenas como curadora semântica dos resultados reais retornados pela busca determinística FULLTEXT.
* **Cliente HTTP Multiprovedor Leve (`src/AiClient.php`):** Motor cURL nativo com zero dependências externas, timeout rígido (8s padrão), parser tolerante a markdown e suporte a:
  - **Google Gemini API** (ex: `gemini-2.5-flash`);
  - **OpenAI API** (ex: `gpt-4o-mini`);
  - **Endpoints Locais / Compatíveis com OpenAI** (Ollama, vLLM ou automações n8n na rede local privada RFC 1918, com blindagem estrita contra SSRF e metadados de nuvem).
* **Precedência e Privacidade de Chaves de API:** Suporte prioritário a constantes em `config.local.php` (ex: `AI_COPILOT_GEMINI_API_KEY`, invisíveis no banco) com fallback seguro para persistência na tabela `settings` com mascaramento visual (`••••`).
* **Módulo 1: Linkagem Interna Inteligente (SEO Interno):**
  - **Pré-Filtragem Determinística FULLTEXT:** Extração de sementes semânticas a partir do título, tags e categoria, consultando o índice `idx_fulltext_search (title, summary, tags)` no MySQL para selecionar de 10 a 15 matérias candidatas reais publicadas.
  - **Pareamento e Ancoragem Semântica:** A IA seleciona os 2 a 4 artigos mais aderentes e indica o texto âncora literal (2 a 6 palavras) e a chamada para bloco "Leia Também".
  - **Validação de Substring Anti-Alucinação:** O backend e o JavaScript validam se o trecho sugerido existe de forma literal no texto (`mb_stripos`). Se falhar, o sistema converte automaticamente para o formato "Leia Também".
  - **Aplicação em 1 Clique (Abertura na Mesma Guia):** O editor visual insere o link `<a>` diretamente no `#editorCanvas` via manipulação segura de nós de texto no DOM (`setAttribute('href', ...)`) ou insere o bloco `Leia também:`. Links internos (`/...`, `#...` ou mesma origem) são preservados sem `target="_blank"` para abrir na mesma guia do navegador (inclusive ao re-salvar matérias no modo visual), enquanto links externos continuam abrindo em nova guia com `target="_blank" rel="noopener noreferrer"`; apenas o preview (`↗`) dentro do modal de sugestões permanece em nova guia.
* **Módulo 2: Visão Computacional no Catálogo de Mídias:**
  - **Economia Extrema de Tokens:** Em vez de enviar fotos originais pesadas de 8 MiB, o sistema envia a variante `intermediate` (1024px WebP, ~25 a 50 KiB) gerada pelo `ImageProcessor`, consumindo o mínimo de tokens visuais.
  - **Prompt Especializado em Automobilismo:** Retorna metadados em português do Brasil:
    - `alt_text`: Descrição objetiva para acessibilidade e Google Imagens (até 125 caracteres);
    - `caption`: Legenda jornalística contextualizada para `<figcaption>` (até 250 caracteres);
    - `ai_tags`: Palavras-chave visuais e técnicas separadas por vírgula (ex: "fórmula 1, ferrari, chuva, interlagos").
  - **Upload Não-Bloqueante:** O enriquecimento automático ocorre em background via JavaScript após a conclusão do upload físico, evitando timeouts e lentidão no Nginx/PHP-FPM.
  - **Busca por Conteúdo Visual em 30.000+ Fotos:** A consulta na biblioteca (`media.php` e `api/media.php`) pesquisa em `alt_text`, `caption` e `ai_tags`, permitindo localizar qualquer foto pelo que aparece nela (ex: buscando "chuva" ou "podio").
* **Auto-Migração Idempotente:** A ativação do plugin adiciona automaticamente as colunas `alt_text`, `caption` e `ai_tags` na tabela `media` tanto em MySQL quanto em SQLite.
* **Painel de Configurações Interativo:** Tela em `/admin/plugin-settings.php?plugin=ai-copilot` com botão **"⚡ Testar Conexão com a IA"** para checagem imediata de latência e conectividade com a API configurada.

#### 8.13.3. Terceiro Plugin Oficial: Redis Cache Pro (`plugins/redis-cache-pro/`)

O terceiro módulo corporativo do ecossistema LightPress introduz um motor de cache de objetos persistente em memória RAM com arquitetura de alta resiliência, baixa latência e concorrência extrema:

* **Desempenho C-Driver Nativo via PhpRedis:** Comunicação direta em nível de kernel sem overhead de bibliotecas PHP interpretadas, com suporte unificado a TCP, Unix Domain Socket, Sentinel e Cluster.
* **Invalidação Atômica em $O(1)$ (Sem `FLUSHDB` ou `KEYS *`):**
  - **Invalidação Global por Namespace:** Ao solicitar a limpeza do cache da aplicação, o motor gera e persiste instantaneamente um novo hash de geração em `lp_cache:global:version`. Todo o acervo anterior torna-se inacessível em microssegundos sem travar o servidor Redis.
  - **Invalidação Granular por Grupo:** Cada agrupamento de dados (`posts`, `settings`, `categories`, `users`, `transient`) possui versionamento próprio em `group:{group}:version`. Purgar o grupo de notícias não afeta configurações ou termos já aquecidos em memória.
  - **Desalocação Assíncrona com `UNLINK`:** Liberação de memória não-bloqueante no kernel do Redis, eliminando pausas na CPU causadas pelo comando `DEL` tradicional sobre objetos volumosos.
* **Disjuntor de Alta Resiliência (Circuit Breaker):**
  - Monitora falhas consecutivas de comunicação (timeout, recusa de conexão ou indisponibilidade).
  - Em 3 falhas seguidas, o disjuntor trip-out para o estado `OPEN`, ativando o modo de proteção por 30 segundos.
  - Durante o estado de bypass, as requisições transitam de forma transparente e segura pelo banco de dados relacional e cache efêmero da requisição, garantindo que o portal permaneça 100% no ar mesmo se o daemon Redis cair.
  - Transiciona suavemente para `HALF_OPEN` para testar a recuperação da infraestrutura antes de restaurar o estado `CLOSED`.
* **Proteção contra Cache Stampede (Dogpile Lock):**
  - Implementação de locks atômicos distribuídos `SET NX PX 5000` através do método `RedisCache::remember()`.
  - Ao expirar uma chave de alto acesso concorrente, apenas um worker recalcula a query pesada no MySQL enquanto as demais requisições aguardam brevemente ou recebem o valor sem sobrecarregar o banco de dados.
* **Separação de Banco (Split Database):**
  - Suporte a direcionar dados efêmeros e transientes para um banco secundário do Redis (ex: DB 1), isolando dados de sessão e requisições externas do banco principal de posts e configurações (DB 0).
* **Codecs Modernos de Alta Velocidade:**
  - Serializadores: suporte prioritário a `igbinary` (redução drástica de CPU e consumo de bytes em RAM) com fallback transparente para o serializador nativo do PHP.
  - Algoritmos de Compressão: detecção e aplicação automática de `zstd` (Zstandard) e `lz4` se compilados na extensão `phpredis`.
* **Auditoria de Cache e Pré-aquecimento Alinhado (`bin/audit-cache.php`, `WarmupService`, `Settings::getDirect()`):**
  - `Settings::getDirect()` evita que a detecção de plugins no bootstrap dispare `SELECT * FROM settings` antes da conexão ao Redis, permitindo que `Settings::getAll()` leia `all_settings` diretamente da RAM em cache HIT.
  - Todos os endpoints públicos de leitura (`public/index.php` incluindo `/busca/`, `public/api/categories.php`, `public/api/posts.php` e `public/api/search.php`) operam com `ObjectCache::remember()`, enquanto `WarmupService` aquece exatamente as chaves canônicas consumidas (`all_settings`, `post_slug:{slug}` em `post_items` e `all_active_categories`).
  - Use `php bin/audit-cache.php --http --url=https://seudominio.com.br` em produção para auditar OPcache, conexão `phpredis`, chaves críticas e cabeçalhos `X-FastCGI-Cache`.
* **Precedência de Configuração e Sobrescrita Segura:**
  - Prioridade estrita para a constante `WP_REDIS_CONFIG` em `config.local.php`, mantendo credenciais e parâmetros de infraestrutura sob controle de versão local/produção:
    ```php
    define('WP_REDIS_CONFIG', [
        'host'         => '127.0.0.1',
        'port'         => 6379,
        'password'     => null,
        'database'     => 0,
        'timeout'      => 1.0,
        'read_timeout' => 1.0,
        'prefix'       => 'speedracing_',
        'async_flush'  => true,
        'compression'  => 'zstd',
        'serializer'   => 'igbinary',
    ]);
    ```
* **Painel Administrativo com 5 Abas (`/admin/plugin-settings.php?plugin=redis-cache-pro`):**
  - **Aba 1 (Visão Geral & Telemetria 24h):** Radial Gauge animado de Hit Ratio (%), status do disjuntor, latência média RTT (ms), consumo de memória atual vs pico e gráfico vetorial interativo SVG com histórico de 24 horas.
  - **Aba 2 (Comandos em Tempo Real):** Query Profiler com as últimas 30 operações de cache executadas na requisição, duração em milissegundos e identificação do chamador no core.
  - **Aba 3 (Configuração & Pre-warming):** Parâmetros de rede e formulário de pré-aquecimento inteligente para configurações globais, matérias recentes e rotas estratégicas.
  - **Aba 4 (Grupos & Big Key Hunter):** Scanner incremental via cursor `SCAN` para localizar os 15 maiores objetos armazenados em RAM com botão para `UNLINK` individual e purga granular por grupo.
  - **Aba 5 (Alertas & Incidentes):** Disparo de webhooks ricos em formato embed (compatível com Discord, Slack, Teams e n8n) e alertas por e-mail em caso de pico de RAM ou disparo do Circuit Breaker.
* **Facade e Helpers de Cache (`\LightPress\Plugin\RedisCachePro\RedisCache`):**
  - Interface estática de alto nível: `get()`, `set()`, `delete()`, `remember()`, `flushGroup()`, `flush()` e `isConnected()`.
  - Invalidação automática vinculada aos hooks de ciclo de vida do LightPress (`post_saved`, `post_deleted`, `settings_updated`).

#### 8.13.4. Quarto Plugin Oficial: API Publisher & Application Passwords (`plugins/api-publisher/`)

O quarto módulo oficial do ecossistema LightPress viabiliza a ingestão contínua e automatizada de matérias geradas por IA ou esteiras externas (como o workflow **n8n** do Reddit/RSS) diretamente no banco de dados como **rascunhos (`draft`) para revisão editorial humana**:

* **Ingestão Exclusiva em Modo Rascunho:**
  - O endpoint força estritamente `status = 'draft'`, `is_featured = 0` e `published_at = NULL`.
  - Artigos ingeridos nunca impactam o FastCGI Cache do Nginx/Cloudflare, não entram em sitemaps/feeds e não acionam webhooks externos até que um editor humano revise e publique o conteúdo no painel.
* **Autenticação via Senhas de Aplicação (Application Passwords):**
  - **Isolamento de Segurança:** Senhas de aplicação funcionam exclusivamente na API REST (`/api/v1/posts` e `/api/v1/drafts`, via **HTTP Basic Auth** ou **Authorization: Bearer**) e são sumariamente rejeitadas no formulário web tradicional (`/admin/login.php`).
  - **Roteamento REST & Resposta `405` em JSON:** Rotas virtuais em `location ^~ /api/` no Nginx encaminham URIs sem arquivo físico ao Front Controller (`try_files $uri /index.php?$query_string;`), e chamadas `GET` em `/api/v1/posts` ou `/api/v1/drafts` retornam HTTP `405 Method Not Allowed` em JSON (`Allow: POST`).
  - **Formato Canônico e Lookup O(1):** Tokens estruturados no formato `lp_app_{8hex}_{32hex}` com prefixo indexado (`key_prefix`), eliminando DoS de CPU ao evitar cálculo massivo de hashes Argon2id sob concorrência.
  - **Proteção contra Timing Attacks:** Execução de verificação de hash em tempo constante contra `Security::DUMMY_ARGON2ID_HASH` caso a chave não seja encontrada no banco.
  - **Exibição Única (One-Time Flash Secret):** O segredo puro nunca é armazenado no banco; após a emissão, ele é exibido uma única vez no painel administrativo e apenas seu hash Argon2id é persistido.
  - **Allowlist Opcional de IPs e Rate Limiting:** Restrição granular por IP/rede cadastrado na chave e bloqueio defensivo de força bruta por IP (HTTP 429) via `Security::checkLoginRateLimit()`.
  - **Validação Estrita de RBAC:** A autoria é vinculada de forma imutável ao usuário titular da chave, exigindo conta ativa (`is_active = 1`) e permissão `Authorization::can($user, Authorization::ACTION_CREATE_POST)`.
* **Idempotência Atômica Anti-Duplicidade (`plugin_api_ingest_log`):**
  - Chave externa indexada e única (`external_key` recebendo `external_id`, `reddit_id` ou cabeçalho `Idempotency-Key`).
  - Execução atômica em transação unificada `Database::transaction()` com `PostService::createPost()`. Reenvios concorrentes devolvem HTTP `200 OK` com os dados do rascunho existente sem duplicar registros no CMS.
  - Cascata relacional (`ON DELETE CASCADE`): ao excluir um rascunho no painel administrativo, o registro de idempotência é limpo automaticamente, permitindo novo envio da pauta caso necessário.
* **Parser de Markdown Semântico & Sanitização XSS:**
  - Conversão de Markdown jornalístico com normalização editorial: `#` e `##` mapeados para `<h2>` (preservando o H1 da página exclusivo para o título da publicação), `###` para `<h3>`, `####` para `<h4>`, listas, blockquotes e links.
  - Submissão obrigatória a `BlockCompiler::sanitizeHtml()` e `BlockCompiler::htmlToBlocks()`, blindando o sistema contra XSS e gerando os blocos estruturados nativos do editor visual.
* **Compatibilidade Nativa com n8n (`Reddit - IA.json`):**
  - Aliases nativos no payload JSON para os campos `titulo`, `resumo`, `texto_completo`, `primary_focus_keyword` e `reddit_id`.
  - Retorno HTTP 201/200 com `edit_url` (`https://dominio/admin/editor.php?id={id}`) para que nós de chat da redação (WhatsApp/Discord) entreguem ao editor um link de revisão em 1 clique.
* **Painel Administrativo Completo (`/admin/plugin-settings.php?plugin=api-publisher`):**
  - Gerador de senhas com seleção de autor e allowlist de IP.
  - Tabela de senhas emitidas com dados de último uso, último IP registrado, status e revogação imediata via POST protegido por CSRF.
  - Auditoria dos últimos 15 rascunhos ingeridos via API.
* **Micro-Endpoint Físico de Fallback (`public/api/v1/posts.php`):**
  - **Compatibilidade Universal com Servidores Web:** Ponto de acesso físico direto que viabiliza a ingestão via API REST em servidores Apache, Nginx, IIS ou Caddy mesmo em cenários onde reescritas de URL (`.htaccess` / `try_files`) sejam restritas ou contornadas.
  - **Guarda Estrita de Isolamento:** Se o plugin estiver desativado no painel administrativo, o script encerra imediatamente com `HTTP 404 Not Found`, JSON estruturado e cabeçalhos defensivos de não-cache (`Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`) e segurança (`X-Content-Type-Options: nosniff`).
  - **Resolução Canônica da Raiz (ARCH-03):** Localizado a 3 níveis de profundidade (`public/api/v1/posts.php`), o arquivo resolve deterministicamente a raiz via `dirname(__DIR__, 3)`, garantindo o carregamento íntegro de `core/bootstrap.php` e dos componentes internos do plugin.
  - **Testabilidade E2E Determinística:** Cobertura de testes automatizados via subprocesso isolado CLI (`proc_open` em `plugins/api-publisher/tests/test-api-e2e.php`), validando isolamento (404), método não permitido (405) e exigência de autenticação Basic Auth (401).

#### 8.13.5. Quinto Plugin Oficial: Contatos & Newsletter (`plugins/contatos-newsletter/`)

Módulo reutilizável para captura de mensagens institucionais e inscrições em newsletter sem acoplar novas tabelas ou rotas no núcleo do CMS, compatível com qualquer tema do LightPress:

* **Criação Idempotente de Tabelas (`src/LeadsService.php`):**
  - Ao ativar o plugin (hook `activate`) ou sob demanda no primeiro uso, `LeadsService::ensureSchema()` cria automaticamente as tabelas `contatos` (`id`, `nome`, `email`, `telefone`, `assunto`, `mensagem`, `origem`, `respondida`, `anotacoes`, `ip_hash`, `created_at`) e `newsletter` (`id`, `email` único, `nome`, `origem`, `status`, `ip_hash`, `created_at`) com suporte dual a MySQL (`InnoDB`, `utf8mb4`) e SQLite.
* **Rotas Públicas Desacopladas (`contatos-newsletter.php`):**
  - Registra `POST /api/leads/contact` e `POST /api/leads/newsletter` via hook `register_routes`, aceitando tanto payloads `application/json` quanto formulários `application/x-www-form-urlencoded`, com validação de e-mail (`filter_var`), limites de tamanho e detecção automática de duplicidade na newsletter (`duplicate: true`).
* **Gestão Administrativa e Exportação Segura (`settings.php`):**
  - Painel em `/admin/plugin-settings.php?plugin=contatos-newsletter` protegido por RBAC e CSRF para filtragem, marcação de status (`respondida`), registro de `anotacoes` e exportação CSV com neutralização de células contra fórmulas maliciosas (`LeadsService::sanitizeCsvCell()`).

#### 8.13.6. Sexto Plugin Oficial: IndexNow Nativo (`plugins/indexnow/`)

Módulo leve de indexação instantânea para buscadores compatíveis com o protocolo **IndexNow** (Bing, Yandex, DuckDuckGo, Seznam, Naver), integrado aos hooks do core com envio em lote pós-commit:

* **Verificação Dinâmica de Propriedade (`/{key}.txt`):**
  - Ao ativar o plugin, uma chave hexadecimal de 32 caracteres (`bin2hex(random_bytes(16))`) é gerada automaticamente caso ainda não exista, e o hook `register_routes` registra dinamicamente `GET /{key}.txt` respondendo `text/plain; charset=utf-8` com `X-Accel-Expires: 3600` e `Cache-Control: public, max-age=3600` (sem redirecionamento 301 no `Router` e sem arquivos físicos em `public/`).
* **Acúmulo em Lote Pós-Commit (`src/IndexNowService.php`):**
  - Ouve `post_published` (com guarda explícita para `status === 'published'` evitando URLs `scheduled`, além de notificar o slug anterior quando um artigo publicado é renomeado), `post_unpublished` (quando um artigo publicado volta para `draft`/`pending_review`/`archived`) e `post_deleted` (apenas para artigos que estavam publicados), incluindo ações em massa no painel (`public/admin/dashboard.php`).
  - As URLs são deduplicadas em memória e disparadas em um único `POST` JSON (`host`, `key`, `keyLocation`, `urlList` em lotes de até 10.000 URLs) no `register_shutdown_function`, executando `session_write_close()` e `fastcgi_finish_request()` antes da requisição via `SafeHttpClient::request(..., SafeHttpClient::PROFILE_STRICT_PUBLIC)`.
  - Hosts locais/privados (`localhost`, `127.0.0.1`, `::1`, `.local`, `.test`, `.internal`, RFC1918) são ignorados automaticamente.
* **Status Fora do Redis e Painel Administrativo (`/admin/plugin-settings.php?plugin=indexnow`):**
  - O último resultado de envio é gravado de forma atômica em `storage/logs/indexnow-status.json` (`LOCK_EX`), evitando invalidar o cache `all_settings` no Redis a cada publicação.
  - A tela administrativa permite habilitar/desabilitar notificações, visualizar a chave e o `keyLocation`, regenerar a chave (com purga automática do cache da chave antiga e da nova no `CacheManager`) e disparar teste manual validado para o mesmo domínio.

#### 8.13.7. Sétimo Plugin Oficial: Google Indexing API (`plugins/google-indexing/`)

Módulo nativo em PHP 8.4 puro (zero dependências externas) para integração com a **Google Web Search Indexing API v3**, atuando de forma complementar ao `indexnow` e aos sitemaps XML do LightPress:

* **Autenticação OAuth 2.0 via Service Account JWT RS256 (`src/GoogleAuthClient.php`):**
  - Valida estritamente o JSON da Service Account (limite de `64 KB`, `type === 'service_account'`, `client_email` válido, chave privada RSA verificada via OpenSSL e whitelist de `token_uri` limitada aos endpoints oficiais do Google contra SSRF).
  - A credencial é armazenada em `settings` sob `google_indexing_sa_json`, registrada em `Settings::SENSITIVE_KEYS` (`core/Settings.php`) com cifragem transparente em repouso (libsodium / AES-256-GCM), nunca sendo reexibida no navegador. Suporta também override via constantes em `config.local.php` (`GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON` e `GOOGLE_INDEXING_KEY_FILE`).
  - Assina o JWT RS256 nativamente via `openssl_sign(..., OPENSSL_ALGO_SHA256)`, troca por `access_token` via `SafeHttpClient::request(..., SafeHttpClient::PROFILE_STRICT_PUBLIC)` e mantém o token em cache (memória + `ObjectCache` cifrado com margem de segurança de `120s`).
* **Enfileiramento Pós-Commit, Envio em Lote (`/batch`) e Controle de Cota (`src/GoogleIndexingService.php`):**
  - Escuta `post_published`, `post_unpublished` e `post_deleted` (prioridade 20), diferenciando `URL_UPDATED` (primeira publicação e, opcionalmente, edições posteriores) de `URL_DELETED` (alteração de slug, despublicação e exclusão de matérias publicadas), ignorando rascunhos, agendamentos (`scheduled`) e hosts locais/privados (`localhost`, `.local`, RFC1918).
  - Despacha a fila deduplicada no `register_shutdown_function` (`session_write_close()` + `fastcgi_finish_request()`): utiliza `/v3/urlNotifications:publish` para 1 URL e `/batch` (`multipart/mixed` em blocos de até 100 URLs com parser individual por `Content-ID`) para 2+ URLs, com retry automático único em `HTTP 401`, interrupção em `HTTP 429` e guardrail configurável de limite diário local (padrão `200/dia` UTC).
  - Inclui consulta de metadados sob demanda (`GET /v3/urlNotifications/metadata`) e diagnósticos claros para erros comuns (`HTTP 403` de permissão de Proprietário no Search Console e `HTTP 429` de cota).
* **Histórico Persistente e Painel Administrativo (`src/GoogleIndexingRepository.php`, `settings.php`):**
  - Tabela dedicada `plugin_google_indexing_logs` (dual MySQL/SQLite, criada de forma idempotente na ativação) com contador de cota diária UTC, listagem recente e poda automática (retenção de 30 dias / limite de 1.000 registros).
  - Painel em `/admin/plugin-settings.php?plugin=google-indexing` com cards de status e consumo diário, upload ou colagem segura do JSON da Service Account, botão copiar `client_email`, teste de conexão OAuth2 sem consumo de cota de URLs, guia rápido retrátil, toggles de automação, console manual individual/lote (até 100 URLs), consulta de metadados e histórico recente com botão de limpeza.
  - Coberto pela suíte `bin/test-google-indexing.php` (45 asserções) e analisado em PHPStan nível 8.

---

### 8.14. Prevenção Contra Redirecionamentos Abertos (Open Redirect / CWE-601)

Para impedir o uso indevido do sistema como vetor em ataques de engenharia social, phishing e redirecionamento para URLs externas fraudulentas:

* **Validação Estrita de Destinos (`Router::isValidRedirectTarget`):**
  - **Caminhos Relativos:** Permitidos se iniciarem estritamente com `/`, barrando tentativas de bypass com protocolo relativo (`//site-malicioso.com`) ou sintaxe de barra invertida (`/\site-malicioso.com`, `\evil.com` ou caminhos contendo backslashes).
  - **URLs Absolutas:** Esquemas restritos a `http` e `https` (eliminando `javascript:` e `data:`). O domínio deve corresponder estritamente ao host canônico autorizado do portal (`canonical_origin` ou `$_SERVER['HTTP_HOST']`).
  - **Normalização Preventiva no Despacho:** O roteador intercepta caminhos iniciados com `\`, `/\` ou `//` logo no início de `Router::dispatch()` e antes da canonicalização de barra final, neutralizando redirecionamentos maliciosos gerados por barras invertidas interpretadas por navegadores legados.
  - **Redirecionamentos Legados:** Todos os registros da tabela `redirects` são verificados em `Router::dispatch()` antes do envio do cabeçalho `Location`, passando pela mesma validação de segurança.

### 8.15. Otimização Algorítmica de Slugs e Roteamento Flexível

* **Resolução Otimizada de Slugs Únicos (`PostService::resolveUniqueSlug`):**
  - Eliminação de consultas sequenciais $O(N)$ em loop infinito `while`.
  - Checagem em 1 query para casos comuns e consulta agrupada em lote com busca por prefixo em colisões (`slug = ? OR slug LIKE ?`).
  - Detecção do maior índice em memória com fallback criptograficamente seguro (`bin2hex(random_bytes(3))`) para máxima resiliência e prevenção de DoS por esgotamento de conexões em importações massivas ou matérias com títulos idênticos.
* **Suporte Completo a Subdiretórios (`base_path`):**
  - O motor de roteamento (`core/Router.php`) abstrai o prefixo de subpasta (ex: `/blog`), garantindo que tanto o despacho de rotas públicas quanto as regras de canonicalização 301 mantenham a navegação na subpasta sem expulsar o visitante para a raiz do domínio. Suporte integrado via `config.php` (`app.base_path`) ou dedução inteligente a partir de `canonical_origin`.

### 8.16. Integridade de Agendamentos e Estados Editoriais

* **Prevenção de Publicação Acidental por Data Inválida:** Validação rigorosa em `editor.php` e `core/PostService.php` para garantir que erros de formatação em datas de agendamento não caiam em timestamp zero (`01/01/1970`), impedindo que matérias com datas corrompidas sejam publicadas inadvertidamente no passado.
* **Prevenção de Matérias Fantasmas (Status e Data Sincronizados):** Ao salvar rascunho com o campo de data esvaziado, o sistema sincroniza atomicamente o `status = 'draft'` e purga o cache das URLs afetadas, garantindo que a matéria não fique como `published` sem data válida (`published_at IS NULL`).

### 8.17. Hardening de Segurança e Integridade Arquitetural (Auditoria SEC-01 a SEC-06)

Em conformidade com a auditoria de segurança profunda de novembro de 2026, os seguintes controles defensivos foram incorporados:

* **8.17.1. Ciclo de Vida e Invalidação Atômica de Tokens (SEC-01):**
  - **Validação de Finalidade e Estado (`activate.php`):** O lookup e a transação `FOR UPDATE` de ativação validam estritamente `purpose = 'activation'`, além de verificar se a conta está de fato pendente de ativação (`is_active = 0` e `password_reset_required = 1`). Contas bloqueadas ou já ativadas são recusadas imediatamente.
  - **Invalidação Transacional em Cascata:** Qualquer alteração administrativa de senha ou alternância de bloqueio (`users.php`), alteração de senha pelo próprio usuário (`profile.php`) ou conclusão de ativação invalida na mesma transação todos os tokens pendentes em `user_reset_tokens` (`used_at = CURRENT_TIMESTAMP WHERE user_id = ? AND used_at IS NULL`).
* **8.17.2. Blindagem SSRF em Webhooks com Suporte a Rede Local e DNS Pinning (SEC-02):**
  - **Prevenção de DNS Rebinding e TOCTOU (`WebhookSenderService::resolveSafeTarget`):** Resolução dual-stack atômica executada uma única vez, rejeitando explicitamente respostas vazias. O primeiro IP validado é fixado diretamente na conexão cURL via `CURLOPT_RESOLVE => ["$host:$port:$pinnedIp"]`, eliminando consultas DNS secundárias concorrentes e garantindo que o cURL conecte estritamente ao endereço aprovado.
  - **Normalização Binária de IPv6:** Conversão rigorosa de IPv6 via `inet_pton()` de 16 bytes, interceptando notações hexadecimais de IPv4-mapped (`::ffff:7f00:1`, `::ffff:a9fe:a9fe`), IPv4-compatible e prefixos NAT64 (`64:ff9b::`), garantindo que representações alternativas de loopback e metadados de nuvem sejam bloqueadas.
  - **Bloqueio Rigoroso de Ameaças:** Rejeição de loopback (`127.0.0.0/8`, `::1`), metadados de nuvem (`169.254.169.254`, `metadata.google.internal`), CGNAT / Alibaba Cloud Metadata (`100.64.0.0/10`), IETF Protocol Assignments / Oracle Cloud Metadata (`192.0.0.0/24`), Multicast e Reservado (`>= 224.0.0.0` - Classes D e E), link-local (`fe80::/10`) e faixas privadas quando não autorizadas.
  - **Formatação Canônica IPv6 no cURL:** Encadeamento de colchetes `[ipv6]` na opção `CURLOPT_RESOLVE` para hosts resolvidos em IPv6, garantindo separação inequívoca de porta e endereço no libcurl.
  - **Suporte a Portas Customizadas e LAN:** Aceita portas personalizadas (ex: `5678`) e tráfego em rede local privada (RFC1918 como `http://192.168.3.165:5678`), atendendo a servidores internos de automação (n8n/Zapier local) com total segurança.
* **8.17.3. Blindagem de Rate Limiting no Nginx para Métricas (SEC-03):**
  - **Bloqueio Direto de Scripts (`nginx/lightpress.conf`):** O script `/api/view.php` tem acesso direto negado via Nginx (`return 404;`), forçando todo o tráfego de visualizações a transitar pela rota canônica `^~ /api/view/`, sujeita ao limitador `limit_req zone=lp_views burst=10 nodelay`.
* **8.17.4. Isolamento, Concorrência Otimista e Recarregamento Editorial de Rascunhos Privados (SEC-04):**
  - **Preservação de Conteúdo Público e Recarregamento no Editor (`editor.php`):** Salvar rascunho de matérias já publicadas ou agendadas grava as alterações exclusivamente como revisões privadas em `post_revisions` (`status = 'draft'` ou `'pending_review'`), sem alterar a linha ativa da tabela `posts`. Ao reabrir ou salvar a tela, o editor recarrega e sobrepõe automaticamente a revisão privada ativa no formulário e canvas visual com aviso informativo, permitindo continuar a edição contínua do texto salvo.
  - **Validação de Concorrência em Rascunhos e Publicação:** Verificação estrita de versão do post público (`(int)$current['version'] === $knownVersion`) e conferência de `known_revision_id` executadas tanto ao salvar rascunhos quanto ao publicar via `PostService::publishOrUpdate()`. Se outro autor salvar um rascunho recente da matéria pública, publicações e rascunhos concorrentes são interceptados com HTTP 409. O bloqueio por rascunho não conhecido aplica-se estritamente a matérias no ar (`published`/`scheduled`), permitindo a publicação instantânea de novos artigos e rascunhos (`draft`) de primeira. Na publicação, apenas a revisão aplicada é marcada como `'applied'`, enquanto rascunhos órfãos anteriores são arquivados como `'superseded'`.
  - **Suporte ao Estado `superseded` e Migração nos Bancos:** O estado `'superseded'` integra o DDL de MySQL (`bin/schema.sql`) e SQLite (`core/Schema.php`). A atualização de bases existentes ocorre em `Schema::ensureRevisionsSchema()`, chamada na inicialização do serviço editorial e na instalação do SQLite. As migrações necessárias devem terminar antes de iniciar transações editoriais; DDL necessário durante uma transação é recusado.
  - **Desbloqueio por Filtro de Versão Atual:** A busca por rascunhos concorrentes filtra estritamente por `base_version = (int)$current['version']`, garantindo que revisões defasadas de versões anteriores não impeçam o salvamento de novos rascunhos ou novas publicações.
  - **Preservação de Corpo Vazio e Prevenção de Restauração Espúria:** Diferenciação explícita entre campos ausentes e conteúdos vazios intencionais no editor e em `core/PostService.php`. Garantia de que matérias com texto intencionalmente limpo mantenham `content_json = '[]'`, evitando que fallbacks de compilação restaurem textos previamente deletados. Revisões com `base_version` defasadas não sobrepõem o conteúdo publicado mais recente.
  - **Publicação Explícita e Purga de URLs Antigas:** A aplicação no site público exige a ação expressa de publicar. A revisão escolhida é marcada como `applied`; outras revisões pendentes tornam-se `superseded`. O job de invalidação é registrado na transação editorial e a purga é tentada após o commit, incluindo a URL atual e o slug anterior quando houver renomeação.
* **8.17.5. Prazos de Sessão no Servidor (SEC-05):**
  - **Controle no Backend (`core/Security.php` e `config.php`):** Imposição de tempo máximo absoluto de 24 horas (`session_lifetime = 86400`) e tempo limite de inatividade de 2 horas (`session_idle_timeout = 7200`) em `Security::requireAuth()`.
  - **Destruição Ativa de Sessão:** Ao expirar qualquer um dos limites, a sessão é destruída no servidor, o cookie é removido e o usuário é redirecionado para `/admin/login.php?expired=1`.
* **8.17.6. Resolução Segura de IP Compatível com Cloudflare Tunnel (SEC-06):**
  - Em `Security::getClientIp()`, quando atrás de proxy reverso confiável local, prioriza `X-Real-IP` normalizado pelo Nginx para o cliente real, mantendo total compatibilidade e aceitação do `CF-Connecting-IP` originado de instâncias do Cloudflare Tunnel.
  - **Pendência da auditoria:** a precedência de cabeçalhos não comprova sua procedência. Se um proxy confiável repassar `CF-Connecting-IP` enviado pelo cliente e não fornecer um `X-Real-IP` de cliente válido, o IP ainda pode ser forjado. A restrição das origens autorizadas a atestar esse cabeçalho permanece pendente; as correções de migração e restauração abaixo não alteram esse controle.
* **8.17.7. Mutações Administrativas Exclusivamente via POST com CSRF:**
  - Todas as ações mutáveis de exclusão e alternância de estado em `pages.php`, `categories.php`, `dashboard.php`, `media.php` e `users.php` foram migradas para formulários `POST` estritos com validação de `_csrf_token`, eliminando a presença de tokens em históricos de navegação e access logs do servidor.

#### 8.17.8. Recuperação de migrações e restauração histórica

No SQLite, a migração de `post_revisions` preserva IDs e conteúdo, cria sua própria transação e restaura o valor original de `PRAGMA foreign_keys`, inclusive quando ele já estava desabilitado. Se qualquer etapa falhar, o método desfaz a transação que iniciou, restaura a configuração em `finally` e propaga a exceção. Não há confirmação nem rollback de uma transação pertencente ao chamador. A migração necessária é recusada se a conexão já estiver em uma transação.

No MySQL, `ALTER TABLE` pode causar commit implícito. Por isso, o histórico inicializa `PostService` e conclui as migrações antes de abrir a transação de restauração e adquirir os locks editoriais. O serviço também recusa atualizações de esquema necessárias dentro de uma transação, propagando erros de DDL em vez de ignorá-los. A atualização de esquema no MySQL não é anunciada como uma operação reversível por rollback.

A restauração distingue três valores: a versão pública conhecida, o identificador da revisão ativa conhecida (`knownRevisionId`) e o snapshot histórico escolhido (`appliedRevisionId`). Assim, é possível restaurar um snapshot antigo mesmo com outro rascunho ativo, desde que o estado não tenha mudado desde a abertura do formulário. A transação revalida versão e revisão ativa antes de gravar. Divergências retornam HTTP 409; a revisão escolhida recebe `applied`, e as demais revisões pendentes recebem `superseded`. Após sucesso, os identificadores do formulário são atualizados.

#### 8.17.9. Contabilização Canônica de Views em Páginas Institucionais e Auto-migração de `view_dedupe`

* **Desacoplamento e Suporte a Páginas Institucionais:** A tabela `view_dedupe` utiliza `post_id BIGINT NOT NULL` sem chave estrangeira estrita (`FOREIGN KEY`) com a tabela `posts`. Esse arranjo permite o registro de identificadores negativos para páginas institucionais (`$dedupeId = -$targetId`), prevenindo colisões de ID com posts e eliminando erros de restrição relacional em MySQL e SQLite.
* **Isolamento de DDL e Proteção contra Contenção Concorrente (SEC-M05):** A verificação estrutural `Schema::ensureViewDedupeSchema()` é executada exclusivamente na inicialização da aplicação, scripts CLI e rotinas de manutenção. O endpoint público de alta concorrência `public/api/view.php` não executa chamadas DDL síncronas em tempo de execução, prevenindo contenção de locks de metadados no banco e sobrecarga sob tráfego massivo.

#### 8.17.10. Fluxo Editorial de Revisão (`pending_review`) para Autores e Padronização Visual do Admin

* **Ciclo de Vida para Autores (`author`):** Colaboradores com papel de autor não possuem permissão de publicação direta (`Authorization::ACTION_PUBLISH_POST`). Ao criarem ou editarem matérias, a submissão transita o artigo para o estado `pending_review`. A versão correspondente em `post_revisions` registra adequadamente `status = 'pending_review'`, fornecendo rastreabilidade e histórico para a equipe editorial aprovar ou publicar.
* **Captura Transacional e Avaliação de Estado (ARCH-02):** A closure transacional em `public/admin/editor.php` (`Database::transaction`) captura explicitamente `$action`, `$publishedAtRaw` e `&$cleanSlug`. Isso garante que autores consigam submeter rascunhos existentes para aprovação editorial via `$action === 'submit_review'`, que a limpeza de datas de agendamento (`$publishedAtRaw` vazio) reverta a matéria para rascunho com segurança e que `$cleanSlug` esteja disponível pós-commit para a purga precisa de cache no `ObjectCache`.
* **Interface do Editor:** A barra de ações em `public/admin/editor.php` renderiza condicionalmente o botão de submissão: para autores, é disponibilizado *"📤 Enviar para Revisão Editorial"*; para editores e administradores, botões diretos de *"🚀 Publicar Agora"*, *"Atualizar Publicação"* ou *"📅 Salvar Agendamento"*.
* **Sincronização de Design Tokens e Classes no Admin:** Padronização completa de classes CSS nas páginas administrativas (`system.php`, `plugins.php`, `users.php` e `settings.php`), cobrindo grids responsivos (`.grid-details`), cartões informativos (`.card-title`, `.info-row`), badges semânticos (`.badge-ok`, `.badge-warn`, `.badge-err`, `.badge-active`, `.badge-inactive`), caixas de links temporários (`.token-box`, `.token-input`), botões de perigo (`.btn-danger`) e elementos de layout com suporte a modo escuro (`[data-theme="dark"]`).

#### 8.17.11. Resiliência do Roteador, Integridade de Metadados e Preservação de Destaques

* **Preservação Atômica de Destaques Editoriais (`core/PostService.php` / ARCH-02):** A consulta pessimista com bloqueio de linha em `PostService::publishOrUpdate()` seleciona explicitamente a coluna `is_featured` (`SELECT id, user_id, slug, category, status, is_featured, version, published_at FROM posts WHERE id = ?`). Isso impede que a aprovação ou atualização de revisões sem o campo `is_featured` no payload sobrescreva ou desmarque silenciosamente matérias em destaque na capa e elimina avisos de chave indefinida.
* **Defesa contra TypeError no Roteador (`Router.php`):** Tratamento rigoroso do retorno `false` de `parse_url()` ao despachar rotas e validar alvos de redirecionamento, prevenindo que entradas malformadas causem interrupções fatais sob tipagem estrita (`declare(strict_types=1);`).
* **Preservação de HTML e Metadados em Revisões (`revisions.php` e `PostService.php`):** A restauração de snapshots em `revisions.php` preserva o `content_html` original gravado em `post_revisions` caso o payload desserializado não contenha a chave. O método `PostService::createPost()` grava o snapshot inicial com todos os metadados (`content_html`, `tags`, `featured_image`, `seo_title`, `seo_description`, `focus_keyword`), garantindo histórico completo.
* **Compatibilidade Portável SQLite e MySQL:** Eliminação de cláusulas específicas como `DATE_SUB(NOW(), INTERVAL 24 HOUR)` em `templates/header.php` em favor de parâmetros preparados com `gmdate()`. Em `ImageProcessor::syncRefs()`, alternância transparente de dialeto entre `INSERT OR IGNORE INTO` (SQLite) e `INSERT IGNORE INTO` (MySQL).

#### 8.17.12. Verificações de regressão e limites de validação

Execute, com PHP 8.4 e as extensões do projeto:

```bash
php bin/test-revision-safety.php
php bin/test-ssrf.php
php bin/test-feeds-news.php
python bin/test_security_fixes.py
```

* `bin/test-revision-safety.php` não carrega o bootstrap nem `config.local.php`: usa bancos SQLite em memória e as classes reais do projeto. Cobre migração bem-sucedida, preservação de `foreign_keys` ligado/desligado, falha de DDL com rollback e propagação, rejeição de migração dentro de transação externa, publicação inicial e restauração histórica com concorrência. A CI executa esse teste em PHP 8.4.
* `bin/test-ssrf.php` valida os 4 perfis de segurança do `SafeHttpClient`, incluindo DNS pinning atômico, bloqueio de loopback, metadados de nuvem e redes privadas com 14 asserções.
* `bin/test-feeds-news.php` valida 26 asserções cobrindo a sintaxe XML via SimpleXML, integridade dos namespaces RSS 2.0 (`content`, `media`, `dc`, `atom`), enclosures e tags `<media:content>` WebP, integridade de CDATA em `<content:encoded>`, regras estritas de 48 horas no Google News Sitemap (`/sitemap-news.xml`), isolamento por categoria e respostas 404 para categorias inexistentes.

Na validação inicial destas correções, o PHP 7.2 local permitiu executar cinco testes reais de migração SQLite, mas a integração editorial foi explicitamente pulada. Em 2026-11-12, a reprodução em uma cópia isolada com PHP 8.4.27 executou e aprovou os sete testes de `bin/test-revision-safety.php`, incluindo concorrência e restauração histórica. Os testes Python simulam regras e não substituem a integração PHP. Os fluxos HTTP/MySQL ainda precisam ser confirmados em homologação.

#### 8.17.13. GitHub Actions: ambiente SQLite e testes determinísticos

O workflow [CI - Testes e Validação do LightPress](.github/workflows/ci.yml) executa em `ubuntu-latest`, com PHP 8.4, nos pushes e pull requests para `main`. Instala PDO MySQL/SQLite, GD, mbstring e fileinfo; configura limite de memória de 256 MiB e timezone UTC.

A ordem das etapas é:

1. Criar `config.local.php` no checkout temporário do runner, selecionando SQLite em `storage/test.sqlite`.
2. Verificar a sintaxe dos arquivos PHP, excluindo `storage/`.
3. Executar `php bin/diagnose.php`.
4. Executar `php bin/test.php`.
5. Executar `php bin/test-revision-safety.php`, com bancos SQLite em memória próprios.
6. Executar `php bin/setup.php` para instalar o esquema no banco temporário.
7. Executar `php bin/seed.php --count=25`.

A configuração SQLite deve existir antes de qualquer comando que carregue o bootstrap. Antes da correção, ela era criada somente na etapa de setup: a suíte tentava acessar o MySQL padrão e registrava `SQLSTATE[HY000] [2002] Connection refused`. Essas exceções eram tratadas; as duas asserções que falhavam determinavam o código de saída `1` e impediam a execução das etapas seguintes.

O [log da execução #141](https://github.com/CarlosEduardoAraujo/lightpress/actions/runs/43214035334) registrou 47 testes aprovados e duas falhas. As correções em `bin/test.php` são:

* **Hooks e UTF-8:** o callback do teste usa `mb_strtoupper($text, 'UTF-8')`, produzindo `OLÁ MUNDO`. `strtoupper()` retornava `OLá MUNDO`, embora o encadeamento dos filtros estivesse correto.
* **Webhooks sem dependência de DNS externo:** os domínios `.test` usam a simulação existente `WebhookSenderService::setDnsMock()`. A asserção compara a lista exata de URLs, cobrindo separação por vírgulas/quebras de linha, descarte de entradas inválidas, ordem e remoção de duplicatas. O estado anterior do mock é restaurado em `finally`.
* **Proteção contra SSRF:** uma nova asserção confirma a rejeição de DNS vazio, loopback e metadados de nuvem. A validação de segurança do plugin permanece ativa.

Para reproduzir as etapas, use uma cópia isolada do repositório e configure nela o arquivo `config.local.php` antes dos comandos acima:

```php
<?php
return [
    'database' => [
        'driver' => 'sqlite',
        'sqlite_path' => __DIR__ . '/storage/test.sqlite',
    ],
];
```

Na validação local de 2026-11-12, com PHP 8.4.27 no Windows, passaram lint, diagnóstico, os sete testes de revisões, setup, seeder de 25 publicações e os 14 testes adicionais de `php bin/test-ssrf.php`. As tentativas de conexão ao MySQL desapareceram. A suíte principal passou a ter 50 asserções: 49 aprovadas, incluindo as duas corrigidas, e uma falha preexistente de transliteração de slugs em `iconv` no Windows. Essa asserção passou no runner Ubuntu do log original; a reprodução Windows não equivale à aprovação remota. Consulte o resultado do commit em [GitHub Actions](https://github.com/CarlosEduardoAraujo/lightpress/actions).

**Confirmação remota em 2026-11-12:** a [execução #142](https://github.com/CarlosEduardoAraujo/lightpress/actions/runs/43220120224), do commit `fcae607`, terminou com `success` em todas as etapas: configuração SQLite, lint, diagnóstico, suíte principal, revisões, setup e seeder. Esse resultado confirma a execução completa das correções no runner Ubuntu com PHP 8.4.

#### 8.17.14. Compatibilidade Dual PHP 8.4 / PHP 8.5, PHPStan Nível 8 e Matriz CI Expandida (2026-11-18)

O projeto passou por uma auditoria completa de compatibilidade para **PHP 8.5** mantendo **100% de retrocompatibilidade com PHP 8.4** e arquitetura *zero-dependency* (sem `composer.json` nem `vendor/` em produção):

* **Eliminação de 13 depreciações reais do PHP 8.5:**
  * `PDO::MYSQL_ATTR_INIT_COMMAND` migrado para `\Pdo\Mysql::ATTR_INIT_COMMAND` (disponível desde o PHP 8.4, com fallback seguro `1002`) em `config.php` e `core/Database.php`.
  * Substituição de `curl_close($ch)` por `unset($ch)` em `core/CloudflareCache.php`, `core/SafeHttpClient.php` e `plugins/webhook-sender/webhook-sender.php`.
  * Substituição de `finfo_close($finfo)` e `imagedestroy(...)` por `unset(...)` em `core/ImageProcessor.php` (preservando a liberação determinística de RAM entre variantes e no bloco `catch`).
  * Remoção das chamadas no-op `ReflectionMethod::setAccessible(true)` em `bin/test-ai-copilot.php`.
* **PHPStan Nível 8 isolado (`phpstan.neon` + `phpstan-baseline.neon`):** executado via `phpstan.phar` (sem Composer), cobrindo `core/` e `plugins/*/src/` nos alvos PHP 8.4 e PHP 8.5 com `[OK] No errors`. A auditoria estática também corrigiu um bug real em `core/PostService.php` (`$current` agora capturado por referência `&$current` para o hook `post_published`) e blindou retornos `null`/`false`, `DOMElement` e `\GdImage` em `BlockCompiler`, `ImageProcessor`, `Seo`, `Security`, `Database`, `CloudflareCache`, `PluginManager`, `ThemeManager`, `RedisClient`, `MarkdownParser`, templates e `migrate-wp.php`.
* **Observabilidade de staging e diagnóstico:** `core/bootstrap.php` passou a aceitar `app.log_deprecations` (ou variável de ambiente `LP_LOG_DEPRECATIONS=1`) e `app.error_log` customizável para registrar `E_DEPRECATED` em homologação com `display_errors = 0`, e `bin/diagnose.php` passou a exigir explicitamente `dom` e `curl`.
* **Nginx com `upstream` e rollback instantâneo:** todos os `fastcgi_pass` foram centralizados em `upstream lightpress_php` (`nginx/lightpress.conf`) e `upstream speedracing_php` (`nginx/speedracing-tunnel.conf`), permitindo alternância em 1 linha entre `php8.4-fpm.sock` e `php8.5-fpm.sock`. No PHP 8.5, o OPcache é embutido no núcleo (sem pacote `php8.5-opcache` nem diretiva `zend_extension=opcache`).
* **Matriz CI Dual no [GitHub Actions](.github/workflows/ci.yml):** executa `php-version: ['8.4', '8.5']` com `pdo`, `pdo_mysql`, `pdo_sqlite`, `gd`, `mbstring`, `fileinfo`, `curl`, `dom` e `xml`, validando `declare(strict_types=1)` em 100% dos 131 arquivos `.php`, `php -l`, PHPStan Nível 8, todas as **11 suítes de testes PHP** + `diagnose`/`setup`/`seed` (incluindo `test-redis-cache-pro.php` corrigido para 13/13 PASS) e trava que reprova o build caso surja qualquer `E_DEPRECATED`.
* **Validação confirmada em 2026-11-18:** CI #159 aprovado em PHP 8.4 (25s) e PHP 8.5 (28s), seguido de virada em produção para **PHP 8.5.12 FPM** com **48.842 artigos no ar**, OPcache embutido ativo, GD WebP/AVIF (`libavif`), Redis Cache Pro conectado (`0.57 ms` RTT, `72.3%` Hit Ratio), `X-FastCGI-Cache: HIT` com TTFB local de **`0.74 ms`** e zero `Deprecated`/`Warning`/`Fatal` nos logs.

---

### 8.18. Otimização de Performance, Acessibilidade WCAG AA e Estabilidade Visual (PageSpeed Insights & Core Web Vitals)

Com base na auditoria oficial do **Google PageSpeed Insights (Lighthouse 13.6.0 - Desktop)** realizada no domínio `https://www.speedracing.com.br/`, o sistema consolida o seguinte quadro de métricas:

* **Desempenho (Performance):** `100 / 100` (FCP: 0,4s | LCP: 0,7s | TBT: 0ms | Speed Index: 0,4s).
* **Práticas Recomendadas (Best Practices):** `100 / 100`.
* **SEO:** `100 / 100`.
* **Acessibilidade:** `100 / 100` (após adequações de contraste e áreas de toque).

#### 8.18.1. Eliminação de Cumulative Layout Shift (Zero CLS)
Para assegurar estabilidade visual absoluta durante o carregamento assíncrono:
* Os banners verticais promocionais na barra lateral receberam dimensões intrínsecas fixas mantendo proporção fluida responsiva (`w-full h-auto`): `/uploads/2026/10/banner-vertical-qr-site.avif` (`width="400" height="716"`) e `/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif` (`width="578" height="925"`).
* Essa especificação elimina **0.016 de CLS** identificado no relatório, impedindo saltos nos cards laterais e no fluxo de leitura dos artigos.
* Aplicado de forma homogênea via partials compartilhados (`themes/portal-noticias/partials/partner-banners.php` e `templates/partials/partner-banners.php`) em todos os templates de exibição (`home.php`, `post.php`, `category.php`, `page.php`, `tag.php` e `search.php`).

#### 8.18.2. Design Tokens de Contraste para Acessibilidade WCAG AA (`racing-red-text` e `racing-red-text-dark`)
O critério de contraste de cores para textos normais exige no mínimo `4.5:1` segundo as diretrizes WCAG 2.1 AA. O vermelho base de marca `#E10600` atinge `3.99:1` sobre fundos brancos puros (`#FFFFFF`) e apenas `3.37:1` a `3.72:1` sobre os fundos escuros do sistema (`#111418` e `#1A1E24`). Para assegurar nota 100/100 em Acessibilidade em ambos os temas:
* **Tema Claro:** Configurado o design token `"racing-red-text": "#B30400"` no `tailwind.config.js`, atingindo taxa de contraste de **7.16:1** no modo claro sobre fundo branco.
* **Tema Escuro:** Configurado o design token `"racing-red-text-dark": "#FF4D4D"`, com luminância calibrada ($L = 0.268$) atingindo taxas de contraste de **5.10:1** sobre os cards (`#1A1E24`) e **5.62:1** sobre a superfície principal (`#111418`).
* **Elementos Decorativos e Ações:** Preservado o tom original de marca `#E10600` para fundos sólidos de botões (com texto branco puro `#FFFFFF`, contraste 4.98:1) e elementos gráficos não textuais.
* **Padronização Global:** Aplicada a variante `text-racing-red-text dark:text-racing-red-text-dark` em todo o sistema: logotipos (`RACING`), navegação ativa (`Home`), ticker *Em Alta*, links de matérias (`Ler matéria completa`), bylines editoriais e rodapé institucional.

#### 8.18.3. Áreas de Toque e Desambiguação de Links
* No rodapé institucional (`templates/footer.php`), links de navegação rápida e categorias receberam espaçamento vertical dedicado (`py-1 inline-block`) para cumprir os requisitos de alvos de toque mínimos (*touch targets*).
* Adicionados atributos `aria-label` descritivos diferenciando âncoras de categorias e tags de mesmo rótulo (ex.: `aria-label="Categoria Fórmula 1"` vs `aria-label="Tópico em alta: Fórmula 1"`), eliminando avisos de destinos ambíguos (*identical-links-same-purpose*).

#### 8.18.4. Otimização de Performance e Acessibilidade Mobile (LCP, Fontes Assíncronas e Touch Targets)
Para acelerar o carregamento em redes móveis 4G e dispositivos celulares (emulação Moto G Power no Lighthouse):
* **Eliminação de Bloqueio de Renderização (760 ms):** O carregamento da folha tipográfica do Google Fonts (`Space Grotesk` e `Work Sans`) foi transformado em assíncrono via `rel="preload" as="style"` e ativado dinamicamente via script permitido pela CSP (`theme-init.js` e `app.js`). O script de tema anti-flash recebeu atributo `defer`, combinando com `<html class="dark" data-theme="dark">` no HTML estático para evitar qualquer FOUC (*Flash of Unstyled Content*).
* **Priorização do LCP (Largest Contentful Paint):** A imagem da manchete de capa na Home (`$mainLead['featured_image']`) e nos artigos (`$post['featured_image']`) conta com `<link rel="preload" as="image" ... type="image/avif" fetchpriority="high">` no `<head>` e atributo `fetchpriority="high"` diretamente na tag `<img>`, instruindo o navegador a disparar o download com prioridade máxima.
* **Acessibilidade e Alvos de Toque no Topo:** Os botões utilitários de Canal WhatsApp e Instagram na barra superior (`templates/header.php`) possuem dimensões mínimas acessíveis (`min-w-[44px] min-h-[36px]` com padding responsivo) e atributos `aria-label` explícitos, garantindo que leitores de tela e toques em smartphones mantenham 100% de conformidade.

### 8.19. Hardening Defensivo de Produção (Anti-SSRF Unificado, Resiliência de Sessão, Timing Constant-Time e Fail-Fast)

Para atender a ambientes de missão crítica em produção e mitigar superfícies de ataque identificadas em auditoria de segurança avançada, o LightPress consolida uma camada robusta de defesas ativas:

#### 8.19.1. Anti-SSRF Centralizado e DNS Pinning (`core/SafeHttpClient.php`)
O sistema unifica a validação de destinos e requisições HTTP externas através do serviço central `LightPress\Core\SafeHttpClient`, operando com 4 perfis estritos de segurança:
* **`PROFILE_STRICT_PUBLIC`:** Bloqueia endereços de loopback (`127.0.0.0/8`, `::1`), redes privadas RFC1918 (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), metadados de nuvem AWS/GCP/Azure (`169.254.0.0/16`, `fe80::/10`), CGNAT/Alibaba Cloud (`100.64.0.0/10`), IETF/Oracle (`192.0.0.0/24`), endereços de broadcast/multicast (`>= 224.0.0.0`) e representações hexadecimais/IPv6-mapped (`::ffff:a9fe:a9fe`, `fd00:ec2::`). Utilizado por padrão em webhooks e no `AlertService`.
* **`PROFILE_LAN`:** Permite redes RFC1918 para integrações internas (ex.: automações locais n8n em `192.168.x.x`), mantendo bloqueio irrestrito a loopback, metadados de nuvem e blocos reservados. Utilizado pelo plugin `webhook-sender` (`$allowPrivate = true`).
* **`PROFILE_LOCAL_AI`:** Habilita endpoints de inteligência artificial locais (ex.: Ollama ou vLLM em `127.0.0.1:11434` ou servidores dedicados na LAN), bloqueando de forma absoluta o acesso a metadados de provedores de nuvem. Utilizado pelo `AiClient`.
* **`PROFILE_LOCAL_ORIGIN_ONLY`:** Restringe requisições estritamente ao host canônico do portal (`canonical_origin`), garantindo que o aquecimento de cache (`WarmupService`) não possa ser desviado para domínios ou IPs arbitrários.
* **DNS Pinning Atômico:** Executa a resolução DNS uma única vez via `dns_get_record()` e fixa o IP auditado diretamente no cURL via `CURLOPT_RESOLVE`, neutralizando vulnerabilidades de DNS Rebinding (TOCTOU). Desativa redirecionamentos automáticos (`CURLOPT_FOLLOWLOCATION = false`) e audita o IP primário final (`CURLINFO_PRIMARY_IP`).

#### 8.19.2. Mitigação de Timing Attack em Autenticação e Helpers Seguros (`core/Security.php`, `login.php`)
* **Tempo Constante no Login:** Para prevenir enumeração de usuários legítimos via análise do tempo de resposta da CPU, `login.php` utiliza a constante pré-computada `Security::DUMMY_ARGON2ID_HASH` (`m=65536, t=4, p=1`) quando o usuário não existe ou está inativo. A validação via `password_verify()` consome ~136 ms de CPU de forma uniforme e indistinguível de um usuário existente com senha incorreta.
* **Tipagem Estrita de Parâmetros:** Adicionados os helpers defensivos:
  * `Security::getSafeString(array $source, string $key, string $default = ''): string`: Converte entradas em strings com `trim()`, com proteção estrita contra injeção de arrays (`?q[]=...`).
  * `Security::getSafePassword(array $source, string $key): string`: Valida o tipo string **sem** aplicar `trim()`, assegurando que senhas válidas com espaços nas extremidades não sejam corrompidas.
* **Hardening de Sessão e Proxies Reversos:**
  * `Security::startSecureSession()` lê `trusted_proxies` com fallback resiliente para `$GLOBALS['config']`.
  * Trata cadeias de proxies com múltiplos valores em `HTTP_X_FORWARDED_PROTO` (ex: `https, http`).
  * Força `cookie_secure = true` e `cookie_httponly = true` em produção sobre HTTPS.

#### 8.19.3. Fail-Fast em Produção e Prevenção de Vazamento de Segredos (`core/bootstrap.php`, `public/api/view.php`)
* **Fail-Fast HTTP:** O arquivo `core/bootstrap.php` aborta imediatamente com HTTP 500 qualquer requisição web (`PHP_SAPI !== 'cli'`) em ambiente `production` caso `hmac_secret` permaneça com a chave pública padrão do repositório ou possua menos de 32 caracteres. O motivo detalhado é gravado exclusivamente no `error_log` do servidor, sem vazar informações ao cliente. Comandos CLI (como `bin/setup.php`) permanecem funcionais para rotinas de manutenção.
* **Remoção de Segredo Padrão:** A API pública de visualizações ([view.php](file:///c:/Web/lightpress/public/api/view.php)) não utiliza mais fallback inseguro em código (`lightpress_default_secret`), retornando erro HTTP 500 controlado caso a chave não esteja configurada.
* **Metadados Reais de Mídia:** `ImageProcessor::process()` detecta e armazena o MIME type real inspecionado via `finfo_file` (em vez de forçar `'image/webp'`), e sincroniza variantes geradas tanto no upload tradicional quanto no editor de mídia.

#### 8.19.4. Desacoplamento Frontend e Content Security Policy (CSP) Estrita
* **Compatibilidade com Nginx FastCGI Full-Page Cache (60m):**
  * Para manter as páginas estáticas em cache no Nginx sem necessidade de nonces dinâmicos (que quebrariam o cache HTTP completo para visitantes anônimos), todo JavaScript inline foi desacoplado para bibliotecas estáticas versionadas:
    * `public/assets/js/theme-init.js`: Carregado no `<head>` para inicialização do tema claro/escuro sem flash de layout (Zero FOUC).
    * `public/assets/js/app.js`: Gerenciamento do seletor de tema, cópia de links para a área de transferência e envio assíncrono de telemetria de visualizações via `navigator.sendBeacon` (com fallback para `fetch` com `keepalive: true`).
  * Removido `'unsafe-inline'` da diretiva `script-src` tanto no cabeçalho emitido pelo PHP (`public/index.php`) quanto na configuração do Nginx (`nginx/lightpress.conf`).
* **Sanitização de Canvas:** `public/admin/editor.php` e `public/admin/page-edit.php` aplicam `BlockCompiler::sanitizeHtml()` antes de injetar o conteúdo em atributos `contenteditable`, neutralizando XSS de persistência. Endpoints AJAX administrativos passam a exigir `Accept: application/json`.

#### 8.19.5. Blindagem de Cache Nginx e .htaccess
* **Cache Bypass DoS Neutralizado:** Removida a regex ambígua `~*/preview` de `$lp_skip_cache_uri` e das query strings no `nginx/lightpress.conf`, impedindo que atacantes forcem bypass de cache sob carga em URLs comuns.
* **Herança de Cabeçalhos no Nginx:** Re-declarados os cabeçalhos de segurança nos blocos `location ^~ /uploads/` e `location ^~ /assets/`, corrigindo o comportamento nativo do Nginx que silenciava os cabeçalhos do bloco `server`.
* **Bloqueio no Apache:** Adicionada regra explícita `RewriteRule ^api/view\.php$ - [R=404,L]` no `public/.htaccess`, garantindo que requisições diretas ao script PHP da API de views sejam bloqueadas.

### 8.20. Hardening Pós-Auditoria de Segurança (Auditoria CH-01 a CH-04)

Com base na auditoria técnica detalhada registrada em `AUDITORIAS/20261113-ch-seguranca.md`, foram implementadas correções defensivas abrangentes para 4 vetores de integridade, cache e implantação:

#### 8.20.1. Prevenção de Sobrescrita de Variantes de Mídia (CH-01)
* **Preservação de Nomes para SEO e Identificadores Físicos Únicos:** Os nomes de arquivos físicos combinam o slug semântico sanitizado com um token de entropia derivado do identificador de catálogo (`{$cleanSlug}-{$shortToken}`), garantindo unicidade absoluta entre uploads de diferentes usuários e matérias sem prejudicar o ranqueamento no Google Imagens.
* **Loop de Colisão Abrangente:** Em `core/ImageProcessor.php`, o teste de existência antes da gravação cobre simultaneamente todas as variantes (`full`, `1024`, `thumb`) e extensões (`.webp`, `.avif`). O sistema detecta qualquer colisão de variantes ou resoluções preexistentes, incrementando sufixos numéricos (`-1`, `-2`).
* **Reserva e Gravação Atômica Exclusiva (`fopen('xb')`):** Eliminada a dependência vulnerável de `file_exists()` seguido de `rename()`. A gravação final de cada variante utiliza atomicamente `fopen(..., 'xb')` (`O_CREAT | O_EXCL` no kernel) com cópia direta via streams (`stream_copy_to_stream()`), tornando fisicamente impossível sobrescrever qualquer arquivo preexistente mesmo sob alta concorrência de requisições.

#### 8.20.2. Invalidação Atômica do Cache de Objetos Redis (CH-02)
* **Exclusão de Artigos (`public/admin/dashboard.php`):** Ao excluir um artigo do banco de dados, o sistema remove a chave `post_slug:{$slug}` do `ObjectCache`, purga o grupo `'posts'` via `ObjectCache::flushGroup('posts')` e dispara a Action oficial `Hook::doAction('post_deleted', ...)`.
* **Despublicação e Retorno a Rascunho (`public/admin/editor.php`):** Quando uma matéria publicada é alterada para rascunho ou revisão pendente, as chaves de slug anterior e atual são excluídas do `ObjectCache` e o grupo `'posts'` é invalidado.
* **Ciclo de Vida de Páginas Institucionais (`public/admin/pages.php`, `public/admin/page-edit.php`):** A exclusão e atualização de páginas limpam as chaves `page_slug` e realizam `ObjectCache::flushGroup('pages')`, impedindo que páginas retiradas ou modificadas continuem sendo servidas pela RAM aos visitantes públicos.

#### 8.20.3. Normalização da Chave FastCGI no Nginx e Purga com UTMs (CH-03)
* **Extração do Caminho Original (`$lp_request_path`):** Em `nginx/lightpress.conf`, a chave FastCGI utiliza `$lp_request_path` mapeado via regex a partir de `$request_uri`:
  ```nginx
  map $request_uri $lp_request_path {
      ~*^(?<path>[^?]+) $path;
      default $request_uri;
  }
  fastcgi_cache_key "$scheme$lp_cache_method$host$lp_request_path";
  ```
  Como o Nginx altera `$uri` para `/index.php` após o `try_files`, utilizar `$uri` diretamente colapsava todas as rotas sob a mesma chave. A variável `$request_uri` preserva a rota original solicitada pelo leitor, e o map descarta a query string com parâmetros analíticos (`utm_*`, `fbclid`, `gclid`).
* **Purga Unificada de Cópias com Parâmetros:** Com `$lp_request_path`, `/noticia/materia/` e `/noticia/materia/?utm_source=meta` compartilham exatamente o mesmo cache físico em `/var/cache/nginx/lightpress/`, garantindo paridade total com o cálculo de purga canônica do `CacheManager` e eliminando todas as cópias instantaneamente na exclusão ou edição.
* **Preservação de Buscas Dinâmicas:** Consultas em tempo real (`?q=` e `?s=`) continuam forçando o bypass completo (`$lp_skip_cache = 1`).

#### 8.20.4. Isolamento da Proteção contra Execução de Scripts em Uploads para Apache (CH-04)
* **Liberação da Raiz Pública:** A regra `FilesMatch` que negava acesso a arquivos `.php` foi removida da raiz `public/.htaccess`, garantindo que o front-controller `index.php` e os painéis administrativos funcionem sem erro 403 Forbidden em servidores Apache e LiteSpeed.
* **Proteção Dedicada em Uploads:** Criado o arquivo `public/uploads/.htaccess` com a diretiva `FilesMatch` restrita exclusivamente à pasta de mídia, bloqueando a execução direta de qualquer script malicioso enviado ao diretório de uploads.

---

### 8.21. Hardening Integral de Segurança e Remediação de Vulnerabilidades (Auditoria SEC-A01 a SEC-B04)

Em conformidade com a auditoria de segurança aprofundada de 13 de novembro de 2026 (`AUDITORIAS/20261113-gh-seguranca.md`), foram remediados 14 vetores de vulnerabilidade cobrindo infraestrutura Nginx, controle de sessões, criptografia em repouso, blindagem SSRF, concorrência e mitigação de DoS:

#### 8.21.1. Arquitetura Nginx para `/admin/`, Despacho PHP-FPM e CSP Diferenciada (SEC-A01)
* **Prevenção de Exposição de Código-Fonte PHP:** O modificador prefixo `^~` em `location ^~ /admin/` interrompe a avaliação de regex posteriores no Nginx. Para impedir que arquivos `.php` administrativos fossem entregues como downloads estáticos em vez de executados, foi aninhado o bloco `location ~ \.php$` interno, despachando as requisições dinâmicas diretamente ao socket do PHP-FPM (`fastcgi_pass`) com `try_files $uri =404;` e sem ativação de cache FastCGI.
* **Re-declaração de Cabeçalhos de Segurança (Herança do Nginx):** Como qualquer diretiva `add_header` em um bloco `location` anula a herança dos cabeçalhos do bloco `server {}`, todos os cabeçalhos de segurança (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Strict-Transport-Security`) e anti-cache (`Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0`) foram explicitamente re-declarados em `location ^~ /admin/`, no bloco `.php` aninhado, em `location = /admin/login.php` e em `location = /admin/activate.php`.
* **Content Security Policy (CSP) Administrativa:** Definição de política CSP dedicada para a área administrativa com autorização de scripts e estilos inline (`script-src 'self' 'unsafe-inline' https://static.cloudflareinsights.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com;`), preservando a compatibilidade total com event handlers e componentes visuais do painel, enquanto o portal público permanece sob CSP estrita sem `'unsafe-inline'`.

#### 8.21.2. Tolerância a Tipos na Verificação de Tokens CSRF (SEC-A02)
* **Mitigação de Exceções Fatais por Injeção de Arrays:** O método `Security::verifyCsrfToken(mixed $token)` foi atualizado para receber o tipo `mixed`. Caso o token recebido não seja do tipo `string` (como em requisições maliciosas enviando `_csrf_token[]`), o método retorna `false` imediatamente em vez de disparar uma exceção fatal `TypeError` (HTTP 500).
* **Sanitização Prévia de Entradas:** Os endpoints `public/admin/login.php`, `public/admin/activate.php` e `public/admin/plugins.php` utilizam `Security::getSafeString($_POST['_csrf_token'] ?? null)` antes de despachar a validação de autenticidade.

#### 8.21.3. Resiliência Contra DoS em Paginação e Retorno 404 Estrito (SEC-A03)
* **Proteção contra Integer Overflow no Banco de Dados:** Aplicação de delimitador rígido `$page = min(100000, max(1, (int)$_GET['page']))` em `public/index.php`, `public/api/posts.php` e `public/admin/dashboard.php`, impedindo que valores inteiros gigantescos próximos a `PHP_INT_MAX` causem overflow de 64 bits no cálculo do `OFFSET` e disparem erros `SQLSTATE[42000]`.
* **Retorno Estrito de HTTP 404 em Páginas Inexistentes:** O total de páginas `$totalPages = max(1, (int)ceil($totalPosts / $limit))` é calculado previamente ao `$offset`. Se a página solicitada for superior ao total existente (`$page > $totalPages`), o sistema emite imediatamente cabeçalho HTTP 404 e renderiza o template de erro, cessando o processamento. Aplicado a rotas `/page/{n}/`, `/categoria/{slug}/page/{n}/`, `/tag/{slug}/page/{n}/` e aos sitemaps particionados (`/sitemap-posts-{part}.xml`), protegendo o SEO contra indexação infinita de páginas vazias e mitigando varreduras DoS.
* **Comportamento Semântico na Busca:** A rota `/busca/` retorna HTTP 200 informativo na página 1 caso não existam resultados encontrados, e retorna HTTP 404 caso o usuário solicite páginas além do limite (`$page > max(1, $totalPages)`).

#### 8.21.4. Criptografia em Repouso de Segredos de Configuração (SEC-A04)
* **Cifragem Automática de Chaves de API (`core/Settings.php`):** Valores persistidos na tabela `settings` categorizados na constante `SENSITIVE_KEYS` (`gemini_api_key`, `custom_api_key`, `cf_api_token`) são automaticamente encriptados antes da gravação no banco de dados.
* **Criptografia Autenticada Libsodium com Fallback OpenSSL AES-256-GCM:** O sistema utiliza prioritariamente a extensão nativa Libsodium (`sodium_crypto_secretbox`, prefixo `enc:sodium:nonce:ciphertext`). Em ambientes onde a extensão sodium não estiver disponível, adota automaticamente fallback para OpenSSL AES-256-GCM (`enc:gcm:iv:tag:ciphertext`). Ambas as implementações derivam chave simétrica de 32 bytes (`hash('sha256', $salt . $appKey, true)`) a partir dos segredos mestres da instalação.
* **Descriptografia Transparente e Invalidação de Cache:** A leitura em `Settings::get()` decifra os dados em tempo de execução de forma invisível para os chamadores. O método `Settings::flushCache()` garante a limpeza atômica do cache estático em memória e do cache Redis.

#### 8.21.5. Blindagem Anti-SSRF em Nível de Transporte (`core/SafeHttpClient.php`) (SEC-A05)
* **Rejeição de Credenciais e Caracteres Especiais em URLs:** O método `SafeHttpClient::resolveSafeTarget()` valida a ausência de componentes de autenticação (`user:pass@`) e rejeita estritamente qualquer caractere de contrabarra (`\`) na URL antes de executar o parsing, eliminando vetores de confusão semântica de parser entre PHP e libcurl.
* **Expansão Abrangente de Blocos Reservados IPv6:** Ampliada a lista binária de faixas IPv6 rejeitadas para incluir Multicast (`ff00::/8`), Site-local (`fec0::/10`), 6to4 relay (`2002::/16`), Teredo (`2001:0000::/32`) e blocos de tradução IPv4/IPv6 (`64:ff9b:1::/48`), além dos blocos já previamente cobertos (`::1`, `fe80::/10`, `fc00::/7`).
* **Proteção de Opções Críticas de cURL:** O método central `SafeHttpClient::request()` aplica as opções fundamentais de segurança (`CURLOPT_FOLLOWLOCATION = false`, `CURLOPT_RESOLVE`, `CURLOPT_TIMEOUT`, `CURLOPT_CONNECTTIMEOUT`) após a mesclagem com opções adicionais fornecidas pelo chamador, prevenindo que configurações externas contornem o isolamento defensivo.

#### 8.21.6. Autenticação Segura na API Gemini e Perfil de Transporte de IA (SEC-A06)
* **Eliminação de Chaves em Query Strings (`plugins/ai-copilot/src/AiClient.php`):** A comunicação com a API do Google Gemini migrou da transmissão de token via URL (`?key=...`) para o cabeçalho seguro `x-goog-api-key: ...`, eliminando a exposição de credenciais em logs de acesso HTTP, proxies intermediários e histórico de conexões do servidor.
* **Delegação Unificada ao SafeHttpClient com Perfil Dinâmico:** As requisições HTTP do AI Copilot agora utilizam `SafeHttpClient::request()`, aplicando dinamicamente o perfil `PROFILE_LOCAL_AI` para endpoints locais/LAN (Ollama, vLLM) e `PROFILE_STRICT_PUBLIC` para provedores públicos de nuvem (Google Gemini e OpenAI).

#### 8.21.7. Re-encoding Obrigatório de Imagens (SEC-M01)
* **Eliminação de Bypass Binário (`core/ImageProcessor.php`):** Removido qualquer atalho de cópia direta via `copy()` para arquivos WebP ou AVIF pré-comprimidos. Toda mídia submetida ao portal é obrigatoriamente decodificada e reconstruída pixel a pixel em novo recurso de imagem pelo PHP GD nativo.
* **Neutralização de Imagens Poliglotas e Metadados Ocultos:** A reconstrução gráfica integral destrói qualquer payload malicioso inserido em blocos de metadados EXIF, comentários binários ou anexado ao final do arquivo (*image polyglots*), assegurando que apenas pixels puros alcancem o armazenamento físico.

#### 8.21.8. Fluxo Seguro de Troca Forçada de Senha sem Loop de Redirecionamento (SEC-M02)
* **Exceção Controlada em `Security::requireAuth()`:** Implementado o parâmetro defensivo `$allowDuringPasswordReset = true`. Usuários com flag `password_reset_required = 1` autenticados são redirecionados pelo `login.php` exclusivamente para `/admin/profile.php?force_reset=1`.
* **Bloqueio de Mutações Cadastrais:** Na tela de perfil, a ação de atualização cadastral (`update_profile`) é bloqueada enquanto a flag estiver ativa, permitindo apenas a alteração de credencial (`change_password`). Ao salvar a nova senha, a flag `password_reset_required` é atomicamente zerada no banco de dados. Todas as outras páginas e APIs administrativas continuam bloqueadas pelo `requireAuth()`, prevenindo navegação não autorizada e evitando loops infinitos de redirecionamento.

#### 8.21.9. Revogação Preventiva de Tokens ao Editar Usuário (SEC-M03)
* **Invalidação de Tokens Pendentes (`public/admin/users.php`):** Ao editar os dados cadastrais ou perfil de um usuário sem realizar a troca imediata de sua senha (`$hash === null`), o sistema remove proativamente quaisquer convites de ativação ou links de redefinição pendentes na tabela `user_reset_tokens` (`DELETE FROM user_reset_tokens WHERE user_id = ?`). Essa postura impede que tokens emitidos anteriormente permaneçam válidos para contas cujos privilégios ou dados foram modificados.

#### 8.21.10. Proteção de Execução em Scripts CLI e Permissões de Backup (SEC-M04)
* **Barreira Contra Acesso Web em Scripts de Manutenção:** Os utilitários `bin/backup.php`, `bin/restore.php`, `bin/setup.php` e `bin/diagnose.php` receberam a verificação estrita `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }`, neutralizando qualquer tentativa de execução via requisições HTTP caso a pasta `bin/` seja acidentalmente exposta.
* **Permissões Mínimas em Arquivos de Backup:** O utilitário `bin/backup.php` impõe a máscara octal restrita `0600` (`chmod 0600`) em arquivos `.zip` e `.sql` gerados, assegurando que dumps do banco de dados e arquivos de configuração contenham acesso exclusivo de leitura e escrita para o usuário proprietário do sistema.

#### 8.21.11. Prevenção de DDL Concorrente em Visualizações (SEC-M05)
* **Isolamento de DDL em Alta Frequência (`public/api/view.php`):** A chamada síncrona `Schema::ensureViewDedupeSchema()` foi removida do endpoint público de registro de leituras. O esquema da tabela `view_dedupe` é garantido estritamente na instalação e nas rotinas de manutenção via CLI, eliminando overhead de metadados, locks de tabela e contenção de banco de dados sob acessos concorrentes massivos.

#### 8.21.12. Rate Limiting Específico para Ativação de Contas (SEC-B01)
* **Proteção contra Força Bruta em Tokens de Convite:** Configurado o bloco `location = /admin/activate.php` no Nginx com limitação de taxa `limit_req zone=login burst=5 nodelay;`, FastCGI direto para o socket do PHP-FPM, cabeçalhos de controle anti-cache e herança completa dos cabeçalhos de segurança, blindando o fluxo de ativação de usuários contra ataques de adivinhação e força bruta.

#### 8.21.13. Sanitização de Parâmetro de Busca no Cabeçalho (SEC-B02)
* **Defesa contra Injeção de Arrays (`templates/header.php`):** O parâmetro de busca `$_GET['q']` consumido pelo campo de pesquisa do cabeçalho passa pela sanitização tipada `Security::getSafeString($_GET['q'] ?? '')` antes de ser renderizado no atributo `value`, prevenindo avisos e exceções de renderização por arrays aninhados.

#### 8.21.14. Concorrência Editorial e Aquecimento Otimizado (SEC-B03)
* **Verificação Otimizada Pré-Lock em Agendamentos (`core/PostService.php`):** O método `PostService::publishScheduled()` executa consulta preliminar ultra rápida `SELECT 1 FROM posts WHERE status = 'scheduled' AND published_at <= ? LIMIT 1` antes de instanciar transações no banco e adquirir locks pessimistas, eliminando contenção de escrita desnecessária quando não existem notícias agendadas pendentes de publicação.
* **Otimização no Aquecimento do Redis (`WarmupService.php`):** A seleção de matérias para pré-aquecimento de cache junta diretamente a tabela `post_stats` em uma única consulta e filtra estritamente por matérias já publicadas no passado (`p.published_at <= ?`), eliminando o carregamento indevido de rascunhos ou notícias futuras.

#### 8.21.15. Sanitização de Favicon sem Duplo Escape (SEC-B04)
* **Validação Semântica de Favicon (`public/admin/settings.php`):** A URL do favicon enviada nas configurações é validada e armazenada no banco como string pura (sem aplicação redundante de `htmlspecialchars()`). Os templates de renderização (`templates/header.php` e `public/admin/header.php`) continuam utilizando `Security::e()` no ponto de saída, eliminando problemas de duplo escape visual em URLs contendo caracteres especiais.

#### 8.21.16. Correção de Ordem de Inicialização e Descriptografia de Segredos em Settings (SEC-02 / CWE-665)
* **Diagnóstico da Vulnerabilidade:** No ciclo de bootstrap anterior, `Settings::applyToConfig($config)` era executado antes da atribuição de `$GLOBALS['config'] = $config;`. Quando o plugin `redis-cache-pro` era avaliado e carregado antecipadamente por `ObjectCache::isAvailable()`, sua inicialização em `RedisClient::initConfig()` invocava `Settings::get('redis_cache_pro_settings')`. Como `Settings::getEncryptionKey()` dependia estritamente de `$GLOBALS['config']['security']['encryption_key']`, a leitura resultava em `null`, fazendo com que a descriptografia falhasse silenciosamente e retornasse a string cifrada crua (`enc:gcm:...`). O `json_decode()` subsequente retornava `null`, forçando o cliente Redis a operar com credenciais padrão vazias (`127.0.0.1:6379`, sem senha).
* **Defesa em Profundidade no Bootstrap (`core/bootstrap.php`):**
  - `$GLOBALS['config'] = $config;` passa a ser atribuído imediatamente após a leitura do arquivo `config.php`, sendo reatualizado ao final da resolução dos temas com as mutações consolidadas.
  - Chamada explícita a `\LightPress\Core\Settings::init($config['security']['encryption_key'] ?? null);` antes da inicialização do banco de dados e de `applyToConfig()`.
* **Injeção Explícita e Desacoplamento (`core/Settings.php`):**
  - Adicionada a propriedade estática privada `private static ?string $encryptionKey = null;`.
  - Implementado o método estático `Settings::init(string|array|null $keyOrConfig = null): void`, capaz de receber a chave bruta ou o array `$config` e derivar deterministicamente a chave de 32 bytes (`hash('sha256', $rawKey, true)`).
  - Atualizado `Settings::getEncryptionKey(): ?string` para priorizar a chave em memória com fallback resiliente para `$GLOBALS['config']['security']['encryption_key']`.
  - Implementado `Settings::reset(): void` para limpeza completa do cache e chave estática em baterias de testes.
* **Cobertura Automatizada e Validação de Boot Limpo (`bin/test-sec02-settings-encryption.php`):**
  - Suíte dedicada com 14 asserções validando injeção direta, fallback para `$GLOBALS`, precedência, roundtrip de cifragem/decifragem, persistência em SQLite e simulação de processo limpo via subprocesso PHP CLI validando que `Settings::get('redis_cache_pro_settings')` decifra com 100% de integridade já no primeiro boot.

#### 8.21.17. Validação de URLs, Âncoras Internas e Defesa contra XSS em Temas (SEC-03 / CWE-79 / CWE-20)
* **Diagnóstico da Vulnerabilidade:** No customizador de temas (`public/admin/themes.php`), opções com `type === 'url'` eram salvas sem validação de esquema de protocolo (`$cleanOptions[$key] = trim((string)$rawVal);`), abrindo brecha para links com o pseudoprotocolo `javascript:alert(1)` em botões e banners públicos (ex.: `whatsapp_url`, `partner_banner_link`, `hero_primary_cta_link`), resultando em potencial XSS armazenado. Opções com `type === 'image'` utilizavam `str_starts_with($img, '/') || filter_var($img, FILTER_VALIDATE_URL)`, aceitando caminhos protocol-relative maliciosos (`//evil.com/x.png`, `/\evil.com`) e esquemas não-HTTP aceitos pelo `filter_var` (`javascript://...`, `file://...`). Adicionalmente, na função JavaScript `applyMediaSelection()`, a miniatura de preview utilizava `innerHTML = '<img src="' + encodeURI(url) + '" ...>'`, vulnerável a DOM XSS via injeção de atributos caso `url` contivesse aspas.
* **Suporte a Âncoras Internas Seguras e Rejeição Estrita em Caminhos Relativos (`core/BlockCompiler.php`):**
  - O método `BlockCompiler::sanitizeUrl()` foi atualizado para validar e aceitar âncoras locais intra-página através da expressão regular estrita `/^#[a-zA-Z0-9_\-\.\:\/]*$/`, garantindo a legitimidade de links como `#servicos` e `#topo` sem permitir injeção de atributos ou execução de scripts.
  - Bloqueio preventivo com `preg_match('/[\s<>"\'`]/', $url)` em `sanitizeUrl()` e `sanitizeImageUrl()`, descartando imediatamente com `''` qualquer caminho contendo aspas, crases, espaços ou delimitadores de tags (como `/contato' onclick=...` ou `/foto.png" onerror=...`).
* **Prevenção de Multi-Escape, Idempotência e Tratamento de RCDATA em `<textarea>` (`core/BlockCompiler.php`, `core/Security.php`, `public/admin/editor.php`, `public/admin/page-edit.php`):**
  - Decodificação prévia de entidades HTML via `htmlspecialchars_decode(trim($url), ENT_QUOTES | ENT_SUBSTITUTE)` em `sanitizeUrl()` e `sanitizeImageUrl()`.
  - Configuração de `$double_encode = false` por padrão em `Security::e(?string $value, bool $doubleEncode = false)`, garantindo que URLs com múltiplos parâmetros (`?phone=...&text=Ola`) sejam preservadas sem multi-escape (`&amp;amp;amp;`).
  - Suporte ao parâmetro explícito `$doubleEncode = true` em `Security::e()` para contextos RCDATA como `<textarea id="rawHtmlArea">` em `editor.php` e `page-edit.php`, prevenindo que navegadores decodifiquem prematuramente entidades literais em snippets de código ao alternar para o modo de edição de código-fonte (`</> HTML`).
* **Defesa em Profundidade no Gerenciador de Temas (`core/ThemeManager.php`):**
  - Implementada sanitização transparente em `ThemeManager::getThemeOptions($slug)` baseada no tipo declarado no manifesto do tema (`theme.json`): campos `url` são automaticamente filtrados com `BlockCompiler::sanitizeUrl()` e campos `image` com `BlockCompiler::sanitizeImageUrl()`.
* **Blindagem do Customizador de Temas (`public/admin/themes.php`):**
  - Sanitização obrigatória no processamento de requisições POST para tipos `url` e `image`.
  - Melhoria de usabilidade no formulário administrativo, convertendo o input de URL de `<input type="url">` para `<input type="text" inputmode="url">` com placeholder explicativo, evitando falsos bloqueios da validação HTML5 do navegador ao submeter caminhos relativos ou âncoras.
  - Eliminação de concatenações HTML inseguras no preview do modal de mídias, migrando `applyMediaSelection()` e `clearImageField()` para manipulação puramente programática de nós DOM (`document.createElement('img')`).
* **Sanitização Adicional nos Templates Públicos:**
  - Aplicação defensiva de `BlockCompiler::sanitizeUrl()` e `BlockCompiler::sanitizeImageUrl()` nos templates oficiais de `portal-noticias` e `empresa`.
* **Cobertura Automatizada de Segurança (`bin/test.php`):**
  - Adicionadas 32 asserções no grupo `[9]` cobrindo descarte de `javascript:alert(1)`, caminhos protocol-relative `//` e `/\`, injeções de atributos `' onerror='alert(1)`, caminhos com `/` contendo aspas ou delimitadores, idempotência com query strings sem multi-escape `&amp;amp;`, preservação de entidades em textareas RCDATA, integridade de âncoras `#servicos`, e defesa em profundidade no banco de dados, totalizando 114 testes 100% aprovados.

#### 8.21.18. Hardening de Formulários, Guarda CLI, Paridade Nginx e Validação DOM (Passo 2.4a — SEC-04, SEC-06, SEC-07, SEC-08)
* **Ocultação e Preservação de Senha do Redis (`plugins/redis-cache-pro/settings.php` - SEC-04):** A senha de autenticação do Redis nunca mais é refletida no HTML (`value=""`). Exibe placeholder com máscara (`••••••••`) quando já configurada, fornece checkbox opcional `remove_password` para limpeza explícita e trata o input com `Security::getSafePassword()`, evitando sobrescrita acidental em envios vazios/mascarados ou falhas por arrays (`password[]=x`).
* **Paridade de Rate Limiting e Controle de Headers Cloudflare (`nginx/speedracing-tunnel.conf`, `core/Security.php` - SEC-06):** Adicionado `location = /admin/activate.php` com rate limit de 5 requisições em burst no arquivo do tunnel. Em `Security::getClientIp()`, a aceitação de `CF-Connecting-IP` foi condicionada à flag `security.trust_cloudflare_headers`, mitigando spoofing em topologias locais ou híbridas.
* **Guarda de SAPI em Utilitários CLI e Padronização de Tipos no Admin (SEC-07):** Inserida a guarda `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }` nos 10 utilitários restantes em `bin/`. Os formulários administrativos (`users.php`, `profile.php`, `editor.php`, `page-edit.php`, `categories.php`, `settings.php`) foram padronizados com `Security::getSafeString()` e `Security::getSafePassword()`, eliminando `trim()` sobre senhas e blindando o PHP contra `TypeError` fatal em arrays.
* **Blindagem DOM de Imagens, Links e Templates Corporativos (SEC-08):** Em `core/BlockCompiler.php`, `img[src]` e `srcset` passaram a ser validados estritamente com `sanitizeImageUrl()`, rejeitando `mailto:` e `tel:`. Links com `target="_blank"` recebem compulsoriamente `noopener noreferrer`. Na biblioteca de mídia (`media.php`), botões utilizam `data-copy-url` e delegação de eventos em `document`. Os templates corporativos `themes/empresa/page.php` e `home.php` agora sanitizam o HTML com `BlockCompiler::sanitizeHtml()`.

#### 8.21.19. Otimizações de Performance em Listagens e Hardening do Tema Corporativo (Passo 2.5 — PERF-07, ARCH-05)
* **Cache em RAM de Trending Tags no Header (`templates/header.php`, `themes/portal-noticias/header.php` - PERF-07):** Cálculo dinâmico das tags em alta das últimas 24 horas envolvido em `ObjectCache::remember('header_trending_tags', 600, ..., 'posts')`. Elimina queries repetitivas em acessos públicos e invalida atomicamente em $O(1)$ quando novos artigos são publicados ou alterados.
* **Resolução e Memorização de Miniaturas em Dois Níveis (`core/ImageProcessor.php` - PERF-07):** Implementação de cache estático em memória de requisição (`$memoryThumbCache`, `$memoryIntermediateCache`) com tipagem obrigatória para PHPStan Nível 8. Substituição de `remember()` por `ObjectCache::get()` e `ObjectCache::set()` (TTL 86400s, grupo `'media'`), eliminando locks distribuídos no Redis (`SET NX + DEL`) para checagens de arquivo (`file_exists()` e `glob()`) e preservando compatibilidade com mocks unitários.
* **Aceleração FULLTEXT em Rotas de Tags com Sincronia Estrita (`public/index.php` - PERF-07):** Nas rotas `/tag/{tag}/` e `/tag/{tag}/page/{page}/`, extração de termos $\ge 3$ caracteres com `preg_split('/[^\p{L}\p{N}]+/u', $tagClean)` e pré-filtragem via índice `idx_fulltext_search` em MySQL (`MATCH ... AGAINST(? IN BOOLEAN MODE)`). A flag `$useFulltext` garante paridade exata de filtros entre `COUNT(*)` e `SELECT ... LIMIT ? OFFSET ?`. Fallback automático e transparente para `FIND_IN_SET` puro para termos curtos (< 3 chars, ex: "f1") ou stopwords do InnoDB.
* **Conformidade Estrita com CSP e Restauração de Funcionalidades no Tema Corporativo (`themes/empresa/` - ARCH-05):** Eliminação de 100% dos scripts inline e manipuladores `onclick` em `header.php`, carregando `/assets/js/theme-init.js` e `/assets/js/app.js` (botão `#btnThemeToggle` e ícone `#themeIcon`) em conformidade com `script-src 'self'`. Restauração de `data-view-endpoint` em `post.php` e `page.php`, blindagem de `published_at` com `strtotime((string)($p['published_at'] ?? 'now')) ?: time()` em todos os templates e criação da classe responsiva `.corp-layout-sidebar` (`@media (max-width: 900px)`).

#### 8.21.20. Correção de Falha de CI no GitHub Actions (SEC-02 / CWE-665) e Higienização de Logs
* **Diagnóstico da Quebra de CI no Runner Ubuntu:** No ambiente do GitHub Actions (`shivammathur/setup-php@v2`), a extensão nativa `phpredis` está instalada e o `php.ini` é provisionado com `display_errors=On`. Ao executar o teste do subprocesso de boot limpo com dados cifrados em `bin/test-sec02-settings-encryption.php`, a instanciação do `RedisClient` tentava conectar-se ao host de teste `redis-cluster.internal`. Como o host não existe no DNS do Azure/Ubuntu, `Redis::connect()` emitia um `PHP Warning` diretamente no `STDOUT` do subprocesso, corrompendo a saída antes do payload `{"ok":true,...}` e resultando em falha de decodificação `json_decode()` com 5 asserções reprovadas.
* **Silenciamento Defensivo de I/O de Rede no Redis (`plugins/redis-cache-pro/src/RedisClient.php`):**
  - Adicionado o operador `@` nas chamadas nativas `@$redis->connect(...)`, `@$redis->auth(...)`, `@$tRedis->connect(...)` e `@$tRedis->auth(...)`.
  - Tratamento silencioso e gracioso pelo Circuit Breaker e blocos `try/catch`, prevenindo qualquer emissão de avisos não capturados em `STDOUT` ou poluição desnecessária de logs.
* **Antecipação da Configuração de Erros no Bootstrap (`core/bootstrap.php`):**
  - Mapeamento e aplicação de `ini_set('display_errors', '0')`, `display_startup_errors`, `error_reporting`, `log_errors` e `error_log` movidos para o topo do bootstrap, imediatamente após a leitura de `$config`.
  - Garante que nenhuma operação de inicialização da aplicação rode sob as diretivas herdadas do `php.ini` do ambiente.
* **Resiliência e Parsing Robusto no Teste SEC-02 (`bin/test-sec02-settings-encryption.php`):**
  - Inserção de `ini_set('display_errors', '0');` no topo do script temporário do subprocesso.
  - O processo pai passa a extrair o JSON via `strpos($stdout, '{"ok":')`, prevenindo quebras por saídas espúrias eventuais.
* **Desacoplamento de Esquemas em `Schema::ensurePagesTable()` (`core/Schema.php`):**
  - Removidas chamadas redundantes a `ensureMediaAiSchema()` e `ensureMediaVariantsSchema()` de dentro de `ensurePagesTable()`, evitando erros de tabelas ausentes em conexões PDO SQLite isoladas de testes.
* **Mocks Completos da Facade `RedisCache` em Testes (`bin/test-perf-arch-step22.php`, `bin/test-perf07-arch05.php`):**
  - Adicionados os métodos `flushGroup()`, `mGet()`, `setMultiple()`, `delete()` e `isConnected()`, eliminando exceções registradas em `storage/logs/error.log`.
* **Proteção de Headers no Front Controller (`public/index.php`):**
  - Chamadas a `header()` e `http_response_code()` envolvidas com `if (!headers_sent())`, prevenindo warnings de `Cannot modify header information` quando executado via CLI em suítes de teste.

#### 8.21.21. Remediação Completa da Auditoria Técnica: Pós-Commit, Streaming de Backup, Resiliência Picture AVIF, Criptografia e Idempotência (AUD-ARCH-01..04, AUD-SEC-01..05, AUD-PERF-04)
* **Pós-Commit Real em Transações Relacionais (`core/Database.php`, `core/PostService.php` — AUD-ARCH-02):**
  - Implementação de `Database::afterCommit(callable $callback)` com lista estática tipada (`/** @var list<callable(): void> */`).
  - Quando invocado fora de transação, executa imediatamente; dentro de `Database::transaction()`, enfileira a execução para ocorrer estritamente após o `$pdo->commit()` da transação raiz externa.
  - Cada callback é executado dentro de bloco defensivo `try/catch (\Throwable)` com `error_log` isolado, garantindo que a falha de um webhook ou purga não interrompa os demais callbacks.
  - Em caso de rollback (`$pdo->rollBack()`), a lista `$afterCommitCallbacks` é imediatamente esvaziada e descartada, garantindo que nenhuma purga de cache ou webhook seja disparado indevidamente em transações abortadas (como restaurações de revisões com conflito ou falha em `public/admin/revisions.php`).
* **Streaming e Completude no Backup e Restauração (`bin/backup.php`, `bin/restore.php` — AUD-ARCH-03):**
  - Redesenho completo para arquitetura de streaming compactado via `gzopen()` e `gzwrite()` no formato **NDJSON** (`.ndjson.gz`), com desativação de buffered queries no MySQL (`PDO::MYSQL_ATTR_USE_BUFFERED_QUERY = false`).
  - Cobertura de todas as 15 tabelas relacionais do sistema (incluindo `media_variants`, `migration_map`, `plugin_app_passwords`, `plugin_api_ingest_log` e `plugin_webhook_sender_logs`).
  - Paginação por lotes de 500 linhas com cursor keyset tipado por chave primária: keyset numérico para PK inteira (`id` ou `post_id`), keyset em string para `media.id` (32 caracteres hexadecimais) e paginação por tuplas para `settings` e `migration_map`.
  - No `bin/restore.php`, desativação de chaves estrangeiras (`PRAGMA foreign_keys = OFF` / `SET FOREIGN_KEY_CHECKS = 0`) realizada **fora** da transação (essencial no SQLite) com reativação garantida em bloco `finally`.
  - Processamento linha a linha via `gzgets()` com reaproveitamento de prepared statements em cache local, esvaziamento correto de tabelas que estavam vazias no momento do backup (`_table_start`), expurgo automático de tabelas efêmeras (`user_reset_tokens`, `view_dedupe`, `cache_purge_jobs`) e retrocompatibilidade total com backups legados `.json.gz` e `.json`. Consumo de RAM sob carga de teste: estável em ~4 MiB (< 32 MiB).
* **Padronização de Criptografia em Repouso e Setup Guard (`config.php`, `config.local.php.example`, `bin/setup.php`, `bin/diagnose.php`, `public/admin/system.php` — AUD-SEC-01):**
  - Inclusão de `'encryption_key' => ''` (string vazia intencional, sem placeholders públicos) nos templates de configuração.
  - Guarda defensiva em `bin/setup.php`: só gera uma nova chave aleatória de 32 bytes se a chave estiver vazia E a tabela `settings` não contiver registros previamente cifrados (`enc:%`), impedindo que a recriação de um `config.local.php` inutilize segredos já salvos no banco de dados.
  - Auditoria em tempo de execução para a chave em `bin/diagnose.php` (aviso caso vazia, OK caso $\ge 32$ chars) e linha de status visual dedicada em `public/admin/system.php`.
* **Resiliência na Renderização de Imagens `<picture>` e Blindagem SEO (`core/ImageProcessor.php`, `core/Seo.php`, templates — AUD-ARCH-01):**
  - Implementação de `ImageProcessor::hasAvifVariant(string $url, ?string $mediaId = null): bool` com checagem em três níveis: cache estático em memória, `ObjectCache`, manifesto de variantes em banco de dados e existência física comprovada em disco.
  - Implementação do helper `ImageProcessor::renderPicture(string $imageUrl, string $alt = '', array $attrs = [], ?string $mediaId = null): string`.
  - **Mitigação da Armadilha HTML5 404:** Emite `<source type="image/avif">` apenas quando a existência física do arquivo `.avif` estiver rigorosamente confirmada; caso contrário, emite diretamente `<img src="...webp">`, impedindo que navegadores com suporte a AVIF recebam HTTP 404 e quebrem a imagem sem acionar o fallback.
  - Atualização dos templates de Home, Artigo, Página e Cabeçalho em `templates/`, `themes/portal-noticias/` e `themes/empresa/`.
  - Blindagem de `Seo::renderJsonLd()` e `renderMetaTags()` contra strings vazias (`strtotime("") === false`), prevenindo `TypeError` em PHP 8.4/8.5 sob `strict_types=1`.
* **Otimização do Preload de Imagens Hero (`core/ImageProcessor.php`, `public/index.php` — AUD-PERF-04):**
  - `ImageProcessor::preloadDescriptions()` estendido para aceitar strings, pares estruturados `['url' => ..., 'id' => ...]` ou arrays de posts `['featured_image' => ..., 'featured_media_id' => ...]`.
  - O método popula tanto a chave `$path . '|' . $id` quanto a chave `$path . '|'` na memória estática e no `ObjectCache`.
  - Em `public/index.php` (rota `/post/{slug}/`), o carregamento da imagem hero e posts relacionados agora repassa o `featured_media_id`, garantindo 100% de cache hit na renderização de matérias.
* **Idempotência Atômica na API REST sem Rascunhos Órfãos e Baldes de Rate Limit Segregados (`core/Security.php`, `plugins/api-publisher/` — AUD-ARCH-04, AUD-SEC-05):**
  - Adicionado parâmetro `$scope = 'login'` em `Security::checkLoginRateLimit()`, `recordLoginFailure()` e `clearLoginFailures()`, segregando os arquivos em disco (`ratelimit_{$scope}_{$hash}.json`). A API REST agora opera com `$scope = 'api_publisher'`, impedindo que ataques de força bruta ou falhas em automações n8n bloqueiem o acesso dos jornalistas ao painel administrativo.
  - Em `ApiPublisherService::createIngestedPost()`, a captura de colisão de chave única (`PDOException 23000`) foi posicionada fora de `Database::transaction()`. Em caso de chave duplicada concorrente, o rollback automático descarta o rascunho temporário e chama `checkIdempotency()`, retornando HTTP 200 com `idempotent => true` sem deixar rascunhos órfãos na tabela `posts`.
  - Em `ApiPublisherController`, validação explícita de comprimento de campos retornando HTTP 422 descritivo antes do banco.
  - Em `public/admin/preview.php`, remoção do wrapper HTML duplicado (`<!DOCTYPE html><html><body>`) e suporte a rascunhos pendentes de `post_revisions`.
  - Em `plugins/redis-cache-pro/settings.php`, remoção de injeções duplicadas de CSS/JS inline.
* **Hardening Nginx e Rotinas de Manutenção (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`, `bin/cleanup.php` — AUD-SEC-04):**
  - Em `nginx/lightpress.conf`, adicionado mapa `$lp_skip_script` avaliando `/index.php 0; default 1;`, elevado `client_max_body_size` para `12M` (permitindo uploads de 8 MiB com overhead `multipart/form-data`) e removida a diretiva conflitante `fastcgi_ignore_headers Set-Cookie;`.
  - Em `nginx/speedracing-tunnel.conf`, adicionados cabeçalhos `Strict-Transport-Security` e `Cache-Control: private, no-store` em `/admin/login.php` e `/admin/activate.php`.
  - Em `bin/cleanup.php`, o padrão `glob` da etapa 5 foi ampliado para `glob($logDir . '/ratelimit_*.json')`, garantindo limpeza diária de arquivos expirados de todos os escopos de rate-limit.
  - Inclusão das 4 novas suítes de testes (`bin/test-after-commit.php`, `bin/test-backup-restore.php`, `bin/test-render-picture-seo.php`, `bin/test-passo6-api-preview.php`) no GitHub Actions (`.github/workflows/ci.yml`).
* **Log de Erros 100% Zerado:**
  - Toda a suíte de testes unitários e de integração agora é executada com `storage/logs/error.log` completamente vazio.

#### 8.21.21. Auditoria de Segurança e Otimizações de Caching (AUD-SEC-03, AUD-SEC-04)
* **Re-sanitização Mandatória na Restauração de Revisões por Autor (`public/admin/revisions.php` - AUD-SEC-04 / CWE-79):**
  - Aplicação defensiva de `BlockCompiler::sanitizeHtml()` sobre `$rev['content_html']` e `$payload['content_html']` no fluxo de restauração de histórico editorial executado por usuários com perfil de autor.
  - Neutraliza vetores de XSS armazenado caso um snapshot histórico ou migrado contenha tags perigosas (`<script>`, eventos inline ou esquemas `javascript:`), garantindo que a coluna `content_html` da tabela `posts` e novos snapshots permaneçam 100% esterilizados.
* **Blindagem Contra Reverse Tabnabbing no Tema Empresa (`themes/empresa/` - AUD-SEC-04):**
  - Inserção compulsória do atributo `rel="noopener noreferrer"` nas tags `<a href="..." target="_blank">` referentes ao atendimento via WhatsApp em `themes/empresa/post.php` e `themes/empresa/footer.php`.
  - Elimina riscos de exploração do objeto `window.opener` (*Reverse Tabnabbing*) em navegadores antigos e veda vazamento de cabeçalhos `Referer` para destinos externos.
* **Eliminação de DoS por Poluição de RAM no Redis (Cache Negativo 24h) e Rotas Públicas (`public/index.php` - AUD-SEC-03 / CWE-400):**
  - Substituição das chaves dinâmicas individuais `category:{$categorySlug}` e `page_slug:{$slug}` (que gravavam `null` por 86.400s no Redis para cada URL 404 única) por mapas compactos em chave única: `all_active_categories` (grupo `'categories'`) e `all_published_page_slugs` (grupo `'pages'`).
  - Lookup em memória RAM $O(1)$ sem persistência de chaves de valor `null` no Redis para requisições com slugs inexistentes, eliminando o esgotamento de `maxmemory` e a expulsão (*eviction*) de posts válidos. O feed RSS de categorias (`/categoria/{slug}/feed*`) passa a reutilizar o mapa consolidado, eliminando consultas SQL diretas.
* **Otimização de Performance e Blindagem em APIs Públicas (`public/api/` - AUD-SEC-03):**
  - **API de Categorias (`public/api/categories.php`):** Cache de 300 segundos com `ObjectCache::remember('api_categories_list', 300, ..., 'categories')`, eliminando varreduras de tabela e agregações `LEFT JOIN ... GROUP BY` por requisição GET. Invalidação reativa atômica nos módulos de gestão (`public/admin/categories.php`).
  - **API de Busca com FULLTEXT Booleano (`public/api/search.php`):** Eliminação de *Full Table Scan* provocado por `title LIKE '%termo%' OR summary LIKE '%termo%'`. Execução de busca acelerada via índice `idx_fulltext_search (title, summary, tags)` (`MATCH AGAINST(? IN BOOLEAN MODE)`) no MySQL, mantendo fallback resiliente para `LIKE` no SQLite. Cache em memória de 60 segundos por termo/limite (`api_search:{hash}`, grupo `'posts'`).
* **Blindagem de Infraestrutura e Rate Limiting no Nginx (`nginx/` - AUD-SEC-03):**
  - **Cache de 404 no FastCGI (`nginx/speedracing-tunnel.conf`):** Ativação de `fastcgi_cache_valid 404 1m;` em paridade com `lightpress.conf`, absorvendo varreduras massivas de 404 diretamente no Nginx por 1 minuto sem onerar o socket do PHP-FPM.
  - **Rate Limiting Defensivo para APIs (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):** Configuração das zonas `speedracing_api` e `lp_api` (`rate=60r/m` com `burst=20 nodelay`) no bloco `location ^~ /api/`, assegurando proteção contra negação de serviço e flood de requisições.
* **Cobertura Automatizada de Segurança e Resiliência (`bin/test.php`, `bin/test-revision-safety.php`):**
  - Expansão da suíte para **187 testes automatizados** 100% aprovados, incluindo a nova seção `[13]` com 21 asserções dedicadas para AUD-SEC-03 (eliminação de chaves dinâmicas, validação de mapas em runtime, índice FULLTEXT, caches e diretivas Nginx).
  - Implementação de teste de integração em `bin/test-revision-safety.php` verificando o expurgo de cargas úteis com scripts e eventos maliciosos durante a restauração de rascunhos.

#### 8.21.22. Otimização de Índices e Eliminação de Filesort em Consultas Públicas (AUD-PERF-01)
* **Eliminação de `Using filesort` em Consultas Públicas (`public/index.php`, `public/api/` - AUD-PERF-01):**
  - Substituição da condição defensiva `status IN ('published', 'scheduled') AND published_at <= ?` por `status = 'published' AND published_at <= ?` em todas as consultas públicas de listagem (Home, Blog, Categorias, Tags, Feeds RSS, Sitemaps XML e APIs).
  - A eliminação do operador multi-valor `IN` permite que o otimizador InnoDB/MariaDB e SQLite utilize index scans sequenciais diretos nas árvores B+ dos índices `idx_home (status, published_at DESC)`, `idx_featured (is_featured, status, published_at DESC)` e `idx_category (category, status, published_at DESC)`.
  - Custo de consulta reduzido para $O(\log N + \text{LIMIT})$, eliminando 100% da criação de tabelas temporárias e ordenações em memória/disco (`Using filesort` / `USE TEMP B-TREE FOR ORDER BY`).
* **Harmonização com a Infraestrutura de Auto-Promoção Atômica:**
  - Pleno aproveitamento de `PostService::promoteScheduledPosts()`, acionado a cada 1 minuto via cron worker (`bin/retry-cache-purge.php`) e on-request com cooldown de 60s em `public/index.php`.
  - Matérias agendadas com horário atingido são promovidas atomicamente para `published` com purga imediata de cache Nginx e borda Cloudflare, garantindo publicação tempestiva sem penalizar o banco de dados.
* **Higiene SQL e Padronização de Prepared Statements (`public/admin/stats.php`):**
  - Na consulta `$categoryStats`, substituição da interpolação direta `AND p.published_at <= '{$nowUtc}'` por prepared statement parametrizado com placeholder `?` (`[$nowUtc]`).
* **Suíte de Testes Automatizada Dedicada (`bin/test-query-indexes.php`):**
  - Criação de suíte de testes isolada em SQLite `:memory:` com cabeçalho de CI e guarda CLI padrão SEC-07, validando ausência de `USE TEMP B-TREE FOR ORDER BY` em 8 consultas públicas fundamentais e o ciclo atômico de auto-promoção de agendados com 18 testes aprovados.

#### 8.21.23. Otimização de Feeds, Sitemaps, Miniaturas Responsivas e Resiliência de Purga (AUD-PERF-04)
* **ObjectCache em Feeds RSS, Sitemaps XML e Paginação (`public/index.php` - AUD-PERF-04):**
  - Implementação de cache de 300s via `ObjectCache::remember()` em `/feed.xml`, `/feed`, `/categoria/{slug}/feed.xml` e `/categoria/{slug}/feed` (grupo `'posts'`).
  - Cache segregado para sitemaps: estatísticas de artigos no grupo `'posts'`, categorias em `'categories'` e páginas institucionais em `'pages'`. Partições de posts `/sitemap-posts-{part}.xml` cacheadas com ordenação determinística `ORDER BY published_at DESC, id DESC`.
  - Reutilização consolidada da chave `home_total_posts_count` (grupo `'posts'`, TTL 300s) na paginação `/page/{page}/` e `/blog/page/{page}/`, eliminando queries repetidas de `COUNT(*)`.
* **Miniaturas Responsivas com Descritores de Largura Únicos (`core/ImageProcessor.php`):**
  - Helper `ImageProcessor::getResponsiveCardData()` entregando miniaturas reais compactas (`toThumbUrl`) em vez de originais 1920px nos cards de listagem (`portal-noticias/blog.php`, `empresa/home.php`, `blog.php`, etc.).
  - Geração de `srcset` estritamente indexado por largura em pixels (`$variantsByWidth[$width]`), eliminando duplicidades de descritores (ex: `photo-thumb.avif 300w, photo-thumb.webp 300w`) e priorizando formatos modernos (`AVIF > WebP > JPEG`).
  - Resolução transparente de miniaturas legadas cadastradas no manifesto `variants_manifest` (ex: recortes `300x180`).
  - Priorização de LCP Mobile: primeiro card do blog com `loading="eager" fetchpriority="high"` e os demais em `loading="lazy"`.
* **Invalidação Abrangente e Purga Dinâmica Equilibrada (`core/PostService.php`, `public/admin/`):**
  - Helper centralizado `PostService::buildPostPurgeUrls()` unificando a purga de permalinks, feeds e sitemaps com enumeração de paginação considerando `max($prev, $new)`.
  - Limite editorial equilibrado de 5 páginas (`PostService::MAX_PAGINATION_PURGE_PAGES = 5`), cobrindo até 60 matérias recentes por listagem sem sobrecarregar a API da Cloudflare e deixando páginas profundas para expiração natural do TTL (300s).
  - Purga de tags removidas após edição via inclusão de `tags` na query `SELECT ... FOR UPDATE` de `publishOrUpdate`.
  - Fronteira máxima em despublicações abrangendo partições até `max($prevParts, $newParts)`.
  - Conclusão imediata de jobs síncronos com `completePurgeJob($jobId)` em `page-edit.php`, `pages.php` e `categories.php`.
* **Atomicidade Estrita na Auto-Promoção de Agendados (`core/PostService.php`):**
  - Registro atômico de `$cacheManager->recordPurgeJob()` dentro da mesma transação `Database::transaction()` que promove matérias agendadas (`UPDATE posts SET status = 'published'`), garantindo persistência incondicional para retentativa do cron em caso de falha de purga.
* **Resiliência e Correções no Redis Cache Pro (`plugins/redis-cache-pro/`):**
  - Proteção contra desativação acidental em `settings.php` via identificador `form_type` e whitelists segregadas, preservando `enabled`, `stampede_protection` e `persistent`.
  - Paridade binária no lock anti-stampede: passagem de token bruto ao `set()` e aplicação de `packLockToken()` exclusivamente para `ARGV[1]` do Lua em `releaseLock()`.
  - Suporte a conexões persistentes via `pconnect` (`persistent = true/false`).
  - Tempo monotônico com `hrtime(true)` no orçamento de espera do lock anti-stampede.
* **Unificação de Estilos e Correção de Legendas CSS (`src/input.css`, temas):**
  - Restrição de ocultação de legendas exclusivamente a `.article-body-post figcaption { display: none; }`, mantendo visíveis as legendas de páginas institucionais (`.article-body-page`).
  - Build sincronizado via `npm run build:css` para os 3 destinos estáticos e remoção de `<style>` inline.

### 8.22. Migração para Canal Oficial no WhatsApp e Privacy by Design

Para aprimorar o engajamento com a audiência e fortalecer a privacidade dos leitores (*Privacy by Design*), o portal descontinuou a captura de e-mails para newsletter diária em favor do Canal Oficial no WhatsApp:
* **Canal Oficial no WhatsApp (`templates/header.php`, `templates/home.php`, `templates/category.php`, `templates/tag.php`, `templates/search.php`, `templates/post.php`, `templates/page.php`):**
  * Substituição dos formulários de e-mail por cards modernos e responsivos convidando os leitores para o canal oficial (`https://whatsapp.com/channel/0029VbDiks83GJP7Lbzm2d3c`).
  * Estilização com a cor semântica de alto contraste `bg-whatsapp-green` (`#007A3D`, conformidade WCAG 2.1 AA), ícones SVG nativos `chat` e `open_in_new`, atributos de segurança `target="_blank"` e `rel="noopener noreferrer"`.
  * Versão clara para a Home e listagens e versão escura em `bg-carbon-black` com gradiente sutil para artigos e páginas institucionais.
  * Atualização da barra superior de utilitários no cabeçalho global (`templates/header.php`) com link direto e atributo `aria-label` acessível.
* **Limpeza de Scripts (`public/assets/js/app.js`):**
  * Eliminação completa de manipuladores de evento de formulários `.form-newsletter`, reduzindo peso e eliminando código morto no bundle JavaScript do cliente.
* **Alinhamento da Política de Privacidade (`core/Schema.php` e Banco de Dados):**
  * Atualização da Política de Privacidade padrão para remover a menção à coleta de e-mails de newsletter, reforçando que o portal não realiza coleta involuntária de dados pessoais.

### 8.23. Sistema Nativo de Temas, Customizador Visual e Roteamento Híbrido (Zero Dependências)

Para possibilitar a total customização visual e a alternância instantânea entre modelos de sites (como portais de notícias e sites corporativos/institucionais) sem qualquer acoplamento a bibliotecas externas, o LightPress conta com um subsistema nativo de temas:

* **Gerenciador de Temas (`core/ThemeManager.php`):**
  - **Descoberta Declarativa e Desempenho:** Varredura leve do diretório `/themes/` lendo exclusivamente arquivos `theme.json` sem executar código PHP durante a descoberta.
  - **Classificação por Tipo de Tema (`type`):**
    - `news`: Portais jornalísticos e editoriais com feed dinâmico de notícias e destaques na página inicial (`/`).
    - `corporate`: Empresas e landing pages institucionais com seções de apresentação na raiz (`/`) e blog/notícias isolados na rota dedicada `/blog/`.
  - **Resolução Hierárquica de Templates (`ThemeManager::getTemplateFile`):**
    - Busca prioritária dentro do tema ativo: `themes/{active-theme}/{template}.php`.
    - Fallback contextual: caso o tema ativo não possua `blog.php`, o sistema recorre de forma inteligente a `home.php`.
    - Fallback global robusto: caso o template não exista no tema, o arquivo correspondente em `templates/{template}.php` é carregado como reserva segura de integridade.
  - **Opções Tipadas e Customizador Visual:** Suporte declarativo no `theme.json` para campos dos tipos `text`, `textarea`, `url`, `image`, `color`, `select` e `boolean`. As opções configuradas são gravadas atomicamente na tabela `settings` sob a chave `theme_options_{slug}` e cacheadas em memória estática e via `ObjectCache`.
  - **Helpers Estáticos:**
    - `ThemeManager::option(string $key, mixed $default = null)`: Recupera uma opção do tema ativo com retorno defensivo do valor padrão informado no manifesto.
    - `ThemeManager::asset(string $path)`: Resolve a URL pública do asset (`/assets/themes/{slug}/{path}`) com versionamento por timestamp de modificação (`?v={timestamp}`) para cache-busting automático no Nginx e **auto-sincronização atômica sob demanda (*Self-Healing*)** — copiando automaticamente via arquivo temporário `.tmp` + `rename()` qualquer asset novo ou atualizado de `themes/{slug}/assets/` para `public/assets/themes/{slug}/` antes de retornar a URL (com validação contra *path traversal* `..`), eliminando erros `HTTP 404` / bloqueio `nosniff` em deploys via FTP/SFTP sem reativação manual do tema.
  - **Preservação Absoluta do Legado (Zero Regressão):** Fallback automático para os assets originais em `/public/assets/` caso o arquivo específico não seja encontrado no diretório do tema, garantindo 100% de estabilidade para sites legados em produção como o SpeedRacing.

* **Roteamento Híbrido e SEO Corporativo (`core/Router.php`, `public/index.php`):**
  - **Rotas de Blog Desacopladas:** Nos temas corporativos, as rotas `/blog/` e `/blog/page/{page}/` fornecem paginação e consumo independente do acervo editorial.
  - **Canonicalização SEO:** Redirecionamento 301 automático no roteador para normalizar requisições de `/blog/page/1` e `/blog/page/1/` para a URL limpa `/blog/`.
  - **Inclusão em Sitemaps:** A rota `/blog/` é automaticamente indexada e entregue no `sitemap-main.xml`.
  - **Invalidação Abrangente de Cache:** Inclusão de `/blog/` e `/blog/page/2/` nas rotinas de purga de cache Nginx e Cloudflare após publicação, agendamento (`PostService::promoteScheduledPosts`) ou exclusão de artigos (`dashboard.php`), além da atualização de metadados de mídias (`core/ImageProcessor.php`).
  - **Reserva de Palavras-Chave:** O slug `'blog'` é protegido em `PostService::RESERVED_SLUGS` e no validador do editor de páginas institucionais (`public/admin/page-edit.php`), impedindo a criação de páginas com URLs conflitantes.

* **Temas Oficiais Fornecidos:**
  - **`portal-noticias` (Padrão Ativo):** Tema editorial esportivo e jornalístico de alto impacto visual. Mantém total paridade com o SpeedRacing, incluindo:
    - Ordenação editorial de categorias no menu superior através da opção `menu_categories` com cache em memória via `ObjectCache`.
    - Branding dinâmico adaptativo: destaca a primeira palavra em branco e a segunda em vermelho oficial para marcas compostas (ex: `SPEED` + `RACING`) ou renderiza tipografia elegante para marcas simples.
    - Top strip dinâmico com links sociais (WhatsApp, Instagram) e alternador de tema Claro/Escuro (`#btnThemeToggle`) posicionado à direita em formato *pill* de alto contraste, acompanhado de botão secundário sincronizado no rodapé (`footer.php`), opções `default_color_mode` (`dark` padrão, `light`, `system`) e `show_theme_toggle` em `theme.json`, além de dois banners verticais de parceiros configuráveis (`partner_banner_image`, `partner_banner_link`, `partner_banner_2_image`, `partner_banner_2_link`) renderizados pelo partial `partials/partner-banners.php` nas barras laterais (`home.php`, `post.php`, `category.php`, `tag.php`, `search.php`, `page.php`).
    - Barra principal de navegação protegida contra overflow horizontal em viewports `1280px`–`1440px` (`min-w-0 flex-1`, `<nav>` com `overflow-x-auto no-scrollbar`, ações da direita com `shrink-0`) e páginas `404.php`/`500.php` estilizadas com suporte completo a modo claro e escuro.
    - Template dedicado `blog.php` para consumo do feed.
  - **`empresa`:** Tema corporativo contemporâneo para empresas, consultorias e agências:
    - Landing page modular na raiz (`/`) com seções de Hero (headline, subtítulo e CTA duplo), Serviços em grid de 3 colunas, Métricas de impacto em 4 colunas, Bloco CTA com gradiente e Rodapé comercial com dados de contato e mapa.
    - Blog integrado na rota `/blog/` e folha de estilos limpa com suporte total a Dark Mode em `assets/css/style.css`.
  - **`suainternet`:** Tema corporativo completo em Dark Mode construído sem alterar nenhum arquivo comum do core (`core/*`, `public/index.php`, `public/admin/*`, `bin/schema.sql`):
    - **Roteamento Autônomo de Subpáginas:** `themes/suainternet/page.php` despacha dinamicamente `$page['slug']` para 18 templates especializados em `themes/suainternet/pages/page-{slug}.php` (`/lightpress/`, `/jornadas/`, `/servicos/`, `/portfolio/`, `/ferramentas/`, `/contato/`, `/conversor-jpg-webp/`, `/upscaler-imagem/`, `/gerador-de-senhas-seguras/`, `/melhorador-de-prompts/`, `/otimizacao-core-web-vitals/`, `/tracker/` sem autenticação WordPress, estudos de caso e bots), com semeadura CLI idempotente via `php themes/suainternet/install-pages.php`.
    - **CSP Estrita e Exceções Cirúrgicas:** Zero `<script>` ou `<style>` inline e zero event handlers inline; módulos JS externos residem em `themes/suainternet/assets/js/`. Apenas as rotas que utilizam WASM/Workers (`/conversor-jpg-webp/` e `/upscaler-imagem/` com `'wasm-unsafe-eval'` e `blob:`) ou Leaflet externo (`/tracker/`) sobrescrevem pontualmente o cabeçalho `Content-Security-Policy` via `header(..., true)`, mantendo a CSP global restritiva no restante do site.
    - **Mídias e Customizador:** Caminhos de upload normalizados de `/wp-content/uploads/...` para `/uploads/...` e opções configuráveis em `themes/suainternet/theme.json` para marca, logotipo, Header CTA, textos/métricas/imagem da Hero, cidade/e-mail/telefone, links do YouTube, Sua Tech Lab e Instagram, rodapé e Author Box.

* **Interface Administrativa (`public/admin/themes.php`):**
  - Nova aba **"Temas"** no menu unificado da administração (`core/AdminNav.php`) restrita a administradores.
  - Galeria de temas com cartões visuais informativos, indicação de tema ativo e botão de ativação instantânea com proteção CSRF e purga de cache.
  - Customizador visual dinâmico com formulários divididos por seções, integração direta com o modal da Biblioteca de Mídias para seleção ágil de fotos e upload em 1 clique.
  - **Modal da Biblioteca de Mídias Robusto e Blindado (ARCH-04):** Integração com o endpoint canônico `/admin/api/media.php` (com cabeçalhos `Accept: application/json` e `X-Requested-With: XMLHttpRequest`), mapeamento correto da coleção `data.media`, busca assíncrona debounced (300ms) repassando `?q=...` para o acervo de 30.000+ imagens, auto-seleção e foco do card pós-upload, manipulação DOM 100% segura contra XSS (`replaceChildren()`, `createElement()`) e validação estrita de URLs com `isSafeMediaUrl()`.

### 8.24. Arquitetura de Favicon Raiz (`/favicon.ico`), Compatibilidade Universal e Otimização Nginx

Para conciliar a flexibilidade de personalização do portal com a compatibilidade universal exigida por robôs de busca, clientes legados e agregadores, o LightPress adota uma estratégia híbrida e determinística para favicons:

* **Favicon Dinâmico do Tema (`settings.site_favicon`):**
  - Configurado pelo painel administrativo em `public/admin/settings.php` apontando para a biblioteca de mídia (geralmente gerado como variante WebP de alta compressão).
  - Injetado dinamicamente nos templates (`templates/header.php`, `themes/*/header.php` e `public/admin/header.php`) através de `<link rel="icon" href="...">` e `<link rel="apple-touch-icon" href="...">`.
  - Consumido automaticamente pelo módulo `core/Seo.php` para preenchimento de `og:image`, `twitter:image` e JSON-LD (`publisher.logo`).

* **Favicon Raiz Físico Obrigatório (`public/favicon.ico`):**
  - **Padrão Ouro de Compatibilidade:** Requisições diretas a `/favicon.ico` disparadas por navegadores (ao digitar a URL diretamente ou criar atalhos de SO), robôs de indexação (Googlebot Favicon), leitores de RSS, ferramentas de auditoria e bots de redes sociais (Discord, Slack, Telegram) são resolvidas estaticamente pelo Nginx.
  - **Rejeição de Redirecionamento (301/302):** Não se deve redirecionar `/favicon.ico` para caminhos de upload (`/uploads/.../*.webp`), pois isso causa latência adicional (round-trip HTTP desnecessário), falhas de renderização em clientes que não aceitam WebP como `.ico` e acoplamento frágil da infraestrutura a arquivos de mídia temporários.
  - **Formato Recomendado:** Arquivo binário `.ico` clássico empacotando resoluções de 16x16, 32x32 e 48x48 pixels em `public/favicon.ico`.

* **Otimização de Entrega no Nginx (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf`):**
  - Configuração do bloco `location = /favicon.ico` com entrega física direta via `try_files $uri =404;`, silenciamento de logs de 404/acesso e cabeçalhos de cache de longa duração:
    ```nginx
    location = /favicon.ico {
        try_files $uri =404;
        expires 30d;
        add_header Cache-Control "public, max-age=2592000, immutable";
        log_not_found off;
        access_log off;
    }
    ```

### 8.25. Acessibilidade WCAG 2.1 AA (100/100 PageSpeed Insights) e Conformidade de Contraste

O LightPress adota rigorosos critérios de acessibilidade em conformidade com as diretrizes internacionais **WCAG 2.1 nível AA** e o motor de auditoria **axe-core 4.14**:

* **Taxa de Contraste Mínima para Tipografia Normal ($\ge 4.5:1$):**
  - Textos de categoria, metadados e chamadas de ação (ex: botões com `11px`, `font-bold`) são classificados como texto normal sob as normas WCAG e exigem contraste de luminância relativa mínimo de 4.5:1.
* **Token Semântico `whatsapp-green` (`#007A3D`):**
  - Implementado para substituir fundos verdes excessivamente claros em botões com tipografia branca (`text-pure-white` `#FFFFFF`), elevando a taxa de contraste de 3.11:1 para **5.45:1** (margem de segurança de +0.95:1 sobre a exigência AA).
  - Preserva a identidade visual esportiva do portal e o design canônico do WhatsApp com texto e ícone brancos.
  - Sincronizado nativamente no `tailwind.config.js`, no fallback inline dos cabeçalhos e compilado nos 3 bundles CSS estáticos (`public/assets/style.css`, `themes/portal-noticias/assets/css/style.css` e `public/assets/themes/portal-noticias/css/style.css`).
* **Resultados no PageSpeed Insights:**
  - **100/100** em Performance
  - **100/100** em Acessibilidade (Accessibility)
  - **100/100** em Melhores Práticas (Best Practices)
  - **100/100** em SEO
  - **2/2** em Agentic Browsing

### 8.26. Publicidade & Vitrine Dinâmica de Afiliados (`core/AffiliateManager.php`, `core/LinkPreviewService.php`, `/admin/advertising.php`)

Módulo nativo integrado à barra lateral do tema **Portal de Notícias** (`themes/portal-noticias/partials/partner-banners.php` e fallback `templates/partials/partner-banners.php`), exibindo banners de Parceiro Oficial e, logo abaixo, uma vitrine dinâmica de produtos afiliados com zero migração de banco de dados (persistido em `settings` sob a chave `portal_affiliates_config`, `MEDIUMTEXT` no MySQL / `TEXT` no SQLite):

* **Gestão Dedicada no Painel (`/admin/advertising.php`):**
  - Item **Publicidade & Afiliados** na barra lateral do admin (`admin` e `editor`), unificando os 2 banners principais de Parceiro Oficial e o catálogo dinâmico de até **`500` produtos afiliados** (`AffiliateManager::MAX_ITEMS`).
  - **Captura Automática de Imagem & Título (`core/LinkPreviewService.php` + `/admin/api/link-preview.php`):** ao informar apenas o link (com botão **Buscar do Link** em tempo real ou automaticamente ao salvar), o serviço segue redirecionamentos manualmente (`301`/`302`/`303`/`307`/`308` e `meta refresh`, até 5 saltos) validando **cada salto** via `SafeHttpClient::PROFILE_STRICT_PUBLIC` (anti-SSRF e DNS Pinning), extrai metadados em cascata (`og:image`, `twitter:image`, JSON-LD Schema.org `Product`, `image_src` e seletores de e-commerce como `#landingImage` / `#productTitle`), converte e otimiza a imagem localmente em **WebP/AVIF** via `ImageProcessor::processUpload()` e mantém intacto o link original de rastreamento do afiliado.
  - **Múltiplas Categorias & Sincronização (`/admin/categories.php`):** cada produto pode ser vinculado a **uma ou mais categorias ativas** (ou nenhuma, servindo como item geral/aleatório). Renomear o slug ou excluir uma categoria em `/admin/categories.php` atualiza/remove automaticamente as referências nos afiliados (`AffiliateManager::renameCategorySlug()` e `AffiliateManager::removeCategorySlug()`).
  - **Escalabilidade para 100+ Produtos:** barra de ferramentas com contadores (total, ativos, sem categoria), busca em tempo real, filtros por categoria e status, botões **Expandir todos / Recolher todos** (lista inicia recolhida quando há mais de 10 itens) e serialização da lista em um único campo oculto `aff_items_json` no submit (evitando truncamento pelo limite `max_input_vars` do PHP).
  - **Proteção de Mídias em Uso (`public/admin/media.php`):** impede a exclusão acidental de imagens referenciadas em `portal_affiliates_config` ou `theme_options_portal-noticias`, exibindo link direto para `/admin/advertising.php`.
* **Seleção Inteligente no Servidor (Máx. 2 Produtos por Página):**
  - Nas páginas de **notícia** (`post.php`) e **categoria** (`category.php`), o template define `$affiliateCategorySlug` antes de incluir `partials/partner-banners.php`.
  - **Regra determinística de prioridade (`AffiliateManager::selectItemsForDisplay()`):**
    1. **≥ 2 produtos ativos na categoria:** sorteia 2 aleatoriamente dentre eles.
    2. **1 produto ativo na categoria:** exibe o item da categoria e completa o 2º espaço com 1 produto aleatório de outra categoria (sem repetição).
    3. **0 produtos ativos na categoria** (ou páginas sem categoria como Home, Busca, Tag, Autor e Páginas institucionais): sorteia 2 produtos aleatórios entre todos os ativos.
  - Seleção executada 100% no servidor em PHP (zero JS, zero CLS, máxima performance com cache Nginx/Cloudflare).
* **Segurança, SEO e Conversão:**
  - Links externos renderizados com `target="_blank" rel="noopener noreferrer nofollow sponsored"`.
  - Imagens servidas localmente em `<picture>` (AVIF/WebP com `loading="lazy"` e `decoding="async"`).
  - Validação estrita de URLs (`BlockCompiler::sanitizeUrl()` / `sanitizeImageUrl()`), escape contextual XSS e remoção de tags HTML em títulos e CTAs.
* **Suíte de Testes:** validada por `php bin/test-affiliates.php` (**30/30** asserções cobrindo catálogo de 100 produtos, multi-categoria, fallback aleatório, captura E2E, anti-SSRF, sincronização de slugs e renderização do partial).

---

## 9. Script de Migração do WordPress (`migrate-wp.php`)

Utilitário CLI que lê uma origem WordPress identificada, com credenciais somente de leitura, e grava no LightPress por meio dos mesmos validadores, compilador e regras transacionais do fluxo editorial. Nenhuma dependência do WordPress é carregada nas páginas públicas do LightPress.

### 9.1. Conversão de Conteúdo e Fidelidade

```text
Inventário e backup privado
  → leitura por lotes
  → identificação de blocos Gutenberg ou HTML clássico
  → conversão para o esquema de blocos LightPress
  → validação e relatório de incompatibilidades
  → compilação segura no servidor
  → gravação transacional e checkpoint
```

* **Gutenberg:** Usar o parser oficial de blocos do WordPress no processo CLI ou exportação prévia no ambiente de origem. Mapear os blocos suportados, incluindo parágrafos, títulos, listas, links, citações, imagens e legendas. O parser identifica a estrutura; não é um sanitizador e não autoriza a execução de blocos dinâmicos.
* **Editor clássico:** Analisar HTML com parser DOM, sem usar regex como parser de documento. Converter elementos reconhecidos para nós estruturados e passar pelo compilador. Não copiar `post_content` diretamente para `content_html`.
* **Plugins, shortcodes e embeds:** Não executar código legado ou shortcodes durante a importação. Elementos desconhecidos, galerias sem conversor, embeds e atributos sem equivalente geram pendência identificada por artigo e trecho de origem. Adaptadores só podem ser adicionados explicitamente e com validação.
* **Fronteira de segurança:** `content_json` é a fonte editável e `content_html` sua compilação. Não criar bloco de HTML arbitrário como fallback para contornar o compilador. Scripts, atributos de eventos e URLs perigosas são removidos ou rejeitados com registro da alteração.
* **Preservação:** Guardar o conteúdo original, identificadores, metadados relevantes e checksum em backup privado fora do web root, com acesso restrito. Incompatibilidade não é corrigida silenciosamente transformando tudo em parágrafo; o artigo permanece privado e pendente de revisão até resolução.

### 9.2. Mapeamento de Dados e Mídia

| Origem WordPress | Destino / regra |
| :--- | :--- |
| `ID` | Mapeamento estável para `posts.id`; preservar o número apenas se não houver colisão e a política de destino permitir |
| `post_title`, `post_name`, `post_excerpt` | `title`, `slug`, `summary`, após validação e relatório de colisões/limites |
| `post_content` | Blocos convertidos em `content_json`; HTML gerado pelo `BlockCompiler` |
| Datas de publicação e modificação | `published_at` e `updated_at` convertidos para UTC; preferir campos GMT válidos, com fallback ao fuso documentado da origem |
| `post_status` | `publish` elegível para publicação após validação; `draft`/`auto-draft` → `draft`; `pending` → `pending_review`; `trash` → `archived` |
| Conteúdo privado, protegido por senha ou agendado | Importar como privado e registrar pendência; não publicar automaticamente |
| Autor | Resolver por mapa de usuários; nunca confiar que os IDs coincidem |
| Categorias e tags | Resolver relacionamentos WordPress; escolher categoria principal por regra explícita e aprovada; preservar todas as associações no backup |
| SEO Yoast/RankMath | Mapear título e descrição, incluindo `_yoast_wpseo_title`, `_yoast_wpseo_metadesc`, `rank_math_title` e `rank_math_description`; variáveis de template exigem conversor ou revisão |

Datas inválidas, tags que excedam o limite, múltiplas categorias sem regra aprovada, slugs duplicados e campos grandes demais geram relatório, sem truncamento silencioso. Artigos não publicados inicialmente têm `published_at = NULL`; arquivados preservam uma data histórica válida quando existente. Um artigo de origem publicado só recebe `status = 'published'` se a conversão estiver aprovada; com pendências, fica em revisão privada e sua publicação original permanece registrada no backup.

Cada artigo importado cria `posts`, `post_stats`, snapshot inicial e mapeamento de origem na mesma transação. `post_stats.views` começa em zero, salvo mapeamento explícito de um contador de plugin; reexecuções não zeram contadores existentes. A migração preserva a data editorial de origem, sem substituí-la pela data da execução.

Anexos passam pelo mesmo `ImageProcessor` dos uploads, com deduplicação pelo identificador da origem e checksum. Converter imagem de destaque e imagens internas, preservar texto alternativo/legendas e reescrever links para manifestos válidos. A origem preferencial é uma cópia local controlada de `wp-content/uploads`; normalizar caminhos e impedir escapes do diretório. Downloads remotos, quando necessários, exigem lista explícita de hosts, limites e validação de redirecionamentos contra SSRF; ficam desabilitados por padrão.

### 9.3. Autores, Ativação e URLs Antigas

* Criar usuários com `role = 'author'`, `is_active = 0` e `password_reset_required = 1`; o hash inicial é Argon2id de um segredo aleatório descartado. Não importar senhas nem distribuir senhas temporárias compartilhadas. E-mails duplicados exigem conciliação explícita, sem fundir contas automaticamente.
* Ativar por token individual de uso único da seção 3.5. Promoção de editor/administrador depende de ação administrativa explícita; privilégios do WordPress não são copiados automaticamente. A entrega dos links é um passo operacional controlado, fora dos logs e relatórios públicos.
* Inventariar os permalinks reais antes de mudar a origem, incluindo datas, IDs, categorias e variantes históricas. Persistir em `redirects` os caminhos antigos e o destino canônico, com unicidade da origem, resposta 301 e proteção contra ciclos e redirecionamento aberto.
* Preservar URLs já canônicas; não criar redirecionamento de uma URL para ela mesma. Referências antigas de imagens também recebem mapeamento quando seus originais forem retirados. Não alterar nem apagar o acervo WordPress durante a importação.

### 9.4. Lotes, Retomada e Homologação

* Oferecer modo `--dry-run`, seleção por intervalo de IDs e lotes configuráveis, inicialmente 100 artigos. Usar paginação por ID, sem carregar o acervo inteiro e sem uma única transação para toda a migração.
* Identificar a origem de forma estável e persistir `migration_map` com chave única `(source, entity_type, source_id)`, ID de destino, checksum e estado. Confirmar o checkpoint somente depois do commit correspondente. Falhas permitem retomar sem duplicar artigos, usuários, anexos ou redirecionamentos.
* Reexecutar a mesma origem sem mudanças não cria duplicatas nem modifica datas. Se a origem mudou, gerar revisão e conflito para análise quando o destino já tiver edição própria; não sobrescrever trabalho editorial automaticamente.
* Importar primeiro em staging privado, com e-mails e contagem de visitas desativados. Emitir totais lidos, convertidos, pendentes, ignorados e falhos, além de inventário de mídia e redirecionamentos. Nunca tratar pendências como sucesso completo.
* Homologar amostra representativa de conteúdo clássico, Gutenberg, imagens, listas, links, legendas, SEO e casos incompatíveis; verificar JSON editável e HTML público. Conferir totais e testar URLs antigas antes da troca de tráfego.
* A migração pública só ocorre após aprovação do relatório, backup testado e definição de janela de congelamento editorial ou sincronização final. Documentar o retorno ao WordPress, preservado até a validação da troca.

---

## 10. Próximos Passos de Desenvolvimento e Roadmap

### 10.1. Status Atual do Core e Infraestrutura
1. [x] **Estrutura e ambiente:** Criar diretórios, `config.php` seguro, diagnóstico de extensões/codecs, origem canônica, UTC e tarefas periódicas.
2. [x] **Persistência:** Implementar DDL e transações de usuários, artigos, estatísticas, revisões, tokens e estruturas operacionais da seção 3.6.
3. [x] **Autenticação e autorização:** Implementar Argon2id, sessões revogáveis, perfis fixos, autorização por artigo/campo, CSRF administrativo, ativação e redefinição.
4. [x] **Rotas e contador:** Implementar URLs canônicas e endpoint público de visualizações sem sessão, com validação de origem, deduplicação atômica e limites de abuso.
5. [x] **Pipeline de Mídia:** Implementar WebP obrigatório, AVIF calibrado (Q65, speed 8), pass-through de arquivos já otimizados, métricas transparentes e nomes semânticos para SEO.
6. [x] **Editor Visual de Notícias:** Canvas contínuo com higienizador de cópia do Google Docs/Word, seletor de mídias em modal WordPress-style, slug personalizado e focus keyword.
7. [x] **Cache Nginx FastCGI:** Implementar maps de bypass, chave unificada (suporte a Cloudflare e HTTPS reverso), invalidação atômica de URLs na publicação e purga em SSD.

### 10.2. Próximas Frentes Priorizadas de Trabalho

* **FASE CONCLUÍDA — Opção 1: Experiência Visual do Portal (Frontend Público de Notícias):**
  - [x] **Design de Portal de Alta Velocidade:** Layout panorâmico Full HD (`1900px`), Home com Hero Quad Grid de 4 destaques com backfill automático e miniaturas compactas horizontais nos cards secundários mantendo alinhamento estrito (`items-stretch`), feed de Últimas Notícias unificado (listando todas as notícias sem exclusão arbitrária dos destaques), página de leitura de artigos widescreen (`1750px`), capa com visual cinematográfico, tempo estimado de leitura (*ex: 3 min de leitura*), bloco de autor com bio/avatar e modo escuro nativo sem flash.
  - [x] **Módulo de Notícias Relacionadas:** Recomendações contextuais de 4 matérias da mesma categoria em grid responsivo de tela ampla para retenção de audiência.
  - [x] **Botões Rápidos de Compartilhamento Social:** Barra leve de compartilhamento (WhatsApp, X, Facebook, Telegram e botão de 1 clique Copiar Link com feedback instantâneo) sem rastreadores ou bibliotecas pesadas.
  - [x] **Menu Superior Sticky Fixo:** Cabeçalho global fixado no topo para navegação fluida em todo o site.
  - [x] **Sistema de Busca Integrada (`/busca/?q=...`):** Pesquisa ágil de notícias publicadas com marcação visual dos termos pesquisados e compatibilidade total com o cache estático.
  - [x] **URLs Canônicas na Raiz (`/{slug}/`):** URLs permanentes de alto impacto com redirecionamento 301 automático das rotas antigas.

* **FASE CONCLUÍDA — Opção 2: Recursos Administrativos da Redação (Gestão de Portal):**
  - [x] **Dashboard Editorial Turbinado (`/admin/dashboard.php`):** Barra de filtros dinâmicos por Status (Publicados, Rascunhos, Em Revisão, Arquivados), por Categoria, por Autor, busca textual por título/resumo, filtro de Destaques Home (★), métricas em tempo real no topo e paginação rápida (25 por página).
  - [x] **Painel de Mais Lidas e Audiência (`/admin/stats.php`):** Ranking Top 20 matérias mais lidas, desempenho por categoria e produção por autor baseados em dados atômicos sem duplicidade por IP.
  - [x] **Gestão Completa de Categorias (`/admin/categories.php`):** Interface administrativa para criar, editar nome/slug com atualização em cascata de matérias vinculadas, pausar/ativar e exclusão segura com reatribuição automática para a categoria padrão `geral`, com expurgo de cache no Nginx.
  - [x] **Gestão de Usuários e Autores (`/admin/users.php`):** Cadastro e edição completa de membros da redação (repórteres, editores e administradores), biografia do autor, avatar, link seguro de ativação criptográfico de uso único ou definição direta de senha com Argon2id e revogação instantânea de sessões ativas (`session_version`).

* **FASE CONCLUÍDA — Extensibilidade & Plugins (Zero Bloatware):**
  - [x] **Arquitetura de Hooks & Plugins:** Barramento ultraleve de eventos (`Hook`), gerenciador de ciclo de vida (`PluginManager`), manifesto `plugin.json` e menu de administração dinâmico com dropdown de plugins (`AdminNav`).
  - [x] **Primeiro Plugin Oficial (`webhook-sender`):** Disparo de webhooks para múltiplos servidores (Discord, Slack, n8n, Zapier) na publicação de matérias, com tabela relacional própria (`plugin_webhook_sender_logs`), integração atômica com agendamento de posts, resolução canônica em CLI/cron e painel de controle com testes e reenvio.
  - [x] **Segundo Plugin Oficial (`ai-copilot`):** Assistente de IA generativa e multimodal com zero dependências externas (cURL nativo), suporte a Google Gemini, OpenAI e Ollama local, módulo de linkagem interna com busca FULLTEXT e ancoragem semântica estrita, visão computacional com variantes WebP 1024px e auto-migração de metadados (`alt_text`, `caption`, `ai_tags`) na tabela `media`.
  - [x] **Terceiro Plugin Oficial (`redis-cache-pro`):** Motor corporativo de cache persistente com PhpRedis, Circuit Breaker, versionamento atômico O(1), UNLINK não-bloqueante, telemetria 24h, Big Key Hunter, proteção contra Cache Stampede (Dogpile Lock), alertas via Webhooks e painel administrativo interativo com gráficos SVG.
  - [x] **Quarto Plugin Oficial (`api-publisher`):** Ingestão contínua de matérias automatizadas (n8n / IA) via REST API (`/api/v1/posts`) como rascunhos para triagem editorial humana, autenticação revogável por Senhas de Aplicação (`plugin_app_passwords`) com prefixo indexado O(1), Argon2id, allowlist de IP, transação atômica única com idempotência (`plugin_api_ingest_log`), parser de Markdown semântico seguro e painel administrativo completo.

* **FASE CONCLUÍDA — Polimento & Padronização da Área Administrativa (/admin):**
  - [x] **Header e Footer Unificados (`header.php` e `footer.php`):** Centralização da estrutura HTML, `<head>`, metatags, script anti-flash de tema claro/escuro e navegação completa com submenu de plugins em todas as páginas do `/admin`.
  - [x] **Identidade Dinâmica da Marca:** O nome da publicação exibido em `<a href="/admin/dashboard.php" class="brand">` reflete dinamicamente o Título do Site configurado em `Settings::get('site_title')`.
  - [x] **Largura Universal de 1900px:** Expansão de todas as telas administrativas para `max-width: 1900px` (`.container`), proporcionando máximo aproveitamento horizontal em monitores widescreen.
  - [x] **Padronização Visual da Paleta em Vermelho Oficial (`#E10600`):** Eliminação completa de cores azuis legadas, unificando botões, links ativos, badges e campos em foco na cor da publicação.
  - [x] **Modernização e Paridade do Editor de Páginas (`page-edit.php`):** Canvas visual contínuo `contenteditable` com alternância `</> HTML`, limpador inteligente de formatação para Ctrl+V (Google Docs / MS Word), modal assíncrono de biblioteca de mídias para imagem de destaque e corpo, badge dinâmico de status e botões de ação na cor oficial em largura total.
  - [x] **Refinamento de Rolagem no Editor de Notícias (`editor.php`):** Ajuste fino de fixação sticky da barra de ferramentas com `top: 0px`, garantindo visibilidade total do texto sem sobreposição.

* **FASE CONCLUÍDA — Expansão Panorâmica do Frontend Público (Layout 1900px):**
  - [x] **Aumento da Largura Máxima dos Containers para 1900px:** Ampliação das páginas públicas de navegação (Home, Categorias, Tags, Posts, Institucionais e Busca) de 1280px para 1900px (`max-w-[1900px]`), otimizando o consumo de conteúdo em monitores de alta resolução e mantendo alinhamento estético uniforme entre o cabeçalho (top strip, menu principal, em alta), o feed de notícias e o rodapé.

* **FASE CONCLUÍDA — Otimização, Paginação e Padronização da Busca Pública:**
  - [x] **Compatibilidade com Router Canônico (`/busca/`):** Correção do registro da rota em `public/index.php` para `/busca/`, eliminando falso erro 404 decorrente do redirecionamento 301 de normalização com barra final. Padronização de formulários (`templates/header.php`), redirecionamento da raiz e metadados Schema.org (`core/Seo.php`) para `/busca/?q=...`.
  - [x] **Ordenação Cronológica Recente Primeiro (`published_at DESC`):** Priorização de notícias recém-publicadas no topo da lista de resultados em vez de pontuação estática de relevância do FULLTEXT.
  - [x] **Paginação Completa e Totalizador Real de Resultados:** Eliminação do limite fixo de 30 itens (`LIMIT 30`), introdução de contagem atômica de matérias (`COUNT(*)`) e paginação fluida (12 notícias por página) com barra minimalista em `templates/search.php` e compatibilidade com `/busca/page/{page}/`.

* **FASE CONCLUÍDA — Drag-and-Drop e Auto-Seleção de Mídias nos Editores (`editor.php` e `page-edit.php`):**
  - [x] **Área Intuitiva de Arrastar e Soltar (Drop Zone):** Área de soltura moderna com borda tracejada e feedback visual dinâmico (*"Solte arquivos aqui para enviar ou Enviar nova foto"*), com suporte a clique e suporte a arrastar diretamente sobre o modal.
  - [x] **Seleção Automática Pós-Upload:** Ao concluir o upload e o processamento de imagens (WebP/AVIF), a biblioteca é recarregada e a nova foto fica automaticamente selecionada com destaque visual, metadados preenchidos no rodapé e botão "Confirmar Seleção" habilitado instantaneamente.
  - [x] **Validação no Cliente e Dark Mode:** Validação ágil de formatos aceitos (WebP, AVIF, JPEG, PNG) e suporte estético completo ao tema escuro.

* **FASE CONCLUÍDA — Hardening de Segurança e Integridade Arquitetural (Auditoria 2026-11-09 — SEC-01 a SEC-06):**
  - [x] **Invalidação Atômica de Tokens (SEC-01):** Validação de `purpose = 'activation'` em `activate.php` e invalidação em cascata de tokens pendentes ao alterar senha ou bloquear contas em `users.php` e `profile.php`.
  - [x] **Blindagem SSRF em Webhooks com Suporte a LAN (SEC-02):** Resolução dual-stack A/AAAA, DNS pinning com `CURLOPT_RESOLVE`, bloqueio de cloud metadata e loopback, com suporte total a portas como 5678 e IPs locais como `192.168.3.165:5678`.
  - [x] **Proteção de Rate Limiting no Nginx (SEC-03):** Bloqueio de acesso direto a `/api/view.php` via Nginx (404), garantindo enforcement da zona `lp_views` na rota canônica.
  - [x] **Isolamento de Rascunhos em Artigos Publicados (SEC-04):** Gravação de rascunhos em `post_revisions` sem alterar o conteúdo público da tabela `posts`, com purga de cache Nginx e Cloudflare na publicação (incluindo slugs antigos).
  - [x] **Controle de Prazos de Sessão no Servidor (SEC-05):** Expiração absoluta (24h) e por inatividade (2h) diretamente no backend em `Security::requireAuth()`.
  - [x] **Precedência de IP Compatível com Cloudflare Tunnel (SEC-06):** Priorização segura de `X-Real-IP` com preservação transparente de `CF-Connecting-IP` originado de Cloudflare Tunnel.
  - [x] **Mutações Administrativas via POST:** Migração de exclusões e alternâncias para formulários `POST` estritos com CSRF em `pages.php`, `categories.php`, `dashboard.php`, `media.php` e `users.php`.

* **FASE CONCLUÍDA — Migração de Acervo do WordPress (`bin/migrate-wp.php`):**
  - [x] **Importador CLI Transacional em Lotes:** Extração segura de posts, páginas, categorias, tags e autores de instalações legadas do WordPress.
  - [x] **Processamento de Mídia em Lote:** Leitura local de `wp-content/uploads/` e conversão automática para o pipeline WebP/AVIF com substituição de links no conteúdo.
  - [x] **Preservação de SEO e Redirecionamentos 301:** Mapeamento de todos os permalinks antigos para a tabela `redirects` garantindo integridade de ranqueamento no Google.
  - [x] **Modo Simulação (`--dry-run`):** Execução com validação prévia e relatório de homologação antes da confirmação da migração.

* **FASE CONCLUÍDA — Feeds RSS Google News & News XML Sitemap:**
  - [x] **Feed RSS Geral Enriquecido (`/feed.xml`, `/feed/`):** Compatível com o Google Publisher Center, com namespaces `content`, `media`, `dc`, imagens em `<enclosure>` WebP e corpo editorial em `<content:encoded>`.
  - [x] **Feeds por Categoria Editorial (`/categoria/{slug}/feed.xml`, `/categoria/{slug}/feed/`):** Feeds temáticos por categoria para seções no Google Notícias, com autodescoberta no `<head>`.
  - [x] **Google News XML Sitemap (`/sitemap-news.xml`):** Janela estrita de 48h, namespaces oficiais (`xmlns:news`, `xmlns:image`) e inclusão no índice `/sitemap.xml`.
  - [x] **Suíte de Testes Automatizados (`bin/test-feeds-news.php`):** 36 asserções com 100% de aprovação (incluindo cobertura de `/feed/`, `/feed` e `/admin*` do ARCH-01).

* **FASE CONCLUÍDA — Sanitização de Paste (Poda de Parágrafos Vazios) e Suporte Completo a Tabelas:**
  - [x] **Poda de Parágrafos Vazios e `<br>` Espúrios:** Limpeza de placeholders `<p><br></p>` ao colar em editor vazio, eliminação de nós vazios (`<p>`, `<h2>`, `<h3>`, `<h4>`, `<blockquote>`, `<li>`) com `&nbsp;` ou quebras soltas, remoção de `<br class="Apple-interchange-newline">` e poda de `<br>` residuais no final de parágrafos.
  - [x] **Poda Bottom-Up no Backend (`BlockCompiler.php`):** Varredura pós-sanitização no DOMDocument que remove contêineres vazios de baixo para cima validando por contagem de elementos filhos (`getElementsByTagName`), expurga `<br>` órfãos na raiz e preserva células vazias isoladas em linhas válidas com dados.
  - [x] **Preservação e Normalização de Tabelas (`editor.php` e `page-edit.php`):** Whitelist ampliada para `table, thead, tbody, tfoot, tr, th, td, caption`; descarte sumário de `<colgroup>` e `<col>`; validação de `colspan`/`rowspan` (2 a 50) e `scope`; tratamento de múltiplos `<p>` em células com `<br>`; e promoção automática da 1ª linha de planilhas Excel/Google Sheets para `<thead><tr><th>`.
  - [x] **Prevenção de Cursor Preso e Botão Nativo:** Injeção de parágrafo auxiliar `<p><br></p>` após tabelas no final do canvas visual e inclusão do botão `⊞ Tabela` na barra rica de ferramentas.
  - [x] **CSS Híbrido Responsivo (`post.php` e `page.php`):** Desktop com `display: table; width: 100%; border-collapse: collapse;` e mobile com `display: block; overflow-x: auto; -webkit-overflow-scrolling: touch;`, com borda vermelha `#E10600` no cabeçalho e suporte a Dark Mode.
  - [x] **JSON Estruturado e Suporte Headless:** Suporte ao bloco `'table'` em `BlockCompiler::htmlToBlocks()` e `BlockCompiler::compile()`.
  - [x] **Transliteração Cross-Platform (`Security::slugify`):** Mapeamento direto de acentos antes de `iconv` garantindo paridade entre Windows e Linux.
  - [x] **100% de Aprovação nos Testes Unitários:** 64 asserções aprovadas com zero falhas em `bin/test.php`.

* **FASE CONCLUÍDA — Sistema Nativo de Temas, Customizador Visual e Roteamento Híbrido (Zero Dependências):**
  - [x] **Gerenciador de Temas (`core/ThemeManager.php`):** Descoberta declarativa via `theme.json`, resolução hierárquica de templates com fallback transparente, helpers `option()` e `asset()`, e sincronização atômica de assets com cache-busting.
  - [x] **Painel de Temas e Customizador (`/admin/themes.php`):** Galeria visual com ativação em 1 clique, formulários dinâmicos de customização com suporte a imagens via modal de biblioteca, cores, textos e selects.
  - [x] **Tema Oficial Portal de Notícias (`themes/portal-noticias/`):** Compatibilidade 100% com o SpeedRacing em produção, menu com categorias ordenadas editorialmente, branding adaptativo e feed de notícias.
  - [x] **Tema Oficial Empresa (`themes/empresa/`):** Tema corporativo/institucional moderno com landing page (`/`) com Hero, Serviços, Métricas, CTA e feed de blog dedicado em `/blog/`.
  - [x] **Roteamento Híbrido e SEO:** Canonicalização 301 de `/blog/page/1/` para `/blog/`, inclusão no sitemap XML, purga de cache em publicações e exclusões, e reserva de slug `'blog'`.
  - [x] **100% de Aprovação na Suíte de Testes:** 82 asserções aprovadas com zero falhas em `bin/test.php`.

* **FASE CONCLUÍDA — Compatibilidade Integral PHP 8.5 (Paridade PHP 8.4), PHPStan Nível 8 e CI em Matriz Dual:**
  - [x] **Eliminação de 13 Depreciações Reais do PHP 8.5:** Migração de `PDO::MYSQL_ATTR_INIT_COMMAND` para `\Pdo\Mysql::ATTR_INIT_COMMAND`, substituição de `curl_close()`, `finfo_close()` e `imagedestroy()` por `unset()`, remoção de `ReflectionMethod::setAccessible(true)` e auditoria por tokenizer PHP limpa em 131/131 arquivos.
  - [x] **PHPStan Nível 8 (Zero Dependências) e Blindagem de Tipos:** Configuração isolada via `phpstan.phar` (`phpstan.neon` + `phpstan-baseline.neon`) com `[OK] No errors` em PHP 8.4 e 8.5, correção do bug de referência `&$current` em `PostService::publishOrUpdate()` e blindagem contra `null`/`false`/`DOMElement`/`\GdImage`.
  - [x] **Observabilidade de Staging e Diagnóstico (`core/bootstrap.php`, `bin/diagnose.php`):** Flag `app.log_deprecations` (`LP_LOG_DEPRECATIONS=1`), `app.error_log` configurável e verificação obrigatória de `dom` e `curl`.
  - [x] **Nginx Upstream com Rollback Instantâneo (`nginx/lightpress.conf`, `nginx/speedracing-tunnel.conf`):** Centralização em `upstream lightpress_php` e `upstream speedracing_php` com alternância em 1 linha entre `php8.4-fpm.sock` e `php8.5-fpm.sock`, e `docs/DEPLOYMENT.md` atualizado (OPcache embutido no PHP 8.5).
  - [x] **CI em Matriz Dual (`8.4` + `8.5`) e Validação em Produção:** GitHub Actions rodando todas as 11 suítes PHP + PHPStan Nível 8 + trava de zero `E_DEPRECATED` (100% verde), e produção validada em **PHP 8.5.12 FPM** (`X-FastCGI-Cache: HIT` em `0.74 ms` TTFB, Redis `0.57 ms` RTT e zero avisos nos logs).

* **FASE CONCLUÍDA — Hardening PHP 8.5-FPM, Remoção de Cookie com `SameSite` e Diagnóstico de Runtime:**
  - [x] **Auditoria de Compatibilidade PHP 8.5-FPM:** Validação de toda a base (131 arquivos PHP, `public/`, plugins e Nginx) confirmando 100% de compatibilidade com `disable_functions` (`exec,passthru,shell_exec,system,proc_open,popen`), `security.limit_extensions = .php`, `max_memory_limit = 512M`, OPcache (`memory_consumption`, `interned_strings_buffer`, `max_accelerated_files`), `realpath_cache_ttl = 600`, `request_terminate_timeout = 305s` e `slowlog` (`5s`), mantendo `open_basedir` desativado para preservar o `CacheManager` e o `realpath_cache`.
  - [x] **Paridade de Cookie na Expiração de Sessão (`core/Security.php`):** Criação de `Security::clearSessionCookie()` com assinatura de array no `setcookie()` preservando `Secure`, `HttpOnly` e `SameSite` em logout, expiração e revogação de sessão.
  - [x] **Observabilidade de Runtime no Admin (`/admin/system.php`):** Exibição de memória/hit-rate do OPcache, status de `session.use_strict_mode`, alinhamento `session.gc_maxlifetime` vs `session_idle_timeout` (`7200s`) e contagem de funções de shell bloqueadas em `disable_functions`.
  - [x] **Documentação de Produção (`docs/DEPLOYMENT.md` — Seção 10):** Guia completo de hardening e tuning para `/etc/php/8.5/fpm/php.ini` e `/etc/php/8.5/fpm/pool.d/www.conf` validado com **82/82 PASS** em `bin/test.php` sob as flags endurecidas.

* **FASE CONCLUÍDA — Mitigação de Tempestade de Invalidação de Cache em Mídia (PERF-01):**
  - [x] **Preservação de Cache Redis:** Remoção de `ObjectCache::flushGroup('posts')` em `ImageProcessor::invalidateMediaMetadata()`, protegendo as consultas cacheadas em memória RAM.
  - [x] **Delimitação de Paginações:** Limitação da invalidação da Home, Blog, categorias e tags até a página 3 (`min(3, ceil($count / 12))`), confiando na expiração ordinária de 5 minutos para páginas secundárias (Seção 7.3).
  - [x] **Restrição de Matérias Irmãs da Categoria:** Busca limitada aos 8 artigos mais recentes (`LIMIT 8` e `published_at <= now`), assegurando o mosaico de relacionados sem carregamento excessivo de slugs.
  - [x] **Deduplicação de Tags e Proteção do Worker:** Deduplicação prévia de tags e contenção do array de purga para ~20–30 URLs (redução de 99,9% no volume), eliminando saturação de rate-limit na Cloudflare (HTTP 429) e travamento de lock no worker `bin/retry-cache-purge.php`.
  - [x] **100% de Aprovação na Suíte de Testes:** Suíte `bin/test-image-descriptions.php` ampliada com teste de estresse em escala (30/30 verificações aprovadas).

* **FASE CONCLUÍDA — Otimização de Comandos Redis Síncronos, Telemetria e Batching (PERF-02):**
  - [x] **Eliminação de `ping()` Redundante:** Otimização de `RedisClient::isConnected()` para checagem em RAM no estado `CLOSED` (0 RTTs), confiando na captura de exceções nos comandos ativos (`get`, `set`, etc.) para acionar o Circuit Breaker. `ping()` restrito ao estado `HALF_OPEN` e consultas de diagnóstico.
  - [x] **Agregação de Telemetria com Pipeline no Shutdown:** Substituição de até 7 comandos individuais síncronos por `get`/`set` por acúmulo em memória (`$pendingTelemetry`) e descarga em lote atômico via `Redis::PIPELINE` em `register_shutdown_function` (`flushTelemetry()`).
  - [x] **QueryProfiler Opt-in e Buffer em Memória:** Profiler desativado por padrão para requisições anônimas de visitantes, eliminando 100% das chamadas a `debug_backtrace()` e ao Redis em tráfego público. Ativação via flag `profiler_enabled`, amostragem (`profiler_sample_rate`) ou sessões de administrador, com descarga de logs em pipeline.
  - [x] **Operações em Lote (`mGet` e `setMultiple`):** Implementação na camada unificada `ObjectCache`, na facade `RedisCache` e no `RedisClient`.
  - [x] **Resolução em Lote no `ImageProcessor`:** Refatoração de `loadDescriptions()` para buscar metadados de mídias em uma única chamada `ObjectCache::mGet()` e gravação via `ObjectCache::setMultiple()`, reduzindo comandos Redis em >99% em listagens com múltiplas imagens.
  - [x] **Compatibilidade e Baterias de Validação:** Dublê `FakeRedis` expandido com suporte a `pipeline()` e `mGet()`. Testes unitários do plugin ampliados para 17/17 PASS e micro-benchmark integrado demonstrando >1,1 milhão op/s em leituras de cache local e >8,3 milhões de chaves/s resolvidas via `mGet`.

* **FASE CONCLUÍDA — Deduplicação Sistemática de Purgas Cloudflare e Nginx (PERF-06):**
  - [x] **Conclusão Atômica de Jobs de Purga (`CacheManager::completePurgeJob`):** Atualização imediata do status de `cache_purge_jobs` para `completed` (`completed_at = CURRENT_TIMESTAMP`) após commit da transação e purga síncrona com sucesso nos eventos editoriais (`PostService::publishOrUpdate`, `dashboard.php` para exclusão e `ImageProcessor::invalidateMediaMetadata`).
  - [x] **Eliminação de Duplicação pelo Cron Worker:** O worker `bin/retry-cache-purge.php` passa a encontrar 0 jobs pendentes para publicações/exclusões bem-sucedidas, eliminando a 2ª rodada desnecessária de purga no Nginx e Cloudflare após 1 minuto.
  - [x] **Quebra de Invocação Circular na Cloudflare:** Em `CloudflareCache::purgeOnPostPublish()`, remoção da dupla chamada à API Cloudflare, delegando exclusivamente ao `CacheManager::purgeUrls()`, que executa rigorosamente 1 única requisição HTTP à Cloudflare e 1 passagem no Nginx em disco.
  - [x] **Bypass de Cloudflare para Utilitários e Diagnósticos:** Introdução do parâmetro `$purgeCloudflare = true` em `CacheManager::purgeUrls()`, ajustando `bin/purge-cache.php --home` para expurgar apenas o Nginx local antes de exibir o status da Cloudflare.
  - [x] **Tolerância a Falhas com Fallback Transparente:** Em caso de falha parcial ou exceção na purga síncrona, o job permanece `pending` e é retomado pelo worker de retentativa com backoff exponencial. Lotes grandes de mídia ($> 30$ URLs) continuam delegados ao worker em segundo plano.
  - [x] **Automação de CI e Cobertura de Testes:** Criação da suíte `bin/test-perf06-cache-dedup.php` (16/16 asserções aprovadas), integração na pipeline `.github/workflows/ci.yml` (PHP 8.4 e 8.5) e conformidade integral com PHPStan Nível 8.

* **FASE CONCLUÍDA — Precedência e Desombreamento de Rotas no Front Controller (ARCH-01):**
  - [x] **Precedência de Rotas Literais e Específicas (`public/index.php`):** Reordenação estrutural das rotas do Front Controller movendo Feeds RSS (`/feed.xml`, `/feed`, `/feed/`, `/categoria/{slug}/feed*`), Sitemaps XML (`/sitemap-news.xml`, `/sitemap.xml`, etc.), APIs de visualização (`/api/view/*`), redirecionamentos administrativos (`/admin`, `/admin/`) e o hook `Hook::doAction('register_routes', $router)` para antes da rota wildcard de nível único `/{slug}/`.
  - [x] **Eliminação de Falso Positivo HTTP 404 em Feeds e Painel:** Resolução do sombreamento em que requisições canônicas para `/feed`, `/feed/`, `/admin` e `/admin/` casavam prematuramente com a rota de notícias `/{slug}/`, eram interceptadas pela lista `$reserved` e retornavam 404.
  - [x] **Guarda de SAPI e Isolamento Defensivo (`PHP_SAPI === 'cli'`):** Ativação estrita do modo de teste do roteador (`$router->setTestingMode(true)`) condicionada a `PHP_SAPI === 'cli' && !empty($GLOBALS['lightpress_testing'])`, impedindo qualquer ativação indevida sob PHP-FPM / servidores Web de produção.
  - [x] **Emissão Defensiva de Códigos HTTP em Testes (`core/Router.php`):** Ajuste em `Router::redirect()` para registrar `http_response_code($statusCode)` respeitando `!headers_sent()` durante a execução de suítes de teste sem interromper prematuramente o fluxo via `exit`.
  - [x] **Expansão da Cobertura de Testes Automatizados (`bin/test-feeds-news.php`):** Adição de 10 novas asserções cobrindo `/feed/` (HTTP 200 e XML RSS 2.0 válido), redirecionamento 301 de `/feed` para `/feed/`, redirecionamento 302 de `/admin/` para `/admin/login.php` e redirecionamento 301 de `/admin` para `/admin/` (totalizando 36/36 testes aprovados, somados aos 82/82 da suíte `bin/test.php`).

* **FASE CONCLUÍDA — Resolução de Fallback Físico da API REST e Testes E2E Determinísticos (ARCH-03):**
  - [x] **Resolução Canônica de Raiz (`public/api/v1/posts.php`):** Ajuste de profundidade de caminho para `$rootDir = dirname(__DIR__, 3);`, corrigindo o carregamento de `core/bootstrap.php` e do plugin `api-publisher` no fallback de micro-endpoint.
  - [x] **Subprocesso CLI Determinístico com `proc_open` (`plugins/api-publisher/tests/test-api-e2e.php`):** Execução do micro-endpoint físico via processo filho independente com `PHP_BINARY`, capturando código HTTP e JSON de erro de forma cross-platform nos 3 cenários (inativo, método inválido e sem autenticação).
  - [x] **100% de Aprovação nos Testes E2E:** 5/5 asserções aprovadas com zero falhas e suíte do plugin mantida com 12/12 PASS.

* **FASE CONCLUÍDA — Observabilidade Estrita de CI e Endurecimento da Suíte de Criptografia de Segredos em Repouso (SEC-02):**
  - [x] **Eliminação de Log Mudo na CI (`.github/workflows/ci.yml`):** Prevenção de encerramento precoce por `set -e` em `run_strict()` através de `out=$(...) || status=$?`, assegurando exibição total da saída do script antes do exit status e step `if: failure()` para emissão de `storage/logs/error.log`.
  - [x] **Liberação de Locks SQLite no Linux (`bin/test-sec02-settings-encryption.php`):** Fechamento explícito de `$stmt` e `$tempPdo` antes de disparar o subprocesso de boot, eliminando colisão de locks POSIX na transição para `PRAGMA journal_mode = WAL;`.
  - [x] **Subprocesso com `proc_open` e Diagnóstico Completo:** Separação de `stdout`, `stderr` e captura de `exitCode`, com detalhamento em caso de falha de asserção e prevenção de contaminação de stdout com `'debug' => false`.
  - [x] **Higienização Transacional do Banco Compartilhado:** Bloco `try ... finally` na Seção 3 para restaurar ou expurgar `redis_cache_pro_settings` e limpeza de cache estático via `Settings::flushCache()`.
  - [x] **Limpeza Integral de Artefatos WAL:** Remoção no `finally` de `.sqlite`, `-wal` e `-shm`.
  - [x] **100% de Aprovação:** Suíte SEC-02 aprovada com 22/22 verificações e execução encadeada sem resíduos.

* **FASE CONCLUÍDA — Validação de URLs, Âncoras Internas e Defesa contra XSS em Temas (SEC-03):**
  - [x] **Âncoras Internas Seguras (`core/BlockCompiler.php`):** Suporte a navegação intra-página (`#servicos`, `#topo`, etc.) com regex restritiva em `BlockCompiler::sanitizeUrl()`.
  - [x] **Defesa em Profundidade no `ThemeManager` (`core/ThemeManager.php`):** Sanitização transparente de valores de opções de temas por tipo (`url` e `image`).
  - [x] **Hardening do Customizador e Templates (`public/admin/themes.php`, `themes/`):** Sanitização em requisições POST, manipulação segura via `document.createElement` na prévia de imagens e aplicação de filtros em templates de `portal-noticias` e `empresa`.
  - [x] **Cobertura em Suíte Central (`bin/test.php`):** Seção 9 com 32 asserções dedicadas aprovadas (totalizando 114/114 testes aprovados com 100% de sucesso).

* **FASE CONCLUÍDA — Fast-Path de Alta Performance no Contador de Visualizações (PERF-03):**
  - [x] **Fast-Path no Front Controller (`public/index.php`):** Interceptação imediata de requisições `POST` no topo do arquivo via regex exata `~^/api/view/(?:(page)/)?([0-9]+)/?$~`, antes da emissão de cabeçalhos HTML/CSP e antes do carregamento de `core/bootstrap.php`.
  - [x] **Eliminação de Overhead de Bootstrap e Promoção de Posts:** Elimina 100% da carga de `Settings::applyToConfig()`, `ThemeManager`, `PluginManager`, execução de hooks e `PostService::promoteScheduledPosts()` no endpoint de maior taxa de RPS da aplicação.
  - [x] **Micro-Bootstrap Autônomo e Resiliente (`public/api/view.php`):** Carregamento pontual de `config.php`, `core/Database.php` e `core/Security.php`.
  - [x] **Eliminação da Dupla Conexão PDO:** Detecção de ambiente pré-inicializado (`$alreadyBootstrapped`) reutilizando a conexão ativa sem chamar `Database::init()`, evitando reset da instância estática (`PDO #2`). Em modo standalone, define `$GLOBALS['config'] = $config;`, silencia exibição de erros na tela (`display_errors = 0`, `log_errors = 1`), valida chave `hmac_secret` e inicializa o banco uma única vez.
  - [x] **Suíte com Subprocessos Isolados (`bin/test-perf03-view-fastpath.php`):** 24 testes executados em processos PHP novos com SQLite em WAL mode, comprovando incremento atômico, deduplicação de 30s, códigos 204, 403 e 404, rotas com barra final e ausência absoluta na memória de classes de configurações (`Settings`), temas (`ThemeManager`) e plugins (`PluginManager`, `RedisClient`).
  - [x] **Integração Contínua e Zero Regressão:** Suíte adicionada à matriz de CI (`.github/workflows/ci.yml`) sob PHP 8.4 e 8.5 com 100% de sucesso.

* **FASE CONCLUÍDA — Mitigação de Locks de DDL e Otimização de Consultas (Passo 2.2 — ARCH-06, PERF-04, PERF-05):**
  - [x] **Isolamento de DDL no Roteamento 404 Público (ARCH-06):** Remoção de `Schema::ensurePagesTable()` da rota pública `/{slug}/` em `public/index.php`, encapsulando a busca em `try/catch` defensivo. Elimina a execução de `CREATE TABLE IF NOT EXISTS`, `SHOW COLUMNS` e locks de metadados (MDL) em URLs inexistentes e scans de bots. Autocura mantida no painel administrativo (`public/admin/pages.php`, `public/admin/page-edit.php`) e tabelas `pages` e `settings` integradas diretamente na instalação (`Schema::install()`, `bin/setup.php`).
  - [x] **Uso Estrito de PDO em Utilitários de Esquema:** Refatoração de `Schema::ensurePagesTable(?PDO $pdo, ?string $driver)` e `Settings::ensureTable(?PDO $pdo, ?string $driver)` para operarem exclusivamente com a conexão PDO injetada quando fornecida, garantindo conformidade total com PHPStan Nível 8.
  - [x] **Eliminação de DDL em Leituras de Configurações e Cooldown de Agendados (PERF-04):** `Settings::getAll()` agora executa leitura direta `SELECT key, value FROM settings`, zerando comandos `CREATE TABLE` e `SELECT COUNT(*)` do ciclo de leitura do PHP. Adição de cooldown leve de 60 segundos via `ObjectCache` na rota pública para `PostService::promoteScheduledPosts()`, ativado após a checagem preliminar (`$hasDue === 0`) e contornado com `$force = true` no painel editorial e workers de cron (`cleanup.php`, `retry-cache-purge.php`).
  - [x] **Eliminação de Full Table Scan em Mídias (PERF-05):** Refatoração de `ImageProcessor::loadDescriptions()` em 3 estágios estritos:
    1. *Estágio 1 (Variantes em $O(1)$)*: Match imediato em `media_variants` quando `$request['id'] === ''` ou `$byPath[$path]['id'] === $request['id']`, atendendo >99% dos posts sem segunda query.
    2. *Estágio 2 (Chave Primária em $O(1)$)*: Consulta direta por `WHERE id IN (...)` com validação de `manifestMatches()` e fallback imediato para `$byPath[$path]` quando o ID fornecido é obsoleto/inválido.
    3. *Estágio 3 (Busca residual de órfãos)*: Consulta por `WHERE original_name IN (...)` restrita a itens sem variante e sem correspondência por ID, eliminando a cláusula `OR id IN (...)` que causava escaneamento de mais de 30.000 linhas no MariaDB/MySQL.
    4. *Índice idempotente*: Adição do índice `idx_media_original_name (original_name(191))` em `bin/schema.sql` e `core/Schema.php`.
  - [x] **Suíte de Testes Automatizada Dedicada:** Criação de `bin/test-perf-arch-step22.php` com `declare(strict_types=1);` cobrindo 17 asserções de isolamento de DDL, uso de PDO injetado, cooldown e os 3 estágios de busca, integrada ao workflow do GitHub Actions (`.github/workflows/ci.yml`).

* **FASE CONCLUÍDA — Otimizações de Performance em Listagens e Hardening do Tema Empresa (Passo 2.5 — PERF-07, ARCH-05):**
  - [x] **Cache em RAM de Trending Tags no Header (PERF-07):** `templates/header.php` e `themes/portal-noticias/header.php` utilizam `ObjectCache::remember('header_trending_tags', 600, ..., 'posts')`, eliminando queries repetidas e expurgando atomicamente em $O(1)$ ao publicar, editar ou excluir matérias.
  - [x] **Resolução de Miniaturas com Tipagem L8 e Zero Locks Redis (PERF-07):** Memorização estática por requisição (`$memoryThumbCache`, `$memoryIntermediateCache`) com PHPDoc tipado para PHPStan Nível 8. `toThumbUrl()` e `toIntermediateUrl()` adotam `ObjectCache::get()` e `ObjectCache::set()` no grupo `'media'` (TTL 86400s), evitando comandos de lock distribuído do Redis (`SET NX + DEL`).
  - [x] **Aceleração FULLTEXT em Rotas de Tags com Sincronia Estrita (PERF-07):** Em `public/index.php` (`/tag/{tag}/` e `/tag/{tag}/page/{page}/`), separação de termos $\ge 3$ caracteres por regex unicode `[^\p{L}\p{N}]+` e aceleração via `MATCH ... AGAINST(? IN BOOLEAN MODE)` sobre o índice nativo `idx_fulltext_search`. Sincronização estrita de filtros via `$useFulltext` entre `COUNT(*)` e `SELECT ... LIMIT ? OFFSET ?`, com fallback transparente para `FIND_IN_SET` puro.
  - [x] **Conformidade Estrita com CSP no Tema Corporativo (ARCH-05):** Remoção de todos os `<script>` inline e `onclick` em `themes/empresa/header.php`, passando a consumir `/assets/js/theme-init.js` e `/assets/js/app.js` (botão `#btnThemeToggle` e ícone `#themeIcon`) em 100% de conformidade com a CSP sem `'unsafe-inline'`.
  - [x] **Restauração de Telemetria e Proteção de Rascunhos (ARCH-05):** Adição de `data-view-endpoint` em `post.php` e `page.php`, proteção contra `TypeError` em `strtotime((string)($p['published_at'] ?? 'now')) ?: time()` em todos os templates e criação da classe responsiva `.corp-layout-sidebar` com `@media (max-width: 900px)`.
  - [x] **Suíte de Testes Automatizada Dedicada:** Criação de `bin/test-perf07-arch05.php` com `declare(strict_types=1);` cobrindo 29 asserções e integrada ao pipeline de CI do GitHub Actions (`.github/workflows/ci.yml`).

* **FASE CONCLUÍDA — Resolução de Falha no GitHub Actions CI e Higienização Integral de Logs (SEC-02):**
  - [x] **Silenciamento de Warnings de Rede no Redis (`plugins/redis-cache-pro/src/RedisClient.php`):** Supressão via operador `@` em `@$redis->connect(...)`, `@$redis->auth(...)`, `@$tRedis->connect(...)` e `@$tRedis->auth(...)`, prevenindo a emissão de `PHP Warning: Redis::connect(): ...` em `STDOUT` em ambientes com phpredis nativo e hosts não resolvíveis.
  - [x] **Antecipação da Configuração de Erros no Bootstrap (`core/bootstrap.php`):** Execução imediata de `ini_set('display_errors', '0')`, `display_startup_errors`, `error_reporting`, `log_errors` e `error_log` no início do boot, blindando a inicialização contra herança de `display_errors=On` do `php.ini` do runner de CI.
  - [x] **Resiliência e Parsing Robusto no Teste SEC-02 (`bin/test-sec02-settings-encryption.php`):** `ini_set('display_errors', '0')` no subprocesso isolado e extração defensiva de JSON via `strpos($stdout, '{"ok":')` no processo pai.
  - [x] **Desacoplamento de Esquemas em `Schema::ensurePagesTable()` (`core/Schema.php`):** Foco estrito na tabela `pages`, removendo chamadas desnecessárias a `ensureMediaAiSchema()` e `ensureMediaVariantsSchema()`.
  - [x] **Completude de Mocks em Testes de Performance (`bin/test-perf-arch-step22.php`, `bin/test-perf07-arch05.php`):** Inclusão de `flushGroup()`, `mGet()`, `setMultiple()`, `delete()` e `isConnected()` na classe mock `RedisCache`.
  - [x] **Proteção de Headers (`public/index.php`):** Envolvimento de `header()` e `http_response_code()` com `if (!headers_sent())`.
  - [x] **Zero Erros em `storage/logs/error.log`:** Execução limpa e 100% aprovada de todas as suítes de teste com o arquivo de log zerado.

* **FASE CONCLUÍDA — Otimização de Índices B-Tree e Eliminação de Filesort em Listagens (AUD-PERF-01):**
  - [x] **Eliminação de Filesort em Consultas Públicas (`public/index.php`, `public/api/`):** Substituição da condição defensiva `status IN ('published', 'scheduled')` por `status = 'published'` estrito em todas as consultas públicas de listagem (Home, Blog, Categorias, Tags, Feeds, Sitemaps e Micro-APIs).
  - [x] **Aproveitamento Ótimo de Índices B-Tree:** As consultas passam a utilizar index scans diretos e sequenciais em `idx_home (status, published_at DESC)`, `idx_featured (is_featured, status, published_at DESC)` e `idx_category (category, status, published_at DESC)` com custo $O(\log N + \text{LIMIT})$, eliminando 100% das etapas de `Using filesort` e buffers temporários de ordenação.
  - [x] **Harmonização com a Infraestrutura de Auto-Promoção Atômica:** Integração transparente com `PostService::promoteScheduledPosts()`, acionado a cada 1 minuto pelo cron worker (`bin/retry-cache-purge.php`) e com cooldown de 60s em `public/index.php`.
  - [x] **Higiene SQL e Prepared Statements (`public/admin/stats.php`):** Substituição de interpolação direta de datas por prepared statement parametrizado na consulta `$categoryStats`.
  - [x] **Suíte de Testes Automatizada Dedicada (`bin/test-query-indexes.php`):** Criação de teste isolado em SQLite `:memory:` com cabeçalho de CI e guarda CLI (SEC-07), validando ausência de `USE TEMP B-TREE FOR ORDER BY` em 8 consultas públicas e o ciclo atômico de auto-promoção de agendados com 18 testes aprovados.

* **FASE CONCLUÍDA — Otimização de Performance de Banco de Dados, I/O em Mídia e Segregação de Cache Redis (AUD-PERF-02, AUD-PERF-03):**
  - [x] **Eliminação de Varreduras MEDIUMTEXT na Exclusão de Mídia (AUD-PERF-02):** Substituição do laço de até 24 consultas `SELECT COUNT(*)` com `LIKE '%/uploads/%'` em `posts.content_json`, `posts.content_html`, `pages.content_html` e `post_revisions` por verificações relacionais $O(1)$ indexadas (`media_refs`, `posts.featured_media_id`, `posts.featured_image IN (...)`, `pages.featured_image`, `users.avatar` e `settings` em RAM).
  - [x] **Checagem Leve em Páginas e Desligamento Seletivo de Fallback (AUD-PERF-02):** Checagem permanente em `pages.content_html` via `SELECT 1 ... LIMIT 1` com caminhos normalizados `$uniquePaths` (< 1ms), mantendo páginas institucionais blindadas, e desligamento de queries pesadas com `LIKE` em `posts.content_html`/`post_revisions` quando `media_refs` estiver populado.
  - [x] **Busca Resiliente na Biblioteca com FULLTEXT Booleano (AUD-PERF-02):** Criação do índice `FULLTEXT INDEX idx_media_fulltext (original_name, alt_text, caption, ai_tags)` em `bin/schema.sql` e `core/Schema.php`. Consultas interativas em `public/admin/media.php` e `public/admin/api/media.php` com `MATCH ... AGAINST(? IN BOOLEAN MODE)`, tokenização `[^\p{L}\p{N}]+`, suporte a buscas mistas ("f1 brasil") via `shortWords` e resolução $O(\log N)$ para caminhos de upload com `/` em `media_variants`.
  - [x] **Execução Defensiva com Fallback Transparente (AUD-PERF-02):** Tratamento da query real de `COUNT(*)` e `SELECT` em `try/catch` com fallback para `LIKE` em colunas textuais na ausência temporária do índice FULLTEXT ou sob stopwords do InnoDB, assegurando zero downtime e zero falsos negativos.
  - [x] **Segregação de Cache de Objetos no Redis (AUD-PERF-03):** Separação estrita entre o grupo `'post_items'` (dedicado exclusivamente a `post_slug:{$slug}`, preservando o TTL estratificado de até 10 dias) e o grupo `'posts'` (exclusivo para listagens agregadas: `home_featured_posts`, `home_feed_posts_p1`, `blog_feed_posts_p1`, `related:*`, etc.).
  - [x] **Proteção do Hit Ratio de 48.000+ Artigos (AUD-PERF-03):** Publicações, edições ou promoções de matérias agora executam `flushGroup('posts')` sem invalidar os milhares de artigos cacheados em `'post_items'`.
  - [x] **Alinhamento do Ciclo de Vida e Conformidade L8 (AUD-PERF-03):** Captura segura de `&$resolvedSlug` na transação de `PostService::publishOrUpdate()`; importação e uso de `ObjectCache::flushGroup('post_items')` em `users.php` e `profile.php` ao alterar dados de autor; inclusão de `flushGroup('posts')` no toggle de featured da dashboard; expurgo pós-commit em `categories.php`; e atualização dos hooks do plugin `redis-cache-pro`.
  - [x] **Suíte de Testes Automatizada e Integração FakeRedis (AUD-PERF-02, AUD-PERF-03):** Inclusão de 32 novas asserções em `bin/test.php` (totalizando 219 testes 100% aprovados) e teste de integração real com `FakeRedis` em `plugins/redis-cache-pro/tests/test-redis-cache-pro.php` comprovando a preservação do Hit Ratio após `flushGroup('posts')`.

* **FASE CONCLUÍDA — Otimização de Feeds, Sitemaps, Miniaturas Responsivas e Resiliência de Purga (AUD-PERF-04):**
  - [x] **Cacheamento Completo de Feeds RSS e Sitemaps XML (`public/index.php`):** Integração com `ObjectCache` de `/feed.xml` (TTL 3600s), `/categoria/{slug}/feed.xml` (TTL 3600s), `/sitemap.xml` (TTL 86400s), `/sitemap-main.xml` (TTL 86400s), `/sitemap-news.xml` (TTL 900s) e `/sitemap-posts-{part}.xml` (TTL 86400s), eliminando recomputações de até 50.000 URLs e transferências de colunas MEDIUMTEXT em acessos repetidos de crawlers e leitores RSS.
  - [x] **Reaproveitamento de Contagens Globais e Paginação Segura (`public/index.php`):** Reutilização de `home_total_posts_count` cacheada para páginas `/page/{page}/`, e proteção com casting inteiro estrito `max(1, (int)$_GET['page'])` em listadores públicos.
  - [x] **Renderização Responsiva Otimizada e Resolução de Miniaturas (`core/ImageProcessor.php`):** Implementação de `ImageProcessor::getResponsiveCardData()` gerando `src` e `srcset` com descritores de largura únicos, priorização de formatos modernos (`AVIF > WebP > JPEG/PNG`) e fallback para miniaturas legadas cadastradas no manifesto de variantes.
  - [x] **Aplicação nos Temas Portal de Notícias e Empresa:** Substituição da imagem integral (até 1920px) em cards de grade por markup responsivo em `themes/portal-noticias/blog.php`, `themes/empresa/home.php`, `themes/empresa/blog.php`, `themes/empresa/category.php`, `themes/empresa/tag.php` e `themes/empresa/search.php`, reduzindo o consumo de banda de visitantes e dispositivos móveis em mais de 70%.
  - [x] **Invalidação Granular e Segregação de Grupos de Cache (`core/PostService.php`, `public/admin/`):** Armazenamento de dados de sitemaps e feeds nos grupos adequados (`posts`, `pages`, `categories`), garantindo sincronização imediata em edições e exclusões de artigos, páginas e categorias.
  - [x] **Resiliência e Atomização de Purga de Cache com Limite Operacional (`core/PostService.php`):** Invalidação dinâmica de listagens afetadas (Home, Blog, Categorias e Tags) limitada às primeiras 5 páginas (`MAX_PAGINATION_PURGE_PAGES = 5`), deixando páginas profundas para expiração natural (TTL 300s) e evitando sobrecarga da Cloudflare. Gravação transacional de jobs de purga em `promoteScheduledPosts()` dentro de `Database::transaction()`.
  - [x] **Proteção contra Cache Stampede e Correções no Redis Cache Pro (`plugins/redis-cache-pro/`):** Medição monotônica com `hrtime(true)` no orçamento de espera de locks (500ms), empacotamento único de tokens para Lua (`packLockToken()`), preservação de configurações no formulário administrativo e persistência opcional desativada por padrão.
  - [x] **Suíte de Testes Expandida (`bin/test.php`):** Adição das seções [15] e [16] com 77 novas asserções (totalizando 296 testes 100% aprovados), cobrindo unicidade de `srcset`, validação de miniaturas legadas, limitação de purga até 5 páginas, contagem de tags e atomicidade de agendados.

* **FASE CONCLUÍDA — Remediação da Auditoria Técnica: Pós-Commit, Streaming de Backup, Resiliência Picture AVIF, Criptografia e Idempotência (AUD-ARCH-01..04, AUD-SEC-01..05, AUD-PERF-04):**
  - [x] **Pós-Commit Real em Transações Relacionais (`core/Database.php`, `core/PostService.php` — AUD-ARCH-02):** Implementação de `Database::afterCommit(callable $callback)` com lista estática tipada, execução garantida pós-commit raiz com tratamento `try/catch` isolado por callback e descarte automático em caso de rollback, eliminando purgas e webhooks prematuros em restaurações de revisões em `public/admin/revisions.php`.
  - [x] **Streaming de Backup e Restore em NDJSON.gz Cobrindo 15 Tabelas (`bin/backup.php`, `bin/restore.php` — AUD-ARCH-03):** Redesenho para streaming comprimido direto (`gzwrite` / `gzgets`) em formato NDJSON com cursor keyset paginado em blocos de 500 linhas. Suporte a PK inteira, string hexadecimal de 32 chars em `media` e tuplas em `settings`/`migration_map`. Desativação de chaves estrangeiras fora da transação, esvaziamento correto de tabelas vazias no backup, expurgo de tabelas efêmeras e retrocompatibilidade com legados `.json.gz`. Consumo de RAM constante em ~4 MiB (< 32 MiB).
  - [x] **Padronização de Criptografia em Repouso e Setup Guard (`config.php`, `config.local.php.example`, `bin/setup.php`, `bin/diagnose.php` — AUD-SEC-01):** Template padronizado com `'encryption_key' => ''`, guarda defensiva em `bin/setup.php` para não sobrescrever chaves se houver registros `enc:%` no banco, e auditoria em tempo de execução no `diagnose.php` e `system.php` (mantendo configurações e chaves de produção existentes intactas).
  - [x] **Helper `<picture>` Resiliente sem Armadilha 404 HTML5 e SEO Blindado (`core/ImageProcessor.php`, `core/Seo.php` — AUD-ARCH-01):** Implementação de `ImageProcessor::renderPicture()` com checagem tripla de existência (`hasAvifVariant()`) que só emite `<source type="image/avif">` quando o arquivo existir no disco, com fallback limpo para `<img src="...webp">`, além de blindagem de timestamps no `Seo.php` contra strings vazias.
  - [x] **Preload de Descrições Otimizado para Imagem Hero (`core/ImageProcessor.php`, `public/index.php` — AUD-PERF-04):** `preloadDescriptions()` estendido para pares `['url', 'id']` populando `$path|$id` e `$path|` com 100% de cache hit na hero de matérias.
  - [x] **Idempotência Atômica sem Rascunhos Órfãos e Baldes de Rate Limit Segregados (`core/Security.php`, `plugins/api-publisher/` — AUD-ARCH-04, AUD-SEC-05):** Baldes segregados para rate limit (`ratelimit_api_publisher_*.json`), tratamento de colisão `PDOException 23000` fora da transação com rollback limpo e retorno HTTP 200 `idempotent: true`, validação HTTP 422 para limites de tamanho, preview limpo sem DOCTYPE duplicado e remoção de CSS/JS inline redundantes no Redis.
  - [x] **Hardening Nginx, Manutenção CLI e Matriz CI Dual (`nginx/`, `bin/cleanup.php`, `.github/workflows/ci.yml` — AUD-SEC-04):** Mapa `$lp_skip_script`, upload `12M`, headers HSTS e no-store, ampliação de glob em `bin/cleanup.php` e inclusão das 4 novas suítes de testes no GitHub Actions. 568/568 asserções aprovadas com zero regressões e PHPStan Nível 8 limpo.

* **FASE CONCLUÍDA — Modernização Visual, Sidebar Lateral e Dinamismo do Painel Administrativo (`public/admin`):**
  - [x] **Design System Centralizado (`public/assets/admin/admin.css`, `public/assets/admin/admin.js`, `core/Icon.php`):** Tokens Light/Dark unificados, toasts flutuantes (`LPAdmin.toast`), modais de confirmação (`LPAdmin.confirm` via `data-confirm`), cópia rápida (`LPAdmin.copyText`), atalho `Ctrl+K` e expansão de ícones SVG inline em zero dependências externas.
  - [x] **Sidebar Lateral Colapsável e Responsiva (`core/AdminNav.php`, `public/admin/header.php`, `public/admin/footer.php`):** Navegação lateral fixa e colapsável (estado persistido em `localStorage`), drawer mobile, submenu expansível de plugins e topbar compacta.
  - [x] **Atualização Integral das Telas (`public/admin/*.php`):** Dark Mode e toggle de senha em `login.php` e `activate.php`; alternância de Destaque Home via `fetch()` em `dashboard.php` com fallback POST, botão de edição compacto em amarelo e ação de copiar URL completa via toast; barras proporcionais em `stats.php`; toolbar fixa (`position: relative`) com `.editor-canvas` fluido sem barra de rolagem interna em `editor.php` e `page-edit.php`; padronização visual de `pages.php`, `categories.php`, `revisions.php`, `media.php`, `system.php`, `plugins.php`, `users.php` e `profile.php`.
  - [x] **Produtividade Editorial e Operacional (`public/admin/`):** Abas rápidas de status (pills) e ações em massa transacionais (`Publicar`, `Rascunho`, `Alterar Categoria`, `Excluir`) em `dashboard.php`; purga manual de cache global e por URL em `system.php`; auto-save local via `localStorage` em `editor.php` e `page-edit.php`; contadores de SEO e prévia ao vivo do Google (SERP Preview com `$config['app']['canonical_origin']`) em `editor.php`. Suíte `bin/test.php` (311/311) e todas as suítes `bin/test-*.php` aprovadas.
  - [x] **Ferramentas Avançadas de SEO, Diagnóstico e Redação (`public/admin/`):** Gerenciador de redirecionamentos 301/302 (`redirects.php` + `AdminNav.php`); monitor da fila `cache_purge_jobs` e visualizador de `error.log` em `system.php`; Modo Foco, `Ctrl+S` e contador de palavras/tempo de leitura em `editor.php` e `page-edit.php`; filtros por período e exportação CSV em `stats.php`; filtro `Sem Alt Text` em `media.php`.
  - [x] **Auto-Save de Metadados no Modal de Mídia (`public/admin/api/media.php`, `editor.php`, `page-edit.php`):** Endpoint `POST` dedicado para persistência de `alt_text` e `caption` (preservando `ai_tags` e independente do plugin de IA, com CSRF, RBAC e invalidação de cache) e auto-save com debounce, `blur` e flush em `applyMediaSelection()` com indicador visual de status no modal de posts e páginas.

* **FASE CONCLUÍDA — Remediação da Auditoria de Segurança e Performance (`AUDITORIAS/20261125-gh-anti.md` — Fases 1 e 2):**
  - [x] **Endurecimento de `<iframe>` no `BlockCompiler` (`core/BlockCompiler.php` — SEC-01):** Remoção de `'allow'` arbitrário da whitelist de atributos, adição de `sandbox="allow-scripts allow-same-origin allow-presentation"` nos embeds normalizados do YouTube (`youtube-nocookie.com`) e descarte integral de `<iframe>` de origens não autorizadas.
  - [x] **Alinhamento Nginx de Produção e Hardening de Headers/Cache (`nginx/speedracing-tunnel.conf`, `nginx/lightpress.conf` — SEC-02 / SEC-04):** Alinhamento integral com a configuração de produção (`/etc/nginx/sites-available/speedracing`): `fastcgi_hide_header` para evitar duplicação de cabeçalhos, `absolute_redirect off`, `server_tokens off`, `Content-Security-Policy "default-src 'none'; sandbox;"` em `/uploads/` (e `/wp-content/uploads/`), CSP dedicada em `/admin/`, replicação completa de `add_header` nos blocos filhos e mapas `$lp_skip_query` / `$lp_skip_authorization` / `$lp_skip_path` para eliminar colisões de cache FastCGI.
  - [x] **Guarda *Fail-Fast* de `encryption_key` em Produção (`config.php`, `core/bootstrap.php`, `core/Settings.php`, `bin/setup.php` — SEC-03):** Definição do placeholder explícito `MUDAESSAINFORMACAOANTESDESUBIROSITE` em `config.php` (tratado como nulo por `Settings::getEncryptionKey()` e `bin/setup.php`), bloqueio HTTP 500 *fail-fast* em `bootstrap.php` quando em `production` sem chave válida (`>= 32` chars) e lançamento de `RuntimeException` em `Settings::encryptValue()`.
  - [x] **Cookie de Sessão `__Host-` e Rate Limit por Conta (`core/Security.php`, `public/admin/login.php` — SEC-05):** Aplicação automática do prefixo `__Host-` no nome do cookie de sessão em HTTPS (`Security::resolveSessionName()`) e adição de controle secundário por identificador de conta (`scope: 'login_acct'`) para mitigar *password spraying* distribuído.
  - [x] **Pin SHA256 e Expansão do PHPStan Nível 8 no CI (`.github/workflows/ci.yml`, `phpstan.neon`, `phpstan-baseline.neon` — SEC-06):** Fixação da versão `2.1.0` do `phpstan.phar` com checksum SHA256 validado (`a9293d0e...`) e expansão da análise estática nível 8 para cobrir também `public/` e `themes/`.
  - [x] **Cache de Listagens Paginadas e Redução de DDL no Runtime (`public/index.php`, `core/Settings.php`, `core/PostService.php` — PERF-01 / PERF-02 cache / PERF-03):** Cacheamento via `ObjectCache::remember(..., 300, ..., 'posts')` para totais de categoria, páginas `2..5` de Home/Blog/Categoria e páginas `1..5` de Tags (preservando o teto de paginação `100000`); guarda estática `$tableChecked` em `Settings::ensureTable()` e restrição de `ensureScheduledEnumSupported()` em `PostService::__construct()` ao contexto `PHP_SAPI === 'cli'`.
  - [x] **Suíte de Regressão Dedicada (`bin/test-audit-sec-perf.php`):** Nova suíte cobrindo `SEC-01`, `SEC-03` e `SEC-05` (8/8 aprovados) e validação integral das suítes existentes (`bin/test.php` 311/311, `test-sec02`, `test-revision-safety`, `test-perf06`, `test-perf03`, `test-query-indexes` e `diagnose.php`).
  - [x] **Blindagem de Datas em Prévias e Artigos (`templates/post.php`, `themes/portal-noticias/post.php`):** Adicionado fallback seguro (`strtotime(...) ?: time()`) no tratamento de exceções de `$formatPtFullDate` e nas matérias relacionadas, além de sanitização com *null-coalescing* no atributo `<time datetime="...">` para evitar `TypeError` em PHP 8.4+ ao renderizar prévias de rascunhos sem `published_at`.
  - [x] **Preservação de Quebras de Linha ao Colar no Editor Mobile (`public/admin/editor.php`):** Conversão de quebras simples (`\n`) de texto puro e HTML com `white-space: pre*` / `<br>` na raiz em parágrafos `<p>...</p>`, inserção resiliente via `insertHtmlAtCursor()` com fallback DOM para Chrome/Firefox no celular e normalização no `handleFormSubmit()` antes da sanitização no `BlockCompiler`.
  - [x] **Tema Corporativo `suainternet` e Plugin `contatos-newsletter` (`themes/suainternet/`, `plugins/contatos-newsletter/`, `bin/test-suainternet.php`):** Novo tema corporativo Dark Mode com 17 subpáginas customizadas roteadas de forma autônoma por `themes/suainternet/page.php`, semeador `install-pages.php`, ferramentas client-side WASM/ONNX com CSP pontual, tracker Android sem dependência WP, normalização de `/uploads/...`, plugin reutilizável para captura nas tabelas `contatos` e `newsletter` via `/api/leads/*` e suíte `bin/test-suainternet.php` (69/69 asserções aprovadas).
  - [x] **Banners de Parceiros na Barra Lateral (`themes/portal-noticias/`, `templates/`, `bin/test.php`):** Atualizado o link padrão do 1º banner (`https://suainternet.com/jornadas/`), adicionado o 2º banner editável via `theme.json` (`/uploads/2026/11/2026-livro-um-bloqueio-de-natal-fa87ec09.avif`, `578x925`, link Amazon com `target="_blank" rel="noopener noreferrer sponsored"`), centralização via `partials/partner-banners.php` em todas as páginas com barra lateral (preservando o espaço `300x250 • Anuncie Aqui` logo abaixo em `post.php`) e ampliação de `bin/test.php` para 318/318 testes aprovados.
  - [x] **Exclusão Inteligente de Mídias e Gerenciamento de Revisões Antigas (`public/admin/media.php`, `public/admin/dashboard.php`, `bin/test.php`):** Liberação da exclusão de mídias que existam apenas em revisões históricas substituídas/anteriores, mantendo o bloqueio apenas para publicações atuais, revisões ativas (`draft`/`pending_review` com `base_version >= p.version`), páginas, avatares e configurações, com alerta detalhado e clicável dos locais em uso; adição do filtro **Revisões Antigas** (`status=old_revisions`) nas abas rápidas (pills) e no `<select>` de Status de `dashboard.php`, com exclusão individual e em massa de `post_revisions` + `media_refs` (`WHERE revision_id ...`) sem alterar os posts originais; e ampliação de `bin/test.php` para 326/326 testes aprovados.
  - [x] **Retenção, Poda Automática e Limpeza Rápida de Revisões (`core/PostService.php`, `bin/cleanup.php`, `public/admin/dashboard.php`, `editor.php`, `revisions.php`):** Limite automático de até 5 revisões históricas por matéria (`PostService::enforceRevisionLimit()`) mantendo revisões ativas da versão atual, poda diária automática no cron (`bin/cleanup.php` via `PostService::pruneOldRevisions(30)`) para histórico com mais de 30 dias, botões de limpeza rápida em lote com contadores para administradores (**Excluir Substituídas**, **Mais de 30 dias** e **Limpar Histórico Aplicado/Antigo**) na aba **Revisões Antigas** de `dashboard.php`, e ampliação de `bin/test.php` para 331/331 testes aprovados.
  - [x] **Exclusão de Contas de Usuários com Reatribuição de Autoria (`public/admin/users.php`):** Administradores passaram a contar com o botão **Excluir** e modal de confirmação (`#delete-user-modal`) na listagem de usuários, impedindo a exclusão da própria conta logada e do único administrador ativo do sistema; quando o usuário possui conteúdos vinculados (`posts`, `post_revisions` ou `media`), a exclusão exige a seleção de um usuário ativo de destino para reatribuir atomicamente toda a autoria dentro de `Database::transaction()` antes da remoção, com invalidação de `ObjectCache::flushGroup('post_items')`.
  - [x] **Suporte Nativo à Web Agêntica (`core/MarkdownExporter.php`, `core/Router.php`, `public/index.php`, `public/admin/settings.php`, `nginx/`):** Manifesto `/llms.txt` (padrão `llmstxt.org`) cacheado em `ObjectCache` + Nginx FastCGI (`X-Accel-Expires: 300`) e rota `/{slug}.md` para artigos e páginas publicadas convertendo `content_html` via `DOMDocument` para Markdown limpo com frontmatter YAML seguro (`json_encode`), headers `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex, follow` e `Link: <canonical>; rel="canonical"`, `<link rel="alternate" type="text/markdown">` nos 4 temas, escape de ponto literal em `Router::addRoute()`, painel de configuração em `settings.php`, purga completa de cache (`PostService`, `dashboard.php`, `editor.php`, `categories.php`, `pages.php`, `page-edit.php`, `system.php`), `text/markdown` em `gzip_types` no Nginx e 15 novos testes em `bin/test.php` (346/346 aprovados). Validação em produção no **PageSpeed Insights**: **100** Performance, **100** Accessibility, **100** Best Practices, **100** SEO e **3/3** Agentic Browsing.
  - [x] **SEO Avançado para Google Discover, Search, AI Overviews & E-E-A-T (`core/Seo.php`, `core/BlockCompiler.php`, `core/ImageProcessor.php`, `core/PostService.php`, `core/Schema.php`, `public/index.php`, `public/admin/`, `plugins/ai-copilot/`):** Schema.org `@graph` unificado (`WebSite`, `Organization`, `BreadcrumbList`, `NewsArticle` com `about`/`mentions`/`isAccessibleForFree`, `FAQPage` condicional via `<details class="lp-faq-item">`, `VideoObject` automático para YouTube e `ProfilePage`/`Person`), recortes WebP `16:9`/`4:3`/`1:1` sem *upscaling* + alerta `< 1200px` no editor, páginas públicas de autor `/autor/{username}/`, controle editorial de `dateModified` (`is_significant_update`) com paridade visual, títulos duplos (`discover_title` vs `seo_title`), bloco "Em Resumo" (`key_takeaways` + `## Em Resumo` no `/{slug}.md`), gerador de 3 FAQs com IA no `ai-copilot` e suíte `bin/test-discover-seo.php`.
  - [x] **Paridade SEO/Discover em Páginas, Core Web Vitals, E-E-A-T e Semântica em Todos os Temas (`core/Schema.php`, `core/Seo.php`, `public/admin/page-edit.php`, `public/index.php`, `themes/suainternet/`, `themes/empresa/`, `themes/portal-noticias/`, `templates/`):** Colunas `focus_keyword` e `discover_title` em `pages` (`ensurePagesSeoSchema()`), paridade completa de SEO Nativo/SERP Preview/alerta `< 1200px` em `page-edit.php`, cobertura integral de `$seoContext` (`home`, `blog`, `category`, `tag`, `page`, `search`/`404` `noindex, follow` sem `canonical`), remoção de `<meta name="description">` duplicada e suporte a `$extraHeadHtml` nos 4 cabeçalhos, `BreadcrumbList` de 4 níveis em temas `corporate` alinhado ao HTML, Author Box E-E-A-T completo em `empresa/post.php`, carregamento assíncrono CSP-safe de `Material Symbols Outlined` + preload de Hero + opção `show_recent_posts` + JSON-LD no `<head>` e `renderPicture()` nas páginas customizadas de `suainternet`, cards responsivos (`getResponsiveCardData()` / `renderPicture()` / `width` e `height`) e datas ISO-8601 em todos os temas, com `bin/test-discover-seo.php` (27/27), `bin/test-render-picture-seo.php` (9/9), `bin/test-suainternet.php` (69/69) e `bin/test.php` (346/346) aprovados.
  - [x] **Links Internos Abrindo na Mesma Guia nos Editores e `BlockCompiler` (`public/admin/editor.php`, `public/admin/page-edit.php`, `core/BlockCompiler.php`, `bin/test-ai-copilot.php`):** Adicionada detecção de URLs internas (`isInternalUrl()` para caminhos relativos `/...` sem `//...`, âncoras `#...` e mesma `origin`) em `cleanWordOrDocsHtml()` de `editor.php` e `page-edit.php` (e em `handleFormSubmit()` de ambos os editores no modo visual), removendo `target` e `noopener`/`noreferrer` de links internos (inseridos via **Linkagem Interna IA** ou manualmente) para abertura na mesma guia, preservando `target="_blank" rel="noopener noreferrer"` para links externos e para o preview (`↗`) do modal de sugestões; ajustado `BlockCompiler::sanitizeHtml()` para não injetar `rel="noopener noreferrer"` em links internos relativos sem `target="_blank"` (mantendo integralmente SEC-08 para `target="_blank"` e links externos), com `bin/test-ai-copilot.php` ampliado para 30/30 asserções aprovadas.
  - [x] **Alternador de Tema Claro/Escuro Visível e Configurável no `portal-noticias` (`themes/portal-noticias/`, `public/assets/themes/portal-noticias/`, `src/input.css`):** Movido o botão `#btnThemeToggle` para a barra preta superior (*Top Strip*) à direita de *Canal WhatsApp* e *Social* em formato *pill* de alto contraste (`Claro` / `Escuro`), adicionado botão secundário sincronizado no rodapé (`footer.php`), expostas as opções `default_color_mode` (`dark` padrão, `light`, `system`) e `show_theme_toggle` em `theme.json`, corrigido overflow horizontal do menu em viewports `1280px`–`1440px` (`.no-scrollbar` + `min-w-0 flex-1` + `shrink-0`), movido `app.js` para o `<head>` (CSP-safe), blindado acesso a `localStorage` com `try/catch` em `theme-init.js`/`app.js`, corrigidos `404.php`/`500.php` para modo claro/escuro e recompilado o bundle Tailwind (`npm run build:css`), com `bin/test.php` **346/346** aprovados.
  - [x] **Crédito `Powered by Light Press - SuaInternet.COM` no Rodapé do `portal-noticias` (`themes/portal-noticias/footer.php`):** Agrupado o aviso de direitos autorais à esquerda da barra inferior do rodapé com o link externo `Powered by Light Press - SuaInternet.COM` apontando para `https://suainternet.com` com abertura em nova janela (`target="_blank" rel="noopener noreferrer"`), validado via `php -l`, renderização CLI e `bin/test.php` (**346/346** aprovados).
  - [x] **Página de Produto `/lightpress/` e Pontos de Entrada no Tema `suainternet` (`themes/suainternet/`, `public/assets/themes/suainternet/`, `bin/test-suainternet.php`):** Criada a landing page comercial e técnica `pages/page-lightpress.php` com posicionamento híbrido (*Open Source + Enterprise*), JSON-LD `@graph` (`SoftwareApplication`, `Service`, `BreadcrumbList` e `FAQPage`), comparador interativo de telemetria (`LightPress CMS` vs `CMS Legado + Plugins`) e simulador de escala de acervo (`5.000` a `200.000` publicações) em `assets/js/tools-lightpress.js` (100% compatível com CSP estrita), vitrine dos 6 pilares de engenharia, 7 plugins oficiais, pipeline `migrate-wp.php`, FAQ e formulário de captura B2B (`#implantacao` via `POST /api/leads/contact`); registrada a rota em `page.php` e a semeadura idempotente em `install-pages.php`; integrados pontos de entrada em `header.php` e `footer.php` (badge `CMS`), seção vitrine em `home.php`, card em `page-servicos.php` e case em `page-portfolio.php` com arte vetorial `assets/img/lightpress-case.svg`; e ampliada `bin/test-suainternet.php` para **76/76** asserções aprovadas (`bin/test.php` **346/346** aprovados).
  - [x] **Hierarquia Semântica de Cabeçalhos (`heading-order`) no `BlockCompiler` e em Todos os Temas (`core/BlockCompiler.php`, `themes/`, `templates/`, `bin/test.php`):** Implementada normalização automática de ordem sequencial de cabeçalhos (`h2 -> h3 -> h4`) em `BlockCompiler::sanitizeHtml()` e `BlockCompiler::compile()` (`normalizeHeadingHierarchyDom()` e `computeNormalizedHeadingLevels()`) para novas publicações e edições — promovendo em bloco cabeçalhos iniciais anteriores ao primeiro `<h2>`, corrigindo saltos locais `h2 -> h4` para `h2 -> h3` e preservando integralmente blocos `<details class="lp-faq-item">` de FAQ sem alterar matérias antigas não editadas no banco; corrigidos também todos os saltos estruturais de `<h*>` em `themes/portal-noticias/`, `templates/`, `themes/empresa/` (`footer.php`, `page.php`) e `themes/suainternet/` (`blog.php`, `pages/page-contato.php`, `pages/page-jornadas.php`), com 5 novos testes em `bin/test.php` (**351/351** aprovados) e validação em `test-api-publisher.php` (**12/12**), `test-discover-seo.php` (**27/27**), `test-suainternet.php` (**76/76**) e `test-revision-safety.php` (**9/9**).
  - [x] **Auto-Sincronização de Assets de Temas (*Self-Healing*), Acessibilidade WCAG 2.1 AA e Instagram no Tema `suainternet` (`core/ThemeManager.php`, `core/Icon.php`, `themes/suainternet/`, `public/assets/themes/suainternet/`, `bin/test-suainternet.php`):** Implementada auto-cura atômica sob demanda em `ThemeManager::asset()` (sincronizando arquivos novos ou atualizados de `themes/{slug}/assets/` para `public/assets/themes/{slug}/` via `.tmp` + `rename()` sem depender de `is_writable()` em ACLs e bloqueando `..`), além de sincronização de assets e purga ampliada em `themes/suainternet/install-pages.php`; padronizado contraste WCAG 2.1 AA nos botões e badges esmeralda (`bg-emerald-700` `#047857` / `hover:bg-emerald-800` `#065f46`) e no botão flutuante `.btn-download-floating` (`#c40000` / `:hover` `#990000`); adicionados abertura de submenus por teclado (`group-focus-within:*`), anéis `focus-visible:ring-2`, `aria-expanded` dinâmico e fechamento por `Escape` com retorno de foco no menu mobile (`header.php`, `suainternet.js`, `custom.css`), além de `aria-current="page"`, `.sr-only` em selo verificado e `aria-label`/contraste de placeholder na newsletter de `post.php`; incluído botão do Instagram no rodapé (`footer.php`), opção `social_instagram_url` em `theme.json` e ícone vetorial `'instagram'` em `core/Icon.php`; e ampliada `bin/test-suainternet.php` para **82/82** asserções aprovadas (`bin/test.php` **351/351** aprovados).
  - [x] **Otimizações de Navegação, Responsividade, Imagens, SEO, Cache de Sitemaps e Hardening CSP (`themes/portal-noticias/`, `core/ImageProcessor.php`, `core/Seo.php`, `core/Icon.php`, `public/index.php`, `nginx/`):** Ordenadas as categorias do cabeçalho por volume de notícias publicadas (`COUNT(p.id) DESC`) com limite de **10 itens** na barra desktop + menu suspenso **"Mais"** e gaveta mobile/tablet (`< 1280px`) controlada via `app.js` (CSP-safe); ampliado o campo de busca desktop (`w-48 focus:w-60`); removido o link público `Acessar Painel` (`/admin/login.php`) do cabeçalho; organizados os banners verticais de parceiros em grid responsivo (`sm:grid-cols-2 lg:grid-cols-1`) com `max-w-[360px]` abaixo de `1024px`; separados `<source type="image/avif">` e `<source type="image/webp">` em `ImageProcessor::renderPicture()` e unificado formato homogêneo em `getResponsiveCardData()`; removidas as meta tags descontinuadas `nositelinkssearchbox` e `keywords` e aplicado `noindex, follow` em paginação profunda (`page > 10`) em `core/Seo.php`; elevado o cache FastCGI/Cloudflare de sitemaps (`X-Accel-Expires: 3600` e `Cache-Control: public, max-age=300, s-maxage=3600`); adicionadas as diretivas `object-src 'none'; base-uri 'self';` na CSP pública e administrativa; e recompilado o bundle Tailwind CSS (`npm run build:css`).
  - [x] **Página Consolidada `/sobre-e-editorial/`, JSON-LD `Organization`/`AboutPage` Unificado e SVGs Inline no Tema `suainternet` (`themes/suainternet/`):** Criado o template `pages/page-sobre-e-editorial.php` (história institucional, card de expediente de Carlos Araújo, critérios de apuração em fontes primárias e política de correções com âncoras `id="expediente"`, `id="linha-editorial"` e `id="correcoes"` e link limpo `/contato/`), registrado em `page.php` e `install-pages.php` com link **"Sobre e Linha Editorial"** no `footer.php`; enriquecido o nó `#organization` em `header.php` (`founder`, `publishingPrinciples`, `correctionsPolicy`, `logo` `ImageObject` 300×300 e `sameAs`) com substituição direta de `WebPage` por `AboutPage` (`#aboutpage` + `BreadcrumbList` `#breadcrumb`) em um único `@graph` JSON-LD; e substituídos os 4 ícones da página por SVGs inline leves com `$disableMaterialSymbols = true`, eliminando a requisição externa de `Material+Symbols+Outlined` no `<head>`.
  - [x] **WebSub (PubSubHubbub) Nativo no Core para Google Discover e Google Notícias (`core/WebSubService.php`, `core/bootstrap.php`, `public/index.php`, `public/admin/settings.php`, `bin/test-websub.php`, `bin/test-feeds-news.php`):** Implementado serviço nativo W3C WebSub habilitado por padrão (`websub_enabled = '1'`, Hub `https://pubsubhubbub.appspot.com/`), conectado ao hook `post_published` pós-commit e pós-purga (ObjectCache, Nginx FastCGI e Cloudflare), enfileirando e deduplicando `/feed.xml` e `/categoria/{slug}/feed.xml` para disparo não-bloqueante no `shutdown` via `fastcgi_finish_request()` e `SafeHttpClient::request()` (`PROFILE_STRICT_PUBLIC`, timeout 3s); adicionados cabeçalho HTTP `Link` (`rel="hub"` e `rel="self"`) e `<atom:link rel="hub">` nos feeds RSS em `public/index.php`; adicionado card de configuração, status (`websub-status.json`) e teste manual em `public/admin/settings.php`; e validadas as suítes `bin/test-websub.php` (**16/16**) e `bin/test-feeds-news.php` (**41/41**), integradas ao CI (`.github/workflows/ci.yml`).
  - [x] **Agentic Browsing: Manifesto ARD (`/.well-known/ard.json`) e WebMCP Declarativo/Imperativo em Todos os Temas (`core/AgentDiscovery.php`, `public/assets/js/webmcp.js`, `public/index.php`, `public/admin/settings.php`, `public/robots.txt`, `nginx/`, `templates/`, `themes/`, `bin/test-agentic-browsing.php`):** Implementado `AgentDiscovery` gerando `/.well-known/ard.json` conforme ARD v0.91+ (`@context`, `urn:air:<host>:...`, `type`, `url`, `capabilities`, `representativeQueries`), emitido `<link rel="ard">` e `<script src="/assets/js/webmcp.js" defer>` nos 4 cabeçalhos de tema, adicionado `Agentmap:` em `public/robots.txt` e liberado `location ^~ /.well-known/` no Nginx antes de `location ~ /\.`; implementadas ferramentas imperativas CSP-safe via `document.modelContext`/`navigator.modelContext` (`search_site_articles`, `get_article_markdown`, `generate_secure_password` e `improve_prompt`); anotados todos os formulários públicos (`search_articles` com `toolautosubmit`, `subscribe_newsletter` / `subscribe_newsletter_sidebar` e os 5 formulários B2B de `suainternet`) removendo honeypots (`website`) e campos ocultos de dentro dos schemas `<form>`, eliminando colisões de `toolname` (busca mobile via JS) e suportando `e.agentInvoked` / `e.respondWith()` em `suainternet.js`; adicionados controles e purga em `public/admin/settings.php`; e validadas as suítes `bin/test-agentic-browsing.php` (**20/20**), `bin/test.php` (**351/351**) e `bin/test-plugins.php` (**20/20**), com integração no CI (`.github/workflows/ci.yml`).
  - [x] **Correção de Análise Estática (PHPStan Nível 8) e Atualização do Workflow CI (`core/`, `plugins/`, `public/`, `themes/`, `bin/test-perf07-arch05.php`, `phpstan-baseline.neon`, `.github/workflows/ci.yml`):** Resolvidos todos os apontamentos de PHPStan Nível 8 em `core/` (`AgentDiscovery`, `BlockCompiler`, `ImageProcessor`, `MarkdownExporter`, `PostService`, `Schema`, `Seo`, `WebSubService`), `plugins/` (`indexnow`, `api-publisher`, `redis-cache-pro`, `webhook-sender`), `public/admin/` (`dashboard.php`, `editor.php`, `media.php`, `page-edit.php`, `settings.php`, `system.php`), `public/index.php` e temas (`portal-noticias/header.php`, `suainternet/header.php`); limpas todas as entradas obsoletas em `phpstan-baseline.neon` (inclusive `empresa/post.php` e `portal-noticias/post.php`, mantendo contagens alinhadas em `dashboard.php`); atualizadas as 6 asserções de `published_at` em `bin/test-perf07-arch05.php` (**29/29**) para o padrão `!empty(...)` de `themes/empresa/`; e atualizado `actions/checkout@v4` para `actions/checkout@v6` (Node.js 24) em `.github/workflows/ci.yml`, com aprovação em todas as suítes do CI (`bin/test.php` **351/351**, `bin/test-plugins.php` **20/20**, `bin/test-render-picture-seo.php` **11/11**, `bin/test-agentic-browsing.php` **20/20**, `bin/test-query-indexes.php` **18/18**, `bin/test-sec02-settings-encryption.php` **22/22**, `bin/test-google-indexing.php` **45/45**, `bin/test-passo6-api-preview.php` **14/14**, `bin/test-websub.php`, `bin/test-indexnow.php`, `bin/test-backup-restore.php`, `test-api-publisher.php` **12/12**, `test-api-e2e.php` **5/5** e `test-redis-cache-pro.php` **21/21**).
  - [x] **Auditoria de Feeds RSS, WebSub e Tabelas Markdown GFM (`core/Router.php`, `public/index.php`, `core/PostService.php`, `public/admin/dashboard.php`, `plugins/api-publisher/src/MarkdownParser.php`, `bin/test-feeds-news.php`):** Redirecionamentos `301` diretos de `/feed`, `/feed/` → `/feed.xml` e `/categoria/{slug}/feed{,/}` → `/categoria/{slug}/feed.xml`; headers de frescor (`Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified`, `ETag` e `304 Not Modified`) em `/feed.xml`; `<lastBuildDate>` no `<channel>` com `p.updated_at`; metadados reais de mídia (`length` via `filesize()` e `width`/`height` via `getimagesize()`); conversão de URLs relativas (`href`, `src`, `srcset`) em absolutas dentro de `<content:encoded>`; logs `[WebSub Warning]` mantendo o ping em caso de falha de purga em `PostService` e no *bulk publish*; e suporte a tabelas Markdown GFM (`parseTableBlock()`) no `api-publisher`. Validados `bin/test-feeds-news.php` (**48/48**), `bin/test-websub.php`, `bin/test-after-commit.php` e `bin/test-cache-purge-results.php`.
  - [x] **Ajustes Finos de `/sitemap-news.xml` e Autodiscovery RSS (`public/index.php`, `templates/header.php`, `themes/portal-noticias/header.php`, `themes/empresa/header.php`, `themes/suainternet/header.php`):** Aplicados `Cache-Control: no-cache, must-revalidate, max-age=0`, `Last-Modified`, `ETag` e resposta `304 Not Modified` em `/sitemap-news.xml` (com `updated_at` na query) e atualizados os links `<link rel="alternate" type="application/rss+xml">` para URLs absolutas com `canonical_origin` em todos os cabeçalhos. Validados em `bin/test-feeds-news.php` (**48/48**) e ao vivo em `https://www.speedracing.com.br/`.
  - [x] **Auditoria SEO Técnico, Core Web Vitals, GEO e CRO — Fase 1 (`core/Seo.php`, `nginx/lightpress.conf`, `themes/suainternet/`):** Alterado o Schema de artigos em temas `corporate` para `TechArticle` (mantendo `NewsArticle` em temas noticiosos); eliminado o *forced reflow* na inicialização de `suainternet.js` via `requestAnimationFrame` + cache de estado; tornado assíncrono o carregamento de `Material Symbols Outlined` e enriquecido o nó `Organization` (`description`, `areaServed`, `knowsAbout`, `contactPoint` e GitHub em `sameAs`) em `header.php`; ajustados `sizes` responsivos (`387x218`) e `aria-label` descritivos em `home.php`; convertidos links `/tag/` em badges `<span>` e adicionado CTA contextual pós-artigo em `post.php`; unificado o JSON-LD `@graph` (`WebApplication` + `BreadcrumbList` + `FAQPage`) com seção FAQ e micro-CTA pós-resultado em `page-melhorador-de-prompts.php`; atualizadas metas Quick Win em `install-pages.php`; e adicionadas regras `301` de consolidação WebP e normalização de *trailing slash* em `nginx/lightpress.conf`.
  - [x] **Unificação de Schema.org `@graph` e CORS no Manifesto ARD — Fase 2 (`public/index.php`, `themes/suainternet/pages/`):** Adicionado `Service` + `OfferCatalog` (8 serviços vinculados a `#organization`) em `page-servicos.php`; migradas todas as demais páginas comerciais e ferramentas (`otimizacao-core-web-vitals`, `lightpress` com `codeRepository`, `criacao-de-sites-para-advogados`, `criacao-de-sites-para-medicos`, `modernizacao-de-legado-com-ia`, `conversor-jpg-webp`, `upscaler-imagem` e `gerador-de-senhas-seguras`) para um único `@graph` JSON-LD via `$siExtraGraphNodes` (eliminando blocos duplicados em `$extraHeadHtml`); e adicionado `Access-Control-Allow-Origin: *` na rota `/.well-known/ard.json` em `public/index.php` para validação limpa no Agentic Browsing.
  - [x] **Refatoração CRO da Home, E-E-A-T no Rodapé e Schema de Portfólio — Fase 3 (`core/Icon.php`, `themes/suainternet/`):** Atualizados defaults de Hero e métricas verificáveis (`100/100`, `0.74 ms`, `48.8k+`) em `theme.json` e `home.php` com CTA primário para `/otimizacao-core-web-vitals/#diagnostico` e nova seção **Resultados Verificáveis em Produção**; adicionado Schema unificado `CollectionPage` + `ItemList` + `BreadcrumbList` e links acessíveis em `page-portfolio.php`; adicionado ícone `'github'` em `core/Icon.php`, opção `social_github_url` e botão oficial do GitHub com linha de posicionamento nacional em `footer.php`. Validados `php -l`, JSON de `theme.json` e `bin/test-agentic-browsing.php` (**20/20**).
  - [x] **Eliminação de Links `/tag/` e Deduplicação de Relacionados no `portal-noticias` (`public/index.php`, `themes/portal-noticias/`, `templates/`):** Convertidas tags de artigos em badges `<span>` não-clicáveis e migrados os chips **"Em Alta"** do cabeçalho de `/tag/` para `/busca/?q=...` (`rel="nofollow"`), zerando links internos para páginas `/tag/` (`noindex`); ampliada a query cacheada `$relatedPosts` para `LIMIT 7` de modo que **"Continue Lendo"** (3 itens) e **"Notícias Relacionadas"** na sidebar (4 itens) exibam 7 matérias 100% distintas da mesma categoria. Validados `php -l` e `bin/test-agentic-browsing.php` (**20/20**).
  - [x] **Auditoria SEO Técnico, Roteamento, Schema.org, GEO e CRO (`core/Router.php`, `core/Seo.php`, `public/index.php`, `public/robots.txt`, `nginx/speedracing-tunnel.conf`, `themes/portal-noticias/`):** Adicionados redirects `301` para `/{slug}/embed/` e `/{slug}/feed/` → `/{slug}/` (Router e Nginx), `410 Gone` para rotas pré-WordPress (`/phpframe/`, `/albumdefotos/`) e consulta à tabela `redirects` antes do `404` em `/{slug}/`; corrigidos `og:image:secure_url`, `noindex, follow` em paginação `>= 2`, `robots.txt` (`Disallow: /busca/` e remoção do alerta da linha 99 `Agentmap:`) e exclusão de `/blog/` do `sitemap-main.xml` em temas `news`; enriquecido JSON-LD (`NewsMediaOrganization` com `foundingDate`/`correctionsPolicy`, `NewsArticle` com `wordCount`/`keywords` sem `/tag/` noindex em `mentions`, e `CollectionPage` em categorias); corrigidos selo dinâmico de categoria, ano real da temporada e `<h1>` estável na Home; promovido SimRacing no menu principal, enxugado header fixo mobile (`pt-24 md:pt-44`), removidos banner off-topic e placeholder vazio da sidebar, adicionado bloco in-article de retenção (WhatsApp + Instagram + Continue Lendo) e recompilado o bundle Tailwind (`npm run build:css`). Validados `php -l` e 12/12 asserções de `Router`/`Seo`.
  - [x] **Sitemap XML Curado Configurável e Auditoria CLI do Acervo (`public/index.php`, `public/admin/settings.php`, `bin/audit-archive-prune.php`):** Adicionada a opção `sitemap_max_age_months` (`0`/`12`/`24`/`36`/`60` meses) em `/admin/settings.php` filtrando `/sitemap.xml` e `/sitemap-posts-{part}.xml` por `published_at >= cutoff OR updated_at >= cutoff` (com chaves de cache segregadas e purge automático ao salvar), além do script CLI somente-leitura `bin/audit-archive-prune.php` para diagnóstico por ano, simulação de janela de sitemap e exportação CSV em streaming (`--export-csv=`).
  - [x] **Preservação de `rel="sponsored"` e `rel="ugc"` na Sanitização dos Editores e `BlockCompiler` (`core/BlockCompiler.php`, `public/admin/editor.php`, `public/admin/page-edit.php`, `bin/test.php`):** Expandida a whitelist de `rel` em `BlockCompiler::cleanDomNode()` para incluir `sponsored` e `ugc` além de `noopener`, `noreferrer` e `nofollow` (com normalização de espaços e deduplicação), e atualizadas `cleanWordOrDocsHtml()` (`editor.php`) e `normalizeLinkNode()` (`page-edit.php`) para preservar `nofollow`, `sponsored` e `ugc` em links externos e internos ao colar ou salvar no modo Visual, mantendo `target="_blank" rel="noopener noreferrer ..."` em links externos. Validados `php -l`, `bin/test.php` (17/17 asserções `SEC-08`), `bin/test-affiliates.php` (**20/20**) e `bin/test-ai-copilot.php` (**30/30**).

---

## 11. Metas Mensuráveis e Critérios de Aceitação

### 11.1. Ambiente e Protocolo de Referência

Referência inicial: servidor Linux com 2 vCPU, 4 GiB de RAM e SSD, executando Nginx, PHP-FPM e banco no mesmo host. Registrar modelo/limites de CPU, armazenamento, versões exatas, configuração de processos, OPcache e JIT, índices e tamanho dos dados. OPcache é obrigatório no benchmark; JIT só é habilitado se medições demonstrarem benefício. O gerador de carga fica em outra máquina na mesma rede e registra latência de rede.

Usar pelo menos 50.000 artigos com distribuição documentada de autores, categorias, tamanho dos blocos e mídia. Executar cenários separados de cache aquecido, cache vazio, bypass e upload, com aquecimento e depois 10 minutos de medição. Registrar taxa oferecida e efetivamente concluída, concorrência, p50/p95/p99, erros, CPU, memória e consultas. Não apresentar capacidade de cache HIT como capacidade do PHP ou do banco.

As metas abaixo são **objetivos iniciais de aceitação, ainda não medidos**. Ajustes exigem relatório e revisão explícita deste documento; não devem ser tratados como garantias universais de hardware ou tráfego.

### 11.2. Orçamentos Iniciais

| Área | Objetivo / verificação |
| :--- | :--- |
| Cache HIT | p95 de TTFB até 50 ms em 200 req/s, com até 50 conexões simultâneas no ambiente de referência |
| HTML sem cache | p95 de TTFB até 250 ms em 10 req/s, com até 10 conexões simultâneas; medir artigo, home e categoria separadamente |
| Erros sob carga prevista | Menos de 0,1% de respostas 5xx ou timeouts; registrar 429 separadamente e não usá-los para ocultar falta de capacidade |
| Memória PHP comum | Pico de alocação PHP até 64 MiB por requisição, excluindo conversão de imagens; registrar também RSS dos processos |
| Editor | Soma de todos os arquivos JS necessários até 50 KiB gzip, inclusive bibliotecas e módulos carregados depois; informar tamanho sem compressão também |
| Consultas | Medir duração e plano com `EXPLAIN` para artigo, listagens e contador; listar índices usados e investigar leituras desproporcionais ao resultado |
| Mídia | Não exceder os limites de processo/concorrência da seção 4.4; registrar tempo e pico de memória para entradas pequenas, próximas do limite e inválidas, com/sem AVIF |
| Propagação | Primeira purga tentada após commit na mesma operação; conclusão só após protocolo da seção 7.2; medir p95 do intervalo commit → verificação final e registrar separadamente retentativas |
| Páginas secundárias | Defasagem máxima ordinária de 5 minutos, com tratamento específico para retirada urgente |

Para páginas no navegador, registrar LCP e demais métricas com dispositivo, rede, cache de navegador e tamanho das imagens definidos. O contador e a imagem principal devem ser avaliados nesse cenário, além dos testes de backend.

### 11.3. Verificações Funcionais e de Segurança

* **Editorial:** Rascunho é o padrão; publicar requer perfil autorizado; revisão pendente não aparece ao público nem muda data/HTML públicos; aplicar revisão é transacional; conflito de versão retorna 409 sem perda silenciosa.
* **Autorização:** Autor não lê prévia nem edita artigo de outro autor; não promove perfil, muda autoria ou publica por chamada direta; sessões bloqueadas/rebaixadas perdem acesso na próxima requisição.
* **CSRF e contador:** Mutações administrativas sem token são rejeitadas; contador funciona sem sessão apenas com origem permitida; ausência de evidências de origem e origem hostil não incrementam. Deduplicação concorrente produz exatamente um incremento na janela por IP/artigo.
* **Mídia:** Testar AVIF sem decoder, encoder ausente/falho, arquivo vazio apesar de retorno positivo, corrupção, dimensões excessivas, timeout e falha de disco. Nunca referenciar variante ausente nem anunciar sucesso sem WebP completo.
* **Cache:** Cumprir a seção 7.4 e verificar TTLs efetivos no servidor; nenhuma prévia ou sessão pode vazar para visitantes anônimos.
* **Migração:** Reexecução não duplica nem zera estatísticas; pendências ficam privadas; JSON/HTML e mídia são consistentes; datas e autores são conciliados; redirecionamentos preservam links e não criam ciclos.
* **Recuperação:** Validar restauração de backup e retomada de jobs/checkpoints após interrupção. Limpeza periódica não remove mídia referenciada nem trabalhos pendentes.

---

## 12. Referências Técnicas

* [MySQL: inicialização e atualização automática de datas](https://dev.mysql.com/doc/refman/8.0/en/timestamp-initialization.html).
* [Nginx: FastCGI cache, chave, bypass, armazenamento e locking](https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html).
* [OWASP: autorização e validação por requisição](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).
* [OWASP: CSRF, Fetch Metadata e validação de origem](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html).
* [OWASP: validação e limites de uploads](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html).
* [PHP: capacidades do GD](https://www.php.net/manual/en/function.gd-info.php), [leitura AVIF](https://www.php.net/manual/en/function.imagecreatefromavif.php) e [geração AVIF e ressalva sobre retorno](https://www.php.net/manual/en/function.imageavif.php).
* [WordPress: parser oficial de blocos](https://developer.wordpress.org/reference/functions/parse_blocks/).
