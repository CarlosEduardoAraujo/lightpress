/**
 * LightPress - Registro Imperativo WebMCP (CSP-safe)
 *
 * Expõe ferramentas estruturadas para agentes de IA no navegador via
 * document.modelContext (Chrome 150+) com fallback para navigator.modelContext.
 */
(function () {
    'use strict';

    function getModelContext() {
        if (typeof document !== 'undefined' && document.modelContext && typeof document.modelContext.registerTool === 'function') {
            return document.modelContext;
        }
        if (typeof navigator !== 'undefined' && navigator.modelContext && typeof navigator.modelContext.registerTool === 'function') {
            return navigator.modelContext;
        }
        return null;
    }

    function textResponse(payload) {
        return {
            content: [
                {
                    type: 'text',
                    text: typeof payload === 'string' ? payload : JSON.stringify(payload)
                }
            ]
        };
    }

    function safeRegister(mc, toolDef) {
        try {
            var res = mc.registerTool(toolDef);
            if (res && typeof res.catch === 'function') {
                res.catch(function () {});
            }
        } catch (err) {
            // Ignora conflito caso o navegador já tenha registrado a ferramenta nesta navegação
        }
    }

    function initWebMcp() {
        var mc = getModelContext();
        if (!mc) {
            return;
        }

        // 1. Ferramenta Global: Busca estruturada de artigos via /api/search.php
        safeRegister(mc, {
            name: 'search_site_articles',
            description: 'Pesquisa artigos publicados no site por palavra-chave e retorna título, resumo, categoria, data e URL canônica.',
            inputSchema: {
                type: 'object',
                properties: {
                    q: {
                        type: 'string',
                        minLength: 2,
                        maxLength: 120,
                        description: 'Termo ou palavra-chave para pesquisar artigos publicados.'
                    },
                    limit: {
                        type: 'integer',
                        minimum: 1,
                        maximum: 10,
                        description: 'Número máximo de resultados desejados (1 a 10; padrão 5).'
                    }
                },
                required: ['q'],
                additionalProperties: false
            },
            annotations: {
                readOnlyHint: true
            },
            execute: function (input, context) {
                var query = input && typeof input.q === 'string' ? input.q.trim() : '';
                if (query.length < 2) {
                    return Promise.resolve(textResponse({ ok: false, error: 'Informe ao menos 2 caracteres no parâmetro q.' }));
                }
                var limit = input && typeof input.limit === 'number' ? Math.max(1, Math.min(10, Math.floor(input.limit))) : 5;
                var url = '/api/search.php?q=' + encodeURIComponent(query) + '&limit=' + encodeURIComponent(String(limit));
                var fetchOpts = { headers: { 'Accept': 'application/json' } };
                if (context && context.signal) {
                    fetchOpts.signal = context.signal;
                }
                return fetch(url, fetchOpts)
                    .then(function (resp) { return resp.json(); })
                    .then(function (data) { return textResponse(data); })
                    .catch(function (err) {
                        return textResponse({ ok: false, error: err && err.message ? err.message : 'Falha ao consultar busca.' });
                    });
            }
        });

        // 2. Ferramenta Condicional: Leitura em Markdown limpo de artigo/página
        var mdAlternate = document.querySelector('link[rel="alternate"][type="text/markdown"]');
        if (mdAlternate) {
            safeRegister(mc, {
                name: 'get_article_markdown',
                description: 'Obtém o conteúdo completo do artigo ou página atual (ou de um slug específico) em formato Markdown limpo.',
                inputSchema: {
                    type: 'object',
                    properties: {
                        slug: {
                            type: 'string',
                            pattern: '^[a-z0-9-]+$',
                            description: 'Slug opcional do artigo ou página (ex.: meu-artigo). Se omitido, lê o conteúdo da página atual.'
                        }
                    },
                    additionalProperties: false
                },
                annotations: {
                    readOnlyHint: true
                },
                execute: function (input, context) {
                    var targetHref = mdAlternate.getAttribute('href') || '';
                    if (input && typeof input.slug === 'string' && input.slug.trim() !== '') {
                        var cleanSlug = input.slug.trim().toLowerCase();
                        if (!/^[a-z0-9-]+$/.test(cleanSlug)) {
                            return Promise.resolve(textResponse({ ok: false, error: 'Slug inválido. Use apenas letras minúsculas, números e hífen.' }));
                        }
                        targetHref = '/' + cleanSlug + '.md';
                    }
                    if (!targetHref) {
                        return Promise.resolve(textResponse({ ok: false, error: 'Versão Markdown não disponível.' }));
                    }
                    var fetchOpts = { headers: { 'Accept': 'text/markdown, text/plain' } };
                    if (context && context.signal) {
                        fetchOpts.signal = context.signal;
                    }
                    return fetch(targetHref, fetchOpts)
                        .then(function (resp) {
                            if (!resp.ok) {
                                throw new Error('Conteúdo Markdown não encontrado (HTTP ' + resp.status + ').');
                            }
                            return resp.text();
                        })
                        .then(function (md) { return textResponse(md); })
                        .catch(function (err) {
                            return textResponse({ ok: false, error: err && err.message ? err.message : 'Falha ao carregar Markdown.' });
                        });
                }
            });
        }

        // 3. Ferramenta da Página /gerador-de-senhas-seguras/
        var lengthInput = document.getElementById('length');
        var btnGeneratePwd = document.getElementById('btn-generate-password');
        var pwdResultEl = document.getElementById('result');
        if (lengthInput && btnGeneratePwd && pwdResultEl) {
            safeRegister(mc, {
                name: 'generate_secure_password',
                description: 'Gera uma senha aleatória segura localmente no navegador com comprimento e conjuntos de caracteres configuráveis.',
                inputSchema: {
                    type: 'object',
                    properties: {
                        length: {
                            type: 'integer',
                            minimum: 8,
                            maximum: 64,
                            description: 'Comprimento da senha entre 8 e 64 caracteres (padrão 16).'
                        },
                        uppercase: {
                            type: 'boolean',
                            description: 'Incluir letras maiúsculas (A-Z).'
                        },
                        lowercase: {
                            type: 'boolean',
                            description: 'Incluir letras minúsculas (a-z).'
                        },
                        numbers: {
                            type: 'boolean',
                            description: 'Incluir dígitos numéricos (0-9).'
                        },
                        symbols: {
                            type: 'boolean',
                            description: 'Incluir símbolos especiais.'
                        }
                    },
                    additionalProperties: false
                },
                annotations: {
                    readOnlyHint: true
                },
                execute: function (input) {
                    var params = input || {};
                    if (typeof params.length === 'number') {
                        var len = Math.max(8, Math.min(64, Math.floor(params.length)));
                        lengthInput.value = String(len);
                        lengthInput.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    ['uppercase', 'lowercase', 'numbers', 'symbols'].forEach(function (optId) {
                        if (typeof params[optId] === 'boolean') {
                            var cb = document.getElementById(optId);
                            if (cb) cb.checked = params[optId];
                        }
                    });
                    btnGeneratePwd.click();
                    return Promise.resolve(textResponse({
                        ok: Boolean(pwdResultEl.value),
                        password: pwdResultEl.value || '',
                        length: parseInt(lengthInput.value, 10) || 12
                    }));
                }
            });
        }

        // 4. Ferramenta da Página /melhorador-de-prompts/
        var promptInput = document.getElementById('promptInput');
        var btnMelhorarPrompt = document.getElementById('btn-melhorar-prompt');
        var promptMelhoradoEl = document.getElementById('promptMelhorado');
        var scoreEl = document.getElementById('score');
        var sugestoesEl = document.getElementById('sugestoes');
        if (promptInput && btnMelhorarPrompt && promptMelhoradoEl) {
            safeRegister(mc, {
                name: 'improve_prompt',
                description: 'Analisa e reescreve um prompt de IA adicionando estrutura, diretrizes, sugestões estratégicas e pontuação de qualidade.',
                inputSchema: {
                    type: 'object',
                    properties: {
                        prompt: {
                            type: 'string',
                            minLength: 1,
                            maxLength: 5000,
                            description: 'Texto inicial do prompt que deve ser analisado e aprimorado.'
                        }
                    },
                    required: ['prompt'],
                    additionalProperties: false
                },
                annotations: {
                    readOnlyHint: true
                },
                execute: function (input) {
                    var raw = input && typeof input.prompt === 'string' ? input.prompt.trim() : '';
                    if (!raw) {
                        return Promise.resolve(textResponse({ ok: false, error: 'Informe um prompt não vazio.' }));
                    }
                    promptInput.value = raw;
                    btnMelhorarPrompt.click();
                    var suggestions = [];
                    if (sugestoesEl) {
                        sugestoesEl.querySelectorAll('li span:last-child').forEach(function (span) {
                            if (span.textContent) {
                                suggestions.push(span.textContent.trim());
                            }
                        });
                    }
                    return Promise.resolve(textResponse({
                        ok: true,
                        improved_prompt: promptMelhoradoEl.textContent || '',
                        score: scoreEl ? (scoreEl.textContent || '') : '',
                        suggestions: suggestions
                    }));
                }
            });
        }
    }

    if (document.readyState !== 'loading') {
        initWebMcp();
    } else {
        document.addEventListener('DOMContentLoaded', initWebMcp);
    }
})();
