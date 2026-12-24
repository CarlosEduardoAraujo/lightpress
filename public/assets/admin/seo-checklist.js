/**
 * LightPress Admin - Diagnóstico ao Vivo de SEO, AEO & GEO
 *
 * Script leve e sem dependências para orientar redatores em tempo real
 * no editor de artigos (/admin/editor.php) e páginas (/admin/page-edit.php).
 */
(function () {
    'use strict';

    function countWords(text) {
        var clean = String(text || '').replace(/\s+/g, ' ').trim();
        return clean ? clean.split(' ').length : 0;
    }

    function getEditorHtml() {
        var rawArea = document.getElementById('rawHtmlArea');
        var canvas = document.getElementById('editorCanvas');
        if (rawArea && rawArea.offsetParent !== null) {
            return rawArea.value || '';
        }
        if (canvas) {
            return canvas.innerHTML || '';
        }
        return rawArea ? (rawArea.value || '') : '';
    }

    function analyze() {
        var isPost = document.querySelectorAll('input[name="key_takeaways[]"]').length > 0;
        var titleEl = document.getElementById('title');
        var discoverEl = document.getElementById('discover_title');
        var featImgEl = document.getElementById('featured_image') || document.getElementById('featuredImageInput');
        var titleText = (titleEl ? titleEl.value : '').trim();
        var discoverText = (discoverEl ? discoverEl.value : '').trim();
        var effectiveTitle = discoverText || titleText;
        var featuredImg = (featImgEl ? featImgEl.value : '').trim();

        var html = getEditorHtml();
        var temp = document.createElement('div');
        temp.innerHTML = html;

        // 1. Lead direto (primeiro parágrafo com 35 a 80 palavras)
        var firstP = temp.querySelector('p');
        var leadWords = firstP ? countWords(firstP.textContent || '') : 0;
        var hasDirectLead = leadWords >= 35 && leadWords <= 80;

        // 2. Em Resumo (key_takeaways) - 3+ tópicos preenchidos (apenas artigos)
        var takeawaysFilled = 0;
        var takeawayInputs = document.querySelectorAll('input[name="key_takeaways[]"]');
        takeawayInputs.forEach(function (inp) {
            if ((inp.value || '').trim().length >= 8) {
                takeawaysFilled++;
            }
        });

        // 3. Estrutura escaneável (H2 + lista ou tabela)
        var h2Count = temp.querySelectorAll('h2').length;
        var hasListOrTable = temp.querySelector('ul, ol, table') !== null;
        var hasScannable = h2Count >= 1 && hasListOrTable;

        // 4. Citabilidade & Fontes (GEO/E-E-A-T): números/estatísticas ou link externo http(s)
        var plainText = (temp.textContent || '').trim();
        var hasStats = /\b\d+(?:[.,]\d+)?\s*(?:%|ms|s|kb|mb|gb|km|r\$|\$|anos?|dias?|horas?|x)\b/i.test(plainText);
        var hasExternalSource = false;
        var links = temp.querySelectorAll('a[href]');
        links.forEach(function (a) {
            var href = (a.getAttribute('href') || '').trim();
            if (/^https?:\/\//i.test(href) && href.indexOf(window.location.host) === -1) {
                hasExternalSource = true;
            }
        });
        var hasCitationSignal = hasStats || hasExternalSource;

        // 5. FAQ estruturado (<details class="lp-faq-item">)
        var faqCount = temp.querySelectorAll('details.lp-faq-item, details').length;
        var hasFaq = faqCount >= 1;

        // 6. Google Discover ready (imagem destacada + título entre 45 e 90 chars)
        var titleLen = effectiveTitle.length;
        var discoverReady = featuredImg !== '' && titleLen >= 45 && titleLen <= 90;

        var checks = [
            {
                ok: hasDirectLead,
                label: 'Lead direto (AEO/GEO)',
                detail: leadWords + ' palavras (ideal: 35–80 no 1º parágrafo)'
            }
        ];

        if (isPost) {
            checks.push({
                ok: takeawaysFilled >= 3,
                label: 'Em Resumo (key_takeaways)',
                detail: takeawaysFilled + '/3 tópicos preenchidos'
            });
        }

        checks.push(
            {
                ok: hasScannable,
                label: 'Estrutura escaneável',
                detail: h2Count + ' H2 • ' + (hasListOrTable ? 'lista/tabela ok' : 'adicione lista ou tabela')
            },
            {
                ok: hasCitationSignal,
                label: 'Citabilidade & fontes (GEO)',
                detail: hasExternalSource && hasStats
                    ? 'fonte externa + dados'
                    : (hasExternalSource ? 'fonte externa ok' : (hasStats ? 'dados numéricos ok' : 'cite fonte externa ou dados'))
            },
            {
                ok: hasFaq,
                label: 'FAQ estruturado (FAQPage)',
                detail: hasFaq ? faqCount + ' pergunta(s) detectada(s)' : 'adicione bloco <details> de FAQ'
            },
            {
                ok: discoverReady,
                label: 'Pronto para Google Discover',
                detail: (featuredImg ? 'imagem ok' : 'sem imagem destacada') + ' • título: ' + titleLen + ' chars (45–90)'
            }
        );

        return checks;
    }

    function render() {
        var host = document.getElementById('lpSeoGeoChecklist');
        if (!host) {
            return;
        }

        var checks = analyze();
        var passed = checks.filter(function (c) { return c.ok; }).length;
        var total = checks.length;
        var pct = total > 0 ? Math.round((passed / total) * 100) : 0;
        var barColor = pct >= 80 ? '#16a34a' : (pct >= 50 ? '#d97706' : '#dc2626');

        var html = '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.45rem;">'
            + '<span style="font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:var(--text-muted);">Diagnóstico SEO, AEO &amp; GEO</span>'
            + '<span style="font-size:0.78rem;font-weight:800;color:' + barColor + ';">' + passed + '/' + total + ' (' + pct + '%)</span>'
            + '</div>'
            + '<div style="height:5px;border-radius:999px;background:var(--border);overflow:hidden;margin-bottom:0.65rem;">'
            + '<div style="height:100%;width:' + pct + '%;background:' + barColor + ';transition:width 0.2s ease;"></div>'
            + '</div>'
            + '<ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:0.35rem;">';

        checks.forEach(function (c) {
            var icon = c.ok ? '✅' : '⚪';
            var color = c.ok ? 'var(--text)' : 'var(--text-muted)';
            html += '<li style="display:flex;align-items:flex-start;gap:0.4rem;font-size:0.76rem;line-height:1.35;color:' + color + ';">'
                + '<span aria-hidden="true">' + icon + '</span>'
                + '<span><strong>' + c.label + '</strong> — ' + c.detail + '</span>'
                + '</li>';
        });

        html += '</ul>';
        host.innerHTML = html;
    }

    function init() {
        var host = document.getElementById('lpSeoGeoChecklist');
        if (!host) {
            return;
        }

        var timer = null;
        function schedule() {
            if (timer) {
                clearTimeout(timer);
            }
            timer = setTimeout(render, 200);
        }

        document.addEventListener('input', schedule, true);
        document.addEventListener('change', schedule, true);
        document.addEventListener('keyup', schedule, true);
        render();
    }

    if (document.readyState !== 'loading') {
        init();
    } else {
        document.addEventListener('DOMContentLoaded', init);
    }
})();
