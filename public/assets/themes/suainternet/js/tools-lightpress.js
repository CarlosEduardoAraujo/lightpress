/**
 * LightPress CMS Landing Page - Comparador de Telemetria & Simulador de Escala (100% CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        // 1. Alternador de Telemetria: LightPress CMS vs CMS Legado + Plugins
        var btnLp = document.getElementById('btn-lp-engine');
        var btnLegacy = document.getElementById('btn-legacy-cms');
        var scoreVal = document.getElementById('lp-score-val');
        var scoreRing = document.getElementById('lp-score-ring');
        var glow = document.getElementById('lp-bench-glow');
        var badge = document.getElementById('lp-bench-badge');
        var badgeIcon = document.getElementById('lp-bench-icon');
        var badgeStatus = document.getElementById('lp-bench-status');

        var valTtfb = document.getElementById('lp-val-ttfb');
        var subTtfb = document.getElementById('lp-sub-ttfb');
        var dotTtfb = document.getElementById('lp-dot-ttfb');

        var valSql = document.getElementById('lp-val-sql');
        var subSql = document.getElementById('lp-sub-sql');
        var dotSql = document.getElementById('lp-dot-sql');

        var valJs = document.getElementById('lp-val-js');
        var subJs = document.getElementById('lp-sub-js');
        var dotJs = document.getElementById('lp-dot-js');

        var valRam = document.getElementById('lp-val-ram');
        var subRam = document.getElementById('lp-sub-ram');
        var dotRam = document.getElementById('lp-dot-ram');

        var valLcp = document.getElementById('lp-val-lcp');
        var valTbt = document.getElementById('lp-val-tbt');
        var valCls = document.getElementById('lp-val-cls');

        function setBenchmarkMode(mode) {
            if (!btnLp || !btnLegacy || !scoreVal || !scoreRing) {
                return;
            }

            if (mode === 'lightpress') {
                btnLp.className = 'flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-white bg-emerald-600 shadow-md flex items-center justify-center gap-1.5';
                btnLegacy.className = 'flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5';

                scoreVal.textContent = '100';
                scoreVal.className = 'text-5xl font-black tracking-tighter text-emerald-400 transition-colors duration-500';
                scoreRing.setAttribute('stroke-dashoffset', '0');
                scoreRing.setAttribute('class', 'text-emerald-500 transition-all duration-700 ease-out');

                if (glow) glow.className = 'absolute -top-20 -right-20 w-52 h-52 bg-emerald-500/20 rounded-full blur-[80px] transition-all duration-500';
                if (badge) badge.className = 'mt-4 px-3.5 py-1 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500';
                if (badgeIcon) badgeIcon.textContent = 'verified';
                if (badgeStatus) badgeStatus.textContent = 'Zero Dependências • FastCGI Cache HIT';

                if (valTtfb) { valTtfb.textContent = '0.74 ms'; valTtfb.className = 'text-lg font-black text-emerald-400 font-mono transition-colors duration-500'; }
                if (subTtfb) subTtfb.textContent = 'Entrega estática SSD';
                if (dotTtfb) dotTtfb.className = 'w-2 h-2 rounded-full bg-emerald-500';

                if (valSql) { valSql.textContent = '0 queries'; valSql.className = 'text-lg font-black text-emerald-400 font-mono transition-colors duration-500'; }
                if (subSql) subSql.textContent = 'Sem tabelas EAV postmeta';
                if (dotSql) dotSql.className = 'w-2 h-2 rounded-full bg-emerald-500';

                if (valJs) { valJs.textContent = '< 15 KiB'; valJs.className = 'text-lg font-black text-emerald-400 font-mono transition-colors duration-500'; }
                if (subJs) subJs.textContent = 'Vanilla JS sem React/jQuery';
                if (dotJs) dotJs.className = 'w-2 h-2 rounded-full bg-emerald-500';

                if (valRam) { valRam.textContent = '~4 MiB'; valRam.className = 'text-lg font-black text-emerald-400 font-mono transition-colors duration-500'; }
                if (subRam) subRam.textContent = 'OPcache nativo PHP 8.5';
                if (dotRam) dotRam.className = 'w-2 h-2 rounded-full bg-emerald-500';

                if (valLcp) { valLcp.textContent = '0.7s'; valLcp.className = 'text-emerald-400'; }
                if (valTbt) { valTbt.textContent = '0ms'; valTbt.className = 'text-emerald-400'; }
                if (valCls) { valCls.textContent = '0.00'; valCls.className = 'text-emerald-400'; }
            } else {
                btnLegacy.className = 'flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-white bg-red-600 shadow-md flex items-center justify-center gap-1.5';
                btnLp.className = 'flex-1 py-2.5 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5';

                scoreVal.textContent = '38';
                scoreVal.className = 'text-5xl font-black tracking-tighter text-red-500 transition-colors duration-500';
                scoreRing.setAttribute('stroke-dashoffset', '164');
                scoreRing.setAttribute('class', 'text-red-500 transition-all duration-700 ease-out');

                if (glow) glow.className = 'absolute -top-20 -right-20 w-52 h-52 bg-red-600/20 rounded-full blur-[80px] transition-all duration-500';
                if (badge) badge.className = 'mt-4 px-3.5 py-1 rounded-full bg-red-500/20 text-red-400 border border-red-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500';
                if (badgeIcon) badgeIcon.textContent = 'error';
                if (badgeStatus) badgeStatus.textContent = 'Sobrecarga de Plugins & Bloqueio de Thread';

                if (valTtfb) { valTtfb.textContent = '1.420 ms'; valTtfb.className = 'text-lg font-black text-red-500 font-mono transition-colors duration-500'; }
                if (subTtfb) subTtfb.textContent = 'Hooks e bootstrap pesados';
                if (dotTtfb) dotTtfb.className = 'w-2 h-2 rounded-full bg-red-500';

                if (valSql) { valSql.textContent = '85+ JOINs'; valSql.className = 'text-lg font-black text-red-500 font-mono transition-colors duration-500'; }
                if (subSql) subSql.textContent = 'Varreduras em wp_postmeta';
                if (dotSql) dotSql.className = 'w-2 h-2 rounded-full bg-red-500';

                if (valJs) { valJs.textContent = '840+ KiB'; valJs.className = 'text-lg font-black text-red-500 font-mono transition-colors duration-500'; }
                if (subJs) subJs.textContent = 'jQuery + bundles de plugins';
                if (dotJs) dotJs.className = 'w-2 h-2 rounded-full bg-red-500';

                if (valRam) { valRam.textContent = '128+ MiB'; valRam.className = 'text-lg font-black text-red-500 font-mono transition-colors duration-500'; }
                if (subRam) subRam.textContent = 'Risco de erro 502 sob pico';
                if (dotRam) dotRam.className = 'w-2 h-2 rounded-full bg-red-500';

                if (valLcp) { valLcp.textContent = '4.6s'; valLcp.className = 'text-red-400'; }
                if (valTbt) { valTbt.textContent = '620ms'; valTbt.className = 'text-red-400'; }
                if (valCls) { valCls.textContent = '0.24'; valCls.className = 'text-red-400'; }
            }
        }

        if (btnLp) {
            btnLp.addEventListener('click', function () {
                setBenchmarkMode('lightpress');
            });
        }
        if (btnLegacy) {
            btnLegacy.addEventListener('click', function () {
                setBenchmarkMode('legacy');
            });
        }

        // 2. Simulador de Escala de Acervo (Artigos / Páginas)
        var postsRange = document.getElementById('lp-sim-posts-range');
        var postsLabel = document.getElementById('lp-sim-posts-label');
        var eavSaved = document.getElementById('lp-sim-eav-saved');
        var sitemapsVal = document.getElementById('lp-sim-sitemaps');
        var cpuVal = document.getElementById('lp-sim-cpu');

        function updateScaleSimulator(rawVal) {
            var posts = parseInt(rawVal, 10) || 50000;
            var eavRows = posts * 25;
            var sitemapParts = Math.max(1, Math.ceil(posts / 5000));
            var cpuReduction = Math.min(90, 74 + Math.round(posts / 25000));

            if (postsLabel) {
                postsLabel.textContent = posts.toLocaleString('pt-BR') + ' publicações';
            }
            if (eavSaved) {
                eavSaved.textContent = '~' + eavRows.toLocaleString('pt-BR') + ' linhas';
            }
            if (sitemapsVal) {
                sitemapsVal.textContent = sitemapParts + (sitemapParts === 1 ? ' arquivo (zero timeout)' : ' arquivos (zero timeout)');
            }
            if (cpuVal) {
                cpuVal.textContent = 'Até ' + cpuReduction + '% menos recursos';
            }
        }

        if (postsRange) {
            postsRange.addEventListener('input', function () {
                updateScaleSimulator(postsRange.value);
            });
        }
    });
})();
