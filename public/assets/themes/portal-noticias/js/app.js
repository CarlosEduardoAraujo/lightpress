/**
 * LightPress / SpeedRacing - Client Core Application
 * Desacoplado de inline-scripts para conformidade rigorosa com CSP (sem 'unsafe-inline').
 */
function onAppReady(fn) {
    if (document.readyState !== 'loading') {
        fn();
    } else {
        document.addEventListener('DOMContentLoaded', fn);
    }
}

onAppReady(function () {
    // 1. Contador de visualizações assíncrono (Beacon com fallback Fetch; ignora bots e automação)
    var ua = navigator.userAgent || '';
    var isAutomated = Boolean(navigator.webdriver)
        || /\b(?:bot|crawler|spider|slurp|lighthouse|headlesschrome)\b|(?:googlebot|adsbot-google|mediapartners-google|apis-google|google-inspectiontool|storebot-google|googleother|bingbot|applebot|yandex|baiduspider|duckduckbot)/i.test(ua);
    var viewElement = !isAutomated ? document.querySelector('[data-view-endpoint]') : null;
    if (viewElement) {
        var endpoint = viewElement.getAttribute('data-view-endpoint');
        if (endpoint) {
            var sent = false;
            try {
                if (navigator.sendBeacon) {
                    sent = navigator.sendBeacon(endpoint);
                }
            } catch (e) {
                sent = false;
            }
            if (!sent && window.fetch) {
                try {
                    fetch(endpoint, { method: 'POST', keepalive: true, credentials: 'same-origin' }).catch(function () {});
                } catch (e) {}
            }
        }
    }

    // 2. Alternador de Tema Claro / Escuro (suporte a múltiplos botões sincronizados)
    var root = document.documentElement;
    var toggleNodeList = document.querySelectorAll('[data-theme-toggle], #btnThemeToggle');
    var toggleButtons = [];
    for (var i = 0; i < toggleNodeList.length; i++) {
        if (toggleButtons.indexOf(toggleNodeList[i]) === -1) {
            toggleButtons.push(toggleNodeList[i]);
        }
    }

    var SUN_SVG = '<svg class="inline-block shrink-0 align-middle w-3.5 h-3.5" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="currentColor"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41m14.14-14.14-1.41 1.41" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
    var MOON_SVG = '<svg class="inline-block shrink-0 align-middle w-3.5 h-3.5" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9c0-.46-.04-.92-.1-1.36a5.389 5.389 0 0 1-4.4 2.26 5.403 5.403 0 0 1-3.14-9.8A9 9 0 0 0 12 3z" fill="currentColor"/></svg>';

    function readSavedTheme() {
        try {
            return localStorage.getItem('sr_theme');
        } catch (e) {
            return null;
        }
    }

    function saveTheme(mode) {
        try {
            localStorage.setItem('sr_theme', mode);
        } catch (e) {}
    }

    function updateThemeButtons() {
        var isDark = root.classList.contains('dark');
        var actionLabel = isDark ? 'Mudar para tema claro' : 'Mudar para tema escuro';
        var shortText = isDark ? 'Claro' : 'Escuro';
        var longText = isDark ? 'Tema Claro' : 'Tema Escuro';
        var iconHtml = isDark ? SUN_SVG : MOON_SVG;

        for (var idx = 0; idx < toggleButtons.length; idx++) {
            var btn = toggleButtons[idx];
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btn.setAttribute('aria-label', actionLabel);
            btn.setAttribute('title', actionLabel);

            var iconEl = btn.querySelector('[data-theme-icon], #themeIcon');
            if (iconEl) {
                iconEl.innerHTML = iconHtml;
            }

            var labelEl = btn.querySelector('[data-theme-label]');
            if (labelEl) {
                var variant = labelEl.getAttribute('data-theme-label');
                labelEl.textContent = (variant === 'long') ? longText : shortText;
            }
        }
    }

    function applyTheme(mode, persist) {
        if (mode === 'light') {
            root.classList.remove('dark');
            root.setAttribute('data-theme', 'light');
        } else {
            root.classList.add('dark');
            root.setAttribute('data-theme', 'dark');
        }
        if (persist) {
            saveTheme(mode);
        }
        updateThemeButtons();
    }

    if (toggleButtons.length > 0) {
        updateThemeButtons();
        for (var j = 0; j < toggleButtons.length; j++) {
            toggleButtons[j].addEventListener('click', function () {
                var nextMode = root.classList.contains('dark') ? 'light' : 'dark';
                applyTheme(nextMode, true);
            });
        }
    }

    // Reage à mudança do sistema operacional se o modo padrão for 'system' e o usuário não fixou escolha manual
    var defaultMode = root.getAttribute('data-default-theme') || 'dark';
    if (defaultMode === 'system' && window.matchMedia) {
        try {
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            var onSystemChange = function (evt) {
                var saved = readSavedTheme();
                if (saved !== 'light' && saved !== 'dark') {
                    applyTheme(evt.matches ? 'dark' : 'light', false);
                }
            };
            if (mq.addEventListener) {
                mq.addEventListener('change', onSystemChange);
            } else if (mq.addListener) {
                mq.addListener(onSystemChange);
            }
        } catch (e) {}
    }

    // Ativação não-bloqueante de fontes caso ainda pendente
    var gf = document.getElementById('gf-async');
    if (gf && gf.media !== 'all') {
        gf.media = 'all';
    }

    // 3. Botão de Copiar Link da Matéria
    var copyBtn = document.getElementById('copy-btn');
    if (copyBtn) {
        var copyIcon = document.getElementById('copy-icon');
        var originalIcon = copyIcon ? copyIcon.innerHTML : '';
        var CHECK_SVG = '<svg class="w-4 h-4 text-flag-green" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>';

        copyBtn.addEventListener('click', function () {
            var url = copyBtn.getAttribute('data-copy-url') || window.location.href;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function () {
                    if (copyIcon) copyIcon.innerHTML = CHECK_SVG;
                    copyBtn.classList.add('border-flag-green');
                    setTimeout(function () {
                        if (copyIcon) copyIcon.innerHTML = originalIcon;
                        copyBtn.classList.remove('border-flag-green');
                    }, 2000);
                }).catch(function () {});
            }
        });
    }

    // 4. Menu Desktop ("Mais" categorias) e Menu Mobile/Tablet (< 1280px)
    var moreBtn = document.getElementById('btnMoreCategories');
    var moreMenu = document.getElementById('moreCategoriesMenu');
    var moreWrapper = document.getElementById('moreCategoriesWrapper');

    function setMoreMenuOpen(open) {
        if (!moreBtn || !moreMenu) return;
        moreBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        moreMenu.hidden = !open;
    }

    if (moreBtn && moreMenu) {
        moreBtn.addEventListener('click', function (evt) {
            evt.stopPropagation();
            setMoreMenuOpen(moreMenu.hidden);
        });
    }

    var mobileMenuBtn = document.getElementById('btnMobileMenu');
    var mobileDrawer = document.getElementById('mobileNavDrawer');

    function setMobileMenuOpen(open) {
        if (!mobileMenuBtn || !mobileDrawer) return;
        mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        mobileMenuBtn.setAttribute('aria-label', open ? 'Fechar menu de categorias' : 'Abrir menu de categorias');
        mobileDrawer.hidden = !open;
        var openIcon = mobileMenuBtn.querySelector('[data-menu-icon="open"]');
        var closeIcon = mobileMenuBtn.querySelector('[data-menu-icon="close"]');
        if (openIcon) {
            openIcon.classList.toggle('hidden', open);
            openIcon.classList.toggle('inline-flex', !open);
        }
        if (closeIcon) {
            closeIcon.classList.toggle('hidden', !open);
            closeIcon.classList.toggle('inline-flex', open);
        }
    }

    if (mobileMenuBtn && mobileDrawer) {
        mobileMenuBtn.addEventListener('click', function (evt) {
            evt.stopPropagation();
            setMobileMenuOpen(mobileDrawer.hidden);
        });
    }

    document.addEventListener('click', function (evt) {
        if (moreWrapper && moreMenu && !moreMenu.hidden && !moreWrapper.contains(evt.target)) {
            setMoreMenuOpen(false);
        }
        if (mobileDrawer && !mobileDrawer.hidden && !mobileDrawer.contains(evt.target) && mobileMenuBtn && !mobileMenuBtn.contains(evt.target)) {
            setMobileMenuOpen(false);
        }
    });

    document.addEventListener('keydown', function (evt) {
        if (evt.key === 'Escape') {
            setMoreMenuOpen(false);
            setMobileMenuOpen(false);
        }
    });

    // 5. Busca no menu móvel (sem duplicar <form> WebMCP no DOM)
    document.querySelectorAll('[data-mobile-search]').forEach(function (box) {
        var input = box.querySelector('input[name="q"]');
        var btn = box.querySelector('[data-mobile-search-btn]');
        if (!input) return;

        function submitMobileSearch() {
            var q = input.value.trim();
            if (!q) {
                input.focus();
                return;
            }
            window.location.href = '/busca/?q=' + encodeURIComponent(q);
        }

        if (btn) {
            btn.addEventListener('click', submitMobileSearch);
        }
        input.addEventListener('keydown', function (evt) {
            if (evt.key === 'Enter') {
                evt.preventDefault();
                submitMobileSearch();
            }
        });
    });
});
