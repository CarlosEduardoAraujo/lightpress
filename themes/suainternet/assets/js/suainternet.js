/**
 * SuaInternet.COM - Script Principal do Tema (100% compatível com CSP estrita)
 */
(function () {
    'use strict';

    // 0. Ativação não-bloqueante de folhas de estilo assíncronas (CSP estrita sem onload inline)
    function activateAsyncStyles() {
        document.querySelectorAll('link[data-async-style][media="print"]').forEach(function (link) {
            function activate() {
                if (link.media !== 'all') {
                    link.media = 'all';
                }
            }
            if (!link.getAttribute('data-async-bound')) {
                link.setAttribute('data-async-bound', '1');
                link.addEventListener('load', activate);
            }
            if (link.sheet || document.readyState === 'complete') {
                activate();
            }
        });
    }
    activateAsyncStyles();
    document.addEventListener('DOMContentLoaded', activateAsyncStyles);
    window.addEventListener('load', activateAsyncStyles);

    // 1. Efeito de scroll no cabeçalho (sem reflow forçado na inicialização)
    var header = document.getElementById('main-header');
    var headerScrolled = null;
    var headerScrollRaf = 0;
    function applyHeaderScrollState() {
        headerScrollRaf = 0;
        if (!header) return;
        var nextScrolled = window.scrollY > 20;
        if (nextScrolled === headerScrolled) return;
        headerScrolled = nextScrolled;
        if (nextScrolled) {
            header.classList.remove('bg-transparent', 'border-transparent', 'py-5');
            header.classList.add('bg-background/80', 'backdrop-blur-md', 'border-white/5', 'py-3');
        } else {
            header.classList.add('bg-transparent', 'border-transparent', 'py-5');
            header.classList.remove('bg-background/80', 'backdrop-blur-md', 'border-white/5', 'py-3');
        }
    }
    function scheduleHeaderScrollSync() {
        if (headerScrollRaf) return;
        headerScrollRaf = window.requestAnimationFrame(applyHeaderScrollState);
    }
    if (header) {
        scheduleHeaderScrollSync();
        window.addEventListener('scroll', scheduleHeaderScrollSync, { passive: true });
    }

    document.addEventListener('DOMContentLoaded', function () {
        // 2. Menu Mobile
        var mobileMenuToggle = document.getElementById('mobile-menu-toggle');
        var mobileMenuClose = document.getElementById('mobile-menu-close');
        var mobileMenu = document.getElementById('mobile-menu');
        var mobileMenuOverlay = document.getElementById('mobile-menu-overlay');

        function openMobileMenu() {
            if (!mobileMenu || !mobileMenuOverlay) return;
            mobileMenuOverlay.classList.remove('hidden');
            mobileMenu.classList.remove('invisible', 'pointer-events-none');
            if (mobileMenuToggle) {
                mobileMenuToggle.setAttribute('aria-expanded', 'true');
            }
            setTimeout(function () {
                mobileMenuOverlay.classList.remove('opacity-0');
                mobileMenu.classList.remove('translate-x-full');
            }, 10);
            document.body.style.overflow = 'hidden';
        }

        function closeMobileMenu() {
            if (!mobileMenu || !mobileMenuOverlay) return;
            mobileMenu.classList.add('translate-x-full');
            mobileMenuOverlay.classList.add('opacity-0');
            if (mobileMenuToggle) {
                mobileMenuToggle.setAttribute('aria-expanded', 'false');
            }
            setTimeout(function () {
                mobileMenuOverlay.classList.add('hidden');
                mobileMenu.classList.add('invisible', 'pointer-events-none');
            }, 300);
            document.body.style.overflow = '';
        }

        if (mobileMenuToggle && mobileMenuClose && mobileMenuOverlay && mobileMenu) {
            mobileMenuToggle.addEventListener('click', openMobileMenu);
            mobileMenuClose.addEventListener('click', closeMobileMenu);
            mobileMenuOverlay.addEventListener('click', closeMobileMenu);
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !mobileMenu.classList.contains('invisible')) {
                    closeMobileMenu();
                    mobileMenuToggle.focus();
                }
            });
        }

        // 3. Copiar Link de Compartilhamento (post.php)
        var copyButtons = document.querySelectorAll('.js-copy-share');
        var CHECK_SVG_HTML = '<svg viewBox="0 0 24 24" fill="none" class="inline-block shrink-0 align-middle w-4 h-4" width="18" height="18" aria-hidden="true"><polyline points="20 6 9 17 4 12" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        function copyTextFallback(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            }
            return new Promise(function (resolve, reject) {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', '');
                ta.style.position = 'absolute';
                ta.style.left = '-9999px';
                document.body.appendChild(ta);
                ta.select();
                var ok = false;
                try {
                    ok = document.execCommand('copy');
                } catch (e) {
                    ok = false;
                }
                document.body.removeChild(ta);
                if (ok) resolve();
                else reject(new Error('Clipboard copy failed'));
            });
        }

        copyButtons.forEach(function (button) {
            var icon = button.querySelector('.material-symbols-outlined');
            var originalHtml = button.innerHTML;
            button.addEventListener('click', function () {
                var url = button.getAttribute('data-copy-url');
                if (!url) return;
                copyTextFallback(url).then(function () {
                    var successLabel = button.getAttribute('data-success-label') || 'Copiado';
                    var defaultLabel = button.getAttribute('data-default-label') || 'Copiar link';
                    var successIcon = button.getAttribute('data-success-icon') || 'check';
                    var defaultIcon = button.getAttribute('data-default-icon') || 'link';

                    button.setAttribute('aria-label', successLabel);
                    button.classList.remove('bg-white/10');
                    button.classList.add('bg-primary');
                    if (icon) {
                        icon.textContent = successIcon;
                    } else {
                        button.innerHTML = CHECK_SVG_HTML;
                    }

                    window.setTimeout(function () {
                        button.setAttribute('aria-label', defaultLabel);
                        button.classList.remove('bg-primary');
                        button.classList.add('bg-white/10');
                        if (icon) {
                            icon.textContent = defaultIcon;
                        } else {
                            button.innerHTML = originalHtml;
                        }
                    }, 2000);
                }).catch(function () {});
            });
        });

        // 3b. Botão "Copiar" em blocos <pre><code> e wrapper responsivo para tabelas (.si-prose)
        document.querySelectorAll('.si-prose pre').forEach(function (pre) {
            if (pre.querySelector('.si-code-copy-btn')) return;
            var codeEl = pre.querySelector('code');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'si-code-copy-btn';
            btn.textContent = 'Copiar';
            btn.setAttribute('aria-label', 'Copiar código');
            btn.addEventListener('click', function () {
                var rawCode = codeEl ? codeEl.textContent : pre.textContent;
                if (!rawCode) return;
                copyTextFallback(rawCode).then(function () {
                    btn.textContent = 'Copiado!';
                    btn.classList.add('is-copied');
                    btn.setAttribute('aria-label', 'Código copiado');
                    window.setTimeout(function () {
                        btn.textContent = 'Copiar';
                        btn.classList.remove('is-copied');
                        btn.setAttribute('aria-label', 'Copiar código');
                    }, 2000);
                }).catch(function () {});
            });
            pre.appendChild(btn);
        });

        document.querySelectorAll('.si-prose table').forEach(function (table) {
            if (table.parentElement && table.parentElement.classList.contains('si-table-wrap')) return;
            var wrapper = document.createElement('div');
            wrapper.className = 'si-table-wrap';
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        });

        // 4. Formulários de Newsletter ([data-newsletter-form])
        document.querySelectorAll('[data-newsletter-form]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var msgEl = form.querySelector('.js-newsletter-msg');
                var submitBtn = form.querySelector('button[type="submit"]');
                var emailInput = form.querySelector('input[name="email"]');
                var wrap = form.closest('[data-newsletter-wrap]') || form;
                var hpInput = wrap.querySelector('input[name="website"]');

                if (!emailInput) {
                    if (e.agentInvoked && typeof e.respondWith === 'function') {
                        e.respondWith(Promise.resolve(JSON.stringify({ ok: false, error: 'Campo de e-mail ausente.' })));
                    }
                    return;
                }

                if (submitBtn) submitBtn.disabled = true;
                if (msgEl) {
                    msgEl.className = 'js-newsletter-msg text-xs text-slate-300 mt-2 block';
                    msgEl.textContent = 'Enviando...';
                }

                var reqPromise = fetch('/api/leads/newsletter', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        email: emailInput.value,
                        origem: form.getAttribute('data-origin') || 'site',
                        website: hpInput ? hpInput.value : ''
                    })
                })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                .then(function (res) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (res.ok && res.data && res.data.ok) {
                        if (msgEl) {
                            msgEl.className = 'js-newsletter-msg text-xs text-emerald-400 mt-2 block';
                            msgEl.textContent = res.data.message || 'Inscrição confirmada!';
                        }
                        form.reset();
                        return JSON.stringify({ ok: true, message: res.data.message || 'Inscrição confirmada!' });
                    }
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Não foi possível concluir sua inscrição.';
                    if (msgEl) {
                        msgEl.className = 'js-newsletter-msg text-xs text-red-400 mt-2 block';
                        msgEl.textContent = errMsg;
                    }
                    return JSON.stringify({ ok: false, error: errMsg });
                })
                .catch(function () {
                    if (submitBtn) submitBtn.disabled = false;
                    var netErr = 'Erro de conexão. Tente novamente.';
                    if (msgEl) {
                        msgEl.className = 'js-newsletter-msg text-xs text-red-400 mt-2 block';
                        msgEl.textContent = netErr;
                    }
                    return JSON.stringify({ ok: false, error: netErr });
                });

                if (e.agentInvoked && typeof e.respondWith === 'function') {
                    e.respondWith(reqPromise);
                }
            });
        });

        // 5. Formulários de Contato e Diagnóstico ([data-contact-form])
        document.querySelectorAll('[data-contact-form]').forEach(function (form) {
            var loadTimestamp = Math.floor(Date.now() / 1000);
            var loadField = form.querySelector('input[name="form_load_time"]');
            if (loadField) {
                loadField.value = String(loadTimestamp);
            } else {
                form.setAttribute('data-form-load-time', String(loadTimestamp));
            }

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var feedbackEl = form.querySelector('.js-contact-feedback');
                var submitBtn = form.querySelector('button[type="submit"]');
                var originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';

                if (submitBtn) {
                    submitBtn.disabled = true;
                }
                if (feedbackEl) {
                    feedbackEl.className = 'si-form-feedback';
                    feedbackEl.textContent = '';
                }

                var formData = new FormData(form);
                if (!formData.get('form_load_time')) {
                    formData.set('form_load_time', String(loadTimestamp));
                }
                var fixedServico = form.getAttribute('data-servico');
                if (fixedServico && !formData.get('servico')) {
                    formData.set('servico', fixedServico);
                }
                var wrap = form.closest('[data-contact-wrap]');
                var outerHp = wrap ? wrap.querySelector('input[name="website"]') : null;
                if (outerHp && !formData.has('website')) {
                    formData.set('website', outerHp.value || '');
                }

                var elapsedSec = Math.floor(Date.now() / 1000) - loadTimestamp;
                var agentDelayMs = (e.agentInvoked && elapsedSec < 3) ? ((3 - elapsedSec) * 1000 + 150) : 0;

                var waitBeforeSend = agentDelayMs > 0
                    ? new Promise(function (resolve) { window.setTimeout(resolve, agentDelayMs); })
                    : Promise.resolve();

                var reqPromise = waitBeforeSend.then(function () {
                    return fetch('/api/leads/contact', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json'
                        },
                        body: formData
                    });
                })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                .then(function (res) {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        if (originalBtnHtml) submitBtn.innerHTML = originalBtnHtml;
                    }
                    if (res.ok && res.data && res.data.ok) {
                        var okMsg = res.data.message || 'Solicitação enviada com sucesso!';
                        if (feedbackEl) {
                            feedbackEl.className = 'si-form-feedback is-success';
                            feedbackEl.textContent = okMsg;
                        }
                        form.reset();
                        loadTimestamp = Math.floor(Date.now() / 1000);
                        if (loadField) {
                            loadField.value = String(loadTimestamp);
                        } else {
                            form.setAttribute('data-form-load-time', String(loadTimestamp));
                        }
                        return JSON.stringify({ ok: true, message: okMsg });
                    }
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Não foi possível enviar sua solicitação.';
                    if (feedbackEl) {
                        feedbackEl.className = 'si-form-feedback is-error';
                        feedbackEl.textContent = errMsg;
                    }
                    return JSON.stringify({ ok: false, error: errMsg });
                })
                .catch(function () {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        if (originalBtnHtml) submitBtn.innerHTML = originalBtnHtml;
                    }
                    var netErr = 'Erro de comunicação com o servidor. Tente novamente.';
                    if (feedbackEl) {
                        feedbackEl.className = 'si-form-feedback is-error';
                        feedbackEl.textContent = netErr;
                    }
                    return JSON.stringify({ ok: false, error: netErr });
                });

                if (e.agentInvoked && typeof e.respondWith === 'function') {
                    e.respondWith(reqPromise);
                }
            });
        });
    });
})();
