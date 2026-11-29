/**
 * Core Web Vitals - Simulador PageSpeed Insights & Calculadora de Tráfego (CSP-safe)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var btnAfter = document.getElementById('btn-show-after');
        var btnBefore = document.getElementById('btn-show-before');
        var scoreNum = document.getElementById('psi-score-number');
        var circle = document.getElementById('psi-circle');
        var glow = document.getElementById('psi-glow');
        var statusBadge = document.getElementById('psi-status-badge');
        var statusText = document.getElementById('psi-status-text');

        var lcpVal = document.getElementById('lcp-val');
        var lcpDot = document.getElementById('lcp-dot');
        var inpVal = document.getElementById('inp-val');
        var inpDot = document.getElementById('inp-dot');
        var clsVal = document.getElementById('cls-val');
        var clsDot = document.getElementById('cls-dot');
        var fcpVal = document.getElementById('fcp-val');
        var ttfbVal = document.getElementById('ttfb-val');

        function switchPsiMode(mode) {
            if (!btnAfter || !btnBefore || !scoreNum || !circle) return;

            if (mode === 'after') {
                btnAfter.className = 'flex-1 py-2 text-xs font-bold rounded-lg transition-all text-white bg-emerald-600 shadow-md flex items-center justify-center gap-1.5';
                btnBefore.className = 'flex-1 py-2 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5';

                scoreNum.textContent = '98';
                scoreNum.className = 'text-5xl font-black tracking-tighter text-emerald-400 transition-colors duration-500';
                circle.setAttribute('stroke-dashoffset', '15');
                circle.setAttribute('class', 'text-emerald-500 transition-all duration-700 ease-out');
                if (glow) glow.className = 'absolute -top-20 -right-20 w-52 h-52 bg-emerald-500/20 rounded-full blur-[80px] transition-all duration-500';

                if (statusBadge) statusBadge.className = 'mt-4 px-3.5 py-1 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500';
                if (statusText) statusText.textContent = 'Aprovado no Core Web Vitals';

                if (lcpVal) { lcpVal.textContent = '0.9 s'; lcpVal.className = 'text-lg font-black text-emerald-400 transition-colors duration-500'; }
                if (lcpDot) lcpDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
                if (inpVal) { inpVal.textContent = '38 ms'; inpVal.className = 'text-lg font-black text-emerald-400 transition-colors duration-500'; }
                if (inpDot) inpDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
                if (clsVal) { clsVal.textContent = '0.00'; clsVal.className = 'text-lg font-black text-emerald-400 transition-colors duration-500'; }
                if (clsDot) clsDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
                if (fcpVal) { fcpVal.textContent = '0.6s'; fcpVal.className = 'text-emerald-400 font-bold'; }
                if (ttfbVal) { ttfbVal.textContent = '120ms'; ttfbVal.className = 'text-emerald-400 font-bold'; }
            } else {
                btnBefore.className = 'flex-1 py-2 text-xs font-bold rounded-lg transition-all text-white bg-red-600 shadow-md flex items-center justify-center gap-1.5';
                btnAfter.className = 'flex-1 py-2 text-xs font-bold rounded-lg transition-all text-muted hover:text-white flex items-center justify-center gap-1.5';

                scoreNum.textContent = '34';
                scoreNum.className = 'text-5xl font-black tracking-tighter text-red-500 transition-colors duration-500';
                circle.setAttribute('stroke-dashoffset', '175');
                circle.setAttribute('class', 'text-red-500 transition-all duration-700 ease-out');
                if (glow) glow.className = 'absolute -top-20 -right-20 w-52 h-52 bg-red-600/20 rounded-full blur-[80px] transition-all duration-500';

                if (statusBadge) statusBadge.className = 'mt-4 px-3.5 py-1 rounded-full bg-red-500/20 text-red-400 border border-red-500/40 text-xs font-bold flex items-center gap-1.5 transition-colors duration-500';
                if (statusText) statusText.textContent = 'Reprovado na Avaliação dos Core Web Vitals';

                if (lcpVal) { lcpVal.textContent = '4.8 s'; lcpVal.className = 'text-lg font-black text-red-500 transition-colors duration-500'; }
                if (lcpDot) lcpDot.className = 'w-2 h-2 rounded-full bg-red-500';
                if (inpVal) { inpVal.textContent = '340 ms'; inpVal.className = 'text-lg font-black text-red-500 transition-colors duration-500'; }
                if (inpDot) inpDot.className = 'w-2 h-2 rounded-full bg-red-500';
                if (clsVal) { clsVal.textContent = '0.28'; clsVal.className = 'text-lg font-black text-red-500 transition-colors duration-500'; }
                if (clsDot) clsDot.className = 'w-2 h-2 rounded-full bg-red-500';
                if (fcpVal) { fcpVal.textContent = '2.9s'; fcpVal.className = 'text-red-400 font-bold'; }
                if (ttfbVal) { ttfbVal.textContent = '1.4s'; ttfbVal.className = 'text-red-400 font-bold'; }
            }
        }

        if (btnAfter) btnAfter.addEventListener('click', function () { switchPsiMode('after'); });
        if (btnBefore) btnBefore.addEventListener('click', function () { switchPsiMode('before'); });

        var rangeInput = document.getElementById('calc-adspend-range');
        var adspendDisplay = document.getElementById('calc-adspend-display');
        var leakDisplay = document.getElementById('calc-leak-display');
        var visitorsLeak = document.getElementById('calc-visitors-leak');
        var annualLeak = document.getElementById('calc-annual-leak');

        function updateAdspendCalc(value) {
            var num = parseInt(value, 10) || 0;
            var leakMonthly = Math.round(num * 0.53);
            var annual = leakMonthly * 12;
            var estimatedVisitors = Math.round(leakMonthly / 2.10);

            if (adspendDisplay) adspendDisplay.textContent = 'R$ ' + num.toLocaleString('pt-BR') + ' / mês';
            if (leakDisplay) leakDisplay.textContent = 'R$ ' + leakMonthly.toLocaleString('pt-BR') + ' / mês';
            if (visitorsLeak) visitorsLeak.textContent = '~' + estimatedVisitors.toLocaleString('pt-BR') + ' cliques perdidos';
            if (annualLeak) annualLeak.textContent = 'R$ ' + annual.toLocaleString('pt-BR') + ' / ano';
        }

        if (rangeInput) {
            rangeInput.addEventListener('input', function () {
                updateAdspendCalc(rangeInput.value);
            });
        }
    });
})();
